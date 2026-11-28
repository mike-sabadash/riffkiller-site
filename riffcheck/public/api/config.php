<?php
declare(strict_types=1);
require __DIR__ . '/_init.php';

// Public configuration for the landing page: price, slots and the available riffs. No private data.
$cap = rc_capacity();
$riffs = rc_all('SELECT id, artist, title, section, reference_url, difficulty FROM riffs WHERE is_available = 1 ORDER BY sort, id');
rc_json([
    'price' => rc_money(rc_price_cents(), rc_currency()),
    'priceCents' => rc_price_cents(),
    'currency' => rc_currency(),
    'turnaroundDays' => (int)rc_setting('turnaround_business_days'),
    'accepting' => $cap['accepting'],
    'open' => $cap['open'],
    'slotsLeft' => $cap['left'],
    'nextOpen' => $cap['nextOpen'],
    'testMode' => rc_test_mode(),
    'paymentMethods' => rc_payment_method_labels(),
    'riffs' => array_map(fn($r) => ['id' => (int)$r['id']] + $r, $riffs),
    'maxDurationSeconds' => (int)RC_MAX_DURATION,
    'maxUploadMb' => intdiv(RC_MAX_UPLOAD_BYTES, 1024 * 1024),
    'problemMax' => RC_PROBLEM_MAX,
]);
