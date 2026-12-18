<?php

require_once __DIR__ . '/../app/account_identity.php';

// The marker binds schema fingerprint, profile, database target and owner across setup commands.
const INSTALLATION_STATE_TABLE = 'furnishme_installation';
require_once __DIR__ . '/../app/database.php';

const INSTALLATION_DEFAULT_PROFILE = MMK_INSTALLATION_PROFILE;
const INSTALLATION_TABLES = [
    'users', 'categories', 'products', 'contact_messages', 'orders', 'order_items',
    'order_payments', 'order_refunds', 'stock_movements', 'cashbooks', 'cashbook_entries', 'catalogue_import_receipts',
];

function installation_lock_name(string $databaseName): string
{
    // MariaDB scopes the lock to the server. Share it across host aliases and with create-admin.php.
    return 'furnishme_install_' . substr(hash('sha256', strtolower($databaseName)), 0, 40);
}

function installation_table_names(PDO $pdo, string $databaseName): array
{
    $query = $pdo->prepare(
        'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?'
    );
    $query->execute([$databaseName]);
    $names = $query->fetchAll(PDO::FETCH_COLUMN);
    sort($names, SORT_STRING);
    return $names;
}

function installation_state(PDO $pdo, string $databaseName): ?array
{
    if (!in_array(INSTALLATION_STATE_TABLE, installation_table_names($pdo, $databaseName), true)) {
        return null;
    }

    $state = $pdo->query('SELECT * FROM furnishme_installation WHERE id = 1')->fetch();
    if (!$state) {
        throw new RuntimeException('Installation preparation was interrupted before its state was recorded.');
    }
    return $state;
}

function installation_target_digest(array $config): string
{
    return hash('sha256', json_encode([
        strtolower($config['DB_HOST']), (int) $config['DB_PORT'], $config['DB_NAME'],
    ], JSON_THROW_ON_ERROR));
}

function installation_schema_digest(string $projectRoot): string
{
    $schema = @file_get_contents($projectRoot . '/database/schema.sql');
    if ($schema === false) {
        throw new RuntimeException('Could not read the canonical installation schema.');
    }
    return hash('sha256', str_replace("\r\n", "\n", $schema));
}

function installation_profile_data(string $projectRoot, string $profile): array
{
    if ($profile === INSTALLATION_DEFAULT_PROFILE) {
        // Keep the serialized contract stable for installations prepared by this version.
        $payload = ['format' => 'furnishme-' . INSTALLATION_DEFAULT_PROFILE, 'owner_id' => 1, 'tables' => []];
        return [
            'tables' => $payload['tables'],
            'owner_id' => $payload['owner_id'],
            'digest' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
        ];
    }
    throw new RuntimeException('Use the matching private release for an earlier MMK or USD installation profile.');
}

function require_matching_installation(array $state, array $config, string $profile, array $profileData, string $schemaDigest): void
{
    if ($state['profile'] !== $profile || $state['target_digest'] !== installation_target_digest($config)
        || $state['dataset_digest'] !== $profileData['digest'] || $state['schema_digest'] !== $schemaDigest
        || (int) $state['owner_id'] !== $profileData['owner_id']) {
        throw new RuntimeException('The database target, profile, dataset or schema differs from the prepared installation.');
    }
}

/** Bind the explicit designation to the prepared server, schema and maintenance account. */
function installation_evaluation_target(PDO $pdo, array $config): string
{
    $identity = $pdo->query('SELECT DATABASE() AS db_name, CURRENT_USER() AS account,
        @@hostname AS server_name, @@port AS server_port, @@datadir AS data_directory')->fetch();
    if (!$identity || $identity['db_name'] !== $config['DB_NAME']
        || explode('@', $identity['account'], 2)[0] !== $config['DB_USER']
        || in_array(strtolower($config['DB_USER']), ['root', 'furnishme_runtime'], true)
        || (int) $identity['server_port'] < 1 || $identity['server_name'] === '' || $identity['data_directory'] === '') {
        throw new RuntimeException('Evaluation requires the verified dedicated database and its maintenance account.');
    }

    return hash('sha256', json_encode([installation_target_digest($config), $identity], JSON_THROW_ON_ERROR));
}

function create_installation_state(
    PDO $pdo, array $config, string $profile, array $profileData, string $schemaDigest, ?string $evaluationTarget = null
): void
{
    $evaluationColumns = $evaluationTarget === null ? '' : ",
            evaluation_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            evaluation_target_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            demo_operation_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
            demo_reference_utc DATETIME NULL";
    $pdo->exec(
        "CREATE TABLE furnishme_installation (
            id TINYINT UNSIGNED PRIMARY KEY CHECK (id = 1),
            profile ENUM('clean-mmk-v3') CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            stage ENUM('preparing', 'awaiting_owner', 'owner_created', 'complete') NOT NULL,
            target_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            dataset_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            schema_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            owner_id INT UNSIGNED NOT NULL{$evaluationColumns}
        ) ENGINE=InnoDB"
    );
    $columns = $evaluationTarget === null ? '' : ', evaluation_id, evaluation_target_digest';
    $placeholders = $evaluationTarget === null ? '' : ', ?, ?';
    $insert = $pdo->prepare(
        "INSERT INTO furnishme_installation
            (id, profile, stage, target_digest, dataset_digest, schema_digest, owner_id{$columns})
        VALUES (1, ?, 'preparing', ?, ?, ?, ?{$placeholders})"
    );
    $values = [$profile, installation_target_digest($config), $profileData['digest'], $schemaDigest, $profileData['owner_id']];
    if ($evaluationTarget !== null) {
        array_push($values, bin2hex(random_bytes(32)), $evaluationTarget);
    }
    $insert->execute($values);
}

