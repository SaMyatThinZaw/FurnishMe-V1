<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/admin_dashboard.php';
require_once __DIR__ . '/../app/admin_analytics.php';

function demo_verify_condition(bool $valid, string $check): void
{
    if (!$valid) {
        throw new RuntimeException('Synthetic evaluation reconciliation failed: ' . $check . '.');
    }
}

/** An independent DECIMAL reader for reconciliation against the inserted database rows. */
function demo_verified_kyat(string $amount): int
{
    demo_verify_condition(preg_match('/\A[0-9]{1,10}\.00\z/', $amount) === 1, 'exact whole-kyat decimal');
    return (int) substr($amount, 0, -3);
}

function demo_verify_stock(PDO $pdo, array $products, array $users, array $copies, array $orders, int $reference): array
{
    $byReference = array_column($orders, null, 'order_reference');
    $checkout = $restored = $started = $last = [];
    $quantities = array_fill_keys(array_keys($products), 0);
    $balance = array_fill_keys(array_keys($products), [
        'opening' => 0, 'deducted' => 0, 'returned' => 0, 'manual_added' => 0, 'manual_removed' => 0, 'closing' => 0,
    ]);
    $origins = array_fill_keys(['product_create', 'manual_adjustment', 'checkout', 'cancellation'], 0);
    $units = $origins;
    $rows = $pdo->query('SELECT *, UNIX_TIMESTAMP(created_at) AS occurred FROM stock_movements ORDER BY id');
    foreach ($rows as $move) {
        $id = (int) $move['product_id'];
        $delta = (int) $move['delta'];
        $before = (int) $move['quantity_before'];
        $after = (int) $move['quantity_after'];
        $time = (int) $move['occurred'];
        $origin = $move['origin'];
        $product = $products[$id] ?? null;
        $actor = $users[(int) $move['actor_user_id']] ?? null;
        demo_verify_condition($product !== null && $actor !== null && $delta !== 0 && isset($origins[$origin])
            && $move['sku'] === $product['sku'] && $move['product_name_en'] === $product['name_en'] && $move['product_name_my'] === $product['name_my']
            && $move['actor_username'] === $actor['username'] && $time >= (int) $actor['joined']
            && $time >= (int) $product['created'] && $time >= ($last[$id] ?? 0) && $time <= $reference
            && $before === $quantities[$id] && $before + $delta === $after && $after >= 0
            && stock_operation_id_is_valid($move['operation_id']) && stock_operation_id_is_valid($move['request_hash']),
            'stock provenance and balance');
        $quantities[$id] = $after;
        $last[$id] = $time;
        ++$origins[$origin];
        $units[$origin] += $delta;
        if ($origin === 'product_create' || $origin === 'manual_adjustment') {
            demo_verify_condition($actor['role'] === 'admin' && (int) $actor['is_active'] === 0, 'historical stock actor');
            if ($origin === 'product_create') {
                demo_verify_condition($before === 0 && $delta > 0 && !isset($started[$id])
                    && $time === (int) $product['created'] && $move['reference'] === null, 'opening stock');
                $started[$id] = true;
            } else {
                $fingerprint = stock_adjustment_fingerprint((int) $actor['id'], [
                    'product_id' => (string) $id, 'operation' => $delta > 0 ? 'add' : 'reduce',
                    'quantity' => (string) abs($delta), 'reason' => $move['reason'],
                    'reference' => $move['reference'], 'operation_id' => $move['operation_id'],
                ]);
                demo_verify_condition($move['reference'] !== null && $move['request_hash'] === $fingerprint,
                    'manual adjustment reference and request identity');
                if (str_starts_with($move['reference'], 'INV-')) {
                    demo_verify_condition($before === 0 && $delta > 0 && !isset($started[$id]), 'historical opening count');
                    $started[$id] = true;
                    $balance[$id]['opening'] = $delta;
                } elseif ($delta > 0) {
                    $balance[$id]['manual_added'] += $delta;
                } else {
                    $balance[$id]['manual_removed'] -= $delta;
                }
            }
            continue;
        }
        $order = $byReference[$move['reference']] ?? null;
        $quantity = $order === null ? null : ($copies[(int) $order['id']][$id] ?? null);
        demo_verify_condition($quantity !== null, 'stock movement order and item reference');
        $orderId = (int) $order['id'];
        demo_verify_condition($move['operation_id'] === stock_automatic_operation_id($origin, $orderId, $id),
            'automatic stock operation identity');
        $requestHash = hash('sha256', json_encode([
            'stock-automatic-v1', $origin, $move['operation_id'], (string) $actor['id'], (string) $id,
            $before, $after, $move['reference'],
        ], JSON_THROW_ON_ERROR));
        demo_verify_condition($move['request_hash'] === $requestHash, 'automatic stock fingerprint');
        if ($origin === 'checkout') {
            $balance[$id]['deducted'] -= $delta;
            demo_verify_condition($delta === -$quantity && !isset($checkout[$orderId][$id])
                && $actor['role'] === 'customer' && (int) $actor['id'] === (int) $order['user_id']
                && $time === (int) $order['placed'], 'checkout deduction');
            $checkout[$orderId][$id] = $quantity;
        } else {
            demo_verify_condition($delta === $quantity && !isset($restored[$orderId][$id])
                && $actor['role'] === 'admin' && (int) $actor['is_active'] === 0
                && $order['status'] === 'cancelled' && $time === (int) $order['updated'], 'cancellation restoration');
            $restored[$orderId][$id] = $quantity;
            $balance[$id]['returned'] += $delta;
        }
    }
    foreach ($orders as $id => $order) {
        demo_verify_condition(($checkout[$id] ?? []) == $copies[$id]
            && ($restored[$id] ?? []) == ($order['status'] === 'cancelled' ? $copies[$id] : []),
            'complete stock chronology for each order');
    }
    $bySku = [];
    foreach ($products as $id => $product) {
        $row = $balance[$id];
        $closing = $row['opening'] - $row['deducted'] + $row['returned'] + $row['manual_added'] - $row['manual_removed'];
        demo_verify_condition($closing === $quantities[$id] && $closing === (int) $product['stock_quantity'], 'closing stock by SKU');
        $row['closing'] = $closing;
        $bySku[$product['sku']] = $row;
    }
    ksort($bySku);
    demo_verify_condition(array_sum($quantities) === array_sum($units), 'stock reconciliation');
    return ['movements' => $origins, 'opening_units' => array_sum(array_column($bySku, 'opening')),
        'deducted_units' => -$units['checkout'], 'restored_units' => $units['cancellation'],
        'manual_added' => array_sum(array_column($bySku, 'manual_added')), 'manual_removed' => array_sum(array_column($bySku, 'manual_removed')),
        'closing_units' => array_sum($quantities), 'by_sku' => $bySku];
}

