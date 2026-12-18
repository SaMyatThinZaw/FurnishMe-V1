<?php

require_once __DIR__ . '/i18n.php';

require_once __DIR__ . '/money.php';
require_once __DIR__ . '/catalogue_identifiers.php';

/** Call inside the product write transaction to serialize with deactivation. */
function product_category_assignable(PDO $pdo, int $categoryId, ?int $currentCategoryId = null): bool
{
    $statement = $pdo->prepare('SELECT is_active FROM categories WHERE id = :id LOCK IN SHARE MODE');
    $statement->execute(['id' => $categoryId]);
    $active = $statement->fetchColumn();
    return $active !== false && ((int) $active === 1 || $categoryId === $currentCategoryId);
}

function product_duplicate_error(Throwable $exception): ?string
{
    return match (catalogue_duplicate_key($exception)) {
        'uq_products_sku' => translate('ui_product_sku_already_exists'),
        'uq_products_slug' => translate('ui_product_slug_already_exists'),
        default => null,
    };
}

function product_stock_value(string $value): ?string
{
    if (preg_match('/\A[0-9]+\z/', $value) !== 1) {
        return null;
    }

    $digits = ltrim($value, '0');
    if (strlen($digits) > 10 || (strlen($digits) === 10 && strcmp($digits, '4294967295') > 0)) {
        return null;
    }

    return $digits === '' ? '0' : $digits;
}

function validate_product_fields(string $sku, string $name, string $slug, string $description, string $price, string $stockQuantity): array
{
    $errors = [];
    foreach (['sku' => [$sku, 'SKU', 50], 'name' => [$name, translate('product_name'), 180], 'slug' => [$slug, 'Slug', 200]] as $field => [$value, $label, $limit]) {
        if ($value === '') {
            $errors[$field] = translate('catalogue_field_required', ['label' => $label]);
        } else {
            $length = preg_match_all('/./us', $value);
            if ($length === false) {
                $errors[$field] = translate('catalogue_field_utf8', ['label' => $label]);
            } elseif ($length > $limit) {
                $errors[$field] = translate('catalogue_field_limit', ['label' => $label, 'limit' => $limit]);
            }
        }
    }

    if (!isset($errors['slug']) && preg_match('/\A[a-z0-9-]+\z/', $slug) !== 1) {
        $errors['slug'] = translate('ui_slug_may_contain_only_lowercase_letters_numbers_and_hyph');
    }

    if (strlen($description) > 65535) {
        $errors['description'] = translate('ui_description_must_be_no_more_than_65_535_bytes');
    } elseif (preg_match('//u', $description) !== 1) {
        $errors['description'] = translate('ui_description_must_contain_valid_utf_8_text');
    }

    try {
        parse_price_kyat($price);
    } catch (InvalidArgumentException | OverflowException) {
        $errors['price'] = translate('ui_price_must_be_a_whole_number_from_0_to_99_999_999_kyat');
    }

    if (product_stock_value($stockQuantity) === null) {
        $errors['stock_quantity'] = translate('ui_stock_quantity_must_be_a_whole_number_between_0_and_4_29');
    }

    return $errors;
}
