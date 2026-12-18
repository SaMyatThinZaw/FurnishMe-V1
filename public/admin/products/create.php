<?php
$acceptsProductUpload = true;
require __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/product_image.php';
require_once __DIR__ . '/../../../app/product_validation.php';

require_admin();
$adminActiveSection = 'products';

$categories = $pdo->query(
    'SELECT id, ' . catalogue_text_sql('name') . ' AS name
     FROM categories
     WHERE is_active = 1
     ORDER BY name ASC, id ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$errors = [];
$categoryId = '';
$sku = '';
$slug = '';
$price = '';
$stockQuantity = '';
$imagePath = null;
$isActive = '1';
$isFeatured = '0';
$trackStock = stock_automatic_tracking_enabled($config);
$submittedStockOperation = $_POST['stock_operation'] ?? null;
$stockOperation = $trackStock
    ? (stock_operation_id_is_valid($submittedStockOperation) ? $submittedStockOperation : stock_generate_operation_id())
    : '';

$isCategory = false;
$catalogueText = array_fill_keys(CATALOGUE_TEXT_FIELDS, null);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !csrf_verify($csrfToken)) {
        http_response_code(403);
        exit(translate('form_invalid_security_token'));
    }

    $categoryId = isset($_POST['category_id']) && is_string($_POST['category_id']) ? trim($_POST['category_id']) : '';
    $sku = catalogue_identifier_input($_POST, 'sku');
    [$catalogueText, $textErrors] = catalogue_normalize_text($_POST, $isCategory);
    $name = catalogue_text($catalogueText, 'name', 'en');
    $slugName = preg_match('/[a-z0-9]/i', $catalogueText['name_en'] ?? '') === 1
        ? $catalogueText['name_en'] : ($catalogueText['name_my'] ?? $name);
    $slug = catalogue_identifier_input($_POST, 'slug');
    $price = isset($_POST['price']) && is_string($_POST['price']) ? trim($_POST['price'], " \t\r\n\v\f") : '';
    $stockQuantity = isset($_POST['stock_quantity']) && is_string($_POST['stock_quantity']) ? trim($_POST['stock_quantity']) : '';
    $isActive = isset($_POST['is_active']) && is_string($_POST['is_active']) ? $_POST['is_active'] : '';
    $isFeatured = isset($_POST['is_featured']) && is_string($_POST['is_featured']) ? $_POST['is_featured'] : '';

    $categoryIdValue = filter_var($categoryId, FILTER_VALIDATE_INT);
    if ($categoryIdValue === false || $categoryIdValue < 1) {
        $errors[] = translate('ui_please_choose_a_valid_category');
    }

    $candidateSku = $sku === '' ? catalogue_sku() : ($sku ?? '');
    $candidateSlug = $slug === '' ? catalogue_slug($slugName, 'product') : ($slug ?? '');
    $productErrors = validate_product_fields($candidateSku, $name, $candidateSlug, '', $price, $stockQuantity) + $textErrors;
    if ($sku === null) {
        $productErrors['sku'] = translate('ui_product_sku_must_be_text');
    }
    if ($slug === null) {
        $productErrors['slug'] = translate('ui_product_slug_must_be_text');
    }
    $errors = array_merge($errors, array_values($productErrors));
    $stockQuantityValue = product_stock_value($stockQuantity);
    $recordInitialStock = $trackStock && $stockQuantityValue !== null && $stockQuantityValue !== '0';
    if ($recordInitialStock && !stock_operation_id_is_valid($submittedStockOperation)) {
        $errors[] = translate('ui_review_the_initial_stock_and_submit_the_form_again');
    }

    if (!in_array($isActive, ['0', '1'], true)) {
        $errors[] = translate('ui_please_choose_a_valid_product_status');
    }

    if (!in_array($isFeatured, ['0', '1'], true)) {
        $errors[] = translate('ui_please_choose_yes_or_no_for_featured');
    }

    if ($errors === []) {
        try {
            $imagePath = store_product_image($_FILES['image'] ?? [], $config['PRODUCT_IMAGE_PHP_CLI'] ?? null);
        } catch (ProductImageRejected $exception) {
            $errors[] = translate($exception->translationKey);
        } catch (Throwable $exception) {
            $errors[] = translate('ui_the_image_could_not_be_uploaded_please_try_again');
        }

        if ($errors === []) {
            $commitAttempted = false;
            $transactionStarted = false;
            try {
                $actor = null;
                if ($recordInitialStock) {
                    stock_require_provenance($pdo);
                }
                if (!$pdo->beginTransaction()) {
                    throw new RuntimeException('Product creation transaction could not be started.');
                }
                $transactionStarted = true;
                if ($recordInitialStock) {
                    $actor = stock_lock_actor($pdo, (int) $_SESSION['user_id'], 'admin');
                }
                if (!product_category_assignable($pdo, $categoryIdValue)) {
                    $errors[] = translate('ui_please_choose_an_active_category');
                    throw new RuntimeException('Product category assignment was rejected.');
                }
                $insertStatement = $pdo->prepare(
                    'INSERT INTO products (
                        category_id,
                        sku,
                        name_en,
                        name_my,
                        slug,
                        description_en,
                        description_my,
                        price,
                        stock_quantity,
                        image_path,
                        is_active,
                        is_featured
                    )
                    VALUES (
                        :category_id,
                        :sku,
                        :name_en,
                        :name_my,
                        :slug,
                        :description_en,
                        :description_my,
                        :price,
                        :stock_quantity,
                        :image_path,
                        :is_active,
                        :is_featured
                    )'
                );
                $generated = [];
                if ($sku === '') {
                    $generated['uq_products_sku'] = ['sku', catalogue_sku(...)];
                }
                if ($slug === '') {
                    $generated['uq_products_slug'] = ['slug', static fn () => catalogue_slug($slugName, 'product')];
                }
                $inserted = catalogue_insert($insertStatement, [
                    'category_id' => $categoryIdValue,
                    'sku' => $candidateSku,
                    ...$catalogueText,
                    'slug' => $candidateSlug,
                    'price' => kyat_to_decimal(parse_price_kyat($price)),
                    'stock_quantity' => $stockQuantityValue,
                    'image_path' => $imagePath,
                    'is_active' => (int) $isActive,
                    'is_featured' => (int) $isFeatured,
                ], $generated);
                if ($actor !== null) {
                    $productId = (int) $pdo->lastInsertId();
                    stock_record_automatic_movement(
                        $pdo,
                        $actor,
                        ['id' => $productId, 'name_en' => $catalogueText['name_en'], 'name_my' => $catalogueText['name_my'], 'sku' => $inserted['sku']],
                        0,
                        (int) $stockQuantityValue,
                        'product_create',
                        stock_automatic_operation_id('product_create', (int) $actor['id'], $stockOperation)
                    );
                }
                $commitAttempted = true;
                if (!$pdo->commit()) {
                    throw new RuntimeException('Product creation commit could not be confirmed.');
                }
            } catch (Throwable $exception) {
                $rolledBack = !$transactionStarted || stock_rollback_confirmed($pdo);
                // The row may reference the upload until the write outcome can be confirmed.
                if ($commitAttempted || !$rolledBack) {
                    // Keep the attempted identifiers so another submit cannot silently allocate a new pair.
                    if ($commitAttempted) {
                        $sku = $inserted['sku'];
                        $slug = $inserted['slug'];
                    }
                    // A lost COMMIT acknowledgement may still have saved the uploaded image path.
                    $errors[] = translate('ui_the_database_did_not_confirm_whether_the_product_was_sav');
                    error_log('Product creation outcome could not be confirmed.');
                } else {
                    delete_product_image($imagePath);
                    if ($errors === []) {
                        $errors[] = product_duplicate_error($exception) ?? translate('ui_the_product_could_not_be_saved_please_try_again');
                        error_log('Product creation failed (' . get_class($exception) . ').');
                    }
                }
            }

            if ($errors === []) {
                header('Location: index.php?created=1');
                exit;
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
    <title><?= locale_html('ui_create_product') ?> | FurnishMe</title>
    <?php require_once __DIR__ . '/../../../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="../../css/admin.css?v=<?= (int) filemtime(__DIR__ . '/../../css/admin.css'); ?>">
</head>
<body class="admin-body">
    <div class="admin-shell">
        <?php require __DIR__ . '/../../../components/admin_sidebar.php'; ?>

        <main class="admin-main admin-product-create">
            <header class="admin-dash-header admin-orders-header">
                <div>
                    <p class="admin-eyebrow">FurnishMe <?= locale_html('ui_admin') ?></p>
                    <h1><?= locale_html('ui_create_product') ?></h1>
                </div>
            </header>

            <section class="admin-panel admin-product-card">
                <?php if ($errors !== []): ?>
                    <ul class="admin-product-errors">
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <form class="admin-product-form" method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <?php if ($trackStock): ?>
                        <input type="hidden" name="stock_operation" value="<?= htmlspecialchars($stockOperation, ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <div class="admin-product-field">
                        <label for="category_id"><?= locale_html('ui_category') ?></label>
                        <select id="category_id" name="category_id" required>
                            <option value=""><?= locale_html('ui_choose_a_category') ?></option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= htmlspecialchars((string) $category['id'], ENT_QUOTES, 'UTF-8') ?>"<?= $categoryId === (string) $category['id'] ? ' selected' : '' ?>><?= htmlspecialchars((string) $category['name'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php require __DIR__ . '/../../../components/catalogue_fields.php'; ?>

                    <div class="admin-product-field">
                        <label for="price"><?= locale_html('price_label', ['label' => translate('price'), 'currency' => app_locale() === 'my' ? 'ကျပ်' : 'Ks']) ?></label>
                        <input type="number" id="price" name="price" min="0" max="<?= PRODUCT_PRICE_MAX_KYAT ?>" step="1" value="<?= htmlspecialchars($price, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-product-field">
                        <label for="stock_quantity"><?= locale_html('ui_stock_quantity') ?></label>
                        <input type="number" id="stock_quantity" name="stock_quantity" min="0" step="1" value="<?= htmlspecialchars($stockQuantity, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-product-field admin-product-field-wide">
                        <label for="image"><?= locale_html('ui_product_image_optional') ?></label>
                        <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp">
                    </div>

                    <div class="admin-product-field">
                        <label for="is_active"><?= locale_html('ui_status') ?></label>
                        <select id="is_active" name="is_active" required>
                            <option value="1"<?= $isActive === '1' ? ' selected' : '' ?>><?= locale_html('ui_active') ?></option>
                            <option value="0"<?= $isActive === '0' ? ' selected' : '' ?>><?= locale_html('ui_inactive') ?></option>
                        </select>
                    </div>

                    <div class="admin-product-field">
                        <label for="is_featured"><?= locale_html('ui_featured') ?></label>
                        <select id="is_featured" name="is_featured" required>
                            <option value="1"<?= $isFeatured === '1' ? ' selected' : '' ?>><?= locale_html('ui_yes') ?></option>
                            <option value="0"<?= $isFeatured === '0' ? ' selected' : '' ?>><?= locale_html('ui_no') ?></option>
                        </select>
                    </div>

                    <details class="admin-catalogue-advanced admin-product-field-wide"<?= $errors !== [] ? ' open' : '' ?>>
                        <summary><?= locale_html('ui_advanced_settings') ?></summary>
                        <div class="admin-product-field">
                            <label for="sku"><?= locale_html('ui_product_code_sku') ?></label>
                            <input type="text" id="sku" name="sku" value="<?= htmlspecialchars($sku ?? '', ENT_QUOTES, 'UTF-8') ?>" maxlength="50" aria-describedby="sku-help">
                            <p id="sku-help" class="admin-pay-note"><?= locale_html('ui_leave_blank_to_generate_automatically') ?></p>
                        </div>
                        <div class="admin-product-field">
                            <label for="slug"><?= locale_html('ui_url_identifier_slug') ?></label>
                            <input type="text" id="slug" name="slug" value="<?= htmlspecialchars($slug ?? '', ENT_QUOTES, 'UTF-8') ?>" maxlength="200" aria-describedby="slug-help">
                            <p id="slug-help" class="admin-pay-note"><?= locale_html('ui_leave_blank_to_generate_automatically') ?></p>
                        </div>
                    </details>

                    <div class="admin-product-actions admin-product-field-wide">
                        <a class="admin-btn admin-btn-secondary" href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i><?= locale_html('ui_back_to_products') ?></a>
                        <button class="admin-btn admin-btn-primary" type="submit"><?= locale_html('ui_create_product') ?></button>
                    </div>
                </form>
            </section>
        </main>
    </div>
</body>
</html>
