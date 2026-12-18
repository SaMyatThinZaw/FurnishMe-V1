<?php

/**
 * Session-cart and exact-money helpers.  The cart intentionally contains only
 * product IDs and quantities; catalogue details are always reloaded from the
 * database before they are displayed or used for checkout.
 */

const CART_MAX_LINES = 50;
const CART_MAX_QUANTITY = 99;
const CART_ADD_RECEIPT_TTL = 3600;
const CART_ADD_RECEIPT_LIMIT = 256;
require_once __DIR__ . '/money.php';

function cart_quantities(): array
{
    $stored = $_SESSION['cart'] ?? [];
    if (!is_array($stored)) {
        $stored = [];
    }

    $cart = [];
    foreach ($stored as $productId => $quantity) {
        $id = filter_var($productId, FILTER_VALIDATE_INT);
        $qty = filter_var($quantity, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1 || $qty === false || $qty < 1) {
            continue;
        }

        $cart[(int) $id] = min((int) $qty, CART_MAX_QUANTITY);
        if (count($cart) >= CART_MAX_LINES) {
            break;
        }
    }

    ksort($cart, SORT_NUMERIC);
    $_SESSION['cart'] = $cart;

    return $cart;
}

function cart_total_units(): int
{
    return array_sum(cart_quantities());
}

function cart_revision(): int
{
    return $_SESSION['cart_revision'] ?? 0;
}

/** Advance the revision on a real change so other tabs reconcile and older checkout intents expire. */
function cart_store_change(array $cart): void
{
    if ($cart !== cart_quantities()) {
        $_SESSION['cart'] = $cart;
        $_SESSION['cart_revision'] = cart_revision() + 1;
        unset($_SESSION['checkout_intent']);
    }
}

function cart_add_quantity(int $productId, int $quantity): bool
{
    if ($productId < 1 || $quantity < 1) {
        return false;
    }

    $cart = cart_quantities();
    if (!isset($cart[$productId]) && count($cart) >= CART_MAX_LINES) {
        return false;
    }

    $cart[$productId] = min(CART_MAX_QUANTITY, ($cart[$productId] ?? 0) + $quantity);
    ksort($cart, SORT_NUMERIC);
    cart_store_change($cart);

    return true;
}

/**
 * Returns false, leaving the cart unchanged, when the product has no cart line.
 */
function cart_set_quantity(int $productId, int $quantity): bool
{
    $cart = cart_quantities();
    if (!isset($cart[$productId])) {
        return false;
    }

    if ($quantity < 1) {
        unset($cart[$productId]);
    } else {
        $cart[$productId] = min($quantity, CART_MAX_QUANTITY);
    }
    cart_store_change($cart);

    return true;
}

function cart_remove_product(int $productId): void
{
    $cart = cart_quantities();
    unset($cart[$productId]);
    cart_store_change($cart);
}

function cart_clear(): void
{
    cart_store_change([]);
}

/** Sign the product and expiry so a retry can reuse the same Add receipt within the session. */
function cart_add_token(int $productId): string
{
    $nonce = (time() + CART_ADD_RECEIPT_TTL) . '-' . bin2hex(random_bytes(16));
    $secret = $_SESSION['cart_add_secret'] ??= bin2hex(random_bytes(32));
    return $nonce . '-' . hash_hmac('sha256', "cart-add:$productId:$nonce", $secret);
}

function cart_add_token_expiry(string $token, int $productId): ?int
{
    $secret = $_SESSION['cart_add_secret'] ?? null;
    if ($secret === null || !preg_match('/\A([0-9]{1,12})-[a-f0-9]{32}-[a-f0-9]{64}\z/', $token, $parts)) {
        return null;
    }
    $nonce = substr($token, 0, -65);
    $signature = hash_hmac('sha256', "cart-add:$productId:$nonce", $secret);
    $expiry = (int) $parts[1];
    return $expiry > time() && hash_equals($signature, substr($token, -64)) ? $expiry : null;
}

function cart_add_receipts(): array
{
    $now = time();
    $receipts = array_filter($_SESSION['cart_add_receipts'] ?? [], static fn (array $receipt): bool => $receipt['expiry'] > $now);
    $_SESSION['cart_add_receipts'] = $receipts;

    return $receipts;
}

