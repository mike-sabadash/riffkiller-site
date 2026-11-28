<?php
declare(strict_types=1);
require __DIR__ . '/../api/_init.php';

// Payment provider webhooks: /pay/webhook.php?provider=<name>
// Signature is verified by the provider adapter; the event is applied idempotently.

rc_require_method('POST');
$name = preg_replace('/[^a-z0-9_]/', '', (string)($_GET['provider'] ?? ''));
if (!in_array($name, rc_payment_methods(), true) || $name === 'usdt_trc20') rc_json(['error' => 'Unknown provider'], 404);
$body = (string)file_get_contents('php://input', false, null, 0, 262144);
try {
    $event = rc_payment_provider($name)->parseWebhook(rc_request_headers(), $body);
} catch (RcWebhookError $e) {
    rc_log('webhook_rejected', ['provider' => $name, 'reason' => $e->getMessage()]);
    rc_json(['error' => 'Invalid signature'], 400);
}
$result = rc_payments_apply_event($name, $event);
if ($result === 'applied' && $event['type'] === 'paid') rc_track('payment_completed');
rc_json(['ok' => true, 'result' => $result]);
