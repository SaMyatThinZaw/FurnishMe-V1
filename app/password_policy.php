<?php

// bcrypt accepts at most 72 password bytes; hashing rejects NUL input.
const FURNISHME_NEW_PASSWORD_MAX_BYTES = 72;

function new_password_input_error(string $password): ?string
{
    require_once __DIR__ . '/i18n.php';
    if (str_contains($password, "\0")) {
        return translate('password_unsupported_character');
    }

    if (strlen($password) > FURNISHME_NEW_PASSWORD_MAX_BYTES) {
        return translate('password_byte_limit');
    }

    if (mb_strlen($password, 'UTF-8') < 8) {
        return translate('password_min_length');
    }

    return null;
}

function new_password_hash(string $password): ?string
{
    if (new_password_input_error($password) !== null) {
        return null;
    }

    try {
        $hash = password_hash($password, PASSWORD_DEFAULT);
    } catch (Throwable $exception) {
        error_log('FurnishMe password hashing failed (' . get_class($exception) . ').');
        return null;
    }

    return is_string($hash) && $hash !== '' ? $hash : null;
}

/** Existing short passwords remain supported; reject ambiguous or oversized inputs. */
function verification_password_valid($password): bool
{
    return is_string($password) && $password !== '' && strlen($password) <= 4096 && !str_contains($password, "\0");
}
