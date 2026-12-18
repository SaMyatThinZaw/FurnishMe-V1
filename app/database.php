<?php

require_once __DIR__ . '/money.php';

const MMK_INSTALLATION_PROFILE = 'clean-mmk-v3';

class DatabaseConnectionUnavailable extends RuntimeException
{
}

function configure_database_session(PDO $pdo): void
{
    $currentModes = explode(',', (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn());
    $strictModes = array_unique([
        ...array_diff($currentModes, ['', 'ALLOW_INVALID_DATES']),
        'STRICT_TRANS_TABLES', 'NO_ZERO_IN_DATE', 'NO_ZERO_DATE',
    ]);
    $pdo->prepare('SET SESSION sql_mode = ?')->execute([implode(',', $strictModes)]);
    $pdo->exec('SET SESSION foreign_key_checks = 1, check_constraint_checks = 1, unique_checks = 1');

    // MariaDB returns TIMESTAMPs in Yangon wall time. Explicit UTC DATETIME
    // columns keep their stored clock and require conversion at display boundaries.
    $pdo->exec("SET SESSION time_zone = '+06:30'");
}

function database_connection_options(): array
{
    return [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
}

/**
 * Creates a PDO database connection from the given configuration.
 *
 * Expected config keys: DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD.
 */
function createDatabaseConnection(array $config): PDO
{
    require_once __DIR__ . '/config.php';
    validate_database_config($config);
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['DB_HOST'],
        $config['DB_PORT'],
        $config['DB_NAME']
    );

    $pdo = new PDO($dsn, $config['DB_USER'], $config['DB_PASSWORD'], database_connection_options());
    configure_database_session($pdo);

    return $pdo;
}

/** Opens the storefront connection only after the Clean MMK marker is complete. */
function createRuntimeDatabaseConnection(array $config): PDO
{
    if (PHP_INT_SIZE < 8) {
        throw new DatabaseConnectionUnavailable('FurnishMe requires 64-bit PHP.');
    }
    try {
        $pdo = createDatabaseConnection($config);
        $rows = $pdo->query('SELECT id, profile, stage FROM furnishme_installation LIMIT 2')->fetchAll();
        if (count($rows) !== 1 || !in_array($rows[0]['id'] ?? null, [1, '1'], true)
            || ($rows[0]['profile'] ?? null) !== MMK_INSTALLATION_PROFILE
            || ($rows[0]['stage'] ?? null) !== 'complete') {
            throw new DatabaseConnectionUnavailable('FurnishMe requires a complete MMK installation.');
        }
        return $pdo;
    } catch (PDOException $exception) {
        throw new DatabaseConnectionUnavailable('FurnishMe could not verify its database.', 0, $exception);
    }
}
