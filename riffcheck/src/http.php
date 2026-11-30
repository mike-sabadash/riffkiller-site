<?php
declare(strict_types=1);

function rc_json($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function rc_json_input(int $maxBytes = 65536): array
{
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || strlen($raw) > $maxBytes) rc_json(['error' => 'Request too large'], 413);
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function rc_require_method(string $m): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $m) rc_json(['error' => 'Method not allowed'], 405);
}

function rc_client_bucket(): string
{
    // Hashed and salted, never stored as an address.
    return substr(hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '0', rc_secret()), 0, 20);
}

/** Fixed-window limiter in SQLite. */
function rc_rate_limit(string $name, int $max, int $windowSeconds): void
{
    if (rc_env('RC_DISABLE_RATE_LIMIT') === '1') return;
    $bucket = $name . ':' . rc_client_bucket();
    $now = time();
    $win = $now - ($now % $windowSeconds);
    $row = rc_one('SELECT window_start, count FROM rate_limits WHERE bucket = ?', [$bucket]);
    if (!$row || (int)$row['window_start'] !== $win) {
        rc_exec('INSERT INTO rate_limits(bucket, window_start, count) VALUES (?,?,1) ON CONFLICT(bucket) DO UPDATE SET window_start = excluded.window_start, count = 1', [$bucket, $win]);
        if (mt_rand(1, 50) === 1) rc_exec('DELETE FROM rate_limits WHERE window_start < ?', [$now - 86400]);
        return;
    }
    if ((int)$row['count'] >= $max) {
        header('Retry-After: ' . ($win + $windowSeconds - $now));
        rc_json(['error' => 'Too many requests. Please wait a minute and try again.'], 429);
    }
    rc_exec('UPDATE rate_limits SET count = count + 1 WHERE bucket = ?', [$bucket]);
}

const RC_EVENTS = [
    'landing_viewed', 'cta_clicked', 'order_started', 'riff_selected', 'upload_started', 'upload_completed',
    'checkout_started', 'payment_completed', 'custom_request_submitted', 'order_delivered', 'waitlist_joined',
    'sample_played', 'video_later', 'details_entered', 'order_created',
];

function rc_track(string $name, string $source = ''): void
{
    if (!in_array($name, RC_EVENTS, true)) return;
    if (($_SERVER['HTTP_X_RC_INTERNAL'] ?? '') === '1' || !empty($GLOBALS['rc_internal'])) return;   // owner / agent visit
    $source = preg_match('/^[a-z0-9_-]{1,24}$/', strtolower($source)) ? strtolower($source) : '';
    rc_exec('INSERT INTO analytics(day, name, source, count) VALUES (?,?,?,1) ON CONFLICT(day, name, source) DO UPDATE SET count = count + 1',
        [gmdate('Y-m-d'), $name, $source]);
}

function rc_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
}

// ---- Admin session ---------------------------------------------------------------

function rc_admin_password_hash(): string
{
    $fromSettings = rc_setting('admin_password_hash');
    if ($fromSettings !== '') return $fromSettings;
    return rc_env('RC_ADMIN_PASSWORD_HASH', '') ?? '';
}

function rc_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $dir = rc_ensure_dir(rc_storage('sessions'));
    session_save_path($dir);
    session_name('rc_admin');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict',
        'secure' => (rc_env('RC_INSECURE_COOKIES') !== '1') && str_starts_with(rc_base_url(), 'https'),
    ]);
    ini_set('session.gc_maxlifetime', '43200');
    session_start();
}

function rc_admin_logged_in(): bool
{
    rc_session_start();
    return !empty($_SESSION['rc_admin']) && ($_SESSION['rc_admin_until'] ?? 0) > time();
}

function rc_admin_login(string $password): bool
{
    $hash = rc_admin_password_hash();
    if ($hash === '' || !password_verify($password, $hash)) {
        rc_log('admin_login_failed');
        return false;
    }
    rc_session_start();
    session_regenerate_id(true);
    $_SESSION['rc_admin'] = true;
    $_SESSION['rc_admin_until'] = time() + 12 * 3600;
    $_SESSION['rc_csrf'] = bin2hex(random_bytes(16));
    return true;
}

function rc_csrf(): string
{
    rc_session_start();
    if (empty($_SESSION['rc_csrf'])) $_SESSION['rc_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['rc_csrf'];
}

function rc_csrf_ok(?string $token): bool
{
    rc_session_start();
    return is_string($token) && !empty($_SESSION['rc_csrf']) && hash_equals($_SESSION['rc_csrf'], $token);
}
