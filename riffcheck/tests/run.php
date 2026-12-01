<?php
declare(strict_types=1);

// Riff Check tests: business rules end to end against a throwaway storage folder.
// Run: php riffcheck/tests/run.php   (needs ffmpeg/ffprobe; creates its own test videos)

$tmp = sys_get_temp_dir() . '/rc-test-' . bin2hex(random_bytes(4));
mkdir($tmp, 0777, true);
putenv("RC_STORAGE=$tmp");
putenv('RC_PAYMENT_METHODS=mock,usdt_trc20');
putenv('RC_USDT_ADDRESS=TEunwGUHGjVZJ47eZznSh3EbRPn1q1Ra4p');
putenv('RC_BASE_URL=https://riffcheck.test');
putenv('RC_DISABLE_RATE_LIMIT=1');
putenv('RC_SYNC_PREVIEW=0');
require __DIR__ . '/../src/bootstrap.php';

$pass = 0; $fail = 0;
function ok(bool $c, string $name): void { global $pass, $fail; if ($c) { $pass++; echo "  ✓ $name\n"; } else { $fail++; echo "  ✗ $name\n"; } }
function throws(callable $f, string $name, string $contains = ''): void
{
    try { $f(); ok(false, $name . ' (no exception)'); }
    catch (Throwable $e) { ok($contains === '' || str_contains($e->getMessage(), $contains), $name . ($contains && !str_contains($e->getMessage(), $contains) ? ' — got: ' . $e->getMessage() : '')); }
}
function video(string $name, string $args): string
{
    $f = sys_get_temp_dir() . "/rc-vid-$name";
    if (!is_file($f)) exec("ffmpeg -v error -y $args " . escapeshellarg($f), $o, $c);
    return $f;
}
$good = video('good.mp4', '-f lavfi -i testsrc=size=320x240:rate=15 -f lavfi -i sine=frequency=220 -t 8 -c:v libx264 -pix_fmt yuv420p -c:a aac -shortest');
$mov = video('good.mov', '-f lavfi -i testsrc=size=320x240:rate=15 -f lavfi -i sine -t 5 -c:v libx264 -pix_fmt yuv420p -c:a aac -shortest -f mov');
$silent = video('silent.mp4', '-f lavfi -i testsrc=size=320x240:rate=15 -t 5 -c:v libx264 -pix_fmt yuv420p');
$minute = video('one-minute.mp4', '-f lavfi -i testsrc=size=160x120:rate=5 -f lavfi -i sine -t 60 -c:v libx264 -preset ultrafast -c:a aac -shortest');
$long = video('one-minute-one-second.mp4', '-f lavfi -i testsrc=size=160x120:rate=5 -f lavfi -i sine -t 61 -c:v libx264 -preset ultrafast -c:a aac -shortest');
$fake = sys_get_temp_dir() . '/rc-vid-fake.mp4'; file_put_contents($fake, str_repeat('not a video ', 100));
$truncated = sys_get_temp_dir() . '/rc-vid-trunc.mp4'; file_put_contents($truncated, substr((string)file_get_contents($good), 0, (int)(filesize($good) * 0.4)));

function form(array $over = []): array
{
    return array_replace_recursive(['type' => 'catalog', 'riffId' => 1, 'name' => 'John', 'email' => 'john@example.com',
        'problem' => 'My palm muting sounds messy on the chug.', 'consent' => ['own' => 1, 'format' => 1, 'privacy' => 1]], $over);
}
function upload(array $order, string $file, int $chunk = 65536): array
{
    $o = rc_one('SELECT * FROM orders WHERE id = ?', [$order['id']]);
    $b = rc_upload_begin($o, 'customer_video', filesize($file), 'video/mp4');
    $a = rc_one('SELECT * FROM media_assets WHERE id = ?', [$b['assetId']]);
    $data = (string)file_get_contents($file);
    $off = 0;
    while ($off < strlen($data)) $off = rc_upload_chunk($a, $off, substr($data, $off, $chunk));
    return rc_upload_finish($a);
}
function order_row(int $id): array { return rc_one('SELECT * FROM orders WHERE id = ?', [$id]); }
function mock_event(array $payment, string $type, ?string $eventId = null, ?int $amount = null): string
{
    $body = json_encode(['id' => $eventId ?? 'evt_' . bin2hex(random_bytes(4)), 'type' => $type, 'payment_id' => $payment['provider_payment_id'],
        'amount_cents' => $amount ?? (int)$payment['amount_cents'], 'currency' => $payment['currency']]);
    $e = (new RcMockPaymentProvider())->parseWebhook(['X-Mock-Signature' => RcMockPaymentProvider::sign($body, time())], $body);
    return rc_payments_apply_event('mock', $e);
}

