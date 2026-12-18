<?php
require __DIR__ . '/../../../app/bootstrap.php';

require_admin();
$adminActiveSection = 'orders';
$back = [translate('ui_back_to_orders'), app_url('admin/orders/index.php')];
$actionUrl = 'action.php';
if (isset($_GET['cashbook'])) {
    require_once __DIR__ . '/../cashbook/_navigation.php';
    $cashContext = admin_cash_activity_order_context($_GET);
    if ($cashContext !== []) {
        $back = [translate('ui_back_to_cash_activity'), admin_cash_activity_url($cashContext['entry_type'], $cashContext['page']) . '#transaction-history'];
        $actionUrl .= '?' . http_build_query($cashContext);
    }
}

$orderId = isset($_GET['id']) && is_string($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : false;
if ($orderId === false || $orderId < 1) {
    http_response_code(404);
    require __DIR__ . '/../../errors/404.php';
    exit;
}
$errorMessage = '';
$paymentState = ['state' => 'unavailable', 'payment' => null];
$refundState = ['state' => 'unavailable', 'refund' => null];
try {
    $schemaState = commerce_schema_state($pdo);
    if ($schemaState !== 'ready') {
        $errorMessage = commerce_schema_message($schemaState, true);
    } else {
        $orderStatement = $pdo->prepare(
            'SELECT o.*, u.username, u.email
             FROM orders AS o INNER JOIN users AS u ON u.id = o.user_id
             WHERE o.id = :id LIMIT 1'
        );
        $orderStatement->execute(['id' => (int) $orderId]);
        $order = $orderStatement->fetch(PDO::FETCH_ASSOC);
        if ($order === false) {
            http_response_code(404);
            require __DIR__ . '/../../errors/404.php';
            exit;
        }
        $itemsStatement = $pdo->prepare('SELECT product_name_en, product_name_my, sku, unit_price, quantity, line_total FROM order_items WHERE order_id = :id ORDER BY id ASC');
        $itemsStatement->execute(['id' => (int) $orderId]);
        $items = $itemsStatement->fetchAll(PDO::FETCH_ASSOC);
        $paymentState = order_payment_state($pdo, (int) $orderId);
        if ($paymentState['state'] === 'paid') {
            $refundState = order_refund_state($pdo, (int) $paymentState['payment']['id']);
        }
    }
} catch (PDOException $exception) {
    $errorMessage = translate('ui_order_details_are_temporarily_unavailable_please_try_aga');
}
$paymentStatus = order_document_payment_status($paymentState, $refundState);
$result = isset($_GET['result']) && is_string($_GET['result']) ? $_GET['result'] : '';
$refundAttempt = $_SESSION['refund_attempts'][$orderId] ?? [];
unset($_SESSION['refund_attempts'][$orderId]['status']);
if ($refundState['state'] === 'refunded' || !isset($refundAttempt['operation'])) {
    unset($_SESSION['refund_attempts'][$orderId]);
}
$refundMessage = $refundAttempt['status'] ?? (isset($refundAttempt['operation']) ? 'refund_uncertain' : '');
if ($refundMessage === 'refund_uncertain' && $refundState['state'] === 'refunded') {
    $refundMessage = 'refund_duplicate';
}
$resultMessages = [
    'updated' => ['success', translate('ui_order_status_updated')],
    'cancelled' => ['success', translate('ui_order_cancelled_and_stock_restored')],
    'already_cancelled' => ['warning', translate('ui_this_order_was_already_cancelled_stock_was_not_restored')],
    'invalid_transition' => ['warning', translate('ui_that_status_transition_is_not_allowed')],
    'failed' => ['error', translate('ui_the_requested_order_update_could_not_be_completed')],
    'unconfirmed' => ['warning', translate('ui_the_database_did_not_confirm_this_update_review_the_curr')],
    'unavailable' => ['warning', translate('orders_management_migration')],
    'recorded' => ['success', translate('ui_full_cash_on_delivery_payment_recorded_for_this_order')],
    'already_paid' => ['warning', translate('ui_this_order_already_has_a_recorded_full_cash_on_delivery')],
    'not_found' => ['error', translate('ui_this_order_could_not_be_found')],
    'order_paid' => ['warning', translate('ui_this_order_already_has_a_recorded_full_cash_on_delivery_456c7805')],
    'payment_order_cancelled' => ['warning', translate('ui_payment_cannot_be_recorded_for_a_cancelled_order')],
    'payment_tracking_unavailable' => ['error', translate('ui_payment_tracking_is_temporarily_unavailable_so_the_order')],
];
$refundMessages = [
    'refund_recorded' => ['success', translate('ui_full_cod_refund_recorded')],
    'refund_replayed' => ['success', translate('ui_this_submission_was_recorded_previously_the_original_ref')],
    'refund_duplicate' => ['warning', translate('ui_this_payment_already_has_a_full_refund_on_record')],
    'refund_uncertain' => ['warning', translate('ui_the_save_could_not_be_confirmed_check_the_refund_below_i')],
    'refund_conflict' => ['error', translate('ui_this_submission_id_belongs_to_a_different_refund_request')],
    'refund_invalid' => ['error', translate('ui_a_reason_and_confirmation_of_the_completed_cash_payout_a')],
    'refund_ineligible' => ['warning', translate('ui_a_valid_recorded_cod_payment_is_required_for_a_refund')],
    'refund_admin_required' => ['error', translate('ui_an_active_administrator_is_required_to_record_a_refund')],
    'refund_unavailable' => ['warning', translate('ui_refund_recording_is_temporarily_unavailable')],
    'refund_failed' => ['error', translate('ui_the_refund_could_not_be_saved_check_the_record_before_re')],
];
$h = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_order_detail') ?></title>
    <?php require_once __DIR__ . '/../../../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(app_url('vendor/bootstrap-icons/bootstrap-icons.min.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="../../css/admin.css?v=<?= (int) filemtime(__DIR__ . '/../../css/admin.css'); ?>">
</head>
<body class="admin-body">
<div class="admin-shell">
    <?php require __DIR__ . '/../../../components/admin_sidebar.php'; ?>

    <main class="admin-main">
        <section class="admin-card admin-order-detail">
    <div class="admin-list-heading">
        <div>
            <p class="admin-eyebrow">FurnishMe <?= locale_html('ui_admin') ?></p><h1><?= locale_html('ui_order_detail') ?></h1>
            <?php if ($errorMessage === ''): ?>
                <p class="admin-order-ref"><span><?= locale_html('ui_order_reference') ?></span> <strong><?= htmlspecialchars((string) $order['order_reference'], ENT_QUOTES, 'UTF-8') ?></strong></p>
                <p class="admin-order-placed"><?= locale_html('ui_placed') ?> <?= $h(localized_order_timestamp((string) $order['created_at'])) ?></p>
            <?php endif; ?>
        </div>
        <a class="admin-btn admin-btn-secondary" href="<?= $h($back[1]) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i><?= $h($back[0]) ?></a>
    </div>
    <?php if (isset($resultMessages[$result])): ?><p class="admin-message admin-message-<?= $resultMessages[$result][0] === 'success' ? 'success' : ($resultMessages[$result][0] === 'error' ? 'error' : 'warning') ?>"><?= htmlspecialchars($resultMessages[$result][1], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if (isset($refundMessages[$refundMessage])): ?>
        <p class="admin-message admin-message-<?= $h($refundMessages[$refundMessage][0]) ?>" role="status"><?= $h($refundMessages[$refundMessage][1]) ?></p>
    <?php endif; ?>
    <?php if ($errorMessage !== ''): ?>
        <p class="admin-message admin-message-warning"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
    <?php else: ?>
        <div class="admin-order-meta">
            <div><span><?= locale_html('ui_order_status_5e149510') ?></span><strong><span class="admin-status admin-order-status-<?= htmlspecialchars((string) $order['status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(order_status_label((string) $order['status']), ENT_QUOTES, 'UTF-8') ?></span></strong></div>
            <div><span><?= locale_html('ui_payment_status') ?></span><strong><span class="admin-status admin-pay-<?= $h($paymentStatus) ?>"><?= $h(order_payment_label($paymentStatus)) ?></span></strong></div>
            <div class="admin-order-meta-total"><span><?= locale_html('ui_order_total_51bfcbca') ?></span><strong><?= htmlspecialchars(localized_kyat(decimal_to_kyat((string) $order['order_total'])), ENT_QUOTES, 'UTF-8') ?></strong></div>
            <div><span><?= locale_html('ui_payment_method') ?></span><strong><?= (string) $order['payment_method'] === 'cash_on_delivery' ? translate('ui_cash_on_delivery_322a6fb9') : htmlspecialchars((string) $order['payment_method'], ENT_QUOTES, 'UTF-8') ?></strong></div>
        </div>
        <div class="admin-order-grid">
            <div class="admin-order-panel">
                <h2><?= locale_html('ui_customer') ?></h2>
                <p><strong><?= htmlspecialchars((string) $order['username'], ENT_QUOTES, 'UTF-8') ?></strong><br><?= htmlspecialchars((string) $order['email'], ENT_QUOTES, 'UTF-8') ?></p>
                <h2><?= locale_html('ui_delivery') ?></h2>
                <p><?= nl2br(htmlspecialchars((string) $order['recipient_name'] . "\n" . $order['phone_number'] . "\n" . $order['delivery_address'], ENT_QUOTES, 'UTF-8')) ?></p>
                <?php if ((string) $order['delivery_notes'] !== ''): ?><p><strong><?= locale_html('ui_notes_da4f7ea5') ?></strong> <?= nl2br(htmlspecialchars((string) $order['delivery_notes'], ENT_QUOTES, 'UTF-8')) ?></p><?php endif; ?>
            </div>
            <div class="admin-order-panel">
                <h2><?= locale_html('ui_payment') ?></h2>
                <?php if ($paymentState['state'] === 'unavailable'): ?>
                    <p><span class="admin-status admin-pay-unavailable"><?= locale_html('ui_unavailable') ?></span></p>
                    <p class="admin-pay-note"><?= locale_html('ui_payment_tracking_is_temporarily_unavailable_so_this_page') ?></p>
                <?php elseif ($paymentState['state'] === 'paid'): ?>
                    <p><?= $paymentStatus === 'paid' ? translate('ui_receipt_reference') : translate('ui_original_receipt_reference') ?>: <strong><?= $h($paymentState['payment']['receipt_reference']) ?></strong></p>
                    <p><?= $paymentStatus === 'paid' ? translate('ui_amount_paid') : translate('ui_original_amount_paid') ?>: <strong><?= $h(localized_kyat(decimal_to_kyat((string) $paymentState['payment']['amount']))) ?></strong></p>
                    <?php if ($paymentStatus === 'paid'): ?><p><?= locale_html('ui_balance_due_1265ca40') ?> <strong><?= $h(localized_kyat(0)) ?></strong></p><?php endif; ?>
                    <p><?= locale_html('ui_recorded_at_5513e6a1') ?> <strong><?= $h(localized_order_timestamp((string) $paymentState['payment']['paid_at'])) ?></strong></p>
                    <p><a class="admin-btn admin-btn-secondary admin-btn-compact" href="../../order.php?id=<?= (int) $order['id'] ?>"><?= $paymentStatus === 'unavailable' ? translate('ui_view_printable_order_summary') : translate('ui_view_printable_receipt') ?></a></p>
                    <h2><?= locale_html('ui_refund') ?></h2>
                    <?php if ($refundState['state'] === 'refunded'): $refund = $refundState['refund']; ?>
                        <p><?= locale_html('ui_amount_refunded') ?> <strong><?= $h(localized_kyat(decimal_to_kyat($refund['amount']))) ?></strong></p>
                        <p><?= locale_html('ui_reason') ?> <strong><?= $h($refund['reason']) ?></strong></p>
                        <p><?= locale_html('ui_recorded_by') ?> <strong><?= $h($refund['username']) ?> (#<?= $h($refund['recorded_by']) ?>)</strong></p>
                        <p><?= locale_html('ui_recorded_at') ?> <strong><?= $h(localized_order_timestamp((string) ($refund['paid_out_at_utc'] ?? ''), storedAsUtc: true)) ?></strong></p>
                    <?php elseif ($refundState['state'] === 'unavailable'): ?>
                        <p class="admin-pay-note"><?= locale_html('ui_refund_records_are_unavailable_current_payment_status_an') ?></p>
                    <?php elseif ($order['status'] !== 'cancelled' && refund_payment_valid($paymentState['payment'], $order)): ?>
                        <p class="admin-pay-note"><?= locale_html('ui_check_eligibility_and_confirm_that_staff_have_paid_the_c') ?></p>
                        <form method="post" action="<?= $h($actionUrl) ?>" class="admin-pay-confirm admin-refund-form" data-confirm-message="<?= locale_html('confirm_cod_refund') ?>" onsubmit="return confirm(this.dataset.confirmMessage);">
                            <?= csrf_field() ?>
                            <input type="hidden" name="order_id" value="<?= (int) $orderId ?>">
                            <input type="hidden" name="action" value="record_refund">
                            <input type="hidden" name="refund_operation" value="<?= $h($refundAttempt['operation'] ?? bin2hex(random_bytes(32))) ?>">
                            <label for="refund-reason"><?= locale_html('ui_refund_reason') ?></label>
                            <input id="refund-reason" name="refund_reason" type="text" maxlength="255" required value="<?= $h($refundAttempt['reason'] ?? '') ?>"<?= isset($refundAttempt['operation']) ? ' readonly' : '' ?>>
                            <label class="admin-refund-payout"><input type="checkbox" name="payout_confirmed" value="yes" required> <?= locale_html('ui_staff_have_completed_the_full_cash_payout') ?></label>
                            <button class="admin-btn admin-btn-danger" type="submit"><?= isset($refundAttempt['operation']) ? translate('ui_retry_recording_refund') : translate('ui_record_refund_paid') ?></button>
                        </form>
                    <?php endif; ?>
                <?php elseif ($paymentState['state'] === 'unpaid'): ?>
                    <?php if ((string) $order['status'] === 'cancelled'): ?>
                        <p><?= locale_html('ui_this_order_has_been_cancelled_no_payment_is_required') ?></p>
                    <?php else: ?>
                        <div class="admin-pay-summary">
                            <p><span class="admin-status admin-pay-unpaid"><?= locale_html('ui_unpaid') ?></span></p>
                            <p><?= locale_html('ui_order_total_due') ?> <strong><?= htmlspecialchars(localized_kyat(decimal_to_kyat((string) $order['order_total'])), ENT_QUOTES, 'UTF-8') ?></strong></p>
                        </div>
                        <form method="post" action="<?= $h($actionUrl) ?>" class="admin-pay-confirm" data-confirm-message="<?= locale_html('confirm_cod_payment') ?>" onsubmit="return confirm(this.dataset.confirmMessage);">
                            <?= csrf_field() ?>
                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                            <input type="hidden" name="action" value="confirm_payment">
                            <button class="admin-btn admin-btn-primary" type="submit"><?= locale_html('ui_confirm_cod_cash_received') ?></button>
                        </form>
                        <p class="admin-pay-note"><?= locale_html('ui_only_confirm_after_the_cash_has_been_collected_this_reco') ?></p>
                    <?php endif; ?>
                <?php endif; ?>
                <?php
                $nextStatuses = match ($order['status']) {
                    'pending' => ['processing'],
                    'processing' => ['completed'],
                    default => [],
                };
                if ($nextStatuses !== [] && $paymentState['state'] === 'unpaid') {
                    $nextStatuses[] = 'cancelled';
                }
                ?>
                <?php if ($nextStatuses !== []): ?>
                    <div class="admin-order-actions">
                        <h2><?= locale_html('ui_fulfilment') ?></h2>
                        <?php foreach ($nextStatuses as $nextStatus): ?>
                            <form method="post" action="<?= $h($actionUrl) ?>"<?php if ($nextStatus === 'cancelled'): ?> data-confirm-message="<?= locale_html('confirm_unpaid_order_cancel') ?>" onsubmit="return confirm(this.dataset.confirmMessage);"<?php endif; ?>>
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                <input type="hidden" name="target_status" value="<?= htmlspecialchars($nextStatus, ENT_QUOTES, 'UTF-8') ?>">
                                <button class="admin-btn<?= $nextStatus === 'cancelled' ? ' admin-btn-danger' : ' admin-btn-primary' ?>" type="submit"><?= locale_html('mark_fulfilment', ['status' => order_status_label($nextStatus)]) ?></button>
                            </form>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <h2 class="admin-order-items-heading"><?= locale_html('ui_order_items_8005879e') ?></h2>
        <div class="admin-table-wrap">
            <table class="admin-table admin-record-table" role="table" aria-label="<?= locale_html('ui_order_items_8005879e') ?>">
                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col"><?= locale_html('ui_item') ?></th>
                        <th role="columnheader" scope="col"><?= locale_html('ui_sku') ?></th>
                        <th role="columnheader" scope="col" class="admin-col-money"><?= locale_html('ui_unit_price_e5018fc9') ?></th>
                        <th role="columnheader" scope="col" class="admin-col-number"><?= locale_html('ui_qty') ?></th>
                        <th role="columnheader" scope="col" class="admin-col-money"><?= locale_html('ui_total') ?></th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <?php foreach ($items as $item): ?>
                        <tr role="row">
                            <th role="rowheader" scope="row" class="admin-record-title"><?= htmlspecialchars(catalogue_text($item, 'product_name'), ENT_QUOTES, 'UTF-8') ?></th>
                            <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_sku') ?></span><?= htmlspecialchars((string) $item['sku'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td role="cell" class="admin-col-money"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_unit_price_e5018fc9') ?></span><?= htmlspecialchars(localized_kyat(decimal_to_kyat((string) $item['unit_price'])), ENT_QUOTES, 'UTF-8') ?></td>
                            <td role="cell" class="admin-col-number"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_qty') ?></span><?= (int) $item['quantity'] ?></td>
                            <td role="cell" class="admin-col-money"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_total') ?></span><?= htmlspecialchars(localized_kyat(decimal_to_kyat((string) $item['line_total'])), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
        </section>
    </main>
</div>
</body>
</html>
