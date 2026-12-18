# Dashboard Business Analytics

Administrators can choose the last 7, 30 or 90 days below the Dashboard's
operational sections. The default is 30 days. The range starts at midnight in
Asia/Yangon and includes today and the preceding calendar days. Today is
incomplete. The database clock provides the exclusive cutoff for future events.
Needs Attention, Recent Orders, Cash at a Glance and Total Customers retain
their existing scope when this selection changes.

| View | Definition |
| --- | --- |
| Orders placed and Order Activity | Counts placed orders by `orders.created_at` across all fulfilment and payment outcomes. Dates without placements show zero. |
| Customer registrations | Counts stored `customer` accounts by `users.created_at`, including inactive accounts and customers without orders or messages. A person can have multiple accounts. Registration refers to the stored account record and availability of past registrations depends on the records retained. |
| Order Distribution | Shows the current pending, processing, completed and cancelled statuses for the same placed-order cohort, with counts and rounded percentages. |
| Cash Activity Trend | Shows recorded MMK COD receipts by payment date and full refunds by payout date. The chart uses daily bars for 7 days and consecutive groups of up to seven days for the longer periods. The daily table retains the exact amounts. Pre-tracking dates are marked untracked when there is a tracking header. A fresh installation with no header uses the available recorded history. Manual Cashbook activity is outside this measure. |
| Top 5 Products | Groups gross ordered units from currently completed orders by stored product ID, including fully refunded completed orders. Labels come from the most recent item snapshot in the cohort, with order ID breaking equal timestamps. Units rank descending and equal quantities sort by product ID ascending. Catalogue changes and activation do not affect inclusion. |

The Dashboard uses the existing MariaDB session offset for order, account
and payment `TIMESTAMP`s. Refund payout `DATETIME`s are filtered in UTC before
grouping them by Yangon date. Cash uses the approved tracking boundary and exact
DECIMAL sums that the shared money contract converts to checked whole-kyat integers.
Invalid or unsupported currency records within the tracked range make the trend
unavailable. Cash Activity history retains its own full-history validation scope.

The analytics helper performs bounded, prepared grouped reads in one read-only
snapshot. Order counts and status distribution come from the same grouped result.
The product ranking uses a window aggregate and returns five snapshot rows at
most. There is no separate data endpoint. The Dashboard checks the current
account's Admin role and activation before querying, sends `Cache-Control:
no-store`, and renders aggregated counts and product snapshots. Failures show
an unavailable message on affected panels.

The charts use inline SVG and CSS. Daily data is available in keyboard-operable
expandable tables, and the doughnut legend and product list show exact counts.
Changing the selector submits a standard GET to the same Dashboard, with a
manual Apply period button available when JavaScript is disabled.
See [testing instructions](testing.md#dashboard-business-analytics).
