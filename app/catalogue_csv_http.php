<?php

declare(strict_types=1);

require_once __DIR__ . '/catalogue_import.php';

const CATALOGUE_CSV_OPERATIONS_MAX = 10;
const CATALOGUE_CSV_PAGE_SIZE = 8;

function catalogue_csv_directory(string $type): string
{
    return match ($type) {
        'category' => 'admin/categories/',
        'product' => 'admin/products/',
    };
}

function catalogue_csv_redirect(string $type, string $operation): never
{
    header('Location: ' . app_url(catalogue_csv_directory($type) . 'import.php?operation=' . $operation), true, 303);
    exit;
}

function catalogue_csv_check_post(array $fields): void
{
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($token) || !csrf_verify($token)) {
        reject_form_request(403, translate('csv_csrf'));
    }
    if (array_diff(array_keys($_POST), $fields) !== [] || count($_POST) !== count($fields)) {
        reject_form_request(400, translate('csv_bad_request'));
    }
}

function catalogue_csv_method(string $allow): never
{
    header('Allow: ' . $allow);
    reject_form_request(405, translate('csv_bad_request'));
}

/** Keep unresolved references even after their write authority expires. */
function catalogue_csv_prune_operations(array $operations, int $now): array
{
    return array_filter($operations, static fn (array $entry): bool =>
        in_array($entry['state'], ['uncertain', 'identity_conflict'], true) || $entry['expiry'] > $now);
}

function &catalogue_csv_operations(): array
{
    $key = csv_preview_session_key();
    $binding = hash_hmac('sha256', 'catalogue-csv-operations', $key);
    if (($_SESSION['catalogue_csv_binding'] ?? null) !== $binding) {
        // Preserve operations created by R1 in the same authenticated session.
        $legacy = hash_hmac('sha256', 'category-csv-operations', $key);
        $_SESSION['catalogue_csv_operations'] = ($_SESSION['category_csv_binding'] ?? null) === $legacy
            ? ($_SESSION['category_csv_operations'] ?? []) : [];
        $_SESSION['catalogue_csv_binding'] = $binding;
        unset($_SESSION['category_csv_binding'], $_SESSION['category_csv_operations']);
    }
    return $_SESSION['catalogue_csv_operations'];
}

function catalogue_csv_entry(array $operations, mixed $operation, int $actor, string $type): ?array
{
    $entry = csv_hex_id($operation) ? ($operations[$operation] ?? null) : null;
    return $entry !== null && $entry['actor'] === $actor && $entry['type'] === $type
        && $entry['operation'] === $operation ? $entry : null;
}

function catalogue_csv_load_preview(array $entry, int $actor, string $type): array
{
    $preview = csv_preview_load($entry['token'], $actor, csv_preview_session_key(), $type);
    if ($preview['operation'] !== $entry['operation'] || $preview['fingerprint'] !== $entry['fingerprint']
        || $preview['count'] !== $entry['count']) {
        throw new CsvInputError('csv_preview_invalid');
    }
    return $preview;
}

