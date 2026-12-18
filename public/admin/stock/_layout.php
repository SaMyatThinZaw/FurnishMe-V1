<?php

declare(strict_types=1);

function admin_stock_h(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_stock_url(string $file = 'index.php', array $query = []): string
{
    return app_url('admin/stock/' . $file . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986)));
}

function admin_stock_start(string $page): void
{
    $adminActiveSection = 'stock';
    [$titleKey, $descriptionKey] = match ($page) {
        'overview' => ['ui_stock', 'stock_overview_description'],
        'history' => ['ui_stock_movement_history', 'stock_history_description'],
        'adjust' => ['stock_adjust_title', null],
        'review' => ['stock_review_title', 'stock_review_notice'],
        'lookup' => ['stock_check_title', null],
    };
    ?>
    <!DOCTYPE html>
    <html lang="<?= app_locale() ?>">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= locale_html($titleKey) ?> | FurnishMe <?= locale_html('ui_admin') ?></title>
        <?php require_once __DIR__ . '/../../../components/favicon.php'; ?>
        <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
        <link rel="stylesheet" href="<?= admin_stock_h(app_url('css/admin.css')) ?>?v=<?= (int) filemtime(__DIR__ . '/../../css/admin.css') ?>">
    </head>
    <body class="admin-body">
    <div class="admin-shell">
        <?php require __DIR__ . '/../../../components/admin_sidebar.php'; ?>
        <main class="admin-main admin-stock">
            <header class="admin-dash-header admin-orders-header admin-page-hero admin-stock-hero">
                <div class="admin-page-hero-copy">
                    <?php if ($page !== 'overview'): ?>
                        <a class="admin-orders-back" href="<?= admin_stock_h(admin_stock_url()) ?>"><?= locale_html('ui_stock_overview') ?></a>
                    <?php endif; ?>
                    <h1><?= locale_html($titleKey) ?></h1>
                    <?php if ($descriptionKey !== null): ?><p><?= locale_html($descriptionKey) ?></p><?php endif; ?>
                    <div class="admin-toolbar">
                        <a class="admin-dashboard-link" href="<?= admin_stock_h(app_url('admin/index.php')) ?>"><?= locale_html('ui_dashboard') ?></a>
                        <?php if ($page !== 'history'): ?>
                            <a class="admin-btn admin-btn-outline" href="<?= admin_stock_h(admin_stock_url('history.php')) ?>"><?= locale_html('ui_stock_movement_history') ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            </header>
    <?php
}

function admin_stock_end(): void
{
    echo '</main></div></body></html>';
}

function admin_stock_notice(string $message, string $type = 'warning'): void
{
    ?>
    <p class="admin-message admin-message-<?= admin_stock_h($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>"><?= admin_stock_h($message) ?></p>
    <?php
}

function admin_stock_schema_notice(string $state): void
{
    admin_stock_notice(admin_stock_schema_message($state));
}

function admin_stock_schema_message(string $state): string
{
    return translate(match ($state) {
        'missing', 'unverified', 'incompatible', 'provenance_pending', 'unsupported_runtime' => 'stock_service_' . $state,
        default => 'stock_service_unavailable',
    });
}

function admin_stock_error(int $status, string $message): void
{
    http_response_code($status);
    admin_stock_start('adjust');
    echo '<section class="admin-panel">';
    admin_stock_notice($message, 'error');
    echo '</section>';
    admin_stock_end();
}

function admin_stock_table_start(string $label): void
{
    ?>
    <div class="admin-table-wrap">
        <table class="admin-table admin-record-table" role="table" aria-label="<?= admin_stock_h($label) ?>">
    <?php
}
