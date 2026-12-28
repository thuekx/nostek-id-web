# Shop and diagnostics accounts (Nostek Core 0.13.0, WEB-63)

Request CL-NOSTEK-NID-20261227-01 (steps AT-9 and AT-10 on the Nostek side). Two accounts, each with its own
Application Password, created in WP Admin (Users → Add New) on staging first, then on nostek.id:

| User | Role | Who uses it | What for |
|---|---|---|---|
| `shop-nostek` | **Nostek Shop** (`nostek_shop`) | writer agent (second account, not the article account) | WooCommerce catalogue: products, variations, product categories / tags / attributes, small coupons |
| `diag-nostek` | **Nostek Diagnostics** (`nostek_diag`) | developer agent | read-only: WooCommerce system status, plugins, Site Health, last PHP / JS errors |

Both Application Passwords work on the REST API only (XML-RPC refused, `nostek_rest_only`). The roles are created by
Nostek Core on the first page load after the deploy (roles v4). Code: `plugins/nostek-core/includes/shop-rights.php`,
`includes/diagnostics.php`; check: `bash tools/test_shop_diag_wp.sh` → `RESULT shop-diag-wp PASS 112/112`.

## Nostek Shop

Uses the normal WooCommerce REST API (`/wp-json/wc/v3/…`, same fields as the WooCommerce docs).

**Open** (anything else = `403 nostek_shop_route`)

| Route | Methods |
|---|---|
| `/wc/v3/products`, `/wc/v3/products/<id>`, `/wc/v3/products/batch` | GET, POST, PUT, PATCH; DELETE `<id>` = Trash |
| `/wc/v3/products/<id>/variations`, `…/variations/<id>`, `…/variations/batch` | GET, POST, PUT, PATCH; DELETE `<id>` = Trash |
| `/wc/v3/products/categories`, `/tags`, `/attributes` (+ `/<id>`, `/batch`), `/attributes/<id>/terms` | GET, POST, PUT, PATCH (no DELETE) |
| `/wc/v3/coupons`, `/wc/v3/coupons/<id>`, `/wc/v3/coupons/batch` | GET, POST, PUT, PATCH; DELETE `<id>` = Trash |
| `/wp/v2/media`, `/wp/v2/media/<id>` (pick product images), `/wp/v2/users/me` | GET |
| `/nostek/v1/agent-audit`, `/nostek/v1/shop/history/<id>` | GET |
| `/nostek/v1/shop/undo` | POST |

**Refused**: orders, customers, refunds, reports, product reviews (reviewer e-mails), payment gateways, shipping, tax,
WooCommerce settings, webhooks, system status, users, plugins, themes, posts / pages, the Store API (cart / checkout).

**Rules**
- Delete = Trash only: `force=true` → `403 nostek_no_permanent_delete`; `batch` with `delete` → 403 (WooCommerce batch delete is permanent). Terms and attributes are never deleted by this account (`403 nostek_shop_no_term_delete`).
- Images by media library id only: `"images": [{"id": 123}]` (variations: `"image": {"id": 123}`). A `src` address → `400 nostek_shop_field`; new images are uploaded by the media account first.
- Not open (`400 nostek_shop_field`): `meta_data`, `downloads` / `download_limit` / `download_expiry` (downloadable files), coupon `email_restrictions` (personal data).
- Coupons: an expiry date (`date_expires`) is required, also on edit (`400 nostek_coupon_expiry`); percent at most 100 (`nostek_coupon_percent`; WooCommerce itself already answers `400 coupon_invalid_amount` above 100 or below 0). Value limits for coupons that pass without a person are kept on the Nostek side.
- Daily cap (WIB day, per account): at most **100 different products** (a variation counts for its product; editing a product already changed today stays open) and **20 different coupons** → `429 nostek_shop_limit`. Undo is not counted.

