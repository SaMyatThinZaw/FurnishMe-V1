<?php

/** Prepares and verifies Clean MMK under the same database lock as owner provisioning. */

function fail(string $message, int $exitCode = 1): void
{
    fwrite(STDERR, "Installation failed: {$message}\n");
    exit($exitCode);
}

function readSqlStatements(string $path, string $label): array
{
    if (!is_file($path) || !is_readable($path)) {
        fail("Could not read {$label}.");
    }

    $sql = file_get_contents($path);
    if ($sql === false) {
        fail("Could not read {$label}.");
    }

    // Checked-in SQL puts statement terminators at the end of a line.
    // Append-only triggers use a single SIGNAL statement with no internal terminator.
    $sql = preg_replace('/^[ \t]*--[^\r\n]*(?:\r?\n|$)/m', '', $sql);
    if ($sql === null) {
        fail("Could not prepare {$label} for import.");
    }

    $statements = [];
    foreach (preg_split('/;[ \t]*(?:\r?\n|$)/', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $statements[] = $statement;
        }
    }

    if ($statements === []) {
        fail("{$label} does not contain any SQL statements.");
    }

    return $statements;
}

function importStatements(PDO $pdo, array $statements, string $label): void
{
    foreach ($statements as $statement) {
        try {
            $pdo->exec($statement);
        } catch (PDOException $exception) {
            throw new RuntimeException("MariaDB rejected a statement in {$label}.", 0, $exception);
        }
    }
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) !== __FILE__) {
    return;
}

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "This installer can only be run from the command line.\n";
    exit(1);
}

require_once __DIR__ . '/install-profile.php';
require_once __DIR__ . '/../app/database.php';
require_once __DIR__ . '/../app/config.php';

$operation = $argv[1] ?? '';
$requestedProfile = $argv[2] ?? null;
$profile = $requestedProfile ?? ($operation === 'install' ? INSTALLATION_DEFAULT_PROFILE : null);
$supportedProfile = $profile === null || $profile === INSTALLATION_DEFAULT_PROFILE;
$evaluation = $argc === 4 && $operation === 'install' && $requestedProfile === INSTALLATION_DEFAULT_PROFILE
    && $argv[3] === '--evaluation';
if (($argc > 3 && !$evaluation) || !in_array($operation, ['install', 'finish', 'status'], true)
    || !$supportedProfile) {
    fwrite(STDERR, "Usage: php scripts/install.php install [clean-mmk-v3]\n"
        . "       php scripts/install.php install clean-mmk-v3 --evaluation\n"
        . "       php scripts/install.php finish|status [clean-mmk-v3]\n"
        . "       Install defaults to Clean (clean-mmk-v3). Finish and status default to the stored profile.\n");
    exit(2);
}

require_64_bit_money();
$projectRoot = dirname(__DIR__);
$configPath = $projectRoot . '/config/config.local.php';
if (!is_readable($configPath)) {
    fail('Copy config/config.example.php to config/config.local.php and configure the dedicated installation target.');
}
try {
    $config = require $configPath;
} catch (Throwable $exception) {
    fail('Could not load the private installation configuration.');
}
if (!is_array($config)) {
    fail('config/config.local.php must return a configuration array.');
}
try {
    validate_database_config($config);
} catch (RuntimeException $exception) {
    fail('Check the database settings in config/config.local.php.');
}

$databaseName = $config['DB_NAME'];
if (!preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $databaseName)
    || in_array(strtolower($databaseName), ['finaldb', 'your_database_name', 'mysql', 'sys', 'performance_schema', 'information_schema'], true)) {
    fail('DB_NAME must be a valid, dedicated application database name.');
}

$schemaPath = $projectRoot . '/database/schema.sql';
$schema = readSqlStatements($schemaPath, 'database/schema.sql');
$error = null;
$lockHeld = false;
$startedSchema = false;

