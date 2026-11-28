<?php
declare(strict_types=1);
require __DIR__ . '/../api/_init.php';

// Owner's response video upload: same resumable chunks as the customer upload, behind the admin session + CSRF.
if (!rc_admin_logged_in()) rc_json(['error' => 'Sign in first'], 403);
if (!rc_csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) rc_json(['error' => 'Session expired, reload the page'], 400);
$o = rc_one('SELECT * FROM orders WHERE id = ?', [(int)($_GET['order'] ?? 0)]);
if (!$o || $o['commercial_status'] !== 'PAID' || $o['production_status'] === 'DELIVERED') rc_json(['error' => 'This order does not accept a response now'], 409);
$op = (string)($_GET['op'] ?? '');
$asset = fn() => rc_one("SELECT * FROM media_assets WHERE id = ? AND order_id = ? AND asset_type = 'response_video' AND is_current = 1", [(int)($_GET['asset'] ?? 0), $o['id']])
    ?: rc_json(['error' => 'Upload not found'], 404);

switch ($op) {
    case 'begin':
        $in = rc_json_input();
        rc_json(rc_upload_begin($o, 'response_video', (int)($in['size'] ?? 0), (string)($in['type'] ?? '')) + ['received' => 0]);
    case 'chunk':
        $data = file_get_contents('php://input', false, null, 0, RC_CHUNK_MAX + 1);
        rc_json(['received' => rc_upload_chunk($asset(), (int)($_GET['offset'] ?? -1), (string)$data)]);
    case 'finish':
        @set_time_limit(300);
        $a = rc_upload_finish($asset());
        rc_json(['status' => $a['validation_status'], 'error' => $a['validation_error'], 'duration' => $a['duration']]);
    default:
        rc_json(['error' => 'Unknown operation'], 400);
}
