<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_navigation.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$filters = admin_cash_activity_filters($_GET);
$type = $filters['entry_type'];
$page = $filters['page'];
$activity = cash_activity($pdo, $type, $page, 10);
if ($activity['state'] === 'ok') {
    $page = $activity['page'];
}
$adminActiveSection = 'cashbook';
$h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

if ($activity['state'] !== 'ok') {
    http_response_code(503);
}
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_cash_activity') ?> | FurnishMe</title>
    <?php require_once __DIR__ . '/../../../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= $h(app_url('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= $h(app_url('css/admin.css')) ?>?v=<?= (int) filemtime(__DIR__ . '/../../css/admin.css') ?>">
    <script src="<?= $h(app_url('admin/cashbook/cashbook.js')) ?>?v=<?= (int) filemtime(__DIR__ . '/cashbook.js') ?>" defer></script>
</head>
<body class="admin-body">
<div class="admin-shell">
    <?php require __DIR__ . '/../../../components/admin_sidebar.php'; ?>
    <main class="admin-main admin-cashbook">
        <header class="admin-dash-header admin-orders-header admin-page-hero admin-cashbook-header">
            <div class="admin-page-hero-copy">
                <h1><?= locale_html('ui_cash_activity') ?></h1>
                <p><?= locale_html('ui_all_recorded_cod_payments_and_customer_refunds_times_sho') ?></p>
                <div class="admin-toolbar">
                    <a class="admin-dashboard-link" href="<?= $h(app_url('admin/index.php')) ?>"><?= locale_html('ui_dashboard') ?></a>
                </div>
            </div>
        </header>
        <section class="admin-panel admin-order-list" id="transaction-history" aria-labelledby="cash-activity-history-title">
            <h2 id="cash-activity-history-title" class="admin-dash-title"><?= locale_html('ui_transaction_history') ?></h2>
            <form method="get" action="<?= $h(admin_cash_activity_url()) ?>#transaction-history" class="admin-product-form cashbook-filter" data-cash-activity-filter>
                <div class="admin-product-field">
                    <label for="history-type"><?= locale_html('ui_transaction_type') ?></label>
                    <select id="history-type" name="entry_type">
                        <?php foreach (array_keys(CASH_ACTIVITY_FILTERS) as $value): ?>
                            <option value="<?= $h($value) ?>"<?= $value === $type ? ' selected' : '' ?>><?= locale_html('cash_activity_filter_' . ($value === '' ? 'all' : $value)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <noscript><button class="admin-btn admin-btn-secondary" type="submit"><?= locale_html('ui_filter_history') ?></button></noscript>
            </form>

            <?php if ($activity['state'] !== 'ok'): ?>
                <p class="admin-message admin-message-warning" role="status"><?= locale_html('ui_cash_activity_is_temporarily_unavailable') ?></p>
            <?php elseif ($activity['rows'] === []): ?>
                <p class="admin-empty"><?= locale_html('ui_no_transactions_on_this_page') ?></p>
            <?php else: ?>
                <div class="admin-table-wrap orders-desktop" role="region" aria-label="<?= locale_html('ui_cash_activity_table') ?>">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th scope="col"><?= locale_html('ui_date') ?></th><th scope="col"><?= locale_html('ui_transaction_type_e9c992fe') ?></th><th scope="col"><?= locale_html('ui_order_reference_description') ?></th>
                                <th scope="col" class="admin-col-money"><?= locale_html('ui_cash_in') ?></th><th scope="col" class="admin-col-money"><?= locale_html('ui_cash_out') ?></th>
                                <th scope="col" class="admin-col-actions"><?= locale_html('ui_action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activity['rows'] as $row): ?>
                                <?php
                                $payment = $row['entry_type'] === 'cod_payment';
                                $amount = $h(localized_kyat($row['amount_kyat']));
                                $date = $row['occurred_at'];
                                ?>
                                <tr>
                                    <td><time datetime="<?= $h($date->format(DATE_ATOM)) ?>"><?= $h($date->format(app_locale() === 'my' ? 'd-m-Y H:i:s' : 'M j, Y H:i:s')) ?></time></td>
                                    <td><?= locale_html('cash_activity_' . $row['entry_type']) ?></td>
                                    <td class="cashbook-history-text">
                                        <?= $h($row['order_reference']) ?>
                                        <?php if ($row['description'] !== null): ?><small><?= $h($row['description']) ?></small><?php endif; ?>
                                    </td>
                                    <td class="admin-col-money"><?= $payment ? $amount : '&mdash;' ?></td>
                                    <td class="admin-col-money"><?= $payment ? '&mdash;' : $amount ?></td>
                                    <td class="admin-col-actions">
                                        <a class="admin-btn admin-btn-secondary admin-btn-compact list-action"
                                            href="<?= $h(admin_cash_activity_order_url((int) $row['order_id'], $type, $page)) ?>"
                                            aria-label="<?= locale_html('view_named_order', ['reference' => $row['order_reference']]) ?>"><?= locale_html('ui_view_order') ?></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <ul class="responsive-list-cards" aria-label="<?= locale_html('ui_cash_activity_transactions') ?>">
                    <?php foreach ($activity['rows'] as $row): ?>
                        <?php $payment = $row['entry_type'] === 'cod_payment'; $date = $row['occurred_at']; ?>
                        <li class="responsive-list-card">
                            <div class="list-card-heading"><strong><?= locale_html('cash_activity_' . $row['entry_type']) ?></strong><strong class="list-money"><?= locale_html($payment ? 'cash_activity_amount_in' : 'cash_activity_amount_out', ['amount' => localized_kyat($row['amount_kyat'])]) ?></strong></div>
                            <p><time datetime="<?= $h($date->format(DATE_ATOM)) ?>"><?= $h($date->format(app_locale() === 'my' ? 'd-m-Y H:i:s' : 'M j, Y H:i:s')) ?></time></p>
                            <p class="list-reference"><?= locale_html('cash_activity_order_reference', ['reference' => $row['order_reference']]) ?></p>
                            <?php if ($row['description'] !== null): ?><p class="list-description"><?= $h($row['description']) ?></p><?php endif; ?>
                            <div class="list-card-footer"><a class="admin-btn admin-btn-secondary admin-btn-compact list-action" href="<?= $h(admin_cash_activity_order_url((int) $row['order_id'], $type, $page)) ?>" aria-label="<?= locale_html('view_named_order', ['reference' => $row['order_reference']]) ?>"><?= locale_html('ui_view_order') ?></a></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($activity['state'] === 'ok' && $activity['pages'] > 1): ?>
                <nav class="cashbook-actions cashbook-pages" aria-label="<?= locale_html('ui_cash_activity_pages') ?>">
                    <?php if ($page > 1): ?>
                        <a class="admin-btn admin-btn-secondary admin-btn-compact list-action" rel="prev" href="<?= $h(admin_cash_activity_url($type, $page - 1)) ?>#transaction-history"><?= locale_html('ui_previous') ?></a>
                    <?php else: ?>
                        <span class="admin-btn admin-btn-secondary admin-btn-compact list-action" aria-disabled="true"><?= locale_html('ui_previous') ?></span>
                    <?php endif; ?>
                    <span><?= locale_page_position($page, $activity['pages']) ?></span>
                    <?php if ($activity['has_next']): ?>
                        <a class="admin-btn admin-btn-secondary admin-btn-compact list-action" rel="next" href="<?= $h(admin_cash_activity_url($type, $page + 1)) ?>#transaction-history"><?= locale_html('ui_next') ?></a>
                    <?php else: ?>
                        <span class="admin-btn admin-btn-secondary admin-btn-compact list-action" aria-disabled="true"><?= locale_html('ui_next') ?></span>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    </main>
</div>
</body>
</html>
