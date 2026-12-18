# Catalogue identifiers

On Create, leave Product code (SKU) or URL identifier (Slug) blank to have
FurnishMe generate it. Advanced Settings accepts explicit overrides. Edit
keeps the stored identifier when its field is blank or omitted. A supplied
nonblank value uses the existing field rules and database collation. Changing a
Slug can affect links and external category references. Historical snapshots
retain the product name and SKU captured when each record was created.

Generated SKUs use `FM-` and 12 uppercase hexadecimal characters from six
random bytes. Generated Product Slugs join lowercase ASCII letters and digits
with hyphens and append a 12-character lowercase hexadecimal suffix. A name
without usable ASCII yields `product-<suffix>`. Category Slugs first try the
readable base alone. An empty base yields `category-<suffix>`, and a collision
on a generated Category Slug adds a fresh suffix. Fit the base to the existing
200-character product or 150-character category limit, including the suffix.

The database unique keys arbitrate concurrent inserts. FurnishMe makes at
most five INSERT attempts, replacing only the generated field identified by a
duplicate-key error. Product retries stay in the existing transaction before
opening stock is written. The uploaded image and stock operation are reused.

Future CSV work can reuse the Slug helper with a stable supplied Product SKU
and Category code, whole-kyat MMK prices, and an atomic insert-only batch.
The same helpers can use a chosen catalogue name when bilingual fields exist.
