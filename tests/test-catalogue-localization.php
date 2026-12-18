<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/catalogue_text.php';
require_once __DIR__ . '/../scripts/demo-scenario.php';

function locale_check(bool $valid): void
{
    if (!$valid) {
        throw new RuntimeException('Catalogue localization assertion failed.');
    }
}

locale_check(app_locale('customer') === 'my' && app_locale('admin') === 'en');
$_COOKIE['furnishme_locale_admin'] = 'my';
$_COOKIE['furnishme_locale_customer'] = 'bogus';
locale_check(app_locale('admin') === 'my' && app_locale('customer') === 'my');
$_COOKIE['furnishme_locale_customer'] = 'en';
locale_check(app_locale('admin') === 'my' && app_locale('customer') === 'en');
locale_check(translate('shop', [], 'my') === 'ဈေးဝယ်ရန်');
locale_check(translate('missing', [], 'my') === 'missing');
locale_check(translate('add_product', ['name' => '<Chair>'], 'my') === '<Chair> ကို ဈေးခြင်းထဲ ထည့်ရန်');
locale_check(locale_html('add_product', ['name' => '<Chair>']) === '&lt;Chair&gt; ကို ဈေးခြင်းထဲ ထည့်ရန်');
$en = require __DIR__ . '/../lang/en.php';
$my = require __DIR__ . '/../lang/my.php';
locale_check(array_keys($en) === array_keys($my));
foreach ($en as $key => $value) {
    foreach ([$value, $my[$key]] as $message) {
        locale_check($message !== '' && preg_match('//u', $message) === 1 && strip_tags($message) === $message);
    }
    preg_match_all('/\{[a-z_][a-z0-9_]*\}/i', $value, $english);
    preg_match_all('/\{[a-z_][a-z0-9_]*\}/i', $my[$key], $myanmar);
    sort($english[0]);
    sort($myanmar[0]);
    locale_check($english[0] === $myanmar[0]);
}
[$row, $errors] = catalogue_normalize_text(['name_my' => ' ကုလားထိုင် ', 'description_en' => ' English '], false);
locale_check(!$errors && $row['name_en'] === null && $row['description_my'] === null);
locale_check(catalogue_text($row, 'name', 'en') === 'ကုလားထိုင်');
locale_check(catalogue_text($row, 'description', 'my') === 'English');
locale_check(catalogue_text(['name_en' => '0', 'name_my' => 'Other'], 'name', 'en') === '0');
locale_check(catalogue_normalize_text([], true)[1] !== []);
locale_check(catalogue_normalize_text(['name_en' => ['x']], true)[1] !== []);
locale_check(catalogue_normalize_text(['name_en' => 'A', 'name_my' => "\xff"], true)[1] !== []);
locale_check(!catalogue_normalize_text(['name_my' => str_repeat('က', 120), 'description_my' => str_repeat('🪑', 2500)], true)[1]);
locale_check(count(catalogue_normalize_text(['name_my' => str_repeat('က', 121), 'description_my' => str_repeat('🪑', 2501)], true)[1]) === 2);
locale_check(!catalogue_normalize_text(['name_my' => str_repeat('က', 180), 'description_my' => str_repeat('က', 21845)], false)[1]);
locale_check(count(catalogue_normalize_text(['name_my' => str_repeat('က', 181), 'description_my' => str_repeat('က', 21846)], false)[1]) === 2);
$approved = demo_catalogue();
locale_check(count($approved['categories']) === 5 && count($approved['products']) === 38);
echo "PASS catalogue validation, independent fallback, locale allowlist, escaping and approved seed checksum.\n";
