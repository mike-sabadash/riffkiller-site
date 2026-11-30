<?php
declare(strict_types=1);

// Command line helpers (run on the server as the web user).
//   php src/cli.php preview-done <assetId> <key>    called by the background ffmpeg job
//   php src/cli.php cleanup                         daily: deletes videos past the retention period
//   php src/cli.php set-password                     reads a new admin password from STDIN
//   php src/cli.php payments-check                  once a minute from cron: USDT transfers and lava.top invoices
//   php src/cli.php report [--now]                  daily: owner status email (RC_REPORT_EMAIL)
//   php src/cli.php health                           prints a short self-check (no secrets)

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/bootstrap.php';

$cmd = $argv[1] ?? '';
switch ($cmd) {
    case 'preview-done':
        $id = (int)($argv[2] ?? 0);
        $key = (string)($argv[3] ?? '');
        if ($id && preg_match('~^[a-z0-9/_.-]+$~', $key) && is_file(rc_media_path($key))) {
            rc_exec('UPDATE media_assets SET preview_key = ? WHERE id = ?', [$key, $id]);
        }
        break;
    case 'payments-check':
        $methods = rc_payment_methods();
        if (in_array('usdt_trc20', $methods, true)) { $n = RcUsdtProvider::check(); if ($n) echo "usdt: $n paid\n"; }
        if (in_array('lava', $methods, true)) { $n = RcLavaProvider::check(); if ($n) echo "lava: $n paid\n"; }
        $n = rc_send_payment_reminders(); if ($n) echo "payment reminders: $n\n";
        $n = rc_send_upload_reminders(); if ($n) echo "upload reminders: $n\n";
        break;
    case 'cleanup':
        // Retention (docs/SECURITY.md): videos 12 months after delivery or closing; unfinished drafts after 30 days.
        $old = rc_all("SELECT id FROM orders WHERE (delivered_at IS NOT NULL AND delivered_at < ?) OR (commercial_status IN ('DECLINED','CANCELLED','REFUNDED') AND updated_at < ?)",
            [gmdate('Y-m-d\\TH:i:s\\Z', strtotime('-12 months')), gmdate('Y-m-d\\TH:i:s\\Z', strtotime('-12 months'))]);
        $drafts = rc_all("SELECT id FROM orders WHERE commercial_status = 'DRAFT' AND created_at < ?", [gmdate('Y-m-d\\TH:i:s\\Z', strtotime('-30 days'))]);
        $n = 0;
        foreach (array_merge($old, $drafts) as $o) {
            if (rc_one("SELECT id FROM media_assets WHERE order_id = ? AND validation_status != 'DELETED'", [$o['id']])) $n += rc_delete_order_media((int)$o['id']);
        }
        if ($n) echo "deleted $n file(s)\n";
        break;
    case 'report':
        // daily from cron at 06:00 UTC (09:00 Moscow); `report --now` sends one immediately
        echo 'owner report: ' . rc_send_owner_report(null, in_array('--now', $argv, true)) . "\n";
        break;
    case 'set-password':
        $pw = trim((string)fgets(STDIN));
        if (strlen($pw) < 10) { fwrite(STDERR, "Password must be at least 10 characters\n"); exit(1); }
        rc_set_setting('admin_password_hash', password_hash($pw, PASSWORD_DEFAULT));
        echo "Admin password updated\n";
        break;
    case 'data-ops':
        // Apply each deploy/data-ops/*.php once, in name order, inside a transaction. The file returns a short result string.
        foreach (glob(RC_ROOT . '/deploy/data-ops/*.php') ?: [] as $f) {
            $name = basename($f);
            if (rc_one('SELECT name FROM data_ops WHERE name = ?', [$name])) continue;
            try {
                $res = rc_tx(fn() => (string)(require $f));
                rc_exec('INSERT INTO data_ops(name, applied_at, result) VALUES (?,?,?)', [$name, rc_now(), mb_substr($res, 0, 500)]);
                echo "data-op $name: $res\n";
            } catch (Throwable $e) {
                echo "data-op $name FAILED: " . $e->getMessage() . "\n";
                exit(1);
            }
        }
        break;
    case 'agent-status':
        // For agents reading the public deploy log: order numbers, statuses, riff, dates. No names, emails or messages.
        foreach (rc_all("SELECT o.public_number, o.order_type, o.commercial_status, o.upload_status, o.production_status, o.created_at, o.paid_at, o.due_at, o.amount_cents, o.utm_source, r.artist, r.title
            FROM orders o LEFT JOIN riffs r ON r.id = o.riff_id WHERE o.created_at >= ? ORDER BY o.id DESC LIMIT 40", [gmdate('Y-m-d', time() - 60 * 86400)]) as $o) {
            echo implode(' | ', [$o['public_number'], $o['commercial_status'] . '/' . $o['upload_status'] . '/' . $o['production_status'],
                $o['order_type'] === 'custom' ? 'custom' : trim(($o['artist'] ?? '') . ' — ' . ($o['title'] ?? '')), '$' . number_format($o['amount_cents'] / 100, 2),
                'created ' . substr($o['created_at'], 0, 10), 'paid ' . ($o['paid_at'] ? substr($o['paid_at'], 0, 10) : '-'), 'due ' . ($o['due_at'] ? substr($o['due_at'], 0, 10) : '-'), 'src ' . ($o['utm_source'] ?: '-')]) . "\n";
        }
        break;
    case 'health':
        $ok = ['db' => (bool)rc_db(), 'ffprobe' => trim((string)shell_exec('command -v ' . escapeshellarg(rc_ffprobe_bin()))) !== '',
            'ffmpeg' => trim((string)shell_exec('command -v ' . escapeshellarg(rc_ffmpeg_bin()))) !== '',
            'payment' => implode(',', rc_payment_methods()), 'admin_password' => rc_admin_password_hash() !== '',
            'telegram' => (bool)rc_env('RC_TELEGRAM_BOT_TOKEN'), 'email' => (bool)rc_env('RC_RESEND_API_KEY')];
        echo json_encode($ok) . "\n";
        break;
    default:
        fwrite(STDERR, "Unknown command\n");
        exit(1);
}
