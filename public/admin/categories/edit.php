<?php
require __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/category_validation.php';
require_once __DIR__ . '/../../../app/catalogue_identifiers.php';

require_admin();
$adminActiveSection = 'categories';

$idValue = $_GET['id'] ?? null;
$id = is_string($idValue)
    ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if ($id === false) {
    require __DIR__ . '/../../errors/404.php';
    exit;
}

$statement = $pdo->prepare(
    'SELECT id, name_en, name_my, slug, description_en, description_my, is_active
    FROM categories
    WHERE id = :id
    LIMIT 1'
);
$statement->execute(['id' => $id]);
$category = $statement->fetch(PDO::FETCH_ASSOC);

if (!$category) {
    require __DIR__ . '/../../errors/404.php';
    exit;
}

$error_message = '';
$slug = (string) $category['slug'];
$is_active = (string) $category['is_active'];

$isCategory = true;
$catalogueText = array_intersect_key($category, array_flip(CATALOGUE_TEXT_FIELDS));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !csrf_verify($csrfToken)) {
        http_response_code(403);
        echo translate('form_invalid_security_token');
        exit;
    }

    [$catalogueText, $textErrors] = catalogue_normalize_text($_POST + array_map(static fn ($value) => $value ?? '', $catalogueText), $isCategory);
    $name = catalogue_text($catalogueText, 'name', 'en');
    $slugInput = catalogue_identifier_input($_POST, 'slug');
    $slug = $slugInput === '' ? (string) $category['slug'] : ($slugInput ?? '');
    $is_active = isset($_POST['is_active']) && is_string($_POST['is_active'])
        ? $_POST['is_active']
        : '';

    $error_message = $textErrors !== [] ? implode(' ', $textErrors) : ($slugInput === null ? translate('category_slug_text')
        : (category_validation_error($name, $slug, '', $is_active) ?? ''));
    if ($error_message === '') {
        $commitAttempted = false;
        try {
            if (!$pdo->beginTransaction()) {
                throw new RuntimeException('Category edit transaction could not start.');
            }
            $locked = $pdo->prepare('SELECT id FROM categories WHERE id = :id FOR UPDATE');
            $locked->execute(['id' => $id]);
            if ($locked->fetchColumn() === false) {
                $error_message = translate('category_deleted_concurrently');
                http_response_code(404);
            } else {
                // The unique slug index also protects concurrent edits.
                $statement = $pdo->prepare(
                    'UPDATE categories
                    SET name_en = :name_en, name_my = :name_my, slug = COALESCE(:slug, slug),
                        description_en = :description_en, description_my = :description_my, is_active = :is_active
                    WHERE id = :id'
                );
                $statement->execute([
                    ...$catalogueText, 'slug' => $slugInput === '' ? null : $slug,
                    'is_active' => (int) $is_active, 'id' => $id,
                ]);
                $commitAttempted = true;
                if (!$pdo->commit()) {
                    throw new RuntimeException('Category edit commit could not be confirmed.');
                }
                header('Location: index.php');
                exit;
            }
            if (!stock_rollback_confirmed($pdo)) {
                throw new RuntimeException('Category edit transaction could not close.');
            }
        } catch (Throwable $exception) {
            $rolledBack = stock_rollback_confirmed($pdo);
            if ($commitAttempted || !$rolledBack) {
                $error_message = translate('category_save_uncertain');
            } elseif (catalogue_duplicate_key($exception) === 'uq_categories_slug') {
                $error_message = translate('category_slug_exists');
            } else {
                $error_message = translate('category_save_failed');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_edit_category') ?> | FurnishMe</title>
    <?php require_once __DIR__ . '/../../../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(app_url('vendor/bootstrap-icons/bootstrap-icons.min.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="../../css/admin.css?v=<?= (int) filemtime(__DIR__ . '/../../css/admin.css'); ?>">
</head>
<body class="admin-body">
    <div class="admin-shell">
        <?php require __DIR__ . '/../../../components/admin_sidebar.php'; ?>

        <main class="admin-main admin-product-create admin-category-edit">
            <header class="admin-dash-header admin-orders-header">
                <div>
                    <p class="admin-eyebrow">FurnishMe <?= locale_html('ui_admin') ?></p>
                    <h1><?= locale_html('ui_edit_category') ?></h1>
                </div>
            </header>

            <section class="admin-panel admin-product-card">
                <?php if ($error_message !== ''): ?>
                    <ul class="admin-product-errors">
                        <li><?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?></li>
                    </ul>
                <?php endif; ?>

                <form class="admin-product-form" method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <?php require __DIR__ . '/../../../components/catalogue_fields.php'; ?>

                    <div class="admin-product-field">
                        <label for="is_active"><?= locale_html('ui_status') ?></label>
                        <select id="is_active" name="is_active">
                            <option value="1" <?= $is_active === '1' ? 'selected' : '' ?>><?= locale_html('ui_active') ?></option>
                            <option value="0" <?= $is_active === '0' ? 'selected' : '' ?>><?= locale_html('ui_inactive') ?></option>
                        </select>
                    </div>

                    <details class="admin-catalogue-advanced admin-product-field-wide"<?= $error_message !== '' ? ' open' : '' ?>>
                        <summary><?= locale_html('ui_advanced_settings') ?></summary>
                        <div class="admin-product-field">
                            <label for="slug"><?= locale_html('ui_url_identifier_slug') ?></label>
                            <input type="text" id="slug" name="slug" maxlength="150" value="<?= htmlspecialchars($slug ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-describedby="slug-help">
                            <p class="admin-field-help" id="slug-help"><?= locale_html('ui_leave_blank_to_keep_the_existing_identifier_changing_it') ?></p>
                        </div>
                    </details>

                    <div class="admin-product-actions admin-product-field-wide">
                        <a class="admin-btn admin-btn-secondary" href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i><?= locale_html('ui_back_to_categories') ?></a>
                        <button class="admin-btn admin-btn-primary" type="submit"><?= locale_html('ui_update_category') ?></button>
                    </div>
                </form>
            </section>
        </main>
    </div>
</body>
</html>