echo "Form validation\n";
throws(fn() => rc_create_order(form(['email' => 'nope'])), 'bad email is rejected', 'highlighted');
throws(fn() => rc_create_order(form(['consent' => ['own' => 0]])), 'missing consent is rejected');
throws(fn() => rc_create_order(form(['riffId' => 999])), 'unknown riff is rejected');
throws(fn() => rc_create_order(form(['problem' => str_repeat('a', 501)])), 'problem over 500 characters is rejected');
throws(fn() => rc_create_order(form(['type' => 'custom', 'custom' => ['artist' => 'AC/DC']])), 'custom without song and link is rejected');
rc_exec('UPDATE riffs SET is_available = 0 WHERE id = 2');
throws(fn() => rc_create_order(form(['riffId' => 2])), 'hidden riff cannot be ordered');
rc_exec('UPDATE riffs SET is_available = 1 WHERE id = 2');

echo "Upload validation (server side, by content)\n";
$o1 = rc_create_order(form());
ok(order_row($o1['id'])['commercial_status'] === 'DRAFT' && order_row($o1['id'])['amount_cents'] == rc_price_cents(), 'order created as DRAFT with server price');
ok(preg_match('/^RC-\d{6}$/', $o1['number']) === 1, 'public order number looks like RC-000101');
$a = upload($o1, $fake);
ok($a['validation_status'] === 'INVALID' && str_contains($a['validation_error'], 'MP4'), 'text file named .mp4 is refused');
ok(order_row($o1['id'])['upload_status'] === 'INVALID', 'upload_status INVALID');
$a = upload($o1, $silent);
ok($a['validation_status'] === 'INVALID' && str_contains($a['validation_error'], 'no sound'), 'video without sound is refused');
$a = upload($o1, $long);
ok($a['validation_status'] === 'INVALID' && str_contains($a['validation_error'], '1 minute'), 'customer video at 61 seconds is refused');
$a = upload($o1, $minute);
ok($a['validation_status'] === 'VALID' && (float)$a['duration'] === 60.0, 'customer video at 60 seconds is accepted');
ok(rc_probe_video($long, RC_MAX_RESPONSE_DURATION)['ok'], 'the owner can still send a response longer than 1 minute');
$a = upload($o1, $truncated);
ok($a['validation_status'] === 'INVALID', 'truncated video is refused');
throws(fn() => rc_upload_begin(order_row($o1['id']), 'customer_video', 300 * 1024 * 1024, 'video/mp4'), 'file over 200 MB is refused before upload', '200 MB');
$a = upload($o1, $mov);
ok($a['validation_status'] === 'VALID' && str_ends_with($a['storage_key'], '.mov'), 'MOV accepted and stored by detected type');
$a = upload($o1, $good);
ok($a['validation_status'] === 'VALID' && abs((float)$a['duration'] - 8) < 0.5, 'replacement MP4 accepted, duration measured');
ok(count(rc_all('SELECT id FROM media_assets WHERE order_id = ? AND is_current = 1 AND asset_type = ?', [$o1['id'], 'customer_video'])) === 1, 'only the latest video is current');
ok(!is_dir(rc_storage('media')) || !glob(rc_storage('media') . '/*/*.part'), 'no partial files left behind');

echo "Resumable upload\n";
$o2 = rc_create_order(form(['email' => 'amy@example.com', 'name' => 'Amy']));
$b = rc_upload_begin(order_row($o2['id']), 'customer_video', filesize($good), 'video/mp4');
$asset = rc_one('SELECT * FROM media_assets WHERE id = ?', [$b['assetId']]);
$data = (string)file_get_contents($good);
$r1 = rc_upload_chunk($asset, 0, substr($data, 0, 50000));
$r2 = rc_upload_chunk($asset, 0, substr($data, 0, 50000));
ok($r1 === 50000 && $r2 === 50000, 'repeated chunk after a retry is ignored');
throws(fn() => rc_upload_chunk($asset, 90000, 'x'), 'chunk with a gap is refused', 'Retry from 50000');
ok(rc_upload_received($asset) === 50000, 'status reports where to resume');
$off = 50000; while ($off < strlen($data)) $off = rc_upload_chunk($asset, $off, substr($data, $off, 40000));
ok(rc_upload_finish($asset)['validation_status'] === 'VALID', 'resumed upload completes and validates');

