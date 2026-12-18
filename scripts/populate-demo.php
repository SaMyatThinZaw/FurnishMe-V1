<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require_once __DIR__ . '/install.php';
require_once __DIR__ . '/install-profile.php';
require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/database.php';
require_once __DIR__ . '/demo-scenario.php';
require_once __DIR__ . '/demo-verification.php';
require_once __DIR__ . '/private-terminal.php';

function demo_read_evaluation(PDO $pdo, array $config, string $root): array
{
    $state = installation_state($pdo, $config['DB_NAME']);
    if (!is_array($state) || $state['profile'] !== INSTALLATION_DEFAULT_PROFILE
        || !stock_operation_id_is_valid($state['evaluation_id'] ?? null)) {
        throw new RuntimeException('This target was not designated for evaluation during fresh Clean preparation.');
    }
    require_matching_installation($state, $config, INSTALLATION_DEFAULT_PROFILE,
        installation_profile_data($root, INSTALLATION_DEFAULT_PROFILE), installation_schema_digest($root));
    if (($state['evaluation_target_digest'] ?? null) !== installation_evaluation_target($pdo, $config)) {
        throw new RuntimeException('The evaluation server or maintenance account differs from preparation.');
    }
    if ($state['stage'] !== 'complete' || installation_owner($pdo, (int) $state['owner_id']) === null) {
        throw new RuntimeException('Finish Clean setup with the active first Administrator before generating evaluation data.');
    }
    if (($state['demo_operation_id'] === null) !== ($state['demo_reference_utc'] === null)
        || ($state['demo_operation_id'] !== null && !stock_operation_id_is_valid($state['demo_operation_id']))) {
        throw new RuntimeException('The evaluation completion marker is inconsistent.');
    }
    return $state;
}

function demo_read_key(): string
{
    $raw = read_maintenance_secret('Evaluation recovery key (64 lowercase hexadecimal characters): ');
    if (!preg_match('/\A[0-9a-f]{64}\z/', $raw)) {
        throw new RuntimeException('Use a randomly generated 64-character lowercase hexadecimal recovery key.');
    }
    return hex2bin($raw);
}

function demo_operation(string $evaluationId, string $key): string
{
    return hash_hmac('sha256', 'furnishme-demo-v1/operation/' . $evaluationId, $key);
}

