<?php

declare(strict_types=1);

require_once __DIR__ . '/cart.php';
require_once __DIR__ . '/cashbook_dates.php';
require_once __DIR__ . '/refunds.php';

// Cash Activity reads recorded COD receipts and refunds. The singleton Cashbook
// header supplies the optional tracking boundary for this read-only view.
const CASH_ACTIVITY_TYPES = ['cod_payment' => 'COD Payment', 'customer_refund' => 'Customer Refund'];
const CASH_ACTIVITY_FILTERS = ['' => 'All', 'cod_payment' => 'COD Payments', 'customer_refund' => 'Customer Refunds'];

/** Read the Yangon tracking date and its UTC boundary from the singleton Cashbook header. */
function cash_activity_tracking_start(PDO $pdo): ?DateTimeImmutable
{
    $headers = $pdo->query('SELECT id, currency, business_timezone, start_date, start_at_utc, UTC_TIMESTAMP(0) AS as_of_utc
        FROM cashbooks LIMIT 2')->fetchAll(PDO::FETCH_ASSOC);
    if ($headers === []) {
        return null;
    }

    $header = $headers[0];
    $start = cashbook_setup_start_utc($header['start_date']);
    if (count($headers) !== 1 || (string) $header['id'] !== '1' || $header['currency'] !== 'MMK'
        || $header['business_timezone'] !== CASHBOOK_BUSINESS_TIMEZONE
        || $header['start_at_utc'] !== $start->format('Y-m-d H:i:s')
        || $start > cashbook_read_utc_instant($header['as_of_utc'])) {
        throw new InvalidArgumentException('Invalid Cash Activity tracking start.');
    }
    return $start;
}

/**
 * Read payment and refund events in one statement snapshot.
 * The tracking boundary limits totals. History still includes earlier COD events.
 * Invalid event data makes the report unavailable so incomplete totals stay hidden.
 */
function cash_activity(PDO $pdo, string $type = '', int $page = 1, int $pageSize = 5): array
{
    try {
        $start = cash_activity_tracking_start($pdo);
        $startEpoch = $start?->getTimestamp();
        // paid_at is TIMESTAMP, so take its epoch directly. Payout DATETIME is stored in UTC.
        $events = $pdo->query("
            SELECT 'cod_payment' AS entry_type, p.id AS event_id, UNIX_TIMESTAMP(p.paid_at) AS event_epoch,
                UNIX_TIMESTAMP(p.paid_at) AS paid_epoch, UNIX_TIMESTAMP() AS now_epoch,
                o.id AS order_id, o.order_reference, p.amount, p.currency, p.payment_method,
                p.amount AS payment_amount, p.currency AS payment_currency, o.order_total, o.currency AS order_currency, NULL AS payout_utc, NULL AS description
            FROM order_payments p LEFT JOIN orders o ON o.id = p.order_id
            UNION ALL
            SELECT 'customer_refund', r.id, TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', r.paid_out_at_utc),
                UNIX_TIMESTAMP(p.paid_at), UNIX_TIMESTAMP(),
                o.id, o.order_reference, r.amount, r.currency, p.payment_method,
                p.amount, p.currency, o.order_total, o.currency, r.paid_out_at_utc, r.reason
            FROM order_refunds r LEFT JOIN order_payments p ON p.id = r.payment_id
            LEFT JOIN orders o ON o.id = p.order_id
            ORDER BY event_epoch DESC, entry_type DESC, event_id DESC
        ");

        $totals = ['cod_payment' => 0, 'customer_refund' => 0];
        $rows = [];
        $pageEnd = (max(1, $page) - 1) * $pageSize + $pageSize;
        $matches = 0;
        while ($event = $events->fetch(PDO::FETCH_ASSOC)) {
            $eventType = $event['entry_type'];
            $epoch = (int) $event['event_epoch'];
            $paidEpoch = (int) $event['paid_epoch'];
            $refund = $eventType === 'customer_refund';
            $amount = decimal_to_kyat($event['amount']);
            if ($amount < 0 || $paidEpoch < 1 || $epoch < $paidEpoch || $epoch > (int) $event['now_epoch']
                || $event['payment_method'] !== 'cash_on_delivery' || $event['currency'] !== 'MMK'
                || !cod_payment_matches_order(['amount' => $event['payment_amount'], 'currency' => $event['payment_currency'],
                    'payment_method' => $event['payment_method']], ['order_total' => $event['order_total'], 'currency' => $event['order_currency']])
                || (int) $event['order_id'] < 1 || trim((string) $event['order_reference']) === ''
                || ($refund && ($amount < 1 || $amount !== decimal_to_kyat($event['payment_amount'])
                    || $epoch !== cashbook_read_utc_instant($event['payout_utc'])->getTimestamp()))) {
                throw new InvalidArgumentException('Invalid recorded COD event.');
            }
            if ($startEpoch === null || $epoch >= $startEpoch) {
                $totals[$eventType] = checked_total_add($totals[$eventType], $amount, REPORT_TOTAL_MAX_KYAT);
            }
            if ($type === '' || $type === $eventType) {
                // Keep the requested page or the last available page if the request is out of range.
                if ($matches < $pageEnd) {
                    if ($matches % $pageSize === 0) {
                        $rows = [];
                    }
                    $event['amount_kyat'] = $amount;
                    $rows[] = $event;
                }
                $matches++;
            }
        }

        $pages = max(1, (int) ceil($matches / $pageSize));
        $page = min(max(1, $page), $pages);
        $timezone = cashbook_business_timezone();
        foreach ($rows as &$row) {
            $row['occurred_at'] = (new DateTimeImmutable('@' . (int) $row['event_epoch']))->setTimezone($timezone);
        }
        unset($row);

        return [
            'state' => 'ok',
            'page' => $page,
            'pages' => $pages,
            'start' => $start?->setTimezone($timezone),
            'received_kyat' => $totals['cod_payment'],
            'refund_kyat' => $totals['customer_refund'],
            'net_kyat' => $totals['cod_payment'] - $totals['customer_refund'],
            'rows' => $rows,
            'has_next' => $page < $pages,
        ];
    } catch (PDOException | InvalidArgumentException | OverflowException $exception) {
        error_log('Cash Activity query failed: ' . $exception->getMessage());
        return ['state' => 'unavailable'];
    }
}

/** Bounded daily MMK totals for the Dashboard, using its caller's read-only snapshot. */
function cash_activity_daily_totals(PDO $pdo, DateTimeImmutable $from, DateTimeImmutable $until): array
{
    $start = cash_activity_tracking_start($pdo)?->setTimezone(cashbook_business_timezone());
    $coveredFrom = $start !== null && $start > $from ? $start : $from;
    // Match PHP trim() for references. Remove NUL from the value because MariaDB 10.4
    // treats a literal NUL in the regex pattern as its terminator.
    $statement = $pdo->prepare(<<<'SQL'
        SELECT 'cod_payment' AS entry_type, DATE(p.paid_at) AS business_date,
            COUNT(*) AS event_count, SUM(p.amount) AS amount,
            SUM(CASE WHEN BINARY p.currency = 'MMK' AND p.payment_method = 'cash_on_delivery'
                AND p.amount >= 0 AND UNIX_TIMESTAMP(p.paid_at) > 0
                AND BINARY o.currency = 'MMK' AND p.amount = o.order_total
                AND p.amount BETWEEN 0 AND 9999999999 AND p.amount = TRUNCATE(p.amount, 0)
                AND o.id > 0 AND REPLACE(o.order_reference, CHAR(0), '') REGEXP CONCAT('[^', CHAR(32, 9, 10, 13, 11), ']')
                THEN 0 ELSE 1 END) AS invalid_count
        FROM order_payments p LEFT JOIN orders o ON o.id = p.order_id
        WHERE p.paid_at >= :payment_from AND p.paid_at < :payment_until
        GROUP BY DATE(p.paid_at)
        UNION ALL
        SELECT 'customer_refund', DATE(CONVERT_TZ(r.paid_out_at_utc, '+00:00', @@session.time_zone)),
            COUNT(*), SUM(r.amount),
            SUM(CASE WHEN BINARY r.currency = 'MMK' AND BINARY p.currency = 'MMK'
                AND p.payment_method = 'cash_on_delivery' AND r.amount > 0 AND r.amount = p.amount
                AND UNIX_TIMESTAMP(p.paid_at) > 0
                AND TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', r.paid_out_at_utc) >= UNIX_TIMESTAMP(p.paid_at)
                AND BINARY o.currency = 'MMK' AND p.amount = o.order_total
                AND p.amount BETWEEN 0 AND 9999999999 AND p.amount = TRUNCATE(p.amount, 0)
                AND o.id > 0 AND REPLACE(o.order_reference, CHAR(0), '') REGEXP CONCAT('[^', CHAR(32, 9, 10, 13, 11), ']')
                THEN 0 ELSE 1 END)
        FROM order_refunds r LEFT JOIN order_payments p ON p.id = r.payment_id
        LEFT JOIN orders o ON o.id = p.order_id
        WHERE r.paid_out_at_utc >= :refund_from AND r.paid_out_at_utc < :refund_until
        GROUP BY DATE(CONVERT_TZ(r.paid_out_at_utc, '+00:00', @@session.time_zone))
        SQL);
    // TIMESTAMP parameters use the database session's Yangon clock. Refund DATETIME is UTC.
    $statement->execute([
        'payment_from' => $coveredFrom->format('Y-m-d H:i:s'),
        'payment_until' => $until->format('Y-m-d H:i:s.u'),
        'refund_from' => $coveredFrom->setTimezone(cashbook_utc_timezone())->format('Y-m-d H:i:s'),
        'refund_until' => $until->setTimezone(cashbook_utc_timezone())->format('Y-m-d H:i:s.u'),
    ]);

    $daily = [];
    $totals = array_fill_keys(array_keys(CASH_ACTIVITY_TYPES), 0);
    $events = 0;
    foreach ($statement as $row) {
        if ((int) $row['invalid_count'] !== 0) {
            throw new InvalidArgumentException('Invalid recorded COD event in analytics period.');
        }
        $type = $row['entry_type'];
        $amount = decimal_to_kyat($row['amount'], REPORT_TOTAL_MAX_KYAT);
        $daily[$row['business_date']][$type] = $amount;
        $totals[$type] = checked_total_add($totals[$type], $amount, REPORT_TOTAL_MAX_KYAT);
        $events += (int) $row['event_count'];
    }

    return ['start' => $start, 'daily' => $daily, 'totals' => $totals, 'events' => $events];
}
