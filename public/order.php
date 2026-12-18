<?php
$deferLocalePreference = true;
require __DIR__ . '/../app/bootstrap.php';

$currentAccount = resolve_session_account($pdo, $_SESSION['user_id'] ?? null);

if (in_array($currentAccount['status'], ['invalid_session', 'inactive', 'missing', 'invalid'], true)) {
    if (session_has_authentication_state($_SESSION)) {
        clear_session_authentication();
    }
    header('Location: ' . app_url('login.php?return_to=orders'));
    exit;
}

if ($currentAccount['status'] === 'active') {
    $_SESSION['role'] = $currentAccount['role'];
    locale_area($currentAccount['role'] === 'admin' ? 'admin' : 'customer');
    handle_locale_preference();
}

$orderId = isset($_GET['id']) && is_string($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : false;
if ($orderId === false || $orderId < 1) {
    http_response_code(404);
    require __DIR__ . '/errors/404.php';
    exit;
}

$isAdministrator = $currentAccount['role'] === 'admin';
$orderLocale = app_locale($isAdministrator ? 'admin' : 'customer');
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$orderUrl = app_url('order.php?id=' . (int) $orderId);
$deliveryResult = [];
$deliveryMessage = '';
$deliverySaved = false;
if ($requestMethod === 'POST' && $currentAccount['status'] === 'active') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if ($currentAccount['role'] !== 'customer' || !is_string($csrfToken) || !csrf_verify($csrfToken)) {
        http_response_code(403);
        require __DIR__ . '/errors/403.php';
        exit;
    }
}
$isPaid = false;
$paymentState = ['state' => 'unavailable', 'payment' => null];
$paymentAmountKyat = 0;
$paymentUnavailable = true;
$documentTitle = translate('ui_order_summary');
$backUrl = app_url('orders.php');
$backLabel = translate('ui_back_to_my_orders');

