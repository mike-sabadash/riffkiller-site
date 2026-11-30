<?php
declare(strict_types=1);

/*
 * Payments are behind one interface. The price always comes from the order on the server.
 * An order becomes PAID only from a verified webhook event — never from the customer's return to a success page.
 * Card data never touches this server: every provider is a hosted checkout.
 */

interface RcPaymentProvider
{
    public function name(): string;

    /** Returns ['provider_payment_id' => string, 'url' => hosted checkout URL]. */
    public function createCheckout(array $order, array $payment): array;

    /**
     * Verifies the signature and returns a normalised event:
     * ['event_id', 'type' => paid|failed|refunded, 'provider_payment_id', 'amount_cents', 'currency'].
     * Throws RcWebhookError on a bad signature or payload.
     */
    public function parseWebhook(array $headers, string $body): array;
}

class RcWebhookError extends RuntimeException {}

/**
 * Test provider. Its "hosted checkout" is pay/mock.php on this site, clearly labelled as test mode.
 * It signs events exactly like a real provider would, and they go through the same webhook code.
 */
class RcMockPaymentProvider implements RcPaymentProvider
{
    public function name(): string { return 'mock'; }

    public static function secret(): string
    {
        return rc_env('RC_MOCK_WEBHOOK_SECRET') ?: hash_hmac('sha256', 'mock-webhook', rc_secret());
    }

    public function createCheckout(array $order, array $payment): array
    {
        $pid = 'mock_' . bin2hex(random_bytes(8));
        $sig = hash_hmac('sha256', 'checkout:' . $pid, rc_secret());
        return ['provider_payment_id' => $pid, 'url' => '/pay/mock.php?p=' . $pid . '&s=' . substr($sig, 0, 32)];
    }

    public static function checkoutSignatureOk(string $pid, string $sig): bool
    {
        return hash_equals(substr(hash_hmac('sha256', 'checkout:' . $pid, rc_secret()), 0, 32), $sig);
    }

    public static function sign(string $body, int $ts): string
    {
        return 't=' . $ts . ',v1=' . hash_hmac('sha256', $ts . '.' . $body, self::secret());
    }

    public function parseWebhook(array $headers, string $body): array
    {
        $h = array_change_key_case($headers, CASE_LOWER);
        $sig = (string)($h['x-mock-signature'] ?? '');
        if (!preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $sig, $m)) throw new RcWebhookError('Missing signature');
        if (abs(time() - (int)$m[1]) > 600) throw new RcWebhookError('Stale signature');
        $expected = hash_hmac('sha256', $m[1] . '.' . $body, self::secret());
        if (!hash_equals($expected, $m[2])) throw new RcWebhookError('Bad signature');
        $e = json_decode($body, true);
        if (!is_array($e) || empty($e['id']) || empty($e['type']) || empty($e['payment_id'])) throw new RcWebhookError('Bad payload');
        if (!in_array($e['type'], ['paid', 'failed', 'refunded'], true)) throw new RcWebhookError('Unknown event type');
        return [
            'event_id' => (string)$e['id'],
            'type' => $e['type'],
            'provider_payment_id' => (string)$e['payment_id'],
            'amount_cents' => (int)($e['amount_cents'] ?? 0),
            'currency' => (string)($e['currency'] ?? ''),
        ];
    }
}

/**
 * USDT (TRC-20) straight to the owner's wallet. Every checkout gets a unique amount (price + 0.01…0.99),
 * so an incoming transfer is matched by its exact amount. A cron job (src/cli.php payments-check) and the
 * "I've sent it" button ask TronGrid for confirmed transfers. The transaction id is the event id, so one
 * transfer can pay only one order. There is no webhook.
 *
 * The wallet is shared with RiffKiller, which uses base prices 9, 20 and 90 USDT; Riff Check refuses those
 * base prices so the two sites can never match the same transfer.
 */
class RcUsdtProvider implements RcPaymentProvider
{
    public const CONTRACT = 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t';
    public const TTL = 3600;
    public const LATE_GRACE = 900;
    public const RESERVED_BASES = [9, 20, 90];

    public function name(): string { return 'usdt_trc20'; }

