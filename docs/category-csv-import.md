# Admin Category CSV import

Open Categories in the Admin area, select **Import CSV**, and download the
template. Keep this column order.

```csv
slug,name_en,name_my,description_en,description_my
0007,Reading chairs,စာဖတ်ကုလားထိုင်,For a reading area,
```

In Excel, set the slug column to **Text** before entering identifiers with
leading zeros. Save as **CSV UTF-8**. Upload the file, review the normalized
rows and errors, then confirm after reviewing every preview page. An invalid
batch creates no categories. A valid batch adds active categories together.
Duplicate slugs conflict with existing records, including inactive categories.
Duplicate display names are allowed. Manual Create/Edit retains its identifier
behavior.

Use a slug of 1–150 lowercase ASCII letters, digits or hyphens. Supply a name
in at least one language. Names allow 120 Unicode code points and descriptions
allow 5,000 UTF-16 units each. Optional values use empty cells and are stored
as NULL. Name and description fall back independently. Quote fields with commas,
quotes or newlines and double interior quotes. Input accepts UTF-8 with an
optional leading BOM, LF and CRLF. CRLF becomes LF. HTML tags and formula-looking
text are displayed literally. The template contains only the header.

Limits are 1,048,576 bytes and 500 logical data records. A quoted field can
span physical lines. Empty physical lines outside quotes are ignored. Errors
report the logical record and starting physical line where available. Eight
rows appear per preview page. Invalid uploads show excerpts and up to 30 row
error summaries.

## Private previews and recovery

A single local file uses a dedicated 2 MiB multipart request. The server checks
the PHP upload and reads bounded bytes. Valid normalized rows are published
atomically under a lock in `storage/tmp/catalogue-imports/` for 900 seconds.
The random preview token is separate from the random operation ID. The envelope
authenticates the actor, originating session, type, expected count and a
versioned SHA-256 fingerprint of normalized rows. Confirmation loads these
rows from private storage. Logout and session rotation retire authorization.
Expired previews are rejected and reclaimed during a later guarded store call.

Protect the store and parent paths from untrusted writes. On Linux, use a
dedicated web user and permissions 0700 for the preview directory and 0600 for
files. Docker provisions its temporary directory in the non-public runtime
volume. On Windows, grant the PHP worker and SYSTEM the necessary inherited ACL
on `storage/tmp` and its children. Use `icacls` to inspect effective access and
check for junctions. Ensure the worker can create and lock files and other
local users cannot list or alter them. Keep this tree outside web aliases and
exclude it from packages. The application service account and filesystem
administrators are trusted actors.

Quotas allow three live previews per session, ten per Admin, 64 globally,
8 MiB per envelope and 64 MiB total. The lock serializes accounting and atomic
publication. The temporary write is budgeted before creation, and recognized
abandoned temporary files are reclaimed under the same lock. Unexpected files
and links cause the store to fail closed. The original preview survives
confirmation, rollback and uncertainty until it expires.

Use **Check Import Result** after an uncertain response. If the preview is
still valid, you can intentionally retry the same operation. **Your recent
imports** finds committed results even after login or expiry. Only the current
active Admin who submitted an operation can read its receipt. When no receipt
is visible after a connection loss, the result may still be uncertain. V1.0
retains committed receipts.

## Installation and transaction

The exact fresh-install runtime profile is `clean-mmk-v3`, with 12 application
tables, one marker and six immutable-history triggers. Existing v2 and earlier
databases require their matching source. The receipt table uses a binary ASCII
operation primary key, a restrictive actor foreign key and an actor/time
lookup index. Its UTC timestamp is written within the transaction. Runtime
receives SELECT and INSERT on the receipt table.

Confirmation locks the current actor row in shared mode, verifies active Admin
authority, claims the receipt key, rechecks Category conflicts and inserts
categories in sorted slug order. Manual Category writes take their existing
category locks. Imports share a stable actor/receipt/category lock order.
The primary key arbitrates same-operation retries and the Category unique
index arbitrates concurrent slug claims. The receipt and all rows commit
together. A late conflict rolls back the batch. After a duplicate claim or
uncertain response, a fresh guarded primary connection verifies the matching
receipt and count. A missing receipt after a possible commit stays uncertain.

The [Product importer](product-csv-import.md) shares the parser, private store,
operation state and receipt transaction. Category supplies its own header,
validation and persistence. Each importer uses its receipt type when loading
a preview, authorizing confirmation and selecting a result.

## Focused verification

Run `php tests/test-category-csv.php` from the source root. Pass the verified
handoff's `csv/test-fixtures` directory to include its parser fixtures. Use
the catalogue, localization, identifier and installation tests in [Testing](testing.md).

For HTTP and database checks use a fresh loopback deployment. Verify endpoint,
schema, effective runtime account, data directory and, where applicable,
Compose project and volumes before writes. Check valid and invalid batches,
size limits, previews, cross-session recovery, replay and race outcomes.
Compare full unrelated row digests before and after. Test actual Admin pages
without JavaScript at desktop, tablet and mobile widths. Use the keyboard to
navigate and check Myanmar text and literal markup.

### Multiple previews and retries

Each preview and its pagination use the public operation reference. Each
confirmation checks the private token for that exact reference. Up to ten
operation references are retained per authenticated session across both
import types. The private-store quotas are also shared across both types.
Expired ordinary references are removed.
Unresolved operations and identity conflicts are retained for the session.
At capacity, resolve outstanding results before uploading again. A fresh
session can browse its own committed receipts independently of old previews.

A pre-claim failure on an uncertain retry leaves the earlier outcome open.
A fresh guarded primary read may recover matching committed results. A
successful exclusive receipt claim establishes that a previous claimant can
no longer commit that key. A verified rollback after that claim can establish
that the operation did not commit. Pending results compare actor, type,
operation reference, fingerprint and count before displaying success.
