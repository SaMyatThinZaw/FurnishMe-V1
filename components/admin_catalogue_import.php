<?php
extract($view, EXTR_SKIP);
$directory = catalogue_csv_directory($type);
$adminActiveSection = basename($directory);
$importUrl = app_url($directory . 'import.php');
$localeSwitchAction = isset($records) ? $importUrl : null;
$entityKey = static fn (string $key): string => ($type === 'product' ? 'csv_product_' : 'csv_') . $key;
$escape = static fn (?string $value): string => htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$rowsToShow = $invalid !== null ? array_slice($invalid['rows'], 0, CATALOGUE_CSV_PAGE_SIZE, true) : $visible;
$displayColumns = $type === 'product'
    ? [...array_diff($columns, CATALOGUE_TEXT_FIELDS, $invalid === null ? ['currency'] : []), ...CATALOGUE_TEXT_FIELDS]
    : $columns;
$operation = $selected['operation_id'] ?? ($_GET['operation'] ?? null);
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= locale_html($entityKey('title')) ?> | FurnishMe</title>
    <?php require __DIR__ . '/favicon.php'; ?>
    <link rel="stylesheet" href="<?= $escape(shared_stylesheet_url()) ?>">
    <link rel="stylesheet" href="<?= $escape(app_url('css/admin.css?v=' . filemtime(__DIR__ . '/../public/css/admin.css'))) ?>">