echo "Checkout and payment confirmation\n";
throws(fn() => rc_transition($o1['id'], 'production_status', 'READY_FOR_REVIEW'), 'production cannot start before payment', 'before payment');
$r = rc_submit_order(order_row($o1['id']), 'mock');
ok($r['next'] === 'checkout' && str_starts_with($r['url'], '/pay/mock.php?p=mock_'), 'catalog order goes to hosted checkout');
ok(order_row($o1['id'])['commercial_status'] === 'AWAITING_PAYMENT', 'order is AWAITING_PAYMENT');
$r2 = rc_start_checkout(order_row($o1['id']), 'mock');
ok($r2['url'] === $r['url'], 'double click reuses the same checkout');
$p1 = rc_one('SELECT * FROM payments WHERE order_id = ?', [$o1['id']]);
throws(function () use ($p1) {
    $body = json_encode(['id' => 'evt_x', 'type' => 'paid', 'payment_id' => $p1['provider_payment_id'], 'amount_cents' => 2900, 'currency' => 'USD']);
    (new RcMockPaymentProvider())->parseWebhook(['X-Mock-Signature' => 't=' . time() . ',v1=' . str_repeat('0', 64)], $body);
}, 'webhook with a wrong signature is rejected', 'Bad signature');
throws(function () use ($p1) {
    $body = '{"id":"e","type":"paid","payment_id":"x"}';
    (new RcMockPaymentProvider())->parseWebhook(['X-Mock-Signature' => RcMockPaymentProvider::sign($body, time() - 3600)], $body);
}, 'old (replayed) signature is rejected', 'Stale');
ok(mock_event($p1, 'paid', null, 100) === 'ignored' && order_row($o1['id'])['commercial_status'] === 'AWAITING_PAYMENT', 'payment with the wrong amount does not mark the order paid');
$p1 = rc_one('SELECT * FROM payments WHERE id = ?', [$p1['id']]);
rc_exec("UPDATE payments SET status = 'CREATED' WHERE id = ?", [$p1['id']]);
ok(mock_event($p1, 'paid', 'evt_paid_1') === 'applied', 'signed paid event is applied');
$or = order_row($o1['id']);
ok($or['commercial_status'] === 'PAID' && $or['production_status'] === 'READY_FOR_REVIEW' && $or['due_at'], 'order PAID, in the queue, with a due date');
ok(mock_event($p1, 'paid', 'evt_paid_1') === 'duplicate', 'same webhook again is a duplicate');
ok(mock_event($p1, 'paid', 'evt_paid_2') === 'duplicate', 'second paid event for the same payment changes nothing');
ok((int)rc_one("SELECT COUNT(*) c FROM notifications WHERE dedupe_key LIKE ?", ['mail:cust:confirmed:' . $o1['id']])['c'] === 1, 'customer confirmation sent exactly once');
ok((int)rc_one("SELECT COUNT(*) c FROM notifications WHERE dedupe_key = ?", ['tg:paid:' . $o1['id']])['c'] === 1, 'owner notified exactly once');
ok((int)rc_one("SELECT COUNT(*) c FROM notifications WHERE dedupe_key = ?", ['tg:checkout:' . $o1['id']])['c'] === 1, 'owner told once that checkout started (before payment)');
$tgOut = implode("\n", array_map('file_get_contents', glob(rc_storage('outbox') . '/*telegram*')));
ok(str_contains($tgOut, 'CHECKOUT STARTED') && str_contains($tgOut, '<' . rc_order_full((int)$o1['id'])['customer_email'] . '>'), 'owner alerts include the customer email (to follow up)');
$mail = rc_one("SELECT * FROM notifications WHERE dedupe_key LIKE 'mail:cust:confirmed:%'");
ok($mail['subject'] === 'Your Riff Check is confirmed', 'confirmation subject as specified');
$out = implode("\n", array_map('file_get_contents', glob(rc_storage('outbox') . '/*telegram*')));
ok(str_contains($out, 'NEW RIFF CHECK') && !str_contains($out, 'media.php'), 'owner message has no public video link');

echo "Failed payment\n";
$r = rc_submit_order(order_row($o2['id']), 'mock');
$p2 = rc_one('SELECT * FROM payments WHERE order_id = ?', [$o2['id']]);
ok(mock_event($p2, 'failed') === 'applied' && order_row($o2['id'])['commercial_status'] === 'AWAITING_PAYMENT', 'declined card leaves the order payable');
$r3 = rc_start_checkout(order_row($o2['id']), 'mock');
ok($r3['url'] !== $r['url'], 'retry creates a fresh checkout');

echo "Weekly capacity\n";
rc_set_setting('weekly_capacity', '3');
$cap = rc_capacity();
ok($cap['used'] === 1 && $cap['reserved'] === 1 && $cap['left'] === 1, 'paid + checkout in progress count against capacity');
$o3 = rc_create_order(form(['email' => 'c@example.com']));
upload($o3, $good);
rc_submit_order(order_row($o3['id']), 'mock');
ok(!rc_capacity()['open'], 'capacity reached → closed');
throws(fn() => rc_create_order(form(['email' => 'd@example.com'])), 'new catalog order refused when full', 'full');
rc_set_setting('accepting_orders', '0');
ok(!rc_capacity()['open'] && rc_capacity()['left'] === 0, 'pause closes orders');
throws(fn() => rc_create_order(form(['type' => 'custom', 'email' => 'e@example.com', 'custom' => ['artist' => 'AC/DC', 'title' => 'Thunderstruck', 'reference_url' => 'youtube.com/watch?v=1']])), 'pause also stops custom requests', 'paused');
rc_set_setting('accepting_orders', '1');
rc_set_setting('weekly_capacity', '20');

