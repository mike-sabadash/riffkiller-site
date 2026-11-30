<?php
declare(strict_types=1);

const RC_MAX_UPLOAD_BYTES = 200 * 1024 * 1024;        // customer video
const RC_MAX_RESPONSE_BYTES = 2048 * 1024 * 1024;     // owner's response video
const RC_MAX_DURATION = 60.0;                         // customer video
const RC_MAX_RESPONSE_DURATION = 900.0;               // owner response
const RC_CHUNK_MAX = 8 * 1024 * 1024;

function rc_current_asset(int $orderId, string $type): ?array
{
    return rc_one('SELECT * FROM media_assets WHERE order_id = ? AND asset_type = ? AND is_current = 1 ORDER BY id DESC LIMIT 1', [$orderId, $type]);
}

function rc_media_path(string $key): string
{
    if (!preg_match('~^[a-z0-9/_.-]+$~', $key) || str_contains($key, '..')) throw new RuntimeException('Bad storage key');
    return rc_storage('media/' . $key);
}

/** Starts a new upload: previous file of the same type stops being current. File names from the client are never used on disk. */
function rc_upload_begin(array $o, string $type, int $size, string $mime): array
{
    $max = $type === 'customer_video' ? RC_MAX_UPLOAD_BYTES : RC_MAX_RESPONSE_BYTES;
    if ($size <= 0) throw new RcInputError('The file is empty.');
    if ($size > $max) throw new RcInputError('The file is larger than ' . intdiv($max, 1024 * 1024) . ' MB. Trim it or record at a lower resolution.');
    $mime = in_array($mime, ['video/mp4', 'video/quicktime', 'video/webm', 'video/x-m4v'], true) ? $mime : 'application/octet-stream';
    if ($type === 'customer_video') {
        if (!rc_can_replace_video($o)) throw new RcInputError('The video for this order can no longer be changed.');
        rc_transition((int)$o['id'], 'upload_status', 'UPLOADING', 'customer');
    }
    return rc_tx(function () use ($o, $type, $size, $mime) {
        rc_exec('UPDATE media_assets SET is_current = 0 WHERE order_id = ? AND asset_type = ?', [$o['id'], $type]);
        $key = sprintf('%d/%s-%s', $o['id'], $type === 'customer_video' ? 'customer' : 'response', bin2hex(random_bytes(6)));
        rc_exec('INSERT INTO media_assets(order_id, asset_type, storage_key, mime_type, expected_size, created_at) VALUES (?,?,?,?,?,?)',
            [$o['id'], $type, $key, $mime, $size, rc_now()]);
        return ['assetId' => (int)rc_db()->lastInsertId(), 'chunk' => RC_CHUNK_MAX];
    });
}

/** Appends one chunk at the given offset. A retried chunk at an earlier offset is ignored, so uploads can resume. */
function rc_upload_chunk(array $asset, int $offset, string $data): int
{
    if ($asset['validation_status'] !== 'UPLOADING') throw new RcInputError('This upload is already finished.');
    $path = rc_media_path($asset['storage_key']) . '.part';
    rc_ensure_dir(dirname($path));
    clearstatcache();
    $have = is_file($path) ? filesize($path) : 0;
    if ($offset < $have) return $have;                 // duplicate chunk after a retry
    if ($offset > $have) throw new RcInputError('Upload out of order. Retry from ' . $have . '.');
    if (strlen($data) > RC_CHUNK_MAX) throw new RcInputError('Chunk too large.');
    if ($have + strlen($data) > (int)$asset['expected_size']) throw new RcInputError('More data than announced.');
    file_put_contents($path, $data, FILE_APPEND | LOCK_EX);
    clearstatcache();
    return filesize($path);
}

function rc_upload_received(array $asset): int
{
    $base = rc_media_path($asset['storage_key']);
    clearstatcache();
    if (is_file($base . '.part')) return filesize($base . '.part');
    return is_file($base) ? filesize($base) : 0;
}

/**
 * Upload complete: check what the file really is (not its name or the browser's claim),
 * how long it is, and that it decodes. Then make a light H.264 preview for the admin in the background.
 */
