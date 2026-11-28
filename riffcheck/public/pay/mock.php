<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
rc_security_headers();
header('X-Robots-Tag: noindex');

// Test checkout. Stands in for a provider's hosted payment page until a real provider is chosen.
// The buttons create a signed event and deliver it to /pay/webhook.php — the same path a real provider uses.

if (!in_array('mock', rc_payment_methods(), true)) { http_response_code(404); exit('Not found'); }
$pid = (string)($_GET['p'] ?? $_POST['p'] ?? '');
$sig = (string)($_GET['s'] ?? $_POST['s'] ?? '');
if (!preg_match('/^mock_[a-f0-9]{16}$/', $pid) || !RcMockPaymentProvider::checkoutSignatureOk($pid, $sig)) { http_response_code(404); exit('Checkout not found'); }
$p = rc_one('SELECT * FROM payments WHERE provider_payment_id = ?', [$pid]);
if (!$p) { http_response_code(404); exit('Checkout not found'); }
$o = rc_order_full((int)$p['order_id']);
$back = '/order.html?t=' . $o['access_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = ($_POST['result'] ?? '') === 'fail' ? 'failed' : 'paid';
    $body = json_encode(['id' => 'evt_' . bin2hex(random_bytes(8)), 'type' => $type, 'payment_id' => $pid,
        'amount_cents' => (int)$p['amount_cents'], 'currency' => $p['currency']]);
    // Signed and verified by the same code as /pay/webhook.php, then applied by the same idempotent handler.
    $headers = ['X-Mock-Signature' => RcMockPaymentProvider::sign($body, time())];
    $event = (new RcMockPaymentProvider())->parseWebhook($headers, $body);
    $result = rc_payments_apply_event('mock', $event);
    if ($result === 'applied' && $type === 'paid') rc_track('payment_completed');
    header('Location: ' . $back . ($type === 'paid' ? '&paid=1' : '&payment=failed'), true, 303);
    exit;
}
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Test checkout — Riff Check</title>
<link rel="stylesheet" href="/css/rc.css?v=13">
</head><body class="rc-plain">
<main class="checkout">
  <p class="checkout__mode">Test mode — no money is charged</p>
  <h1 class="checkout__title">Checkout</h1>
  <dl class="checkout__summary">
    <div><dt>Order</dt><dd><?= $h($o['public_number']) ?></dd></div>
    <div><dt>Riff</dt><dd><?= $h(rc_riff_label($o)) ?></dd></div>
    <div><dt>Email</dt><dd><?= $h($o['customer_email']) ?></dd></div>
    <div class="checkout__total"><dt>Total</dt><dd><?= $h(rc_money((int)$p['amount_cents'], $p['currency'])) ?></dd></div>
  </dl>
  <?php if ($p['status'] === 'PAID'): ?>
    <p>This order is already paid.</p><a class="btn" href="<?= $h($back) ?>">See your order</a>
  <?php else: ?>
  <p class="checkout__note">This page stands in for the card payment page while the payment provider is being set up. On launch, you'll pay with your card on a secure page of the payment provider.</p>
  <form method="post" class="checkout__actions">
    <input type="hidden" name="p" value="<?= $h($pid) ?>"><input type="hidden" name="s" value="<?= $h($sig) ?>">
    <button class="btn" name="result" value="pay" type="submit">Pay <?= $h(rc_money((int)$p['amount_cents'], $p['currency'])) ?> (test)</button>
    <button class="btn btn--ghost" name="result" value="fail" type="submit">Simulate a declined card</button>
  </form>
  <a class="checkout__back" href="<?= $h($back) ?>">Cancel and return to your order</a>
  <?php endif; ?>
</main>
</body></html>