echo "Custom riff: no payment before approval\n";
$c = rc_create_order(form(['type' => 'custom', 'email' => 'f@example.com', 'custom' => ['artist' => 'AC/DC', 'title' => 'Thunderstruck', 'section' => 'intro tapping', 'reference_url' => 'youtube.com/watch?v=v2AC41dglnM', 'timecode' => '0:10']]));
upload($c, $good);
$r = rc_submit_order(order_row($c['id']), 'mock');
ok($r['next'] === 'order' && order_row($c['id'])['commercial_status'] === 'AWAITING_APPROVAL', 'custom request waits for approval');
ok(!rc_one('SELECT id FROM payments WHERE order_id = ?', [$c['id']]), 'no payment created for a custom request');
throws(fn() => rc_start_checkout(order_row($c['id']), 'mock'), 'custom request cannot be paid before approval');
ok(rc_one("SELECT id FROM notifications WHERE dedupe_key = ?", ['tg:custom:' . $c['id']]) !== null, 'owner notified about the request');
rc_custom_decision($c['id'], 'clarify', ['message' => 'Which tuning do you use?']);
rc_customer_reply(order_row($c['id']), 'Standard E tuning');
ok(str_contains(order_row($c['id'])['customer_problem'], 'Standard E'), 'customer answer stored');
rc_custom_decision($c['id'], 'price', ['price' => '45', 'message' => 'Tapping section needs extra prep.']);
ok(order_row($c['id'])['commercial_status'] === 'AWAITING_PAYMENT' && order_row($c['id'])['amount_cents'] == 4500, 'custom price set → awaiting payment');
$r = rc_start_checkout(order_row($c['id']), 'mock');
$pc = rc_one('SELECT * FROM payments WHERE order_id = ?', [$c['id']]);
ok((int)$pc['amount_cents'] === 4500, 'checkout uses the server-side custom price');
mock_event($pc, 'paid');
ok(order_row($c['id'])['commercial_status'] === 'PAID', 'custom order paid after approval');
$d = rc_create_order(form(['type' => 'custom', 'email' => 'g@example.com', 'custom' => ['artist' => 'Yngwie', 'title' => 'Far Beyond the Sun', 'reference_url' => 'youtube.com/x']]));
upload($d, $good); rc_submit_order(order_row($d['id']));
rc_custom_decision($d['id'], 'decline', ['message' => 'Neoclassical shred is outside what I teach.']);
ok(order_row($d['id'])['commercial_status'] === 'DECLINED', 'declined request is closed');
throws(fn() => rc_start_checkout(order_row($d['id']), 'mock'), 'declined request cannot be paid');

echo "Production and delivery\n";
$id = $o1['id'];
rc_transition($id, 'production_status', 'IN_REVIEW', 'owner');
rc_transition($id, 'production_status', 'NEEDS_CLARIFICATION', 'owner');
ok(rc_can_replace_video(order_row($id)), 'customer may send a new video when asked');
upload(['id' => $id], $good);
ok(order_row($id)['production_status'] === 'READY_FOR_REVIEW', 'new video puts the order back in the queue');
throws(fn() => rc_transition($id, 'production_status', 'DELIVERED'), 'cannot jump to DELIVERED');
rc_transition($id, 'production_status', 'IN_REVIEW', 'owner');
rc_transition($id, 'production_status', 'RECORDING', 'owner');
$ob = rc_upload_begin(order_row($id), 'response_video', filesize($good), 'video/mp4');
$ra = rc_one('SELECT * FROM media_assets WHERE id = ?', [$ob['assetId']]);
rc_upload_chunk($ra, 0, (string)file_get_contents($good));
ok(rc_upload_finish($ra)['validation_status'] === 'VALID', 'response video uploaded');
rc_transition($id, 'production_status', 'READY_FOR_DELIVERY', 'owner');
rc_transition($id, 'production_status', 'DELIVERED', 'owner');
rc_notify_customer($id, 'delivered');
$pub = rc_public_order(order_row($id));
ok($pub['stage'] === 'delivered' && str_contains($pub['response']['url'], 'a=response'), 'customer page shows the delivered video');
ok(!isset($pub['internal_notes']) && !array_key_exists('diagnosis', $pub), 'customer view has no internal notes');
ok(!rc_can_replace_video(order_row($id)), 'video locked after delivery');
ok(rc_order_by_token(str_repeat('a', 48)) === null && rc_order_by_token('../../etc') === null, 'unknown or malformed token finds nothing');

echo "USDT (TRC-20)\n";
$u = rc_create_order(form(['email' => 'u@example.com']));
upload($u, $good);
$r = rc_submit_order(order_row($u['id']), 'usdt_trc20');
$pu = rc_one('SELECT * FROM payments WHERE order_id = ?', [$u['id']]);
ok($pu['currency'] === 'USDT' && $pu['amount_cents'] > rc_price_cents() && $pu['amount_cents'] < rc_price_cents() + 100, 'unique amount price+0.01…0.99 USDT');
ok(str_starts_with($r['url'], '/pay/usdt.php?p=usdt_'), 'customer goes to the USDT page');
$u2 = rc_create_order(form(['email' => 'u2@example.com']));
upload($u2, $good);
rc_submit_order(order_row($u2['id']), 'usdt_trc20');
$pu2 = rc_one('SELECT * FROM payments WHERE order_id = ?', [$u2['id']]);
ok($pu2['amount_cents'] !== $pu['amount_cents'], 'two open USDT payments never share an amount');
$fx = $tmp . '/trongrid.json';
$tx = fn($id, $cents, $to = 'TEunwGUHGjVZJ47eZznSh3EbRPn1q1Ra4p', $contract = RcUsdtProvider::CONTRACT) => ['transaction_id' => $id, 'to' => $to,
    'value' => (string)($cents * 10000), 'block_timestamp' => time() * 1000, 'token_info' => ['address' => $contract]];
