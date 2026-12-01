<?php
declare(strict_types=1);

class RcInputError extends RuntimeException
{
    public array $fields;
    public function __construct(string $message, array $fields = [])
    {
        parent::__construct($message);
        $this->fields = $fields;
    }
}

const RC_PROBLEM_MAX = 500;

function rc_clean_text($v, int $max): string
{
    $s = is_string($v) ? $v : '';
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    $s = trim($s);
    return mb_substr($s, 0, $max);
}

function rc_clean_url($v): string
{
    $s = rc_clean_text($v, 500);
    if ($s === '') return '';
    if (!preg_match('~^https?://~i', $s)) $s = 'https://' . $s;
    return filter_var($s, FILTER_VALIDATE_URL) ? $s : '';
}

/** Validates the order form on the server; client checks are only a convenience. */
function rc_validate_order_input(array $in): array
{
    $err = [];
    $name = rc_clean_text($in['name'] ?? '', 60);
    $email = strtolower(rc_clean_text($in['email'] ?? '', 160));
    $type = ($in['type'] ?? '') === 'custom' ? 'custom' : 'catalog';
    $problem = rc_clean_text($in['problem'] ?? '', 2000);

    if (mb_strlen($name) < 1) $err['name'] = 'Enter your first name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err['email'] = 'Enter a valid email address.';
    if (mb_strlen($problem) < 10) $err['problem'] = 'Tell me a little about what is not working (at least a few words).';
    if (mb_strlen($problem) > RC_PROBLEM_MAX) $err['problem'] = 'Keep it under ' . RC_PROBLEM_MAX . ' characters.';

    $c = $in['consent'] ?? [];
    if (empty($c['own']) || empty($c['format']) || empty($c['privacy'])) {
        $err['consent'] = 'Please confirm all three points to continue.';
    }

    $riff = null;
    $custom = ['artist' => '', 'title' => '', 'section' => '', 'reference_url' => '', 'timecode' => ''];
    if ($type === 'catalog') {
        $riff = rc_one('SELECT * FROM riffs WHERE id = ? AND is_available = 1', [(int)($in['riffId'] ?? 0)]);
        if (!$riff) $err['riffId'] = 'Choose a riff from the list.';
    } else {
        $cu = $in['custom'] ?? [];
        $custom = [
            'artist' => rc_clean_text($cu['artist'] ?? '', 80),
            'title' => rc_clean_text($cu['title'] ?? '', 120),
            'section' => rc_clean_text($cu['section'] ?? '', 160),
            'reference_url' => rc_clean_url($cu['reference_url'] ?? ''),
            'timecode' => rc_clean_text($cu['timecode'] ?? '', 20),
        ];
        if ($custom['artist'] === '') $err['custom.artist'] = 'Enter the artist.';
        if ($custom['title'] === '') $err['custom.title'] = 'Enter the song.';
        if ($custom['reference_url'] === '') $err['custom.reference_url'] = 'Add a link to the original recording or a video.';
    }

    if ($err) throw new RcInputError('Please check the highlighted fields.', $err);

    $utm = $in['utm'] ?? [];
    return [
        'name' => $name, 'email' => $email, 'type' => $type, 'problem' => $problem,
        'riff' => $riff, 'custom' => $custom,
        'publish' => !empty($in['publish']) ? 1 : 0,
        'marketing' => !empty($in['marketing']),
        'lang' => ($in['lang'] ?? '') === 'ru' ? 'ru' : 'en',
        'utm' => [
            'source' => rc_clean_text($utm['source'] ?? '', 40),
            'medium' => rc_clean_text($utm['medium'] ?? '', 40),
            'campaign' => rc_clean_text($utm['campaign'] ?? '', 60),
        ],
    ];
}

function rc_create_order(array $in): array
{
    $d = rc_validate_order_input($in);
    if ($d['type'] === 'catalog') {
        $cap = rc_capacity();
        if (!$cap['open']) throw new RcInputError('full');
    } elseif (rc_setting('accepting_orders') !== '1') {
        throw new RcInputError('paused');
    }
    return rc_tx(function () use ($d) {
        $now = rc_now();
        rc_exec('INSERT INTO customers(name, email, created_at, marketing_opt_in_at) VALUES (?,?,?,?)', [$d['name'], $d['email'], $now, $d['marketing'] ? $now : null]);
        $customerId = (int)rc_db()->lastInsertId();
        $token = bin2hex(random_bytes(24));
        rc_exec('INSERT INTO orders (access_token, customer_id, riff_id, order_type, custom_artist, custom_title, custom_section,
                 custom_reference_url, custom_timecode, customer_problem, amount_cents, currency, consent_at, publish_permission, lang,
                 utm_source, utm_medium, utm_campaign, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $token, $customerId, $d['riff']['id'] ?? null, $d['type'],
            $d['custom']['artist'], $d['custom']['title'], $d['custom']['section'], $d['custom']['reference_url'], $d['custom']['timecode'],
            $d['problem'], rc_price_cents(), rc_currency(), $now, $d['publish'], $d['lang'],
            $d['utm']['source'], $d['utm']['medium'], $d['utm']['campaign'], $now, $now,
        ]);
        $id = (int)rc_db()->lastInsertId();
        $number = sprintf('RC-%06d', 100 + $id);
        rc_exec('UPDATE orders SET public_number = ? WHERE id = ?', [$number, $id]);
        rc_event($id, 'created', ['type' => $d['type']]);
        rc_log('order_created', ['order' => $number, 'type' => $d['type']]);
        return ['id' => $id, 'number' => $number, 'token' => $token];
    });
}

