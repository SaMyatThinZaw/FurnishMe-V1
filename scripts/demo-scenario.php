<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/category_validation.php';
require_once __DIR__ . '/../app/product_validation.php';
require_once __DIR__ . '/../app/product_image.php';
require_once __DIR__ . '/../app/cart.php';
require_once __DIR__ . '/../app/cashbook_dates.php';
require_once __DIR__ . '/../app/orders.php';
require_once __DIR__ . '/../app/refunds.php';
require_once __DIR__ . '/../app/contact.php';
require_once __DIR__ . '/../app/catalogue_text.php';
require_once __DIR__ . '/../app/password_policy.php';

const DEMO_HANDOFF_CUSTOMERS = [0, 1, 4, 9, 10];

/** Source-owned scenario inputs contain relative dates and fictional details only. */
function demo_fixture(string $file, string $checksum): array
{
    $source = file_get_contents(__DIR__ . '/' . $file);
    if ($source === false || hash('sha256', $source) !== $checksum) {
        throw new RuntimeException('The approved evaluation inputs failed verification.');
    }
    return json_decode($source, true, flags: JSON_THROW_ON_ERROR);
}

function demo_catalogue(): array
{
    return demo_fixture('demo-catalogue.json', '03e4a000a1a3c5bf1d33df0aa3ff9958a8581870670f30e75142ff63dac768b9');
}

function demo_activity(): array
{
    static $activity;
    return $activity ??= demo_fixture('demo-activity.json', '8f99d3d16e35df8ad2eaedc219e09315f73c7b1a8bfe7f5c0d7abde53061944f');
}

function demo_reserved_identities(): array
{
    $activity = demo_activity();
    return array_map(
        static fn (array $profile): array => ['username' => $profile['name'], 'email' => $profile['alias'] . '@example.test'],
        [...$activity['customers'], $activity['staff']]
    );
}

