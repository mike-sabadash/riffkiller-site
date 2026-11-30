<?php
declare(strict_types=1);

// Riff Check — common bootstrap. Everything outside public/ is never served.
// Config comes from environment variables or from <storage>/.env (KEY=value lines).

const RC_ROOT = __DIR__ . '/..';

function rc_env(string $key, ?string $default = null): ?string
{
    static $file = null;
    $v = getenv($key);
    if ($v !== false && $v !== '') return $v;
    if ($file === null) {
        $file = [];
        $storage = getenv('RC_STORAGE') ?: (RC_ROOT . '/storage');
        $path = $storage . '/.env';
        if (is_readable($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if ($line[0] === '#' || !str_contains($line, '=')) continue;
                [$k, $val] = explode('=', $line, 2);
                $file[trim($k)] = trim(trim($val), "\"'");
            }
        }
    }
    return ($file[$key] ?? '') !== '' ? $file[$key] : $default;
}

function rc_storage(string $sub = ''): string
{
    $base = rtrim(rc_env('RC_STORAGE', RC_ROOT . '/storage'), '/');
    $path = $sub === '' ? $base : $base . '/' . ltrim($sub, '/');
    return $path;
}

function rc_ensure_dir(string $dir): string
{
    if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create storage directory');
    }
    return $dir;
}

function rc_base_url(): string
{
    $env = rc_env('RC_BASE_URL');
    if ($env) return rtrim($env, '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host;
}

function rc_secret(): string
{
    $s = rc_env('RC_SECRET');
    if ($s) return $s;
    // Local development: a per-storage secret created on first use.
    $f = rc_ensure_dir(rc_storage()) . '/.secret';
    if (!is_file($f)) file_put_contents($f, bin2hex(random_bytes(32)));
    return trim((string)file_get_contents($f));
}

/** Enabled payment methods in checkout order, e.g. "lava,usdt_trc20". "mock" alone means test mode. */
function rc_payment_methods(): array
{
    $list = array_values(array_filter(array_map('trim', explode(',', (string)rc_env('RC_PAYMENT_METHODS', 'mock')))));
    return array_values(array_filter($list, fn($m) => rc_payment_method_ready($m)));
}

function rc_payment_method_ready(string $m): bool
{
    switch ($m) {
        case 'mock': return true;
        case 'usdt_trc20': return (bool)preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', (string)rc_env('RC_USDT_ADDRESS', ''));
        case 'lava': return rc_env('RC_LAVA_API_KEY') && (rc_env('RC_LAVA_OFFER_ID') || (rc_env('RC_LAVA_PRODUCT_ID') && RcLavaProvider::offerId() !== ''));
    }
    return false;
}

/** Primary method (kept for places that need one). */
function rc_payment_mode(): string
{
    return rc_payment_methods()[0] ?? 'none';
}

function rc_test_mode(): bool
{
    return rc_payment_methods() === ['mock'];
}

function rc_now(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

function rc_log(string $event, array $ctx = []): void
{
    // No personal data in logs: callers pass ids and statuses only.
    $dir = rc_ensure_dir(rc_storage('logs'));
    $line = json_encode(['t' => rc_now(), 'e' => $event] + $ctx, JSON_UNESCAPED_SLASHES) . "\n";
    @file_put_contents($dir . '/app-' . gmdate('Y-m') . '.log', $line, FILE_APPEND | LOCK_EX);
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/lifecycle.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/notify.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/report.php';
