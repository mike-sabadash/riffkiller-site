<?php
declare(strict_types=1);
require __DIR__ . '/_init.php';

// Small public endpoints:
//   POST {action:'event', name, source}   daily counters, no cookies or ids
//   POST {action:'waitlist', email}       "tell me when a slot opens"

rc_require_method('POST');
$in = rc_json_input(4096);
switch ($in['action'] ?? '') {
    case 'event':
        rc_rate_limit('event', 120, 3600);
        if (!empty($in['internal'])) rc_json(['ok' => true]);
        rc_track((string)($in['name'] ?? ''), (string)($in['source'] ?? ''));
        rc_json(['ok' => true]);
    case 'waitlist':
        rc_rate_limit('waitlist', 5, 3600);
        $email = strtolower(trim((string)($in['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160) rc_json(['error' => 'Enter a valid email address.'], 422);
        rc_exec('INSERT OR IGNORE INTO waitlist(email, created_at) VALUES (?,?)', [$email, rc_now()]);
        rc_track('waitlist_joined');
        rc_json(['ok' => true]);
    default:
        rc_json(['error' => 'Unknown action'], 400);
}
