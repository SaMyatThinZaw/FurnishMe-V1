<?php

require_once __DIR__ . '/i18n.php';

const FORM_POST_MAX_BYTES = 64 * 1024;
const PRODUCT_UPLOAD_POST_MAX_BYTES = 6 * 1024 * 1024;

const CSV_UPLOAD_POST_MAX_BYTES = 2 * 1024 * 1024;

function enforce_post_size(bool $acceptsProductUpload, bool $acceptsCatalogueCsvUpload = false): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }

    $length = $_SERVER['CONTENT_LENGTH'] ?? '';
    if ($length === '' && ($_POST !== [] || $_FILES !== [] || isset($_SERVER['HTTP_TRANSFER_ENCODING']))) {
        reject_form_request(411, translate('request_length_required'));
    }
    if ($length !== '' && preg_match('/\A[0-9]+\z/', $length) !== 1) {
        reject_form_request(400, translate('request_length_invalid'));
    }

    $isMultipart = strcasecmp(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]), 'multipart/form-data') === 0;
    $isProductUpload = $acceptsProductUpload && $isMultipart;
    $isCsvUpload = $acceptsCatalogueCsvUpload && $isMultipart;
    $limit = match (true) {
        $isProductUpload => PRODUCT_UPLOAD_POST_MAX_BYTES,
        $isCsvUpload => CSV_UPLOAD_POST_MAX_BYTES,
        default => FORM_POST_MAX_BYTES,
    };
    // PHP parses forms before bootstrap. Its own cap can discard both input arrays.
    $parserLimit = ini_parse_quantity((string) ini_get('post_max_size'));
    if ((int) $length > $limit || ($parserLimit > 0 && (int) $length > $parserLimit)) {
        require_once __DIR__ . '/error_response.php';
        if (error_native_page()) {
            render_request_error(413);
            exit;
        }
        reject_form_request(413, translate('request_too_large'));
    }

    if ($acceptsCatalogueCsvUpload && (!$isMultipart || (int) $length < 1
        || !preg_match('/\Amultipart\/form-data\s*;\s*boundary=(?:"[a-z0-9._+\x27 ()=,\/:?\x2d]{1,70}"|[a-z0-9._+\x27\x2d]{1,70})\s*\z/i', $_SERVER['CONTENT_TYPE'] ?? ''))) {
        reject_form_request(400, translate('csv_upload_error'));
    }

    if ($isProductUpload && (int) $length > 0) {
        $error = $_FILES['image']['error'] ?? null;
        if (!is_int($error)) {
            reject_form_request(400, translate('request_image_unreadable'));
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            reject_form_request(413, translate('request_image_too_large'));
        }
    }
}

function reject_form_request(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    exit($message);
}
