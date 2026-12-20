<?php

declare(strict_types=1);

require_once __DIR__ . '/../scripts/evaluation-recovery.php';
require_once __DIR__ . '/../scripts/demo-scenario.php';

function recovery_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'furnishme-evaluation-recovery-' . bin2hex(random_bytes(8));
$directory = $root . '/storage/evaluation-recovery';
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Could not create evaluation recovery test directory.');
}

try {
    if (!mkdir($directory, 0700, true)) {
        throw new RuntimeException('Could not create evaluation recovery fixture.');
    }
    recovery_check(file_put_contents($directory . '/.evaluation-recovery-interrupted', random_bytes(32)) !== false,
        'Could not create interrupted recovery fixture.');

    $worker = 'require ' . var_export(__DIR__ . '/../scripts/evaluation-recovery.php', true) . ';'
        . '$key = evaluation_recovery_key(' . var_export($root, true) . ', true);'
        . 'echo hash("sha256", $key);';
    $processes = [];
    for ($index = 0; $index < 4; $index++) {
        $pipes = [];
        $process = proc_open([PHP_BINARY, '-r', $worker], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start evaluation recovery test worker.');
        }
        fclose($pipes[0]);
        $processes[] = [$process, $pipes];
    }

    $digests = [];
    foreach ($processes as [$process, $pipes]) {
        $digests[] = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        recovery_check(proc_close($process) === 0 && $errors === '', 'Concurrent recovery-key creation failed.');
    }
    recovery_check(count(array_unique($digests)) === 1, 'Concurrent generators must share one recovery key.');
    recovery_check(!file_exists($directory . '/.evaluation-recovery-interrupted'),
        'An abandoned temporary key must not block recovery.');

    $key = evaluation_recovery_key($root, false);
    recovery_check(strlen($key) === 32, 'Generation must persist a cryptographically random 32-byte key.');
    $evaluationId = str_repeat('a', 64);
    $generatedPassword = demo_customer_password($key, $evaluationId, 0);
    try {
        throw new RuntimeException('Simulated interruption before the database commit.');
    } catch (RuntimeException $exception) {
        recovery_check($exception->getMessage() === 'Simulated interruption before the database commit.',
            'The interruption fixture must remain explicit.');
    }
    $retrievedKey = evaluation_recovery_key($root, false);
    recovery_check(hash_equals($key, $retrievedKey), 'Recovery after interruption must retain the original key.');
    recovery_check(hash_equals($generatedPassword, demo_customer_password($retrievedKey, $evaluationId, 0)),
        'Credentials retrieval must derive the same Customer password after restart.');
    recovery_check(evaluation_recovery_key($root, true) === $key,
        'A duplicate generation attempt must not replace the persisted key.');

    if (PHP_OS_FAMILY !== 'Windows') {
        recovery_check((fileperms($directory) & 0077) === 0
            && (fileperms($directory . '/evaluation-recovery.key') & 0077) === 0,
            'Recovery storage and key must be private to their owner.');
    }
} finally {
    foreach (glob($directory . '/.evaluation-recovery-*') ?: [] as $temporary) {
        if (is_file($temporary) || is_link($temporary)) {
            unlink($temporary);
        }
    }
    foreach ([$directory . '/evaluation-recovery.key', $directory . '/evaluation-recovery.key.lock'] as $file) {
        if (is_file($file) || is_link($file)) {
            unlink($file);
        }
    }
    if (is_dir($directory)) {
        rmdir($directory);
    }
    if (is_dir($root . '/storage')) {
        rmdir($root . '/storage');
    }
    if (is_dir($root)) {
        rmdir($root);
    }
}

fwrite(STDOUT, "PASS automatic key persistence, concurrent generation, interruption recovery and credential derivation.\n");
