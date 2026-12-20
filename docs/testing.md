# Testing FurnishMe

Run the commands from the repository root with 64-bit PHP. Set
`error_reporting=-1` to keep PHP diagnostics visible. Use PHP 8.2 and 8.5
when checking cross-version compatibility. Classes below describe what each
test actually exercises.

## A. Offline logic and fixture contracts

These commands use local source or synthetic data and open no database
connection. The foundation suite uses its own temporary configuration,
sessions and counter files. Its intentional session-write failures emit warnings.
Enable GD with JPEG, PNG and WebP in the CLI configuration inherited by the
catalogue suite and its decoder subprocess.

```powershell
php -d error_reporting=-1 tests/test-installation-profiles.php
php -d error_reporting=-1 tests/test-evaluation-recovery.php
php -d error_reporting=-1 tests/test-category-csv.php
php -d error_reporting=-1 tests/test-category-csv-recovery.php
php -d error_reporting=-1 tests/test-product-csv.php
php -d error_reporting=-1 tests/test-mmk-money.php
php -d error_reporting=-1 tests/test-catalogue-validation.php
php -d error_reporting=-1 tests/test-catalogue-identifiers.php
php -d error_reporting=-1 tests/test-catalogue-localization.php
php -d error_reporting=-1 tests/test-image-optimization.php
php -d error_reporting=-1 tests/test-checkout-cart-intents.php
php -d error_reporting=-1 tests/test-order-document-timestamps.php
php -d error_reporting=-1 tests/test-foundation-security.php
php -d error_reporting=-1 tests/test-order-refunds.php
php -d error_reporting=-1 tests/test-stock-adjustments.php list
php -d error_reporting=-1 tests/test-stock-adjustments.php schema-sql schema
php -d error_reporting=-1 tests/test-stock-adjustments.php schema-sql migration
```

The image optimization suite requires GD with JPEG, PNG and WebP support and
the PHP EXIF extension. Run it in a disposable source copy or container; it
creates synthetic images only in a private temporary directory. It checks the
conversion worker, dimensions, transparency, JPEG orientation and exclusive
publication, but does not replace real Admin HTTP or browser verification.

For interface localization, test both preferences in one disposable browser
session. Check that Account Settings and Admin order documents use the Admin
locale, including when returning from the storefront. Verify the route,
query filters, cart and CSV operation reference across language switches.
Record the installed Myanmar font and distinguish viewport emulation from
physical devices.

The installation profile check verifies the empty owner-only Clean contract.
The evaluation recovery check uses private temporary files to exercise
automatic key creation and reuse, concurrency, and an interrupted handoff.
The document timestamp check uses synthetic Yangon order and payment times,
a UTC refund that crosses midnight in Yangon, and invalid-value fallbacks.

Verify the bundled storefront media from the repository root in PowerShell.
The [media provenance manifest](media-provenance.csv) includes the generated
assets and retained branding.

```powershell
Import-Csv docs/media-provenance.csv | ForEach-Object {
    $hash = Get-FileHash -LiteralPath $_.path -Algorithm SHA256 -ErrorAction Stop
    if ($hash.Hash -ne $_.sha256) { throw "Media hash mismatch for $($_.path)" }
}
```

For guarded live Product CSV checks, prepare a dedicated disposable installation
as described in the [Product import guide](product-csv-import.md). Use synthetic
rows and verify the endpoint and data directory before writes.

The following recovery suite requires Node.js and exercises simulated JavaScript
request recovery using fixture DOM and network stand-ins; it does not run a real
browser or connect to MariaDB.

```powershell
node --test tests/test-cart-request-recovery.mjs
```

## B. Isolated loopback HTTP

These suites copy source into temporary fixtures. Their servers bind to
loopback and use generated fixture configuration and PDO stand-ins. Enable
the cURL extension for Stock Admin UI.

```powershell
php -d error_reporting=-1 tests/test-cashbook-ui.php
php -d error_reporting=-1 tests/test-stock-admin-ui.php
```

The delivery envelope regression requires Python 3 and a PHP CLI executable.
It runs a temporary loopback PHP server and the real size gate without a database;
pass the PHP executable path when it is not on `PATH`.

```powershell
python tests/test-delivery-envelope.py C:/xampp/php/php.exe
```

## C. Disposable MariaDB integration

Use a fresh loopback-only MariaDB instance with a separate data directory,
credentials and synthetic rows. Verify its port, canonical data directory,
database name and grants before writes. Only operate on the named fixture.

- **Delivery and concurrency.** Copy the project to a disposable workspace and
  create that copy's `config/config.local.php` with the verified lab settings.
  Run `php -d error_reporting=-1 tests/test-order-delivery.php --isolated`
  **from the clone**. The provisioner must be able to create and drop the
  harness's random `furnishme_delivery_test_*` schema and observe InnoDB lock
  waits. The launcher without `--isolated` prints usage without opening configuration.
- **Stock adjustments.** In the lab, provision an empty database such as
  `furnishme_stock_test_demo` with the DDL rendered by one of the Class A
  `schema-sql` commands. Use separate databases for the two variants. Set the
  five `FM_TEST_DB_HOST`, `FM_TEST_DB_PORT`, `FM_TEST_DB_NAME`,
  `FM_TEST_DB_USER`, and `FM_TEST_DB_PASSWORD` variables for the restricted
  fixture account and run `php tests/test-stock-adjustments.php check-config`.
  Then run
  `php -d error_reporting=-1 tests/test-stock-adjustments.php run --ack-disposable=furnishme_stock_test_demo`.
  The acknowledgment must match the configured name. See
  `php tests/test-stock-adjustments.php --help` for exact grants and the
  special-name guard. The normal prefix avoids reading application config.
