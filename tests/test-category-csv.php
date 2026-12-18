<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/category_csv.php';

function csv_expect(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

function csv_reject(string $input, string $key, ?array $location = null, array $header = CATEGORY_CSV_HEADER): void
{
    try {
        csv_parse($input, $header);
    } catch (CsvInputError $error) {
        csv_expect($error->getMessage() === $key, $key . ' received ' . $error->getMessage());
        csv_expect($location === null || $location === [$error->record, $error->physicalLine], $key . ' location');
        return;
    }
    throw new RuntimeException($key . ' was accepted');
}

$header = implode(',', CATEGORY_CSV_HEADER);
$sample = $header . "\n0007,Seat,,,\"first\nnext, \"\"quote\"\"\"\n\n8,,မြန်မာ,,\n";
$rows = csv_parse($sample, CATEGORY_CSV_HEADER);
csv_expect(count($rows) === 2, 'Logical record count');
csv_expect($rows[0]['fields']['slug'] === '0007', 'Leading zeroes');
csv_expect($rows[0]['fields']['description_my'] === "first\nnext, \"quote\"", 'Quoted commas, lines and quotes');
csv_expect([$rows[1]['record'], $rows[1]['line'], $rows[1]['fields']['name_my']] === [2, 5, 'မြန်မာ'], 'Record location and Unicode');
csv_expect(csv_parse("\xEF\xBB\xBF" . str_replace("\n", "\r\n", $sample), CATEGORY_CSV_HEADER) === $rows, 'BOM and CRLF');
csv_reject("\xEF\xBB\xBF\xEF\xBB\xBF" . $sample, 'csv_header');
csv_reject($header . "\n" . $header, 'csv_header', [1, 2]);
csv_reject($header . ',stock' . "\n", 'csv_header');
csv_reject(str_replace('slug,name_en', 'name_en,slug', $sample), 'csv_header');
csv_reject($header . "\n", 'csv_empty');
csv_reject('', 'csv_empty');
csv_reject($header . "\n \n", 'csv_fields', [1, 2]);
csv_reject($header . "\nx,Name,,", 'csv_fields', [1, 2]);
csv_reject($header . "\nx,Name,,,,more", 'csv_fields', [1, 2]);
csv_reject($header . "\nx,\"Name,,,", 'csv_quotes', [1, 2]);
csv_reject($header . "\nx,\"Name\" ,,,", 'csv_quotes', [1, 2]);
csv_reject($header . "\nx,Nam\"e,,,", 'csv_quotes', [1, 2]);
csv_reject($header . "\nx,\"Name\rBroken\",,,", 'csv_quotes', [1, 2]);
csv_reject($header . "\nx,\xC3\x28,,,", 'csv_encoding');
csv_reject($header . "\nx,\0,,,", 'csv_encoding');

$exactRows = $header . "\n" . str_repeat("x,Name,,,\n", 500);
csv_expect(count(csv_parse($exactRows, CATEGORY_CSV_HEADER)) === 500, '500 records');
csv_reject($exactRows . "y,Name,,,\n", 'csv_record_limit', [501, 502]);
$beginning = $header . "\nx,";
$exactBytes = $beginning . str_repeat('a', CSV_MAX_BYTES - strlen($beginning) - 3) . ',,,';
csv_expect(strlen($exactBytes) === CSV_MAX_BYTES && count(csv_parse($exactBytes, CATEGORY_CSV_HEADER)) === 1, '1 MiB accepted by the parser');
csv_reject($exactBytes . 'a', 'csv_file_size');
$literal = csv_parse($header . "\nliteral,<b>chair</b>,,=1+1,", CATEGORY_CSV_HEADER)[0]['fields'];
csv_expect($literal['name_en'] === '<b>chair</b>' && $literal['description_en'] === '=1+1', 'Literal markup and formula');
[$text, $errors] = catalogue_normalize_text(['name_en' => "\u{2002}\u{00A0}", 'name_my' => ' မြန်မာ '], true);
csv_expect($errors === [] && $text['name_en'] === null && $text['name_my'] === 'မြန်မာ', 'Unicode whitespace and one-language input');
[$text, $errors] = catalogue_normalize_text(['name_my' => str_repeat('က', 120), 'description_en' => str_repeat('😀', 2500)], true);
csv_expect($errors === [], 'Exactly 120 code points and 5000 UTF-16 units');
[, $errors] = catalogue_normalize_text(['name_my' => str_repeat('က', 121), 'description_en' => str_repeat('😀', 2501)], true);
csv_expect(array_keys($errors) === ['name_my', 'description_en'], 'Reject lengths above boundaries');
csv_expect(category_validation_error('Category', str_repeat('a', 150), '') === null
    && category_validation_error('Category', str_repeat('a', 151), '') !== null, 'Slug limit');
csv_expect(csv_fingerprint('category', [$literal]) === csv_fingerprint('category', [$literal])
    && csv_fingerprint('category', [$literal]) !== csv_fingerprint('product', [$literal]), 'Type-bound deterministic fingerprint');

if (isset($argv[1])) {
    $fixtures = rtrim($argv[1], '/\\') . DIRECTORY_SEPARATOR;
    $get = static function (string $file) use ($fixtures): string {
        $bytes = file_get_contents($fixtures . $file . '.csv');
        csv_expect(is_string($bytes), 'Missing handoff fixture ' . $file);
        return $bytes;
    };
    csv_expect(count(csv_parse($get('valid-categories'), CATEGORY_CSV_HEADER)) === 3, 'Handoff valid Category');
    $productHeader = explode(',', strtok(ltrim($get('valid-products-bilingual'), "\xEF\xBB\xBF"), "\r\n"));
    csv_expect(count(csv_parse($get('valid-no-bom'), $productHeader)) === 1, 'Handoff no BOM');
    csv_expect(count(csv_parse($get('literal-markup-and-formula'), $productHeader)) === 1, 'Handoff literal fields');
    foreach (['duplicate-header' => 'csv_header', 'wrong-field-count' => 'csv_fields', 'empty-data' => 'csv_empty',
        'too-many-records' => 'csv_record_limit', 'malformed-quote' => 'csv_quotes', 'invalid-utf8' => 'csv_encoding',
        'nul-byte' => 'csv_encoding', 'oversized-file' => 'csv_file_size',
        'unexpected-stock-column' => 'csv_header', 'missing-header' => 'csv_header'] as $fixture => $error) {
        csv_reject($get($fixture), $error, null, $productHeader);
    }
    echo "PASS 13 parser fixtures from the verified handoff.\n";
}
echo "PASS strict parser, record locations, size boundaries, literal values and Category text validation.\n";