**Audit and undo**
- Every create, update, trash and undo of a product, variation or coupon: `GET /wp-json/nostek/v1/agent-audit?kind=product|variation|coupon|product_term|attribute&limit=50` (newest first): `id`, `kind`, `action` (`create`, `update`, `trash`, `undo`), `target` (`product:12`, `product:12/variation:14`, `coupon:15`, `term:product_cat:16`, `attribute:1`), `before`, `after` (changed fields only; values longer than 60 characters show as `<changed>`), `user`, `time` (WIB).
- Full values of the changed fields (descriptions included), last 20 changes of one item: `GET /wp-json/nostek/v1/shop/history/<id>` → `[{id, action, before, after, of, user, time}]`, newest first.
- Fields kept: product `name slug status featured catalog_visibility description short_description sku regular_price sale_price date_on_sale_from date_on_sale_to manage_stock stock_quantity stock_status backorders low_stock_amount sold_individually weight length width height tax_status tax_class category_ids tag_ids image_id gallery_image_ids attributes default_attributes purchase_note reviews_allowed upsell_ids cross_sell_ids product_url button_text menu_order virtual downloadable` (variations: the same without the product-only fields); coupon `code description status discount_type amount date_expires individual_use product_ids excluded_product_ids usage_limit usage_limit_per_user limit_usage_to_x_items free_shipping product_categories excluded_product_categories exclude_sale_items minimum_amount maximum_amount`. Dates are epoch seconds in the audit.
- `POST /wp-json/nostek/v1/shop/undo` `{"audit": "<id>"}` → `200 {undone, audit, target, after}`: an update puts the old values back, a create moves the item to the Trash, a trash restores the item with its old status, a product term rename / move is put back, a new product term is removed while no product uses it. When one of those fields changed again since → `409 nostek_undo_conflict` (`data.fields`): undo the newer change first. An undo is audited (`action: undo`, `after.undo_of`) and can itself be undone. Attribute changes are audited but not undone here.

## Nostek Diagnostics

Read only; every route is GET. Anything else = `403 nostek_diag_route`. Paths are relative to the WordPress folder;
other absolute paths, e-mail and IP addresses, URLs, long tokens and long numbers in texts show as `<path>`, `<email>`,
`<ip>`, `<url>`, `<token>`, `<n>`.

- `GET /wp-json/nostek/v1/diag/status` → `{time (WIB), wordpress, php, nostek_core, theme {name, slug, version}, woocommerce, system_status {environment, database {wc_database_version}, active_plugins, inactive_plugins, dropins_mu_plugins, theme (with `overrides` = template overrides, `has_outdated_templates`), security}}`. The WooCommerce sections are the ones of WooCommerce → Status, without the server path and server software line.
- `GET /wp-json/nostek/v1/diag/plugins` → `{checked (WIB, last update check), plugins: [{plugin, name, version, active, update, new_version, auto_update}]}`. No activate, install or update.
- `GET /wp-json/nostek/v1/diag/site-health` → `{time, counts {good, recommended, critical}, tests: [{test, status, label, badge, description}]}` (Tools → Site Health tests, direct and the async ones that can run directly). Cached 15 minutes; `?fresh=1` runs them again (at most every 5 minutes).
- `GET /wp-json/nostek/v1/errors?since=&level=&source=&limit=` → newest first `[{time (WIB, last seen), first, epoch, source: php | js, level: fatal | error | warning | notice | deprecated, file, line, message, count}]`. `since` = epoch seconds, ISO 8601 or `YYYY-MM-DD HH:MM` (WIB); `limit` 1–200 (default 50).
  - PHP: every error PHP reports (the site's own `error_reporting`), from the moment Nostek Core loads, and fatal errors (first line of the message, no stack trace). The same error is merged (`count`); a known error is written at most once a minute, so `count` is a lower bound on a busy site. Last 200 different errors (option `nostek_error_log`).
  - JS: script errors in visitors' browsers from this site's own files (`/wp-content/`, `/wp-includes/`), at most 3 a page view and 30 new reports an hour site-wide (`POST /wp-json/nostek/v1/errors/js`, open, nothing about the visitor is stored).
- `GET /wp-json/nostek/v1/agent-audit` (read the agents' changes) and `GET /wp/v2/users/me`.
