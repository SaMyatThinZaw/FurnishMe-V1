<?php

declare(strict_types=1);

require_once __DIR__ . '/catalogue_import.php';
require_once __DIR__ . '/catalogue_text.php';
require_once __DIR__ . '/product_validation.php';

const PRODUCT_CSV_HEADER = [
    'sku', 'slug', 'category_slug', 'name_en', 'name_my', 'description_en', 'description_my',
    'price', 'currency', 'is_active', 'is_featured',
];

/** Compare both unique identifiers with the canonical v3 indexed columns and collation. */
function product_csv_conflicts(PDO $pdo, array $identifiers): array
{
    $parameters = [];
    $values = [];
    foreach ($identifiers as $index => $row) {
        $values[] = 'SELECT ? AS row_index, CONVERT(? USING utf8mb4) COLLATE utf8mb4_general_ci AS sku,
            CONVERT(? USING utf8mb4) COLLATE utf8mb4_general_ci AS slug';
        array_push($parameters, $index, $row['sku'], $row['slug']);
    }
    $statement = $pdo->prepare('SELECT row_index,
        (input.sku IS NOT NULL AND COUNT(*) OVER (PARTITION BY input.sku) > 1) AS duplicate_sku,
        (input.slug IS NOT NULL AND COUNT(*) OVER (PARTITION BY input.slug) > 1) AS duplicate_slug,
        EXISTS (SELECT 1 FROM products p WHERE p.sku = input.sku) AS existing_sku,
        EXISTS (SELECT 1 FROM products p WHERE p.slug = input.slug) AS existing_slug
        FROM (' . implode(' UNION ALL ', $values) . ') AS input');
    $statement->execute($parameters);
    $conflicts = [];
    foreach ($statement as $row) {
        foreach (['duplicate_sku', 'duplicate_slug', 'existing_sku', 'existing_slug'] as $kind) {
            if ((int) $row[$kind] === 1) {
                $conflicts[(int) $row['row_index']][] = 'csv_product_' . $kind;
            }
        }
    }
    return $conflicts;
}

function product_csv_validate(PDO $pdo, array $records): array
{
    $rows = $identifiers = $errors = $categories = $categorySnapshots = [];
    $category = $pdo->prepare('SELECT id, slug FROM categories WHERE slug = ? AND is_active = 1');
    foreach ($records as $index => $record) {
        $fields = $record['fields'];
        $sku = catalogue_identifier_input($fields, 'sku');
        $slug = catalogue_identifier_input($fields, 'slug');
        $categorySlug = catalogue_identifier_input($fields, 'category_slug');
        [$text, $textErrors] = catalogue_normalize_text($fields, false);
        foreach (array_keys($textErrors) as $field) {
            $errors[$index][] = $field === 'name' ? 'csv_invalid_name' : 'csv_product_invalid_' . $field;
        }
        $skuLength = preg_match_all('/./us', $sku);
        $validSku = $skuLength !== false && $skuLength >= 1 && $skuLength <= 50;
        $explicitSlug = preg_match('/\A[a-z0-9-]{1,200}\z/', $slug) === 1;
        if (!$validSku) {
            $errors[$index][] = 'csv_product_invalid_sku';
        }
        if ($slug !== '' && !$explicitSlug) {
            $errors[$index][] = 'csv_product_invalid_slug';
        }
        $identifiers[$index] = ['sku' => $validSku ? $sku : null, 'slug' => $explicitSlug ? $slug : null];

        $resolved = false;
        if (preg_match('/\A[a-z0-9-]{1,150}\z/', $categorySlug) !== 1) {
            $errors[$index][] = 'csv_product_invalid_category_slug';
        } else {
            if (!array_key_exists($categorySlug, $categories)) {
                $category->execute([$categorySlug]);
                $categories[$categorySlug] = $category->fetch();
                $category->closeCursor();
            }
            $resolved = $categories[$categorySlug];
            if ($resolved === false) {
                $errors[$index][] = 'csv_product_category_unavailable';
            } else {
                $id = (int) $resolved['id'];
                if (isset($categorySnapshots[$id]) && $categorySnapshots[$id] !== $resolved['slug']) {
                    $errors[$index][] = 'csv_product_category_unavailable';
                }
                $categorySnapshots[$id] ??= $resolved['slug'];
            }
        }

        $price = $fields['price'];
        try {
            // Manual inputs may trim whitespace. The CSV price cell must be plain digits.
            if (preg_match('/\A[0-9]+\z/', $price) !== 1) {
                throw new InvalidArgumentException();
            }
            $price = parse_price_kyat($price);
        } catch (InvalidArgumentException | OverflowException) {
            $errors[$index][] = 'csv_product_invalid_price';
        }
        if ($fields['currency'] !== BUSINESS_CURRENCY) {
            $errors[$index][] = 'csv_product_invalid_currency';
        }
        $flags = [];
        foreach (['is_active' => 1, 'is_featured' => 0] as $field => $default) {
            $value = $fields[$field];
            $flags[$field] = match ($value) {
                '' => $default,
                '0', '1' => (int) $value,
                default => $value,
            };
            if (is_string($flags[$field])) {
                $errors[$index][] = 'csv_product_invalid_' . $field;
            }
        }
        $rows[$index] = [
            'sku' => $sku, 'slug' => $slug, 'category_slug' => $categorySlug,
            'category_id' => $resolved === false ? null : (int) $resolved['id'],
            'category_slug_at_preview' => $resolved['slug'] ?? null,
            ...$text, 'price' => $price, 'currency' => $fields['currency'], ...$flags,
        ];
    }
    foreach (product_csv_conflicts($pdo, $identifiers) as $index => $conflicts) {
        $errors[$index] = [...($errors[$index] ?? []), ...$conflicts];
    }
    ksort($errors, SORT_NUMERIC);
    return ['rows' => $rows, 'errors' => $errors];
}

function product_csv_insert(PDO $pdo, array $rows): void
{
    // The caller holds actor and receipt locks. Lock Categories by primary key
    // before reading Product conflicts or inserting. Category edits wait for these
    // shared locks, and manual Product creation uses the same shared lock mode.
    $categories = [];
    foreach ($rows as $row) {
        $id = $row['category_id'];
        $slug = $row['category_slug_at_preview'];
        if (isset($categories[$id]) && $categories[$id] !== $slug) {
            throw new CatalogueImportConflict();
        }
        $categories[$id] = $slug;
    }
    ksort($categories, SORT_NUMERIC);
    $category = $pdo->prepare('SELECT slug, is_active FROM categories WHERE id = ? LOCK IN SHARE MODE');
    foreach ($categories as $id => $slug) {
        $category->execute([$id]);
        $current = $category->fetch();
        $category->closeCursor();
        if ($current === false || (int) $current['is_active'] !== 1 || $current['slug'] !== $slug) {
            throw new CatalogueImportConflict();
        }
    }

    $identifiers = array_map(static fn (array $row): array => [
        'sku' => $row['sku'], 'slug' => $row['slug'] === '' ? null : $row['slug'],
    ], $rows);
    if (product_csv_conflicts($pdo, $identifiers) !== []) {
        throw new CatalogueImportConflict();
    }
    // Claim explicit slugs before any generated candidate can use one. Use
    // binary SKU order within each group to reduce overlapping lock inversions.
    usort($rows, static fn (array $a, array $b): int =>
        (($a['slug'] === '') <=> ($b['slug'] === '')) ?: strcmp($a['sku'], $b['sku']));
    $insert = $pdo->prepare('INSERT INTO products (category_id, sku, slug, name_en, name_my,
        description_en, description_my, price, stock_quantity, image_path, is_active, is_featured)
        VALUES (:category_id, :sku, :slug, :name_en, :name_my, :description_en, :description_my,
        :price, 0, NULL, :is_active, :is_featured)');
    foreach ($rows as $row) {
        $params = array_diff_key($row, array_flip(['category_slug', 'category_slug_at_preview', 'currency']));
        $params['price'] = kyat_to_decimal($row['price']);
        $generated = [];
        if ($row['slug'] === '') {
            $name = preg_match('/[a-z0-9]/i', $row['name_en'] ?? '') === 1
                ? $row['name_en'] : ($row['name_my'] ?? catalogue_text($row, 'name', 'en'));
            $next = static fn (): string => catalogue_slug($name, 'product');
            $params['slug'] = $next();
            $generated['uq_products_slug'] = ['slug', $next];
        }
        catalogue_insert($insert, $params, $generated);
    }
}
