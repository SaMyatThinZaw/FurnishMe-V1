<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/product_csv.php';
require_once __DIR__ . '/../app/catalogue_csv_http.php';

function product_csv_expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$header = implode(',', PRODUCT_CSV_HEADER);
// Confirmation must reject inconsistent snapshots before issuing a database query.
$unusedConnection = new class extends PDO {
    public function __construct()
    {
    }
};
try {
    product_csv_insert($unusedConnection, [
        ['category_id' => 7, 'category_slug_at_preview' => 'older-slug'],
        ['category_id' => 7, 'category_slug_at_preview' => 'newer-slug'],
    ]);
    throw new RuntimeException('Conflicting Category snapshots were accepted');
} catch (CatalogueImportConflict) {
    // Expected before the later snapshot can mask the earlier one.
}
$line = '0000007,,qa-chairs,Example,,"A ""quoted"", multiline' . "\r\n" . 'description",,0,MMK,,';
$rows = csv_parse("\xEF\xBB\xBF" . $header . "\r\n" . $line . "\r\n", PRODUCT_CSV_HEADER);
$fields = $rows[0]['fields'];
product_csv_expect($fields['sku'] === '0000007' && $fields['slug'] === '' && $fields['price'] === '0', 'Exact cell values');
product_csv_expect($fields['description_en'] === "A \"quoted\", multiline\ndescription", 'Multiline normalization');
foreach (['image_url', 'image_path', 'stock_quantity'] as $column) {
    try {
        csv_parse($header . ',' . $column . "\n" . $line . ",0\n", PRODUCT_CSV_HEADER);
        throw new RuntimeException('Accepted extra column ' . $column);
    } catch (CsvInputError $error) {
        product_csv_expect($error->getMessage() === 'csv_header', 'Reject extra column ' . $column);
    }
}

$product = str_repeat('a', 64);
$category = str_repeat('b', 64);
$entries = [
    $product => ['type' => 'product', 'actor' => 17, 'operation' => $product, 'state' => 'preview', 'expiry' => 200],
    $category => ['type' => 'category', 'actor' => 17, 'operation' => $category, 'state' => 'uncertain', 'expiry' => 100],
];
product_csv_expect(catalogue_csv_entry($entries, $product, 17, 'product') === $entries[$product], 'Own typed reference');
product_csv_expect(catalogue_csv_entry($entries, $product, 17, 'category') === null, 'Category cannot select Product reference');
product_csv_expect(catalogue_csv_entry($entries, $category, 17, 'product') === null, 'Product cannot select Category reference');
product_csv_expect(catalogue_csv_entry($entries, $product, 18, 'product') === null, 'Another actor cannot select reference');
product_csv_expect(catalogue_csv_prune_operations($entries, 200) === [$category => $entries[$category]], 'Prune ordinary expired state only');

foreach (['en', 'my'] as $language) {
    $message = translate('csv_fields', ['fields' => count(PRODUCT_CSV_HEADER)], $language);
    product_csv_expect(str_contains($message, '11'), 'Product field count in ' . $language);
}
echo "PASS Product header, literal CSV cells, forbidden columns, typed references and bilingual field counts.\n";
