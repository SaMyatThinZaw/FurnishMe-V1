<?php

declare(strict_types=1);

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$deferLocalePreference = true;
require __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/category_csv_http.php';

require_admin();
$type = 'category';
$columns = CATEGORY_CSV_HEADER;
$view = catalogue_csv_page($pdo, $config, $type, $columns, 'category_csv_insert');
require __DIR__ . '/../../../components/admin_catalogue_import.php';