/** Binds preview operations to the Admin session and uses receipts to recover a saved import. */
function catalogue_csv_page(PDO $pdo, array $config, string $type, array $columns, callable $insertRows): array
{
    $actor = (int) $_SESSION['user_id'];
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method === 'POST') {
        if (array_key_exists('furnishme_locale', $_POST)) {
            catalogue_csv_check_post(['csrf_token', 'furnishme_locale']);
            if ($_FILES !== []) {
                reject_form_request(400, translate('csv_bad_request'));
            }
            handle_locale_preference();
        }
        catalogue_csv_check_post(['csrf_token', 'action', 'operation', 'preview_token']);
        if ($_POST['action'] !== 'confirm' || $_FILES !== []) {
            reject_form_request(400, translate('csv_bad_request'));
        }
        $operation = $_POST['operation'];
        $operations = &catalogue_csv_operations();
        $entry = catalogue_csv_entry($operations, $operation, $actor, $type);
        $token = $_POST['preview_token'];
        try {
            if ($entry === null || !csv_hex_id($token) || !hash_equals($entry['token'], $token)) {
                throw new CsvInputError('csv_preview_invalid');
            }
            if ($entry['state'] === 'identity_conflict') {
                catalogue_csv_redirect($type, $operation);
            }
            $preview = catalogue_csv_load_preview($entry, $actor, $type);
        } catch (CsvInputError $error) {
            reject_form_request(422, translate($error->getMessage()));
        }

        $started = $entry;
        $started['state'] = 'uncertain';
        $operations[$operation] = $started;
        // Reacquire the session lock and verify the exact entry before authorizing writes.
        unset($operations);
        try {
            app_session_persist();
        } catch (SessionUnavailable) {
            session_unavailable();
        }
        $operations = &catalogue_csv_operations();
        if (($operations[$operation] ?? null) !== $started) {
            session_unavailable();
        }
        $operations[$operation]['state'] = catalogue_import_confirm(
            $pdo, $preview, static fn (): PDO => createRuntimeDatabaseConnection($config), $insertRows,
            in_array($entry['state'], ['uncertain', 'committed', 'replayed'], true)
        );
        catalogue_csv_redirect($type, $operation);
    }
    if ($method !== 'GET') {
        catalogue_csv_method('GET, POST');
    }
    if (($_GET['download'] ?? null) === 'template') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="furnishme-' . basename(catalogue_csv_directory($type)) . '.csv"');
        header('X-Content-Type-Options: nosniff');
        echo "\xEF\xBB\xBF" . implode(',', $columns) . "\r\n";
        exit;
    }

    $invalid = $problem = $selected = $state = $preview = $token = null;
    $page = $pages = 1;
    $visible = $recent = [];
    $operations = &catalogue_csv_operations();
    $operation = $_GET['operation'] ?? null;
    $entry = catalogue_csv_entry($operations, $operation, $actor, $type);
    try {
        $recent = catalogue_import_receipts($pdo, $actor, $type);
        if ($operation !== null) {
            $receipt = csv_hex_id($operation) && ($entry !== null || !isset($operations[$operation]))
                ? (catalogue_import_receipts($pdo, $actor, $type, $operation)[0] ?? null) : null;
            [$state, $selected] = catalogue_import_result($entry, $receipt);
            if ($entry !== null && $state !== $entry['state']) {
                $operations[$operation]['state'] = $state;
            }
        }
    } catch (PDOException) {
        $problem = new CsvInputError('csv_unavailable');
        http_response_code(503);
    }
    $operations = catalogue_csv_prune_operations($operations, time());
    $recent = array_filter($recent, static fn (array $receipt): bool =>
        ($operations[$receipt['operation_id']]['state'] ?? null) !== 'identity_conflict'
        && (!isset($operations[$receipt['operation_id']])
            || catalogue_import_receipt_matches($operations[$receipt['operation_id']], $receipt)));
    $pendingOperations = array_filter($operations, static fn (array $item): bool =>
        $item['actor'] === $actor && $item['type'] === $type && $item['state'] === 'uncertain');

    if ($entry !== null && in_array($state, ['preview', 'uncertain', 'rollback'], true)) {
        $token = $entry['token'];
        try {
            $preview = catalogue_csv_load_preview($entry, $actor, $type);
        } catch (CsvInputError $error) {
            $problem = $error;
        }
        if ($state === 'preview') {
            $state = null;
        }
    }
    if ($preview !== null) {
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $pages = (int) ceil($preview['count'] / CATALOGUE_CSV_PAGE_SIZE);
        $page = min($page, $pages);
        $visible = array_slice($preview['rows'], ($page - 1) * CATALOGUE_CSV_PAGE_SIZE, CATALOGUE_CSV_PAGE_SIZE, true);
    }
    return compact('invalid', 'problem', 'selected', 'state', 'preview', 'token', 'visible', 'recent',
        'pendingOperations', 'page', 'pages');
}

function catalogue_csv_upload(PDO $pdo, string $type, array $columns, callable $validate, ?array $multipartWarning): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        catalogue_csv_method('POST');
    }
    if (in_array($multipartWarning['type'] ?? null, [E_WARNING, E_CORE_WARNING], true)
        && ($multipartWarning['line'] ?? null) === 0) {
        reject_form_request(400, translate('csv_upload_error'));
    }
    catalogue_csv_check_post(['csrf_token', 'action']);
    if ($_POST['action'] !== 'upload') {
        reject_form_request(400, translate('csv_bad_request'));
    }

    $actor = (int) $_SESSION['user_id'];
    $invalid = $problem = null;
    $records = [];
    try {
        $records = csv_parse(csv_read_upload($_FILES), $columns);
        $batch = $validate($pdo, $records);
        if ($batch['errors'] === []) {
            $operations = &catalogue_csv_operations();
            $operations = catalogue_csv_prune_operations($operations, time());
            if (count($operations) >= CATALOGUE_CSV_OPERATIONS_MAX) {
                throw new CsvInputError('csv_operation_capacity');
            }
            $identity = null;
            $token = csv_preview_save($actor, csv_preview_session_key(), $type, $batch['rows'], $identity);
            $operations[$identity['operation']] = $identity + ['token' => $token, 'state' => 'preview'];
            catalogue_csv_redirect($type, $identity['operation']);
        }
        $invalid = $batch;
        http_response_code(422);
    } catch (CsvInputError $error) {
        $problem = $error;
        http_response_code($error->getMessage() === 'csv_file_size' ? 413 : 422);
    } catch (PDOException) {
        $problem = new CsvInputError('csv_unavailable');
        http_response_code(503);
    }
    $recent = $visible = [];
    $selected = $state = $preview = $token = null;
    return compact('invalid', 'problem', 'selected', 'state', 'preview', 'token', 'visible', 'recent', 'records');
}