function rc_upload_finish(array $asset): array
{
    $orderId = (int)$asset['order_id'];
    $isCustomer = $asset['asset_type'] === 'customer_video';
    $part = rc_media_path($asset['storage_key']) . '.part';
    clearstatcache();
    $size = is_file($part) ? filesize($part) : 0;
    if ($size !== (int)$asset['expected_size']) throw new RcInputError('The upload is incomplete. Retry to continue.');

    if ($isCustomer) {
        rc_transition($orderId, 'upload_status', 'UPLOADED');
        rc_transition($orderId, 'upload_status', 'VALIDATING');
    }
    $probe = rc_probe_video($part, $isCustomer ? RC_MAX_DURATION : RC_MAX_RESPONSE_DURATION);
    $final = rc_media_path($asset['storage_key']) . '.' . $probe['ext'];
    if ($probe['ok']) {
        rename($part, $final);
        $asset['storage_key'] .= '.' . $probe['ext'];
    } else {
        @unlink($part);
    }
    rc_exec('UPDATE media_assets SET storage_key = ?, size = ?, duration = ?, width = ?, height = ?, mime_type = ?, validation_status = ?, validation_error = ? WHERE id = ?', [
        $asset['storage_key'], $size, $probe['duration'], $probe['width'], $probe['height'], $probe['mime'] ?: $asset['mime_type'],
        $probe['ok'] ? 'VALID' : 'INVALID', $probe['error'], $asset['id'],
    ]);
    if ($isCustomer) {
        rc_transition($orderId, 'upload_status', $probe['ok'] ? 'VALID' : 'INVALID');
        rc_event($orderId, 'video_' . ($probe['ok'] ? 'valid' : 'invalid'), ['duration' => $probe['duration'], 'reason' => $probe['code']]);
        if ($probe['ok']) {
            $o = rc_one('SELECT * FROM orders WHERE id = ?', [$orderId]);
            if ($o['commercial_status'] === 'PAID' && $o['production_status'] === 'NEEDS_CLARIFICATION') {
                rc_transition($orderId, 'production_status', 'READY_FOR_REVIEW', 'customer');
                rc_notify_owner('newvideo:' . $asset['id'], "NEW VIDEO {$o['public_number']}\n\nThe customer uploaded a new video. It is back in your queue.");
            } elseif ($o['commercial_status'] === 'PAID' && $o['production_status'] === 'NOT_STARTED') {
                // Paid first, video now: the delivery clock starts today.
                $due = rc_add_business_days(time(), (int)rc_setting('turnaround_business_days'));
                rc_exec('UPDATE orders SET due_at = ? WHERE id = ?', [gmdate('Y-m-d\TH:i:s\Z', $due), $orderId]);
                rc_maybe_ready_for_review($orderId);
                rc_notify_owner('videoafterpay:' . $asset['id'], "VIDEO ARRIVED {$o['public_number']}\n\nThe customer paid earlier and has now uploaded the video. It is in your queue, due " . gmdate('D, M j', $due) . '.');
            } else {
                rc_maybe_ready_for_review($orderId);
            }
        }
    } else {
        rc_event($orderId, 'response_' . ($probe['ok'] ? 'uploaded' : 'invalid'), ['duration' => $probe['duration']]);
    }
    if ($probe['ok'] && $probe['needsPreview']) rc_make_preview((int)$asset['id']);
    return rc_one('SELECT * FROM media_assets WHERE id = ?', [$asset['id']]);
}

function rc_ffprobe_bin(): string { return rc_env('RC_FFPROBE', 'ffprobe'); }
function rc_ffmpeg_bin(): string { return rc_env('RC_FFMPEG', 'ffmpeg'); }

function rc_probe_video(string $file, float $maxDuration): array
{
    $r = ['ok' => false, 'code' => '', 'error' => '', 'duration' => null, 'width' => null, 'height' => null, 'ext' => 'mp4', 'mime' => '', 'needsPreview' => true];
    $cmd = escapeshellarg(rc_ffprobe_bin()) . ' -v error -show_entries format=format_name,duration:stream=codec_type,codec_name,width,height -of json ' . escapeshellarg($file) . ' 2>/dev/null';
    $json = json_decode((string)shell_exec($cmd), true);
    if (!is_array($json) || empty($json['format'])) {
        return ['code' => 'unreadable', 'error' => "We couldn't read this file as a video. Please upload an MP4, MOV or WebM file."] + $r;
    }
    $format = (string)($json['format']['format_name'] ?? '');
    $video = null;
    $hasAudio = false;
    foreach ($json['streams'] ?? [] as $s) {
        if (($s['codec_type'] ?? '') === 'video' && !$video && !in_array($s['codec_name'] ?? '', ['mjpeg', 'png'], true)) $video = $s;
        if (($s['codec_type'] ?? '') === 'audio') $hasAudio = true;
    }
    if (str_contains($format, 'mov') || str_contains($format, 'mp4')) {
        $r['ext'] = preg_match('/qt|quicktime/i', (string)shell_exec('file -b ' . escapeshellarg($file) . ' 2>/dev/null')) ? 'mov' : 'mp4';
        $r['mime'] = $r['ext'] === 'mov' ? 'video/quicktime' : 'video/mp4';
    } elseif (str_contains($format, 'webm') || str_contains($format, 'matroska')) {
        $r['ext'] = 'webm';
        $r['mime'] = 'video/webm';
    } else {
        return ['code' => 'format', 'error' => 'This file type is not supported. Please upload an MP4, MOV or WebM video.'] + $r;
    }
    if (!$video) return ['code' => 'no_video', 'error' => 'This file has no video track.'] + $r;
    $duration = (float)($json['format']['duration'] ?? 0);
    $r['duration'] = round($duration, 2);
    $r['width'] = (int)($video['width'] ?? 0);
    $r['height'] = (int)($video['height'] ?? 0);
    if ($duration <= 0.5) return ['code' => 'too_short', 'error' => 'The video is too short to review.'] + $r;
    if ($duration > $maxDuration) {
        $error = $maxDuration === RC_MAX_DURATION
            ? 'Please keep your video to 1 minute or less — just the riff.'
            : 'Please keep the response video to 15 minutes or less.';
        return ['code' => 'too_long', 'error' => $error] + $r;
    }
    if (!$hasAudio) return ['code' => 'no_audio', 'error' => "This video has no sound. I need to hear the riff — please record with your phone's microphone on."] + $r;
    // Decode two seconds at the start, the middle and the end, stopping on any error (-xerror):
    // catches truncated uploads and corrupt files, which ffmpeg otherwise decodes "successfully" with warnings.
    $mid = max(0, $duration / 2 - 1);
    foreach (['-ss 0', '-ss ' . sprintf('%.2f', $mid), '-sseof -2'] as $seek) {
        $out = [];
        $code = 0;
        exec(escapeshellarg(rc_ffmpeg_bin()) . ' -v error -xerror ' . $seek . ' -i ' . escapeshellarg($file) . ' -map 0:v:0 -t 2 -f null - 2>&1', $out, $code);
        $msg = implode(' ', $out);
        if ($code !== 0 || preg_match('/partial file|corrupt|Invalid data/i', $msg)) {
            return ['code' => 'decode', 'error' => "This video seems damaged and can't be played. Please export it again and re-upload."] + $r;
        }
    }
    $r['ok'] = true;
    $r['needsPreview'] = !(($video['codec_name'] ?? '') === 'h264' && $r['ext'] === 'mp4');
    return $r;
}

