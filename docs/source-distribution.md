# FurnishMe source distribution

Prepare one reviewed source inventory for the locally installable GitHub portfolio
and its corresponding ZIP. Public hosting is cancelled. The recommended
instructor installation is the [populated Docker evaluation](docker-installation.md).
Clean (`clean-mmk-v3`) is the empty maintenance and recovery profile. During
the populated installation, the instructor creates their own Administrator.
Sample Customers, catalogue records and transaction history are generated
locally, with an automatically managed evaluation recovery key.

## Candidate inventory

Assemble the candidate outside the repository from an explicit file inventory.
Include application PHP, components, public controllers/styles/scripts,
local Bootstrap Icons and its licence, project branding under its documented
permissions, example configuration, canonical schema,
installer and first-Admin CLI, both language dictionaries, the portable fictional
inputs in `scripts/demo-catalogue.json` and `scripts/demo-activity.json`, deployment
configuration and documentation.
Include all generated media and retained branding listed in the
[media provenance manifest](media-provenance.csv). The bundled AI-generated
imagery illustrates the fictional catalogue. A clone or source archive
requires no private media overlay, manual image migration, external image
service, or image API key.
Include source fixtures and tooling only if they have no private-data or
held-media dependency. The clean profile contract test works without legacy
files. The Docker build must use the validated candidate as its context.

Exclude Git metadata, credentials, private configurations, operational data
and backups, `database/seeds/installation-v1/`, private development seeds,
original catalogue, hero and template media whose rights remain unresolved,
private USD-only manual Cashbook engines and tests, retired Team and Blog
pages and their media, private overlays, media review ZIPs and galleries,
private uploads, sessions, logs and dependency caches.
Exclude the historical `database/seed.sql` and
`database/seeds/furnishme_demo_catalog.sql` with legacy tests that require them.
Keep active Cash Activity, the shared Yangon date helpers, compatibility routes,
and the current schema and grants. Check
both the source archive and final image.
`.gitignore` and `.dockerignore` are additional filters.

Generate a candidate `SHA256SUMS.txt` with lowercase SHA-256, two spaces and
one relative forward-slash path per file. Exclude the manifest itself.
Verify all ZIP members after extraction and compare them with the inventory.
The private workspace manifest also covers historical recovery files and
held media. Preserve those files in the private workspace.

## Publication gate

An unfiltered parity branch archive includes private recovery data and local
media. An apparently clean tip does not remove those files from reachable
history. Review the exact Git ref and all reachable history, candidate archive
and image, and permissions for the intended audience. Resolve asset clearance
or approved substitutions before distributing a source package. See [image credits](image-credits.md).
Keep operational databases and uploads private. Package preparation does not
authorize publication or a history rewrite.
