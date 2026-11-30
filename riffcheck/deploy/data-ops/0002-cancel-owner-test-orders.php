<?php
// 30.11.2026: RC-000102/103/104 were the owner's own test orders (owner confirmed, asked to cancel).
$done = [];
foreach (['RC-000102', 'RC-000103', 'RC-000104'] as $n) {
    $o = rc_one('SELECT * FROM orders WHERE public_number = ?', [$n]);
    if ($o && in_array($o['commercial_status'], ['DRAFT', 'AWAITING_PAYMENT'], true)) {
        rc_transition((int)$o['id'], 'commercial_status', 'CANCELLED', 'agent', ['reason' => 'owner test order']);
        $done[] = $n;
    }
}
return 'cancelled: ' . ($done ? implode(', ', $done) : 'none');
