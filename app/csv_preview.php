<?php

declare(strict_types=1);

require_once __DIR__ . '/csv_parser.php';

const CSV_PREVIEW_SECONDS = 900;
const CSV_PREVIEW_MAX_BYTES = 8388608;
const CSV_PREVIEW_TOTAL_BYTES = 67108864;

function csv_hex_id(mixed $value): bool
{
    return is_string($value) && preg_match('/\A[0-9a-f]{64}\z/', $value) === 1;
}

function csv_fingerprint(string $type, array $rows): string
{
    return hash('sha256', json_encode([1, $type, $rows], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}

function csv_preview_session_key(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE || session_id() === '') {
        throw new CsvInputError('csv_preview_unavailable');
    }
    if (!csv_hex_id($_SESSION['csv_preview_key'] ?? null)) {
        $_SESSION['csv_preview_key'] = bin2hex(random_bytes(32));
    }
    // Rotating the PHP session ID invalidates previous envelopes even if session variables survive.
    return hash_hmac('sha256', session_id(), $_SESSION['csv_preview_key']);
}

function csv_preview_same_path(string $left, string $right): bool
{
    $left = str_replace('\\', '/', $left);
    $right = str_replace('\\', '/', $right);
    return PHP_OS_FAMILY === 'Windows' ? strcasecmp($left, $right) === 0 : $left === $right;
}

function csv_preview_safe_path(string $path, bool $directory): bool
{
    clearstatcache(true, $path);
    $real = realpath($path);
    if ($real === false || is_link($path) || !csv_preview_same_path($real, $path)
        || ($directory ? !is_dir($path) : !is_file($path))) {
        return false;
    }
    if (PHP_OS_FAMILY === 'Windows') {
        // Windows deployments must restrict the inherited ACL before starting the web worker.
        return true;
    }
    $stat = @lstat($path);
    return $stat !== false && ($stat['mode'] & 0077) === 0 && ($directory || $stat['nlink'] === 1);
}

function csv_preview_directory(): string
{
    $project = realpath(dirname(__DIR__));
    if ($project === false) {
        throw new CsvInputError('csv_preview_unavailable');
    }
    $storage = $project . '/storage';
    $parent = $storage . '/tmp';
    foreach ([$storage, $parent] as $path) {
        $real = realpath($path);
        if ($real === false || !is_dir($path) || is_link($path) || !csv_preview_same_path($real, $path)
            || (PHP_OS_FAMILY !== 'Windows' && ((fileperms($path) ?: 0777) & 0022) !== 0)) {
            throw new CsvInputError('csv_preview_unavailable');
        }
    }
    $directory = $parent . '/catalogue-imports';
    if (!file_exists($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
        throw new CsvInputError('csv_preview_unavailable');
    }
    if (!csv_preview_safe_path($directory, true)) {
        throw new CsvInputError('csv_preview_unavailable');
    }
    return $directory;
}

function csv_preview_locked(callable $callback): mixed
{
    $directory = csv_preview_directory();
    $path = $directory . '/.lock';
    if (!file_exists($path) && !is_link($path)) {
        $mask = umask(0077);
        try {
            $new = @fopen($path, 'xb');
            if ($new !== false) {
                fclose($new);
            }
        } finally {
            umask($mask);
        }
    }
    if (!csv_preview_safe_path($path, false) || ($lock = @fopen($path, 'rb')) === false) {
        throw new CsvInputError('csv_preview_unavailable');
    }
    try {
        if (!flock($lock, LOCK_EX) || !csv_preview_safe_path($directory, true)
            || !csv_preview_safe_path($path, false)) {
            throw new CsvInputError('csv_preview_unavailable');
        }
        return $callback($directory);
    } finally {
        fclose($lock);
    }
}

/** Call under the store lock. Only files created by this store are eligible for cleanup. */
function csv_preview_usage(string $directory, int $now, int $actor, string $binding, ?string $tokenHash = null): array
{
    $counts = ['global' => 0, 'actor' => 0, 'session' => 0, 'bytes' => 0, 'path' => null];
    $entries = @opendir($directory);
    if ($entries === false) {
        throw new CsvInputError('csv_preview_unavailable');
    }
    try {
        $visited = 0;
        while (($name = readdir($entries)) !== false) {
            if (in_array($name, ['.', '..', '.lock'], true)) {
                continue;
            }
            $path = $directory . '/' . $name;
            if (++$visited > 65 || !csv_preview_safe_path($path, false)) {
                throw new CsvInputError('csv_preview_unavailable');
            }
            if (preg_match('/\A[a-f0-9]{64}\.tmp\z/', $name) === 1) {
                // No other writer can be active under this lock.
                if (!@unlink($path)) {
                    throw new CsvInputError('csv_preview_unavailable');
                }
                continue;
            }
            if (preg_match('/\A([a-f0-9]{64})\.([1-9][0-9]{0,9})\.([a-f0-9]{64})\.([0-9]{10})\.json\z/', $name, $parts) !== 1) {
                throw new CsvInputError('csv_preview_unavailable');
            }
            if ((int) $parts[4] <= $now) {
                if (!@unlink($path)) {
                    throw new CsvInputError('csv_preview_unavailable');
                }
                continue;
            }
            $size = @filesize($path);
            if ($size === false || $size > CSV_PREVIEW_MAX_BYTES) {
                throw new CsvInputError('csv_preview_unavailable');
            }
            $counts['global']++;
            $counts['bytes'] += $size;
            if ((int) $parts[2] === $actor) {
                $counts['actor']++;
                if (hash_equals($binding, $parts[3])) {
                    $counts['session']++;
                    if ($tokenHash !== null && hash_equals($tokenHash, $parts[1])) {
                        if ($counts['path'] !== null) {
                            throw new CsvInputError('csv_preview_unavailable');
                        }
                        $counts['path'] = $path;
                    }
                }
            }
        }
    } finally {
        closedir($entries);
    }
    return $counts;
}

function csv_preview_save(int $actor, string $key, string $type, array $rows, ?array &$identity = null): string
{
    $count = count($rows);
    if ($count < 1 || $count > CSV_MAX_RECORDS) {
        throw new CsvInputError('csv_preview_unavailable');
    }
    $token = bin2hex(random_bytes(32));
    $binding = hash_hmac('sha256', 'binding', $key);
    return csv_preview_locked(static function (string $directory) use ($actor, $key, $type, $rows, $count, $token, $binding, &$identity): string {
        $now = time();
        $expiry = $now + CSV_PREVIEW_SECONDS;
        $metadata = [
            'operation' => bin2hex(random_bytes(32)), 'actor' => $actor, 'type' => $type,
            'created' => $now, 'expiry' => $expiry, 'count' => $count,
            'fingerprint' => csv_fingerprint($type, $rows),
        ];
        $data = json_encode($metadata + ['rows' => $rows], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $tokenHash = hash('sha256', $token);
        $envelope = hash_hmac('sha256', $tokenHash . $data, $key) . "\n" . $data;
        $size = strlen($envelope);
        $usage = csv_preview_usage($directory, $now, $actor, $binding);
        if ($size > CSV_PREVIEW_MAX_BYTES || $usage['bytes'] + $size > CSV_PREVIEW_TOTAL_BYTES
            || $usage['global'] >= 64 || $usage['actor'] >= 10 || $usage['session'] >= 3) {
            throw new CsvInputError('csv_preview_quota');
        }
        $path = "$directory/$tokenHash.$actor.$binding.$expiry.json";
        $temporary = $directory . '/' . bin2hex(random_bytes(32)) . '.tmp';
        $mask = umask(0077);
        try {
            $file = @fopen($temporary, 'xb');
        } finally {
            umask($mask);
        }
        if ($file === false) {
            throw new CsvInputError('csv_preview_unavailable');
        }
        try {
            try {
                if (fwrite($file, $envelope) !== $size || !fflush($file)) {
                    throw new CsvInputError('csv_preview_unavailable');
                }
            } finally {
                fclose($file);
            }
            if (file_exists($path) || is_link($path) || !@rename($temporary, $path)) {
                throw new CsvInputError('csv_preview_unavailable');
            }
        } finally {
            if (csv_preview_safe_path($temporary, false)) {
                @unlink($temporary);
            }
        }
        $identity = $metadata;
        return $token;
    });
}

function csv_preview_load(mixed $token, int $actor, string $key, string $type): array
{
    if (!csv_hex_id($token)) {
        throw new CsvInputError('csv_preview_invalid');
    }
    $binding = hash_hmac('sha256', 'binding', $key);
    $tokenHash = hash('sha256', $token);
    return csv_preview_locked(static function (string $directory) use ($tokenHash, $actor, $key, $binding, $type): array {
        $now = time();
        $path = csv_preview_usage($directory, $now, $actor, $binding, $tokenHash)['path'];
        if ($path === null || !csv_preview_safe_path($path, false)) {
            throw new CsvInputError('csv_preview_invalid');
        }
        $envelope = @file_get_contents($path, false, null, 0, CSV_PREVIEW_MAX_BYTES + 1);
        if ($envelope === false || strlen($envelope) > CSV_PREVIEW_MAX_BYTES || ($envelope[64] ?? '') !== "\n") {
            throw new CsvInputError('csv_preview_invalid');
        }
        $data = substr($envelope, 65);
        if (!hash_equals(hash_hmac('sha256', $tokenHash . $data, $key), substr($envelope, 0, 64))) {
            throw new CsvInputError('csv_preview_invalid');
        }
        $preview = json_decode($data, true);
        if (!is_array($preview) || $preview['actor'] !== $actor || $preview['type'] !== $type
            || $preview['expiry'] <= time() || $preview['expiry'] !== $preview['created'] + CSV_PREVIEW_SECONDS
            || !csv_hex_id($preview['operation']) || $preview['count'] !== count($preview['rows'])
            || $preview['count'] < 1 || $preview['count'] > CSV_MAX_RECORDS
            || !hash_equals(csv_fingerprint($type, $preview['rows']), $preview['fingerprint'])) {
            throw new CsvInputError('csv_preview_invalid');
        }
        return $preview;
    });
}
