# Myanmar kyat

Clean MMK installations use MMK for all catalogue prices, orders, COD receipts
and full refunds. The `furnishme_installation` marker must identify a complete
`clean-mmk-v3` installation. Restore USD databases with their matching private
release and prepare a different empty target for MMK.

Enter product prices as digits, for example `350000`. The storefront and Admin
display `350,000 Ks`. Product prices can be 0–99,999,999 kyat. Line totals,
orders and individual payments can be 0–9,999,999,999 kyat. Refunds are positive
and equal the original COD amount. An order may contain up to 50 products and
99 units per product, subject to stock and the total limit.

PHP uses 64-bit integers and keeps monetary values separate from presentation.
MariaDB keeps exact DECIMAL storage and enforces whole stored amounts. Input
validation rejects fractions, signs, exponent notation and grouped strings before
binding, because the database may round input to column scale. Reports parse
exact DECIMAL sums with a magnitude limit of 9,000,000,000,000,000 kyat.
Asia/Yangon remains the business timezone.