function rc_fmt_duration(float $s): string
{
    $s = (int)round($s);
    return intdiv($s, 60) . ':' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT);
}

/** Background H.264/AAC copy so any browser can play it (iPhone HEVC .mov does not play in Chrome). */
function rc_make_preview(int $assetId): void
{
    if (rc_env('RC_SYNC_PREVIEW') === '0') return;
    $a = rc_one('SELECT * FROM media_assets WHERE id = ?', [$assetId]);
    if (!$a) return;
    $src = rc_media_path($a['storage_key']);
    $key = preg_replace('/\.[a-z0-9]+$/', '', $a['storage_key']) . '-preview.mp4';
    $dst = rc_media_path($key);
    $tmp = $dst . '.tmp.mp4';
    $scale = $a['asset_type'] === 'customer_video' ? "scale='min(1280,iw)':-2" : "scale='min(1920,iw)':-2";
    $cmd = escapeshellarg(rc_ffmpeg_bin()) . ' -v error -y -i ' . escapeshellarg($src)
        . ' -map 0:v:0 -map 0:a:0? -vf ' . escapeshellarg($scale)
        . ' -c:v libx264 -preset veryfast -crf 23 -pix_fmt yuv420p -c:a aac -b:a 192k -movflags +faststart ' . escapeshellarg($tmp)
        . ' && mv ' . escapeshellarg($tmp) . ' ' . escapeshellarg($dst);
    $php = PHP_BINARY && !str_contains(PHP_BINARY, 'fpm') ? PHP_BINARY : 'php';
    $mark = $php . ' ' . escapeshellarg(RC_ROOT . '/src/cli.php') . ' preview-done ' . (int)$assetId . ' ' . escapeshellarg($key);
    exec('nohup sh -c ' . escapeshellarg($cmd . ' && ' . $mark) . ' > /dev/null 2>&1 &');
}

/** Streams a file with HTTP Range support (needed by iPhone Safari to play video). */
function rc_stream_file(string $path, string $mime, ?string $downloadName = null): void
{
    if (!is_file($path)) { http_response_code(404); exit('Not found'); }
    $size = filesize($path);
    $start = 0;
    $end = $size - 1;
    header('Content-Type: ' . $mime);
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    if ($downloadName) header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $downloadName) . '"');
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int)$m[2]); }
        else { $start = (int)$m[1]; if ($m[2] !== '') $end = min((int)$m[2], $size - 1); }
        if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . ($end - $start + 1));
    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
    $fh = fopen($path, 'rb');
    fseek($fh, $start);
    $left = $end - $start + 1;
    while ($left > 0 && !feof($fh)) {
        $buf = fread($fh, min(1024 * 256, $left));
        echo $buf;
        $left -= strlen($buf);
        @flush();
    }
    fclose($fh);
    exit;
}

/** Best playable file for an asset: the H.264 preview if it exists, otherwise the original. */
function rc_asset_playable(array $a): array
{
    if ($a['preview_key'] !== '' && is_file(rc_media_path($a['preview_key']))) return [rc_media_path($a['preview_key']), 'video/mp4'];
    return [rc_media_path($a['storage_key']), $a['mime_type'] ?: 'video/mp4'];
}

/** Deletes all media of an order (customer request or retention policy). */
function rc_delete_order_media(int $orderId): int
{
    $n = 0;
    $dir = rc_storage('media/' . $orderId);
    if (is_dir($dir)) {
        foreach (glob($dir . '/*') ?: [] as $f) { if (@unlink($f)) $n++; }
        @rmdir($dir);
    }
    rc_exec("UPDATE media_assets SET validation_status = 'DELETED', is_current = 0 WHERE order_id = ?", [$orderId]);
    rc_event($orderId, 'media_deleted', ['files' => $n]);
    return $n;
}
