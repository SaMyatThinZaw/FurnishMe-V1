<?php

declare(strict_types=1);

function admin_stock_show_form(PDO $pdo, ?string $productId, array $input = [], array $errors = [], ?string $message = null): void
{
    $state = admin_stock_schema_state($pdo);
    $product = null;
    if ($productId !== null) {
        try {
            $product = admin_stock_product($pdo, $productId);
        } catch (Throwable) {
            admin_stock_error(503, translate('ui_the_product_could_not_be_loaded_please_try_again_later'));
            return;
        }
        if ($product === null && $message === null) {
            http_response_code(404);
            $message = translate('ui_this_product_could_not_be_found_select_a_product_from_th');
        }
    }
    admin_stock_start('adjust');
    ?>
    <section class="admin-panel admin-product-card">
        <?php if ($message !== null): ?><?php admin_stock_notice($message, 'error'); ?><?php endif; ?>
        <?php if (!stock_manual_schema_ready($state)): ?>
            <?php admin_stock_schema_notice($state); ?>
        <?php elseif ($product === null): ?>
            <p class="admin-empty"><?= locale_html('ui_choose_a_product_to_adjust_from_the_stock_overview') ?></p>
        <?php else: ?>
            <?php if ($errors !== []): ?><?php admin_stock_notice(translate('ui_check_the_highlighted_fields_and_review_the_adjustment_a'), 'error'); ?><?php endif; ?>
            <form method="post" action="<?= admin_stock_h(admin_stock_url('action.php')) ?>" class="admin-product-form">
                <?= csrf_field() ?>
                <input type="hidden" name="product_id" value="<?= admin_stock_h($productId) ?>">
                <input type="hidden" name="operation_id" value="<?= admin_stock_h($input['operation_id'] ?? stock_generate_operation_id()) ?>">
                <div class="admin-product-field">
                    <label for="adjustment-product"><?= locale_html('ui_product') ?></label>
                    <input id="adjustment-product" value="<?= admin_stock_h($product['name'] . ' · ' . $product['sku']) ?>" readonly>
                </div>
                <div class="admin-product-field">
                    <label for="current-stock"><?= locale_html('ui_current_stock') ?></label>
                    <input id="current-stock" value="<?= admin_stock_h($product['stock_quantity']) ?>" readonly>
                </div>
                <div class="admin-product-field">
                    <fieldset class="stock-operation-group">
                        <legend><?= locale_html('ui_adjustment_type') ?></legend>
                        <div class="stock-operation-options">
                            <?php foreach (array_keys(ADMIN_STOCK_OPERATIONS) as $value): ?>
                                <label class="stock-operation-option">
                                    <input type="radio" name="operation" value="<?= admin_stock_h($value) ?>" required<?= ($input['operation'] ?? '') === $value ? ' checked' : '' ?><?= admin_stock_field_error_attributes('operation', $errors) ?>>
                                    <span><span aria-hidden="true"><?= $value === 'add' ? '+' : '-' ?></span> <?= locale_html('stock_operation_' . $value) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <?php admin_stock_field_error('operation', $errors, translate('ui_select_add_stock_or_reduce_stock')); ?>
                </div>
                <div class="admin-product-field">
                    <label for="stock-quantity"><?= locale_html('ui_quantity') ?></label>
                    <input id="stock-quantity" name="quantity" type="text" inputmode="numeric" pattern="[0-9]{1,10}" maxlength="10" required value="<?= admin_stock_h(admin_stock_input_value($input, 'quantity')) ?>"<?= admin_stock_field_error_attributes('quantity', $errors) ?>>
                    <?php admin_stock_field_error('quantity', $errors, translate('ui_enter_a_positive_whole_number_up_to_4_294_967_295')); ?>
                </div>
                <div class="admin-product-field admin-product-field-wide">
                    <label for="stock-reason"><?= locale_html('ui_reason') ?></label>
                    <input id="stock-reason" name="reason" maxlength="4096" required value="<?= admin_stock_h(admin_stock_input_value($input, 'reason')) ?>"<?= admin_stock_field_error_attributes('reason', $errors) ?>>
                    <?php admin_stock_field_error('reason', $errors, admin_stock_text_error($errors['reason'] ?? '')); ?>
                </div>
                <div class="admin-product-field admin-product-field-wide">
                    <label for="stock-reference"><?= locale_html('ui_reference_optional') ?></label>
                    <input id="stock-reference" name="reference" maxlength="4096" value="<?= admin_stock_h(admin_stock_input_value($input, 'reference')) ?>"<?= admin_stock_field_error_attributes('reference', $errors) ?>>
                    <?php admin_stock_field_error('reference', $errors, admin_stock_text_error($errors['reference'] ?? '')); ?>
                </div>
                <div class="admin-product-actions admin-product-field-wide">
                    <button class="admin-btn admin-btn-primary" type="submit" name="step" value="review"><?= locale_html('ui_review_adjustment') ?></button>
                    <a class="admin-btn admin-btn-outline" href="<?= admin_stock_h(admin_stock_url()) ?>"><?= locale_html('cancel') ?></a>
                </div>
            </form>
        <?php endif; ?>
        <?php if ($product === null || !stock_manual_schema_ready($state)): ?>
            <a class="admin-panel-link" href="<?= admin_stock_h(admin_stock_url()) ?>"><?= locale_html('ui_choose_a_product') ?></a>
        <?php endif; ?>
    </section>
    <?php
    admin_stock_end();
}

