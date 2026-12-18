<?php

/** Passwords travel only through a private pipe, never command arguments. */
function read_maintenance_secret(string $label): string
{
    fwrite(STDOUT, $label);
    if (!function_exists('stream_isatty') || !stream_isatty(STDIN)) {
        throw new RuntimeException('Password entry requires a private interactive terminal.');
    }
    if (PHP_OS_FAMILY === 'Windows') {
        $command = ['powershell.exe', '-NoProfile', '-Command',
            '$s = Read-Host -AsSecureString; $p = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($s); try { [Console]::Out.Write([Runtime.InteropServices.Marshal]::PtrToStringBSTR($p)) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($p) }'];
        $process = proc_open($command, [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Secure password entry is unavailable.');
        }
        $value = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($process) !== 0 || !is_string($value)) {
            throw new RuntimeException('Secure password entry failed.');
        }
        return $value;
    }
    $mode = shell_exec('stty -g');
    if (!is_string($mode) || trim($mode) === '' || !preg_match('/\A[0-9a-f:;]+\z/i', trim($mode))) {
        throw new RuntimeException('Secure terminal input is unavailable.');
    }
    try {
        exec('stty -echo', $unused, $status);
        if ($status !== 0) {
            throw new RuntimeException('Could not disable terminal echo.');
        }
        $input = fgets(STDIN);
        if ($input === false) {
            throw new RuntimeException('Could not read private terminal input.');
        }
        return rtrim($input, "\r\n");
    } finally {
        exec('stty ' . escapeshellarg(trim($mode)));
        fwrite(STDOUT, "\n");
    }
}
