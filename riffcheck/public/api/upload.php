<?php
declare(strict_types=1);
require __DIR__ . '/_init.php';

// Resumable chunked upload of the customer's video (the admin uses the same code for response videos).
//   POST ?t=<token>&op=begin   JSON {size, type}             → {assetId, chunk, received:0}
//   GET  ?t=<token>&op=status&asset=<id>                     → {received}
//   PUT  ?t=<token>&op=chunk&asset=<id>&offset=<n>  raw body → {received}
//   POST ?t=<token>&op=finish&asset=<id>                     → {status, error?, duration?}

$o = rc_order_by_token((string)($_GET['t'] ?? ''));
if (!$o) rc_json(['error' => 'Order not found.'], 404);
$op = (string)($_GET['op'] ?? '');

function rc_upload_asset_for(array $o): array
{
    $a = rc_one("SELECT * FROM media_assets WHERE id = ? AND order_id = ? AND asset_type = 'customer_video' AND is_current = 1",
        [(int)($_GET['asset'] ?? 0), $o['id']]);
    if (!$a) rc_json(['error' => 'Upload not found. Start again.'], 404);
    return $a;
}

switch ($op) {
    case 'begin':
        rc_require_method('POST');
        rc_rate_limit('upload_begin', 20, 3600);
        $in = rc_json_input();
        $r = rc_upload_begin($o, 'customer_video', (int)($in['size'] ?? 0), (string)($in['type'] ?? ''));
        rc_track('upload_started', $o['utm_source']);
        rc_json($r + ['received' => 0]);
    case 'status':
        $a = rc_upload_asset_for($o);
        rc_json(['received' => rc_upload_received($a), 'status' => $a['validation_status']]);
    case 'chunk':
        if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'], true)) rc_json(['error' => 'Method not allowed'], 405);
        $a = rc_upload_asset_for($o);
        $data = file_get_contents('php://input', false, null, 0, RC_CHUNK_MAX + 1);
        $received = rc_upload_chunk($a, (int)($_GET['offset'] ?? -1), (string)$data);
        rc_json(['received' => $received]);
    case 'finish':
        rc_require_method('POST');
        $a = rc_upload_asset_for($o);
        if ($a['validation_status'] !== 'UPLOADING') {
            rc_json(['status' => $a['validation_status'], 'error' => $a['validation_error'], 'duration' => $a['duration']]);
        }
        @set_time_limit(120);
        $a = rc_upload_finish($a);
        if ($a['validation_status'] === 'VALID') rc_track('upload_completed', $o['utm_source']);
        rc_json(['status' => $a['validation_status'], 'error' => $a['validation_error'], 'duration' => $a['duration']]);
    default:
        rc_json(['error' => 'Unknown operation'], 400);
}
