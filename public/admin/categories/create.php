<?php
require __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/category_validation.php';
require_once __DIR__ . '/../../../app/catalogue_identifiers.php';

require_admin();
$adminActiveSection = 'categories';

$error_message = '';
$slug = '';

$isCategory = true;
$catalogueText = array_fill_keys(CATALOGUE_TEXT_FIELDS, null);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !csrf_verify($csrfToken)) {
        http_response_code(403);
        echo translate('form_invalid_security_token');
        exit;
    }

    [$catalogueText, $textErrors] = catalogue_normalize_text($_POST, $isCategory);
    $name = catalogue_text($catalogueText, 'name', 'en');
    $slugName = preg_match('/[a-z0-9]/i', $catalogueText['name_en'] ?? '') === 1
        ? $catalogueText['name_en'] : ($catalogueText['name_my'] ?? $name);
    $slugInput = catalogue_identifier_input($_POST, 'slug');
    $slug = $slugInput ?? '';

    $candidateSlug = $slugInput === '' ? catalogue_slug($slugName, 'category') : $slug;
    $error_message = $textErrors !== [] ? implode(' ', $textErrors) : ($slugInput === null ? translate('category_slug_text')
        : (category_validation_error($name, $candidateSlug, '') ?? ''));
    if ($error_message === '') {
        try {
            $statement = $pdo->prepare(
                'INSERT INTO categories (name_en, name_my, slug, description_en, description_my) VALUES (:name_en, :name_my, :slug, :description_en, :description_my)'
            );
            $generated = $slugInput === ''
                ? ['uq_categories_slug' => ['slug', static fn () => catalogue_slug($slugName, 'category', true)]]
                : [];
            catalogue_insert($statement, [
                ...$catalogueText,
                'slug' => $candidateSlug,
            ], $generated);
            header('Location: index.php');
            exit;
        } catch (PDOException $exception) {
            $error_message = catalogue_duplicate_key($exception) === 'uq_categories_slug'
                ? translate('category_slug_exists') : translate('category_save_failed');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_create_category') ?> | FurnishMe</title>
    <?php require_once __DIR__ . '/../../../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(app_url('vendor/bootstrap-icons/bootstrap-icons.min.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="../../css/admin.css?v=<?= (int) filemtime(__DIR__ . '/../../css/admin.css'); ?>">
</head>
<body class="admin-body">
    <div class="admin-shell">
        <?php require __DIR__ . '/../../../components/admin_sidebar.php'; ?>

        <main class="admin-main admin-product-create admin-category-create">
            <header class="admin-dash-header admin-orders-header">
                <div>
                    <p class="admin-eyebrow">FurnishMe <?= locale_html('ui_admin') ?></p>
                    <h1><?= locale_html('ui_create_category') ?></h1>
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

                    <details class="admin-catalogue-advanced admin-product-field-wide"<?= $error_message !== '' ? ' open' : '' ?>>
                        <summary><?= locale_html('ui_advanced_settings') ?></summary>
                        <div class="admin-product-field">
                            <label for="slug"><?= locale_html('ui_url_identifier_slug') ?></label>
                            <input type="text" id="slug" name="slug" maxlength="150" value="<?= htmlspecialchars($slug ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-describedby="slug-help">
                            <p class="admin-field-help" id="slug-help"><?= locale_html('ui_leave_blank_to_generate_automatically') ?></p>
                        </div>
                    </details>

                    <div class="admin-product-actions admin-product-field-wide">
                        <a class="admin-btn admin-btn-secondary" href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i><?= locale_html('ui_back_to_categories') ?></a>
                        <button class="admin-btn admin-btn-primary" type="submit"><?= locale_html('ui_create_category') ?></button>
                    </div>
                </form>
            </section>
        </main>
    </div>
</body>
</html>
