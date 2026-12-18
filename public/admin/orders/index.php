<?php
require __DIR__ . '/../../../app/bootstrap.php';

require_admin();
$adminActiveSection = 'orders';
$formatOrderDate = static function (string $value): string {
    $time = strtotime($value);
    return $time === false ? localized_db_timestamp($value)
        : date(app_locale() === 'my' ? 'd-m-Y H:i' : 'M j, Y · H:i', $time);
};

$allowedStatuses = ['pending', 'processing', 'completed', 'cancelled'];
$selectedStatus = isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], $allowedStatuses, true)
    ? $_GET['status']
    : '';
$allowedPayments = ['paid', 'refunded', 'unpaid'];
$selectedPayment = isset($_GET['payment']) && is_string($_GET['payment']) && in_array($_GET['payment'], $allowedPayments, true)
    ? $_GET['payment']
    : '';
$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
if (strlen($search) > 760 || preg_match('/\A[^\p{Cc}]{0,190}\z/u', $search) !== 1) {
    $search = '';
}
$orders = [];
$paymentStates = [];
$paymentAvailable = true;
$errorMessage = '';
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$requestedPage = $page;
$pageCount = 1;
$total = 0;
try {
    $schemaState = commerce_schema_state($pdo);
    if ($schemaState !== 'ready') {
        $errorMessage = commerce_schema_message($schemaState, true);
    } else {
        // Check financial read access independently of whether the current page
        // has rows. If unavailable, retain the existing unfiltered fallback.
        $paymentAvailable = orders_payment_lookup($pdo, [])['available'];
        if ($paymentAvailable) {
            try {
                $pdo->query('SELECT p.order_id, r.id FROM order_payments p LEFT JOIN order_refunds r ON r.payment_id = p.id LIMIT 0');
            } catch (PDOException $exception) {
                $paymentAvailable = false;
            }
        }
        do {
            $retryWithoutPayment = false;
            $from = ' FROM orders AS o INNER JOIN users AS u ON u.id = o.user_id';
            $conditions = [];
            $parameters = [];
            if ($search !== '') {
                $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
                $conditions[] = "(o.order_reference LIKE :reference ESCAPE '!' OR u.username LIKE :username ESCAPE '!' OR u.email LIKE :email ESCAPE '!')";
                $parameters += ['reference' => $pattern, 'username' => $pattern, 'email' => $pattern];
            }
            if ($selectedStatus !== '') {
                $conditions[] = 'o.status = :status';
                $parameters['status'] = $selectedStatus;
            }
            if ($selectedPayment !== '' && $paymentAvailable) {
                $from .= ' LEFT JOIN order_payments AS p ON p.order_id = o.id'
                    . ' LEFT JOIN order_refunds AS r ON r.payment_id = p.id';
                $conditions[] = match ($selectedPayment) {
                    'unpaid' => 'p.id IS NULL',
                    'paid' => 'p.id IS NOT NULL AND r.id IS NULL',
                    'refunded' => 'r.id IS NOT NULL',
                };
            }
            $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
            $count = $pdo->prepare('SELECT COUNT(*)' . $from . $where);
            $count->execute($parameters);
            $total = (int) $count->fetchColumn();
            $pageCount = max(1, (int) ceil($total / 10));
            $page = min($requestedPage, $pageCount);
            $offset = ($page - 1) * 10;
            $sql = 'SELECT o.id, o.order_reference, o.order_total, o.status, o.created_at,
                           u.username, u.email' . $from . $where . ' ORDER BY o.id DESC LIMIT 10 OFFSET :offset';
            $statement = $pdo->prepare($sql);
            foreach ($parameters as $name => $value) {
                $statement->bindValue(':' . $name, $value, PDO::PARAM_STR);
            }
            $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
            $statement->execute();
            $orders = $statement->fetchAll(PDO::FETCH_ASSOC);
            if ($paymentAvailable && $orders !== []) {
                $paymentLookup = orders_payment_lookup($pdo, $orders);
                $paymentStates = $paymentLookup['states'];
                $paymentAvailable = $paymentLookup['available'];
                // The financial tables may become inaccessible after the probe.
                // In that case the established UI shows unfiltered orders.
                $retryWithoutPayment = !$paymentAvailable && $selectedPayment !== '';
            }
        } while ($retryWithoutPayment);
    }
} catch (PDOException $exception) {
    $errorMessage = translate('ui_order_management_is_temporarily_unavailable_please_try_a');
}
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_order_management') ?></title>
    <?php require_once __DIR__ . '/../../../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="../../css/admin.css?v=<?= (int) filemtime(__DIR__ . '/../../css/admin.css'); ?>">
