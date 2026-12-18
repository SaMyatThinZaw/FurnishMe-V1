<?php

declare(strict_types=1);

const CATALOGUE_IDENTIFIER_ATTEMPTS = 5;

/** Missing/blank is optional. Null here represents a malformed submitted value. */
function catalogue_identifier_input(array $input, string $field): ?string
{
    if (!array_key_exists($field, $input)) {
        return '';
    }
    return is_string($input[$field]) ? trim($input[$field]) : null;
}

function catalogue_sku(): string
{
    return 'FM-' . strtoupper(bin2hex(random_bytes(6)));
}

function catalogue_slug(string $name, string $kind, bool $suffix = false): string
{
    $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    $maximum = $kind === 'product' ? 200 : 150;
    if (!$suffix && $kind === 'category' && $base !== '') {
        return rtrim(substr($base, 0, $maximum), '-');
    }
    $prefix = $base === '' ? $kind : rtrim(substr($base, 0, $maximum - 13), '-');
    return $prefix . '-' . bin2hex(random_bytes(6));
}

function catalogue_duplicate_key(Throwable $error): ?string
{
    if (!$error instanceof PDOException || (int) ($error->errorInfo[1] ?? 0) !== 1062) {
        return null;
    }
    return preg_match("/ for key ['`](?:[a-zA-Z0-9_]+\\.)?([a-zA-Z0-9_]+)['`]\\z/", (string) ($error->errorInfo[2] ?? ''), $parts)
        ? $parts[1] : null;
}

/** Retry only the INSERT statement. Its duplicate-key failure leaves the caller's transaction intact. */
function catalogue_insert(PDOStatement $insert, array $params, array $generated): array
{
    for ($attempt = 1; ; ++$attempt) {
        try {
            $insert->execute($params);
            return $params;
        } catch (PDOException $error) {
            $key = catalogue_duplicate_key($error);
            if ($attempt >= CATALOGUE_IDENTIFIER_ATTEMPTS || $key === null || !isset($generated[$key])) {
                throw $error;
            }
            [$field, $next] = $generated[$key];
            $params[$field] = $next();
        }
    }
}
