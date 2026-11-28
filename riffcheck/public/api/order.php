<?php
declare(strict_types=1);
require __DIR__ . '/_init.php';

// Customer order API. Identified only by the order's secret token (no account).
//   GET  ?t=<token>                          status page data
//   POST {action:'create', ...form}           → {number, token}
//   POST {action:'submit', token}             → {next, url}   (checkout or request sent)
//   POST {action:'pay', token}                → {url}         (accepted custom order, or a retry)
//   POST {action:'check', token}              → ask the payment provider now, returns status data
//   POST {action:'reply', token, text}        → answer the owner's question

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $o = rc_order_by_token((string)($_GET['t'] ?? ''));
    if (!$o) rc_json(['error' => 'Order not found. Check the link in your email.'], 404);
    header('X-Robots-Tag: noindex');
    rc_json(rc_public_order($o));
}

rc_require_method('POST');
$in = rc_json_input();
$action = (string)($in['action'] ?? '');

if ($action === 'create') {
    rc_rate_limit('create', 8, 3600);
    if (!empty($in['website'])) rc_json(['error' => 'Please try again.'], 422);   // honeypot
    $r = rc_create_order($in);
    rc_track('order_started', (string)($in['utm']['source'] ?? ''));
    rc_json(['number' => $r['number'], 'token' => $r['token']]);
}

$o = rc_order_by_token((string)($in['token'] ?? ''));
if (!$o) rc_json(['error' => 'Order not found.'], 404);

switch ($action) {
    case 'submit':
        rc_rate_limit('submit', 30, 3600);
        if ($o['commercial_status'] === 'DRAFT') {
            rc_exec('UPDATE orders SET publish_permission = ?, updated_at = ? WHERE id = ?', [!empty($in['publish']) ? 1 : 0, rc_now(), $o['id']]);
        }
        if ($o['commercial_status'] === 'DRAFT' && $o['order_type'] === 'catalog' && $o['upload_status'] === 'VALID' && ($in['tariff'] ?? '') === 'discount') {
            rc_exec("UPDATE orders SET amount_cents = 500 WHERE id = ? AND commercial_status = 'DRAFT'", [$o['id']]);
            $o = rc_order_by_token($o['access_token']);
        }
        $r = rc_submit_order($o, isset($in['method']) ? (string)$in['method'] : null);
        rc_track($o['order_type'] === 'custom' ? 'custom_request_submitted' : 'checkout_started', $o['utm_source']);
        rc_json($r);
    case 'pay':
        rc_rate_limit('submit', 30, 3600);
        $r = rc_start_checkout($o, isset($in['method']) ? (string)$in['method'] : null);
        rc_track('checkout_started', $o['utm_source']);
        rc_json(['url' => $r['url']]);
    case 'check':
        // "I've paid" button and the return from the card page: ask the provider now (rate limited).
        rc_rate_limit('check', 30, 3600);
        if ($o['commercial_status'] === 'AWAITING_PAYMENT') {
            $methods = rc_payment_methods();
            if (in_array('lava', $methods, true)) RcLavaProvider::check((int)$o['id']);
            if (in_array('usdt_trc20', $methods, true)) RcUsdtProvider::check(20);
            $o = rc_one('SELECT * FROM orders WHERE id = ?', [$o['id']]);
        }
        rc_json(rc_public_order($o));
    case 'reply':
        rc_rate_limit('reply', 10, 3600);
        rc_customer_reply($o, (string)($in['text'] ?? ''));
        rc_json(['ok' => true]);
    default:
        rc_json(['error' => 'Unknown action'], 400);
}