</head>
<body class="admin-body">
    <div class="admin-shell">
        <?php require __DIR__ . '/../../../components/admin_sidebar.php'; ?>

        <main class="admin-main admin-orders-list-page">
            <header class="admin-dash-header admin-orders-header admin-page-hero">
                <div class="admin-page-hero-copy">
                    <p class="admin-eyebrow">FurnishMe <?= locale_html('ui_admin') ?></p>
                    <h1><?= locale_html('ui_order_management') ?></h1>
                    <a class="admin-dashboard-link" href="<?= htmlspecialchars(app_url('admin/index.php'), ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('ui_dashboard') ?></a>
                </div>
            </header>
            <section class="admin-panel admin-order-list">
                <?php if ($errorMessage !== ''): ?>
                    <p class="admin-message admin-message-warning"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
                <?php else: ?>
                    <?php if (!$paymentAvailable): ?>
                        <p class="admin-message admin-message-warning"><?= locale_html('ui_payment_states_and_payment_filtering_are_temporarily_una') ?></p>
                    <?php endif; ?>
                    <form method="get" class="admin-filter-form">
                        <div class="orders-search">
                            <label for="search"><?= locale_html('orders_search') ?></label>
                            <input id="search" name="search" type="search" maxlength="190" value="<?= htmlspecialchars($search, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" placeholder="<?= locale_html('orders_search_hint') ?>">
                        </div>
                        <div><label for="status"><?= locale_html('ui_order_status') ?></label>
                        <select id="status" name="status"><option value=""><?= locale_html('ui_all_statuses') ?></option><?php foreach ($allowedStatuses as $status): ?><option value="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"<?= $selectedStatus === $status ? ' selected' : '' ?>><?= htmlspecialchars(order_status_label($status), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                        <div><label for="payment"><?= locale_html('ui_payment_status_1f65bccb') ?></label>
                        <select id="payment" name="payment"<?= $paymentAvailable ? '' : ' disabled' ?>><option value=""><?= locale_html($paymentAvailable ? 'orders_all_payments' : 'orders_payment_filter_unavailable') ?></option><?php if ($paymentAvailable): foreach ($allowedPayments as $payment): ?><option value="<?= htmlspecialchars($payment, ENT_QUOTES, 'UTF-8') ?>"<?= $selectedPayment === $payment ? ' selected' : '' ?>><?= htmlspecialchars(order_payment_label($payment), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; endif; ?></select></div>
                        <button class="admin-btn admin-btn-secondary" type="submit"><?= locale_html('search') ?></button>
                        <a class="admin-btn admin-btn-outline" href="index.php"><?= locale_html('orders_reset_filters') ?></a>
                    </form>
                    <p class="orders-result-count"><?= locale_html('orders_result_summary', [
                        'start' => number_format($total === 0 ? 0 : $offset + 1),
                        'end' => number_format(min($page * 10, $total)),
                        'total' => number_format($total),
                    ]) ?></p>
                    <?php if ($orders === []): ?>
                        <p class="admin-empty"><?= locale_html($search !== '' || $selectedStatus !== '' || ($paymentAvailable && $selectedPayment !== '') ? 'orders_admin_no_matches' : 'orders_admin_empty') ?></p>
                    <?php else: ?>
                        <div class="admin-table-wrap orders-desktop"><table class="admin-table orders-table"><thead><tr><th scope="col"><?= locale_html('ui_order_reference') ?></th><th scope="col"><?= locale_html('ui_customer') ?></th><th scope="col"><?= locale_html('orders_date') ?></th><th scope="col"><?= locale_html('ui_order_status') ?></th><th scope="col"><?= locale_html('ui_payment_status_1f65bccb') ?></th><th scope="col" class="list-money"><?= locale_html('ui_order_total') ?></th><th scope="col"><?= locale_html('ui_action') ?></th></tr></thead><tbody>
                        <?php foreach ($orders as $order): ?>
                            <?php $paymentState = $paymentStates[(int) $order['id']] ?? 'unavailable'; ?>
                            <tr><td class="list-reference"><?= htmlspecialchars((string) $order['order_reference'], ENT_QUOTES, 'UTF-8') ?></td><td><strong><?= htmlspecialchars((string) $order['username'], ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars((string) $order['email'], ENT_QUOTES, 'UTF-8') ?></small></td><td><?= htmlspecialchars($formatOrderDate((string) $order['created_at']), ENT_QUOTES, 'UTF-8') ?></td><td><span class="admin-status admin-order-status-<?= htmlspecialchars((string) $order['status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(order_status_label((string) $order['status']), ENT_QUOTES, 'UTF-8') ?></span></td><td><span class="admin-status admin-pay-<?= htmlspecialchars($paymentState, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(order_payment_label($paymentState), ENT_QUOTES, 'UTF-8') ?></span></td><td class="list-money"><?= htmlspecialchars(localized_kyat(decimal_to_kyat((string) $order['order_total'])), ENT_QUOTES, 'UTF-8') ?></td><td><a class="admin-btn admin-btn-secondary admin-btn-compact list-action" href="detail.php?id=<?= (int) $order['id'] ?>" aria-label="<?= locale_html('orders_view_details_named', ['reference' => $order['order_reference']]) ?>"><?= locale_html('ui_view_details') ?></a></td></tr>
                        <?php endforeach; ?>
                        </tbody></table></div>
                        <ul class="responsive-list-cards" aria-label="<?= locale_html('ui_orders') ?>">
                        <?php foreach ($orders as $order): ?>
                            <?php $paymentState = $paymentStates[(int) $order['id']] ?? 'unavailable'; ?>
                            <li class="responsive-list-card">
                                <div class="list-card-heading"><strong class="list-reference"><?= htmlspecialchars((string) $order['order_reference'], ENT_QUOTES, 'UTF-8') ?></strong><strong class="list-money"><?= htmlspecialchars(localized_kyat(decimal_to_kyat((string) $order['order_total'])), ENT_QUOTES, 'UTF-8') ?></strong></div>
                                <p><strong><?= htmlspecialchars((string) $order['username'], ENT_QUOTES, 'UTF-8') ?></strong> &middot; <?= htmlspecialchars($formatOrderDate((string) $order['created_at']), ENT_QUOTES, 'UTF-8') ?></p>
                                <p><?= htmlspecialchars((string) $order['email'], ENT_QUOTES, 'UTF-8') ?></p>
                                <div class="list-card-badges"><span class="admin-status admin-order-status-<?= htmlspecialchars((string) $order['status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(order_status_label((string) $order['status']), ENT_QUOTES, 'UTF-8') ?></span><span class="admin-status admin-pay-<?= htmlspecialchars($paymentState, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(order_payment_label($paymentState), ENT_QUOTES, 'UTF-8') ?></span></div>
                                <div class="list-card-footer"><a class="admin-btn admin-btn-secondary admin-btn-compact list-action" href="detail.php?id=<?= (int) $order['id'] ?>" aria-label="<?= locale_html('orders_view_details_named', ['reference' => $order['order_reference']]) ?>"><?= locale_html('ui_view_details') ?></a></div>
                            </li>
                        <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($pageCount >= 1): ?>
                        <?php $pageUrl = static function (int $target) use ($search, $selectedStatus, $selectedPayment): string {
                            return '?' . http_build_query(array_filter(['search' => $search, 'status' => $selectedStatus, 'payment' => $selectedPayment, 'page' => $target], static fn ($value): bool => $value !== ''), '', '&', PHP_QUERY_RFC3986);
                        }; ?>
                        <nav class="admin-pagination list-pages" aria-label="<?= locale_html('ui_order_pages') ?>">
                            <?php if ($page > 1): ?><a class="admin-btn admin-btn-secondary admin-btn-compact list-action" rel="prev" href="<?= htmlspecialchars($pageUrl($page - 1), ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('ui_previous') ?></a><?php else: ?><span class="admin-btn admin-btn-secondary admin-btn-compact list-action" aria-disabled="true"><?= locale_html('ui_previous') ?></span><?php endif; ?>
                            <span><?= locale_page_position($page, $pageCount) ?></span>
                            <?php if ($page < $pageCount): ?><a class="admin-btn admin-btn-secondary admin-btn-compact list-action" rel="next" href="<?= htmlspecialchars($pageUrl($page + 1), ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('ui_next') ?></a><?php else: ?><span class="admin-btn admin-btn-secondary admin-btn-compact list-action" aria-disabled="true"><?= locale_html('ui_next') ?></span><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
    <script>
        document.querySelectorAll('.admin-filter-form select').forEach(function (select) {
            select.addEventListener('change', function () {
                this.form.requestSubmit();
            });
        });
    </script>
</body>
</html>
