<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/catalogue_import.php';
require_once __DIR__ . '/../app/category_csv_http.php';

function r1_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$id = str_repeat('a', 64);
$fingerprint = str_repeat('b', 64);
$expected = ['actor' => 1, 'type' => 'category', 'operation' => $id, 'fingerprint' => $fingerprint,
    'count' => 2, 'state' => 'uncertain', 'expiry' => 100];
$receipt = ['actor_user_id' => 1, 'import_type' => 'category', 'operation_id' => $id,
    'input_fingerprint' => $fingerprint, 'committed_count' => 2];
r1_check(catalogue_import_result($expected, $receipt) === ['committed', $receipt], 'Matching pending receipt');
r1_check(catalogue_import_result(null, $receipt) === ['committed', $receipt], 'Historical receipt');
r1_check(catalogue_import_result($expected, null) === ['uncertain', null], 'Missing pending receipt');
foreach (['actor_user_id' => 2, 'import_type' => 'product', 'operation_id' => str_repeat('c', 64),
    'input_fingerprint' => str_repeat('d', 64), 'committed_count' => 3] as $field => $replacement) {
    r1_check(catalogue_import_result($expected, array_replace($receipt, [$field => $replacement]))
        === ['identity_conflict', null], 'Mismatched ' . $field);
}
$conflict = array_replace($expected, ['state' => 'identity_conflict']);
r1_check(catalogue_import_result($conflict, $receipt) === ['identity_conflict', null], 'Preserve identity conflict');
$metadata = ['a' => $expected, 'b' => array_replace($expected, ['state' => 'preview', 'expiry' => 300]),
    'c' => array_replace($expected, ['state' => 'preview']), 'd' => $conflict];
r1_check(array_keys(catalogue_csv_prune_operations($metadata, 200)) === ['a', 'b', 'd'], 'Only expired ordinary state prunes');

$rows = [['slug' => 'synthetic']];
$preview = array_replace($expected, ['rows' => $rows, 'count' => 1, 'fingerprint' => csv_fingerprint('category', $rows)]);
$broken = new class extends PDO {
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function beginTransaction(): bool { throw new PDOException('Simulated retry connection failure'); }
};
$freshReads = 0;
$unavailable = static function () use (&$freshReads): PDO {
    $freshReads++;
    throw new DatabaseConnectionUnavailable('Simulated fresh primary unavailable');
};
r1_check(catalogue_import_confirm($broken, $preview, $unavailable, static fn () => throw new LogicException('Unexpected write'), true) === 'uncertain'
    && $freshReads === 1, 'Retry connection failure must reconcile and remain uncertain');
r1_check(catalogue_import_confirm($broken, $preview, $unavailable, static fn () => throw new LogicException('Unexpected write')) === 'rollback'
    && $freshReads === 1, 'Initial transaction start failure has no earlier attempt');
echo "PASS operation pruning, full receipt identity, historical results and simulated connection failure.\n";