    public static function address(): string
    {
        $a = (string)rc_env('RC_USDT_ADDRESS', '');
        return preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $a) ? $a : '';
    }

    public function createCheckout(array $order, array $payment): array
    {
        if (self::address() === '') throw new RuntimeException('USDT address is not configured');
        $base = (int)$order['amount_cents'];
        if ($base % 100 !== 0 || in_array(intdiv($base, 100), self::RESERVED_BASES, true)) {
            throw new RcInputError('This price cannot be paid in USDT. Please contact me.');
        }
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - self::TTL - self::LATE_GRACE);
        $taken = array_map('intval', array_column(rc_all("SELECT amount_cents FROM payments WHERE provider = 'usdt_trc20' AND status = 'CREATED' AND created_at >= ?", [$since]), 'amount_cents'));
        $free = [];
        for ($c = 1; $c <= 99; $c++) if (!in_array($base + $c, $taken, true)) $free[] = $c;
        if (!$free) throw new RcInputError('Too many payments in progress right now. Please try again in a few minutes.');
        $amount = $base + $free[random_int(0, count($free) - 1)];
        rc_exec("UPDATE payments SET amount_cents = ?, currency = 'USDT' WHERE id = ?", [$amount, $payment['id']]);
        $pid = 'usdt_' . bin2hex(random_bytes(8));
        return ['provider_payment_id' => $pid, 'url' => '/pay/usdt.php?p=' . $pid . '&s=' . self::sig($pid)];
    }

    public static function sig(string $pid): string
    {
        return substr(hash_hmac('sha256', 'usdt:' . $pid, rc_secret()), 0, 32);
    }

    public function parseWebhook(array $headers, string $body): array
    {
        throw new RcWebhookError('USDT has no webhook');
    }

    /** Confirmed incoming USDT transfers since $since (unix seconds), or null if TronGrid did not answer. */
    public static function fetchTransfers(int $since): ?array
    {
        $fixture = rc_env('RC_TRONGRID_FIXTURE');
        if ($fixture) return json_decode((string)@file_get_contents($fixture), true)['data'] ?? null;
        $url = rtrim(rc_env('RC_TRONGRID_API_BASE', 'https://api.trongrid.io'), '/') . '/v1/accounts/' . rawurlencode(self::address())
            . '/transactions/trc20?' . http_build_query(['only_to' => 'true', 'only_confirmed' => 'true', 'limit' => 200,
                'contract_address' => self::CONTRACT, 'min_timestamp' => $since * 1000]);
        $ch = curl_init($url);
        $h = ['Accept: application/json'];
        if (rc_env('RC_TRONGRID_API_KEY')) $h[] = 'TRON-PRO-API-KEY: ' . rc_env('RC_TRONGRID_API_KEY');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => $h]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode((string)$body, true);
        if ($code !== 200 || !isset($data['data']) || !is_array($data['data'])) return null;
        return $data['data'];
    }

    /**
     * Matches open USDT checkouts to incoming transfers. $minInterval > 0 skips the call if a check ran
     * that recently (the customer's button). Returns the number of payments applied, or null on API failure.
     */
    public static function check(int $minInterval = 0): ?int
    {
        $now = time();
        $openSince = gmdate('Y-m-d\TH:i:s\Z', $now - self::TTL - self::LATE_GRACE);
        $open = rc_all("SELECT * FROM payments WHERE provider = 'usdt_trc20' AND status = 'CREATED' AND created_at >= ?", [$openSince]);
        if (!$open || self::address() === '') return 0;
        if ($minInterval > 0) {
            $last = (int)rc_setting('usdt_last_check');
            if ($last > $now - $minInterval) return 0;
        }
        rc_set_setting('usdt_last_check', (string)$now);
        $since = min(array_map(fn($p) => strtotime($p['created_at']), $open)) - 60;
        $transfers = self::fetchTransfers($since);
        if ($transfers === null) { rc_log('usdt_check_failed'); return null; }
        $applied = 0;
        foreach ($transfers as $t) {
            $txid = (string)($t['transaction_id'] ?? '');
            $value = (string)($t['value'] ?? '');
            $ts = (int)floor((int)($t['block_timestamp'] ?? 0) / 1000);
            if ($txid === '' || ($t['to'] ?? '') !== self::address() || ($t['token_info']['address'] ?? '') !== self::CONTRACT || !ctype_digit($value)) continue;
            if ((int)$value % 10000 !== 0) continue;                // amounts are whole cents
            $cents = intdiv((int)$value, 10000);
            foreach ($open as $p) {
                $created = strtotime($p['created_at']);
                if ((int)$p['amount_cents'] !== $cents || $ts < $created - 60 || $ts > $created + self::TTL + self::LATE_GRACE) continue;
                $r = rc_payments_apply_event('usdt_trc20', ['event_id' => $txid, 'type' => 'paid', 'provider_payment_id' => $p['provider_payment_id'],
                    'amount_cents' => $cents, 'currency' => 'USDT']);
                if ($r === 'applied') { $applied++; rc_track('payment_completed'); }
                break;
            }
        }
        return $applied;
    }
}