- **Admin Customers.** Use a dedicated disposable installation with the restricted
  runtime login. Add synthetic active and inactive customers, including a newly
  registered account with no orders or messages, and a separate administrator.
  With over 20 customers and several tied registration timestamps, check every page
  starts in descending registration and ID order and the Dashboard total matches
  the unfiltered directory. Check username, email and ID search, literal `%` and
  `_`, and combining a search with the status filter. Check empty and filtered
  no-results states, and verify a guest is redirected and a customer receives 403.
  To check the query failure state, use a separate lab login with access to
  `users.id`, `role` and `is_active` only, so admin authorization succeeds but
  the directory cannot read the remaining fields.
  Check automatic search after typing, immediate status changes, combined filters,
  clearing, pagination and error feedback. Disable JavaScript and verify Search.
- **Product upload (also B).** Provision a sibling `site` and `data`
  directory in the lab. Provision synthetic administrator `p40c3-upload-admin`,
  category ID 1 and product ID 1 with SKU `P40C3-EDIT-FIXTURE` and stock 4.
  Configure the site with the restricted web runtime login. Set `FM_UPLOAD_TEST_PASSWORD`
  to the synthetic administrator password in the process environment. Run
  `php -d error_reporting=-1 tests/test-product-upload.php C:/Labs/furnishme/site C:/Labs/furnishme/data`
  with the actual disposable paths. The harness verifies the loopback port, lab
  schema and data directory before writing and starts its own HTTP server.

## D. Browser verification

These are the Class B suites with a Chromium executable argument. Use a
local installation of Chrome or Chromium and the dedicated fixture profiles
created by the harnesses.

For instructor acceptance, use a new isolated
[populated Docker evaluation](docker-installation.md) from the reviewed source.
After creating the Administrator, generate the sample data locally and retrieve
the five Customer logins from a separate maintenance container using the
automatically stored recovery key. Check the Home slides and category icons,
Shop and product details at desktop and mobile widths. Inspect the responsive
image requests and verify that all 38 fixture image paths were assigned by
generation. The bundled imagery requires no overlay or image service setup.

For Admin Customers, use the disposable installation above and separate browser
profiles for administrators and customers. At desktop and mobile widths, check
the directory columns or labeled record cards, keyboard navigation, and the active
Customers link below Orders with the sidebar expanded, collapsed and opened as a
mobile menu.

```powershell
php -d error_reporting=-1 tests/test-cashbook-ui.php 'C:/Program Files/Google/Chrome/Application/chrome.exe'
php -d error_reporting=-1 tests/test-stock-admin-ui.php 'C:/Program Files/Google/Chrome/Application/chrome.exe'
```

## Dashboard Business Analytics

Use the isolated MariaDB and loopback HTTP setup above. Before loading synthetic
rows, sign in with a synthetic Admin and check the empty counts and charts.
Seed placements and customer registrations on both sides of each 7-, 30- and
90-day Yangon boundary, including zero days, inactive accounts, an Admin
and a future-dated row. Check the daily table, total and fulfilment legend for
each option against independent counts. Keep the operational Dashboard metrics
in view and compare them across periods.

Record synthetic whole-kyat MMK COD payments and full refunds on different dates from the
orders, with payouts on both sides of 17:30 UTC. Compare the daily table and
totals with Cash Activity records filtered independently to the selected dates
and the tracking boundary. Verify that untracked dates are marked, unpaid orders
and manual ledger entries contribute no cash, and a scoped malformed or mixed
currency event shows an unavailable trend. Include historical snapshots,
inactive products, tied quantities and a fully refunded completed order in
the ranking fixture.

Test the Admin route as a guest, Customer, active Admin and with a session
whose Admin role or activation was revoked after login. The column-limited
fixture account under Admin Customers can also verify that registration
aggregation fails independently. Pass malformed and array-valued
`analytics_days` filters and confirm the 30-day default. Run `EXPLAIN` against the
bounded selects with the runtime account on disposable synthetic data.

In Chromium check 1440, 1280, 900, 768, 390 and 320 px. Use the period selector
and expand the daily tables with the keyboard. Verify the visible date range,
axes, legends, loading and unavailable states, and check for page overflow.
With JavaScript disabled, change the period and submit with Apply period.
For focused operational regressions, use the Cash Activity and Stock Admin UI
suites above and verify the Customers filters over the same real HTTP fixture.


## Clean MMK acceptance

On each verified disposable target, confirm the default install has one active
owner and zero business records before granting runtime access. With the
restricted account, read only the marker identity and test a missing,
incomplete, inaccessible or wrong-profile marker. Include a legacy USD
catalogue with zero orders. Check for a controlled 503 on business routes,
JSON on async cart requests and an independent logout.

Use the native product form, an async cart update and a no-JavaScript form
submission. Reprice before checkout and after placement to check authoritative
totals and immutable snapshots. Verify the 50-line ceiling after replay
lookup, the independent order value limit and rollback. Reconcile COD, full
refunds, exact totals and Yangon date boundaries. Repeat scoped activity and
ranking checks after running the approved evaluation scenario on its own
designated target.
