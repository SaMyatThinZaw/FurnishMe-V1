# Fictional populated installation

The Docker sequence in this guide is the recommended instructor installation.
It prepares `clean-mmk-v3` with evaluation enabled, then adds fictional records
to the same dedicated target. The instructor creates their own Administrator,
then the generator creates sample Customers, catalogue records and transaction
history locally. Opening the storefront does not generate sample data.

The [bundled storefront media](../media-setup.md) includes AI-generated
illustrations for the fictional catalogue and the existing authorized FurnishMe
branding. It requires no private overlay, manual image migration, external
image service, or image API key.

Do not use an existing database, volume or project. Start only a new,
separate evaluation project with its own database, upload and runtime volumes
and a free loopback port.

## Prepare, generate and provision

Check the configured endpoint, server data directory, schema and dedicated
maintenance account against the DBA's records. Verify the empty schema and
keep the evaluation web service offline with runtime grants withheld. Use
the same private installer configuration throughout.

### XAMPP or conventional PHP

With a dedicated empty schema already provisioned by the DBA, for example
`furnishme_evaluation`:

```sh
php scripts/install.php install clean-mmk-v3 --evaluation
php scripts/create-admin.php create
php scripts/install.php finish
php scripts/populate-demo.php generate --confirm-schema=furnishme_evaluation
php scripts/populate-demo.php status --confirm-schema=furnishme_evaluation
php scripts/populate-demo.php credentials --confirm-schema=furnishme_evaluation
```

On XAMPP, run the commands with the verified PHP CLI described in
[the XAMPP installation guide](database-installation.md#xampp-on-windows).
For example, replace `php` with `& $php` in PowerShell. Keep the sample
schema and the existing XAMPP database separate.

Replace the schema name in all acknowledgments if your fixture uses a different
name. Run `create` and `credentials` in a private interactive terminal.
Generation uses the automatically managed key. After saving the Customer
access privately, have the DBA apply the [restricted runtime grants](database-privileges.md)
and lock the installer login while retaining its trigger-definer grants.
Serve only `public/` under the runtime configuration.

### Docker Desktop or Compose

Use the [Docker secret-file procedure](docker-installation.md). Choose an
unused evaluation project name, dedicated database/upload/runtime volumes and
a free loopback port. Set `FURNISHME_WEB_PORT` if needed. Verify the project,
database volume destination and private network. The Compose schema is
`furnishme_app` inside that project's database container.

```sh
docker compose -p furnishme-evaluation build web
docker compose -p furnishme-evaluation up -d --wait db
docker compose -p furnishme-evaluation exec -T db sh /opt/furnishme/provision-db.sh prepare
docker compose -p furnishme-evaluation run --rm -T maintenance php scripts/install.php install clean-mmk-v3 --evaluation
docker compose -p furnishme-evaluation run --rm maintenance php scripts/create-admin.php create
docker compose -p furnishme-evaluation run --rm -T maintenance php scripts/install.php finish
docker compose -p furnishme-evaluation run --rm maintenance php scripts/populate-demo.php generate --confirm-schema=furnishme_app
docker compose -p furnishme-evaluation run --rm -T maintenance php scripts/populate-demo.php status --confirm-schema=furnishme_app
docker compose -p furnishme-evaluation run --rm maintenance php scripts/populate-demo.php credentials --confirm-schema=furnishme_app
docker compose -p furnishme-evaluation exec -T db sh /opt/furnishme/provision-db.sh finish
docker compose -p furnishme-evaluation up -d --no-build web
```

## Private credentials and recovery

Generation creates a cryptographically random 32-byte recovery key
automatically. On Docker, the key is held in the project's private
`evaluation_recovery` named volume, mounted only by maintenance containers.
For conventional PHP and XAMPP use, it is stored under
`storage/evaluation-recovery/`, outside the public web root and excluded from
Git. Keep the corresponding private storage for as long as recovery is
required; no recovery key needs to be generated, entered, or re-entered.

The key derives independent passwords for this evaluation's 30 Customers.
MariaDB stores standard password hashes. The generator creates no credential
file. After a verified commit, `credentials` verifies the stored key and
saved account hashes before showing five logins in the private terminal. Save
them in the operator-only vault before locking the installer login. Keep the
recovery storage intact to repeat an interrupted handoff. Retire the key when
the private evaluation and its credentials are no longer needed. The owner
creates and manages their own credentials. First-Admin setup reserves the
fictional account identities during evaluation preparation. For an existing
evaluation generated by an earlier version, the original manually entered key
is still required because that release did not persist it; use that matching
release's private source to retrieve those credentials. The automatic recovery
key applies to generation performed with this release.

The fresh evaluation marker binds the designation to the configured target,
database server, data directory and maintenance account. The installer
advisory lock protects the completed owner-only baseline. Business rows and
the completion receipt commit together. After interruption, check `status`
against the original target. If complete, retrieve credentials from the
persisted recovery material. If still awaiting generation, retry after the
prior attempt has settled. Generation refuses a completed or nonempty target.
If target identity changed, preserve it and involve the DBA. A matching
authorized maintenance connection is required for handoff.

## Dataset and cleanup

The sample reproduces the approved FDL-07G2 business scenario from
source-controlled fictional inputs. It includes 5 categories, 38 products
(35 active), 30 Customers, one inactive historical staff account,
100 orders (12 pending, 12 processing, 66 completed and 10 cancelled),
170 order items, 62 COD payments, 7 full refunds, 215 stock movements and
10 enquiries. The instructor remains the sole active Admin. Names and
addresses are fictional, email uses the reserved `example.test` domain,
and masked delivery numbers are nondialable.

The current generator creates catalogue rows directly and leaves the import
receipt table empty. All 38 fixture image paths are bundled, including the
three historical inactive products. Keep these files in place before running
generation so it can assign all 38 image paths. See
[media credits and distribution restrictions](image-credits.md) before
preparing a distribution payload.

The generator moves the activity timeline relative to the current Yangon
calendar date. Order and receipt references and operation identities are
generated for the installation. No live dumps, credentials or tokens are
required. Cash Activity and Analytics use Yangon reporting dates and UTC
refund timestamps. Orders use whole-kyat line totals with no separate delivery
charge.

The 7-, 30- and 90-day windows move with the reporting date. For another
dated evaluation, start a fresh isolated target. Stop only the named
evaluation web and database services when finished. Before any disposable
data removal, verify the exact project, volume or canonical data directory
and obtain approval for that target. Keep operational installations and
private recovery archives separate.

Before commit, the verifier checks each SKU, movement chain, order snapshot,
COD receipt and refund. Expected totals are 292,225,000 MMK gross orders,
192,110,000 MMK payments, 27,725,000 MMK full refunds and 164,385,000 MMK net
cash. The 38 SKUs close at 148 units combined.
