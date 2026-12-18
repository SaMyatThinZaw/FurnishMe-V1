<?php

declare(strict_types=1);

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$deferLocalePreference = true;
require __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/product_csv.php';
require_once __DIR__ . '/../../../app/catalogue_csv_http.php';

require_admin();
$type = 'product';
$columns = PRODUCT_CSV_HEADER;
$view = catalogue_csv_page($pdo, $config, $type, $columns, 'product_csv_insert');
require __DIR__ . '/../../../components/admin_catalogue_import.php';
