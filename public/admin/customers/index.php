<?php

declare(strict_types=1);

require __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/admin_customers.php';

header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
require_admin();

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

$adminActiveSection = 'customers';
$status = $_GET['status'] ?? 'all';
if (!is_string($status) || !isset(ADMIN_CUSTOMER_STATUSES[$status])) {
    $status = 'all';
}
$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
if (strlen($search) > 760 || preg_match('/\A[^\p{Cc}]{0,190}\z/u', $search) !== 1) {
    $search = '';
}
$page = normalize_session_account_id($_GET['page'] ?? null) ?? 1;

try {
    $result = admin_customer_page($pdo, $search, $status, $page);
} catch (PDOException $exception) {
    error_log('Admin Customers query failed (SQLSTATE ' . $exception->getCode() . ').');
    http_response_code(503);
    $result = null;
}

$h = static fn (string|int $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$directoryUrl = app_url('admin/customers/index.php');
$pageUrl = static function (int $target) use ($directoryUrl, $status, $search): string {
    $parameters = ['page' => $target];
    if ($status !== 'all') {
        $parameters['status'] = $status;
    }
    if ($search !== '') {
        $parameters['search'] = $search;
    }

    return $directoryUrl . '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
};
?>
<!DOCTYPE html>
<html lang="<?= app_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= locale_html('ui_customers') ?> | FurnishMe</title>
    <?php require __DIR__ . '/../../../components/favicon.php'; ?>
    <link rel="stylesheet" href="<?= $h(shared_stylesheet_url()) ?>">
    <link rel="stylesheet" href="<?= $h(app_url('css/admin.css')) ?>?v=<?= (int) filemtime(__DIR__ . '/../../css/admin.css') ?>">
    <script data-locale-messages="<?= locale_script_messages(['ui_loading_customers', 'ui_customer_results_updated', 'ui_customer_results_could_not_be_loaded_try_again', 'ui_customer_results_could_not_be_loaded_change_a_filter_or']) ?>" src="<?= $h(app_url('js/admin-customers.js')) ?>?v=<?= (int) filemtime(__DIR__ . '/../../js/admin-customers.js') ?>" defer></script>
</head>
<body class="admin-body">
    <div class="admin-shell">
        <?php require __DIR__ . '/../../../components/admin_sidebar.php'; ?>
        <main class="admin-main admin-customers">
            <header class="admin-dash-header admin-orders-header admin-page-hero">
                <div class="admin-page-hero-copy">
                    <h1><?= locale_html('ui_customers') ?></h1>
                    <a class="admin-dashboard-link" href="<?= $h(app_url('admin/index.php')) ?>"><?= locale_html('ui_dashboard') ?></a>
                </div>
            </header>
            <section class="admin-panel" aria-label="<?= locale_html('ui_customer_directory') ?>">
                <form method="get" class="admin-filter-form" action="<?= $h($directoryUrl) ?>">
                    <div class="admin-customer-search">
                        <label for="search"><?= locale_html('ui_search_customers') ?></label>
                        <input id="search" type="search" name="search" value="<?= $h($search) ?>" maxlength="190" placeholder="<?= locale_html('ui_username_email_or_id') ?>">
                    </div>
                    <div>
                        <label for="status"><?= locale_html('ui_account_status_f4d5f36f') ?></label>
                        <select id="status" name="status">
                            <?php foreach (array_keys(ADMIN_CUSTOMER_STATUSES) as $value): ?>
                                <option value="<?= $h($value) ?>"<?= $status === $value ? ' selected' : '' ?>><?= locale_html('ui_' . $value) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="admin-btn admin-btn-secondary" type="submit" data-customer-submit><?= locale_html('search') ?></button>
                    <a class="admin-btn admin-btn-outline" href="<?= $h($directoryUrl) ?>" data-customer-clear<?= $search === '' && $status === 'all' ? ' hidden' : '' ?>><?= locale_html('ui_clear_filters') ?></a>
                </form>

                <p class="sr-only" role="status" aria-live="polite" data-customer-feedback></p>
                <div data-customer-results>
                <?php if ($result === null): ?>
                    <p class="admin-message admin-message-warning" role="alert"><?= locale_html('ui_the_customer_directory_is_temporarily_unavailable_please') ?></p>
                <?php else: ?>
                    <p class="admin-customer-count"><?= locale_html($result['total'] === 1 ? 'customers_matching_one' : 'customers_matching_many', ['count' => number_format($result['total'])]) ?></p>
                    <?php if ($result['customers'] === []): ?>
                        <p class="admin-empty"><?= locale_html($search === '' && $status === 'all' ? 'customers_empty' : 'customers_no_matches') ?></p>
                    <?php else: ?>
                        <div class="admin-table-wrap">
                            <table class="admin-table admin-record-table" role="table" aria-label="<?= locale_html('ui_registered_customers') ?>">
                                <thead role="rowgroup">
                                    <tr role="row">
                                        <th scope="col" role="columnheader" class="admin-col-number"><?= locale_html('ui_customer_id') ?></th>
                                        <th scope="col" role="columnheader"><?= locale_html('ui_username') ?></th>
                                        <th scope="col" role="columnheader"><?= locale_html('ui_email') ?></th>
                                        <th scope="col" role="columnheader"><?= locale_html('ui_registered') ?></th>
                                        <th scope="col" role="columnheader"><?= locale_html('ui_account_status_f4d5f36f') ?></th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup">
                                    <?php foreach ($result['customers'] as $customer): ?>
                                        <?php $active = in_array($customer['is_active'], [1, '1'], true); ?>
                                        <tr role="row">
                                            <td role="cell" class="admin-col-number"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_customer_id') ?></span><?= $h($customer['id']) ?></td>
                                            <th scope="row" role="rowheader"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_username') ?></span><?= $h($customer['username']) ?></th>
                                            <td role="cell" class="admin-customer-email"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_email') ?></span><?= $h($customer['email']) ?></td>
                                            <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_registered') ?></span><time datetime="<?= $h(substr($customer['created_at'], 0, 10)) ?>"><?= $h(substr($customer['created_at'], 0, 10)) ?></time></td>
                                            <td role="cell"><span class="admin-record-label" aria-hidden="true"><?= locale_html('ui_account_status_f4d5f36f') ?></span><span class="admin-status<?= $active ? ' admin-status-active' : '' ?>"><?= locale_html($active ? 'ui_active' : 'ui_inactive') ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($result['page_count'] > 1): ?>
                            <nav class="admin-pagination" aria-label="<?= locale_html('ui_customer_pages') ?>">
                                <?php if ($result['page'] > 1): ?>
                                    <a class="admin-btn admin-btn-secondary admin-btn-compact" rel="prev" href="<?= $h($pageUrl($result['page'] - 1)) ?>"><?= locale_html('ui_previous') ?></a>
                                <?php else: ?>
                                    <span class="admin-btn admin-btn-secondary admin-btn-compact" aria-disabled="true"><?= locale_html('ui_previous') ?></span>
                                <?php endif; ?>
                                <span class="admin-pagination-label"><?= locale_page_position($result['page'], $result['page_count']) ?></span>
                                <?php if ($result['page'] < $result['page_count']): ?>
                                    <a class="admin-btn admin-btn-secondary admin-btn-compact" rel="next" href="<?= $h($pageUrl($result['page'] + 1)) ?>"><?= locale_html('ui_next') ?></a>
                                <?php else: ?>
                                    <span class="admin-btn admin-btn-secondary admin-btn-compact" aria-disabled="true"><?= locale_html('ui_next') ?></span>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
