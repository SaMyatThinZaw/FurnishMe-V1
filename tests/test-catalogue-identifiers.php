<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/catalogue_identifiers.php';
require_once __DIR__ . '/../app/category_validation.php';
require_once __DIR__ . '/../app/product_validation.php';

function check_identifier(bool $ok): void
{
    if (!$ok) {
        throw new RuntimeException('Catalogue identifier assertion failed.');
    }
}

final class CatalogueInsertFixture extends PDOStatement
{
    public array $attempts = [];

    public function __construct(private array $failures)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->attempts[] = $params;
        if ($this->failures !== []) {
            [$code, $message] = array_shift($this->failures);
            $error = new PDOException($message);
            $error->errorInfo = ['23000', $code, $message];
            throw $error;
        }
        return true;
    }
}

$sku = catalogue_sku();
check_identifier(preg_match('/\AFM-[0-9A-F]{12}\z/', $sku) === 1);
foreach (['ရုံးခုံ' => 'product', 'ရုံး Office Chair' => 'office-chair', '!!!' => 'product', 'Ö' => 'product'] as $name => $prefix) {
    $slug = catalogue_slug($name, 'product');
    check_identifier(preg_match('/\A' . $prefix . '-[a-f0-9]{12}\z/', $slug) === 1);
    check_identifier(validate_product_fields($sku, $name, $slug, '', '1', '0') === []);
}
check_identifier(catalogue_slug(' Office -- Chairs ', 'category') === 'office-chairs');
check_identifier(preg_match('/\Acategory-[a-f0-9]{12}\z/', catalogue_slug('ကုလားထိုင်', 'category')) === 1);
check_identifier(strlen(catalogue_slug(str_repeat('A', 210), 'product')) === 200);
check_identifier(strlen(catalogue_slug(str_repeat('A', 151), 'category', true)) === 150);
check_identifier(category_validation_error(str_repeat('A', 120), catalogue_slug('Chairs', 'category', true), '') === null);
check_identifier(catalogue_identifier_input([], 'slug') === '');
check_identifier(catalogue_identifier_input(['slug' => []], 'slug') === null);
check_identifier(catalogue_identifier_input(['sku' => '  Furniture / 01  '], 'sku') === 'Furniture / 01');

$collision = [1062, "Duplicate entry 'x' for key 'products.uq_products_slug'"];
$attempt = new CatalogueInsertFixture([$collision]);
$result = catalogue_insert($attempt, ['sku' => 'manual', 'slug' => 'old'], [
    'uq_products_slug' => ['slug', static fn () => 'new'],
]);
check_identifier($result === ['sku' => 'manual', 'slug' => 'new'] && count($attempt->attempts) === 2);
foreach ([
    [array_fill(0, 5, $collision), 5],
    [[[1062, "Duplicate entry 'uq_products_slug' for key 'uq_products_sku'"]], 1],
    [[[1213, "Transaction deadlock for key 'uq_products_slug'"]], 1],
] as [$failures, $count]) {
    $attempt = new CatalogueInsertFixture($failures);
    try {
        catalogue_insert($attempt, ['sku' => 'manual', 'slug' => 'old'], [
            'uq_products_slug' => ['slug', static fn () => 'new'],
        ]);
        throw new RuntimeException('Expected the original PDO failure.');
    } catch (PDOException) {
        check_identifier(count($attempt->attempts) === $count);
    }
}
echo "PASS identifier formats, validation, key-specific retries and exhaustion.\n";
