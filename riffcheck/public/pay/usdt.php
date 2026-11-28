<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
rc_security_headers();
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

// USDT (TRC-20) payment page: exact amount, wallet address, QR code. The server checks the blockchain
// (cron every minute + this page asking every 20 s); the page never marks anything as paid by itself.

$pid = (string)($_GET['p'] ?? '');
$sig = (string)($_GET['s'] ?? '');
if (!preg_match('/^usdt_[a-f0-9]{16}$/', $pid) || !hash_equals(RcUsdtProvider::sig($pid), $sig)) { http_response_code(404); exit('Payment not found'); }
$p = rc_one("SELECT * FROM payments WHERE provider = 'usdt_trc20' AND provider_payment_id = ?", [$pid]);
if (!$p) { http_response_code(404); exit('Payment not found'); }
$o = rc_order_full((int)$p['order_id']);
$back = '/order.html?t=' . $o['access_token'];
if ($p['status'] === 'PAID' || $o['commercial_status'] === 'PAID') { header('Location: ' . $back . '&paid=1', true, 303); exit; }
$amount = sprintf('%d.%02d', intdiv((int)$p['amount_cents'], 100), (int)$p['amount_cents'] % 100);
$address = RcUsdtProvider::address();
$expires = strtotime($p['created_at']) + RcUsdtProvider::TTL;
$expired = time() > $expires + RcUsdtProvider::LATE_GRACE;
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex"><meta name="theme-color" content="#000000">
<title>Pay with USDT — Riff Check</title>
<link rel="stylesheet" href="/css/rc.css?v=20">
</head><body class="rc-plain">
<main class="checkout" data-token="<?= $h($o['access_token']) ?>" data-expires="<?= (int)$expires ?>">
  <a class="checkout__brand" translate="no" href="/">Riff Check</a>
  <h1 class="checkout__title">Pay with USDT</h1>
  <p class="checkout__lead">Order <?= $h($o['public_number']) ?> — <?= $h(rc_riff_label($o)) ?></p>

  <?php if ($expired): ?>
    <p class="notice notice--warn">This payment window has closed. If you already sent the USDT, don't worry — reply to your order email and I'll match it by hand. Otherwise start a new payment from your order page.</p>
    <a class="btn" href="<?= $h($back) ?>">Back to your order</a>
  <?php else: ?>
  <div class="usdt">
    <div class="usdt__qr" id="qr" aria-hidden="true"></div>
    <dl class="usdt__fields">
      <div>
        <dt>Send exactly</dt>
        <dd><span class="usdt__amount" id="amount"><?= $h($amount) ?></span> USDT
          <button class="copy" type="button" data-copy="<?= $h($amount) ?>">Copy</button></dd>
      </div>
      <div>
        <dt>Network</dt>
        <dd>Tron (TRC-20) only</dd>
      </div>
      <div>
        <dt>To this address</dt>
        <dd><code class="usdt__address"><?= $h($address) ?></code>
          <button class="copy" type="button" data-copy="<?= $h($address) ?>">Copy</button></dd>
      </div>
    </dl>
  </div>
  <ul class="usdt__rules">
    <li>The amount must match to the cent — that's how your payment is recognised. If your exchange takes a withdrawal fee, add it on top so <?= $h($amount) ?> arrives.</li>
    <li>Sending on another network (ERC-20, BEP-20) will not reach this address.</li>
    <li>Time left to send: <strong id="left">60:00</strong>. Confirmation usually takes 1–3 minutes after you send.</li>
  </ul>
  <p class="usdt__status" id="status" role="status">Waiting for your transfer…</p>
  <div class="checkout__actions">
    <button class="btn" type="button" id="check">I've sent it — check now</button>
    <a class="btn btn--ghost" href="<?= $h($back) ?>">Back to your order</a>
  </div>
  <?php endif; ?>
</main>
<script src="/js/qrcode.js?v=1"></script>
<script>
(function () {
  var main = document.querySelector('.checkout');
  var token = main.dataset.token, expires = +main.dataset.expires * 1000;
  var qrBox = document.getElementById('qr');
  if (qrBox && window.qrcode) {
    // Plain address in the QR: wallets fill in the network; the amount is typed by the customer.
    var qr = qrcode(0, 'M'); qr.addData(<?= json_encode($address) ?>); qr.make();
    qrBox.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 2, scalable: true });
  }
  document.querySelectorAll('.copy').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = b.dataset.copy;
      (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () {
        b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1500);
      }).catch(function () { window.prompt('Copy this:', t); });
    });
  });
  var left = document.getElementById('left'), status = document.getElementById('status');
  function tick() {
    if (!left) return;
    var s = Math.max(0, Math.round((expires - Date.now()) / 1000));
    left.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
  }
  setInterval(tick, 1000); tick();
  function check(manual) {
    if (manual) status.textContent = 'Checking the blockchain…';
    fetch('/api/order.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'check', token: token }) })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.commercial === 'PAID') { location.href = '/order.html?t=' + token + '&paid=1'; return; }
        status.textContent = manual ? 'Not arrived yet. Transfers usually confirm within 1–3 minutes — this page checks again by itself.' : 'Waiting for your transfer…';
      }).catch(function () { status.textContent = 'Connection problem. This page will keep trying.'; });
  }
  var btn = document.getElementById('check');
  if (btn) btn.addEventListener('click', function () { check(true); });
  if (status) setInterval(function () { check(false); }, 20000);
})();
</script>
</body></html>
