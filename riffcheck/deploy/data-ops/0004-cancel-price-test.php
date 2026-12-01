<?php
// 01.12.2026: RC-000108 was Claude's $49 card-checkout check on production (mailinator, never paid).
$o = rc_one('SELECT * FROM orders WHERE public_number = ?', ['RC-000108']);
if ($o && $o['commercial_status'] === 'AWAITING_PAYMENT' && $o['utm_source'] === 'test') {
    rc_transition((int)$o['id'], 'commercial_status', 'CANCELLED', 'agent', ['reason' => 'Claude price test']);
    return 'cancelled: RC-000108';
}
return 'cancelled: none';
