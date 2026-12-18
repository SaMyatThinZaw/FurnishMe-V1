<?php

declare(strict_types=1);

// Keep money as whole kyat in PHP. Database DECIMAL strings can include a zero fractional part.
const BUSINESS_CURRENCY = 'MMK';
const PRODUCT_PRICE_MAX_KYAT = 99999999;
const ORDER_TOTAL_MAX_KYAT = 9999999999;
const REPORT_TOTAL_MAX_KYAT = 9000000000000000;

function require_64_bit_money(): void
{
    if (PHP_INT_SIZE < 8) {
        throw new RuntimeException('FurnishMe requires 64-bit PHP for exact money.');
    }
}

function bounded_kyat_digits(string $digits, int $maximum): int
{
    require_64_bit_money();
    $digits = ltrim($digits, '0');
    $limit = (string) $maximum;
    if (strlen($digits) > strlen($limit)
        || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
        throw new OverflowException('Monetary amount is outside the supported range.');
    }
    return (int) $digits;
}

function parse_price_kyat(string $input): int
{
    $input = trim($input, " \t\r\n\v\f");
    if (preg_match('/\A[0-9]+\z/', $input) !== 1) {
        throw new InvalidArgumentException('Enter a whole-kyat price.');
    }
    return bounded_kyat_digits($input, PRODUCT_PRICE_MAX_KYAT);
}

function decimal_to_kyat(mixed $decimal, int $maximum = ORDER_TOTAL_MAX_KYAT): int
{
    if (!is_string($decimal) || preg_match('/\A([0-9]+)(?:\.0{1,2})?\z/', $decimal, $parts) !== 1) {
        throw new InvalidArgumentException('Invalid database monetary value.');
    }
    return bounded_kyat_digits($parts[1], $maximum);
}

function kyat_to_decimal(int $kyat): string
{
    if ($kyat < 0 || $kyat > ORDER_TOTAL_MAX_KYAT) {
        throw new OverflowException('Transaction amount is outside the supported range.');
    }
    return $kyat . '.00';
}

function format_kyat(int $kyat, string $label = 'Ks'): string
{
    $digits = preg_replace('/(?<=[0-9])(?=(?:[0-9]{3})+\z)/', ',', (string) $kyat);
    return $digits . ' ' . $label;
}

function checked_line_total(int $unitKyat, int $quantity): int
{
    if ($unitKyat < 0 || $unitKyat > PRODUCT_PRICE_MAX_KYAT || $quantity < 1
        || $unitKyat > intdiv(ORDER_TOTAL_MAX_KYAT, $quantity)) {
        throw new OverflowException('Order line is outside the supported range.');
    }
    return $unitKyat * $quantity;
}

function checked_total_add(int $totalKyat, int $amountKyat, int $maximum = ORDER_TOTAL_MAX_KYAT): int
{
    if ($totalKyat < 0 || $amountKyat < 0 || $totalKyat > $maximum || $amountKyat > $maximum - $totalKyat) {
        throw new OverflowException('Monetary total is outside the supported range.');
    }
    return $totalKyat + $amountKyat;
}