file_put_contents($fx, json_encode(['data' => [
    $tx('tx_wrong_amount', $pu['amount_cents'] + 1),
    $tx('tx_wrong_token', $pu['amount_cents'], 'TEunwGUHGjVZJ47eZznSh3EbRPn1q1Ra4p', 'TXYZfakeTokenContractAddressAAAAAA'),
    $tx('tx_other_wallet', $pu['amount_cents'], 'TOtherWalletAddressAAAAAAAAAAAAAAA'),
]]));
putenv("RC_TRONGRID_FIXTURE=$fx");
ok(RcUsdtProvider::check() === 0 && order_row($u['id'])['commercial_status'] === 'AWAITING_PAYMENT', 'near misses (amount, token, wallet) do not pay the order');
file_put_contents($fx, json_encode(['data' => [$tx('tx_good', $pu['amount_cents'])]]));
ok(RcUsdtProvider::check() === 1 && order_row($u['id'])['commercial_status'] === 'PAID', 'exact amount to the wallet pays the order');
rc_exec("UPDATE payments SET status = 'CREATED' WHERE id = ?", [$pu2['id']]);
rc_exec('UPDATE payments SET amount_cents = ? WHERE id = ?', [$pu['amount_cents'], $pu2['id']]);
ok(RcUsdtProvider::check() === 0 && order_row($u2['id'])['commercial_status'] === 'AWAITING_PAYMENT', 'one transaction can pay only one order');
putenv('RC_TRONGRID_FIXTURE');
$c20 = rc_create_order(form(['type' => 'custom', 'email' => 'c20@example.com', 'custom' => ['artist' => 'AC/DC', 'title' => 'Jailbreak', 'reference_url' => 'youtube.com/x']]));
upload($c20, $good); rc_submit_order(order_row($c20['id']));
rc_custom_decision($c20['id'], 'price', ['price' => '20']);
throws(fn() => rc_start_checkout(order_row($c20['id']), 'usdt_trc20'), 'USDT price 20 (RiffKiller\'s) is refused for a custom price', 'cannot be paid in USDT');

echo "Manual payment and refund\n";
rc_exec("UPDATE orders SET amount_cents = 2900 WHERE id = ?", [$u2['id']]);
ok(rc_mark_paid_manually($u2['id'], 'tx abc, 29.00 arrived') === 'applied' && order_row($u2['id'])['commercial_status'] === 'PAID', 'owner can record a payment by hand');
rc_transition($u2['id'], 'commercial_status', 'REFUNDED', 'owner');
ok(order_row($u2['id'])['commercial_status'] === 'REFUNDED', 'refund recorded');

echo "Catalog seed upgrade\n";
ok((int)rc_one('SELECT COUNT(*) c FROM riffs')['c'] === 220, 'classic rock catalog seeded (220 riffs)');
$groupSizes = rc_all('SELECT COUNT(*) c FROM riffs GROUP BY artist HAVING COUNT(*) >= 3');
ok(count($groupSizes) === 10 && array_sum(array_column($groupSizes, 'c')) === 200 && min(array_column($groupSizes, 'c')) === 20, 'ten artist groups each have 20 riffs');
ok(!rc_one("SELECT id FROM riffs WHERE artist IN ('Metallica','Slayer','Megadeth','Pantera')"), 'no metal bands in the catalog');
ok((int)rc_one("SELECT COUNT(*) c FROM riffs WHERE difficulty IN ('Beginner', 'Intermediate', 'Advanced')")['c'] === 220, 'all seeded riffs have a difficulty rating');
rc_exec("UPDATE riffs SET title = 'Edited by Mike', difficulty = '', is_available = 0 WHERE slug = 'paranoid'");
rc_exec("UPDATE riffs SET difficulty = '' WHERE slug = 'smoke-on-the-water'");
rc_exec("UPDATE riffs SET difficulty = 'Custom rating' WHERE slug = 'black-dog'");
rc_exec("DELETE FROM riffs WHERE slug = 'just-got-paid'");
rc_set_setting('seed_version', '3');
rc_seed(rc_db());
ok(rc_one("SELECT id FROM riffs WHERE slug = 'just-got-paid'") !== null, 'missing riffs are added on upgrade');
ok(rc_one("SELECT title, is_available FROM riffs WHERE slug = 'paranoid'") == ['title' => 'Edited by Mike', 'is_available' => 0], 'owner edits are kept on upgrade');
ok(rc_one("SELECT difficulty FROM riffs WHERE slug = 'smoke-on-the-water'")['difficulty'] === 'Beginner', 'upgrade fills a blank level for a matching passage');
ok(rc_one("SELECT difficulty FROM riffs WHERE slug = 'black-dog'")['difficulty'] === 'Custom rating', 'upgrade preserves an existing level');
ok(rc_one("SELECT difficulty FROM riffs WHERE slug = 'paranoid'")['difficulty'] === '', 'upgrade skips a changed passage');
rc_exec("UPDATE riffs SET title = 'Paranoid', is_available = 1 WHERE slug = 'paranoid'");

