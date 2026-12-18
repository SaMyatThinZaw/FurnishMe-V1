# Admin Product CSV import

Open **Product Management**, select **Import CSV**, and download the template.
Keep all eleven columns in this order.

```csv
sku,slug,category_slug,name_en,name_my,description_en,description_my,price,currency,is_active,is_featured
0007,,chairs,Reading chair,စာဖတ်ကုလားထိုင်,"Oak frame, woven seat",,395000,MMK,1,0
```

In Excel, format `sku`, `slug`, and `category_slug` as **Text** before typing
values. Save as **CSV UTF-8**. The file may have a UTF-8 BOM. Quote fields
containing commas, quotes, or line breaks, and double any interior quotes.
Keep missing values as empty fields. Upload the file and review each preview
page before confirming. A batch with any error needs a corrected upload.

- Supply a SKU of 1–50 Unicode code points. Leading zeros and non-ASCII
  identifiers are preserved. Product SKU and explicit slug comparisons use the
  database collation and include inactive products.
- An explicit Product slug uses up to 200 lowercase ASCII letters, digits or
  hyphens. Leave it empty to generate a slug on confirmation.
- Supply the slug of an existing active Category. The preview binds the matched
  Category's ID and stored slug. Category display names can be edited after preview.
- Provide at least one name, with up to 180 Unicode code points per language.
  Each description allows up to 65,535 UTF-8 bytes. Empty translations are
  stored as `NULL`. Names and descriptions use independent language fallback.
  Products can share a name.
- Enter a whole price in ASCII digits from `0` to `99999999`, with currency
  exactly `MMK`. Use `0` or `1` for each flag. Blank `is_active` defaults to `1`
  and blank `is_featured` defaults to `0`.
- Products enter the catalogue with zero stock and no image. Add stock through
  Stock Management and add an image in Edit Product. Imported zero stock does
  not create a stock movement.

The file may contain up to 500 logical records and 1 MiB. The 2 MiB multipart
allowance is restricted to the two [CSV upload routes](apache-deployment.md).
Review, confirmation and receipt access require an active Admin. Confirmation
uses an expiring, session-bound private preview. Category and Product share all
[preview and operation quotas](category-csv-import.md#multiple-previews-and-retries).

## Confirmation and recovery

The shared transaction locks the active Admin row, claims the operation receipt,
then acquires shared locks on referenced Category rows in ascending primary-key
order. Each locked Category must still be active with the same stored slug.
This locking read sees a concurrent rename or deactivation that already committed.
An edit that arrives later takes an exclusive lock and waits for the batch to
commit or roll back. Manual Product creation uses the same shared Category lock.
If another Category took the original slug, the earlier preview still refers to
the original primary key and the batch is rejected.

After the Category checks, the importer rechecks SKU and explicit slug conflicts.
It inserts explicit slug rows before generated slug rows, in binary SKU order
within each group. This reserves approved slugs before generating any candidates.
The existing Product helper uses a usable English base, then the existing fallback.
The unique indexes arbitrate concurrent Product writes. Only a generated slug
collision can retry, up to five insert attempts. Conflicts and late SQL errors
roll back the batch and the receipt together.

The operation fingerprint includes the approved normalized rows, Category
identities, and blank or explicit slug intent. After an interrupted response,
use **Check Import Result**. A matching receipt recovers the committed count
without inserting again. If the result is still unconfirmed, retry the same
operation while its preview is valid. Your recent Product imports remain visible
after a new login. Old and expired previews cannot authorize writes. The import
uses the existing `clean-mmk-v3` schema and runtime grants.

## Focused verification

Run `php tests/test-product-csv.php`, `php tests/test-category-csv-recovery.php`
and the [focused regressions](testing.md). Verify the handoff fixture preconditions
independently on disposable MariaDB 10.4 and 11.4. Compare the deployed runtime
files with the candidate manifest before HTTP checks. Exercise concurrent edits
and receipt contention with independent connections. Label acknowledgment fault
injection separately from observed transport behavior. Verify keyboard and
native upload, language, pagination and confirmation forms in both deployment
layouts, and review the Myanmar wording with a native reader.
