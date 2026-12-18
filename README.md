# FurnishMe V1.0

FurnishMe is a locally installable furniture storefront and administration system for a GitHub portfolio. It uses whole-kyat MMK, Cash on Delivery and Yangon business dates. The storefront defaults to Myanmar and Admin defaults to English. Each area has its own language preference.

- **Guests** browse the catalogue, build a session cart, send contact messages and register or sign in.
- **Customers** manage their profile, check out by COD, view their own orders and print summaries and receipts. They can edit delivery details while an order is pending and unpaid.
- **Administrators** manage products, categories and stock, import catalogue CSVs, review customers and messages, progress orders, record received COD and completed full cash refunds, and review Cash Activity and Business Analytics.

## Instructor: Start Here

1. **Choose an installation path.** The [Docker guide](docs/docker-installation.md) is the guided option if you have a running Docker Engine with Linux containers and Compose; it supplies the documented PHP and MariaDB environment. Choose the [PHP and XAMPP guide](docs/database-installation.md#xampp-on-windows) if you prefer a conventional Windows setup and can configure PHP, MariaDB and Apache. Both require a dedicated empty database, separate installer and runtime accounts, and a document root limited to `public/`.
2. **Choose the initial data.** The default Clean installation creates your Admin account and an empty catalogue, with no Customer or business history. Add products through Admin or the [Category](docs/category-csv-import.md) and [Product](docs/product-csv-import.md) templates. For fictional sample records, follow the [optional evaluation guide](docs/synthetic-evaluation.md) during initial preparation of a separate empty target; it cannot be added to an already populated installation.
3. **Test both roles.** Create your own Admin username, email and password in the private setup terminal. Register your own Customer account on the storefront, then use separate browser profiles to test Customer and Admin workflows. For a Clean installation, create a category and in-stock product before testing checkout.
4. **Expect image placeholders.** Restricted furniture photographs are not included in this public repository, so missing images may display localized placeholders. See [Media Setup](media-setup.md) for details.

**Prerequisites and troubleshooting:** Docker needs Linux containers, Compose and network access to build its images; conventional setup needs 64-bit PHP 8.2 or newer with the extensions and MariaDB described in the [requirements](docs/database-installation.md#requirements-and-startup). Use a free loopback port. For an interrupted setup, check the installation status and recovery guidance in the [Docker guide](docs/docker-installation.md#3-create-the-first-administrator-finalize-and-start-the-site) or [conventional guide](docs/database-installation.md#existing-databases-and-partial-installation); do not retry schema preparation on a nonempty target.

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

Use the [source distribution guide](docs/source-distribution.md) and [media permission record](docs/image-credits.md) before preparing a GitHub payload. Some original project images have unresolved redistribution rights and are excluded from the public source. Keep third-party notices with bundled assets and leave held assets out of distribution until cleared. FurnishMe has no general open-source licence at this stage. Public hosting is cancelled.