echo "Analytics and helpers\n";
rc_track('landing_viewed', 'instagram'); rc_track('landing_viewed', 'instagram'); rc_track('not_an_event');
ok((int)rc_one("SELECT count FROM analytics WHERE name = 'landing_viewed' AND source = 'instagram'")['count'] === 2, 'daily counters by source');
ok(!rc_one("SELECT * FROM analytics WHERE name = 'not_an_event'"), 'unknown events are ignored');
ok(gmdate('D', rc_add_business_days(gmmktime(12, 0, 0, 11, 27, 2026), 3)) === 'Wed', 'Friday + 3 business days = Wednesday');
ok(rc_delete_order_media($d['id']) >= 1 && !is_dir(rc_storage('media/' . $d['id'])), 'videos can be deleted on request');

echo "Russian customer\n";
$ru = rc_create_order(form(['email' => 'ivan@example.com', 'name' => 'Иван', 'lang' => 'ru']));
upload($ru, $good);
rc_submit_order(order_row($ru['id']), 'mock');
mock_event(rc_one('SELECT * FROM payments WHERE order_id = ?', [$ru['id']]), 'paid');
$m = rc_one("SELECT * FROM notifications WHERE dedupe_key = ?", ['mail:cust:confirmed:' . $ru['id']]);
ok($m && $m['subject'] === 'Ваш Riff Check подтверждён', 'Russian order gets a Russian email');

