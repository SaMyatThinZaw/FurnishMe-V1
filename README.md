# FurnishMe V1.0

FurnishMe is a locally installable furniture storefront and administration system for a GitHub portfolio. It uses whole-kyat MMK, Cash on Delivery and Yangon business dates. The storefront defaults to Myanmar and Admin defaults to English. Each area has its own language preference.

- **Guests** browse the catalogue, build a session cart, send contact messages and register or sign in.
- **Customers** manage their profile, check out by COD, view their own orders and print summaries and receipts. They can edit delivery details while an order is pending and unpaid.
- **Administrators** manage products, categories and stock, import catalogue CSVs, review customers and messages, progress orders, record received COD and completed full cash refunds, and review Cash Activity and Business Analytics.

## Install locally

Use the [Docker guide](docs/docker-installation.md) or the [conventional PHP and XAMPP guide](docs/database-installation.md). Both use a dedicated empty MariaDB database, separate installer and runtime accounts, and an Apache or local PHP document root limited to `public/`.

The default `clean-mmk-v3` setup prepares the schema, provisions one owner-chosen Admin, and starts with an empty catalogue and no Customer or business history. Use Admin forms or the [Category](docs/category-csv-import.md) and [Product](docs/product-csv-import.md) templates to add catalogue data. To exercise workflows with fictional records, follow the [optional evaluation guide](docs/synthetic-evaluation.md) on a separate clean installation.

## Develop and verify

PHP controllers render shared templates and call procedural business helpers. PDO connects to MariaDB. Local CSS and JavaScript add responsive layout and progressive enhancement. See the [architecture and business rules guide](docs/architecture.md) for directory responsibilities, order and import contracts, and database time semantics.

Run the self-contained checks from the project root with 64-bit PHP and Node.js. See [testing](docs/testing.md) for their prerequisites and isolated database suites.

```powershell
php -d error_reporting=-1 tests/test-mmk-money.php
php -d error_reporting=-1 tests/test-catalogue-localization.php
php -d error_reporting=-1 tests/test-installation-profiles.php
php -d error_reporting=-1 tests/test-checkout-cart-intents.php
php -d error_reporting=-1 tests/test-order-document-timestamps.php
node --test tests/test-cart-request-recovery.mjs
```

COD payment and full cash refunds are recorded by staff. Cash Activity reports those recorded events, using the configured tracking boundary when present. Product uploads need a PHP CLI with GD JPEG, PNG and WebP support. The local release was verified on Docker and on XAMPP with PHP 8.2 and MariaDB 10.4.

## Source distribution

The optional original local appearance is documented in
[Media Setup](media-setup.md). The public source works with localized
image fallbacks when optional third-party or restricted media are absent.
Use [scripts/install-media.ps1](scripts/install-media.ps1) only with the
separate owner-approved private overlay.

Use the [source distribution guide](docs/source-distribution.md) and [media permission record](docs/image-credits.md) before preparing a GitHub payload. The restored project images include files with unresolved redistribution rights. Keep third-party notices with bundled assets and leave held assets out of distribution until cleared. FurnishMe has no general open-source licence at this stage. Public hosting is cancelled.