/**
 * Card payments through lava.top (hosted checkout, USD). The price is fixed by a one-time offer in lava.top
 * (RC_LAVA_OFFER_ID); before sending the customer there we check that lava.top's amount equals our price.
 * lava.top has one webhook URL per account (already used by RiffKiller), so Riff Check confirms payments by
 * asking lava.top for the invoice status from the server: on the customer's return and from the cron job.
 * If the owner adds /pay/webhook.php?provider=lava in lava.top, it is accepted too (same secret check as RiffKiller).
 */
class RcLavaProvider implements RcPaymentProvider
{
    public function name(): string { return 'lava'; }

    private static function api(string $method, string $path, ?array $body = null): array
    {
        $base = rtrim(rc_env('RC_LAVA_API_BASE', 'https://gate.lava.top'), '/');
        $ch = curl_init($base . $path);
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'X-Api-Key: ' . rc_env('RC_LAVA_API_KEY')]];
        if ($body !== null) $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES);
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, json_decode((string)$raw, true) ?: []];
    }

    public function createCheckout(array $order, array $payment): array
    {
        $full = rc_order_full((int)$order['id']);
        $url = rc_base_url() . '/order.html?t=' . $order['access_token'];
        [$code, $data] = self::api('POST', '/api/v3/invoice', [
            'email' => $full['customer_email'],
            'offerId' => self::offerId(),
            'currency' => 'USD',
            'periodicity' => 'ONE_TIME',
            'buyerLanguage' => 'EN',
            'clientUtm' => ['utm_source' => 'riffcheck', 'utm_content' => $order['public_number']],
            'successful_return_url' => $url . '&return=lava',
            'failure_return_url' => $url . '&payment=failed',
            'cancel_return_url' => $url,
        ]);
        if ($code < 200 || $code >= 300 || empty($data['id']) || empty($data['paymentUrl'])) {
            $reason = mb_substr((string)($data['error'] ?? $data['message'] ?? ''), 0, 120);
            rc_log('lava_invoice_failed', ['code' => $code, 'order' => $order['public_number'], 'reason' => $reason]);
            if (stripos($reason, 'email') !== false) {
                // lava.top refuses some addresses, e.g. the seller's own email (seen 28.11.2026).
                throw new RcInputError('The card payment page did not accept this email address. Please start a new order with another email, or pay with USDT.');
            }
            throw new RcInputError('Card payment is temporarily unavailable. Please try again in a few minutes.');
        }
        $amount = (int)round(((float)($data['amountTotal']['amount'] ?? 0)) * 100);
        if ($amount !== (int)$order['amount_cents']) {
            // The offer price in lava.top differs from ours: never let the customer pay a different amount.
            rc_log('lava_price_mismatch', ['lava' => $amount, 'ours' => (int)$order['amount_cents']]);
            throw new RcInputError('Card payment is temporarily unavailable for this price. Please choose another method or contact me.');
        }
        return ['provider_payment_id' => (string)$data['id'], 'url' => (string)$data['paymentUrl']];
    }

    public function parseWebhook(array $headers, string $body): array
    {
        $secret = (string)rc_env('RC_LAVA_WEBHOOK_SECRET', '');
        $h = array_change_key_case($headers, CASE_LOWER);
        $ok = false;
        if ($secret !== '') {
            $key = (string)($h['x-api-key'] ?? '');
            if ($key !== '' && hash_equals($secret, $key)) $ok = true;
            $auth = (string)($h['authorization'] ?? '');
            if (!$ok && stripos($auth, 'Basic ') === 0) {
                $pair = explode(':', (string)base64_decode(substr($auth, 6)), 2);
                $ok = isset($pair[1]) && hash_equals($secret, $pair[1]);
            }
        }
        if (!$ok) throw new RcWebhookError('Bad webhook secret');
        $e = json_decode($body, true);
        $contract = (string)($e['contractId'] ?? '');
        if ($contract === '') throw new RcWebhookError('Bad payload');
        $p = rc_one("SELECT * FROM payments WHERE provider = 'lava' AND provider_payment_id = ?", [$contract]);
        if (!$p) throw new RcWebhookError('Unknown invoice');
        // The secret is the gate; the invoice status from lava.top itself decides.
        $status = self::invoiceStatus($contract);
        if ($status !== 'COMPLETED' && $status !== 'FAILED') throw new RcWebhookError('Not completed yet');
        return ['event_id' => 'invoice:' . $contract . ':' . $status, 'type' => $status === 'COMPLETED' ? 'paid' : 'failed',
            'provider_payment_id' => $contract, 'amount_cents' => (int)$p['amount_cents'], 'currency' => $p['currency']];
    }

    /**
     * Offer id: RC_LAVA_OFFER_ID, or looked up once from RC_LAVA_PRODUCT_ID via the products API and cached.
     */
    public static function offerId(): string
    {
        $env = (string)rc_env('RC_LAVA_OFFER_ID', '');
        if ($env !== '') return $env;
        $product = (string)rc_env('RC_LAVA_PRODUCT_ID', '');
        $cached = rc_setting('lava_offer_for_' . $product);
        if ($product === '' || $cached !== '') return $cached;
        // A failed lookup is retried at most every 10 minutes, so pages never wait on lava.top repeatedly.
        if ((int)rc_setting('lava_offer_fail_at') > time() - 600) return '';
        // The product is link-only (hidden), and the list shows only visible products unless feedVisibility=ALL.
        [$code, $data] = self::api('GET', '/api/v2/products?' . http_build_query(['contentCategories' => 'PRODUCT', 'feedVisibility' => 'ALL']));
        $found = '';
        $walk = function ($node) use (&$walk, $product, &$found) {
            if ($found !== '' || !is_array($node)) return;
            if (($node['id'] ?? null) === $product && !empty($node['offers'][0]['id'])) { $found = (string)$node['offers'][0]['id']; return; }
            foreach ($node as $v) $walk($v);
        };
        if ($code === 200) $walk($data);
        rc_log('lava_offer_lookup', ['code' => $code, 'found' => $found !== '']);
        rc_set_setting('lava_offer_debug', json_encode(['at' => rc_now(), 'http' => $code, 'items' => is_array($data['items'] ?? null) ? count($data['items']) : null, 'found' => $found !== '']));
        if ($found !== '') rc_set_setting('lava_offer_for_' . $product, $found);
        else rc_set_setting('lava_offer_fail_at', (string)time());
        return $found;
    }

    public static function invoiceStatus(string $id): string
    {
        [$code, $data] = self::api('GET', '/api/v2/invoices/' . rawurlencode($id));
        return $code === 200 ? strtoupper((string)($data['status'] ?? '')) : '';
    }

    /** Asks lava.top about open invoices (last 2 days, or one order's). Returns how many became paid. */
    public static function check(?int $orderId = null): int
    {
        $open = $orderId
            ? rc_all("SELECT * FROM payments WHERE provider = 'lava' AND status = 'CREATED' AND order_id = ?", [$orderId])
            : rc_all("SELECT * FROM payments WHERE provider = 'lava' AND status = 'CREATED' AND created_at >= ?", [gmdate('Y-m-d\TH:i:s\Z', time() - 2 * 86400)]);
        $n = 0;
        foreach ($open as $p) {
            $status = self::invoiceStatus((string)$p['provider_payment_id']);
            if ($status !== 'COMPLETED' && $status !== 'FAILED') continue;
            $r = rc_payments_apply_event('lava', ['event_id' => 'invoice:' . $p['provider_payment_id'] . ':' . $status,
                'type' => $status === 'COMPLETED' ? 'paid' : 'failed', 'provider_payment_id' => $p['provider_payment_id'],
                'amount_cents' => (int)$p['amount_cents'], 'currency' => $p['currency']]);
            if ($r === 'applied' && $status === 'COMPLETED') { $n++; rc_track('payment_completed'); }
        }
        return $n;
    }
}

