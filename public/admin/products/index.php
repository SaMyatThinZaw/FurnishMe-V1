<?php
require __DIR__ . '/../../../app/bootstrap.php';

require_admin();
$adminActiveSection = 'products';

$statusOptions = ['' => 'products_status_all', 'active' => 'ui_active', 'inactive' => 'ui_inactive'];
$searchMaxLength = 100;

$selectedStatus = isset($_GET['status']) && is_string($_GET['status']) && array_key_exists($_GET['status'], $statusOptions)
    ? $_GET['status']
    : '';

$searchTerm = isset($_GET['search']) && is_string($_GET['search']) && mb_check_encoding($_GET['search'], 'UTF-8')
    ? mb_substr(trim($_GET['search']), 0, $searchMaxLength, 'UTF-8')
    : '';

$conditions = [];
$params = [];

if ($selectedStatus !== '') {
    $conditions[] = 'products.is_active = :is_active';
    $params[':is_active'] = $selectedStatus === 'active' ? 1 : 0;
}

if ($searchTerm !== '') {
    // "!" is the LIKE escape character so user-entered %, _ and ! match literally.
    $likeTerm = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $searchTerm) . '%';
    $conditions[] = "(products.name_en LIKE :search_en ESCAPE '!' OR products.name_my LIKE :search_my ESCAPE '!' OR products.sku LIKE :search_sku ESCAPE '!')";
    $params[':search_en'] = $likeTerm;
    $params[':search_my'] = $likeTerm;
    $params[':search_sku'] = $likeTerm;
}

$filtersActive = $conditions !== [];

$productStatement = $pdo->prepare(
    'SELECT
        products.id,
        products.sku,
        ' . catalogue_text_sql('products.name') . ' AS name,
        products.price,
        products.stock_quantity,
        products.image_path,
        products.is_active,
        products.is_featured,
        products.created_at,
        ' . catalogue_text_sql('categories.name') . ' AS category_name
    FROM products
    JOIN categories ON products.category_id = categories.id'
    . ($filtersActive ? ' WHERE ' . implode(' AND ', $conditions) : '')
    . ' ORDER BY products.id ASC'
);
$productStatement->execute($params);
$products = $productStatement->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_product_management') ?></title>
    <?php require_once __DIR__ . '/../../../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="../../css/admin.css?v=<?= (int) filemtime(__DIR__ . '/../../css/admin.css'); ?>">