echo "lava.top (fake API on localhost)\n";
$srv = $tmp . '/lava'; mkdir($srv);
file_put_contents($srv . '/router.php', <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); $q = $_GET;
header('Content-Type: application/json');
if (($_SERVER['HTTP_X_API_KEY'] ?? '') !== 'k') { http_response_code(401); exit('{}'); }
if ($p === '/api/v2/products') {
  $items = [['type' => 'PRODUCT', 'data' => ['id' => 'visible-1', 'offers' => [['id' => 'offer-visible']]]]];
  if (($q['feedVisibility'] ?? '') === 'ALL') $items[] = ['type' => 'PRODUCT', 'data' => ['id' => 'prod-hidden', 'type' => 'CONSULTATION', 'offers' => [['id' => 'offer-main']]]];
  exit(json_encode(['items' => $items]));
}
if ($p === '/api/v3/invoice') {
  $b = json_decode(file_get_contents('php://input'), true);
  if ($b['email'] === 'seller@example.com') { http_response_code(400); exit(json_encode(['error' => 'Incorrect email to purchase'])); }
  $amt = $b['offerId'] === 'offer-main' ? 49 : 19;
  exit(json_encode(['id' => 'contract-' . substr(md5($b['email']), 0, 6), 'status' => 'in-progress', 'amountTotal' => ['amount' => $amt, 'currency' => 'USD'], 'paymentUrl' => 'https://pay.lava.example/x']));
}
if (preg_match('~^/api/v2/invoices/(.+)$~', $p, $m)) exit(json_encode(['id' => $m[1], 'status' => file_exists(__DIR__ . '/paid') ? 'COMPLETED' : 'IN_PROGRESS']));
http_response_code(404); echo '{}';
PHP);
$port = 18000 + random_int(0, 999);
$proc = proc_open(['php', '-S', "127.0.0.1:$port", $srv . '/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
usleep(400000);
putenv("RC_LAVA_API_BASE=http://127.0.0.1:$port");
putenv('RC_LAVA_API_KEY=k');
putenv('RC_LAVA_PRODUCT_ID=prod-hidden');
putenv('RC_PAYMENT_METHODS=lava,usdt_trc20');
ok(RcLavaProvider::offerId() === 'offer-main', 'link-only (hidden) product found, offer id resolved');
ok(rc_payment_methods()[0] === 'lava', 'card payment becomes available');
$l = rc_create_order(form(['email' => 'lava@example.com']));
upload($l, $good);
$r = rc_submit_order(order_row($l['id']), 'lava');
ok($r['url'] === 'https://pay.lava.example/x', 'customer is sent to the lava.top payment page');
ok(RcLavaProvider::check((int)$l['id']) === 0 && order_row($l['id'])['commercial_status'] === 'AWAITING_PAYMENT', 'returning from lava.top before payment does not mark paid');
touch($srv . '/paid');
ok(RcLavaProvider::check((int)$l['id']) === 1 && order_row($l['id'])['commercial_status'] === 'PAID', 'COMPLETED invoice from lava.top marks the order paid');
ok(RcLavaProvider::check() === 0, 'checking again changes nothing');
rc_set_setting('lava_offer_for_prod-hidden', 'offer-19');
$l2 = rc_create_order(form(['email' => 'lava2@example.com']));
upload($l2, $good);
throws(fn() => rc_submit_order(order_row($l2['id']), 'lava'), 'lava.top price different from ours → checkout refused', 'temporarily unavailable');
rc_set_setting('lava_offer_for_prod-hidden', 'offer-main');
echo "Single price (the \$5 test price was removed 30.11)\n";
$s5 = rc_create_order(form(['email' => 'stuck5@example.com']));
upload($s5, $good);
rc_exec('UPDATE orders SET amount_cents = 500 WHERE id = ?', [$s5['id']]);
$r = rc_submit_order(order_row($s5['id']), 'lava');
ok((int)order_row($s5['id'])['amount_cents'] === rc_price_cents() && $r['url'] === 'https://pay.lava.example/x', 'a draft left at $5 is charged the current price at checkout');
$s6 = rc_create_order(form(['email' => 'stuck6@example.com']));
upload($s6, $good);
rc_submit_order(order_row($s6['id']), 'lava');
rc_exec('UPDATE orders SET amount_cents = 500 WHERE id = ?', [$s6['id']]);
rc_start_checkout(order_row($s6['id']), 'lava');
$p6 = rc_one('SELECT amount_cents FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$s6['id']]);
ok((int)order_row($s6['id'])['amount_cents'] === rc_price_cents() && (int)$p6['amount_cents'] === rc_price_cents(), 'an order awaiting payment at $5 gets a new checkout at the current price on retry');
ok(!str_contains((string)file_get_contents(__DIR__ . '/../public/index.html'), 'discountBtn') && !str_contains((string)file_get_contents(__DIR__ . '/../src/payments.php'), '8136fb3b'), 'no $5 button and no $5 offer left in the code');
$sx = rc_create_order(form(['email' => 'seller@example.com']));
upload($sx, $good);
throws(fn() => rc_submit_order(order_row($sx['id']), 'lava'), 'lava.top refusing the email gives a clear message', 'did not accept this email');
proc_terminate($proc);
putenv('RC_PAYMENT_METHODS=mock,usdt_trc20');

echo "\nLeads and payment reminders\n";
$m1 = rc_create_order(form(['email' => 'optin@example.com', 'marketing' => true]));
$m2 = rc_create_order(form(['email' => 'nooptin@example.com']));
ok(rc_order_full($m1['id'])['marketing_opt_in_at'] !== null && rc_order_full($m2['id'])['marketing_opt_in_at'] === null, 'offers opt-in is stored only when the optional box is ticked');
upload($m2, $good);
rc_submit_order(order_row($m2['id']), 'mock');
$start = rc_one('SELECT MIN(created_at) s FROM payments WHERE order_id = ?', [$m2['id']])['s'];
ok(rc_send_payment_reminders(strtotime($start) + 3600) === 0, 'no reminder within the first 24 hours');
ok(rc_send_payment_reminders(strtotime($start) + 90000) >= 1 && order_row($m2['id'])['reminder_sent_at'] !== null, 'one reminder 24 hours after an unpaid checkout');
ok(rc_send_payment_reminders(strtotime($start) + 100000) === 0, 'the reminder is sent only once');
ok(rc_one("SELECT id FROM notifications WHERE dedupe_key = ?", ['mail:cust:pay_reminder:' . $m2['id']]) !== null, 'reminder email goes to the customer');
rc_exec("UPDATE payments SET created_at = '2026-11-28T10:00:00Z' WHERE order_id = ?", [$m2['id']]);
rc_exec('UPDATE orders SET reminder_sent_at = NULL WHERE id = ?', [$m2['id']]);
ok(rc_send_payment_reminders(strtotime('2026-11-29T12:00:00Z')) === 0, 'orders from before the feature are not reminded automatically');
rc_send_payment_reminder((int)$m2['id'], 'owner');
ok(order_row($m2['id'])['reminder_sent_at'] !== null, 'owner can send a reminder by hand');
throws(fn() => rc_send_payment_reminder((int)$m1['id'], 'owner'), 'no reminder for an order that never reached payment', 'Only unpaid');

echo "\nPay now, video later\n";
$pl = rc_create_order(form(['email' => 'later@example.com']));
throws(fn() => rc_submit_order(order_row($pl['id']), 'mock'), 'without the flag a catalog order still needs the video first', 'Upload your video');
$r = rc_submit_order(order_row($pl['id']), 'mock', true);
ok(!empty($r['url']), 'catalog order can go to payment before the video');
$ppl = rc_one('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$pl['id']]);
ok(mock_event($ppl, 'paid', 'evt_later_1') === 'applied', 'payment without video is applied');
$or = order_row($pl['id']);
ok($or['commercial_status'] === 'PAID' && $or['production_status'] === 'NOT_STARTED' && $or['due_at'] === null, 'paid without video: not in the queue, no due date yet');
ok(rc_customer_stage(rc_order_full((int)$pl['id'])) === 'upload_video' && rc_can_replace_video($or), 'customer sees the upload step and may upload');
ok(rc_one("SELECT id FROM notifications WHERE dedupe_key = ?", ['mail:cust:confirmed_novideo:' . $pl['id']]) !== null, 'confirmation email asks for the video');
ok(rc_send_upload_reminders(strtotime($or['paid_at']) + 3600) === 0, 'no upload reminder on day 1');
ok(rc_send_upload_reminders(strtotime($or['paid_at']) + 2 * 86400 + 60) === 1, 'upload reminder on day 2');
ok(rc_send_upload_reminders(strtotime($or['paid_at']) + 3 * 86400) === 0, 'day-2 reminder only once');
ok(rc_send_upload_reminders(strtotime($or['paid_at']) + 5 * 86400 + 60) === 1, 'second reminder on day 5');
upload($pl, $good);
$or = order_row($pl['id']);
ok($or['production_status'] === 'READY_FOR_REVIEW' && $or['due_at'] !== null && strtotime($or['due_at']) > time(), 'video after payment: in the queue, due date counted from now');
ok(rc_one("SELECT id FROM notifications WHERE dedupe_key LIKE 'tg:videoafterpay:%'") !== null, 'owner told the video arrived');
$cl = rc_create_order(form(['type' => 'custom', 'riffId' => 0, 'email' => 'customlater@example.com', 'custom' => ['artist' => 'X', 'title' => 'Y', 'reference_url' => 'https://example.com/v']]));
throws(fn() => rc_submit_order(order_row($cl['id']), null, true), 'custom requests still need the video', 'Upload your video');

echo "\nOwn visits are not counted\n";
$before = (int)(rc_one("SELECT SUM(count) c FROM analytics WHERE name = 'landing_viewed'")['c'] ?? 0);
$_SERVER['HTTP_X_RC_INTERNAL'] = '1'; rc_track('landing_viewed'); unset($_SERVER['HTTP_X_RC_INTERNAL']);
ok((int)(rc_one("SELECT SUM(count) c FROM analytics WHERE name = 'landing_viewed'")['c'] ?? 0) === $before, 'a visit marked as the owner\'s is not counted');
rc_track('landing_viewed');
ok((int)(rc_one("SELECT SUM(count) c FROM analytics WHERE name = 'landing_viewed'")['c'] ?? 0) === $before + 1, 'a normal visit is counted');
ok(!str_contains((string)file_get_contents(__DIR__ . '/../public/js/rc.js'), "track('upload_completed')") && !str_contains((string)file_get_contents(__DIR__ . '/../public/js/rc.js'), "track('upload_started')"), 'uploads are counted once (server only)');

echo "\nSEO\n";
$sm = (string)file_get_contents(__DIR__ . '/../public/sitemap.xml');
preg_match_all('~<loc>https://riffcheck\.riffkiller\.fun(/[^<]*)</loc>~', $sm, $mm);
$missing = array_filter($mm[1], fn($u) => !is_file(__DIR__ . '/../public' . ($u === '/' || str_ends_with($u, '/') ? $u . 'index.html' : $u)));
ok(count($mm[1]) >= 5 && !$missing, 'every sitemap URL is a real page');
preg_match('~<script type="application/ld\+json">(.*?)</script>~s', (string)file_get_contents(__DIR__ . '/../public/index.html'), $ldm);
$ld = json_decode($ldm[1] ?? '', true);
ok(is_array($ld) && $ld[0]['offers']['price'] === (string)(rc_price_cents() / 100), 'structured data is valid JSON and shows the real price');

echo "\nData ops\n";
$t1 = rc_create_order(form(['email' => 'dataop@mailinator.com']));
$ops = rc_all("SELECT name FROM sqlite_master WHERE type='table' AND name='data_ops'");
ok(count($ops) === 1, 'data_ops table exists');

echo "\nOwner report\n";
$rep = rc_owner_report(time(), 7);
ok(str_contains($rep['text'], 'НОВЫЕ ЛИДЫ') && str_contains($rep['text'], 'optin@example.com') && str_contains($rep['text'], 'НЕ ОПЛАТИЛИ'), 'weekly report lists new leads and unpaid orders with emails');
ok(str_contains($rep['text'], 'согласен на предложения'), 'report shows who agreed to offers');
putenv('RC_REPORT_EMAIL=owner@example.com');
$mon = strtotime('next monday 06:00 UTC');
ok(str_starts_with(rc_send_owner_report($mon), 'sent (7 d)'), 'Monday report covers 7 days and is always sent');
ok(rc_send_owner_report($mon) !== 'quiet day, skipped' && (int)rc_one("SELECT COUNT(*) c FROM notifications WHERE dedupe_key LIKE 'mail:report:%'")['c'] === 1, 'the same day is not sent twice');
ok(rc_owner_report(time(), 1)['busy'] === true, 'a day with paid orders waiting for review counts as busy (report is sent)');
putenv('RC_REPORT_EMAIL');

echo "\n$pass passed, $fail failed\n";
exec('rm -rf ' . escapeshellarg($tmp));
exit($fail ? 1 : 0);
