# English and Myanmar localization

Clean installations use the clean-mmk-v3 identity. Keep earlier MMK and USD
databases with their matching private releases. The installer requires a
dedicated empty target.

Product and Category names and descriptions have separate `_en` and `_my`
columns. Supply at least one name. Blank optional translations store NULL.
Names and descriptions resolve independently, using the selected language
first and then the other. Both names are captured when making an order item
or stock movement. Analytics continues to rank by Product ID and historical
qualifying units.

The storefront defaults to Myanmar. Admin defaults to English. The two
preferences use separate non-sensitive, allowlisted cookies. The selector
uses the current page, accepts CSRF-protected POST and retains its query
filters. Locale changes leave the cart and business data alone. Currency
numbers are unchanged while the display can use Ks or ကျပ်.

`lang/en.php` defines stable interface keys. Add corresponding Myanmar entries
in `lang/my.php`. Use `translate()` with named placeholders such as `{name}`.
Substitution is single-pass and returns plain text. Escape at the rendering
boundary, or use `locale_html()` in HTML text and attributes. Missing Myanmar
keys fall back to English. A key missing in both dictionaries renders as the
key itself. Leave route names, SKUs, Slugs, protocol fields and logs in their
original form.

Admin Account Settings and order documents establish presentation context
after resolving the current account. Regular storefront routes use the
Customer preference, including when visited by an Admin. The current route
and its query string stay in place after a language change.

Order documents use the same localized Yangon date format in Customer and
Admin views. Order and payment values arrive in the session's Yangon wall
time. Refund values are converted once from UTC for presentation.

Use whole messages for actions and dynamic feedback. Keep order fulfilment,
payment and refunds distinct. Translate uncertain outcomes as unconfirmed
and preserve the existing same-operation recovery instructions. JavaScript
receives its messages in escaped, server-generated script attributes and
displays them using text and accessible attributes.

The font stack uses installed Myanmar Text, Noto Sans Myanmar or Padauk.
The application can use local fonts without a network request. Review
Myanmar wording with the owner, especially payment, stock, permission and
recovery messages. See [Testing](testing.md) for the check procedure.

Category and Product CSV use the selected Admin locale. Their template
headers, identifiers and stored currency values remain stable.