function demo_customer_password(string $key, string $evaluationId, int $index): string
{
    $alias = demo_activity()['customers'][$index]['alias'];
    $bytes = hash_hmac('sha256', 'furnishme-demo-v1/customer/' . $evaluationId . '/' . $alias, $key, true);
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function demo_timestamp(DateTimeImmutable $time): string
{
    return $time->setTimezone(cashbook_utc_timezone())->format('Y-m-d H:i:s');
}

/** Relative offsets are measured from the generation day's Yangon midnight. */
function demo_time(DateTimeImmutable $midnight, int $offset): DateTimeImmutable
{
    return $midnight->setTimestamp($midnight->getTimestamp() + $offset);
}

/** Static source-owned columns only. All values are bound on one caller-owned transaction. */
function demo_insert(PDO $pdo, string $table, array $rows): void
{
    $columns = implode(', ', array_map(static fn ($key) => "`{$key}`", array_keys($rows[0])));
    $values = implode(', ', array_fill(0, count($rows[0]), '?'));
    $insert = $pdo->prepare("INSERT INTO `{$table}` ({$columns}) VALUES ({$values})");
    foreach ($rows as $row) {
        $insert->execute(array_values($row));
    }
}

/** Use the approved relative physical-count and order sequence to rebuild provenance. */
function demo_movements(
    array $events, array &$products, array $customers, array $staff, array $orders,
    DateTimeImmutable $midnight, string $evaluationId
): array {
    usort($events, static fn (array $a, array $b): int => $a['occurred'] <=> $b['occurred']);
    $movements = [];
    foreach ($events as $index => $event) {
        $product = &$products[$event['sku']];
        $id = $product['id'];
        $time = demo_time($midnight, $event['occurred']);
        $origin = $event['origin'];
        $delta = $event['delta'];
        $before = $product['stock_quantity'];
        $after = $before + $delta;
        if ($delta === 0 || product_stock_value((string) $after) === null) {
            throw new RuntimeException('An evaluation stock movement is outside the stock range.');
        }

        $actor = $staff;
        if ($origin === 'manual_adjustment') {
            $reference = $event['document'] . '-' . $time->format('ymd') . $event['suffix'];
            $reason = $event['reason'];
            $operation = hash('sha256', "furnishme-demo/stock/{$evaluationId}/{$index}");
            $requestHash = stock_adjustment_fingerprint($actor['id'], [
                'product_id' => (string) $id, 'operation' => $delta > 0 ? 'add' : 'reduce',
                'quantity' => (string) abs($delta), 'reason' => $reason, 'reference' => $reference,
                'operation_id' => $operation,
            ]);
        } else {
            $order = $orders[$event['order_id']];
            if ($origin === 'checkout') {
                $actor = $customers[$order['user_id'] - 2];
            }
            $reference = $order['order_reference'];
            $reason = STOCK_MOVEMENT_ORIGINS[$origin];
            $operation = stock_automatic_operation_id($origin, $order['id'], $id);
            $requestHash = hash('sha256', json_encode([
                'stock-automatic-v1', $origin, $operation, (string) $actor['id'], (string) $id,
                $before, $after, $reference,
            ], JSON_THROW_ON_ERROR));
        }
        $movements[] = [
            'product_id' => $id, 'actor_user_id' => $actor['id'], 'product_name_en' => $product['name_en'],
            'product_name_my' => $product['name_my'], 'sku' => $product['sku'], 'actor_username' => $actor['username'],
            'origin' => $origin, 'delta' => $delta, 'quantity_before' => $before, 'quantity_after' => $after,
            'reason' => $reason, 'reference' => $reference, 'operation_id' => $operation, 'request_hash' => $requestHash,
            'created_at' => demo_timestamp($time),
        ];
        $product['stock_quantity'] = $after;
        $product['updated_at'] = demo_timestamp($time);
        unset($product);
    }
    return $movements;
}

function demo_catalogue_rows(DateTimeImmutable $created): array
{
    $catalogue = demo_catalogue();
    $categories = $products = [];
    $stamp = demo_timestamp($created);
    foreach ($catalogue['categories'] as $category) {
        [$text, $errors] = catalogue_normalize_text($category, true);
        $slug = $category['slug'];
        if ($errors !== [] || category_validation_error($category['name_en'], $slug, '') !== null) {
            throw new RuntimeException('An evaluation category is invalid.');
        }
        $categories[$slug] = ['id' => count($categories) + 1, 'slug' => $slug] + $text + [
            'is_active' => 1, 'created_at' => $stamp, 'updated_at' => $stamp,
        ];
    }
    foreach ($catalogue['products'] as $entry) {
        [$text, $errors] = catalogue_normalize_text(array_filter($entry, static fn ($value) => $value !== null), false);
        $sku = $entry['sku'];
        $slug = $entry['slug'];
        $price = (string) $entry['price_mmk'];
        $category = $categories[$entry['category_slug']] ?? null;
        $image = product_image_path_policy($entry['image']);
        if ($category === null || $image === null || !str_starts_with($image, 'static/') || $errors !== []
            || validate_product_fields($sku, $entry['name_en'], $slug, '', $price, '0') !== []) {
            throw new RuntimeException('An evaluation product is invalid.');
        }
        $products[$sku] = [
            'id' => count($products) + 1, 'category_id' => $category['id'], 'sku' => $sku, 'slug' => $slug,
        ] + $text + [
            'price' => kyat_to_decimal(parse_price_kyat($price)), 'stock_quantity' => 0,
            'image_path' => resolve_product_image_path($image), 'is_active' => $entry['active'],
            'is_featured' => $entry['featured'], 'created_at' => $stamp, 'updated_at' => $stamp,
        ];
    }
    return [array_values($categories), $products];
}

/** Backdate the source scenario on one clock. The caller owns the insert transaction and commit receipt. */
function demo_scenario(DateTimeImmutable $reference, string $evaluationId, string $key): array
{
    $midnight = $reference->setTimezone(cashbook_business_timezone())->setTime(0, 0);
    $activity = demo_activity();
    $identities = demo_reserved_identities();
    $customers = [];
    foreach ($activity['customers'] as $index => $profile) {
        $joined = demo_timestamp(demo_time($midnight, $profile['joined']));
        $hash = new_password_hash(demo_customer_password($key, $evaluationId, $index));
        if ($hash === null) {
            throw new RuntimeException('Could not hash a fictional Customer credential.');
        }
        $customers[$index] = ['id' => $index + 2] + $identities[$index] + [
            'password_hash' => $hash, 'role' => 'customer', 'is_active' => 1,
            'created_at' => $joined, 'updated_at' => $joined,
        ];
    }
    $staffIndex = count($customers);
    $staff = ['id' => $staffIndex + 2] + $identities[$staffIndex] + [
        'password_hash' => '!', 'role' => 'admin', 'is_active' => 0,
        'created_at' => demo_timestamp(demo_time($midnight, $activity['staff']['joined'])),
        'updated_at' => demo_timestamp($reference),
    ];
    [$categories, $products] = demo_catalogue_rows(demo_time($midnight, min(array_column($activity['stock_counts'], 'occurred'))));
    $events = array_map(static fn (array $row): array => $row + ['origin' => 'manual_adjustment'], $activity['stock_counts']);
    $orders = $items = $payments = $refunds = [];
    foreach ($activity['orders'] as $index => $record) {
        $id = $index + 1;
        $customer = $customers[$record['customer']];
        $placed = demo_time($midnight, $record['placed']);
        $status = $record['status'];
        [$delivery, $errors] = validate_order_delivery([
            'recipient_name' => $customer['username'], 'phone_number' => $record['phone'],
            'delivery_address' => $record['address'], 'delivery_notes' => $record['notes'] ?? '',
        ]);
        $from = $status === 'completed' ? 'processing' : 'pending';
        if ($errors !== [] || ($status !== 'pending' && !order_status_transition_allowed($from, $status))) {
            throw new RuntimeException('An evaluation order violates delivery or fulfilment rules.');
        }

        $token = hash('sha256', "furnishme-demo/checkout/{$evaluationId}/{$id}");
        $referenceCode = 'FM-' . $placed->format('ymd') . '-' . strtoupper(substr($token, 0, 16));
        $order = ['id' => $id, 'order_reference' => $referenceCode, 'user_id' => $customer['id']] + $delivery + [
            'currency' => BUSINESS_CURRENCY, 'order_total' => '0.00', 'payment_method' => 'cash_on_delivery',
            'status' => $status, 'checkout_token' => $token, 'created_at' => demo_timestamp($placed),
            'updated_at' => demo_timestamp(demo_time($midnight, $record['updated'])),
        ];
        $total = 0;
        foreach ($record['items'] as $sku => $quantity) {
            $product = $products[$sku] ?? null;
            if ($product === null || $product['is_active'] !== 1) {
                throw new RuntimeException('An evaluation order references an unavailable product.');
            }
            $lineTotal = checked_line_total(decimal_to_kyat($product['price']), $quantity);
            $total = checked_total_add($total, $lineTotal);
            $items[] = [
                'order_id' => $id, 'product_id' => $product['id'], 'product_name_en' => $product['name_en'],
                'product_name_my' => $product['name_my'], 'sku' => $sku, 'unit_price' => $product['price'],
                'quantity' => $quantity, 'line_total' => kyat_to_decimal($lineTotal), 'created_at' => $order['created_at'],
            ];
            $events[] = ['sku' => $sku, 'order_id' => $id, 'occurred' => $record['placed'], 'origin' => 'checkout', 'delta' => -$quantity];
            if ($status === 'cancelled') {
                $events[] = ['sku' => $sku, 'order_id' => $id, 'occurred' => $record['updated'], 'origin' => 'cancellation', 'delta' => $quantity];
            }
        }
        $order['order_total'] = kyat_to_decimal($total);
        $orders[$id] = $order;

        if (isset($record['paid'])) {
            $paid = demo_time($midnight, $record['paid']);
            $payment = [
                'id' => count($payments) + 1, 'order_id' => $id,
                'receipt_reference' => 'FM-RCPT-' . str_replace('-', '', $referenceCode),
                'amount' => $order['order_total'], 'currency' => BUSINESS_CURRENCY, 'payment_method' => 'cash_on_delivery',
                'recorded_by' => $staff['id'], 'paid_at' => demo_timestamp($paid),
            ];
            $payments[] = $payment;
            if (isset($record['refund'])) {
                $reason = refund_reason($record['refund']['reason']);
                if ($reason === null || !refund_payment_valid($payment + [
                    'paid_epoch' => $paid->getTimestamp(), 'now_epoch' => $reference->getTimestamp(),
                ], $order)) {
                    throw new RuntimeException('An evaluation refund is ineligible.');
                }
                $refunds[] = [
                    'payment_id' => $payment['id'], 'operation_id' => hash('sha256', "furnishme-demo/refund/{$evaluationId}/{$id}"),
                    'recorded_by' => $staff['id'], 'reason' => $reason, 'amount' => $payment['amount'],
                    'currency' => BUSINESS_CURRENCY, 'paid_out_at_utc' => demo_timestamp(demo_time($midnight, $record['refund']['paid_out'])),
                ];
            }
        }
    }

    $messages = [];
    foreach ($activity['enquiries'] as $enquiry) {
        if ($enquiry['status'] !== 'new' && !in_array($enquiry['status'], contact_status_transitions('new'), true)) {
            throw new RuntimeException('An evaluation contact status is invalid.');
        }
        $messages[] = [
            'sender_name' => $enquiry['name'], 'sender_email' => $customers[$enquiry['customer']]['email'], 'phone_number' => null,
            'subject' => $enquiry['subject'], 'message_body' => $enquiry['body'], 'status' => $enquiry['status'],
            'created_at' => demo_timestamp(demo_time($midnight, $enquiry['sent'])),
            'updated_at' => demo_timestamp(demo_time($midnight, $enquiry['updated'])),
        ];
    }

    $movements = demo_movements($events, $products, $customers, $staff, $orders, $midnight, $evaluationId);
    return [
        'users' => [...$customers, $staff], 'categories' => $categories, 'products' => array_values($products),
        'contact_messages' => $messages, 'orders' => array_values($orders), 'order_items' => $items,
        'order_payments' => $payments, 'order_refunds' => $refunds, 'stock_movements' => $movements,
    ];
}
