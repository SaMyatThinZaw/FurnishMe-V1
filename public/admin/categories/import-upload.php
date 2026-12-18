<?php

declare(strict_types=1);

// The native parser may retain an otherwise valid first file after reporting a body limit.
$multipartWarning = error_get_last();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$acceptsCatalogueCsvUpload = true;
$deferLocalePreference = true;
require __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/category_csv_http.php';

require_admin();
$type = 'category';
$columns = CATEGORY_CSV_HEADER;
$view = catalogue_csv_upload($pdo, $type, $columns, 'category_csv_validate', $multipartWarning);
require __DIR__ . '/../../../components/admin_catalogue_import.php';