</head>
<body class="admin-body">
<div class="admin-shell">
    <?php require __DIR__ . '/admin_sidebar.php'; ?>
    <main class="admin-main admin-csv<?= $type === 'product' ? ' admin-csv-product' : '' ?>">
        <header class="admin-dash-header admin-orders-header admin-page-hero admin-<?= $escape($adminActiveSection) ?>-hero">
            <div class="admin-page-hero-copy">
                <h1><?= locale_html($entityKey('title')) ?></h1>
                <a class="admin-dashboard-link" href="<?= $escape(app_url($directory . 'index.php')) ?>"><?= locale_html($entityKey('back')) ?></a>
            </div>
        </header>

        <?php if ($problem !== null): ?>
            <p class="admin-message admin-message-error" role="alert">
                <?php if ($problem->physicalLine > 0): ?>
                    <?= locale_html('csv_location', ['record' => $problem->record, 'line' => $problem->physicalLine]) ?>
                <?php endif; ?>
                <?= locale_html($problem->getMessage(), ['fields' => count($columns)]) ?>
            </p>
        <?php endif; ?>

        <?php if ($state !== null): ?>
            <section class="admin-panel admin-csv-section" aria-labelledby="csv-result">
                <h2 id="csv-result"><?= locale_html('csv_result') ?></h2>
                <p role="status"><?= locale_html(in_array($state, ['committed', 'replayed', 'conflict'], true)
                    ? $entityKey('state_' . $state) : 'csv_state_' . $state, ['count' => $selected['committed_count'] ?? 0]) ?></p>
                <?php if ($state === 'uncertain' && csv_hex_id($operation)): ?>
                    <a class="admin-btn admin-btn-secondary" href="<?= $escape($importUrl . '?operation=' . $operation) ?>"><?= locale_html('csv_check') ?></a>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php foreach ($pendingOperations ?? [] as $pending): ?>
            <?php if ($pending['operation'] === $operation) { continue; } ?>
            <p class="admin-message">
                <?= locale_html('csv_state_uncertain') ?>
                <a href="<?= $escape($importUrl . '?operation=' . $pending['operation']) ?>"><?= locale_html('csv_check') ?>
                    (<?= $escape(substr($pending['operation'], 0, 12)) ?>)</a>
            </p>
        <?php endforeach; ?>

        <?php if ($preview !== null || $invalid !== null): ?>
            <section class="admin-panel admin-csv-section" aria-labelledby="csv-preview">
                <h2 id="csv-preview"><?= locale_html($entityKey('preview')) ?></h2>
                <?php if ($invalid !== null): ?>
                    <p role="alert"><?= locale_html('csv_invalid_batch', [
                        'total' => count($invalid['rows']), 'invalid' => count($invalid['errors']),
                        'valid' => count($invalid['rows']) - count($invalid['errors']),
                    ]) ?></p>
                    <ol class="admin-csv-errors">
                        <?php foreach (array_slice($invalid['errors'], 0, 30, true) as $index => $errors): ?>
                            <li><?= locale_html('csv_location', ['record' => $records[$index]['record'], 'line' => $records[$index]['line']]) ?>
                                <?= implode(' ', array_map('locale_html', $errors)) ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <?php if (count($invalid['errors']) > 30): ?><p><?= locale_html('csv_error_limit') ?></p><?php endif; ?>
                    <?php if (count($invalid['rows']) > CATALOGUE_CSV_PAGE_SIZE): ?><p><?= locale_html('csv_excerpt_limit') ?></p><?php endif; ?>
                <?php else: ?>
                    <p><?= locale_html('csv_valid_batch', ['total' => $preview['count']]) ?></p>
                    <?php if ($pages > 1):
                        $pageUrl = $importUrl . '?operation=' . $operation;
                        ?>
                        <nav class="admin-csv-pagination" aria-label="<?= locale_html($entityKey('preview')) ?>">
                            <?php if ($page > 1): ?><a href="<?= $escape($pageUrl . '&page=' . ($page - 1)) ?>"><?= locale_html('csv_previous') ?></a><?php else: ?><span aria-disabled="true"><?= locale_html('csv_previous') ?></span><?php endif; ?>
                            <span><?= locale_page_position($page, $pages) ?></span>
                            <?php if ($page < $pages): ?><a href="<?= $escape($pageUrl . '&page=' . ($page + 1)) ?>"><?= locale_html('csv_next') ?></a><?php else: ?><span aria-disabled="true"><?= locale_html('csv_next') ?></span><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
                <ol class="admin-csv-rows" start="<?= (int) array_key_first($rowsToShow) + 1 ?>">
                    <?php foreach ($rowsToShow as $row): ?>
                        <li class="admin-csv-row">
                            <dl>
                                <?php foreach ($displayColumns as $field): ?>
                                    <div<?= str_starts_with($field, 'description_') ? ' class="admin-csv-description"' : '' ?>>
                                        <dt><?= locale_html('csv_col_' . $field) ?></dt>
                                        <dd<?php if (str_ends_with($field, '_my')): ?> lang="my"<?php elseif (str_ends_with($field, '_en')): ?> lang="en"<?php endif; ?>><?php
                                            $value = $row[$field];
                                            if ($invalid !== null && is_string($value) && preg_match('/\A.{240}(?=.)/us', $value, $excerpt) === 1) {
                                                $value = $excerpt[0] . '…';
                                            }
                                            if ($type === 'product' && $field === 'slug' && $value === '') {
                                                echo locale_html('csv_product_slug_auto');
                                            } elseif (is_int($value) && $field === 'price' && $row['currency'] === BUSINESS_CURRENCY) {
                                                echo $escape(format_kyat($value, 'MMK'));
                                            } elseif (is_int($value) && in_array($field, ['is_active', 'is_featured'], true)) {
                                                echo locale_html($value === 1 ? 'csv_product_yes' : 'csv_product_no');
                                            } else {
                                                echo $value === null ? locale_html('csv_blank') : $escape((string) $value);
                                            }
                                        ?></dd>
                                    </div>
                                <?php endforeach; ?>
                            </dl>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <?php if ($preview !== null): ?>
                    <form method="post" action="<?= $escape($importUrl) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="confirm">
                        <input type="hidden" name="operation" value="<?= $escape($operation) ?>">
                        <input type="hidden" name="preview_token" value="<?= $escape($token) ?>">
                        <p><?= locale_html('csv_confirm_note') ?></p>
                        <button class="admin-btn admin-btn-primary" type="submit"><?= locale_html($state === null ? $entityKey('confirm') : 'csv_retry') ?></button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($state !== 'uncertain'): ?>
            <section class="admin-panel admin-csv-section" aria-labelledby="csv-upload">
                <h2 id="csv-upload"><?= locale_html($entityKey('upload')) ?></h2>
                <p id="csv-guidance"><?= locale_html($entityKey('guidance')) ?></p>
                <p><a href="<?= $escape($importUrl . '?download=template') ?>"><?= locale_html($entityKey('template')) ?></a></p>
                <form method="post" enctype="multipart/form-data" action="<?= $escape(app_url($directory . 'import-upload.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload">
                    <label for="catalogue-csv-file"><?= locale_html($entityKey('choose')) ?></label>
                    <input type="file" name="csv" id="catalogue-csv-file" accept=".csv,text/csv" required aria-describedby="csv-guidance">
                    <button type="submit" class="admin-btn admin-btn-primary"><?= locale_html('csv_review') ?></button>
                </form>
            </section>
        <?php endif; ?>

        <?php if ($recent !== []): ?>
            <section class="admin-panel admin-csv-section" aria-labelledby="csv-recent">
                <h2 id="csv-recent"><?= locale_html('csv_recent') ?></h2>
                <ul>
                    <?php foreach ($recent as $receipt): ?>
                        <li><a href="<?= $escape($importUrl . '?operation=' . $receipt['operation_id']) ?>"><?= locale_html($entityKey('receipt'), [
                            'time' => $receipt['committed_at_utc'], 'count' => $receipt['committed_count'],
                            'reference' => substr($receipt['operation_id'], 0, 12),
                        ]) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