function demo_verify_analytics(
    PDO $pdo, DateTimeImmutable $reference, array $customers, array $orders, array $items, array $payments, array $refunds
): array {
    $result = [];
    $yangon = new DateTimeZone('Asia/Yangon');
    $local = $reference->setTimezone($yangon);
    $day = static fn (int $epoch): string => (new DateTimeImmutable('@' . $epoch))->setTimezone($yangon)->format('Y-m-d');
    $until = $reference->getTimestamp();
    foreach ([7, 30, 90] as $days) {
        $start = $local->setTime(0, 0)->modify('-' . ($days - 1) . ' days');
        $from = $start->getTimestamp();
        $dailyOrders = $dailyCustomers = [];
        for ($date = $start; $date <= $local; $date = $date->modify('+1 day')) {
            $dailyOrders[$date->format('Y-m-d')] = $dailyCustomers[$date->format('Y-m-d')] = 0;
        }
        $statuses = array_fill_keys(['pending', 'processing', 'completed', 'cancelled'], 0);
        $totals = ['cod_payment' => 0, 'customer_refund' => 0];
        $dailyCash = $ranked = [];
        $events = 0;
        foreach ($customers as $customer) {
            $epoch = (int) $customer['joined'];
            if ($epoch >= $from && $epoch < $until) {
                ++$dailyCustomers[$day($epoch)];
            }
        }
        foreach ($orders as $id => $order) {
            $epoch = (int) $order['placed'];
            if ($epoch < $from || $epoch >= $until) {
                continue;
            }
            ++$dailyOrders[$day($epoch)];
            ++$statuses[$order['status']];
            if ($order['status'] === 'completed') {
                foreach ($items[$id] as $item) {
                    $product = (int) $item['product_id'];
                    $previous = $ranked[$product] ?? ['units' => 0, 'latest' => [0, 0]];
                    $latest = [$epoch, $id];
                    if ($latest >= $previous['latest']) {
                        $previous['latest'] = $latest;
                        $previous['product_name_en'] = $item['product_name_en'];
                        $previous['product_name_my'] = $item['product_name_my'];
                        $previous['sku'] = $item['sku'];
                    }
                    $previous['units'] += (int) $item['quantity'];
                    $ranked[$product] = $previous;
                }
            }
        }
        foreach (['cod_payment' => $payments, 'customer_refund' => $refunds] as $type => $eventsOfType) {
            foreach ($eventsOfType as $event) {
                $epoch = (int) $event['event_time'];
                if ($epoch >= $from && $epoch < $until) {
                    $amount = demo_verified_kyat($event['amount']);
                    $totals[$type] += $amount;
                    $date = $day($epoch);
                    $dailyCash[$date][$type] = ($dailyCash[$date][$type] ?? 0) + $amount;
                    ++$events;
                }
            }
        }
        uksort($ranked, static fn ($a, $b) => ($ranked[$b]['units'] <=> $ranked[$a]['units']) ?: ($a <=> $b));
        $top = array_map(static fn ($row) => ['product_name_en' => $row['product_name_en'], 'product_name_my' => $row['product_name_my'], 'sku' => $row['sku'],
            'units' => $row['units']], array_slice(array_values($ranked), 0, 5));
        $range = dashboard_analytics_range($days, $reference);
        $expectedOrders = ['daily' => $dailyOrders, 'statuses' => $statuses, 'total' => array_sum($dailyOrders)];
        $expectedCustomers = ['daily' => $dailyCustomers, 'total' => array_sum($dailyCustomers)];
        $cash = cash_activity_daily_totals($pdo, $range['from'], $range['until']);
        $rankings = dashboard_analytics_products($pdo, $range);
        foreach ($rankings as &$row) {
            $row['units'] = (int) $row['units'];
        }
        unset($row);
        demo_verify_condition(dashboard_analytics_orders($pdo, $range) === $expectedOrders
            && dashboard_analytics_registrations($pdo, $range) === $expectedCustomers
            && $cash['totals'] === $totals && $cash['daily'] == $dailyCash && $cash['events'] === $events
            && $rankings === $top, "{$days}-day Analytics and snapshot ranking");
        $result[$days] = ['orders' => $expectedOrders['total'], 'customers' => $expectedCustomers['total'],
            'statuses' => $statuses, 'financial_events' => $events, 'received_kyat' => $totals['cod_payment'],
            'refunded_kyat' => $totals['customer_refund'], 'top_products' => $top];
    }
    return $result;
}

