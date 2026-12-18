<?php

declare(strict_types=1);

require_once __DIR__ . '/url.php';
require_once __DIR__ . '/money.php';
require_once __DIR__ . '/cashbook_dates.php';

function locale_area(?string $verifiedArea = null): string
{
    static $area;
    if ($verifiedArea !== null) {
        $area = match ($verifiedArea) {
            'admin', 'customer' => $verifiedArea,
        };
    }
    if ($area !== null) {
        return $area;
    }
    if (PHP_SAPI === 'cli' && !isset($_SERVER['REQUEST_METHOD'])) {
        return 'admin';
    }
    try {
        $basePath = app_base_path();
    } catch (RuntimeException) {
        $basePath = '';
    }
    return str_starts_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), $basePath . '/admin/')
        ? 'admin' : 'customer';
}

function app_locale(?string $area = null): string
{
    $area ??= locale_area();
    $value = $_COOKIE['furnishme_locale_' . $area] ?? null;
    return in_array($value, ['en', 'my'], true) ? $value : ($area === 'admin' ? 'en' : 'my');
}

function translate(string $key, array $values = [], ?string $locale = null): string
{
    static $english, $myanmar;
    $english ??= require __DIR__ . '/../lang/en.php';
    $locale ??= app_locale();
    if ($locale === 'my') {
        $myanmar ??= require __DIR__ . '/../lang/my.php';
    }
    $text = ($locale === 'my' ? ($myanmar[$key] ?? null) : null) ?? $english[$key] ?? $key;
    $replacements = [];
    foreach ($values as $name => $value) {
        $replacements['{' . $name . '}'] = (string) $value;
    }
    return strtr($text, $replacements);
}

function locale_html(string $key, array $values = []): string
{
    return htmlspecialchars(translate($key, $values), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Format page numbers for the active interface language. */
function locale_page_position(int $page, int $pages): string
{
    $number = static fn (int $value): string => app_locale() === 'my'
        ? strtr(number_format($value), ['0' => '၀', '1' => '၁', '2' => '၂', '3' => '၃', '4' => '၄', '5' => '၅', '6' => '၆', '7' => '၇', '8' => '၈', '9' => '၉'])
        : number_format($value);
    return locale_html('page_position', ['page' => $number($page), 'pages' => $number($pages)]);
}

function locale_script_messages(array $keys): string
{
    $messages = [];
    foreach ($keys as $key) {
        $messages[$key] = translate($key);
    }
    return htmlspecialchars(json_encode($messages, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
}

function localized_kyat(int $amount, ?string $locale = null): string
{
    return format_kyat($amount, ($locale ?? app_locale()) === 'my' ? 'ကျပ်' : 'Ks');
}

/** Display only. Keep the supplied wall time or UTC clock and any machine date separately. */
function localized_db_timestamp(string $value): string
{
    return app_locale() === 'my'
        ? (preg_replace('/\A(\d{4})-(\d{2})-(\d{2})(?=\z| )/', '$3-$2-$1', $value) ?? $value)
        : $value;
}

/**
 * Formats an order document date in Yangon. MariaDB returns order and payment
 * TIMESTAMPs in the session's Yangon wall time, while refund DATETIMEs use UTC.
 * Keep invalid or unavailable values as supplied so callers keep their fallback.
 */
function localized_order_timestamp(string $value, bool $storedAsUtc = false): string
{
    $yangon = cashbook_business_timezone();
    if ($storedAsUtc) {
        try {
            $date = cashbook_read_utc_instant($value)->setTimezone($yangon);
        } catch (InvalidArgumentException) {
            return $value;
        }
    } else {
        if (str_contains($value, "\0")) {
            return $value;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, $yangon);
        if ($date === false || $date->format('Y-m-d H:i:s') !== $value) {
            return $value;
        }
    }

    return $date->format(app_locale() === 'my' ? 'd-m-Y · H:i' : 'j M Y · g:i A');
}

function handle_locale_preference(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !array_key_exists('furnishme_locale', $_POST)) {
        return;
    }
    $value = $_POST['furnishme_locale'];
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($token) || !csrf_verify($token)) {
        http_response_code(403);
        exit;
    }
    if (!in_array($value, ['en', 'my'], true)) {
        http_response_code(400);
        exit;
    }
    if (count($_POST) !== 2 || $_FILES !== []) {
        http_response_code(400);
        exit;
    }
    setcookie('furnishme_locale_' . locale_area(), $value, [
        'expires' => time() + 31536000,
        'path' => app_base_path() . '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    // A query-only reference keeps this route and its filters without accepting a return URL.
    $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
    header('Location: ?' . (preg_match('/[\x00-\x20\x7f]/', $query) ? '' : $query), true, 303);
    exit;
}
