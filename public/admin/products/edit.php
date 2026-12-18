<?php
$acceptsProductUpload = true;
require __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/product_image.php';
require_once __DIR__ . '/../../../app/product_validation.php';

require_admin();
$adminActiveSection = 'products';

$productId = isset($_GET['id']) && is_string($_GET['id'])
    ? filter_var($_GET['id'], FILTER_VALIDATE_INT)
    : false;

if ($productId === false || $productId < 1) {
    require __DIR__ . '/../../errors/404.php';
    exit;
}

$productStatement = $pdo->prepare(
    'SELECT
        id,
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
    FROM products
    WHERE id = :id
    LIMIT 1'
);
$productStatement->execute(['id' => $productId]);
$product = $productStatement->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    require __DIR__ . '/../../errors/404.php';
    exit;
}

$categories = $pdo->query(
    'SELECT id, ' . catalogue_text_sql('name') . ' AS name
     FROM categories
     WHERE is_active = 1
     ORDER BY name ASC, id ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$currentCategoryIsListed = false;
foreach ($categories as $category) {
    if ((int) $category['id'] === (int) $product['category_id']) {
        $currentCategoryIsListed = true;
        break;
    }
}

if (!$currentCategoryIsListed) {
    $currentCategoryStatement = $pdo->prepare(
        'SELECT id, ' . catalogue_text_sql('name') . ' AS name
         FROM categories
         WHERE id = :id
         LIMIT 1'
    );
    $currentCategoryStatement->execute(['id' => (int) $product['category_id']]);
    $currentCategory = $currentCategoryStatement->fetch(PDO::FETCH_ASSOC);
    if ($currentCategory) {
        $currentCategory['name'] .= ' (inactive)';
        $categories[] = $currentCategory;
    }
}

$errors = [];
$categoryId = (string) $product['category_id'];
$sku = (string) $product['sku'];
$slug = (string) $product['slug'];
$price = (string) decimal_to_kyat($product['price'], PRODUCT_PRICE_MAX_KYAT);
$stockQuantity = (string) $product['stock_quantity'];
$originalStockQuantity = (string) $product['stock_quantity'];
$stockBaselineDisplay = $originalStockQuantity;
$imagePath = (string) ($product['image_path'] ?? '');
$previewImage = resolve_product_image_path($imagePath);
$isActive = (string) $product['is_active'];
$isFeatured = (string) $product['is_featured'];
$trackStock = stock_automatic_tracking_enabled($config);
$submittedStockOperation = $_POST['stock_operation'] ?? null;
$stockOperation = $trackStock
    ? (stock_operation_id_is_valid($submittedStockOperation) ? $submittedStockOperation : stock_generate_operation_id())
    : '';

$isCategory = false;
$catalogueText = array_intersect_key($product, array_flip(CATALOGUE_TEXT_FIELDS));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !csrf_verify($csrfToken)) {
        http_response_code(403);
        exit;
    }

    $categoryId = isset($_POST['category_id']) && is_string($_POST['category_id']) ? trim($_POST['category_id']) : '';
    $skuInput = catalogue_identifier_input($_POST, 'sku');
    $sku = $skuInput === '' ? (string) $product['sku'] : ($skuInput ?? '');
    [$catalogueText, $textErrors] = catalogue_normalize_text($_POST + array_map(static fn ($value) => $value ?? '', $catalogueText), $isCategory);
    $name = catalogue_text($catalogueText, 'name', 'en');
    $slugInput = catalogue_identifier_input($_POST, 'slug');
    $slug = $slugInput === '' ? (string) $product['slug'] : ($slugInput ?? '');
    $price = isset($_POST['price']) && is_string($_POST['price']) ? trim($_POST['price'], " \t\r\n\v\f") : '';
    $stockQuantity = isset($_POST['stock_quantity']) && is_string($_POST['stock_quantity']) ? trim($_POST['stock_quantity']) : '';
    $stockBaseline = isset($_POST['stock_quantity_original']) && is_string($_POST['stock_quantity_original']) ? trim($_POST['stock_quantity_original']) : '';
    $stockBaselineDisplay = isset($_POST['stock_quantity_original']) && is_string($_POST['stock_quantity_original'])
        ? $_POST['stock_quantity_original']
        : $stockBaselineDisplay;
    $isActive = isset($_POST['is_active']) && is_string($_POST['is_active']) ? $_POST['is_active'] : '';
    $isFeatured = isset($_POST['is_featured']) && is_string($_POST['is_featured']) ? $_POST['is_featured'] : '';

    $categoryIdValue = filter_var($categoryId, FILTER_VALIDATE_INT);
    if ($categoryIdValue === false || $categoryIdValue < 1) {
        $errors[] = translate('ui_please_choose_a_valid_category');
    }

    $productErrors = validate_product_fields($sku, $name, $slug, '', $price, $stockQuantity) + $textErrors;
    if ($skuInput === null) {
        $productErrors['sku'] = translate('ui_product_sku_must_be_text');
    }
    if ($slugInput === null) {
        $productErrors['slug'] = translate('ui_product_slug_must_be_text');
    }
    $errors = array_merge($errors, array_values($productErrors));
    $stockQuantityValue = product_stock_value($stockQuantity);

    $stockBaselineValue = product_stock_value($stockBaseline);
    if ($stockBaselineValue === null) {
        $errors[] = translate('product_invalid_stock_baseline');
    }
    $stockWasIntentionallyEdited = $stockQuantityValue !== $stockBaselineValue;
    $recordStockEdit = $trackStock && $stockWasIntentionallyEdited;
    if ($recordStockEdit && !stock_operation_id_is_valid($submittedStockOperation)) {
        $errors[] = translate('ui_review_the_stock_quantity_and_submit_the_form_again');
    }

    if (!in_array($isActive, ['0', '1'], true)) {
        $errors[] = translate('ui_please_choose_a_valid_product_status');
    }

    if (!in_array($isFeatured, ['0', '1'], true)) {
        $errors[] = translate('ui_please_choose_yes_or_no_for_featured');
    }

    if ($skuInput !== '' && !isset($productErrors['sku'])) {
        $skuStatement = $pdo->prepare(
            'SELECT id
             FROM products
             WHERE sku = :sku
             AND id != :id
             LIMIT 1'
        );
        $skuStatement->execute(['sku' => $skuInput === '' ? null : $sku, 'id' => $productId]);
        if ($skuStatement->fetch(PDO::FETCH_ASSOC)) {
            $errors[] = translate('ui_product_sku_already_exists');
        }
    }

    if ($slugInput !== '' && !isset($productErrors['slug'])) {
        $slugStatement = $pdo->prepare(
            'SELECT id
             FROM products
             WHERE slug = :slug
             AND id != :id
             LIMIT 1'
        );
        $slugStatement->execute(['slug' => $slugInput === '' ? null : $slug, 'id' => $productId]);
        if ($slugStatement->fetch(PDO::FETCH_ASSOC)) {
            $errors[] = translate('ui_product_slug_already_exists');
        }
    }

    if ($errors === []) {
        $newImagePath = null;
        try {
            $newImagePath = store_product_image($_FILES['image'] ?? [], $config['PRODUCT_IMAGE_PHP_CLI'] ?? null);
        } catch (ProductImageRejected $exception) {
            $errors[] = translate($exception->translationKey);
        } catch (Throwable $exception) {
            $errors[] = translate('ui_the_image_could_not_be_uploaded_please_try_again');
        }

        if ($errors === []) {
            $replacedImagePath = null;
            $commitAttempted = false;
            $committed = false;
            $transactionStarted = false;
            $rolledBack = false;
            try {
                if ($recordStockEdit) {
                    stock_require_provenance($pdo);
                }
                if (!$pdo->beginTransaction()) {
                    throw new RuntimeException('Product update transaction could not be started.');
                }
                $transactionStarted = true;
                $actor = $recordStockEdit ? stock_lock_actor($pdo, (int) $_SESSION['user_id'], 'admin') : null;

                $currentStatement = $pdo->prepare(
                    'SELECT stock_quantity, image_path, category_id, sku
                     FROM products
                     WHERE id = :id
                     LIMIT 1
                     FOR UPDATE'
                );
                $currentStatement->execute(['id' => $productId]);
                $currentProduct = $currentStatement->fetch(PDO::FETCH_ASSOC);
                if ($currentProduct === false) {
                    $errors[] = translate('ui_this_product_was_deleted_by_another_administrator_your_c');
                } elseif ($stockWasIntentionallyEdited && (string) $currentProduct['stock_quantity'] !== $stockBaselineValue) {
                    $errors[] = translate('ui_stock_changed_after_this_form_was_opened_review_the_curr');
                } elseif (!product_category_assignable($pdo, $categoryIdValue, (int) $currentProduct['category_id'])) {
                    $errors[] = translate('ui_please_choose_an_active_category_or_keep_the_current_cat');
                } else {
                    $updateFields = [
                        'category_id = :category_id',
                        'sku = COALESCE(:sku, sku)',
                        'name_en = :name_en',
                        'name_my = :name_my',
                        'slug = COALESCE(:slug, slug)',
                        'description_en = :description_en',
                        'description_my = :description_my',
                        'price = :price',
                        'is_active = :is_active',
                        'is_featured = :is_featured',
                    ];
                    $updateBindings = [
                        'category_id' => $categoryIdValue,
                        'sku' => $skuInput === '' ? null : $sku,
                        ...$catalogueText,
                        'slug' => $slugInput === '' ? null : $slug,
                        'price' => kyat_to_decimal(parse_price_kyat($price)),
                        'is_active' => (int) $isActive,
                        'is_featured' => (int) $isFeatured,
                        'id' => $productId,
                    ];

                    if ($newImagePath !== null) {
                        $replacedImagePath = is_string($currentProduct['image_path']) ? $currentProduct['image_path'] : null;
                        $updateFields[] = 'image_path = :image_path';
                        $updateBindings['image_path'] = $newImagePath;
                    }

                    if ($stockWasIntentionallyEdited) {
                        $updateFields[] = 'stock_quantity = :stock_quantity';
                        $updateBindings['stock_quantity'] = $stockQuantityValue;
                    }

                    // The locked row proves the product exists, so zero affected rows is a valid no-op.
                    $query = 'UPDATE products SET ' . implode(', ', $updateFields) . ' WHERE id = :id';
                    $updateStatement = $pdo->prepare($query);
                    $updateStatement->execute($updateBindings);
                    if ($actor !== null) {
                        stock_record_automatic_movement(
                            $pdo,
                            $actor,
                            ['id' => $productId, 'name_en' => $catalogueText['name_en'], 'name_my' => $catalogueText['name_my'], 'sku' => $skuInput === '' ? $currentProduct['sku'] : $sku],
                            (int) $currentProduct['stock_quantity'],
                            (int) $stockQuantityValue,
                            'admin_stock_edit',
                            stock_automatic_operation_id('admin_stock_edit', $productId, $stockOperation)
                        );
                    }
                }

                if ($errors === []) {
                    $commitAttempted = true;
                    if (!$pdo->commit()) {
                        throw new RuntimeException('Product update commit could not be confirmed.');
                    }
                    $committed = true;
                } else {
                    $rolledBack = stock_rollback_confirmed($pdo);
                    if (!$rolledBack) {
                        throw new RuntimeException('Product update rollback could not be confirmed.');
                    }
                }
            } catch (Throwable $exception) {
                error_log('Product update failed (' . get_class($exception) . ').');
                $rolledBack = !$transactionStarted || stock_rollback_confirmed($pdo);
                if ($commitAttempted || !$rolledBack) {
                    $errors[] = translate('ui_the_database_did_not_confirm_whether_this_update_was_sav');
                } else {
                    $errors[] = product_duplicate_error($exception) ?? ($stockWasIntentionallyEdited
                        ? translate('ui_the_product_could_not_be_safely_updated_please_review_th')
                        : translate('ui_the_product_could_not_be_updated_please_try_again'));
                }
            }

            // An uncertain update can reference either image. Cleanup requires a confirmed write outcome.
            if ($newImagePath !== null && !$committed) {
                if ($commitAttempted || !$rolledBack) {
                    // A lost COMMIT acknowledgement may still have saved this path; keep the file.
                    error_log('Product update commit unconfirmed; kept new upload ' . $newImagePath . ' for product ' . $productId);
                } else {
                    delete_product_image($newImagePath);
                }
            }

            if ($committed) {
                if ($newImagePath !== null && $replacedImagePath !== null && $replacedImagePath !== $newImagePath) {
                    delete_unreferenced_product_image($pdo, $replacedImagePath);
                }

                header('Location: index.php?updated=1');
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
    <title><?= locale_html('ui_edit_product') ?> | FurnishMe</title>
    <?php require_once __DIR__ . '/../../../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(app_url('vendor/bootstrap-icons/bootstrap-icons.min.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="../../css/admin.css?v=<?= (int) filemtime(__DIR__ . '/../../css/admin.css'); ?>">
</head>
<body class="admin-body">
    <div class="admin-shell">
        <?php require __DIR__ . '/../../../components/admin_sidebar.php'; ?>

        <main class="admin-main admin-product-edit">
            <header class="admin-dash-header admin-orders-header">
                <div>
                    <p class="admin-eyebrow">FurnishMe <?= locale_html('ui_admin') ?></p>
                    <h1><?= locale_html('ui_edit_product') ?></h1>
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

                    <input type="hidden" name="stock_quantity_original" value="<?= htmlspecialchars($stockBaselineDisplay, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="admin-product-field">
                        <label for="stock_quantity"><?= locale_html('ui_stock_quantity') ?></label>
                        <?php if ($originalStockQuantity !== product_stock_value($stockQuantity)): ?>
                            <p class="admin-product-stock-warning">Current stock in database: <?= htmlspecialchars($originalStockQuantity, ENT_QUOTES, 'UTF-8') ?>. Review before saving a replacement quantity.</p>
                        <?php endif; ?>
                        <input type="number" id="stock_quantity" name="stock_quantity" min="0" step="1" value="<?= htmlspecialchars($stockQuantity, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="admin-product-field admin-product-field-wide admin-product-image-field">
                        <div class="admin-product-current-image">
                            <p class="admin-product-image-label"><?= locale_html('ui_current_image') ?></p>
                            <?php if ($previewImage !== null): ?>
                                <img src="<?= htmlspecialchars(app_url($previewImage), ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars(catalogue_text($catalogueText), ENT_QUOTES, 'UTF-8') ?>">
                            <?php else: ?>
                                <span class="admin-product-image-empty"><?= locale_html('ui_no_image') ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="admin-product-image-upload">
                            <label for="image"><?= locale_html('ui_replace_image_optional') ?></label>
                            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp">
                            <?php if ($imagePath !== ''): ?>
                                <p class="admin-product-image-help"><?= locale_html('ui_leave_empty_to_keep_the_current_image') ?></p>
                            <?php endif; ?>
                        </div>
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
                            <p id="sku-help" class="admin-pay-note"><?= locale_html('ui_leave_blank_to_keep_the_existing_identifier') ?></p>
                        </div>
                        <div class="admin-product-field">
                            <label for="slug"><?= locale_html('ui_url_identifier_slug') ?></label>
                            <input type="text" id="slug" name="slug" value="<?= htmlspecialchars($slug ?? '', ENT_QUOTES, 'UTF-8') ?>" maxlength="200" aria-describedby="slug-help">
                            <p id="slug-help" class="admin-pay-note"><?= locale_html('ui_leave_blank_to_keep_the_existing_identifier_changing_it_0f2aaedf') ?></p>
                        </div>
                    </details>

                    <div class="admin-product-actions admin-product-field-wide">
                        <a class="admin-btn admin-btn-secondary" href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i><?= locale_html('ui_back_to_products') ?></a>
                        <button class="admin-btn admin-btn-primary" type="submit"><?= locale_html('ui_update_product') ?></button>
                    </div>
                </form>
            </section>
        </main>
    </div>
</body>
</html>