function rc_payment_provider(?string $name = null): RcPaymentProvider
{
    $name ??= rc_payment_mode();
    switch ($name) {
        case 'mock':
            return new RcMockPaymentProvider();
        case 'usdt_trc20':
            return new RcUsdtProvider();
        case 'lava':
            return new RcLavaProvider();
        default:
            throw new RuntimeException('Payment provider "' . $name . '" is not configured');
    }
}

/** Customer-facing names of the enabled methods. */
function rc_payment_method_labels(): array
{
    $labels = ['lava' => 'Card', 'usdt_trc20' => 'USDT (TRC-20)', 'mock' => 'Test payment'];
    $out = [];
    foreach (rc_payment_methods() as $m) $out[] = ['id' => $m, 'label' => $labels[$m] ?? $m];
    return $out;
}

function rc_payments_create_checkout(array $o, ?string $method = null): array
{
    $methods = rc_payment_methods();
    if (!$methods) throw new RcInputError('Payments are not open yet. Please check back soon.');
    $method = in_array($method, $methods, true) ? $method : $methods[0];
    $provider = rc_payment_provider($method);
    return rc_tx(function () use ($o, $provider) {
        // Reuse a fresh pending checkout instead of creating duplicates on double-click.
        $p = rc_one("SELECT * FROM payments WHERE order_id = ? AND status = 'CREATED' AND provider = ? AND created_at >= ? ORDER BY id DESC LIMIT 1",
            [$o['id'], $provider->name(), gmdate('Y-m-d\TH:i:s\Z', time() - 60 * rc_reservation_minutes())]);
        $sameAmount = $p && ($provider->name() === 'usdt_trc20'
            ? intdiv((int)$p['amount_cents'], 100) * 100 === (int)$o['amount_cents']
            : (int)$p['amount_cents'] === (int)$o['amount_cents']);
        $timeLeft = $p && ($provider->name() !== 'usdt_trc20' || strtotime($p['created_at']) + RcUsdtProvider::TTL - time() > 900);
        if ($sameAmount && $timeLeft) return ['url' => $p['checkout_url'], 'payment' => $p];
        rc_exec('INSERT INTO payments(order_id, provider, amount_cents, currency, created_at, updated_at) VALUES (?,?,?,?,?,?)',
            [$o['id'], $provider->name(), (int)$o['amount_cents'], $o['currency'], rc_now(), rc_now()]);
        $pay = rc_one('SELECT * FROM payments WHERE id = ?', [(int)rc_db()->lastInsertId()]);
        $c = $provider->createCheckout($o, $pay);
        rc_exec('UPDATE payments SET provider_payment_id = ?, checkout_url = ?, updated_at = ? WHERE id = ?',
            [$c['provider_payment_id'], $c['url'], rc_now(), $pay['id']]);
        rc_event((int)$o['id'], 'checkout_started', ['provider' => $provider->name()]);
        return ['url' => $c['url'], 'payment' => rc_one('SELECT * FROM payments WHERE id = ?', [$pay['id']])];
    });
}

