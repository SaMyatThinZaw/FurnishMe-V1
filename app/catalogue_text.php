<?php

declare(strict_types=1);

require_once __DIR__ . '/i18n.php';

const CATALOGUE_TEXT_FIELDS = ['name_en', 'name_my', 'description_en', 'description_my'];

function catalogue_text(array $row, string $field = 'name', ?string $locale = null): string
{
    $locale ??= app_locale();
    $other = $locale === 'my' ? 'en' : 'my';
    return (string) ($row[$field . '_' . $locale] ?? $row[$field . '_' . $other] ?? '');
}

/** Column prefixes are supplied by local SQL callers. Language order comes from the allowlist. */
function catalogue_text_sql(string $column): string
{
    return app_locale() === 'my'
        ? "COALESCE({$column}_my, {$column}_en)"
        : "COALESCE({$column}_en, {$column}_my)";
}

function catalogue_normalize_text(array $input, bool $category): array
{
    $text = $errors = [];
    $maximum = $category ? 120 : 180;
    foreach (CATALOGUE_TEXT_FIELDS as $field) {
        $value = array_key_exists($field, $input) ? $input[$field] : '';
        $label = translate('catalogue_language_' . $field);
        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            $errors[$field] = translate('catalogue_field_utf8', ['label' => $label]);
            $text[$field] = is_string($value) ? $value : null;
            continue;
        }
        $value = preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $value);
        $text[$field] = $value === '' ? null : $value;
        if (str_starts_with($field, 'name_')) {
            if (preg_match_all('/./us', $value) > $maximum) {
                $errors[$field] = translate('catalogue_field_name_limit', ['label' => $label, 'limit' => $maximum]);
            }
        } elseif ($category) {
            $lines = str_replace("\r\n", "\n", $value);
            if (preg_match_all('/./us', $lines) + preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $lines) > 5000) {
                $errors[$field] = translate('catalogue_field_utf16', ['label' => $label]);
            }
        } elseif (strlen($value) > 65535) {
            $errors[$field] = translate('catalogue_field_utf8_size', ['label' => $label]);
        }
    }
    if ($text['name_en'] === null && $text['name_my'] === null && $errors === []) {
        $errors['name'] = translate('catalogue_language_required');
    }
    return [$text, $errors];
}
