<?php
// 30.11.2026: RC-000106 and RC-000107 were Claude's production payment checks (mailinator emails, never paid).
$done = [];
foreach (['RC-000106', 'RC-000107'] as $n) {
    $o = rc_one('SELECT * FROM orders WHERE public_number = ?', [$n]);
    if ($o && $o['commercial_status'] === 'AWAITING_PAYMENT' && str_ends_with((string)rc_one('SELECT email FROM customers WHERE id = ?', [$o['customer_id']])['email'], '@mailinator.com')) {
        rc_transition((int)$o['id'], 'commercial_status', 'CANCELLED', 'agent', ['reason' => 'Claude payment test']);
        $done[] = $n;
    }
}
return 'cancelled: ' . ($done ? implode(', ', $done) : 'none');
