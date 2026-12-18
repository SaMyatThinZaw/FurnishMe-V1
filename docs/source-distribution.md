# Clean source distribution

Prepare one reviewed source inventory for the locally installable GitHub portfolio
and its corresponding ZIP. Public hosting is cancelled. Clean (`clean-mmk-v3`)
creates an owner-only installation. The optional
[synthetic demonstration](synthetic-evaluation.md) runs separately on a
dedicated evaluation target from the same source package.

## Candidate inventory

Assemble the candidate outside the repository from an explicit file inventory.
Include application PHP, components, public controllers/styles/scripts,
local Bootstrap Icons and its licence, project branding under its documented
permissions, example configuration, canonical schema,
installer and first-Admin CLI, both language dictionaries, the portable fictional
inputs in `scripts/demo-catalogue.json` and `scripts/demo-activity.json`, deployment
configuration and documentation.
Include source fixtures and tooling only if they have no private-data or
held-media dependency. The clean profile contract test works without legacy
files. The Docker build must use the validated candidate as its context.

Exclude Git metadata, credentials, private configurations, operational data
and backups, `database/seeds/installation-v1/`, private development seeds,
original catalogue, hero and template media whose rights remain unresolved,
private USD-only manual Cashbook engines and tests, retired Team and Blog
pages and their media, private uploads, sessions, logs and dependency caches.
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
