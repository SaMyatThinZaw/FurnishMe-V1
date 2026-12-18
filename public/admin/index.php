<?php
require __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/admin_dashboard.php';
require_once __DIR__ . '/../../app/admin_analytics.php';
require_once __DIR__ . '/cashbook/_navigation.php';

header('Cache-Control: no-store');
require_admin();

$ordersState = dashboard_orders_state($pdo);
$orderCounts = dashboard_order_counts($pdo, $ordersState);
$codTotals = dashboard_cod_totals($pdo, $ordersState);
$cashActivity = cash_activity($pdo, pageSize: 3);
$productCounts = dashboard_product_counts($pdo);
$customerCount = dashboard_customer_count($pdo);
$newMessages = dashboard_new_messages($pdo);
$recentOrders = dashboard_recent_orders($pdo, $ordersState);
$analytics = dashboard_analytics($pdo, $_GET['analytics_days'] ?? null);
$adminActiveSection = 'dashboard';
$cashAvailable = $cashActivity['state'] === 'ok';
$codAvailable = $codTotals['state'] === 'ok';
// Cash Activity applies a tracking boundary when one exists. The COD total never does.
$cashStart = $cashAvailable ? $cashActivity['start'] : null;
$showAllTimeReceipts = $cashStart !== null || (!$cashAvailable && $codAvailable);
$dateFormat = app_locale() === 'my' ? 'd-m-Y' : 'M j, Y';

$h = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$stateLabel = static function (string $state): string {
    return translate($state === 'setup' ? 'dashboard_setup_required' : 'ui_unavailable');
};

$attentionCards = [
    [
        'label' => translate('dashboard_pending_orders'),
        'count' => $orderCounts['pending'] ?? null,
        'state' => $orderCounts['state'],
        'href' => 'orders/index.php?status=pending',
        'icon' => 'clock',
    ],
    [
        'label' => translate('dashboard_processing_orders'),
        'count' => $orderCounts['processing'] ?? null,
        'state' => $orderCounts['state'],
        'href' => 'orders/index.php?status=processing',
        'icon' => 'box-seam',
    ],
    [
        'label' => translate('dashboard_out_of_stock'),
        'count' => $productCounts['out_of_stock'] ?? null,
        'state' => $productCounts['state'],
        'note' => translate('dashboard_active_stock_scope'),
        'href' => 'stock/index.php?status=out',
        'icon' => 'boxes',
    ],
    [
        'label' => translate('dashboard_new_messages'),
        'count' => $newMessages['count'] ?? null,
        'state' => $newMessages['state'],
        'href' => 'messages/index.php?status=new',
        'icon' => 'envelope',
    ],
];
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_dashboard') ?> | FurnishMe</title>
    <?php require_once __DIR__ . '/../../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="../css/admin.css?v=<?= (int) filemtime(__DIR__ . '/../css/admin.css'); ?>">
    <script data-locale-messages="<?= locale_script_messages(['ui_loading_analytics']) ?>" src="<?= $h(app_url('js/admin-dashboard.js')) ?>?v=<?= (int) filemtime(__DIR__ . '/../js/admin-dashboard.js') ?>" defer></script>
