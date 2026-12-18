# Install FurnishMe with Docker

Use a running Docker Engine with Linux containers and the Compose v2-compatible
plugin. Docker Desktop with the WSL 2 backend is one option on Windows. The
pinned Docker Official Images provide PHP 8.5.13 with Apache and MariaDB
11.4.14. FDL-08B verified a clean-cache web image build and a web-only update
with Linux containers and Compose 5.8.1. The build requires access to the base
image and Debian package repositories.

Extract or clone the release outside any web root. Run the commands below in
the release directory containing `compose.yaml`. Choose an unused Compose
project name and loopback port for each installation. Use the same `-p` value
on every command for that installation. The examples use `furnishme-local`.
Each project gets its own application image name, network and named volumes.
Use separate private release directories and secrets for independent owners.

## 1. Create private database credentials

Create `.furnishme-secrets/` and place three different random 64-character hex
values in `root.txt`, `installer.txt` and `runtime.txt`. The values are separate
from web account passwords. Store them in a user-private directory and retain
them for the lifetime of the volumes. These commands create the files without
printing their contents. Existing files are preserved.

PowerShell on Windows, in a directory private to your user:

```powershell
$secretDir = Join-Path (Get-Location) '.furnishme-secrets'
if (Test-Path -LiteralPath $secretDir) { throw 'Use the existing private secrets.' }
New-Item -ItemType Directory -Path $secretDir | Out-Null
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
try {
    foreach ($name in 'root', 'installer', 'runtime') {
        $bytes = New-Object byte[] 32
        $rng.GetBytes($bytes)
        $hex = [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
        [IO.File]::WriteAllText((Join-Path $secretDir "$name.txt"), $hex, [Text.Encoding]::ASCII)
    }
} finally {
    $rng.Dispose()
}
```

POSIX shell with OpenSSL:

```sh
(umask 077 && mkdir .furnishme-secrets && cd .furnishme-secrets &&
 for name in root installer runtime; do openssl rand -hex 32 > "$name.txt" || exit; done)
```

## 2. Build and initialize the dedicated database

```sh
docker context show
docker compose -p furnishme-local config --quiet
docker compose -p furnishme-local build web
docker compose -p furnishme-local up -d --wait db
docker compose -p furnishme-local ps db
```

Verify the Docker context, project-owned database volume at `/var/lib/mysql`
and the private database network before running `prepare`. MariaDB listens
inside Compose at `db:3306`. Preparation creates the empty `furnishme_app`
schema and distinct installer and runtime accounts.

```sh
docker compose -p furnishme-local exec -T db sh /opt/furnishme/provision-db.sh prepare
docker compose -p furnishme-local run --rm -T maintenance php scripts/install.php install
```

Clean (`clean-mmk-v3`) is the default. Append `clean-mmk-v3` to `install` and `finish`
for the explicit form. After finalization the only application row is the
active Administrator. Historical data and optional media are not needed. Use
the [matching private release](database-installation.md#private-legacy-recovery)
for an earlier release, including `clean-mmk-v2`, `clean-mmk-v1` and the historical `clean-v2`, `populated`, `clean`, `base` or `assessment` profiles.

## 3. Create the first Administrator, finalize and start the site

Run the owner command in a private interactive terminal with your own
username, email and password. Keep `web` stopped until all initialization
commands succeed.

```sh
docker compose -p furnishme-local run --rm maintenance php scripts/create-admin.php create
docker compose -p furnishme-local run --rm -T maintenance php scripts/install.php finish
docker compose -p furnishme-local exec -T db sh /opt/furnishme/provision-db.sh finish
docker compose -p furnishme-local up -d --no-build web
docker compose -p furnishme-local ps
```

During interrupted initialization, use
`docker compose -p furnishme-local run --rm -T maintenance php scripts/install.php status`,
using the matching release and installer configuration. `status` and `finish`
resolve the stored profile when omitted. Retry the owner or finish step based
on the recorded stage. Finalization verifies the owner-only records before
committing the completed stage.
If schema preparation itself was interrupted, keep the original new volume
for diagnosis and use a different empty project after inspection.

The web service receives only the runtime secret. Finalization applies the
[restricted web grants](database-privileges.md), locks the installer login and
keeps its trigger grants for the six installed triggers. Apache serves
`public/` at the URL root. Open `http://127.0.0.1:8088/`, register a fictional
Customer on the website, and sign in as Administrator in a separate browser
profile. Create a category and an in-stock product in the test installation,
then use fictional delivery data to test COD.
In Admin, progress the order through Processing to Completed and confirm the simulated cash
receipt. Check the Customer's receipt and Admin Cash Activity.

If 8088 is occupied, set `FURNISHME_WEB_PORT` to a free port in your shell
(for example, PowerShell `$env:FURNISHME_WEB_PORT = '8089'` or POSIX
`export FURNISHME_WEB_PORT=8089`) before creating the web service and adjust
the URL. The address stays at `127.0.0.1`. Apache allows ordinary request
bodies up to 64 KiB and Admin product create/edit up to 6 MiB, including a
maximum 5 MiB image. JPEG, PNG and WebP uploads use the Linux PHP CLI worker.
Automatic stock movement logging defaults to off. Checkout still deducts stock.
The Docker PHP configuration excludes the shared request-size guard from
OPcache so it reads each route's PHP POST limit at request time.

For an optional fictional dataset, opt in when preparing a separate project
using the [synthetic evaluation commands](synthetic-evaluation.md). Finish
generation and privately retrieve Customer access before provisioning web
grants. The normal commands above continue to install the empty Clean profile.

## 4. Verify or update an existing local installation

Build and verify the web image before replacing a running application. Keep
its previous image and the effective Compose settings for rollback. Apply
this only to the same project with its existing database and volumes.

```sh
docker compose -p furnishme-local config --quiet
docker compose -p furnishme-local build --no-cache web
docker compose -p furnishme-local up -d --no-deps --no-build --force-recreate web
```

Check Home, Shop, one product, a Customer order and Admin Dashboard, using
fictional accounts when the installation contains sample data. Verify the
recorded order and stock totals before and after an update. Do not run the
installer or generator during a web-only update.

## 5. Stop or resume

```sh
docker compose -p furnishme-local stop
docker compose -p furnishme-local up -d --wait db
docker compose -p furnishme-local up -d --no-build web
```

The named database, product upload and private runtime volumes survive a stop
or web-container recreation. Startup and rebuild never seed the database. Preserve the volumes and their corresponding
private secrets. PHP sessions, abuse counters and application logs live in
the private runtime volume. V1.0 is intended for local portfolio use.

For a conventional installation, use the
[fresh installation guide](database-installation.md).
