<?php
// Public, non-secret feature flag; missing or invalid values fail closed.
header('Content-Type: application/json');
header('Cache-Control: no-store');
$storage = getenv('RC_STORAGE') ?: dirname(__DIR__, 2) . '/storage';
$flag = $storage . '/promo-enabled';
echo json_encode(['enabled' => is_readable($flag) && trim((string) file_get_contents($flag)) === 'on']);
