<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
rc_security_headers();

// Private video for the customer: the delivered response, only with the order's secret token.
// Customer videos are never served publicly (the owner watches them in the admin).

$o = rc_order_by_token((string)($_GET['t'] ?? ''));
if (!$o || ($_GET['a'] ?? '') !== 'response' || $o['production_status'] !== 'DELIVERED') { http_response_code(404); exit('Not found'); }
$a = rc_current_asset((int)$o['id'], 'response_video');
if (!$a || $a['validation_status'] !== 'VALID') { http_response_code(404); exit('Not found'); }
[$path, $mime] = rc_asset_playable($a);
$download = !empty($_GET['download']) ? 'riff-check-' . strtolower($o['public_number']) . '.' . pathinfo($path, PATHINFO_EXTENSION) : null;
rc_stream_file($path, $mime, $download);
