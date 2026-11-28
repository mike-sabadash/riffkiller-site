<?php
declare(strict_types=1);

const RC_DEFAULT_SETTINGS = [
    'price_cents' => '2900',
    'currency' => 'USD',
    'weekly_capacity' => '5',
    'accepting_orders' => '1',
    'turnaround_business_days' => '3',
    'reservation_minutes' => '60',
];

function rc_setting(string $key): string
{
    $row = rc_one('SELECT value FROM settings WHERE key = ?', [$key]);
    return $row ? $row['value'] : (RC_DEFAULT_SETTINGS[$key] ?? '');
}

function rc_set_setting(string $key, string $value): void
{
    rc_exec('INSERT INTO settings(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, $value]);
}

function rc_price_cents(): int { return max(100, (int)rc_setting('price_cents')); }
function rc_currency(): string { return rc_setting('currency') ?: 'USD'; }

function rc_money(int $cents, string $currency = 'USD'): string
{
    $sym = $currency === 'USD' ? '$' : $currency . ' ';
    return $sym . ($cents % 100 === 0 ? (string)intdiv($cents, 100) : number_format($cents / 100, 2));
}

/** Monday 00:00 UTC of the week containing $ts. */
function rc_week_start(?int $ts = null): int
{
    $ts ??= time();
    $dow = (int)gmdate('N', $ts); // 1 = Monday
    return gmmktime(0, 0, 0, (int)gmdate('n', $ts), (int)gmdate('j', $ts) - ($dow - 1), (int)gmdate('Y', $ts));
}

/**
 * Real capacity: paid orders this week plus checkouts started in the last N minutes (a short reservation,
 * so two people cannot both pay for the last slot). Custom requests waiting for approval do not take a slot.
 */
function rc_capacity(?int $now = null): array
{
    $now ??= time();
    $cap = max(0, (int)rc_setting('weekly_capacity'));
    $accepting = rc_setting('accepting_orders') === '1';
    $weekStart = gmdate('Y-m-d\TH:i:s\Z', rc_week_start($now));
    $reserveSince = gmdate('Y-m-d\TH:i:s\Z', $now - 60 * rc_reservation_minutes());
    $paid = (int)rc_one("SELECT COUNT(*) c FROM orders WHERE paid_at >= ? AND commercial_status IN ('PAID','REFUNDED')", [$weekStart])['c'];
    $reserved = (int)rc_one("SELECT COUNT(DISTINCT o.id) c FROM orders o JOIN payments p ON p.order_id = o.id
        WHERE o.commercial_status = 'AWAITING_PAYMENT' AND p.status = 'CREATED' AND p.created_at >= ?", [$reserveSince])['c'];
    $left = max(0, $cap - $paid - $reserved);
    $nextOpen = gmdate('Y-m-d', rc_week_start($now) + 7 * 86400);
    return [
        'accepting' => $accepting,
        'capacity' => $cap,
        'used' => $paid,
        'reserved' => $reserved,
        'left' => $accepting ? $left : 0,
        'open' => $accepting && $left > 0,
        'nextOpen' => $nextOpen,
    ];
}

/** How long a started checkout holds a slot. A USDT transfer may take up to its 60 + 15 minute window. */
function rc_reservation_minutes(): int
{
    $m = (int)rc_setting('reservation_minutes');
    return in_array('usdt_trc20', rc_payment_methods(), true) ? max($m, 75) : $m;
}

/** Adds business days (Mon–Fri) to a timestamp. */
function rc_add_business_days(int $ts, int $days): int
{
    while ($days > 0) {
        $ts += 86400;
        if ((int)gmdate('N', $ts) <= 5) $days--;
    }
    return $ts;
}
