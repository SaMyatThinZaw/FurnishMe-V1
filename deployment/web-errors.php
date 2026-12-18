<?php

/** Loaded by the deployed PHP handler before public scripts. */
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1');
ob_start();
$requestBufferLevel = ob_get_level();

set_exception_handler(static function (Throwable $exception) use ($requestBufferLevel): void {
    for ($level = ob_get_level(); $level >= $requestBufferLevel; --$level) {
        if (!ob_end_clean()) {
            break;
        }
    }

    $databaseUnavailable = $exception instanceof DatabaseConnectionUnavailable || $exception instanceof SessionUnavailable;
    $status = $databaseUnavailable ? 503 : 500;
    error_log(sprintf(
        'FurnishMe HTTP %d (%s) at %s:%d',
        $status,
        get_class($exception),
        $exception->getFile(),
        $exception->getLine()
    ));
    if (headers_sent()) {
        return;
    }

    header_remove('Location');
    header_remove('Content-Length');
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    http_response_code($status);
    if ($databaseUnavailable) {
        header('Retry-After: 60');
    }

    // Preserve the established Cart exception contract before document rendering.
    $cartJson = $databaseUnavailable
        && basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'cart.php'
        && strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    if ($cartJson) {
        header('Content-Type: application/json; charset=UTF-8');
    } else {
        try {
            require_once __DIR__ . '/../app/error_response.php';
            if (error_native_page()) {
                render_request_error($status);
                return;
            }
        } catch (Throwable) {
            // Keep the response below usable when the error renderer cannot load.
        }
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') {
        return;
    }

    $message = $databaseUnavailable
        ? 'FurnishMe is temporarily unavailable. Please try again later.'
        : 'FurnishMe could not complete this request.';
    try {
        require_once __DIR__ . '/../app/i18n.php';
        $message = translate($databaseUnavailable ? 'http_service_unavailable' : 'http_request_failed');
    } catch (Throwable) {
        // The exception handler must still respond if localization cannot load.
    }

    echo $cartJson ? json_encode(['ok' => false, 'message' => $message]) : $message;
});
