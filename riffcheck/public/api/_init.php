<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
rc_security_headers();

set_exception_handler(function (Throwable $e) {
    if ($e instanceof RcInputError) {
        $code = in_array($e->getMessage(), ['full', 'paused'], true) ? 409 : 422;
        rc_json(['error' => $e->getMessage(), 'fields' => $e->fields], $code);
    }
    if ($e instanceof RcTransitionError) rc_json(['error' => $e->getMessage()], 409);
    rc_log('api_error', ['type' => get_class($e), 'msg' => mb_substr($e->getMessage(), 0, 200), 'path' => $_SERVER['SCRIPT_NAME'] ?? '']);
    rc_json(['error' => 'Something went wrong on our side. Your order is saved — please try again in a minute.'], 500);
});