/** Reconcile SQL rows with independently calculated totals and the application's report queries. */
function demo_verify(PDO $pdo, int $ownerId, DateTimeImmutable $reference): array
{
    $counts = [];
    foreach (INSTALLATION_TABLES as $table) {
        $counts[$table] = installation_row_count($pdo, $table);
    }
    foreach (['users' => 32, 'categories' => 5, 'products' => 38, 'orders' => 100, 'order_items' => 170,
        'contact_messages' => 10, 'order_payments' => 62, 'order_refunds' => 7, 'stock_movements' => 215,
        'cashbooks' => 0, 'cashbook_entries' => 0, 'catalogue_import_receipts' => 0] as $table => $expected) {
        demo_verify_condition($counts[$table] === $expected, "{$table} count");
    }
    $epoch = $reference->getTimestamp();
    $users = array_column($pdo->query('SELECT id, username, email, role, is_active, UNIX_TIMESTAMP(created_at) AS joined,
        UNIX_TIMESTAMP(updated_at) AS changed FROM users')->fetchAll(), null, 'id');
    $customers = array_filter($users, static fn ($row) => $row['role'] === 'customer');
    $active = array_filter($users, static fn ($row) => (int) $row['is_active'] === 1);
    demo_verify_condition(count($customers) === 30 && count(array_intersect_key($active, $customers)) === 30
        && array_keys(array_diff_key($active, $customers)) === [$ownerId]
        && (int) $users[$ownerId]['joined'] <= $epoch, 'customer states and sole active owner');
    foreach ($customers as $row) {
        demo_verify_condition(str_ends_with($row['email'], '@example.test') && (int) $row['joined'] <= $epoch,
            'fictional customer identity');
    }
    $categories = $pdo->query('SELECT id, slug, name_en, name_my, description_en, description_my, is_active FROM categories')->fetchAll();
    $catalogue = demo_catalogue();
    $expectedProducts = array_column($catalogue['products'], null, 'sku');
    $expectedCategories = array_column($catalogue['categories'], null, 'slug');
    $textColumns = array_flip(CATALOGUE_TEXT_FIELDS);
    foreach ($categories as $category) {
        demo_verify_condition(array_intersect_key($category, $textColumns)
            === array_intersect_key($expectedCategories[$category['slug']] ?? [], $textColumns),
            'approved bilingual category text');
    }
    $categorySlugs = array_column($categories, 'slug', 'id');
    $products = array_column($pdo->query('SELECT *, UNIX_TIMESTAMP(created_at) AS created FROM products')->fetchAll(), null, 'id');
    $activeProducts = $outOfStock = $featured = 0;
    foreach ($products as $product) {
        $activeProducts += (int) $product['is_active'] === 1 ? 1 : 0;
        $outOfStock += (int) $product['is_active'] === 1 && (int) $product['stock_quantity'] === 0 ? 1 : 0;
        $featured += (int) $product['is_featured'] === 1 ? 1 : 0;
        $expectedProduct = $expectedProducts[$product['sku']] ?? [];
        demo_verify_condition($product['image_path'] === resolve_product_image_path($expectedProduct['image'] ?? null),
            'bundled image or standard fallback');
        demo_verify_condition(array_intersect_key($product, $textColumns) === array_intersect_key($expectedProduct, $textColumns)
            && $product['slug'] === ($expectedProduct['slug'] ?? null)
            && ($categorySlugs[(int) $product['category_id']] ?? null) === ($expectedProduct['category_slug'] ?? null)
            && (int) $product['is_active'] === ($expectedProduct['active'] ?? null)
            && (int) $product['is_featured'] === ($expectedProduct['featured'] ?? null),
            'approved bilingual product identity and text');
        demo_verify_condition((string) demo_verified_kyat($product['price']) === (string) ($expectedProducts[$product['sku']]['price_mmk'] ?? ''),
            'approved price for each evaluation SKU');
    }
    demo_verify_condition($activeProducts === 35 && $outOfStock > 0 && $featured > 0
        && array_sum(array_column($categories, 'is_active')) === 5, 'catalogue scenarios');
    $orders = array_column($pdo->query('SELECT *, UNIX_TIMESTAMP(created_at) AS placed,
        UNIX_TIMESTAMP(updated_at) AS updated FROM orders ORDER BY id')->fetchAll(), null, 'id');
    $byBuyer = $lineTotals = $items = $copies = [];
    foreach ($pdo->query('SELECT *, UNIX_TIMESTAMP(created_at) AS recorded FROM order_items ORDER BY id') as $item) {
        $id = (int) $item['order_id'];
        $productId = (int) $item['product_id'];
        $product = $products[$productId] ?? null;
        $quantity = (int) $item['quantity'];
        $kyat = demo_verified_kyat($item['line_total']);
        demo_verify_condition(isset($orders[$id]) && $product !== null && (int) $product['is_active'] === 1
            && $quantity > 0 && $item['sku'] === $product['sku'] && $item['product_name_en'] === $product['name_en'] && $item['product_name_my'] === $product['name_my']
            && $item['unit_price'] === $product['price'] && $kyat === demo_verified_kyat($item['unit_price']) * $quantity
            && (int) $item['recorded'] === (int) $orders[$id]['placed'] && !isset($copies[$id][$productId]), 'order snapshot and line total');
        $items[$id][] = $item;
        $copies[$id][$productId] = $quantity;
        $lineTotals[$id] = ($lineTotals[$id] ?? 0) + $kyat;
    }
    $statuses = array_fill_keys(['pending', 'processing', 'completed', 'cancelled'], 0);
    $orderKyat = $cancelledKyat = 0;
    foreach ($orders as $id => $order) {
        $buyer = $customers[(int) $order['user_id']] ?? null;
        $total = demo_verified_kyat($order['order_total']);
        demo_verify_condition($buyer !== null && (int) $buyer['joined'] <= (int) $order['placed']
            && (int) $order['placed'] <= (int) $order['updated'] && (int) $order['updated'] <= $epoch
            && ($lineTotals[$id] ?? null) === $total && $order['currency'] === 'MMK' && $order['payment_method'] === 'cash_on_delivery'
            && isset($statuses[$order['status']]), 'ownership, chronology and exact order total');
        $placed = (new DateTimeImmutable('@' . $order['placed']))->setTimezone(cashbook_business_timezone());
        demo_verify_condition($order['order_reference'] === 'FM-' . $placed->format('ymd') . '-' . strtoupper(substr($order['checkout_token'], 0, 16))
            && preg_match('/\A09 ••• •• [0-9]{3}\z/u', $order['phone_number']) === 1, 'order reference and masked contact');
        ++$statuses[$order['status']];
        $byBuyer[$buyer['id']] = ($byBuyer[$buyer['id']] ?? 0) + 1;
        $orderKyat += $total;
        $cancelledKyat += $order['status'] === 'cancelled' ? $total : 0;
    }
    demo_verify_condition($statuses === ['pending' => 12, 'processing' => 12, 'completed' => 66, 'cancelled' => 10]
        && count(array_filter($byBuyer, static fn ($n) => $n > 1)) > 1,
        'order status and customer scenarios');
    $payments = array_column($pdo->query('SELECT *, UNIX_TIMESTAMP(paid_at) AS event_time FROM order_payments')->fetchAll(), null, 'id');
    $refunds = $pdo->query("SELECT *, TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', paid_out_at_utc) AS event_time
        FROM order_refunds")->fetchAll();
    $paidOrders = $refundedPayments = [];
    $received = $refunded = $outstanding = $unpaidCount = 0;
    foreach ($payments as $payment) {
        $order = $orders[(int) $payment['order_id']] ?? null;
        $actor = $users[(int) $payment['recorded_by']] ?? null;
        demo_verify_condition($order !== null && $order['status'] !== 'cancelled' && !isset($paidOrders[$order['id']])
            && $payment['amount'] === $order['order_total'] && $payment['currency'] === 'MMK'
            && $payment['payment_method'] === 'cash_on_delivery'
            && $payment['receipt_reference'] === 'FM-RCPT-' . str_replace('-', '', $order['order_reference'])
            && $actor !== null && $actor['role'] === 'admin' && (int) $actor['is_active'] === 0
            && (int) $actor['joined'] <= (int) $payment['event_time']
            && (int) $order['placed'] <= (int) $payment['event_time'] && (int) $payment['event_time'] <= $epoch,
            'full COD eligibility and chronology');
        $paidOrders[$order['id']] = true;
        $received += demo_verified_kyat($payment['amount']);
    }
    foreach ($refunds as $refund) {
        $payment = $payments[(int) $refund['payment_id']] ?? null;
        $actor = $users[(int) $refund['recorded_by']] ?? null;
        $amount = demo_verified_kyat($refund['amount']);
        demo_verify_condition($payment !== null && !isset($refundedPayments[$payment['id']]) && $amount > 0
            && $refund['amount'] === $payment['amount'] && $refund['currency'] === $payment['currency']
            && $actor !== null && $actor['role'] === 'admin' && (int) $actor['is_active'] === 0
            && (int) $actor['joined'] <= (int) $refund['event_time'] && (int) $payment['event_time'] <= (int) $refund['event_time']
            && (int) $refund['event_time'] <= $epoch && trim($refund['reason']) !== '', 'full refund eligibility and chronology');
        $refundedPayments[$payment['id']] = true;
        $refunded += $amount;
    }
    foreach ($orders as $order) {
        if ($order['status'] !== 'cancelled' && !isset($paidOrders[$order['id']])) {
            ++$unpaidCount;
            $outstanding += demo_verified_kyat($order['order_total']);
        }
    }
    demo_verify_condition($unpaidCount === 28 && $orderKyat === $cancelledKyat + $received + $outstanding,
        'payment and refund scenarios');
    $messageStatuses = array_fill_keys(['new', 'read', 'archived'], 0);
    $senders = array_column($customers, null, 'email');
    foreach ($pdo->query('SELECT sender_email, status, UNIX_TIMESTAMP(created_at) AS sent,
        UNIX_TIMESTAMP(updated_at) AS changed FROM contact_messages') as $message) {
        demo_verify_condition(isset($senders[$message['sender_email']], $messageStatuses[$message['status']])
            && (int) $senders[$message['sender_email']]['joined'] <= (int) $message['sent']
            && (int) $message['sent'] <= (int) $message['changed'] && (int) $message['changed'] <= $epoch,
            'fictional contact chronology and state');
        ++$messageStatuses[$message['status']];
    }
    demo_verify_condition(min($messageStatuses) > 0, 'contact status scenarios');
    // Independent totals from the approved FDL-07G2 reconciliation.
    demo_verify_condition([$orderKyat, $cancelledKyat, $outstanding, $received, $refunded, $received - $refunded]
        === [292225000, 9420000, 90695000, 192110000, 27725000, 164385000], 'approved MMK scenario totals');
    $stock = demo_verify_stock($pdo, $products, $users, $copies, $orders, $epoch);
    demo_verify_condition([$stock['opening_units'], $stock['deducted_units'], $stock['restored_units'], $stock['manual_added'],
        $stock['manual_removed'], $stock['closing_units']] === [397, 264, 10, 7, 2, 148], 'approved stock flow');
    $cash = cash_activity($pdo);
    demo_verify_condition($cash['state'] === 'ok' && $cash['start'] === null && $cash['received_kyat'] === $received
        && $cash['refund_kyat'] === $refunded && $cash['net_kyat'] === $received - $refunded, 'Cash Activity');
    $orderCounts = dashboard_order_counts($pdo, dashboard_orders_state($pdo));
    $cod = dashboard_cod_totals($pdo, $orderCounts['state']);
    demo_verify_condition($orderCounts === ['state' => 'ok', 'total' => 100] + array_intersect_key($statuses,
        array_flip(['pending', 'processing', 'completed']))
        && dashboard_customer_count($pdo) === ['state' => 'ok', 'count' => 30]
        && dashboard_product_counts($pdo) === ['state' => 'ok', 'active' => $activeProducts, 'out_of_stock' => $outOfStock]
        && dashboard_new_messages($pdo) === ['state' => 'ok', 'count' => $messageStatuses['new']]
        && $cod === ['state' => 'ok', 'unpaid_count' => $unpaidCount, 'unpaid_kyat' => $outstanding,
            'received_count' => count($payments), 'received_kyat' => $received], 'operational Dashboard');

    $analytics = demo_verify_analytics($pdo, $reference, $customers, $orders, $items, $payments, $refunds);
    foreach ([7 => [24, 2, 6, 8865000, 0], 30 => [57, 10, 32, 74030000, 6835000],
        90 => [100, 30, 69, 192110000, 27725000]] as $days => $expected) {
        $period = $analytics[$days];
        demo_verify_condition([$period['orders'], $period['customers'], $period['financial_events'],
            $period['received_kyat'], $period['refunded_kyat']] === $expected, "approved {$days}-day scenario");
    }
    return ['counts' => $counts, 'customers' => ['active' => 30, 'without_orders' => 30 - count($byBuyer)],
        'catalogue' => ['active' => $activeProducts, 'active_out_of_stock' => $outOfStock, 'featured' => $featured],
        'reference_utc' => $reference->format('Y-m-d H:i:s'), 'order_statuses' => $statuses,
        'contact_statuses' => $messageStatuses, 'finance_kyat' => ['orders' => $orderKyat, 'cancelled' => $cancelledKyat,
            'unpaid' => $outstanding, 'received' => $received, 'refunded' => $refunded, 'net' => $received - $refunded],
        'stock' => $stock, 'analytics' => $analytics];
}