try {
    if ($operation === 'install') {
        $schemaDigest = installation_schema_digest($projectRoot);
        $profileData = installation_profile_data($projectRoot, $profile);
    }

    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $config['DB_HOST'], $config['DB_PORT']);
    $pdo = new PDO($dsn, $config['DB_USER'], $config['DB_PASSWORD'], database_connection_options());
    $lockName = installation_lock_name($databaseName);
    $lockHeld = account_identity_lock_acquire($pdo, $lockName);
    if (!$lockHeld) {
        throw new RuntimeException('Another initialization or first-administrator operation holds the database lock.');
    }

    $check = $pdo->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
    $check->execute([$databaseName]);
    if ($check->fetchColumn() === false) {
        if ($evaluation) {
            throw new RuntimeException('Have the DBA provision a dedicated empty evaluation database before preparing it.');
        }
        if ($operation !== 'install') {
            throw new RuntimeException('The configured database does not exist.');
        }
        $pdo->exec("CREATE DATABASE `{$databaseName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    }
    $pdo->exec("USE `{$databaseName}`");
    configure_database_session($pdo);
    $pdo->exec('SET SESSION foreign_key_checks = 1, check_constraint_checks = 1, unique_checks = 1');

    if ($operation === 'install') {
        $otherObjects = $pdo->query(
            'SELECT (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE())
                + (SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE())'
        )->fetchColumn();
        if (installation_table_names($pdo, $databaseName) !== [] || (int) $otherObjects !== 0) {
            throw new RuntimeException('The database already contains objects. Use finish or status for staged setup, or choose a dedicated empty database.');
        }

        $evaluationTarget = $evaluation ? installation_evaluation_target($pdo, $config) : null;
        $startedSchema = true;
        create_installation_state($pdo, $config, $profile, $profileData, $schemaDigest, $evaluationTarget);
        importStatements($pdo, $schema, 'database/schema.sql');
        verify_installation_schema($pdo, $schema, true);
        verify_installation_emptiness($pdo, 0);
        $pdo->exec("UPDATE furnishme_installation SET stage = 'awaiting_owner' WHERE id = 1");
        fwrite(STDOUT, "The Clean MMK schema is prepared. Keep the web service offline.\n");
        if ($evaluation) {
            fwrite(STDOUT, "This target is designated for optional synthetic evaluation.\n");
        }
        fwrite(STDOUT, "Run php scripts/create-admin.php create in a private interactive terminal.\n");
        fwrite(STDOUT, "Then run php scripts/install.php finish {$profile}.\n");
    } else {
        $state = installation_state($pdo, $databaseName);
        if ($state === null) {
            throw new RuntimeException('This database has no staged installation.');
        }
        $profile ??= $state['profile'];
        if ($profile !== $state['profile']) {
            throw new RuntimeException('The requested profile does not match the prepared installation. Omit the profile to use the stored one.');
        }
        $profileData = installation_profile_data($projectRoot, $profile);
        require_matching_installation($state, $config, $profile, $profileData, installation_schema_digest($projectRoot));
        if (isset($state['evaluation_id']) && $state['evaluation_target_digest'] !== installation_evaluation_target($pdo, $config)) {
            throw new RuntimeException('The evaluation server or maintenance account differs from preparation.');
        }

        if ($operation === 'status') {
            $stage = $state['stage'];
            fwrite(STDOUT, "Installation profile {$profile}, stage {$stage}.\n");
            if (isset($state['evaluation_id'])) {
                $demoStage = isset($state['demo_operation_id']) ? 'complete' : 'awaiting generation';
                fwrite(STDOUT, "Synthetic evaluation: {$demoStage}.\n");
            }
        } else {
            if ($state['stage'] === 'complete') {
                throw new RuntimeException('This installation has already committed. No seed data was changed.');
            }
            if ($state['stage'] === 'awaiting_owner') {
                throw new RuntimeException('Create the first owner with php scripts/create-admin.php create before finishing.');
            }
            if ($state['stage'] !== 'owner_created') {
                throw new RuntimeException('Schema preparation was interrupted. Keep the website offline and have the DBA inspect this dedicated target.');
            }
            verify_installation_schema($pdo, $schema, true);
            complete_installation($pdo, $profileData['owner_id']);
            $label = $profile === INSTALLATION_DEFAULT_PROFILE ? 'Clean (clean-mmk-v3)' : $profile;
            $next = isset($state['evaluation_id']) ? 'Generate the evaluation dataset before runtime provisioning.'
                : 'The verified installation is ready for runtime provisioning.';
            fwrite(STDOUT, "Installed {$label}. {$next}\n");
        }
    }
} catch (PDOException $exception) {
    $error = 'MariaDB could not complete the requested operation. Verify the database target, grants and server logs.';
    if ($operation === 'finish') {
        $error .= ' Check the durable stage with status before enabling web access or retrying.';
    }
} catch (RuntimeException $exception) {
    $error = $exception->getMessage();
} finally {
    if ($lockHeld) {
        account_identity_lock_release($pdo, $lockName);
    }
}

if ($error !== null) {
    if ($startedSchema) {
        fwrite(STDERR, "Keep the website offline. MariaDB DDL can leave a partially prepared schema. Ask the DBA to inspect this dedicated target.\n");
    }
    fail($error);
}
