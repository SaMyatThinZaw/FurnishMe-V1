<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/money.php';
require_once __DIR__ . '/../app/refunds.php';

$checks = 0;
function mmk_test(mixed $expected, mixed $actual): void
{
    global $checks;
    if ($expected !== $actual) {
        throw new RuntimeException('MMK assertion failed: ' . var_export([$expected, $actual], true));
    }
    ++$checks;
}

function mmk_reject(callable $test, string $exception = InvalidArgumentException::class): void
{
    try {
        $test();
    } catch (Throwable $error) {
        mmk_test($exception, get_class($error));
        return;
    }
    throw new RuntimeException('Expected an invalid monetary value to be rejected.');
}

foreach (['0' => 0, ' 000350000 ' => 350000, '99999999' => PRODUCT_PRICE_MAX_KYAT] as $input => $expected) {
    mmk_test($expected, parse_price_kyat((string) $input));
}
foreach (['', '-1', '+1', '1.00', '1,000', '1e3', "\0" . '1', '1 2', '１２'] as $input) {
    mmk_reject(static fn () => parse_price_kyat($input));
}
mmk_reject(static fn () => parse_price_kyat('100000000'), OverflowException::class);
mmk_reject(static fn () => parse_price_kyat(str_repeat('9', 60)), OverflowException::class);
foreach (['0', '0.0', '0.00'] as $input) {
    mmk_test(0, decimal_to_kyat($input));
}
foreach (['1.01', '1.000', ' 1.00', '1e3', '-1.00', 1, 1.0, null] as $input) {
    mmk_reject(static fn () => decimal_to_kyat($input));
}
mmk_test(ORDER_TOTAL_MAX_KYAT, decimal_to_kyat('9999999999.00'));
mmk_test(REPORT_TOTAL_MAX_KYAT, decimal_to_kyat('9000000000000000.00', REPORT_TOTAL_MAX_KYAT));
mmk_test('9999999999.00', kyat_to_decimal(ORDER_TOTAL_MAX_KYAT));
mmk_test(9899999901, checked_line_total(PRODUCT_PRICE_MAX_KYAT, 99));
mmk_test(ORDER_TOTAL_MAX_KYAT, checked_total_add(9899999901, 100000098));
mmk_reject(static fn () => checked_total_add(9899999901, 100000099), OverflowException::class);
mmk_reject(static fn () => checked_line_total(PRODUCT_PRICE_MAX_KYAT + 1, 1), OverflowException::class);
mmk_reject(static fn () => checked_line_total(PRODUCT_PRICE_MAX_KYAT, PHP_INT_MAX), OverflowException::class);
mmk_reject(static fn () => checked_total_add(REPORT_TOTAL_MAX_KYAT, 1, REPORT_TOTAL_MAX_KYAT), OverflowException::class);
mmk_reject(static fn () => decimal_to_kyat('9000000000000001.00', REPORT_TOTAL_MAX_KYAT), OverflowException::class);
mmk_test('350,000 Ks', format_kyat(350000));
mmk_test('-9,000,000,000,000,000 Ks', format_kyat(-REPORT_TOTAL_MAX_KYAT));
mmk_test('350,000 ကျပ်', format_kyat(350000, 'ကျပ်'));

$order = ['currency' => 'MMK', 'order_total' => '350000.00', 'status' => 'pending'];
$payment = ['amount' => '350000.00', 'currency' => 'MMK', 'payment_method' => 'cash_on_delivery',
    'receipt_reference' => 'RECEIPT', 'paid_epoch' => 1, 'now_epoch' => 2];
mmk_test(true, refund_payment_valid($payment, $order));
mmk_test(false, refund_payment_valid(['currency' => 'mmk'] + $payment, $order));
mmk_test(false, refund_payment_valid($payment, ['order_total' => '340000.00'] + $order));
mmk_test(false, refund_payment_valid($payment, ['status' => 'cancelled'] + $order));
mmk_test(false, refund_payment_valid(['paid_epoch' => 3] + $payment, $order));
mmk_test(true, cod_payment_matches_order(['amount' => '0.00'] + $payment, ['order_total' => '0.00'] + $order));
mmk_test(false, refund_payment_valid(['amount' => '0.00'] + $payment, ['order_total' => '0.00'] + $order));
fwrite(STDOUT, "PASS {$checks} MMK money checks.\n");
