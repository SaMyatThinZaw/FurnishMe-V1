<?php

declare(strict_types=1);

const ERROR_PAGE_FALLBACK = [
    403 => 'Access denied.',
    404 => 'Page not found.',
    413 => 'The request is too large.',
    429 => 'Too many requests. Please wait before trying again.',
    500 => 'FurnishMe could not complete this request.',
    503 => 'FurnishMe is temporarily unavailable. Please try again later.',
];

function error_request_path(): string
{
    require_once __DIR__ . '/url.php';
    $path = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    // Apache supplies this context for its local ErrorDocument dispatch.
    if (in_array($_SERVER['REDIRECT_STATUS'] ?? '', ['403', '404', '413', '429'], true)) {
        $path = (string) ($_SERVER['REDIRECT_URL'] ?? '');
    }
    $prefix = app_base_path() . '/';
    return str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : '';
}

function error_document_navigation(): bool
{
    // Keep text/JSON contracts for requests other than native document navigation.
    return ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') === 'navigate'
        && ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document'
        && empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD', 'POST'], true);
}

/** Entry points whose user-facing workflow accepts full-page HTML. */
function error_native_page(): bool
{
    if (!error_document_navigation()) {
        return false;
    }
    try {
        $path = error_request_path();
    } catch (Throwable) {
        return false;
    }
    return in_array($path, [
        'index.php', 'about.php', 'information.php', 'contact.php', 'shop.php', 'product.php',
        'account.php', 'profile.php', 'login.php', 'register.php', 'logout.php',
        'cart.php', 'checkout.php', 'order.php', 'orders.php', 'admin/index.php',
        'admin/categories/create.php', 'admin/categories/edit.php', 'admin/categories/delete.php',
        'admin/categories/index.php', 'admin/categories/import.php', 'admin/categories/import-upload.php',
        'admin/products/create.php', 'admin/products/edit.php', 'admin/products/delete.php',
        'admin/products/index.php', 'admin/products/import.php', 'admin/products/import-upload.php',
        'admin/stock/index.php', 'admin/stock/adjust.php', 'admin/stock/action.php', 'admin/stock/history.php',
        'admin/orders/index.php', 'admin/orders/detail.php', 'admin/orders/action.php',
        'admin/messages/index.php', 'admin/messages/detail.php', 'admin/messages/action.php',
        'admin/customers/index.php',
        'admin/cashbook/index.php', 'admin/cashbook/setup.php', 'admin/cashbook/create.php',
        'admin/cashbook/detail.php', 'admin/cashbook/action.php', 'admin/cashbook/history.php',
        'admin/cashbook/reports.php',
    ], true);
}

function error_page_context(int $status): array
{
    if (!isset(ERROR_PAGE_FALLBACK[$status])) {
        throw new InvalidArgumentException('Unsupported error status.');
    }
    http_response_code($status);
    header('Cache-Control: no-store');

    require_once __DIR__ . '/i18n.php';
    $path = error_request_path();
    // Route context chooses presentation only. It never establishes a role.
    $area = str_starts_with($path, 'admin/') ? 'admin' : 'customer';
    locale_area($area);
    $locale = app_locale($area);
    translate('ui_go_home', [], $locale); // Load the dictionaries before starting the body.
    $homeUrl = app_url('index.php');
    $shopUrl = app_url('shop.php');
    header('Content-Type: text/html; charset=UTF-8');
    return [$locale, $homeUrl, $shopUrl];
}

function error_page_fallback(int $status): void
{
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=UTF-8');
    http_response_code($status);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
        echo ERROR_PAGE_FALLBACK[$status];
    }
}

function render_request_error(int $status): void
{
    $suffix = match ($status) {
        413 => 'too_large',
        429 => 'rate_limit',
        500 => 'internal',
        503 => 'unavailable',
    };
    $level = ob_get_level();
    try {
        [$locale, $homeUrl, $shopUrl] = error_page_context($status);
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') {
            return;
        }
        $showRecovery = in_array($status, [500, 503], true)
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
        ob_start();
        require __DIR__ . '/../components/request-error.php';
        ob_end_flush();
    } catch (Throwable) {
        // Never emit an incomplete template or recurse through the exception handler.
        if (ob_get_level() > $level) {
            ob_end_clean();
        }
        error_page_fallback($status);
    }
}
