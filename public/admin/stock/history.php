<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$schemaState = admin_stock_schema_state($pdo);
$filters = [];
$hasInvalidFilters = false;
foreach (['movement_id', 'product_id', 'from', 'to'] as $field) {
    $value = $_GET[$field] ?? '';
    if ($value !== '') {
        $parsed = in_array($field, ['from', 'to'], true) ? admin_stock_date($value) : stock_id_value($value);
        if ($parsed === null) {
            $hasInvalidFilters = true;
        } else {
            $filters[$field] = $parsed;
        }
    }
}
if (isset($filters['from'], $filters['to']) && $filters['from'] > $filters['to']) {
    $hasInvalidFilters = true;
}
$requestedPage = (int) (stock_id_value($_GET['page'] ?? null) ?? 1);
$movementId = $filters['movement_id'] ?? null;
$result = null;
$products = [];

if (stock_manual_schema_ready($schemaState) && !$hasInvalidFilters) {
    try {
        $result = admin_stock_history($pdo, $filters, $requestedPage, $schemaState === 'legacy');
        if ($movementId === null) {
            $products = $pdo->query('SELECT id, ' . catalogue_text_sql('name') . ' AS name, sku FROM products ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Throwable) {
        http_response_code(503);
        $result = null;
    }
}

admin_stock_start('history');
?>
<section class="admin-panel admin-management-list stock-history">
    <?php if (!stock_automatic_tracking_enabled($config)): ?>
        <?php admin_stock_notice(translate('stock_tracking_off')); ?>
    <?php elseif ($schemaState === 'legacy'): ?>
        <?php admin_stock_notice(translate('stock_tracking_legacy')); ?>
    <?php endif; ?>
    <?php if (!stock_manual_schema_ready($schemaState)): ?>
        <?php admin_stock_schema_notice($schemaState); ?>
    <?php elseif ($hasInvalidFilters): ?>
        <?php admin_stock_notice(translate('stock_invalid_history_filters'), 'error'); ?>
        <a class="admin-panel-link" href="<?= admin_stock_h(admin_stock_url('history.php')) ?>"><?= locale_html('ui_reset_history_filters') ?></a>
    <?php elseif ($result === null): ?>
        <?php admin_stock_notice(translate('stock_history_unavailable'), 'error'); ?>
    <?php else: ?>
        <?php if ($movementId !== null): ?>
            <div class="admin-toolbar stock-history-links">
                <a class="admin-btn admin-btn-outline" href="<?= admin_stock_h(admin_stock_url('history.php')) ?>"><?= locale_html('ui_view_full_history') ?></a>
            </div>
            <?php if ($result['rows'] !== []): ?>
                <?php admin_stock_notice(translate('stock_history_quantities'), 'success'); ?>
            <?php endif; ?>
        <?php else: ?>
            <form method="get" class="admin-filter-form stock-filters">
                <div>
                    <label for="history-product"><?= locale_html('ui_product') ?></label>
                    <select id="history-product" name="product_id">
                        <option value=""><?= locale_html('ui_all_products_718622df') ?></option>
                        <?php foreach ($products as $product): ?>
                            <option value="<?= admin_stock_h($product['id']) ?>"<?= ($filters['product_id'] ?? '') === (string) $product['id'] ? ' selected' : '' ?>><?= admin_stock_h($product['name'] . ' · ' . $product['sku']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="history-from"><?= locale_html('ui_from_date') ?></label>
                    <input type="date" id="history-from" name="from" value="<?= admin_stock_h($filters['from'] ?? '') ?>">
                </div>
                <div>
                    <label for="history-to"><?= locale_html('ui_to_date') ?></label>
                    <input type="date" id="history-to" name="to" value="<?= admin_stock_h($filters['to'] ?? '') ?>">
                </div>
                <button class="admin-btn admin-btn-primary" type="submit"><?= locale_html('ui_filter_history') ?></button>
                <?php if ($filters !== []): ?>
                    <a class="admin-panel-link" href="<?= admin_stock_h(admin_stock_url('history.php')) ?>"><?= locale_html('ui_clear_filters') ?></a>
                <?php endif; ?>
            </form>
        <?php endif; ?>

        <?php if ($result['rows'] === []): ?>
            <p class="admin-empty"><?= locale_html($filters === [] ? 'stock_history_empty' : 'stock_history_no_matches') ?></p>
        <?php else: ?>
            <?php admin_stock_table_start(translate('stock_history_table')); ?>
                <thead role="rowgroup"><tr role="row">
                    <th role="columnheader" scope="col"><?= locale_html('ui_date_time') ?></th><th role="columnheader" scope="col"><?= locale_html('ui_product') ?></th><th role="columnheader" scope="col"><?= locale_html('ui_movement') ?></th>
                    <th role="columnheader" scope="col"><?= locale_html('ui_quantity_change') ?></th><th role="columnheader" scope="col"><?= locale_html('ui_before') ?></th><th role="columnheader" scope="col"><?= locale_html('ui_after') ?></th>
                    <th role="columnheader" scope="col"><?= locale_html('ui_reason') ?></th><th role="columnheader" scope="col"><?= locale_html('ui_reference') ?></th><th role="columnheader" scope="col"><?= locale_html('ui_actor') ?></th><th role="columnheader" scope="col"><?= locale_html('ui_origin') ?></th>
                </tr></thead>
                <tbody role="rowgroup">
                <?php foreach ($result['rows'] as $row): ?>
                    <?php $added = !str_starts_with((string) $row['delta'], '-'); ?>
                    <tr role="row">
                        <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_date_time') ?></span><time datetime="<?= admin_stock_h(str_replace(' ', 'T', $row['created_at'])) ?>"><?= admin_stock_h(localized_db_timestamp($row['created_at'])) ?></time></td>
                        <th role="rowheader" scope="row" class="admin-record-title"><?= admin_stock_h(catalogue_text($row, 'product_name')) ?><small><?= admin_stock_h($row['sku']) ?></small></th>
                        <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_movement') ?></span><?= locale_html($added ? 'stock_movement_in' : 'stock_movement_out') ?></td>
                        <td role="cell" class="stock-number"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_quantity_change_2283bfdc') ?></span><?= $added ? '+' : '' ?><?= admin_stock_h($row['delta']) ?></td>
                        <td role="cell" class="stock-number"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_before') ?></span><?= admin_stock_h($row['quantity_before']) ?></td>
                        <td role="cell" class="stock-number"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_after') ?></span><?= admin_stock_h($row['quantity_after']) ?></td>
                        <td role="cell" class="stock-history-text"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_reason') ?></span><?=
                            $row['origin'] !== 'manual_adjustment' && ($row['reason'] ?? null) === (STOCK_MOVEMENT_ORIGINS[$row['origin']] ?? null)
                                ? locale_html('stock_origin_' . $row['origin']) : admin_stock_h($row['reason'])
                        ?></td>
                        <td role="cell" class="stock-history-text"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_reference') ?></span><?= admin_stock_h($row['reference'] ?? '—') ?></td>
                        <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_actor') ?></span><?= admin_stock_h($row['actor_username']) ?><small><?= locale_html('stock_actor_id', ['id' => $row['actor_user_id']]) ?></small></td>
                        <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_origin') ?></span><?= locale_html('stock_origin_' . $row['origin']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php if ($result['pages'] > 1): ?>
                <nav class="admin-pagination" aria-label="<?= locale_html('ui_history_pages') ?>">
                    <span class="admin-pagination-label"><?= locale_page_position($result['page'], $result['pages']) ?></span>
                    <div class="admin-toolbar">
                        <?php if ($result['page'] > 1): ?>
                            <a class="admin-btn admin-btn-outline" href="<?= admin_stock_h(admin_stock_url('history.php', $filters + ['page' => $result['page'] - 1])) ?>"><?= locale_html('ui_previous') ?></a>
                                <?php else: ?>
                                    <span class="admin-btn admin-btn-outline" aria-disabled="true"><?= locale_html('ui_previous') ?></span>
                                <?php endif; ?>
                        <?php if ($result['page'] < $result['pages']): ?>
                            <a class="admin-btn admin-btn-outline" href="<?= admin_stock_h(admin_stock_url('history.php', $filters + ['page' => $result['page'] + 1])) ?>"><?= locale_html('ui_next') ?></a>
                                <?php else: ?>
                                    <span class="admin-btn admin-btn-outline" aria-disabled="true"><?= locale_html('ui_next') ?></span>
                                <?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php admin_stock_end(); ?>
