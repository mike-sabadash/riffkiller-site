<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
rc_security_headers();

// Private videos for the owner only (customer videos and response previews).
if (!rc_admin_logged_in()) { http_response_code(403); exit('Sign in first'); }
$a = rc_one('SELECT * FROM media_assets WHERE id = ?', [(int)($_GET['asset'] ?? 0)]);
if (!$a || $a['validation_status'] !== 'VALID') { http_response_code(404); exit('Not found'); }
if (!empty($_GET['original'])) {
    rc_stream_file(rc_media_path($a['storage_key']), $a['mime_type'] ?: 'application/octet-stream', basename($a['storage_key']));
}
[$path, $mime] = rc_asset_playable($a);
rc_stream_file($path, $mime);
