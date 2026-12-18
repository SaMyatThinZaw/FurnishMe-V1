<?php
require_once __DIR__ . '/furniture-media.php';
$orderDocumentLogo = furniture_media_url('static/brand/furnishme-logo-walnut.png');
$h = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$shortReference = static function (string $reference, string $prefix): string {
    if ($reference === '' || strlen($reference) <= strlen($prefix) + 8) {
        return $reference;
    }
    if (strncasecmp($reference, $prefix, strlen($prefix)) === 0) {
        return $prefix . "\xE2\x80\xA6" . substr($reference, -8);
    }
    return "\xE2\x80\xA6" . substr($reference, -8);
};
$printLabelKey = match ($paymentStatus ?? null) {
    'refunded' => 'ui_print_refunded_receipt',
    'paid' => 'ui_print_payment_receipt',
    default => 'ui_print_order_summary',
};
if (!isset($availabilityMessage)) {
    $orderTotalKyat = decimal_to_kyat((string) $order['order_total']);
    $isRefunded = $paymentStatus === 'refunded';
    $refundUnavailable = $isPaid && $paymentStatus === 'unavailable';
    $isCancelledUnpaid = $cancelledUnpaid;
    $paymentLabel = order_payment_label($paymentStatus);
    $refundAmountKyat = $isRefunded ? decimal_to_kyat((string) $refund['amount']) : null;
    $orderDateDisplay = localized_order_timestamp((string) $order['created_at']);
    $paymentDateDisplay = $isPaid ? localized_order_timestamp((string) $payment['paid_at']) : '';
    $refundDateDisplay = $isRefunded && !empty($refund['paid_out_at_utc'])
        ? localized_order_timestamp((string) $refund['paid_out_at_utc'], storedAsUtc: true)
        : '';
}
?>
<main class="storefront-main customer-order-main">
    <section class="storefront-page-header customer-order-screen-only" aria-labelledby="customer-order-title">
        <nav class="storefront-breadcrumb" aria-label="<?= locale_html('ui_breadcrumb') ?>">
            <a href="<?= $h(app_url('index.php')) ?>"><?= locale_html('home') ?></a><i class="bi bi-chevron-right" aria-hidden="true"></i>
            <a href="<?= $h(app_url('orders.php')) ?>"><?= locale_html('ui_my_orders') ?></a><i class="bi bi-chevron-right" aria-hidden="true"></i>
            <span aria-current="page"><?= locale_html('ui_order_details') ?></span>
        </nav>
        <div class="storefront-page-heading-row">
            <h1 class="storefront-page-title" id="customer-order-title"><?= locale_html('ui_order_details') ?></h1>
            <div class="storefront-page-actions">
                <a class="customer-order-action customer-order-action-secondary" href="<?= $h($backUrl) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i><?= $h($backLabel) ?></a>
                <?php if (!isset($availabilityMessage)): ?>
                    <button type="button" class="customer-order-action" data-customer-order-print onclick="customerOrderPrint()"><i class="bi bi-printer" aria-hidden="true"></i><?= locale_html($printLabelKey) ?></button>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php if (isset($availabilityMessage)): ?>
        <p class="customer-order-notice" role="status"><?= $h($availabilityMessage) ?></p>
    <?php else: ?>
        <?php if (($_GET['replayed'] ?? '') === '1'): ?>
            <p class="customer-order-notice customer-order-screen-only" role="status"><?= locale_html('ui_this_checkout_was_already_received_this_is_your_existing') ?></p>
        <?php elseif (($_GET['placed'] ?? '') === '1'): ?>
            <div class="customer-order-notice customer-order-success customer-order-screen-only" role="status"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><div><strong><?= locale_html('ui_order_placed_successfully') ?></strong><p><?= locale_html('ui_we_ve_received_your_order_and_it_s_awaiting_processing') ?></p></div></div>
        <?php endif; ?>
        <article class="customer-order-document" aria-label="<?= $h($documentTitle) ?>">
            <header class="customer-order-paper-heading">
                <p class="customer-order-brand">
                    <?php if ($orderDocumentLogo !== null): ?>
                        <img class="customer-order-brand-logo" src="<?= $h($orderDocumentLogo) ?>" alt="FurnishMe">
                    <?php endif; ?>
                    <span class="customer-order-brand-fallback"<?= $orderDocumentLogo === null ? '' : ' hidden' ?>>FurnishMe</span>
                </p><h1><?= $h($documentTitle) ?></h1>
            </header>
            <p class="customer-order-currency-note"><?= locale_html('ui_all_amounts_in_mmk') ?></p>
            <div class="customer-order-meta">
                <div class="customer-order-reference" data-reference-field>
                    <span><?= locale_html('ui_order_reference') ?></span>
                    <span class="customer-order-reference-value">
                        <strong class="customer-order-short-reference"><?= $h($shortReference((string) $order['order_reference'], 'FM-')) ?></strong>
                        <span class="customer-order-print-only customer-order-full-reference"><?= $h($order['order_reference']) ?></span>
                        <button type="button" class="customer-order-copy-button" data-copy-reference="<?= $h($order['order_reference']) ?>" aria-label="<?= locale_html('ui_copy_full_order_reference') ?>"><i class="bi bi-copy" aria-hidden="true"></i></button>
                        <span class="customer-order-copy-status" aria-live="polite"></span>
                    </span>
                    <details class="customer-order-reference-details"><summary><?= locale_html('ui_show_full_order_reference') ?></summary><code><?= $h($order['order_reference']) ?></code></details>
                </div>
                <div><span><?= locale_html('ui_placed') ?></span><strong><?= $h($orderDateDisplay) ?></strong></div>
                <div><span><?= locale_html('ui_fulfilment_status') ?></span><strong class="order-status order-status-<?= $h($order['status']) ?>"><?= $h(order_status_label((string) $order['status'])) ?></strong></div>
                <div><span><?= locale_html('ui_payment_status') ?></span><strong class="order-status customer-order-pay-<?= $h($paymentStatus) ?>"><?= $h($paymentLabel) ?></strong></div>
            </div>
            <section class="customer-order-items" aria-labelledby="customer-order-items-title">
                <h2 id="customer-order-items-title"><i class="bi bi-box-seam customer-order-screen-only" aria-hidden="true"></i><?= locale_html('ui_order_items') ?></h2>
                <div class="customer-order-table-wrap">
                    <table class="customer-order-table">
                        <colgroup><col class="customer-order-product-col"><col class="customer-order-money-col"><col class="customer-order-quantity-col"><col class="customer-order-money-col"></colgroup>
                        <thead><tr><th scope="col"><?= locale_html('ui_product') ?></th><th scope="col"><?= locale_html('ui_unit_price') ?></th><th scope="col"><span class="customer-order-quantity-long"><?= locale_html('ui_quantity') ?></span><span class="customer-order-quantity-short"><?= locale_html('ui_qty') ?></span></th><th scope="col"><?= locale_html('ui_line_total') ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr><td><strong><?= $h(catalogue_text($item, 'product_name')) ?></strong><small>SKU: <?= $h($item['sku']) ?></small></td><td><?= $h(localized_kyat(decimal_to_kyat((string) $item['unit_price']))) ?></td><td><?= (int) $item['quantity'] ?></td><td><?= $h(localized_kyat(decimal_to_kyat((string) $item['line_total']))) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="customer-order-total"><span><?= locale_html($isRefunded || $isCancelledUnpaid ? 'order_original_total' : 'ui_order_total') ?></span><strong><?= $h(localized_kyat($orderTotalKyat)) ?></strong></p>
            </section>
            <div class="customer-order-detail-panels">
                <section class="customer-order-delivery<?= $showDeliveryForm ? ' customer-order-delivery-editing' : '' ?>" aria-labelledby="customer-order-delivery-title">
                    <div class="customer-order-delivery-heading">
                        <h2 id="customer-order-delivery-title"><i class="bi bi-truck customer-order-screen-only" aria-hidden="true"></i><?= locale_html('ui_delivery_details') ?></h2>
                        <?php if ($canEditDelivery && !$showDeliveryForm): ?>
                            <a class="customer-order-action customer-order-action-secondary customer-order-edit-link customer-order-screen-only" href="<?= $h($orderUrl . '&edit=delivery#customer-order-delivery-title') ?>"><i class="bi bi-pencil" aria-hidden="true"></i><?= locale_html('ui_edit_details') ?></a>
                        <?php endif; ?>
                    </div>
                    <?php if ($deliverySaved): ?>
                        <p class="customer-order-notice customer-order-screen-only" role="status"><?= locale_html('ui_delivery_details_updated') ?></p>
                    <?php elseif ($deliveryMessage !== ''): ?>
                        <p class="customer-order-notice customer-order-screen-only" role="alert"><?= $h($deliveryMessage) ?></p>
                    <?php endif; ?>
                    <dl class="customer-order-facts customer-order-delivery-saved">
                        <div><dt><?= locale_html('ui_recipient') ?></dt><dd><?= $h($order['recipient_name']) ?></dd></div>
                        <div><dt><?= locale_html('ui_phone') ?></dt><dd><?= $h($order['phone_number']) ?></dd></div>
                        <div><dt><?= locale_html('ui_address') ?></dt><dd><?= nl2br($h($order['delivery_address'])) ?></dd></div>
                        <?php if (trim((string) $order['delivery_notes']) !== ''): ?>
                            <div><dt><?= locale_html('ui_notes') ?></dt><dd><?= nl2br($h($order['delivery_notes'])) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                    <?php if ($showDeliveryForm): ?>
                        <form method="post" enctype="multipart/form-data" action="<?= $h($orderUrl . '#customer-order-delivery-title') ?>" class="customer-order-delivery-form customer-order-screen-only">
                            <?= csrf_field() ?>
                            <input type="hidden" name="delivery_version" value="<?= $h($deliveryVersion) ?>">
                            <?php $focusField = array_key_first($deliveryErrors) ?? 'recipient_name'; ?>
                            <?php foreach (ORDER_DELIVERY_FIELDS as $name => [, $limit]): ?>
                                <?php
                                $fieldId = 'order-edit-' . $name;
                                $error = $deliveryErrors[$name] ?? null;
                                $optional = $name === 'delivery_notes';
                                $multiline = $name === 'delivery_address' || $optional;
                                ?>
                                <div class="checkout-field<?= $multiline ? ' customer-order-delivery-wide' : '' ?>">
                                    <label for="<?= $fieldId ?>"><?= locale_html('delivery_field_' . $name) ?><?php if ($optional): ?> <span><?= locale_html('ui_optional') ?></span><?php endif; ?></label>
                                    <?php if ($multiline): ?>
                                        <textarea id="<?= $fieldId ?>" name="<?= $name ?>" rows="2" maxlength="<?= $limit ?>"<?= $optional ? '' : ' required' ?><?= $name === $focusField ? ' autofocus' : '' ?><?= $error !== null ? ' aria-invalid="true" aria-describedby="' . $fieldId . '-error"' : '' ?>><?= $h($deliveryValues[$name]) ?></textarea>
                                    <?php else: ?>
                                        <input id="<?= $fieldId ?>" name="<?= $name ?>" type="<?= $name === 'phone_number' ? 'tel' : 'text' ?>" maxlength="<?= $limit ?>" required<?= $name === $focusField ? ' autofocus' : '' ?><?= $error !== null ? ' aria-invalid="true" aria-describedby="' . $fieldId . '-error"' : '' ?> value="<?= $h($deliveryValues[$name]) ?>">
                                    <?php endif; ?>
                                    <?php if ($error !== null): ?>
                                        <p class="customer-order-field-error" id="<?= $fieldId ?>-error"><?= $h($error) ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            <div class="customer-order-delivery-wide customer-order-delivery-actions">
                                <a class="customer-order-action customer-order-action-secondary" href="<?= $h($orderUrl . '#customer-order-delivery-title') ?>"><?= locale_html('cancel') ?></a>
                                <button type="submit" class="customer-order-action"><?= locale_html('ui_save_changes') ?></button>
                            </div>
                        </form>
                    <?php endif; ?>
                </section>
                <section class="customer-order-payment customer-order-payment-<?= $paymentUnavailable || $refundUnavailable ? 'unavailable' : ($isRefunded ? 'refunded' : ($isPaid ? 'paid' : ($isCancelledUnpaid ? 'cancelled' : 'unpaid'))) ?>" aria-labelledby="customer-order-payment-title">
                    <h2 id="customer-order-payment-title"><span class="customer-order-screen-only"><i class="bi bi-wallet2" aria-hidden="true"></i><?= locale_html('ui_payment_summary') ?></span><span class="customer-order-print-only"><?= locale_html('ui_financial_summary') ?></span></h2>
                    <dl class="customer-order-facts">
                        <div><dt><?= locale_html('ui_payment_method') ?></dt><dd><?= $order['payment_method'] === 'cash_on_delivery' ? locale_html('ui_cash_on_delivery') : $h($order['payment_method']) ?></dd></div>
                        <?php if ($isPaid): ?>
                            <div class="customer-order-paid-amount"><dt><?= locale_html($isRefunded || $refundUnavailable ? 'ui_original_amount_paid' : 'ui_amount_paid') ?></dt><dd class="customer-order-money"><?= $h(localized_kyat($paymentAmountKyat)) ?></dd></div>
                            <?php if ($isRefunded): ?>
                                <div class="customer-order-refund-amount"><dt><?= locale_html('ui_amount_refunded') ?></dt><dd class="customer-order-money"><?= $h(localized_kyat($refundAmountKyat)) ?></dd></div>
                                <?php if ($refundAmountKyat <= $paymentAmountKyat): ?>
                                    <div><dt><?= locale_html('ui_net_payment_after_refund') ?></dt><dd class="customer-order-money"><?= $h(localized_kyat($paymentAmountKyat - $refundAmountKyat)) ?></dd></div>
                                <?php endif; ?>
                            <?php elseif (!$refundUnavailable && $paymentAmountKyat <= $orderTotalKyat): ?>
                                <div<?= $paymentAmountKyat === $orderTotalKyat ? ' class="customer-order-balance"' : '' ?>><dt><?= locale_html('ui_balance_due') ?></dt><dd class="customer-order-money"><?= $h(localized_kyat($orderTotalKyat - $paymentAmountKyat)) ?></dd></div>
                            <?php endif; ?>
                        <?php elseif (!$paymentUnavailable && !$isCancelledUnpaid): ?>
                            <div class="customer-order-amount-due"><dt><?= locale_html('ui_amount_due') ?></dt><dd class="customer-order-money"><?= $h(localized_kyat($orderTotalKyat)) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                    <p class="customer-order-payment-note">
                        <?php if ($paymentUnavailable): ?>
                            <?= locale_html('ui_payment_tracking_is_temporarily_unavailable_and_payment') ?>
                        <?php elseif ($refundUnavailable): ?>
                            <?= locale_html('receipt_refund_status_unavailable') ?>
                        <?php elseif ($isRefunded): ?>
                            <?= $refundAmountKyat === $paymentAmountKyat ? locale_html('receipt_full_refund_recorded') : locale_html('receipt_refund_recorded') ?> <?= locale_html('receipt_original_record_preserved') ?>
                        <?php elseif ($isPaid): ?>
                            <?= $paymentAmountKyat === $orderTotalKyat ? locale_html('receipt_payment_received_full') : locale_html('receipt_payment_recorded') ?>
                        <?php elseif ($isCancelledUnpaid): ?>
                            <?= locale_html('ui_this_order_has_been_cancelled_no_payment_is_required') ?>
                        <?php else: ?>
                            <?= locale_html('receipt_unpaid_order_summary') ?>
                        <?php endif; ?>
                    </p>
                    <?php if ($isPaid): ?>
                        <section class="customer-order-receipt" aria-labelledby="customer-order-receipt-title">
                            <h2 id="customer-order-receipt-title"><?= locale_html($isRefunded || $refundUnavailable ? 'receipt_details_original' : 'receipt_details') ?></h2>
                            <dl class="customer-order-records">
                                <div data-reference-field><dt><?= locale_html($isRefunded || $refundUnavailable ? 'order_original_receipt_reference' : 'order_receipt_reference') ?></dt><dd>
                                    <span class="customer-order-reference-value">
                                        <span class="customer-order-short-reference"><?= $h($shortReference((string) $payment['receipt_reference'], 'FM-RCPT-')) ?></span>
                                        <span class="customer-order-print-only customer-order-full-reference"><?= $h($payment['receipt_reference']) ?></span>
                                        <button type="button" class="customer-order-copy-button" data-copy-reference="<?= $h($payment['receipt_reference']) ?>" aria-label="<?= locale_html('ui_copy_full_receipt_reference') ?>"><i class="bi bi-copy" aria-hidden="true"></i></button>
                                        <span class="customer-order-copy-status" aria-live="polite"></span>
                                    </span>
                                    <details class="customer-order-reference-details"><summary><?= locale_html('ui_show_full_receipt_reference') ?></summary><code><?= $h($payment['receipt_reference']) ?></code></details>
                                </dd></div>
                                <div><dt><?= locale_html($isRefunded || $refundUnavailable ? 'receipt_original_payment_recorded_at' : 'receipt_payment_recorded_at') ?></dt><dd><?= $h($paymentDateDisplay) ?></dd></div>
                                <?php if ($isRefunded && $refundDateDisplay !== ''): ?>
                                    <div><dt><?= locale_html('ui_refund_recorded_at') ?></dt><dd><?= $h($refundDateDisplay) ?></dd></div>
                                <?php endif; ?>
                            </dl>
                        </section>
                    <?php endif; ?>
                </section>
            </div>
        </article>
    <?php endif; ?>
</main>