/**
 * Applies one verified webhook event. Idempotent: the same event (or a second "paid" for the same payment)
 * changes nothing and sends no second email or Telegram message.
 * Returns 'applied', 'duplicate' or 'ignored'.
 */
function rc_payments_apply_event(string $providerName, array $e): string
{
    $result = rc_tx(function () use ($providerName, $e) {
        $seen = rc_one('SELECT id FROM payment_events WHERE provider = ? AND event_id = ?', [$providerName, $e['event_id']]);
        if ($seen) return ['duplicate', null];
        rc_exec('INSERT INTO payment_events(provider, event_id, event_type, provider_payment_id, created_at) VALUES (?,?,?,?,?)',
            [$providerName, $e['event_id'], $e['type'], $e['provider_payment_id'], rc_now()]);
        $p = rc_one('SELECT * FROM payments WHERE provider = ? AND provider_payment_id = ?', [$providerName, $e['provider_payment_id']]);
        if (!$p) { rc_log('webhook_unknown_payment', ['provider' => $providerName]); return ['ignored', null]; }
        $o = rc_one('SELECT * FROM orders WHERE id = ?', [$p['order_id']]);

        if ($e['type'] === 'paid') {
            if ($p['status'] === 'PAID') return ['duplicate', null];
            if ($e['amount_cents'] !== (int)$p['amount_cents'] || strtoupper($e['currency']) !== strtoupper($p['currency'])) {
                rc_exec("UPDATE payments SET status = 'AMOUNT_MISMATCH', updated_at = ? WHERE id = ?", [rc_now(), $p['id']]);
                rc_event((int)$o['id'], 'payment_amount_mismatch', ['expected' => (int)$p['amount_cents'], 'got' => $e['amount_cents']]);
                return ['ignored', 'mismatch:' . $o['id']];
            }
            rc_exec("UPDATE payments SET status = 'PAID', updated_at = ? WHERE id = ?", [rc_now(), $p['id']]);
            if ($o['commercial_status'] === 'PAID') return ['duplicate', null];   // a second checkout paid: flagged for refund
            if ($o['commercial_status'] !== 'AWAITING_PAYMENT') {
                rc_event((int)$o['id'], 'payment_for_closed_order', ['status' => $o['commercial_status']]);
                return ['ignored', 'closed:' . $o['id']];
            }
            $now = time();
            $due = rc_add_business_days($now, (int)rc_setting('turnaround_business_days'));
            // Paid before the video: the clock starts when the video arrives (rc_media finish sets due_at then).
            $dueAt = $o['upload_status'] === 'VALID' ? gmdate('Y-m-d\TH:i:s\Z', $due) : null;
            rc_exec('UPDATE orders SET paid_at = ?, due_at = ? WHERE id = ?', [gmdate('Y-m-d\TH:i:s\Z', $now), $dueAt, $o['id']]);
            rc_transition((int)$o['id'], 'commercial_status', 'PAID', 'webhook', ['payment' => $p['id']]);
            rc_maybe_ready_for_review((int)$o['id']);
            return ['applied', 'paid:' . $o['id']];
        }
        if ($e['type'] === 'failed') {
            if ($p['status'] === 'CREATED') rc_exec("UPDATE payments SET status = 'FAILED', updated_at = ? WHERE id = ?", [rc_now(), $p['id']]);
            rc_event((int)$o['id'], 'payment_failed', []);
            return ['applied', null];
        }
        if ($e['type'] === 'refunded') {
            rc_exec("UPDATE payments SET status = 'REFUNDED', updated_at = ? WHERE id = ?", [rc_now(), $p['id']]);
            if ($o['commercial_status'] === 'PAID') rc_transition((int)$o['id'], 'commercial_status', 'REFUNDED', 'webhook');
            return ['applied', 'refunded:' . $o['id']];
        }
        return ['ignored', null];
    });
    [$status, $after] = $result;
    // Side effects after commit; notification keys are unique, so even a race cannot send twice.
    if ($after && str_starts_with($after, 'paid:')) {
        $id = (int)substr($after, 5);
        rc_notify_customer($id, 'confirmed');
        rc_notify_new_paid_order($id);
    } elseif ($after && str_starts_with($after, 'refunded:')) {
        rc_notify_owner('refund:' . substr($after, 9), 'REFUND recorded for order #' . substr($after, 9));
    } elseif ($after) {
        rc_notify_owner('payment-attention:' . $after, "PAYMENT NEEDS ATTENTION\n\n$after — open the admin and check the payment.");
    }
    rc_log('webhook', ['provider' => $providerName, 'type' => $e['type'], 'result' => $status]);
    return $status;
}

