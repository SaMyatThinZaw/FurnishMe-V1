<?php
require __DIR__ . '/../app/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isCartAsyncRequest = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

$respond = static function (int $status, string $message, bool $includeSummary = false, array $extra = []) use ($pdo): never {
    $response = ['ok' => $status === 200, 'message' => $message] + $extra;
    if ($includeSummary) {
        $summary = cart_summary($pdo);
        $response += [
            'unit_count' => (int) $summary['unit_count'],
            'revision' => cart_revision(),
            'total_kyat' => $summary['total_kyat'],
            'total_formatted' => $summary['total_kyat'] === null ? null : localized_kyat($summary['total_kyat']),
            'total_issue' => $summary['total_issue'],
            'has_issues' => $summary['has_issues'],
            'can_checkout' => $summary['lines'] !== [] && !$summary['has_issues'],
            'lines' => [],
        ];
        foreach ($summary['lines'] as $line) {
            $stock = $line['product'] === null ? null : max(0, (int) $line['product']['stock_quantity']);
            $response['lines'][(int) $line['product_id']] = [
                'quantity' => (int) $line['quantity'],
                'unit_formatted' => $line['unit_kyat'] === null ? null : localized_kyat($line['unit_kyat']),
                'line_kyat' => $line['line_kyat'],
                'line_formatted' => $line['line_kyat'] === null ? "\u{2014}" : localized_kyat($line['line_kyat']),
                'issue' => $line['issue'],
                'available' => $line['available'],
                'stock_limit' => $stock === null ? null : min(CART_MAX_QUANTITY, $stock),
                'stock_quantity' => $stock,
            ];
        }
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (($isCartAsyncRequest && $method !== 'POST') || !in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: ' . ($isCartAsyncRequest ? 'POST' : 'GET, HEAD, POST'));
    if ($isCartAsyncRequest) {
        $respond(405, translate('request_cart_post'));
    }
    http_response_code(405);
    exit;
}

block_admin_from_customer_area($isCartAsyncRequest ? $respond : null);

$errorMessage = '';
if ($method === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !csrf_verify($csrfToken)) {
        $errorMessage = translate('ui_your_session_expired_or_the_security_token_was_invalid_r');
        if ($isCartAsyncRequest) {
            $respond(403, $errorMessage);
        }
        http_response_code(403);
    } else {
        $action = $_POST['action'] ?? '';
        $productId = is_string($_POST['product_id'] ?? null)
            ? filter_var($_POST['product_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $quantityInput = $_POST['quantity'] ?? ($action === 'add' ? '1' : '');
        $quantity = is_string($quantityInput) && preg_match('/\A[1-9][0-9]*\z/', $quantityInput) === 1
            ? (int) $quantityInput
            : 0;
        $status = 200;
        $extra = [];

        if ($isCartAsyncRequest && $action === 'summary') {
            $respond(200, translate('ui_current_cart'), true);
        } elseif ($action === 'add' || $action === 'update') {
            $cart = cart_quantities();
            $addToken = $_POST['add_token'] ?? null;
            $needsAddReceipt = $action === 'add' && ($isCartAsyncRequest || array_key_exists('add_token', $_POST));
            $expiry = $needsAddReceipt && is_string($addToken) && $productId !== false
                ? cart_add_token_expiry($addToken, $productId)
                : null;
            $receipts = $expiry === null ? [] : cart_add_receipts();
            $receipt = $expiry === null ? null : ($receipts[$addToken] ?? null);
            $isAsyncUpdate = $isCartAsyncRequest && $action === 'update';
            $revision = $_POST['revision'] ?? null;
            $checkRevision = $action === 'update' && ($isAsyncUpdate || $revision !== null);
            if ($productId === false) {
                [$status, $message] = [400, translate('ui_the_selected_cart_item_is_invalid')];
            } elseif ($quantity < 1 || $quantity > CART_MAX_QUANTITY) {
                [$status, $message] = [422, translate('cart_quantity_choose', ['max' => CART_MAX_QUANTITY])];
            } elseif ($checkRevision && (!is_string($revision) || preg_match('/\A[0-9]+\z/', $revision) !== 1)) {
                [$status, $message] = [400, translate('ui_reload_this_cart_page_before_updating')];
            } elseif ($checkRevision && $revision !== (string) cart_revision()) {
                [$status, $message] = [409, translate('ui_your_cart_changed_review_the_current_totals_and_use_upda')];
            } elseif ($needsAddReceipt && $expiry === null) {
                [$status, $message] = [409, translate('ui_this_add_request_expired_or_is_invalid_check_your_cart_t')];
                $extra['reload_required'] = true;
            } elseif ($receipt !== null && $receipt['quantity'] !== $quantity) {
                [$status, $message] = [409, translate('ui_this_add_request_belongs_to_a_different_quantity_check_y')];
                $extra['reload_required'] = true;
            } elseif ($receipt !== null) {
                $message = translate('ui_this_add_request_was_already_saved');
                $extra['replayed'] = true;
            } elseif ($needsAddReceipt && count($receipts) >= CART_ADD_RECEIPT_LIMIT) {
                [$status, $message] = [429, translate('ui_the_cart_has_reached_its_add_request_limit_check_your_ca')];
            } elseif ($action === 'update' && !isset($cart[$productId])) {
                [$status, $message] = [404, translate('ui_this_item_is_no_longer_in_your_cart')];
            } else {
                $product = cart_active_product($pdo, $productId);
                $desired = $quantity + ($action === 'add' ? ($cart[$productId] ?? 0) : 0);
                if ($product === null || $desired > min(CART_MAX_QUANTITY, (int) $product['stock_quantity'])) {
                    [$status, $message] = [409, translate('ui_the_requested_quantity_is_not_currently_available')];
                } elseif ($action === 'update') {
                    cart_set_quantity($productId, $quantity);
                    // Even a confirmed no-op must supersede an older request still in transit.
                    if ($isAsyncUpdate && $cart[$productId] === $quantity) {
                        $_SESSION['cart_revision'] = cart_revision() + 1;
                    }
                    $message = translate('ui_cart_quantity_updated');
                } elseif (!cart_add_quantity($productId, $quantity)) {
                    [$status, $message] = [409, translate('cart_distinct_limit', ['max' => CART_MAX_LINES])];
                } else {
                    // PHP saves the cart and its Add receipt together in the same locked session.
                    if ($needsAddReceipt) {
                        $_SESSION['cart_add_receipts'][$addToken] = ['expiry' => $expiry, 'quantity' => $quantity];
                    }
                    $message = translate('ui_item_added_to_your_cart');
                }
            }

            if ($isCartAsyncRequest && $status === 200 && $action === 'add') {
                $extra['next_add_token'] = cart_add_token($productId);
            }
        } elseif (!$isCartAsyncRequest && $action === 'clear') {
            cart_clear();
            $message = translate('ui_your_cart_has_been_cleared');
        } elseif (!$isCartAsyncRequest && $action === 'remove' && $productId !== false) {
            cart_remove_product($productId);
            $message = translate('ui_item_removed_from_your_cart');
        } else {
            [$status, $message] = [400, translate('ui_that_cart_action_is_not_available')];
        }

        if ($isCartAsyncRequest) {
            $respond($status, $message, true, $extra);
        }
        if ($status === 200 || $status === 404) {
            cart_flash($status === 200 ? 'success' : 'warning', $message);
            header('Location: ' . app_url('cart.php'));
            exit;
        }
        http_response_code($status);
        $errorMessage = $message;
    }
}

$summary = cart_summary($pdo);
$flash = cart_take_flash();
$updateDraftId = $errorMessage !== '' && ($action ?? null) === 'update'
    && ($productId ?? false) !== false && ($quantity ?? 0) > 0 && $quantity <= CART_MAX_QUANTITY
    && isset(cart_quantities()[$productId]) ? $productId : null;
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_your_cart') ?> | FurnishMe</title>
    <?php include __DIR__ . '/../components/css.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>
    <?php include __DIR__ . '/../components/navbar.php'; ?>

    <main class="cart-page">
        <div class="cart-container<?= $summary['lines'] === [] ? ' cart-container-empty' : '' ?>" data-cart-page
             data-cart-revision="<?= cart_revision() ?>" data-cart-url="<?= htmlspecialchars(app_url('cart.php'), ENT_QUOTES, 'UTF-8') ?>"
             data-cart-csrf="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <header class="cart-heading">
                <div>
                    <h1><?= locale_html('ui_your_cart') ?></h1>
                    <?php if ($summary['lines'] !== []): ?>
                        <p class="cart-count" data-cart-unit-summary><?= locale_html($summary['unit_count'] === 1 ? 'cart_count_one' : 'cart_count_many', ['count' => $summary['unit_count']]) ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($summary['lines'] !== []): ?>
                    <div class="cart-heading-actions">
                        <a class="cart-continue-link" href="<?= htmlspecialchars(app_url('shop.php'), ENT_QUOTES, 'UTF-8') ?>"><i class="ri-store-2-line" aria-hidden="true"></i><span><?= locale_html('ui_continue_shopping') ?></span></a>
                        <form class="cart-clear-form" method="post" action="<?= htmlspecialchars(app_url('cart.php'), ENT_QUOTES, 'UTF-8') ?>" data-cart-clear-form>
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="clear">
                            <button class="cart-clear-button" type="submit"><i class="ri-delete-bin-line" aria-hidden="true"></i><span><?= locale_html('ui_clear_cart') ?></span></button>
                        </form>
                        <noscript><p class="cart-clear-fallback-note"><?= locale_html('ui_javascript_is_required_for_confirmation_without_it_clear') ?></p></noscript>
                    </div>
                <?php endif; ?>
            </header>

            <div class="cart-page-messages" data-cart-messages aria-live="polite">
                <?php if ($flash !== null): ?>
                    <p class="cart-message cart-message-<?= $flash['type'] === 'success' ? 'success' : 'warning' ?>"><?= htmlspecialchars((string) $flash['message'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <?php if ($errorMessage !== ''): ?>
                    <p class="cart-message cart-message-error"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>
            <button class="btn" type="button" data-cart-refresh hidden><?= locale_html('ui_refresh_cart') ?></button>

            <?php if ($summary['lines'] === []): ?>
                <section class="cart-empty-state" aria-labelledby="cart-empty-title">
                    <div class="cart-empty-copy">
                        <h2 id="cart-empty-title"><?= locale_html('ui_your_cart_is_empty') ?></h2>
                        <p class="cart-empty-description"><?= locale_html('ui_your_space_is_waiting_discover_pieces_that_make_home_fee') ?></p>
                        <a class="btn cart-empty-button" href="<?= htmlspecialchars(app_url('shop.php'), ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('ui_browse_furniture') ?> <i class="ri-arrow-right-line" aria-hidden="true"></i></a>
                    </div>
                    <div class="cart-empty-photo" aria-hidden="true"></div>
                </section>
            <?php else: ?>
                <div data-cart-global-warnings>
                    <?php if ($summary['has_issues']): ?>
                        <p class="cart-message cart-message-warning"><?= locale_html('ui_some_items_need_attention_before_checkout_update_or_remo') ?></p>
                    <?php endif; ?>
                    <?php if ($summary['total_issue'] !== null): ?>
                        <p class="cart-message cart-message-warning" data-cart-total-issue><?= htmlspecialchars($summary['total_issue'], ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                </div>
                <div class="cart-layout">
                    <section class="cart-items-panel" aria-label="<?= locale_html('ui_cart_items') ?>">
                        <div class="cart-items-list">
                        <?php foreach ($summary['lines'] as $line): ?>
                            <?php $product = $line['product']; $stockLimit = $product === null ? CART_MAX_QUANTITY : min(CART_MAX_QUANTITY, max(1, (int) $product['stock_quantity'])); ?>
                            <article class="cart-item" data-cart-line data-product-id="<?= (int) $line['product_id'] ?>">
                                <div class="cart-item-product">
                                    <?php if ($product !== null && ($image = cart_image_path($product['image_path'])) !== null): ?>
                                        <img src="<?= htmlspecialchars($image, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars(catalogue_text($product), ENT_QUOTES, 'UTF-8') ?>">
                                    <?php else: ?>
                                        <div class="cart-item-image-placeholder" role="img" aria-label="<?= locale_html('ui_product_image_unavailable') ?>"></div>
                                    <?php endif; ?>
                                    <div class="cart-item-name">
                                        <?php if ($product !== null && (int) $product['is_active'] === 1 && (int) ($product['category_active'] ?? 0) === 1 && !empty($product['slug'])): ?>
                                            <a href="<?= htmlspecialchars(app_url('product.php') . '?slug=' . rawurlencode((string) $product['slug']), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(catalogue_text($product), ENT_QUOTES, 'UTF-8') ?></a>
                                        <?php else: ?>
                                            <strong><?= htmlspecialchars($product !== null ? catalogue_text($product) : translate('ui_unavailable_product'), ENT_QUOTES, 'UTF-8') ?></strong>
                                        <?php endif; ?>
                                        <small class="cart-item-issue" data-cart-line-issue<?= $line['issue'] === null ? ' hidden' : '' ?>><?= htmlspecialchars((string) ($line['issue'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                    </div>
                                </div>
                                <div class="cart-item-unit-price">
                                    <span><?= locale_html('ui_unit_price') ?></span>
                                    <strong data-cart-unit-price><?= $line['unit_kyat'] === null ? '—' : htmlspecialchars(localized_kyat($line['unit_kyat']), ENT_QUOTES, 'UTF-8') ?></strong>
                                </div>
                                <form class="cart-quantity-form" method="post" action="<?= htmlspecialchars(app_url('cart.php'), ENT_QUOTES, 'UTF-8') ?>" data-cart-update-form data-product-id="<?= (int) $line['product_id'] ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="product_id" value="<?= (int) $line['product_id'] ?>">
                                    <input type="hidden" name="revision" value="<?= cart_revision() ?>">
                                    <label for="quantity-<?= (int) $line['product_id'] ?>"><?= locale_html('ui_quantity') ?></label>
                                    <div class="cart-quantity-controls">
                                        <div class="cart-stepper">
                                            <button type="button" class="cart-stepper-button" data-cart-step="-1" aria-label="<?= locale_html('ui_decrease_quantity') ?>"<?= (int) $line['quantity'] <= 1 ? ' disabled' : '' ?>><i class="ri-subtract-line" aria-hidden="true"></i></button>
                                            <input id="quantity-<?= (int) $line['product_id'] ?>" type="number" name="quantity" min="1" max="<?= $stockLimit ?>" value="<?= $updateDraftId === (int) $line['product_id'] ? $quantity : (int) $line['quantity'] ?>" data-cart-confirmed-quantity="<?= (int) $line['quantity'] ?>" inputmode="numeric" required>
                                            <button type="button" class="cart-stepper-button" data-cart-step="1" aria-label="<?= locale_html('ui_increase_quantity') ?>"<?= (int) $line['quantity'] >= $stockLimit ? ' disabled' : '' ?>><i class="ri-add-line" aria-hidden="true"></i></button>
                                        </div>
                                        <button type="submit" class="cart-update-button"><?= locale_html('ui_update') ?></button>
                                    </div>
                                    <?php $stockQuantity = $product === null ? null : max(0, (int) $product['stock_quantity']); ?>
                                    <p class="cart-stock<?= $stockQuantity !== null && $stockQuantity > 0 && (int) $line['quantity'] >= $stockQuantity ? ' cart-stock-limit' : '' ?>" data-cart-stock data-stock-quantity="<?= $stockQuantity === null ? '' : $stockQuantity ?>"<?= $stockQuantity === null || $stockQuantity === 0 ? ' hidden' : '' ?>><?= $stockQuantity !== null && $stockQuantity > 0 ? locale_html((int) $line['quantity'] >= $stockQuantity ? 'cart_stock_limit_ui' : 'cart_in_stock_ui', ['quantity' => $stockQuantity]) : '' ?></p>
                                    <p class="cart-line-status" data-cart-line-status aria-live="polite"></p>
                                </form>
                                <div class="cart-item-total">
                                    <span><?= locale_html('ui_line_total') ?></span>
                                    <strong data-cart-line-total><?= $line['line_kyat'] === null ? '—' : htmlspecialchars(localized_kyat($line['line_kyat']), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <form method="post" action="<?= htmlspecialchars(app_url('cart.php'), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="remove">
                                        <input type="hidden" name="product_id" value="<?= (int) $line['product_id'] ?>">
                                        <button class="cart-remove-button" type="submit"><i class="ri-delete-bin-line" aria-hidden="true"></i><span><?= locale_html('ui_remove') ?></span></button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                        </div>
                        <dialog class="cart-clear-dialog" data-cart-clear-dialog aria-labelledby="cart-clear-dialog-title" aria-describedby="cart-clear-dialog-description">
                            <div class="cart-clear-dialog-content">
                                <h2 id="cart-clear-dialog-title"><?= locale_html('ui_clear_your_cart') ?></h2>
                                <p id="cart-clear-dialog-description"><?= locale_html('ui_are_you_sure_you_want_to_remove_all_items_from_your_cart') ?></p>
                                <div class="cart-clear-dialog-actions">
                                    <button class="cart-clear-cancel" type="button" data-cart-clear-cancel><?= locale_html('cancel') ?></button>
                                    <button class="cart-clear-confirm" type="button" data-cart-clear-confirm><?= locale_html('ui_clear_cart') ?></button>
                                </div>
                            </div>
                        </dialog>
                    </section>
                    <aside class="cart-summary-panel" aria-labelledby="cart-summary-title">
                        <h2 id="cart-summary-title"><?= locale_html('ui_order_summary') ?></h2>
                        <div class="cart-summary-count">
                            <span><?= locale_html('ui_items') ?></span>
                            <strong data-cart-summary-items><?= (int) $summary['unit_count'] ?></strong>
                        </div>
                        <div class="cart-summary-total">
                            <span><?= locale_html('ui_cart_total') ?></span>
                            <strong data-cart-summary-total><?= $summary['total_kyat'] === null ? locale_html('ui_total_unavailable') : htmlspecialchars(localized_kyat($summary['total_kyat']), ENT_QUOTES, 'UTF-8') ?></strong>
                        </div>
                        <div class="cart-checkout" data-cart-checkout data-logged-in="<?= isset($_SESSION['user_id']) ? '1' : '0' ?>" data-checkout-url="<?= htmlspecialchars(app_url('checkout.php'), ENT_QUOTES, 'UTF-8') ?>" data-login-url="<?= htmlspecialchars(app_url('login.php?return_to=checkout'), ENT_QUOTES, 'UTF-8') ?>">
                        <?php if ($updateDraftId !== null): ?>
                            <span class="cart-checkout-disabled"><?= locale_html('ui_save_your_cart_quantity_changes_before_checking_out') ?></span>
                        <?php elseif ($summary['has_issues']): ?>
                            <span class="cart-checkout-disabled"><?= locale_html('ui_checkout_unavailable_until_the_cart_is_updated') ?></span>
                        <?php elseif (isset($_SESSION['user_id'])): ?>
                            <a class="btn cart-checkout-button" href="<?= htmlspecialchars(app_url('checkout.php'), ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('ui_proceed_to_checkout') ?></a>
                        <?php else: ?>
                            <a class="btn cart-checkout-button" href="<?= htmlspecialchars(app_url('login.php?return_to=checkout'), ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('ui_log_in_to_checkout') ?></a>
                        <?php endif; ?>
                        </div>
                    </aside>
                </div>
            <?php endif; ?>
        </div>
    </main>
    <?php include __DIR__ . '/../components/footer.php'; ?>
    <?php include __DIR__ . '/../components/js.php'; ?>
    <script src="<?= htmlspecialchars(app_url('js/cart-request.js'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/js/cart-request.js') ?>"></script>
    <script data-locale-messages="<?= locale_script_messages(['cart_count_one', 'cart_count_many', 'cart_link_one', 'cart_link_many', 'cart_nav_count', 'cart_quantity_range_ui', 'cart_in_stock_ui', 'cart_stock_limit_ui', 'ui_checkout_unavailable_until_the_cart_is_updated', 'ui_refresh_the_cart_before_checking_out', 'ui_checking_the_cart', 'ui_save_your_cart_quantity_changes_before_checking_out', 'ui_proceed_to_checkout', 'ui_log_in_to_checkout', 'ui_some_items_need_attention_before_checkout_update_or_remo', 'ui_total_unavailable', 'ui_your_cart_items_changed_refresh_to_review_them_any_unsav', 'ui_this_tab_could_not_transfer_your_unsaved_quantities_note', 'ui_review_this_unsaved_quantity_then_use_update_to_save_it', 'ui_some_unsaved_quantities_belonged_to_items_removed_from_y', 'ui_the_cart_totals_shown_are_from_the_last_confirmed_respon', 'ui_saving_quantity', 'ui_refresh_to_review_this_unsaved_quantity', 'ui_your_requested_quantity_is_still_in_the_field_use_update', 'ui_save_status_is_unclear_use_update_to_retry_this_quantity', 'ui_waiting_to_save_quantity']) ?>" src="<?= htmlspecialchars(app_url('js/cart.js'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/js/cart.js') ?>"></script>
</body>
</html>