function cart_flash(string $type, string $message): void
{
    $_SESSION['cart_flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function cart_take_flash(): ?array
{
    $flash = $_SESSION['cart_flash'] ?? null;
    unset($_SESSION['cart_flash']);

    return is_array($flash) ? $flash : null;
}

function cart_image_path($imagePath): ?string
{
    return resolve_product_image_path($imagePath);
}

/**
 * Resolves the cart against current catalogue data. Missing or inactive items
 * deliberately remain in the result so the customer can remove them.
 * total_kyat is null, with total_issue explaining why, unless every line is priced within the order maximum.
 */
function cart_summary(PDO $pdo): array
{
    $quantities = cart_quantities();
    if ($quantities === []) {
        return [
            'lines' => [],
            'total_kyat' => 0,
            'total_issue' => null,
            'unit_count' => 0,
            'has_issues' => false,
        ];
    }

    $placeholders = [];
    $parameters = [];
    $index = 0;
    foreach (array_keys($quantities) as $id) {
        $name = 'id_' . $index++;
        $placeholders[] = ':' . $name;
        $parameters[$name] = $id;
    }

    $statement = $pdo->prepare(
        'SELECT p.id, p.sku, p.name_en, p.name_my, p.slug, p.price, p.stock_quantity, p.image_path, p.is_active,
                c.is_active AS category_active
         FROM products AS p
         LEFT JOIN categories AS c ON c.id = p.category_id
         WHERE p.id IN (' . implode(', ', $placeholders) . ')'
    );
    $statement->execute($parameters);

    $products = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $product) {
        $products[(int) $product['id']] = $product;
    }

    $lines = [];
    $pricedTotalKyat = 0;
    $allLinesPriced = true;
    $hasIssues = false;
    foreach ($quantities as $id => $quantity) {
        $product = $products[$id] ?? null;
        $line = [
            'product_id' => $id,
            'quantity' => $quantity,
            'product' => $product,
            'unit_kyat' => null,
            'line_kyat' => null,
            'available' => false,
            'issue' => null,
        ];

        if ($product === null) {
            $line['issue'] = translate('ui_this_product_is_no_longer_available');
            $hasIssues = true;
        } else {
            try {
                $line['unit_kyat'] = decimal_to_kyat($product['price'], PRODUCT_PRICE_MAX_KYAT);
                $line['line_kyat'] = checked_line_total($line['unit_kyat'], $quantity);
            } catch (InvalidArgumentException | OverflowException $exception) {
                $line['issue'] = translate('ui_this_product_cannot_be_priced_at_the_moment');
                $hasIssues = true;
            }

            if ($line['line_kyat'] !== null && $pricedTotalKyat !== null) {
                try {
                    $pricedTotalKyat = checked_total_add($pricedTotalKyat, $line['line_kyat']);
                } catch (InvalidArgumentException | OverflowException $exception) {
                    $pricedTotalKyat = null;
                    $hasIssues = true;
                }
            }

            if ($line['issue'] === null && (int) $product['is_active'] !== 1) {
                $line['issue'] = translate('ui_this_product_is_no_longer_active');
            } elseif ($line['issue'] === null && (int) ($product['category_active'] ?? 0) !== 1) {
                $line['issue'] = translate('ui_this_product_category_is_no_longer_available');
            } elseif ($line['issue'] === null && (int) $product['stock_quantity'] < $quantity) {
                $line['issue'] = translate('cart_only_available', ['count' => max(0, (int) $product['stock_quantity'])]);
            }

            if ($line['issue'] === null) {
                $line['available'] = true;
            } else {
                $hasIssues = true;
            }
        }

        if ($line['line_kyat'] === null) {
            $allLinesPriced = false;
        }
        $lines[] = $line;
    }

    $totalIssue = null;
    if ($pricedTotalKyat === null) {
        $totalIssue = translate('cart_price_ceiling', ['amount' => localized_kyat(ORDER_TOTAL_MAX_KYAT)]);
    } elseif (!$allLinesPriced) {
        $totalIssue = translate('ui_the_cart_total_cannot_be_calculated_while_some_items_are');
    }

    return [
        'lines' => $lines,
        'total_kyat' => $totalIssue === null ? $pricedTotalKyat : null,
        'total_issue' => $totalIssue,
        'unit_count' => array_sum($quantities),
        'has_issues' => $hasIssues,
    ];
}

function cart_active_product(PDO $pdo, int $productId): ?array
{
    $statement = $pdo->prepare(
        'SELECT p.id, p.stock_quantity
         FROM products AS p
         INNER JOIN categories AS c ON c.id = p.category_id
         WHERE p.id = :id AND p.is_active = 1 AND c.is_active = 1
         LIMIT 1'
    );
    $statement->execute(['id' => $productId]);
    $product = $statement->fetch(PDO::FETCH_ASSOC);

    return $product === false ? null : $product;
}
