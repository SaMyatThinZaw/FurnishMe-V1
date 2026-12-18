<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_adjustment.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    admin_stock_error(405, translate('ui_open_a_stock_adjustment_form_to_submit_an_adjustment'));
    return;
}

$csrfToken = $_POST['csrf_token'] ?? null;
if (!is_string($csrfToken) || !csrf_verify($csrfToken)) {
    admin_stock_error(403, translate('ui_the_form_security_check_failed_reopen_the_stock_adjustme'));
    return;
}

$step = $_POST['step'] ?? '';
if (!in_array($step, ['review', 'apply', 'edit', 'lookup'], true)) {
    admin_stock_error(400, translate('ui_choose_an_action_from_the_stock_adjustment_form'));
    return;
}

$input = admin_stock_form_input($_POST);
$validation = validate_stock_adjustment_fields($input);
$values = $validation['values'];
$errors = $validation['errors'];
if ($errors !== []) {
    http_response_code(422);
    $message = $values['product_id'] === null ? translate('ui_select_a_valid_product_from_the_stock_overview') : null;
    if (isset($errors['operation_id']) || $step !== 'review') {
        admin_stock_error(422, translate('ui_this_adjustment_form_is_invalid_reopen_the_adjustment_an'));
    } else {
        admin_stock_show_form($pdo, $values['product_id'], $input, $errors, $message);
    }
    return;
}

$token = admin_stock_review_token($stockAdminId, $input);
$submittedToken = $_POST['review_token'] ?? null;
if ($step !== 'review' && (!is_string($submittedToken) || !hash_equals($token, $submittedToken))) {
    admin_stock_error(409, translate('ui_this_submission_does_not_match_the_reviewed_adjustment_o'));
    return;
}

if ($step === 'edit') {
    admin_stock_show_form($pdo, $values['product_id'], $input);
    return;
}

if ($step === 'review') {
    $schemaState = admin_stock_schema_state($pdo);
    if (!stock_manual_schema_ready($schemaState)) {
        admin_stock_error(503, admin_stock_schema_message($schemaState));
        return;
    }
    try {
        $product = admin_stock_product($pdo, $values['product_id']);
    } catch (Throwable) {
        admin_stock_error(503, translate('ui_the_product_could_not_be_loaded_please_try_again_later'));
        return;
    }
    if ($product === null) {
        admin_stock_error(404, translate('ui_this_product_could_not_be_found_select_a_product_from_th'));
        return;
    }
    admin_stock_show_review($product, $values, $token);
    return;
}

$result = $step === 'lookup'
    ? lookup_stock_adjustment($pdo, $stockAdminId, $input)
    : apply_manual_stock_adjustment($pdo, $stockAdminId, $input);

if ($result['discard_connection']) {
    $pdo = null;
    if ($step === 'apply') {
        try {
            $pdo = createRuntimeDatabaseConnection($config);
            $result = lookup_stock_adjustment($pdo, $stockAdminId, $input);
        } catch (Throwable) {
            admin_stock_show_lookup($values, $token);
            return;
        }
        if (!in_array($result['status'], ['replayed', 'operation_conflict'], true)) {
            admin_stock_show_lookup($values, $token);
            return;
        }
    }
}

$status = $result['status'];
if (in_array($status, ['applied', 'replayed'], true)) {
    header('Location: ' . admin_stock_url('history.php', ['movement_id' => $result['movement']['id']]), true, 303);
} elseif ($status === 'operation_conflict') {
    admin_stock_error(409, translate('ui_this_operation_was_already_used_for_a_different_adjustme'));
} elseif ($step === 'lookup' || $status === 'duplicate_operation') {
    admin_stock_show_lookup($values, $token);
} elseif (in_array($status, ['insufficient_stock', 'stock_overflow'], true)) {
    http_response_code(422);
    $message = $status === 'insufficient_stock'
        ? translate('ui_there_is_not_enough_current_stock_for_this_reduction_rev')
        : translate('ui_this_addition_would_exceed_the_maximum_stock_quantity_re');
    admin_stock_show_form($pdo, $values['product_id'], $input, [], $message);
} elseif ($status === 'product_not_found') {
    admin_stock_error(404, translate('ui_this_product_could_not_be_found_select_a_product_from_th'));
} elseif ($status === 'invalid_admin') {
    admin_stock_error(403, translate('ui_current_administrator_authorization_could_not_be_verifie'));
} elseif (str_starts_with($status, 'schema_')) {
    $serviceState = substr($status, strlen('schema_'));
    admin_stock_error(503, admin_stock_schema_message(admin_stock_schema_state($pdo, $serviceState)));
} else {
    admin_stock_error(503, translate('ui_the_adjustment_could_not_be_recorded_please_try_again_la'));
}