function rc_order_by_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) return null;
    return rc_one('SELECT * FROM orders WHERE access_token = ?', [$token]);
}

function rc_order_full(int $id): ?array
{
    return rc_one('SELECT o.*, c.name AS customer_name, c.email AS customer_email, c.marketing_opt_in_at,
        r.artist AS riff_artist, r.title AS riff_title, r.section AS riff_section, r.reference_url AS riff_reference_url
        FROM orders o JOIN customers c ON c.id = o.customer_id LEFT JOIN riffs r ON r.id = o.riff_id WHERE o.id = ?', [$id]);
}

function rc_riff_label(array $o): string
{
    if ($o['order_type'] === 'custom') {
        return trim($o['custom_artist'] . ' — ' . $o['custom_title'], ' —');
    }
    return trim(($o['riff_artist'] ?? '') . ' — ' . ($o['riff_title'] ?? ''), ' —');
}

function rc_order_url(array $o): string
{
    return rc_base_url() . '/order.html?t=' . $o['access_token'];
}

/** What the customer may see about their order. Never includes internal notes or diagnosis drafts. */
function rc_public_order(array $o): array
{
    $full = rc_order_full((int)$o['id']);
    $resp = rc_current_asset((int)$o['id'], 'response_video');
    $cust = rc_current_asset((int)$o['id'], 'customer_video');
    $delivered = $full['production_status'] === 'DELIVERED' && $resp && $resp['validation_status'] === 'VALID';
    $stage = rc_customer_stage($full);
    return [
        'number' => $full['public_number'],
        'name' => $full['customer_name'],
        'email' => $full['customer_email'],
        'type' => $full['order_type'],
        'riff' => rc_riff_label($full),
        'section' => $full['order_type'] === 'custom' ? $full['custom_section'] : ($full['riff_section'] ?? ''),
        'amount' => rc_money((int)$full['amount_cents'], $full['currency']),
        'commercial' => $full['commercial_status'],
        'upload' => $full['upload_status'],
        'production' => $full['production_status'],
        'stage' => $stage,
        'dueAt' => $full['due_at'],
        'paidAt' => $full['paid_at'],
        'ownerMessage' => $full['owner_message'],
        'canPay' => $full['commercial_status'] === 'AWAITING_PAYMENT' && ($full['upload_status'] === 'VALID' || $full['order_type'] === 'catalog'),
        'videoDays' => RC_VIDEO_LATER_DAYS,
        'canReplaceVideo' => rc_can_replace_video($full),
        'video' => $cust ? ['status' => $cust['validation_status'], 'error' => $cust['validation_error'], 'duration' => $cust['duration']] : null,
        'response' => $delivered ? [
            'url' => '/media.php?t=' . $full['access_token'] . '&a=response',
            'download' => '/media.php?t=' . $full['access_token'] . '&a=response&download=1',
            'message' => $full['response_message'],
        ] : null,
        'testMode' => rc_test_mode(),
        'paymentMethods' => rc_payment_method_labels(),
    ];
}

/** One plain-language stage for the customer's status page. */
function rc_customer_stage(array $o): string
{
    switch ($o['commercial_status']) {
        case 'DRAFT': return $o['upload_status'] === 'VALID' ? 'ready_to_submit' : 'needs_video';
        case 'AWAITING_APPROVAL': return 'awaiting_approval';
        case 'AWAITING_PAYMENT': return 'awaiting_payment';
        case 'DECLINED': return 'declined';
        case 'CANCELLED': return 'cancelled';
        case 'REFUNDED': return 'refunded';
    }
    if ($o['production_status'] === 'DELIVERED') return 'delivered';
    if ($o['production_status'] === 'NEEDS_CLARIFICATION') return 'needs_clarification';
    if ($o['upload_status'] === 'INVALID') return 'needs_video';
    if ($o['upload_status'] !== 'VALID') return 'upload_video';   // paid before the video
    return 'in_progress';
}

/**
 * Customer finished the form and the upload. Catalog orders go to checkout (if a slot is free);
 * custom requests wait for the owner's decision and are never charged before it.
 */
function rc_submit_order(array $o, ?string $method = null, bool $videoLater = false): array
{
    // Catalog orders may be paid before the video ("pay now, upload within 7 days", owner 30.11.2026).
    // Custom requests always need the video: the owner decides on it.
    $later = $videoLater && $o['order_type'] === 'catalog';
    if ($o['upload_status'] !== 'VALID' && !$later) throw new RcInputError('Upload your video first.');
    if ($o['order_type'] === 'custom') {
        if ($o['commercial_status'] === 'DRAFT') {
            rc_transition((int)$o['id'], 'commercial_status', 'AWAITING_APPROVAL', 'customer');
            rc_notify_custom_request((int)$o['id']);
            rc_notify_customer((int)$o['id'], 'custom_received');
        }
        return ['next' => 'order', 'url' => '/order.html?t=' . $o['access_token']];
    }
    return rc_start_checkout($o, $method);
}

function rc_start_checkout(array $o, ?string $method = null): array
{
    if (!in_array($o['commercial_status'], ['DRAFT', 'AWAITING_PAYMENT'], true)) {
        throw new RcInputError('This order cannot be paid.');
    }
    if ($o['upload_status'] !== 'VALID' && $o['order_type'] === 'custom') throw new RcInputError('Upload your video first.');
    // A custom order accepted by the owner already holds its place; catalog orders need a free slot now.
    $alreadyAccepted = $o['order_type'] === 'custom';
    if (!$alreadyAccepted) {
        $existing = rc_one("SELECT id FROM payments WHERE order_id = ? AND status = 'CREATED' AND created_at >= ?",
            [$o['id'], gmdate('Y-m-d\TH:i:s\Z', time() - 60 * rc_reservation_minutes())]);
        if (!$existing && !rc_capacity()['open']) throw new RcInputError('full');
    }
    // Catalog orders always cost the current price from settings ($49 since 01.12.2026), decided here on the server.
    // (Removed the $5 test price on 30.11.2026; this also repairs unpaid orders left at 500 cents.)
    // Custom orders keep the price the owner set when accepting them.
    if ($o['order_type'] === 'catalog' && (int)$o['amount_cents'] !== rc_price_cents()) {
        rc_exec("UPDATE orders SET amount_cents = ?, updated_at = ? WHERE id = ? AND commercial_status IN ('DRAFT','AWAITING_PAYMENT')",
            [rc_price_cents(), rc_now(), $o['id']]);
        rc_event((int)$o['id'], 'price_reset', ['from' => (int)$o['amount_cents'], 'to' => rc_price_cents()]);
    }
    if ($o['commercial_status'] === 'DRAFT') {
        rc_transition((int)$o['id'], 'commercial_status', 'AWAITING_PAYMENT', 'customer');
    }
    $o = rc_one('SELECT * FROM orders WHERE id = ?', [$o['id']]);
    $checkout = rc_payments_create_checkout($o, $method);
    try { rc_notify_checkout_started((int)$o['id'], $method); } catch (Throwable $e) { error_log('riffcheck notify: ' . $e->getMessage()); }
    return ['next' => 'checkout', 'url' => $checkout['url']];
}

/** Owner decision on a custom request. */
function rc_custom_decision(int $orderId, string $decision, array $opts = []): void
{
    $o = rc_order_full($orderId);
    if (!$o || $o['order_type'] !== 'custom' || $o['commercial_status'] !== 'AWAITING_APPROVAL') {
        throw new RcInputError('This request is not waiting for a decision.');
    }
    $message = rc_clean_text($opts['message'] ?? '', 1000);
    switch ($decision) {
        case 'accept':
        case 'price':
            $cents = $decision === 'price' ? (int)round(((float)($opts['price'] ?? 0)) * 100) : rc_price_cents();
            if ($cents < 100 || $cents > 100000) throw new RcInputError('Enter a price between $1 and $1000.');
            rc_exec('UPDATE orders SET amount_cents = ?, owner_message = ?, updated_at = ? WHERE id = ?', [$cents, $message, rc_now(), $orderId]);
            rc_transition($orderId, 'commercial_status', 'AWAITING_PAYMENT', 'owner', ['amount_cents' => $cents]);
            rc_notify_customer($orderId, 'custom_accepted');
            break;
        case 'clarify':
            if ($message === '') throw new RcInputError('Write what you need to know.');
            rc_exec('UPDATE orders SET owner_message = ?, updated_at = ? WHERE id = ?', [$message, rc_now(), $orderId]);
            rc_event($orderId, 'clarification_requested', []);
            rc_notify_customer($orderId, 'custom_clarify', ['nonce' => (string)time()]);
            break;
        case 'decline':
            rc_exec('UPDATE orders SET owner_message = ?, updated_at = ? WHERE id = ?', [$message, rc_now(), $orderId]);
            rc_transition($orderId, 'commercial_status', 'DECLINED', 'owner');
            rc_notify_customer($orderId, 'custom_declined');
            break;
        default:
            throw new RcInputError('Unknown decision.');
    }
}

/** Customer answers a clarification request on a custom order (one short message, no open chat). */
function rc_customer_reply(array $o, string $text): void
{
    $text = rc_clean_text($text, 500);
    if ($text === '') throw new RcInputError('Write a short answer.');
    if (!($o['commercial_status'] === 'AWAITING_APPROVAL' || $o['production_status'] === 'NEEDS_CLARIFICATION')) {
        throw new RcInputError('Nothing to answer right now.');
    }
    rc_exec('UPDATE orders SET customer_problem = customer_problem || ? , updated_at = ? WHERE id = ?',
        ["\n\n[Reply " . gmdate('M j') . "] " . $text, rc_now(), $o['id']]);
    rc_event((int)$o['id'], 'customer_reply', []);
    rc_notify_owner('reply:' . $o['id'] . ':' . time(), "REPLY ON {$o['public_number']}\n\nThe customer answered your question. Open the order in the admin.");
}

/** Reminders only for checkouts started after this feature went live (older leads: button in the admin). */
const RC_REMINDER_SINCE = '2026-11-30T00:00:00Z';

/**
 * One email per order to a customer who opened the payment page but did not pay: 24 hours later, up to 7 days.
 * Service message about their own order (not marketing). Run from cron (payments-check).
 */
function rc_send_payment_reminders(?int $now = null): int
{
    $now = $now ?? time();
    $rows = rc_all("SELECT o.id, MIN(p.created_at) started FROM orders o JOIN payments p ON p.order_id = o.id
                    WHERE o.commercial_status = 'AWAITING_PAYMENT' AND o.reminder_sent_at IS NULL
                    GROUP BY o.id HAVING started >= ? AND started <= ? AND started >= ?",
        [RC_REMINDER_SINCE, gmdate('Y-m-d\\TH:i:s\\Z', $now - 86400), gmdate('Y-m-d\\TH:i:s\\Z', $now - 7 * 86400)]);
    foreach ($rows as $r) rc_send_payment_reminder((int)$r['id'], 'auto');
    return count($rows);
}

function rc_send_payment_reminder(int $id, string $by): void
{
    $o = rc_one('SELECT * FROM orders WHERE id = ?', [$id]);
    if (!$o || $o['commercial_status'] !== 'AWAITING_PAYMENT') throw new RcInputError('Only unpaid orders get a payment reminder.');
    rc_notify_customer($id, 'pay_reminder', $by === 'auto' ? [] : ['nonce' => (string)time()]);
    rc_exec('UPDATE orders SET reminder_sent_at = ? WHERE id = ?', [rc_now(), $id]);
    rc_event($id, 'payment_reminder', ['by' => $by]);
}

/** Paid before the video: the customer has this many days to upload it (owner 30.11.2026). */
const RC_VIDEO_LATER_DAYS = 7;

/** Reminders to upload the video after paying without it: day 2 and day 5, each once (cron). */
function rc_send_upload_reminders(?int $now = null): int
{
    $now = $now ?? time();
    $rows = rc_all("SELECT id, paid_at FROM orders WHERE commercial_status = 'PAID' AND upload_status != 'VALID' AND production_status = 'NOT_STARTED' AND paid_at IS NOT NULL AND paid_at >= ?",
        [gmdate('Y-m-d\\TH:i:s\\Z', $now - 14 * 86400)]);
    $n = 0;
    foreach ($rows as $r) {
        $age = $now - strtotime($r['paid_at']);
        $mark = $age >= 5 * 86400 ? 'day5' : ($age >= 2 * 86400 ? 'day2' : null);
        if (!$mark) continue;
        if (rc_one('SELECT id FROM notifications WHERE dedupe_key = ?', ['mail:cust:upload_reminder:' . $r['id'] . ':' . $mark])) continue;
        rc_notify_customer((int)$r['id'], 'upload_reminder', ['nonce' => $mark]);
        rc_event((int)$r['id'], 'upload_reminder', ['mark' => $mark]);
        $n++;
    }
    return $n;
}
