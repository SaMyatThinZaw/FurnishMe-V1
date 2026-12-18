<?php

declare(strict_types=1);

require_once __DIR__ . '/cash_activity.php';
require_once __DIR__ . '/orders.php';

const DASHBOARD_ANALYTICS_PERIODS = [7, 30, 90];

function dashboard_analytics_period(mixed $input): int
{
    return match ($input) {
        '7' => 7,
        '90' => 90,
        default => 30,
    };
}

function dashboard_analytics_range(int $days, DateTimeImmutable $asOf): array
{
    $until = $asOf->setTimezone(cashbook_business_timezone());
    $today = $until->setTime(0, 0);
    $from = $today->modify('-' . ($days - 1) . ' days');
    $dates = [];
    for ($date = $from; $date <= $today; $date = $date->modify('+1 day')) {
        $dates[] = $date->format('Y-m-d');
    }

    return ['from' => $from, 'today' => $today, 'until' => $until, 'dates' => $dates];
}

function dashboard_analytics_rows(PDO $pdo, string $query, array $range): array
{
    $statement = $pdo->prepare($query);
    $statement->execute([
        'from' => $range['from']->format('Y-m-d H:i:s'),
        'until' => $range['until']->format('Y-m-d H:i:s.u'),
    ]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function dashboard_analytics_orders(PDO $pdo, array $range): array
{
    $daily = array_fill_keys($range['dates'], 0);
    $statuses = array_fill_keys(array_keys(ORDER_STATUS_LABELS), 0);
    foreach (dashboard_analytics_rows($pdo, <<<'SQL'
        SELECT DATE(created_at) AS business_date, status, COUNT(*) AS total
        FROM orders
        WHERE created_at >= :from AND created_at < :until
        GROUP BY DATE(created_at), status
        SQL, $range) as $row) {
        if (!isset($statuses[$row['status']])) {
            throw new UnexpectedValueException('Unrecognized order status.');
        }
        $count = (int) $row['total'];
        $daily[$row['business_date']] += $count;
        $statuses[$row['status']] += $count;
    }

    return ['daily' => $daily, 'statuses' => $statuses, 'total' => array_sum($daily)];
}

function dashboard_analytics_registrations(PDO $pdo, array $range): array
{
    $daily = array_fill_keys($range['dates'], 0);
    foreach (dashboard_analytics_rows($pdo, <<<'SQL'
        SELECT DATE(created_at) AS business_date, COUNT(*) AS total
        FROM users
        WHERE role = 'customer' AND created_at >= :from AND created_at < :until
        GROUP BY DATE(created_at)
        SQL, $range) as $row) {
        $daily[$row['business_date']] = (int) $row['total'];
    }

    return ['daily' => $daily, 'total' => array_sum($daily)];
}

function dashboard_analytics_products(PDO $pdo, array $range): array
{
    // Rank product IDs by gross units and label each one with its latest qualifying snapshot.
    return dashboard_analytics_rows($pdo, <<<'SQL'
        SELECT product_name_en, product_name_my, sku, units
        FROM (
            SELECT i.product_id, i.product_name_en, i.product_name_my, i.sku,
                SUM(i.quantity) OVER (PARTITION BY i.product_id) AS units,
                ROW_NUMBER() OVER (PARTITION BY i.product_id ORDER BY o.created_at DESC, o.id DESC) AS snapshot_rank
            FROM orders o
            JOIN order_items i ON i.order_id = o.id
            WHERE o.status = 'completed' AND o.created_at >= :from AND o.created_at < :until
        ) AS ranked
        WHERE snapshot_rank = 1
        ORDER BY units DESC, product_id ASC
        LIMIT 5
        SQL, $range);
}

function dashboard_analytics_metric(string $metric, callable $read): ?array
{
    try {
        return $read();
    } catch (PDOException | InvalidArgumentException | UnexpectedValueException | OverflowException $exception) {
        error_log('Admin analytics ' . $metric . ' unavailable (' . get_class($exception) . ' ' . $exception->getCode() . ').');
        return null;
    }
}

/** Owns a read-only snapshot of related metrics over Yangon calendar days. */
function dashboard_analytics(PDO $pdo, mixed $input): array
{
    $days = dashboard_analytics_period($input);
    $metrics = dashboard_analytics_metric('snapshot', static function () use ($pdo, $days): array {
        // Match related aggregates to a single snapshot and use the database clock for the future cutoff.
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $pdo->beginTransaction();
        try {
            $databaseNow = $pdo->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
            $asOf = is_string($databaseNow)
                ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $databaseNow, cashbook_utc_timezone())
                : false;
            if ($asOf === false) {
                throw new UnexpectedValueException('Analytics clock is unavailable.');
            }
            $range = dashboard_analytics_range($days, $asOf);
            $result = [
                'range' => $range,
                'orders' => dashboard_analytics_metric('orders', fn () => dashboard_analytics_orders($pdo, $range)),
                'customers' => dashboard_analytics_metric('registrations', fn () => dashboard_analytics_registrations($pdo, $range)),
                'cash' => dashboard_analytics_metric('cash activity', fn () => cash_activity_daily_totals($pdo, $range['from'], $range['until'])),
                'products' => dashboard_analytics_metric('products', fn () => dashboard_analytics_products($pdo, $range)),
            ];
            $pdo->commit();
            return $result;
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    });

    return ['days' => $days] + ($metrics ?? [
        'range' => dashboard_analytics_range($days, new DateTimeImmutable()),
        'orders' => null,
        'customers' => null,
        'cash' => null,
        'products' => null,
    ]);
}
