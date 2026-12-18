<?php

/**
 * Sets up configuration and session state before opening the runtime database.
 * Route controllers still enforce roles, record ownership and CSRF. An order
 * route can defer the locale change until it verifies the active account role.
 */

require __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/abuse.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/catalogue_text.php';
$pdo = createRuntimeDatabaseConnection($config);
if (empty($deferLocalePreference)) {
    handle_locale_preference();
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/account_identity.php';

require_once __DIR__ . '/product_image.php';
require_once __DIR__ . '/cart.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/contact.php';
