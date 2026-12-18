# Architecture and business rules

FurnishMe uses procedural PHP page controllers and server-rendered HTML. A request enters through `public/`, loads session and database configuration, checks the applicable role and resource ownership, then calls the relevant business helpers. POST handlers validate CSRF. Views escape data at render time. JavaScript enhances forms, navigation and request recovery.

| Directory | Responsibility |
| --- | --- |
| `public/` | Customer and Admin controllers, public stylesheet and script assets, and the only web document root |
| `app/` and `components/` | Shared request and business logic, and reusable PHP views |
| `lang/` | English and Myanmar interface dictionaries with stable keys |
| `config/` and `storage/` | Example configuration and private runtime directories |
| `database/`, `scripts/` and `deployment/` | Canonical schema and migration history, installer/admin and maintenance commands, portable Apache and Docker setup |
| `tests/` and `docs/` | Offline contracts, isolated verification harnesses and developer/operator guidance |

## Commerce and time

- Checkout uses a customer-scoped checkout token and cart revision. It locks the relevant products and commits the order, item snapshots and stock changes together. The saved bilingual names, SKU, quantity and exact whole-kyat price remain valid after the catalogue changes. A fresh read by customer and token resolves uncertain commits before a cart can be cleared or retried.
- Fulfilment, payment and refund states are independent. An eligible unpaid cancellation restores stock in the same transaction. COD records reflect cash already received. A recorded full cash refund uses its original payment and preserves the original order and stock. The operation identity supports recovery after a lost acknowledgement.
- `app/database.php` configures MariaDB's session clock to Yangon for `TIMESTAMP` reads and business filters. Order documents present order and payment wall times directly. They convert `paid_out_at_utc` once for display. Reporting computes its own windows from the business clock.
- Cash Activity reads recorded COD receipts and refunds with an optional tracking header. Manual USD Cashbook posting is retired. Compatibility routes, the schema and the date helpers still have active consumers.

## Installation, catalogue and media

- Clean setup stages the canonical schema, binds its fingerprint to the target, creates the first Admin in a private terminal and verifies an owner-only installation before runtime uses it. See [database installation](database-installation.md) and [grants](database-privileges.md).
- Admin CSV previews are bound to an actor and session. Confirmation claims an operation receipt and inserts its rows in one transaction. A receipt read from a fresh primary connection distinguishes a completed import from an unconfirmed result.
- Product uploads validate in a bounded CLI worker and publish original and eligible derivative files. Retain files while a database commit could have referenced them. Catalogue seeds and product rows can reference existing image paths.
- Production-like verification uses a dedicated disposable target with fictional records. Use [testing](testing.md), [commerce workflows](commerce-workflow.md) and [localization](localization.md) for focused checks.
