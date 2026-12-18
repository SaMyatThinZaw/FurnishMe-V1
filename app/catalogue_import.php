<?php

declare(strict_types=1);

require_once __DIR__ . '/csv_preview.php';
require_once __DIR__ . '/database.php';

final class CatalogueImportConflict extends RuntimeException
{
}

function catalogue_import_duplicate(PDOException $error): bool
{
    return (int) ($error->errorInfo[1] ?? 0) === 1062;
}

function catalogue_import_receipts(PDO $pdo, int $actor, string $type, ?string $operation = null): array
{
    if ($operation !== null && !csv_hex_id($operation)) {
        return [];
    }
    $statement = $pdo->prepare(
        "SELECT r.operation_id, r.actor_user_id, r.import_type, r.input_fingerprint, r.committed_count, r.committed_at_utc
        FROM catalogue_import_receipts r
        JOIN users u ON u.id = r.actor_user_id AND u.is_active = 1 AND u.role = 'admin'
        WHERE r.actor_user_id = ? AND r.import_type = ?"
        . ($operation === null ? ' ORDER BY r.committed_at_utc DESC, r.operation_id DESC LIMIT 10' : ' AND r.operation_id = ?')
    );
    $statement->execute($operation === null ? [$actor, $type] : [$actor, $type, $operation]);
    return $statement->fetchAll();
}

function catalogue_import_receipt_matches(array $expected, array $receipt): bool
{
    return (int) $receipt['actor_user_id'] === $expected['actor']
        && $receipt['import_type'] === $expected['type']
        && $receipt['operation_id'] === $expected['operation']
        && (int) $receipt['committed_count'] === $expected['count']
        && hash_equals($expected['fingerprint'], $receipt['input_fingerprint']);
}

function catalogue_import_result(?array $expected, ?array $receipt): array
{
    $state = $expected['state'] ?? 'missing';
    if ($state === 'identity_conflict'
        || ($expected !== null && $receipt !== null && !catalogue_import_receipt_matches($expected, $receipt))) {
        return ['identity_conflict', null];
    }
    if ($receipt !== null) {
        return [$state === 'replayed' ? 'replayed' : 'committed', $receipt];
    }
    return [in_array($state, ['committed', 'replayed'], true) ? 'uncertain' : $state, null];
}

function catalogue_import_reconcile(array $preview, callable $freshPrimary, string $found, string $missing): string
{
    try {
        $receipt = catalogue_import_receipts($freshPrimary(), $preview['actor'], $preview['type'], $preview['operation'])[0] ?? null;
    } catch (PDOException | DatabaseConnectionUnavailable) {
        return 'uncertain';
    }
    if ($receipt === null) {
        return $missing;
    }
    if (!catalogue_import_receipt_matches($preview, $receipt)) {
        return 'identity_conflict';
    }
    return $found;
}

function catalogue_import_rollback(PDO $pdo): bool
{
    try {
        return $pdo->inTransaction() && $pdo->rollBack();
    } catch (PDOException) {
        return false;
    }
}

/**
 * One transaction owns actor lock, receipt claim and entity inserts, in that order.
 * A fresh primary read reconciles uncertain outcomes using the receipt's operation
 * identity and payload digest.
 */
function catalogue_import_confirm(PDO $pdo, array $preview, callable $freshPrimary, callable $insertRows, bool $earlierUncertain = false): string
{
    if ($pdo->inTransaction() || !csv_hex_id($preview['operation'])
        || $preview['count'] !== count($preview['rows'])
        || !hash_equals(csv_fingerprint($preview['type'], $preview['rows']), $preview['fingerprint'])) {
        throw new LogicException('A trusted preview and an idle connection are required.');
    }
    $beforeClaim = static fn (string $otherwise): string => $earlierUncertain
        ? catalogue_import_reconcile($preview, $freshPrimary, 'replayed', 'uncertain')
        : $otherwise;
    $phase = 'begin';
    try {
        if (!$pdo->beginTransaction()) {
            return $beforeClaim('rollback');
        }
        $phase = 'authorize';
        // Account changes require an exclusive lock on this row. Shared reads let the
        // same actor submit concurrently while all writers follow the receipt/slug order.
        $actor = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'admin' AND is_active = 1 LOCK IN SHARE MODE");
        $actor->execute([$preview['actor']]);
        if ($actor->fetchColumn() === false || $preview['expiry'] <= time()) {
            return catalogue_import_rollback($pdo) ? $beforeClaim('preview_invalid') : catalogue_import_reconcile($preview, $freshPrimary, 'replayed', 'uncertain');
        }
        $actor->closeCursor();

        $phase = 'claim';
        $claim = $pdo->prepare('INSERT INTO catalogue_import_receipts
            (operation_id, actor_user_id, import_type, input_fingerprint, committed_count, committed_at_utc)
            VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())');
        $claim->execute([$preview['operation'], $preview['actor'], $preview['type'], $preview['fingerprint'], $preview['count']]);

        $phase = 'insert';
        $insertRows($pdo, $preview['rows']);
        $phase = 'commit';
        if ($pdo->commit()) {
            return 'committed';
        }
    } catch (PDOException | CatalogueImportConflict $error) {
        if ($phase === 'begin') {
            return $beforeClaim('rollback');
        }
        if ($phase !== 'commit' && catalogue_import_rollback($pdo)) {
            $duplicate = $error instanceof PDOException && catalogue_import_duplicate($error);
            if ($phase === 'claim' && $duplicate) {
                return catalogue_import_reconcile($preview, $freshPrimary, 'replayed', 'identity_conflict');
            }
            if ($phase !== 'insert') {
                // Contending on the receipt does not establish the earlier attempt's outcome.
                if ($phase === 'claim' && $error instanceof PDOException
                    && in_array((int) ($error->errorInfo[1] ?? 0), [1205, 1213], true)) {
                    return catalogue_import_reconcile($preview, $freshPrimary, 'replayed', 'uncertain');
                }
                return $beforeClaim('rollback');
            }
            // An exclusive claim proves no earlier claimant can still commit this key.
            return $error instanceof CatalogueImportConflict || ($phase === 'insert' && $duplicate)
                ? 'conflict' : 'rollback';
        }
    }
    // A lost COMMIT response is not evidence of rollback, even if a subsequent read finds no receipt.
    return catalogue_import_reconcile($preview, $freshPrimary, 'replayed', 'uncertain');
}