function admin_stock_input_value(array $input, string $field): string
{
    $value = $input[$field] ?? null;

    return is_string($value) ? substr($value, 0, 4096) : '';
}

function admin_stock_field_error_attributes(string $field, array $errors): string
{
    return isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="stock-error-' . $field . '"' : '';
}

function admin_stock_field_error(string $field, array $errors, string $message): void
{
    if (isset($errors[$field])) {
        echo '<p class="stock-field-error" id="stock-error-' . admin_stock_h($field) . '">' . admin_stock_h($message) . '</p>';
    }
}

function admin_stock_text_error(string $message): string
{
    // Only expected reason/reference feedback is shown to the user.
    return translate(match ($message) {
        'Must be a string.' => 'stock_text_string',
        'Must be no more than 4,096 bytes before trimming.' => 'stock_text_capacity',
        'Must contain valid UTF-8 text.' => 'stock_text_utf8',
        'Must not contain control characters.' => 'stock_text_controls',
        'Must be no more than 255 Unicode code points after trimming.' => 'stock_text_limit',
        'This field is required.' => 'stock_text_required',
        default => 'ui_this_field_is_invalid',
    });
}

function admin_stock_review_fields(array $input, string $token): void
{
    echo csrf_field();
    foreach ($input as $field => $value) {
        ?><input type="hidden" name="<?= admin_stock_h($field) ?>" value="<?= admin_stock_h($value) ?>"><?php
    }
    ?><input type="hidden" name="review_token" value="<?= admin_stock_h($token) ?>"><?php
}

function admin_stock_show_review(array $product, array $values, string $token): void
{
    $quantity = (int) $values['quantity'];
    $delta = $values['operation'] === 'add' ? $quantity : -$quantity;
    $before = (int) $product['stock_quantity'];
    $preview = $before + $delta;
    $withinRange = $preview >= 0 && $preview <= 4294967295;
    $summary = [
        'ui_product' => $product['name'] . ' · ' . $product['sku'],
        'ui_current_stock' => $before,
        'stock_adjustment_summary' => translate('stock_adjustment_value', [
            'operation' => translate('stock_operation_' . $values['operation']), 'delta' => ($delta > 0 ? '+' : '') . $delta,
        ]),
        'stock_expected_quantity' => $preview,
        'ui_reason' => $values['reason'],
        'ui_reference' => $values['reference'] ?? '—',
    ];

    admin_stock_start('review');
    ?>
    <section class="admin-panel admin-product-card">
        <dl class="stock-review">
            <?php foreach ($summary as $labelKey => $value): ?>
                <div><dt><?= locale_html($labelKey) ?></dt><dd><?= admin_stock_h($value) ?></dd></div>
            <?php endforeach; ?>
        </dl>
        <?php if (!$withinRange): ?>
            <?php admin_stock_notice($preview < 0
                ? translate('ui_there_is_not_enough_stock_for_this_reduction')
                : translate('ui_this_addition_would_exceed_the_maximum_stock_quantity'), 'error'); ?>
        <?php endif; ?>
        <form method="post" action="<?= admin_stock_h(admin_stock_url('action.php')) ?>" class="admin-toolbar">
            <?php admin_stock_review_fields($values, $token); ?>
            <?php if ($withinRange): ?>
                <button class="admin-btn admin-btn-primary" type="submit" name="step" value="apply"><?= locale_html('ui_record_adjustment') ?></button>
            <?php endif; ?>
            <button class="admin-btn admin-btn-outline" type="submit" name="step" value="edit"><?= locale_html('ui_edit_adjustment') ?></button>
        </form>
    </section>
    <?php
    admin_stock_end();
}

function admin_stock_show_lookup(array $input, string $token): void
{
    http_response_code(503);
    admin_stock_start('lookup');
    ?>
    <section class="admin-panel admin-product-card">
        <?php admin_stock_notice(translate('stock_adjustment_unconfirmed')); ?>
        <form method="post" action="<?= admin_stock_h(admin_stock_url('action.php')) ?>">
            <?php admin_stock_review_fields($input, $token); ?>
            <button class="admin-btn admin-btn-primary" type="submit" name="step" value="lookup"><?= locale_html('ui_check_this_adjustment') ?></button>
        </form>
    </section>
    <?php
    admin_stock_end();
}