function verify_installation_schema(PDO $pdo, array $schemaStatements, bool $staged): void
{
    $names = INSTALLATION_TABLES;
    if ($staged) {
        $names[] = INSTALLATION_STATE_TABLE;
    }
    sort($names, SORT_STRING);
    $structure = $pdo->query(
        "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_TYPE = 'BASE TABLE' AND ENGINE = 'InnoDB'"
    )->fetchAll(PDO::FETCH_COLUMN);
    sort($structure, SORT_STRING);
    if ($structure !== $names || installation_table_names($pdo, (string) $pdo->query('SELECT DATABASE()')->fetchColumn()) !== $names) {
        throw new RuntimeException('The installed InnoDB tables do not match the expected schema.');
    }

    $receiptIndexes = $pdo->query("SELECT INDEX_NAME, NON_UNIQUE,
        GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_in_order,
        SUM(SUB_PART IS NOT NULL) AS partial_columns
        FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'catalogue_import_receipts' GROUP BY INDEX_NAME, NON_UNIQUE ORDER BY INDEX_NAME")->fetchAll();
    $receiptForeignKey = $pdo->query("SELECT k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
        r.UPDATE_RULE, r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k
        JOIN information_schema.REFERENTIAL_CONSTRAINTS r
        ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
        WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'catalogue_import_receipts'
        AND k.CONSTRAINT_NAME = 'fk_catalogue_import_actor' AND k.REFERENCED_TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_NUM);
    $indexes = [];
    foreach ($receiptIndexes as $index) {
        $indexes[$index['INDEX_NAME']] = [(int) $index['NON_UNIQUE'], $index['columns_in_order'], (int) $index['partial_columns']];
    }
    if (count($indexes) !== 2 || ($indexes['PRIMARY'] ?? null) !== [0, 'operation_id', 0]
        || ($indexes['idx_catalogue_import_actor_time'] ?? null) !== [1, 'actor_user_id,committed_at_utc,operation_id', 0]
        || $receiptForeignKey !== [['actor_user_id', 'users', 'id', 'RESTRICT', 'RESTRICT']]) {
        throw new RuntimeException('The installed catalogue import receipt indexes or actor reference do not match.');
    }

    // Compare the canonical FK, named CHECK and trigger sets before inserting or releasing data.
    $schema = implode("\n", $schemaStatements);
    preg_match_all('/CONSTRAINT `(\w+)` (FOREIGN KEY|CHECK)\b/', $schema, $constraintMatches, PREG_SET_ORDER);
    $expectedConstraints = [];
    foreach ($constraintMatches as [, $name, $type]) {
        $expectedConstraints[$name] = $type;
    }
    $actualConstraints = $pdo->query(
        "SELECT CONSTRAINT_NAME, CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME <> 'furnishme_installation'
         AND CONSTRAINT_TYPE IN ('FOREIGN KEY', 'CHECK')"
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    ksort($expectedConstraints);
    ksort($actualConstraints);
    preg_match_all('/CREATE TRIGGER `(\w+)`/', $schema, $expectedTriggers);
    $actualTriggers = $pdo->query(
        'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY TRIGGER_NAME'
    )->fetchAll(PDO::FETCH_COLUMN);
    sort($expectedTriggers[1], SORT_STRING);
    sort($actualTriggers, SORT_STRING);
    if ($actualConstraints !== $expectedConstraints || $actualTriggers !== $expectedTriggers[1]) {
        throw new RuntimeException('The installed foreign keys, CHECK constraints or immutability triggers do not match.');
    }
}

function installation_row_count(PDO $pdo, string $table): int
{
    return (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
}

function verify_installation_emptiness(PDO $pdo, int $expectedUsers): void
{
    foreach (INSTALLATION_TABLES as $table) {
        if (installation_row_count($pdo, $table) !== ($table === 'users' ? $expectedUsers : 0)) {
            throw new RuntimeException('Unexpected records exist in the prepared database. No seed data was imported.');
        }
    }
}

function installation_owner(PDO $pdo, int $ownerId): ?array
{
    $query = $pdo->prepare("SELECT id, username, email FROM users WHERE id = ? AND role = 'admin' AND is_active = 1");
    $query->execute([$ownerId]);
    return $query->fetch() ?: null;
}

function installation_archival_identity_exists(PDO $pdo, array $archives, string $username, string $email): bool
{
    // Use the identity columns' SQL collation for the same case, accent and trailing-space equivalence.
    $match = $pdo->prepare(
        'SELECT CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_general_ci IN (?, ?)
            OR CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_general_ci IN (?, ?)'
    );
    foreach ($archives as $archive) {
        $match->execute([$username, $archive['username'], $archive['email'], $email, $archive['username'], $archive['email']]);
        if ((int) $match->fetchColumn() === 1) {
            return true;
        }
    }
    return false;
}

function complete_installation(PDO $pdo, int $ownerId): void
{
    if (!$pdo->beginTransaction()) {
        throw new RuntimeException('Could not start installation finalization.');
    }
    try {
        verify_installation_emptiness($pdo, 1);
        if (installation_owner($pdo, $ownerId) === null) {
            throw new RuntimeException('Create the owner at the reserved ID with scripts/create-admin.php before finishing.');
        }
        $advanced = $pdo->exec("UPDATE furnishme_installation SET stage = 'complete' WHERE id = 1 AND stage = 'owner_created'");
        if ($advanced !== 1 || !$pdo->commit()) {
            throw new RuntimeException('The commit could not be confirmed. Check the durable stage with the status command.');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
