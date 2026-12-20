# Maintenance/recovery reference: Fresh Clean FurnishMe installation

This guide is a maintenance and recovery reference for conventional PHP
installation with an empty, dedicated MariaDB database. For instructors using
the recommended public installation, follow the
[populated Docker installation](docker-installation.md) instead.
That path uses the [bundled storefront media](../media-setup.md), generates the
sample records locally, and manages its evaluation recovery key automatically.
Both paths use credentials created by the instructor during first-Admin setup.

Clean MMK is the default and uses the identifier `clean-mmk-v3`. It creates twelve
canonical application tables, their indexes and constraints, six immutability
triggers and one installation marker. After finalization, the only application
row is the active Admin you created. Customers, categories, products, orders,
items, payments, refunds, stock movements, messages, both Cashbook tables, and import receipts
are empty. Cash Activity covers subsequent recorded COD receipts and refunds
without requiring a tracking header. The installer imports only the canonical
schema. Historical `database/seed.sql` and
`database/seeds/furnishme_demo_catalog.sql` use obsolete columns and older
pricing. Use the optional synthetic evaluation guide for current MMK fixtures.

## Requirements and startup

1. Use 64-bit PHP 8.2 or newer with PDO MySQL, mbstring, fileinfo, session and filter. Enable GD JPEG, PNG and WebP in the CLI that decodes uploads. Use MariaDB 10.4 or a compatible, verified version. Node is needed for JavaScript tests and dependency tooling. Runtime vendor files are included.
2. Keep the project outside shared document roots. Ask the DBA to create a dedicated empty schema and separate installer and runtime logins using the [database privileges guide](database-privileges.md). Keep the web service offline and withhold web grants until installation is complete.
3. In a private maintenance checkout, copy `config/config.example.php` to `config/config.local.php`. Configure `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` for the installer. Confirm the endpoint, schema and maintenance identity. Set `APP_BASE_PATH` to an empty string for the loopback example.
4. From the maintenance checkout, run the commands below. Run the administrator command in a private interactive terminal and enter your own unique username, email and password at the prompts.

   ```powershell
   php scripts/install.php install
   php scripts/create-admin.php create
   php scripts/install.php finish
   ```

5. After `finish` reports success, have the DBA apply the documented runtime grants and preserve the locked trigger definer. Configure the web copy's private configuration with its runtime credential. Back up the database, uploaded images, and associated private configuration. Automatic stock movement logging follows the existing setting in `config/config.example.php`. Stock still decrements and restores with automatic movement logging disabled.
6. From the application root, start a local server. Use a free loopback port and ensure the PHP identity can write the four runtime directories and its configured temporary directory.

   ```powershell
   New-Item -ItemType Directory -Force -Path storage/logs,storage/sessions,storage/security,storage/tmp,public/uploads/products | Out-Null
   php -d session.save_path=storage/sessions -d display_errors=Off -d log_errors=On -d error_log=storage/logs/php.log -S 127.0.0.1:8088 -t public
   ```

   Open `http://127.0.0.1:8088/`. For Apache, use the [deployment guide](apache-deployment.md). Validate runtime permissions, HTTPS and error handling for the target host.

## XAMPP on Windows

FDL-08B verified XAMPP PHP 8.2.12 and MariaDB 10.4.32 after a clean installation,
optional population and a disposable checkout and product-upload smoke test.
Keep your new checkout outside shared web roots. Have the DBA provision a
fresh schema with separate installer and runtime accounts. Keep any older
USD database with its matching private application.

Use a dedicated XAMPP PHP CLI configuration with PDO MySQL, fileinfo, mbstring,
EXIF and GD with JPEG, PNG and WebP. If the shared PHP INI lacks GD, enable it in
a private copy used by the site's CLI worker. Use the same verified executable
as `PRODUCT_IMAGE_PHP_CLI` in `config/config.local.php`. Adapt the paths below.

```powershell
$php = 'C:\Sites\FurnishMe-php\php.exe'
$httpd = 'C:\xampp\apache\bin\httpd.exe'
$siteConf = 'C:\Sites\FurnishMe-private\httpd-furnishme.conf'
& $php --ini
& $php -m | Select-String '^(pdo_mysql|fileinfo|mbstring|exif|gd)$'
& $php -r 'var_export(gd_info());'
& $php scripts/install.php install clean-mmk-v3
& $php scripts/create-admin.php create
& $php scripts/install.php finish clean-mmk-v3
& $php scripts/install.php status
& $httpd -t -f $siteConf
& $httpd -S -f $siteConf
```

Create the dedicated Apache configuration using the [Apache deployment guide](apache-deployment.md).
After applying restricted runtime grants, put that account into the site's
private configuration and start the dedicated listener for verification with
`& $httpd -f $siteConf -X`. For a prefixed site, match `APP_BASE_PATH` to the
Apache alias. For the sample-data installation, use the separate
[optional evaluation procedure](synthetic-evaluation.md) from the prepare step.

## Existing databases and partial installation

Schema preparation refuses a nonempty target. Keep the web service offline if
initialization is interrupted. Run `php scripts/install.php status` using the
same installer configuration and matching release. Both `status` and `finish`
use the stored profile when omitted. An explicit profile must match it. An `awaiting_owner`
stage can proceed through the interactive command. The owner and the
`owner_created` stage commit together. From that stage, retry `finish`
as needed. Finalization verifies the owner-only records and commits the
completion stage. After a disconnect, use `status` to check the durable stage. A `preparing` stage or an empty
state table requires DBA inspection. MariaDB commits DDL independently, so
use a different DBA-verified empty schema for a fresh attempt. Preserve the
interrupted schema for diagnosis. Keep the endpoint and release files fixed
throughout the staged installation. Normal startup, restart, and rebuild
reuse the existing database and never run these commands.

Fresh installs include commerce, contact, payments, stock provenance, Cashbook compatibility tables and refunds. Run any historical upgrade on a verified copy with the matching private release and its instructions.

## Private legacy recovery

The MMK runtime requires the readable complete Clean MMK installation marker before it connects storefront or Admin business routes. Existing USD targets, including empty or catalogue-only targets, must use their matching private source release. Prepare MMK in a separate empty schema.

Keep the matching private clean-mmk-v2 release for the earlier bilingual catalogue without import receipts. Keep the matching private clean-mmk-v1 release for the earlier MMK catalogue and the matching private clean-v2 release for USD Clean and the matching private release, payload and original images for `populated`
and `clean` recovery. Populated retains sanitized development history and
disabled accounts. Legacy Clean retained five categories, 38 products and 187 opening units.
Existing markers are never upgraded during setup or startup. The earlier
`base` and `assessment` fixtures belong to their matching private releases.
They are excluded from the current installation procedure.

For fictional evaluation data, start a new designated target and follow
the [synthetic evaluation guide](synthetic-evaluation.md) before runtime
provisioning. Keep operational databases, uploads and recovery releases
private. See [Source distribution](source-distribution.md).