</head>
<body class="admin-body">
    <div class="admin-shell admin-dashboard-shell">
        <?php require __DIR__ . '/../../components/admin_sidebar.php'; ?>

        <main class="admin-main admin-dashboard">
            <header class="admin-dash-header admin-dashboard-welcome">
                <div class="admin-dashboard-welcome-copy">
                    <h1><?= locale_html('ui_dashboard_overview') ?></h1>
                    <p class="admin-dashboard-greeting"><?= locale_html('dashboard_welcome', ['name' => $_SESSION['username'] ?? translate('ui_administrator')]) ?></p>
                </div>
            </header>

            <section class="admin-attention" aria-labelledby="needs-attention-heading">
                <h2 class="admin-dash-title" id="needs-attention-heading"><?= locale_html('ui_needs_attention') ?></h2>
                <div class="admin-attention-grid">
                    <?php foreach ($attentionCards as $card): ?>
                        <a class="admin-attention-card" href="<?= $h($card['href']) ?>">
                            <span class="admin-attention-icon"><i class="bi bi-<?= $h($card['icon']) ?>" aria-hidden="true"></i></span>
                            <span class="admin-attention-label">
                                <?= $h($card['label']) ?>
                                <?php if (isset($card['note'])): ?>
                                    <span class="admin-attention-note"><?= $h($card['note']) ?></span>
                                <?php endif; ?>
                            </span>
                            <?php if ($card['state'] === 'ok'): ?>
                                <strong class="admin-attention-count"><?= number_format($card['count']) ?></strong>
                            <?php else: ?>
                                <strong class="admin-attention-count admin-metric-unavailable"><?= $h($stateLabel($card['state'])) ?></strong>
                            <?php endif; ?>
                            <i class="bi bi-arrow-up-right admin-attention-arrow" aria-hidden="true"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="admin-panel admin-cash-summary" aria-labelledby="cash-summary-heading">
                <div class="admin-panel-head">
                    <div>
                        <h2 class="admin-dash-title" id="cash-summary-heading"><?= locale_html('ui_cash_at_a_glance') ?></h2>
                        <?php if ($cashAvailable): ?>
                            <p class="admin-dashboard-note admin-cash-scope">
                                <?= $cashStart === null
                                    ? locale_html('dashboard_cash_all_time_scope')
                                    : locale_html('dashboard_cash_since', ['date' => $cashStart->format($dateFormat)]) ?>
                            </p>
                        <?php endif; ?>
                    </div>
                    <a class="admin-btn admin-btn-secondary admin-btn-compact admin-dashboard-action" href="<?= $h(admin_cash_activity_url()) ?>"><?= locale_html('ui_view_cash_activity') ?><i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                </div>

                <dl class="admin-cash-summary-grid">
                    <div class="admin-cash-summary-net">
                        <dt><?= locale_html('ui_net_cod_collected') ?></dt>
                        <dd class="admin-cash-value<?= $cashAvailable ? '' : ' admin-metric-unavailable' ?>"><?= $cashAvailable ? $h(localized_kyat($cashActivity['net_kyat'])) : locale_html('ui_unavailable') ?></dd>
                        <dd class="admin-dashboard-note"><?= locale_html('dashboard_net_cod_definition') ?></dd>
                    </div>
                    <div>
                        <dt><?= locale_html('ui_cod_received') ?></dt>
                        <dd class="admin-cash-amount"><?= $cashAvailable ? $h(localized_kyat($cashActivity['received_kyat'])) : locale_html('ui_unavailable') ?></dd>
                        <?php if ($cashAvailable && $cashStart === null && $codAvailable): ?>
                            <dd class="admin-dashboard-note"><?= locale_html($codTotals['received_count'] === 1 ? 'dashboard_cod_payment_one' : 'dashboard_cod_payment_many', ['count' => number_format($codTotals['received_count'])]) ?></dd>
                        <?php endif; ?>
                    </div>
                    <div>
                        <dt><?= locale_html('ui_customer_refunds') ?></dt>
                        <dd class="admin-cash-amount"><?= $cashAvailable ? $h(localized_kyat($cashActivity['refund_kyat'])) : locale_html('ui_unavailable') ?></dd>
                    </div>
                    <div class="admin-cash-outstanding">
                        <dt><?= locale_html('ui_outstanding_cod') ?></dt>
                        <?php if ($codAvailable): ?>
                            <dd class="admin-cash-amount"><?= $h(localized_kyat($codTotals['unpaid_kyat'])) ?></dd>
                            <dd class="admin-dashboard-note"><?= locale_html($codTotals['unpaid_count'] === 1 ? 'dashboard_unpaid_one' : 'dashboard_unpaid_many', ['count' => number_format($codTotals['unpaid_count'])]) ?></dd>
                        <?php else: ?>
                            <dd class="admin-cash-amount"><?= $h($stateLabel($codTotals['state'])) ?></dd>
                        <?php endif; ?>
                    </div>
                    <?php if ($showAllTimeReceipts): ?>
                        <div class="admin-cash-all-time">
                            <dt><?= locale_html('ui_all_time_cod_received') ?></dt>
                            <?php if ($codAvailable): ?>
                                <dd class="admin-cash-amount"><?= $h(localized_kyat($codTotals['received_kyat'])) ?></dd>
                                <dd class="admin-dashboard-note"><?= locale_html($codTotals['received_count'] === 1 ? 'dashboard_cod_payment_one' : 'dashboard_cod_payment_many', ['count' => number_format($codTotals['received_count'])]) ?></dd>
                            <?php else: ?>
                                <dd class="admin-cash-amount"><?= $h($stateLabel($codTotals['state'])) ?></dd>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </dl>
                <?php if (!$cashAvailable): ?>
                    <p class="admin-dashboard-note admin-cash-warning"><?= locale_html('ui_cash_activity_cannot_be_verified_right_now') ?></p>
                <?php endif; ?>
            </section>

            <?php require __DIR__ . '/../../components/admin_dashboard_analytics.php'; ?>

            <section class="admin-management" aria-labelledby="management-heading">
                <div class="admin-panel-head">
                    <h2 class="admin-dash-title" id="management-heading"><?= locale_html('dashboard_management') ?></h2>
                    <nav class="admin-catalog-actions" aria-label="<?= locale_html('ui_catalog_actions') ?>">
                        <a class="admin-btn admin-btn-secondary admin-btn-compact admin-dashboard-action" href="products/create.php"><i class="bi bi-plus-lg" aria-hidden="true"></i><?= locale_html('ui_add_product') ?></a>
                        <a class="admin-btn admin-btn-secondary admin-btn-compact admin-dashboard-action" href="categories/create.php"><i class="bi bi-plus-lg" aria-hidden="true"></i><?= locale_html('ui_add_category') ?></a>
                    </nav>
                </div>
                <div class="admin-management-grid">
                    <article class="admin-panel">
                        <h3 id="customer-count-heading"><?= locale_html('ui_total_customers') ?></h3>
                        <?php if ($customerCount['state'] === 'ok'): ?>
                            <strong class="admin-management-value"><?= number_format($customerCount['count']) ?></strong>
                        <?php else: ?>
                            <p class="admin-dashboard-note"><?= locale_html('ui_the_customer_count_is_temporarily_unavailable') ?></p>
                        <?php endif; ?>
                        <a class="admin-panel-link" href="customers/index.php"><?= locale_html('ui_view_customers') ?></a>
                    </article>
                    <article class="admin-panel">
                        <h3 id="active-products-heading"><?= locale_html('dashboard_active_products') ?></h3>
                        <?php if ($productCounts['state'] === 'ok'): ?>
                            <strong class="admin-management-value"><?= number_format($productCounts['active']) ?></strong>
                        <?php else: ?>
                            <p class="admin-dashboard-note"><?= $h($stateLabel($productCounts['state'])) ?></p>
                        <?php endif; ?>
                        <a class="admin-panel-link" href="products/index.php<?= $productCounts['state'] === 'ok' ? '?status=active' : '' ?>"><?= locale_html('ui_view_products') ?></a>
                    </article>
                </div>
            </section>

            <section class="admin-panel admin-recent-orders" aria-labelledby="recent-orders-heading">
                <div class="admin-panel-head">
                    <div>
                        <h2 class="admin-dash-title" id="recent-orders-heading"><?= locale_html('ui_recent_orders') ?></h2>
                        <?php if ($orderCounts['state'] === 'ok'): ?>
                            <p class="admin-dashboard-note">
                                <?= locale_html($orderCounts['total'] === 1 ? 'dashboard_orders_one' : 'dashboard_orders_many', ['count' => number_format($orderCounts['total'])]) ?>
                                <span aria-hidden="true">&middot;</span>
                                <a class="admin-panel-link" href="orders/index.php?status=completed"><?= locale_html('dashboard_orders_completed', ['count' => number_format($orderCounts['completed'])]) ?></a>
                            </p>
                        <?php endif; ?>
                    </div>
                    <a class="admin-btn admin-btn-secondary admin-btn-compact admin-dashboard-action" href="orders/index.php"><?= locale_html('ui_view_all_orders') ?><i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                </div>
                <?php if ($recentOrders['state'] !== 'ok'): ?>
                    <p class="admin-empty"><?= locale_html($recentOrders['state'] === 'setup' ? 'dashboard_orders_setup' : 'dashboard_orders_unavailable') ?></p>
                <?php elseif ($recentOrders['orders'] === []): ?>
                    <p class="admin-empty"><?= locale_html('ui_no_orders_have_been_placed_yet') ?></p>
                <?php else: ?>
                    <table class="admin-table admin-recent-table" role="table" aria-labelledby="recent-orders-heading">
                        <thead role="rowgroup">
                            <tr role="row">
                                <th scope="col" role="columnheader"><?= locale_html('ui_order') ?></th>
                                <th scope="col" role="columnheader"><?= locale_html('ui_status_payment') ?></th>
                                <th scope="col" role="columnheader"><?= locale_html('ui_total') ?></th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            <?php foreach ($recentOrders['orders'] as $order): ?>
                                <?php $createdAt = strtotime((string) $order['created_at']); ?>
                                <tr role="row">
                                    <th scope="row" role="rowheader">
                                        <strong class="admin-recent-reference"><?= $h($order['order_reference']) ?></strong>
                                        <div class="admin-recent-meta">
                                            <span><?= $h($order['username']) ?></span>
                                            <time datetime="<?= $h($order['created_at']) ?>"><?= $h($createdAt === false ? $order['created_at'] : date($dateFormat, $createdAt)) ?></time>
                                        </div>
                                    </th>
                                    <td role="cell">
                                        <div class="admin-recent-statuses">
                                            <span class="admin-status admin-order-status-<?= $h($order['status']) ?>"><?= $h(order_status_label((string) $order['status'])) ?></span>
                                            <span class="admin-status admin-pay-<?= $h($order['payment_state']) ?>"><?= $h(order_payment_label($order['payment_state'])) ?></span>
                                        </div>
                                    </td>
                                    <td role="cell">
                                        <strong class="admin-recent-total"><?= $h($order['total_display']) ?></strong>
                                        <a class="admin-panel-link admin-recent-detail-link" href="orders/detail.php?id=<?= (int) $order['id'] ?>" aria-label="<?= locale_html('view_named_order_details', ['reference' => $order['order_reference']]) ?>"><?= locale_html('ui_view_details') ?></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <section class="admin-panel admin-cash-recent" aria-labelledby="cash-recent-heading">
                <div class="admin-panel-head">
                    <h2 class="admin-dash-title" id="cash-recent-heading"><?= locale_html('ui_recent_cash_activity') ?></h2>
                    <a class="admin-btn admin-btn-secondary admin-btn-compact admin-dashboard-action" href="<?= $h(admin_cash_activity_url()) ?>"><?= locale_html('ui_view_all_cash_activity') ?><i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                </div>
                <?php if ($cashActivity['state'] !== 'ok'): ?>
                    <p class="admin-empty"><?= locale_html('ui_recent_cash_transactions_are_temporarily_unavailable') ?></p>
                <?php elseif ($cashActivity['rows'] === []): ?>
                    <p class="admin-empty"><?= locale_html('ui_no_cash_transactions_have_been_recorded') ?></p>
                <?php else: ?>
                    <ul class="cashbook-recent">
                        <?php foreach ($cashActivity['rows'] as $row): ?>
                            <?php $date = $row['occurred_at']; ?>
                            <li>
                                <span class="admin-cash-event">
                                    <strong><?= locale_html('cash_activity_' . $row['entry_type']) ?></strong>
                                    <time class="admin-dashboard-note" datetime="<?= $h($date->format(DATE_ATOM)) ?>"><?= $h($date->format($dateFormat) . ' · ' . $date->format('H:i')) ?></time>
                                </span>
                                <a class="admin-panel-link" href="<?= $h(admin_cash_activity_order_url((int) $row['order_id'])) ?>"><?= $h($row['order_reference']) ?></a>
                                <span class="admin-cash-event-amount">
                                    <span class="admin-dashboard-note"><?= locale_html($row['entry_type'] === 'cod_payment' ? 'ui_cash_in' : 'ui_cash_out') ?></span>
                                    <strong><?= $h(localized_kyat($row['amount_kyat'])) ?></strong>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </main>
    </div>
</body>
</html>
