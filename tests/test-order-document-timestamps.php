<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/i18n.php';

// The display path must be independent of the PHP host's default timezone.
date_default_timezone_set('Pacific/Honolulu');

function expect_document_timestamp(string $expected, string $actual, string $case): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($case . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

$_COOKIE['furnishme_locale_customer'] = 'my';
$_COOKIE['furnishme_locale_admin'] = 'en';

locale_area('customer');
expect_document_timestamp('17-12-2026 · 23:10', localized_order_timestamp('2026-12-17 23:10:09'), 'Customer order wall time');
expect_document_timestamp('17-12-2026 · 23:50', localized_order_timestamp('2026-12-17 23:50:00'), 'Customer payment wall time');
expect_document_timestamp('18-12-2026 · 00:15', localized_order_timestamp('2026-12-17 17:45:00', storedAsUtc: true), 'Customer refund crosses midnight');

locale_area('admin');
expect_document_timestamp('17 Dec 2026 · 11:10 PM', localized_order_timestamp('2026-12-17 23:10:09'), 'Admin order wall time');
expect_document_timestamp('17 Dec 2026 · 11:50 PM', localized_order_timestamp('2026-12-17 23:50:00'), 'Admin payment wall time');
expect_document_timestamp('18 Dec 2026 · 12:15 AM', localized_order_timestamp('2026-12-17 17:45:00', storedAsUtc: true), 'Admin refund crosses midnight');
expect_document_timestamp('17 Dec 2026 · 11:59 PM', localized_order_timestamp('2026-12-17 17:29:59', storedAsUtc: true), 'Refund just before Yangon midnight');

foreach (['', '2026-02-30 10:00:00', '2026-12-17 23:50:00' . "\0"] as $invalid) {
    expect_document_timestamp($invalid, localized_order_timestamp($invalid), 'Invalid wall time fallback');
    expect_document_timestamp($invalid, localized_order_timestamp($invalid, storedAsUtc: true), 'Invalid UTC fallback');
}

echo "PASS 13 document timestamp checks for Yangon wall time, UTC refunds, locales and invalid values.\n";
