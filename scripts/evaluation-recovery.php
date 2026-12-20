<?php

declare(strict_types=1);

function evaluation_recovery_key(string $root, bool $create): string
{
    $storageDirectory = $root . '/storage';
    $directory = $storageDirectory . '/evaluation-recovery';
    if (is_link($storageDirectory) || is_link($directory)) {
        throw new RuntimeException('The private evaluation recovery directory is invalid.');
    }
    if (!is_dir($directory) && $create && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create private evaluation recovery storage.');
    }
    if (!is_dir($directory) || !chmod($directory, 0700)) {
        throw new RuntimeException('Private evaluation recovery storage is unavailable.');
    }
    $publicRoot = realpath($root . '/public');
    $privateDirectory = realpath($directory);
    if ($publicRoot !== false && $privateDirectory !== false
        && str_starts_with($privateDirectory . DIRECTORY_SEPARATOR, rtrim($publicRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Evaluation recovery storage must be outside the public web root.');
    }

    $path = $directory . '/evaluation-recovery.key';
    $lockPath = $path . '.lock';
    if (is_link($lockPath)) {
        throw new RuntimeException('Private evaluation recovery storage is invalid.');
    }
    $lock = fopen($lockPath, 'c+b');
    if (!is_resource($lock)) {
        throw new RuntimeException('Private evaluation recovery storage is unavailable.');
    }

    $temporaryPath = null;
    $handle = null;
    try {
        if (!chmod($lockPath, 0600) || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Could not lock private evaluation recovery storage.');
        }
        foreach (glob($directory . '/.evaluation-recovery-*') ?: [] as $orphan) {
            if (!is_dir($orphan) && !unlink($orphan)) {
                throw new RuntimeException('Could not clear interrupted private recovery material.');
            }
        }

        if (is_link($path)) {
            throw new RuntimeException('Private evaluation recovery material is invalid.');
        }
        if (is_file($path)) {
            if (!chmod($path, 0600)) {
                throw new RuntimeException('Private evaluation recovery material is inaccessible.');
            }
            $key = file_get_contents($path);
            if (!is_string($key) || strlen($key) !== 32) {
                throw new RuntimeException('Private evaluation recovery material is incomplete or inaccessible.');
            }
            return $key;
        }
        if (file_exists($path)) {
            throw new RuntimeException('Private evaluation recovery material is invalid.');
        }
        if (!$create) {
            throw new RuntimeException('No evaluation recovery material is available for this installation.');
        }

        $key = random_bytes(32);
        $temporaryPath = tempnam($directory, '.evaluation-recovery-');
        if (!is_string($temporaryPath)) {
            throw new RuntimeException('Could not create private evaluation recovery material.');
        }
        if (realpath(dirname($temporaryPath)) !== $privateDirectory || !chmod($temporaryPath, 0600)) {
            throw new RuntimeException('Could not create private evaluation recovery material.');
        }
        $handle = fopen($temporaryPath, 'wb');
        if (!is_resource($handle) || fwrite($handle, $key) !== 32 || !fflush($handle)
            || (function_exists('fsync') && !fsync($handle))) {
            throw new RuntimeException('Could not persist private evaluation recovery material.');
        }
        fclose($handle);
        $handle = null;
        if (file_exists($path) || is_link($path) || !rename($temporaryPath, $path)) {
            throw new RuntimeException('Could not publish private evaluation recovery material.');
        }
        $temporaryPath = null;
        return $key;
    } finally {
        if (is_resource($handle)) {
            fclose($handle);
        }
        if ($temporaryPath !== null && file_exists($temporaryPath) && !unlink($temporaryPath)) {
            flock($lock, LOCK_UN);
            fclose($lock);
            throw new RuntimeException('Could not remove temporary private recovery material.');
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
