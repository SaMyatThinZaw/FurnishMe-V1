# FurnishMe V1.0

FurnishMe is a locally installable furniture storefront and administration system for a GitHub portfolio. It uses whole-kyat MMK, Cash on Delivery and Yangon business dates. The storefront defaults to Myanmar and Admin defaults to English. Each area has its own language preference.

- **Guests** browse the catalogue, build a session cart, send contact messages and register or sign in.
- **Customers** manage their profile, check out by COD, view their own orders and print summaries and receipts. They can edit delivery details while an order is pending and unpaid.
- **Administrators** manage products, categories and stock, import catalogue CSVs, review customers and messages, progress orders, record received COD and completed full cash refunds, and review Cash Activity and Business Analytics.

## Recommended instructor installation: populated Docker evaluation

Use Docker as the single recommended instructor path. It creates a separate
fictional populated installation with your own private database secrets,
your own first Administrator, and a free loopback port. The installer generates
sample Customers, catalogue records and transaction history locally.

Prerequisites: Docker Engine with Linux containers, the Compose v2 plugin,
network access to the pinned PHP/MariaDB images and package repositories, and
Docker Desktop with WSL 2 on Windows if using Docker Desktop. Extract or clone
the source outside a web root. Keep this installation separate from every
other FurnishMe project, database volume and port.

Follow [Install the populated evaluation with Docker](docs/docker-installation.md)
for the complete sequence:

1. Choose a unique Compose project, for example `furnishme-evaluation`, and a
   free loopback port. Use that project and port consistently.
2. Create private 64-character database secrets and keep them with the named
   volumes for the lifetime of the installation.
3. Build the web image, start and verify the dedicated database, provision it,
   and prepare `clean-mmk-v3` with `--evaluation`.
4. Create the instructor's own Administrator in a private interactive terminal,
   then finalize the Clean setup.
5. Generate the fictional records, verify and retrieve five sample Customer
   logins, apply restricted runtime grants, and start only the named web
   service. The recovery key is generated and retained automatically.

The exact command order is enforced by the implementation. Do not prepare,
generate or provision grants in a different order, reuse an existing
populated database, or omit the `--confirm-schema=furnishme_app` acknowledgment.

The generator creates no credential file.
Keep the retrieved Customer logins in an instructor-only password vault and
preserve the Docker recovery volume for as long as recovery is required. The
recovery key requires no manual input.

The repository bundles all required storefront media. AI-generated furniture
imagery illustrates the fictional catalogue alongside the existing authorized
FurnishMe branding. The Docker installation requires no private media overlay,
manual image migration, external image service, or image API key. See
[Media Setup](media-setup.md).

**Maintenance/recovery reference:** A [Clean MMK installation](docs/database-installation.md)
is available only for maintenance or recovery. It is intentionally not the
recommended instructor path. Do not retry schema preparation on a nonempty
target; use [Docker recovery guidance](docs/docker-installation.md#7-stop-or-resume)
and preserve the exact project and volumes.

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

COD payment and full cash refunds are recorded by staff. Cash Activity reports those recorded events, using the configured tracking boundary when present. Product uploads need a PHP CLI with GD JPEG, PNG and WebP support. The installation guides record the prior FDL-08B Docker and XAMPP verification.

## Source distribution

Use the [media provenance manifest](docs/media-provenance.csv) to verify
the bundled files. [Media Setup](media-setup.md) records the historical private
overlay procedure for matching private releases.

Use the [source distribution guide](docs/source-distribution.md) and [media permission record](docs/image-credits.md) before preparing a GitHub payload. Some original project images have unresolved redistribution rights and are excluded from the public source. Keep third-party notices with bundled assets and leave held assets out of distribution until cleared. FurnishMe has no general open-source licence at this stage. Public hosting is cancelled.

