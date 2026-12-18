<?php

require_once __DIR__ . '/i18n.php';

// Keep even percent-encoded Unicode and the other fields within the 64 KiB form limit.
const CATEGORY_DESCRIPTION_MAX_LENGTH = 5000;

function category_validation_error(string $name, string $slug, string $description, ?string $status = null): ?string
{
    if ($name === '') {
        return translate('ui_category_name_is_required');
    }
    $nameLength = preg_match_all('/./us', $name);
    if ($nameLength === false) {
        return translate('ui_category_name_must_contain_valid_utf_8_text');
    }
    if ($nameLength > 120) {
        return translate('ui_category_name_must_be_120_characters_or_fewer');
    }
    if ($slug === '') {
        return translate('ui_category_slug_is_required');
    }
    if (strlen($slug) > 150) {
        return translate('ui_category_slug_must_be_150_characters_or_fewer');
    }
    if (!preg_match('/\A[a-z0-9-]+\z/', $slug)) {
        return translate('ui_slug_may_contain_only_lowercase_letters_numbers_and_hyph');
    }
    // Match textarea maxlength, which counts UTF-16 units and treats CRLF as one line break.
    $description = str_replace("\r\n", "\n", $description);
    $characters = preg_match_all('/./us', $description);
    if ($characters === false) {
        return translate('ui_category_description_must_contain_valid_utf_8_text');
    }
    $surrogatePairs = preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $description);
    if ($characters + $surrogatePairs > CATEGORY_DESCRIPTION_MAX_LENGTH) {
        return translate('catalogue_category_description_limit', ['limit' => number_format(CATEGORY_DESCRIPTION_MAX_LENGTH)]);
    }
    if ($status !== null && !in_array($status, ['0', '1'], true)) {
        return translate('ui_category_status_is_invalid');
    }
    return null;
}