/**
 * The owner confirms a payment by hand (e.g. a USDT transfer with a wrong amount that he checked in his wallet).
 * Goes through the same idempotent handler, so the customer gets the same email and the order the same due date.
 */
function rc_mark_paid_manually(int $orderId, string $note): string
{
    $o = rc_one('SELECT * FROM orders WHERE id = ?', [$orderId]);
    if (!$o || $o['commercial_status'] !== 'AWAITING_PAYMENT') throw new RcInputError('Only an order awaiting payment can be marked as paid.');
    $pid = 'manual_' . $orderId;
    if (!rc_one('SELECT id FROM payments WHERE provider_payment_id = ?', [$pid])) {
        rc_exec("INSERT INTO payments(order_id, provider, provider_payment_id, amount_cents, currency, status, created_at, updated_at) VALUES (?,?,?,?,?,'CREATED',?,?)",
            [$orderId, 'manual', $pid, (int)$o['amount_cents'], $o['currency'], rc_now(), rc_now()]);
    }
    rc_event($orderId, 'manual_payment', ['note' => mb_substr($note, 0, 200)]);
    return rc_payments_apply_event('manual', ['event_id' => $pid, 'type' => 'paid', 'provider_payment_id' => $pid,
        'amount_cents' => (int)$o['amount_cents'], 'currency' => $o['currency']]);
}

function rc_request_headers(): array
{
    if (function_exists('getallheaders')) return getallheaders() ?: [];
    $h = [];
    foreach ($_SERVER as $k => $v) {
        if (str_starts_with($k, 'HTTP_')) $h[str_replace('_', '-', strtolower(substr($k, 5)))] = $v;
    }
    return $h;
}