</head>
<body class="admin-body">
    <div class="admin-shell">
        <?php require __DIR__ . '/../../../components/admin_sidebar.php'; ?>

        <main class="admin-main">
            <header class="admin-dash-header admin-orders-header admin-page-hero admin-products-hero">
                <div class="admin-page-hero-copy">
                    <p class="admin-eyebrow">FurnishMe <?= locale_html('ui_admin') ?></p>
                    <h1><?= locale_html('ui_product_management') ?></h1>
                    <div class="admin-toolbar">
                        <a class="admin-dashboard-link" href="../index.php"><?= locale_html('ui_dashboard') ?></a>
                        <a class="admin-btn admin-btn-primary" href="create.php"><?= locale_html('ui_add_new_product') ?></a>
                        <a class="admin-btn admin-btn-secondary" href="import.php"><?= locale_html('csv_import') ?></a>
                    </div>
                </div>
            </header>

            <section class="admin-panel admin-management-list admin-product-list">

                <?php if (($_GET['created'] ?? '') === '1'): ?>
                    <p class="admin-message admin-message-success"><?= locale_html('ui_product_created_successfully') ?></p>
                <?php endif; ?>
                <?php if (($_GET['updated'] ?? '') === '1'): ?>
                    <p class="admin-message admin-message-success"><?= locale_html('ui_product_updated_successfully') ?></p>
                <?php endif; ?>
                <?php if (($_GET['deleted'] ?? '') === '1'): ?>
                    <p class="admin-message admin-message-success"><?= locale_html('ui_product_deleted_successfully') ?></p>
                <?php endif; ?>
                <?php if (($_GET['delete_blocked'] ?? '') === '1'): ?>
                    <p class="admin-message admin-message-warning"><?= locale_html('ui_this_product_is_protected_by_order_or_inventory_history') ?></p>
                <?php endif; ?>
                <?php if (($_GET['delete_error'] ?? '') === 'commerce_setup'): ?>
                    <p class="admin-message admin-message-error"><?= locale_html('ui_product_deletion_was_not_attempted_because_the_commerce') ?></p>
                <?php elseif (($_GET['delete_error'] ?? '') === 'check_failed'): ?>
                    <p class="admin-message admin-message-error"><?= locale_html('ui_product_deletion_could_not_be_checked_safely_please_try') ?></p>
                <?php elseif (($_GET['delete_error'] ?? '') === 'delete_failed'): ?>
                    <p class="admin-message admin-message-error"><?= locale_html('ui_product_deletion_could_not_be_completed_the_product_and') ?></p>
                <?php elseif (($_GET['delete_error'] ?? '') === 'unconfirmed'): ?>
                    <p class="admin-message admin-message-error"><?= locale_html('ui_the_database_did_not_confirm_whether_the_product_was_del') ?></p>
                <?php endif; ?>

                <form method="get" action="index.php" class="admin-filter-form admin-product-filters" role="search">
                    <div class="admin-product-filter-field">
                        <label for="product-status"><?= locale_html('ui_status') ?></label>
                        <select id="product-status" name="status">
                            <?php foreach ($statusOptions as $statusValue => $statusLabel): ?>
                                <option value="<?= htmlspecialchars($statusValue, ENT_QUOTES, 'UTF-8') ?>"<?= $selectedStatus === $statusValue ? ' selected' : '' ?>><?= locale_html($statusLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="admin-product-filter-field admin-product-filter-search">
                        <label for="product-search"><?= locale_html('ui_search_products_3ab00231') ?></label>
                        <input type="search" id="product-search" name="search" value="<?= htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8') ?>" placeholder="<?= locale_html('ui_search_by_product_name_or_sku') ?>" maxlength="<?= $searchMaxLength ?>">
                    </div>
                    <button class="admin-btn admin-btn-primary" type="submit"><?= locale_html('search') ?></button>
                    <?php if ($filtersActive): ?>
                        <a class="admin-product-filter-clear" href="index.php"><?= locale_html('ui_clear_filters_5776503c') ?></a>
                    <?php endif; ?>
                </form>

                <p class="admin-search-help"><?= locale_html('ui_examples_sofa_desk_table_or_sku_fm_cat_sof_002') ?></p>

                <?php if ($products === []): ?>
                    <p class="admin-empty"><?= locale_html($filtersActive ? 'products_filter_empty' : 'products_list_empty') ?></p>
                <?php else: ?>
                    <div class="admin-table-wrap">
                        <table class="admin-table admin-record-table" role="table" aria-label="<?= locale_html('ui_product_management_9808cdab') ?>">
                            <thead role="rowgroup">
                                <tr role="row">
                                    <th role="columnheader" scope="col"><?= locale_html('ui_product') ?></th>
                                    <th role="columnheader" scope="col"><?= locale_html('ui_sku') ?></th>
                                    <th role="columnheader" scope="col" class="admin-col-number"><?= locale_html('ui_id') ?></th>
                                    <th role="columnheader" scope="col"><?= locale_html('ui_category') ?></th>
                                    <th role="columnheader" scope="col" class="admin-col-money"><?= locale_html('price') ?></th>
                                    <th role="columnheader" scope="col"><?= locale_html('ui_stock') ?></th>
                                    <th role="columnheader" scope="col"><?= locale_html('ui_status') ?></th>
                                    <th role="columnheader" scope="col"><?= locale_html('ui_featured') ?></th>
                                    <th role="columnheader" scope="col"><?= locale_html('ui_created_at') ?></th>
                                    <th role="columnheader" scope="col" class="admin-col-actions"><?= locale_html('ui_actions') ?></th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                <?php foreach ($products as $product): ?>
                                    <tr role="row">
                                        <th role="rowheader" scope="row" class="admin-record-title">
                                            <div class="admin-product-identity">
                                                <?php $displayImagePath = resolve_product_image_path((string) ($product['image_path'] ?? '')); ?>
                                                <?php if ($displayImagePath !== null): ?>
                                                    <img class="product-image" src="<?= htmlspecialchars('../../' . $displayImagePath, ENT_QUOTES, 'UTF-8') ?>" alt="">
                                                <?php else: ?>
                                                    <span class="admin-no-image"><?= locale_html('ui_no_image') ?></span>
                                                <?php endif; ?>
                                                <span><?= htmlspecialchars((string) $product['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                            </div>
                                        </th>
                                        <td role="cell" class="admin-col-sku"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_sku') ?></span><?= htmlspecialchars((string) $product['sku'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td role="cell" class="admin-col-number"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_id') ?></span><?= (int) $product['id'] ?></td>
                                        <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_category') ?></span><?= htmlspecialchars((string) $product['category_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td role="cell" class="admin-col-money"><span class="admin-record-label" aria-hidden="true"><?= locale_html('price') ?></span><?= htmlspecialchars(localized_kyat(decimal_to_kyat($product['price'], PRODUCT_PRICE_MAX_KYAT)), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td role="cell" class="admin-col-stock"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_stock') ?></span>
                                            <span class="admin-col-number"><?= (int) $product['stock_quantity'] ?></span>
                                            <?php if ((int) $product['is_active'] === 1 && (int) $product['stock_quantity'] === 0): ?>
                                                <span class="admin-status admin-status-out-of-stock"><?= locale_html('out_of_stock') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_status') ?></span>
                                            <span class="admin-status <?= (int) $product['is_active'] === 1 ? 'admin-status-active' : 'admin-status-inactive' ?>">
                                                <?= (int) $product['is_active'] === 1 ? locale_html('ui_active') : locale_html('ui_inactive') ?>
                                            </span>
                                        </td>
                                        <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_featured') ?></span><?php if ((int) $product['is_featured'] === 1): ?><span class="admin-status"><?= locale_html('ui_yes') ?></span><?php else: ?><?= locale_html('ui_no') ?><?php endif; ?></td>
                                        <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_created_at_775b5bf9') ?></span><?= htmlspecialchars((string) $product['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td role="cell" class="admin-record-actions admin-col-actions">
                                            <div class="admin-actions">
                                                <a class="admin-icon-btn" href="edit.php?id=<?= (int) $product['id'] ?>" aria-label="<?= locale_html('edit_named_product', ['name' => $product['name']]) ?>" title="<?= locale_html('ui_edit') ?>">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                                        <path d="M12 20h9"></path>
                                                        <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                                    </svg>
                                                    <span class="admin-record-action-text" aria-hidden="true"><?= locale_html('ui_edit') ?></span>
                                                </a>
                                                <form method="post" action="delete.php" onsubmit="return confirm('Are you sure you want to delete this product?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                                    <button type="submit" class="admin-icon-btn admin-icon-delete" aria-label="<?= locale_html('delete_named_product', ['name' => $product['name']]) ?>" title="<?= locale_html('ui_delete') ?>">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                                            <path d="M3 6h18"></path>
                                                            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path>
                                                            <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                                            <line x1="10" y1="11" x2="10" y2="17"></line>
                                                            <line x1="14" y1="11" x2="14" y2="17"></line>
                                                        </svg>
                                                        <span class="admin-record-action-text" aria-hidden="true"><?= locale_html('ui_delete') ?></span>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
    <script>
        document.getElementById('product-status').addEventListener('change', function () {
            this.form.requestSubmit();
        });
    </script>
</body>
</html>