function demo_handoff(PDO $pdo, array $state, string $key): void
{
    if (!hash_equals($state['demo_operation_id'], demo_operation($state['evaluation_id'], $key))) {
        throw new RuntimeException('The recovery key does not match this completed evaluation.');
    }
    $lookup = $pdo->prepare("SELECT password_hash FROM users WHERE username = ? AND email = ?
        AND role = 'customer' AND is_active = 1");
    $lines = [];
    $identities = demo_reserved_identities();
    foreach (DEMO_HANDOFF_CUSTOMERS as $index) {
        ['username' => $username, 'email' => $email] = $identities[$index];
        $password = demo_customer_password($key, $state['evaluation_id'], $index);
        $lookup->execute([$username, $email]);
        $hash = $lookup->fetchColumn();
        if (!is_string($hash) || !password_verify($password, $hash)) {
            throw new RuntimeException('One of the committed Customer credentials no longer matches the evaluation.');
        }
        $lines[] = $username . "\t" . $password;
    }
    fwrite(STDOUT, "Private fictional Customer access. Store only in your private evaluation vault.\n");
    fwrite(STDOUT, implode("\n", $lines) . "\n");
}

$action = $argv[1] ?? '';
if ($argc !== 3 || !in_array($action, ['generate', 'status', 'credentials'], true)
    || !preg_match('/\A--confirm-schema=([a-zA-Z0-9_]{1,64})\z/', $argv[2], $match)) {
    fwrite(STDERR, "Usage: php scripts/populate-demo.php generate|status|credentials --confirm-schema=SCHEMA\n");
    exit(2);
}

$root = dirname(__DIR__);
$pdo = null;
$lock = null;
$error = null;
$commitAttempted = false;
$operation = $referenceText = $report = null;
try {
    $config = app_config();
    validate_database_config($config);
    if ($config['DB_NAME'] !== $match[1]) {
        throw new RuntimeException('The acknowledged schema differs from the private maintenance configuration.');
    }
    $pdo = createDatabaseConnection($config);
    $lockName = installation_lock_name($config['DB_NAME']);
    if (!account_identity_lock_acquire($pdo, $lockName)) {
        throw new RuntimeException('Another evaluation or installer operation holds the target lock.');
    }
    $lock = $lockName;
    $state = demo_read_evaluation($pdo, $config, $root);
    $complete = $state['demo_operation_id'] !== null;
    if ($action === 'status') {
        $stage = $complete ? 'complete' : 'awaiting generation';
        fwrite(STDOUT, "Synthetic evaluation {$config['DB_NAME']}: {$stage}.\n");
    } elseif ($action === 'credentials') {
        if (!$complete) {
            throw new RuntimeException('Customer credentials are available only after committed generation.');
        }
        if (!stream_isatty(STDOUT)) {
            throw new RuntimeException('Customer credential handoff requires a private interactive output terminal.');
        }
        demo_handoff($pdo, $state, demo_read_key());
    } else {
        if ($complete) {
            throw new RuntimeException('Synthetic evaluation already committed. Use status or credentials.');
        }
        verify_installation_schema($pdo, readSqlStatements($root . '/database/schema.sql', 'database/schema.sql'), true);
        $pdo->exec('SET SESSION foreign_key_checks = 1, check_constraint_checks = 1, unique_checks = 1');
        verify_installation_emptiness($pdo, 1);
        $owner = installation_owner($pdo, (int) $state['owner_id']);
        if ($owner === null || installation_archival_identity_exists($pdo, demo_reserved_identities(), $owner['username'], $owner['email'])) {
            throw new RuntimeException('The active first Administrator is missing or conflicts with a reserved evaluation identity.');
        }
        $key = demo_read_key();
        $operation = demo_operation($state['evaluation_id'], $key);
        $referenceText = $pdo->query('SELECT UTC_TIMESTAMP()')->fetchColumn();
        $reference = cashbook_read_utc_instant($referenceText);
        $tables = demo_scenario($reference, $state['evaluation_id'], $key);
        unset($key);

        // The advisory lock also protects installer/owner work. Runtime access is withheld until provisioning.
        $pdo->beginTransaction();
        verify_installation_emptiness($pdo, 1);
        // TIMESTAMP input and the refund DATETIME values are all written in UTC.
        $pdo->exec("SET SESSION time_zone = '+00:00'");
        foreach (INSTALLATION_TABLES as $table) {
            if (isset($tables[$table])) {
                demo_insert($pdo, $table, $tables[$table]);
            }
        }
        unset($tables);
        // The application groups TIMESTAMP data using the Yangon connection time zone.
        $pdo->exec("SET SESSION time_zone = '+06:30'");
        $report = demo_verify($pdo, (int) $state['owner_id'], $reference);
        $mark = $pdo->prepare("UPDATE furnishme_installation
            SET demo_operation_id = ?, demo_reference_utc = ?
            WHERE id = 1 AND stage = 'complete' AND evaluation_id = ? AND demo_operation_id IS NULL");
        $mark->execute([$operation, $referenceText, $state['evaluation_id']]);
        if ($mark->rowCount() !== 1) {
            throw new RuntimeException('The evaluation completion marker could not be written.');
        }
        unset($mark);
        $commitAttempted = true;
        $pdo->commit();
    }
} catch (PDOException $exception) {
    $error = 'MariaDB could not complete the operation. Inspect the dedicated target and check status.';
} catch (RuntimeException $exception) {
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    $error = 'Evaluation generation or validation failed. Inspect the dedicated target and check status.';
} finally {
    if (!$commitAttempted && $pdo !== null && $pdo->inTransaction()) {
        try {
            $pdo->rollBack();
        } catch (Throwable $exception) {
            $error = 'Rollback acknowledgement was unavailable. Check the dedicated target status before retrying.';
        }
    }
    if ($lock !== null) {
        account_identity_lock_release($pdo, $lock);
    }
    // A COMMIT may have succeeded even if its response was lost. Read the marker on a new connection.
    $pdo = null;
}

if ($commitAttempted) {
    try {
        $committed = demo_read_evaluation(createDatabaseConnection($config), $config, $root);
        if ($committed['demo_operation_id'] !== $operation || $committed['demo_reference_utc'] !== $referenceText) {
            throw new RuntimeException('The observed completion does not match this attempt.');
        }
        $error = null;
        fwrite(STDOUT, "Synthetic evaluation committed and verified. Use the private credentials command before provisioning runtime.\n");
        fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
    } catch (Throwable $exception) {
        $error = 'The evaluation commit could not be confirmed. Keep the same recovery key and check status before retrying.';
    }
}

if ($error !== null) {
    fwrite(STDERR, "Synthetic evaluation: {$error}\n");
    exit(1);
}
