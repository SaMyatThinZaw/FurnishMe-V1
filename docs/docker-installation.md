# Install the populated FurnishMe evaluation with Docker

Use a running Docker Engine with Linux containers and the Compose v2-compatible
plugin. Docker Desktop with the WSL 2 backend is one option on Windows. The
pinned Docker Official Images provide PHP 8.5.13 with Apache and MariaDB
11.4.14. FDL-08B verified a clean-cache web image build and a web-only update
with Linux containers and Compose 5.8.1. The build requires access to the base
image and Debian package repositories.

Extract or clone the release outside any web root. Run the commands below in
the release directory containing `compose.yaml`. Choose an unused Compose
project name and loopback port for each installation. Use the same `-p` value
on every command for that installation. The recommended examples use
`furnishme-evaluation`; do not reuse a project used for Clean or another
installation.
Each project gets its own application image name, network and named volumes.
Use separate private release directories and secrets for independent owners.

This is the instructor-facing populated path. The generator depends on the
canonical `clean-mmk-v3` schema and staged installer/finalizer safeguards,
including the existing preparation and runtime-grant scripts. Keep those
scripts and do not bypass the exact order below.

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

## 2. Build and prepare the dedicated evaluation database

```sh
docker context show
docker compose -p furnishme-evaluation config --quiet
docker compose -p furnishme-evaluation build web
docker compose -p furnishme-evaluation up -d --wait db
docker compose -p furnishme-evaluation ps db
```

Verify the Docker context, project-owned database volume at `/var/lib/mysql`
and the private database network before running `prepare`. MariaDB listens
inside Compose at `db:3306`. Preparation creates the empty `furnishme_app`
schema and distinct installer and runtime accounts.

```sh
docker compose -p furnishme-evaluation exec -T db sh /opt/furnishme/provision-db.sh prepare
docker compose -p furnishme-evaluation run --rm -T maintenance php scripts/install.php install clean-mmk-v3 --evaluation
```

The explicit `clean-mmk-v3 --evaluation` preparation is required before
generation. It creates the staged schema and binds the evaluation to this
project's database, maintenance account, server and data directory. Keep the
web service stopped until finalization and generation complete.

## 3. Create the first Administrator and finalize Clean setup

Run the owner command in a private interactive terminal with your own
username, email and password. Keep `web` stopped until all initialization
commands succeed.

```sh
docker compose -p furnishme-evaluation run --rm maintenance php scripts/create-admin.php create
docker compose -p furnishme-evaluation run --rm -T maintenance php scripts/install.php finish clean-mmk-v3
```

During interrupted initialization, use
`docker compose -p furnishme-evaluation run --rm -T maintenance php scripts/install.php status`,
using the matching release and installer configuration. `status` and `finish`
resolve the stored profile when omitted. Retry the owner or finish step based
on the recorded stage. Finalization verifies the owner-only records before
committing the completed stage.
If schema preparation itself was interrupted, keep the original new volume
for diagnosis and use a different empty project after inspection.

If 8088 is occupied, set `FURNISHME_WEB_PORT` to a free port in your shell
(for example, PowerShell `$env:FURNISHME_WEB_PORT = '8089'` or POSIX
`export FURNISHME_WEB_PORT=8089`) before creating the web service and adjust
the URL. The address stays at `127.0.0.1`. Apache allows ordinary request
bodies up to 64 KiB and Admin product create/edit up to 6 MiB, including a
maximum 5 MiB image. JPEG, PNG and WebP uploads use the Linux PHP CLI worker.
Automatic stock movement logging defaults to off. Checkout still deducts stock.
The Docker PHP configuration excludes the shared request-size guard from
OPcache so it reads each route's PHP POST limit at request time.

## 4. Generate the fictional records and retrieve private Customer access

Before generation, create a fresh 64-character lowercase hexadecimal recovery
key in the private password vault. On Windows PowerShell, one local option is
`openssl rand -hex 32`; on Windows where OpenSSL is not available,
use a password manager that can generate exactly 32 random bytes represented as
64 lowercase hexadecimal characters. Keep terminal transcripts and recordings off.
Do not put this key in the Compose secrets, source tree or shell history.

Only after `finish clean-mmk-v3` succeeds, run generation. The first prompt
uses the private recovery key. A successful generation creates the fictional
marker and business records in one transaction.

```sh
docker compose -p furnishme-evaluation run --rm maintenance php scripts/populate-demo.php generate --confirm-schema=furnishme_app
docker compose -p furnishme-evaluation run --rm -T maintenance php scripts/populate-demo.php status --confirm-schema=furnishme_app
docker compose -p furnishme-evaluation run --rm maintenance php scripts/populate-demo.php credentials --confirm-schema=furnishme_app
```

The `credentials` command requires a private interactive terminal and the same
key used for generation. It prints five fictional Customer username/password
logins from a verified commit; save them only in the instructor-only vault.
Do not use terminal recordings or create a credential file.

If a generation command is interrupted, keep the same project, key and
installer configuration, run `status`, and retry only as the status guidance
below permits. Generation refuses a completed or nonempty target.

## 5. Apply runtime grants and start the website

Only after generation and private credential retrieval succeed, finalize the
database and start the named web service. The web service receives only the
runtime database secret.

```sh
docker compose -p furnishme-evaluation exec -T db sh /opt/furnishme/provision-db.sh finish
docker compose -p furnishme-evaluation up -d --no-build web
docker compose -p furnishme-evaluation ps
```

The finish script applies the
[restricted web grants](database-privileges.md), verifies that the populated
evaluation marker is complete, locks the installer login and retains only its
three trigger grants. Apache serves `public/` at the URL root.

Open `http://127.0.0.1:8088/` for the example port. If `8088` was occupied,
use the exact `FURNISHME_WEB_PORT` value chosen above. Sign in to the
instructor-created Administrator and use the private five-Customer handoff
instead of registering new sample accounts. The public source may omit some
original furniture photographs; affected products use the normal localized
image fallback. See [Media Setup](../media-setup.md) and
[synthetic evaluation data](synthetic-evaluation.md).

## 6. Verify or update an existing evaluation

Build and verify the web image before replacing a running application. Keep
its previous image and the effective Compose settings for rollback. Apply
this only to the same project with its existing database and volumes.

```sh
docker compose -p furnishme-evaluation config --quiet
docker compose -p furnishme-evaluation build --no-cache web
docker compose -p furnishme-evaluation up -d --no-deps --no-build --force-recreate web
```

Check Home, Shop, one product, a Customer order and Admin Dashboard, using
fictional accounts when the installation contains sample data. Verify the
recorded order and stock totals before and after an update. Do not run the
installer or generator during a web-only update.

## 7. Stop or resume

```sh
docker compose -p furnishme-evaluation stop
docker compose -p furnishme-evaluation up -d --wait db
docker compose -p furnishme-evaluation up -d --no-build web
```

The named database, product upload and private runtime volumes survive a stop
or web-container recreation. Startup and rebuild never seed the database. Preserve the volumes and their corresponding
private secrets. PHP sessions, abuse counters and application logs live in
the private runtime volume. V1.0 is intended for local portfolio use.

## Maintenance/recovery reference: advanced empty Clean installation

The conventional
[Clean MMK installation guide](database-installation.md) documents a separate
maintenance and recovery path that starts with no business records. It is not
the instructor's main public path and should not replace this populated Docker
sequence. Keep `clean-mmk-v3` and the staged installer/finalizer safeguards
for approved empty installations and earlier-profile recovery. Do not prepare
over a nonempty database or reuse the evaluation project and volumes for a
different target.