if ($currentAccount['status'] === 'error') {
    http_response_code(503);
    $availabilityMessage = translate('ui_order_details_are_temporarily_unavailable_please_try_aga');
} else {
    try {
        $schemaState = commerce_schema_state($pdo);
    } catch (PDOException $exception) {
        $schemaState = 'error';
    }
    if ($schemaState !== 'ready') {
        http_response_code(503);
        $availabilityMessage = $schemaState === 'error'
            ? translate('ui_order_details_are_temporarily_unavailable_please_try_aga')
            : commerce_schema_message($schemaState, $isAdministrator);
    } else {
        try {
            if ($requestMethod === 'POST') {
                $deliveryResult = update_order_delivery($pdo, (int) $orderId, $currentAccount['id'], $_POST);
                switch ($deliveryResult['state']) {
                    case 'saved':
                        $_SESSION['delivery_saved_order_id'] = (int) $orderId;
                        header('Location: ' . $orderUrl . '#customer-order-delivery-title', true, 303);
                        exit;
                    case 'not_found':
                        http_response_code(404);
                        require __DIR__ . '/errors/404.php';
                        exit;
                    case 'invalid':
                        http_response_code(422);
                        break;
                    default:
                        $deliveryMessage = match ($deliveryResult['state']) {
                            'processing' => translate('ui_this_order_is_now_being_processed_delivery_details_can_n'),
                            'locked' => translate('ui_delivery_details_can_no_longer_be_changed_for_this_order'),
                            'payment_changed' => translate('ui_payment_has_been_recorded_delivery_details_can_no_longer'),
                            'payment_unavailable' => translate('ui_payment_status_could_not_be_verified_delivery_details_we'),
                            'stale' => translate('ui_the_saved_delivery_details_changed_open_edit_details_aga'),
                            'unconfirmed' => translate('ui_we_could_not_confirm_whether_your_delivery_details_were'),
                            default => translate('ui_delivery_details_could_not_be_saved_please_try_again'),
                        };
                        http_response_code(in_array($deliveryResult['state'], ['failed', 'unconfirmed', 'payment_unavailable'], true) ? 503 : 409);
                }
            }
            $orderSql = 'SELECT id, order_reference, recipient_name, phone_number, delivery_address,
                                delivery_notes, currency, order_total, payment_method, status, created_at
                         FROM orders
                         WHERE id = :id';
            $orderParameters = ['id' => (int) $orderId];
            if (!$isAdministrator) {
                $orderSql .= ' AND user_id = :user_id';
                $orderParameters['user_id'] = $currentAccount['id'];
            }
            $orderSql .= ' LIMIT 1';
            $orderStatement = $pdo->prepare($orderSql);
            $orderStatement->execute($orderParameters);
            $order = $orderStatement->fetch(PDO::FETCH_ASSOC);
            if ($order === false) {
                http_response_code(404);
                require __DIR__ . '/errors/404.php';
                exit;
            }
            if ($isAdministrator) {
                $backUrl = app_url('admin/orders/detail.php?id=' . (int) $order['id']);
                $backLabel = translate('ui_back_to_admin_order');
            }
            $itemsStatement = $pdo->prepare(
                'SELECT product_name_en, product_name_my, sku, unit_price, quantity, line_total
                 FROM order_items WHERE order_id = :order_id ORDER BY id ASC'
            );
            $itemsStatement->execute(['order_id' => (int) $order['id']]);
            $items = $itemsStatement->fetchAll(PDO::FETCH_ASSOC);

            try {
                $paymentState = order_payment_state($pdo, (int) $order['id']);
                if (!$isAdministrator && $paymentState['state'] === 'unpaid'
                    && (orders_payment_states($pdo, [$order])[(int) $order['id']] ?? 'unavailable') !== 'unpaid') {
                    $paymentState = ['state' => 'unavailable', 'payment' => null];
                }
                if ($paymentState['state'] === 'paid') {
                    $paymentAmountKyat = decimal_to_kyat((string) $paymentState['payment']['amount']);
                }
            } catch (Throwable $exception) {
                $paymentState = ['state' => 'unavailable', 'payment' => null];
                $paymentAmountKyat = 0;
            }
            $isPaid = $paymentState['state'] === 'paid';
            $paymentUnavailable = $paymentState['state'] === 'unavailable';
            $payment = $isPaid ? $paymentState['payment'] : null;
            $refundState = $isPaid ? order_refund_state($pdo, (int) $payment['id']) : ['state' => 'none', 'refund' => null];
            $refund = $refundState['refund'];
            $paymentStatus = order_document_payment_status($paymentState, $refundState);
            $cancelledUnpaid = $paymentStatus === 'unpaid' && $order['status'] === 'cancelled';
            $documentTitle = match ($paymentStatus) {
                'paid' => translate('ui_payment_receipt'),
                'refunded' => translate('ui_payment_receipt_refunded'),
                default => $cancelledUnpaid ? translate('ui_cancelled_order_summary') : translate('ui_order_summary'),
            };
            if (!$isAdministrator) {
                $canEditDelivery = order_delivery_can_edit($order['status'], $paymentState['state']);
                $showDeliveryForm = $canEditDelivery && ($requestMethod === 'GET'
                    ? ($_GET['edit'] ?? '') === 'delivery'
                    : ($deliveryResult['state'] ?? '') === 'invalid');
                if ($showDeliveryForm) {
                    $deliveryValues = $deliveryResult['values'] ?? order_delivery_values($order);
                    $deliveryErrors = $deliveryResult['errors'] ?? [];
                    $deliveryVersion = $deliveryResult['version'] ?? order_delivery_version($order);
                } elseif (($deliveryResult['state'] ?? '') === 'invalid') {
                    http_response_code(409);
                    $deliveryMessage = translate('ui_delivery_details_can_no_longer_be_changed_for_this_order');
                }
                if ($requestMethod === 'GET' && ($_SESSION['delivery_saved_order_id'] ?? null) === (int) $orderId) {
                    $deliverySaved = true;
                    unset($_SESSION['delivery_saved_order_id']);
                }
            }
        } catch (PDOException $exception) {
            http_response_code(503);
            $availabilityMessage = ($deliveryResult['state'] ?? '') === 'unconfirmed'
                ? $deliveryMessage
                : translate('ui_order_details_are_temporarily_unavailable_please_try_aga');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= $orderLocale ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($documentTitle, ENT_QUOTES, 'UTF-8') ?> | FurnishMe</title>
    <?php if (!$isAdministrator): ?>
        <?php include __DIR__ . '/../components/css.php'; ?>
        <link rel="stylesheet" href="<?= htmlspecialchars(app_url('css/customer-order.css'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/css/customer-order.css') ?>">
        <script data-locale-messages="<?= locale_script_messages(['ui_copied', 'ui_full_reference_shown']) ?>" src="<?= htmlspecialchars(app_url('js/customer-order.js'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/js/customer-order.js') ?>" defer></script>
    <?php else: ?>
        <?php require_once __DIR__ . '/../components/favicon.php'; ?>
        <link rel="stylesheet" href="<?= htmlspecialchars(app_url('vendor/bootstrap-icons/bootstrap-icons.min.css'), ENT_QUOTES, 'UTF-8') ?>">
        <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
        <link rel="stylesheet" href="<?= htmlspecialchars(app_url('css/admin.css'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/css/admin.css') ?>">
    <?php endif; ?>
</head>
<body<?= !$isAdministrator ? ' class="storefront-page customer-order-page"' : ' class="admin-body admin-document"' ?>>
    <?php if (!$isAdministrator): ?>
        <?php include __DIR__ . '/../components/header.php'; ?>
        <?php include __DIR__ . '/../components/navbar.php'; ?>
        <?php require __DIR__ . '/../components/customer_order_document.php'; ?>
        <?php include __DIR__ . '/../components/footer.php'; ?>
        <?php include __DIR__ . '/../components/js.php'; ?>
    <?php else: ?>
    <div class="admin-shell">
        <?php $adminActiveSection = 'orders'; require __DIR__ . '/../components/admin_sidebar.php'; ?>
    <main class="admin-main commerce-page order-summary-page">
        <section class="commerce-card order-summary-card">
            <div class="commerce-heading">
                <div><p class="commerce-eyebrow">FurnishMe</p><h1><?= htmlspecialchars($documentTitle, ENT_QUOTES, 'UTF-8') ?></h1></div>
                <div class="order-summary-actions">
                    <?php if (!isset($availabilityMessage) && ($_GET['placed'] ?? '') === '1' && ($_GET['replayed'] ?? '') !== '1'): ?>
                        <a class="btn order-summary-primary" href="<?= htmlspecialchars(app_url('orders.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="ri-shopping-bag-line" aria-hidden="true"></i><span><?= locale_html('ui_view_my_orders') ?></span></a>
                    <?php else: ?>
                        <a class="commerce-link" href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') ?></a>
                    <?php endif; ?>
                    <?php if (!isset($availabilityMessage)): ?>
                        <button type="button" class="btn btn-secondary order-summary-print" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i><span><?= $paymentStatus === 'refunded' ? translate('ui_print_refunded_receipt') : ($paymentStatus === 'paid' ? translate('ui_print_payment_receipt') : translate('ui_print_order_summary')) ?></span></button>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (isset($availabilityMessage)): ?>
                <p class="commerce-message commerce-message-warning"><?= htmlspecialchars($availabilityMessage, ENT_QUOTES, 'UTF-8') ?></p>
            <?php else: ?>
                <?php if (($_GET['replayed'] ?? '') === '1'): ?>
                    <p class="commerce-message commerce-message-success"><?= locale_html('ui_this_checkout_was_already_received_this_is_your_existing') ?></p>
                <?php elseif (($_GET['placed'] ?? '') === '1'): ?>
                    <section class="order-success" role="status" aria-labelledby="order-success-heading">
                        <span class="order-success-icon" aria-hidden="true"><i class="ri-checkbox-circle-fill"></i></span>
                        <div class="order-success-copy">
                            <h2 id="order-success-heading"><?= locale_html('ui_order_placed_successfully') ?></h2>
                            <p><?= locale_html('ui_we_ve_received_your_order_and_it_s_awaiting_processing') ?></p>
                        </div>
                    </section>
                <?php endif; ?>
                <div class="order-content-grid">
                    <section class="order-items-column" aria-label="<?= locale_html('ui_order_items_8005879e') ?>">
                        <div class="order-detail-header">
                            <div><strong><?= htmlspecialchars((string) $order['order_reference'], ENT_QUOTES, 'UTF-8') ?></strong><p><?= locale_html('ui_placed') ?> <?= htmlspecialchars(localized_order_timestamp((string) $order['created_at']), ENT_QUOTES, 'UTF-8') ?></p></div>
                            <span class="order-status order-status-<?= htmlspecialchars((string) $order['status'], ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('order_fulfilment_badge', ['status' => order_status_label((string) $order['status'])]) ?></span>
                        </div>
                        <div class="commerce-table-wrap">
                            <table class="commerce-table admin-record-table" role="table" aria-label="<?= locale_html('ui_order_items_8005879e') ?>">
                                <thead role="rowgroup">
                                    <tr role="row">
                                        <th scope="col" role="columnheader"><?= locale_html('ui_item') ?></th>
                                        <th scope="col" role="columnheader"><?= locale_html('ui_sku') ?></th>
                                        <th scope="col" role="columnheader"><?= locale_html('ui_unit_price') ?></th>
                                        <th scope="col" role="columnheader"><?= locale_html('ui_quantity') ?></th>
                                        <th scope="col" role="columnheader"><?= locale_html('ui_line_total') ?></th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup">
                            <?php foreach ($items as $item): ?>
                                <tr role="row">
                                    <th scope="row" role="rowheader" class="admin-record-title"><?= htmlspecialchars(catalogue_text($item, 'product_name', $orderLocale), ENT_QUOTES, 'UTF-8') ?></th>
                                    <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_sku') ?></span><?= htmlspecialchars((string) $item['sku'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_unit_price_e5018fc9') ?></span><?= htmlspecialchars(localized_kyat(decimal_to_kyat((string) $item['unit_price']), $orderLocale), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_quantity') ?></span><?= (int) $item['quantity'] ?></td>
                                    <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_line_total_ab8055a3') ?></span><?= htmlspecialchars(localized_kyat(decimal_to_kyat((string) $item['line_total']), $orderLocale), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                            <?php endforeach; ?>
                            </tbody></table>
                        </div>
                        <div class="receipt-totals">
                            <p class="commerce-order-total"><span><?= locale_html('ui_order_total') ?></span><strong><?= htmlspecialchars(localized_kyat(decimal_to_kyat((string) $order['order_total']), $orderLocale), ENT_QUOTES, 'UTF-8') ?></strong></p>
                            <?php if ($isPaid): ?>
                                <p class="commerce-order-total"><span><?= $paymentStatus === 'paid' ? translate('ui_cod_payment_amount') : translate('ui_original_cod_payment_amount') ?></span><strong><?= htmlspecialchars(localized_kyat($paymentAmountKyat, $orderLocale), ENT_QUOTES, 'UTF-8') ?></strong></p>
                                <?php if ($refund !== null): ?>
                                    <p class="commerce-order-total"><span><?= locale_html('ui_amount_refunded') ?></span><strong><?= htmlspecialchars(localized_kyat(decimal_to_kyat($refund['amount']), $orderLocale), ENT_QUOTES, 'UTF-8') ?></strong></p>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </section>
                    <div class="order-detail-grid">
                        <section>
                            <h2><?= locale_html('ui_delivery') ?></h2>
                            <p><?= nl2br(htmlspecialchars((string) $order['recipient_name'] . "\n" . $order['phone_number'] . "\n" . $order['delivery_address'], ENT_QUOTES, 'UTF-8')) ?></p>
                            <?php if ((string) $order['delivery_notes'] !== ''): ?>
                                <p><strong><?= locale_html('ui_notes_da4f7ea5') ?></strong> <?= nl2br(htmlspecialchars((string) $order['delivery_notes'], ENT_QUOTES, 'UTF-8')) ?></p>
                            <?php endif; ?>
                        </section>
                        <section>
                            <h2><?= locale_html('ui_payment') ?></h2>
                            <p><?= locale_html('ui_payment_status_73302478') ?> <strong><?= order_payment_label($paymentStatus) ?></strong> <?= locale_html('ui_cash_on_delivery_a90adf22') ?></p>
                            <?php if ($paymentUnavailable): ?>
                                <p class="receipt-note receipt-note-unavailable"><?= locale_html('ui_payment_tracking_is_temporarily_unavailable_and_payment') ?></p>
                            <?php elseif ($isPaid): ?>
                                <?php if ($paymentStatus === 'unavailable'): ?>
                                    <p class="receipt-note receipt-note-unavailable"><?= locale_html('ui_the_original_payment_is_recorded_refund_records_are_unav') ?></p>
                                <?php elseif ($refund !== null): ?>
                                    <p class="commerce-muted"><?= locale_html('order_full_refund_recorded') ?></p>
                                    <p><?= locale_html('ui_refund_recorded_at_c7fc4763') ?> <strong><?= htmlspecialchars(localized_order_timestamp((string) ($refund['paid_out_at_utc'] ?? ''), storedAsUtc: true), ENT_QUOTES, 'UTF-8') ?></strong></p>
                                <?php else: ?>
                                    <p class="commerce-muted"><?= locale_html('order_paid_balance', ['amount' => localized_kyat(0, $orderLocale)]) ?></p>
                                <?php endif; ?>
                                <div class="receipt-meta">
                                    <div>
                                        <span><?= locale_html($paymentStatus === 'paid' ? 'order_receipt_reference' : 'order_original_receipt_reference') ?></span>
                                        <strong><?= htmlspecialchars((string) $payment['receipt_reference'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    </div>
                                    <div><span><?= locale_html('ui_original_order') ?></span><strong><?= htmlspecialchars((string) $order['order_reference'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                                    <div><span><?= locale_html('ui_payment_date') ?></span><strong><?= htmlspecialchars(localized_order_timestamp((string) $payment['paid_at']), ENT_QUOTES, 'UTF-8') ?></strong></div>
                                    <div><span><?= $paymentStatus === 'paid' ? translate('ui_amount_paid') : translate('ui_original_amount_paid') ?></span><strong><?= htmlspecialchars(localized_kyat($paymentAmountKyat, $orderLocale), ENT_QUOTES, 'UTF-8') ?></strong></div>
                                </div>
                            <?php elseif ($cancelledUnpaid): ?>
                                <p class="receipt-note receipt-note-pending"><?= locale_html('ui_this_order_has_been_cancelled_no_payment_is_required') ?></p>
                            <?php else: ?>
                                <p class="receipt-note receipt-note-pending"><?= locale_html('ui_no_payment_has_been_recorded_this_document_is_not_a_paym') ?></p>
                            <?php endif; ?>
                        </section>
                    </div>
                </div>
            <?php endif; ?>
        </section>
        <div class="order-summary-photo" aria-hidden="true">
            <?php $summaryPhoto = furniture_media_url('static/catalog/products/sofas/fm-sof-002-grey-sectional-sofa.jpg'); ?>
            <?php if ($summaryPhoto !== null): ?>
                <img src="<?= htmlspecialchars($summaryPhoto, ENT_QUOTES, 'UTF-8') ?>" alt="">
            <?php else: ?>
                <span class="furniture-photo-placeholder"></span>
            <?php endif; ?>
        </div>
    </main>
    </div>
    <?php endif; ?>
</body>
</html>
