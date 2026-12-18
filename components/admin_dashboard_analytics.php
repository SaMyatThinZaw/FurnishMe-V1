<?php

$range = $analytics['range'];
$dates = $range['dates'];
$orders = $analytics['orders'];
$customers = $analytics['customers'];
$cash = $analytics['cash'];
$products = $analytics['products'];
$dayDate = static fn (string $date): string => (new DateTimeImmutable($date))->format($dateFormat);
$dayLabel = static fn (string $date): string => (new DateTimeImmutable($date))->format(app_locale() === 'my' ? 'd-m' : 'M j');
$linePoints = static function (array $daily, int $ceiling): string {
    $points = [];
    $last = count($daily) - 1;
    foreach (array_values($daily) as $index => $count) {
        $points[] = sprintf('%.3F,%.3F', 2 + 596 * $index / $last, 2 + 116 * (1 - $count / $ceiling));
    }
    return implode(' ', $points);
};
$axisDates = static function (array $dates) use ($dayLabel, $h): void {
    $middle = $dates[intdiv(count($dates) - 1, 2)];
    ?>
    <div class="admin-analytics-axis-dates" aria-hidden="true">
        <span><?= $h($dayLabel($dates[0])) ?></span>
        <span><?= $h($dayLabel($middle)) ?></span>
        <span><?= $h($dayLabel($dates[array_key_last($dates)])) ?></span>
    </div>
    <?php
};
$dailyCounts = static function (array $daily, string $metric) use ($dayDate, $h): void {
    $registrations = $metric === 'registrations';
    ?>
    <details class="admin-analytics-data" data-date-filter>
        <summary><?= locale_html($registrations ? 'analytics_daily_registrations' : 'analytics_daily_orders') ?></summary>
        <?php if ($registrations): ?>
            <p class="admin-dashboard-note"><?= locale_html('dashboard_registration_definition') ?></p>
        <?php endif; ?>
        <?php if (max($daily) === 0): ?>
            <p class="admin-analytics-empty"><?= locale_html($registrations ? 'analytics_no_registrations' : 'analytics_no_orders_period') ?></p>
        <?php endif; ?>
        <div class="admin-analytics-table-scroll" tabindex="0" role="region" aria-label="<?= locale_html($registrations ? 'analytics_daily_registrations' : 'analytics_daily_orders') ?>">
            <table>
                <thead><tr><th scope="col"><?= locale_html('ui_date_yangon') ?></th><th scope="col"><?= locale_html($registrations ? 'analytics_registrations' : 'ui_orders') ?></th></tr></thead>
                <tbody>
                    <?php foreach ($daily as $date => $count): ?>
                        <tr data-active-date="<?= $count > 0 ? 'true' : 'false' ?>"><th scope="row"><?= $h($dayDate($date)) ?></th><td><?= number_format($count) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="admin-analytics-date-controls" data-date-controls hidden>
            <button type="button" data-date-mode="all"><?= locale_html('analytics_show_all_dates') ?></button>
            <button type="button" data-date-mode="active" aria-pressed="true"><?= locale_html('analytics_show_active_dates') ?></button>
        </div>
    </details>
    <?php
};
?>
<section class="admin-analytics" id="business-analytics" aria-labelledby="business-analytics-heading">
    <header class="admin-analytics-header">
        <div>
            <h2 class="admin-dash-title" id="business-analytics-heading"><?= locale_html('ui_business_analytics') ?></h2>
            <p class="admin-dashboard-note" id="admin-analytics-range">
                <?php
                $rangeDate = static fn (DateTimeImmutable $date): string => '<time datetime="' . $h($date->format('Y-m-d'))
                    . '">' . $h($date->format($dateFormat)) . '</time>';
                ?>
                <?= strtr(locale_html('analytics_date_range'), [
                    '{start}' => $rangeDate($range['from']), '{end}' => $rangeDate($range['today']),
                ]) ?>
                <?= locale_html('ui_asia_yangon_today_is_incomplete') ?>
            </p>
        </div>
        <form class="admin-analytics-period" action="<?= $h(app_url('admin/index.php')) ?>#business-analytics" method="get" data-analytics-period>
            <label for="analytics-days"><?= locale_html('ui_reporting_period') ?></label>
            <select id="analytics-days" name="analytics_days" aria-describedby="admin-analytics-range">
                <?php foreach (DASHBOARD_ANALYTICS_PERIODS as $days): ?>
                    <option value="<?= $days ?>"<?= $analytics['days'] === $days ? ' selected' : '' ?>><?= locale_html('analytics_last_days', ['days' => $days]) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="admin-btn admin-btn-secondary admin-btn-compact" type="submit"><?= locale_html('ui_apply_period') ?></button>
            <span class="admin-dashboard-note" role="status" data-analytics-feedback></span>
        </form>
    </header>

    <div class="admin-analytics-grid admin-analytics-totals">
        <?php foreach (['orders' => $orders, 'registrations' => $customers] as $metricId => $metric): ?>
            <article class="admin-panel admin-analytics-total">
                <h3><?= locale_html($metricId === 'registrations' ? 'analytics_customer_registrations' : 'analytics_orders_placed') ?></h3>
                <?php if ($metric === null): ?>
                    <p class="admin-empty"><?= locale_html('ui_period_data_is_temporarily_unavailable') ?></p>
                <?php else: ?>
                    <div class="admin-analytics-total-value">
                        <strong><?= number_format($metric['total']) ?></strong>
                        <svg viewBox="0 0 600 120" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                            <polyline class="admin-analytics-line" points="<?= $h($linePoints($metric['daily'], max(1, max($metric['daily'])))) ?>"/>
                        </svg>
                    </div>
                    <?php if ($metricId === 'registrations'): ?>
                        <?php $dailyCounts($metric['daily'], 'registrations'); ?>
                    <?php endif; ?>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>

    <div class="admin-analytics-grid">
        <article class="admin-panel admin-analytics-card">
            <h3><?= locale_html('ui_order_activity') ?></h3>
            <p class="admin-dashboard-note"><?= locale_html('dashboard_order_activity_definition') ?></p>
            <?php if ($orders === null): ?>
                <p class="admin-empty"><?= locale_html('ui_order_activity_is_temporarily_unavailable') ?></p>
            <?php else: ?>
                <?php $orderCeiling = max(2, 2 * (int) ceil(max($orders['daily']) / 2)); ?>
                <div class="admin-analytics-plot">
                    <div class="admin-analytics-axis-values" aria-hidden="true">
                        <span><?= number_format($orderCeiling) ?></span><span><?= number_format(intdiv($orderCeiling, 2)) ?></span><span>0</span>
                    </div>
                    <svg viewBox="0 0 600 120" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                        <path class="admin-analytics-gridline" d="M0 2H600 M0 60H600 M0 118H600"/>
                        <polyline class="admin-analytics-line" points="<?= $h($linePoints($orders['daily'], $orderCeiling)) ?>"/>
                    </svg>
                    <?php $axisDates($dates); ?>
                </div>
                <?php $dailyCounts($orders['daily'], 'orders'); ?>
            <?php endif; ?>
        </article>

        <article class="admin-panel admin-analytics-card">
            <h3><?= locale_html('ui_order_distribution') ?></h3>
            <p class="admin-dashboard-note"><?= locale_html('dashboard_order_distribution_definition') ?></p>
            <?php if ($orders === null): ?>
                <p class="admin-empty"><?= locale_html('ui_order_distribution_is_temporarily_unavailable') ?></p>
            <?php else: ?>
                <div class="admin-analytics-distribution">
                    <div class="admin-analytics-donut">
                        <svg viewBox="0 0 100 100" aria-hidden="true" focusable="false">
                            <circle class="admin-analytics-ring" cx="50" cy="50" r="39"/>
                            <?php $offset = 0; ?>
                            <?php foreach ($orders['statuses'] as $status => $count): ?>
                                <?php if ($count === 0) continue; ?>
                                <?php $share = 100 * $count / $orders['total']; ?>
                                <circle class="admin-analytics-status-<?= $h($status) ?>" cx="50" cy="50" r="39" pathLength="100"
                                    stroke-dasharray="<?= sprintf('%.6F %.6F', $share, 100 - $share) ?>"
                                    stroke-dashoffset="<?= sprintf('%.6F', -$offset) ?>" transform="rotate(-90 50 50)"/>
                                <?php $offset += $share; ?>
                            <?php endforeach; ?>
                        </svg>
                        <div><strong><?= number_format($orders['total']) ?></strong><span><?= locale_html('ui_total') ?></span></div>
                    </div>
                    <ul class="admin-analytics-legend">
                        <?php foreach ($orders['statuses'] as $status => $count): ?>
                            <li>
                                <span><i class="admin-analytics-status-<?= $h($status) ?>" aria-hidden="true"></i><?= $h(order_status_label($status)) ?></span>
                                <span><strong><?= number_format($count) ?></strong><?php if ($orders['total'] > 0): ?> <small>(<?= number_format(100 * $count / $orders['total'], 1) ?>%)</small><?php endif; ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php if ($orders['total'] === 0): ?>
                    <p class="admin-dashboard-note"><?= locale_html('ui_no_orders_to_distribute') ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </article>

        <article class="admin-panel admin-analytics-card">
            <h3><?= locale_html('ui_cash_activity_trend') ?></h3>
            <p class="admin-dashboard-note"><?= locale_html('dashboard_cash_trend_definition') ?></p>
            <?php if ($cash === null): ?>
                <p class="admin-empty"><?= locale_html('ui_period_cash_activity_is_temporarily_unavailable') ?></p>
            <?php else: ?>
                <?php
                $startDate = $cash['start']?->format('Y-m-d');
                $buckets = [];
                $peak = 0;
                $dayWidth = 600 / count($dates);
                $x = 0;
                foreach (array_chunk($dates, $analytics['days'] === 7 ? 1 : 7) as $bucketDates) {
                    $width = $dayWidth * count($bucketDates);
                    $bucket = ['x' => $x, 'width' => $width, 'receipts' => 0, 'refunds' => 0, 'untracked' => false];
                    foreach ($bucketDates as $date) {
                        $bucket['untracked'] = $bucket['untracked'] || ($startDate !== null && $date < $startDate);
                        $bucket['receipts'] += $cash['daily'][$date]['cod_payment'] ?? 0;
                        $bucket['refunds'] += $cash['daily'][$date]['customer_refund'] ?? 0;
                    }
                    $peak = max($peak, $bucket['receipts'], $bucket['refunds']);
                    $buckets[] = $bucket;
                    $x += $width;
                }
                $step = 2 * 10 ** max(0, strlen((string) $peak) - 2);
                $ceiling = max(100, $step * intdiv($peak + $step - 1, $step));
                ?>
                <?php if ($startDate !== null && $startDate > $dates[0]): ?>
                    <p class="admin-analytics-coverage"><?= locale_html('analytics_cash_coverage', ['date' => $cash['start']->format($dateFormat)]) ?></p>
                <?php endif; ?>
                <dl class="admin-analytics-cash-legend">
                    <div><dt><i class="admin-analytics-receipts" aria-hidden="true"></i><?= locale_html('ui_cod_receipts') ?></dt><dd><?= $h(localized_kyat($cash['totals']['cod_payment'])) ?></dd></div>
                    <div><dt><i class="admin-analytics-refunds" aria-hidden="true"></i><?= locale_html('ui_customer_refunds_c11d294b') ?></dt><dd><?= $h(localized_kyat($cash['totals']['customer_refund'])) ?></dd></div>
                </dl>
                <?php if ($analytics['days'] !== 7): ?>
                    <p class="admin-dashboard-note"><?= locale_html('ui_bars_group_up_to_seven_days_from_the_first_selected_date') ?></p>
                <?php endif; ?>
                <div class="admin-analytics-plot">
                    <div class="admin-analytics-axis-values" aria-hidden="true">
                        <span><?= $h(localized_kyat($ceiling)) ?></span>
                        <span><?= $h(localized_kyat(intdiv($ceiling, 2))) ?></span><span><?= $h(localized_kyat(0)) ?></span>
                    </div>
                    <svg viewBox="0 0 600 120" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                        <?php foreach ($buckets as $bucket): ?>
                            <?php if ($bucket['untracked']): ?>
                                <rect class="admin-analytics-untracked" x="<?= sprintf('%.3F', $bucket['x']) ?>" y="2" width="<?= sprintf('%.3F', $bucket['width']) ?>" height="116"/>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <path class="admin-analytics-gridline" d="M0 2H600 M0 60H600 M0 118H600"/>
                        <?php foreach ($buckets as $bucket): ?>
                            <?php
                            $barWidth = .29 * $bucket['width'];
                            $inX = $bucket['x'] + .19 * $bucket['width'];
                            $outX = $bucket['x'] + .52 * $bucket['width'];
                            $inHeight = 116 * $bucket['receipts'] / $ceiling;
                            $outHeight = 116 * $bucket['refunds'] / $ceiling;
                            ?>
                            <rect class="admin-analytics-receipts" x="<?= sprintf('%.3F', $inX) ?>" y="<?= sprintf('%.3F', 118 - $inHeight) ?>" width="<?= sprintf('%.3F', $barWidth) ?>" height="<?= sprintf('%.3F', $inHeight) ?>"/>
                            <rect class="admin-analytics-refunds" x="<?= sprintf('%.3F', $outX) ?>" y="<?= sprintf('%.3F', 118 - $outHeight) ?>" width="<?= sprintf('%.3F', $barWidth) ?>" height="<?= sprintf('%.3F', $outHeight) ?>"/>
                        <?php endforeach; ?>
                    </svg>
                    <?php $axisDates($dates); ?>
                </div>
                <details class="admin-analytics-data" data-date-filter>
                    <summary><?= locale_html('ui_daily_cash_activity_data') ?></summary>
                    <?php if ($cash['events'] === 0): ?>
                        <p class="admin-analytics-empty"><?= locale_html('analytics_no_cash_activity') ?></p>
                    <?php endif; ?>
                    <div class="admin-analytics-table-scroll" tabindex="0" role="region" aria-label="<?= locale_html('ui_daily_cash_activity_data') ?>">
                        <table>
                            <thead><tr><th scope="col"><?= locale_html('ui_date_yangon') ?></th><th scope="col"><?= locale_html('ui_receipts_mmk') ?></th><th scope="col"><?= locale_html('ui_refunds_mmk') ?></th></tr></thead>
                            <tbody>
                                <?php foreach ($dates as $date): ?>
                                    <?php $dayCash = ($cash['daily'][$date] ?? []) + ['cod_payment' => 0, 'customer_refund' => 0];
                                    $activeDate = $dayCash['cod_payment'] > 0 || $dayCash['customer_refund'] > 0; ?>
                                    <tr data-active-date="<?= $activeDate ? 'true' : 'false' ?>">
                                        <th scope="row"><?= $h($dayDate($date)) ?></th>
                                        <?php if ($startDate !== null && $date < $startDate): ?>
                                            <td colspan="2"><?= locale_html('ui_untracked') ?></td>
                                        <?php else: ?>
                                            <td><?= $h(localized_kyat($dayCash['cod_payment'])) ?></td>
                                            <td><?= $h(localized_kyat($dayCash['customer_refund'])) ?></td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="admin-analytics-date-controls" data-date-controls hidden>
                        <button type="button" data-date-mode="all"><?= locale_html('analytics_show_all_dates') ?></button>
                        <button type="button" data-date-mode="active" aria-pressed="true"><?= locale_html('analytics_show_active_dates') ?></button>
                    </div>
                </details>
            <?php endif; ?>
        </article>

        <article class="admin-panel admin-analytics-card">
            <h3><?= locale_html('dashboard_top_products') ?></h3>
            <p class="admin-dashboard-note"><?= locale_html('dashboard_top_products_definition') ?></p>
            <?php if ($products === null): ?>
                <p class="admin-empty"><?= locale_html('ui_product_rankings_are_temporarily_unavailable') ?></p>
            <?php elseif ($products === []): ?>
                <p class="admin-empty"><?= locale_html('ui_no_completed_orders_with_product_units_in_this_period') ?></p>
            <?php else: ?>
                <ol class="admin-analytics-products">
                    <?php $mostUnits = max(1, (int) $products[0]['units']); ?>
                    <?php foreach ($products as $product): ?>
                        <?php $units = (int) $product['units']; ?>
                        <li>
                            <div><strong><?= $h(catalogue_text($product, 'product_name')) ?></strong><span class="admin-analytics-product-sku"><?= $h($product['sku']) ?></span></div>
                            <span class="admin-analytics-units"><?= locale_html($units === 1 ? 'dashboard_units_one' : 'dashboard_units_many', ['count' => number_format($units)]) ?></span>
                            <div class="admin-analytics-product-track" aria-hidden="true"><span style="width: <?= sprintf('%.3F', 100 * $units / $mostUnits) ?>%"></span></div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </article>
    </div>
</section>
