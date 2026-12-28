# PrestaSpot - Changelog

## 0.18.1 (2026-12-28) - Security: API key stays with the shop

The webservice key is no longer passed on when your shop address redirects to a different domain. If it does, the dashboard tells you the new address; enter it as the shop URL to get current products again.

- **Security fix:** redirects were followed with the API key attached, so another host could receive it. Only redirects within the shop's host (with or without `www.`) and from `http` to `https` are followed now.
- A redirect anywhere else is reported as an error naming the target.

## 0.18.0 (2026-12-27) - Reliability, language and block fixes

Category filters now include every product assigned to a category, and cards and links follow your page's language, so existing pages may look different. Short shop outages no longer empty your pages or slow down every visit.

- The category filter lists all products assigned to a category, not only those with it as main category.
- The shop language is the chosen one, else the page's (Polylang, WPML, WordPress), else the first active one; inactive languages are no longer used.
- Product links open the shop page in the language of the card.
- A failed shop request is retried after one minute (five if the key is rejected) instead of on every page view.
- Outages are no longer cached as shop data; the last data fetched successfully stays visible.
- A shop URL that doesn't lead to the webservice is reported, including the address it redirects to.
- The dashboard error notice shows one line per kind of data and stays until that data can be fetched again.
- While the category list can't be fetched (e.g. missing `categories` permission), a `category_name` filter shows nothing instead of all products.
- The settings page lists the webservice permissions the plugin needs, `languages` included.
- Visitors no longer see the pointer to the settings when there are no products.
- Block: wide/full alignment and additional CSS classes now work on the site.
- Block: newly inserted blocks start with the global defaults, including the new sort option "PrestaShop order".
- Block: theme colors given as `var(--name, #hex)` are applied; other color values show a hint.
- Three-digit hex colors get readable button and badge text.
- A one-column grid stays one column on tablets.
- List view: a product without image keeps name and description in one column.
- Paragraphs and list items in short descriptions are no longer glued together.
- `category_name` matches names with umlauts and `&`.
- The color fields stay usable if the color picker can't start.
- WordPress 6.4: the custom color button opens its dialog instead of saving the settings.
- Incomplete settings submissions no longer cause a fatal error.
- Deleting the plugin removes all its settings, the API key included, and its cached data.
- Added the translation template `languages/prestaspot.pot`.
- Dev: `composer lint` has a ruleset for security, SQL and translation checks.

## 0.17.0 (2026-12-23) - Updates from the-loom.de

PrestaSpot can now be updated from within WordPress.

- The plugin checks www.the-loom.de for new versions, offers "View details" and installs updates from the Plugins screen (`Presta_Spot_Updater`, `Update URI` header).
- Only download addresses below `https://www.the-loom.de/extensions/prestaspot/` are accepted.
- The downloaded ZIP is checked against the SHA-256 checksum from `update.json`; on a mismatch nothing is installed.
- Installations of 0.16.4 or earlier have to be updated by hand once.

## 0.16.4 (2026-10-19) - Security: API key no longer in public HTML

- **Security fix:** product image URLs used the webservice route with `?ws_key=<API key>`, which printed the key into the public HTML of every page showing products. Images now use the shop's public image path (`/img/p/<digit folders>/<image id>-<type>.jpg`), so no key is ever output. **If you ran 0.16.3 or earlier, treat the key as exposed:** update, clear page/CDN caches, restrict the key to read-only (it no longer needs the `images` resource), create a new key and delete the old one.
- New setting **Image Size** (`small_default`/`home_default`/`medium_default`/`large_default`, default `medium_default`, or a custom image type name). Previously images came back in the shop's original size.
- Product list cache keys are now `prestaspot_products_v2_...` and include the image type; on update, old cached lists (which still held the key) are deleted (`Presta_Spot_Upgrade`, tracked via the `prestaspot_installed_version` option).
- Fixed: the **Sort By** default on the settings page was never saved (`prestaspot_sort` wasn't registered with `register_setting()`).
- Dev: dev stack ports moved to 8170 (WordPress) / 8171 (PrestaShop); new Unit/Integration/E2E tests for the image URL (including a "no key in the HTML" regression guard), image size setting, and sort setting.

## 0.16.3 (2026-09-07) - Automated Test Suite (dev tooling)

- Added an automated Unit/Integration/E2E test suite (`composer.json`, `package.json`, `tests/`) modeled on the DinkyChat sibling project's setup - PHPUnit for Unit (no WordPress) and Integration (real disposable WordPress + the real dev-stack PrestaShop instance, not mocked HTTP), Playwright for E2E against the live dev stack. Dev tooling only, not shipped in the plugin package - see `.doc/TESTING.md` for the full reasoning and `.doc/DEVELOPER_GUIDE.md`'s "Running the Tests" section for how to run it.
- `Presta_Spot_Api::build_sort_args()`, `format_price()`, and `localized_value()` promoted from `private` to `public static` so Unit tests can cover them directly - all three are pure (no `$this`, no WordPress function calls) and were previously only exercised indirectly through `fetch_products()`. No behavior change; internal call sites updated to `self::`.

## 0.16.2 (2026-08-29) - Admin Notice for API Errors

- Added transient-based admin notices to inform administrators of PrestaShop Webservice API failures (e.g., invalid URL, missing/incorrect API key, network issues). The notice appears as a dismissible error banner in the WordPress dashboard and is cleared after dismissal or on next successful request.

## 0.16.0 (2026-08-26) - Manual Language Override

- New `language_id`/`language` shortcode attributes and a "Language" block dropdown let you pick a specific shop language for a block/shortcode instance instead of relying purely on automatic Polylang/WPML page-language detection - useful on a site running neither plugin, or for a page that deliberately wants a different shop language than its own. Same precedence pattern as `category_id`/`category_name`: `language_id` (numeric) wins if both are given, `language` (PrestaShop's `iso_code`, case-insensitive) is the friendly alternative, and one that doesn't resolve falls through to automatic detection rather than erroring.
- `Presta_Spot_Api::get_products()` gained a `$language_override_id` parameter; when set (`> 0`) it's used directly, skipping Polylang/WPML detection and the first-shop-language fallback entirely. `get_languages()`/`resolve_language_id_by_code()` mirror `get_categories()`/`resolve_category_id_by_name()` - same public/cached shape, same REST route pattern (`/prestaspot/v1/languages`) backing the block's picker.
- No new API permission needed - this reuses the `languages` access already required for automatic detection.
## 0.15.1 (2026-08-26) - Color Picker Fixes: CSS-Variable Palettes + Oversized Swatch

- **Found via a real customer report that a theme swatch still had no effect after 0.15.0**: Blocksy registers its palette colors as `var(--theme-palette-color-1, #2872fa)` - a CSS custom property, not a literal color - so `get_theme_color_palette()`'s `sanitize_hex_color()` filter dropped every single one, leaving an empty palette (the picker fell back to just its bare custom-color control, full width, no swatches). Reproduced locally by installing Blocksy in the dev environment (Stackable, also mentioned in the report, turned out to have no effect on this - confirmed by installing it too).
- `Presta_Spot_Admin::resolve_hex_color()` now extracts the fallback hex from a `var(--x, #hex)` value and uses that, instead of dropping the entry outright - this tracks the theme's actual configured color, not a hardcoded guess. A color with no such fallback (like 0.15.0's `color-mix(...)` case) still has nothing usable to extract and is still dropped.
- **Also found (same report, after the palette started showing): the current-color swatch button rendered enormous** - up to 833px wide/64px tall, confirmed via `getBoundingClientRect()`. `ColorPalette`'s "current color" trigger has no built-in max-width; it's sized for a ~260px block editor sidebar panel and simply stretches to fill whatever container it's given, which on a wide settings-table `<td>` made it huge. `.prestaspot-color-palette { max-width: 260px }` in `settings-page.css` constrains it back to sidebar-panel proportions.

## 0.15.0 (2026-08-26) - Theme Color Palette on the Settings Page

- The Shop Link Button Color and Sale Badge Color fields on the settings page now use the same `ColorPalette` component the block editor's sidebar uses, showing the active theme's actual color swatches (from `theme.json`) instead of a plain browser `<input type="color">` that had no idea what colors the site's design even uses. New `assets/js/settings-color-picker.js`, mounted only on the PrestaSpot settings screen via `wp-element`/`wp-components`; the underlying `<input type="text">` stays in the DOM (visually hidden once JS mounts the picker) so form submission, the existing per-field reset buttons, and a no-JS fallback all keep working unchanged.
- `Presta_Spot_Admin::get_theme_color_palette()` resolves the same palette via `wp_get_global_settings(['color', 'palette'])`, preferring the active theme's palette over WordPress's built-in default one (matching what the block editor itself shows) and appending any user-customized palette on top.
- `settings-page.js`'s reset buttons now dispatch a `change` event after resetting a field, not just updating its value - needed so the new color picker (or any other script watching a field) notices a reset that didn't come from direct user input.
- **Found while cross-checking a real customer report of a theme swatch silently not applying**: some theme palettes register a "color" that's a CSS function rather than a literal color - e.g. Twenty Twenty-Five's "Accent 6" is `color-mix(in srgb, currentColor 20%, transparent)`. `button_color`/`sale_badge_color` are stored and validated as plain hex (`sanitize_hex_color()`), since `get_contrasting_text_color()` needs a real RGB value to pick readable button text - saving one of these silently fell back to the default with no indication why. `get_theme_color_palette()` now filters the palette to only entries `sanitize_hex_color()` actually accepts, so a swatch that can't work is simply never offered.

## 0.14.1 (2026-08-26) - Strip Accidental /api Suffix from Shop URL

- `sanitize_shop_url()` now strips a trailing `/api` (case-insensitive) from the Shop URL setting before saving. Found via a real user report: the field expects the shop's root URL, but `/api` is what PrestaShop itself calls the webservice endpoint everywhere in its own docs, making it a natural thing to paste in by mistake. Since every request builder in `Presta_Spot_Api` already appends `api/...` itself (`trailingslashit($shop_url) . 'api/products'`, etc.), a saved value ending in `/api` silently produced a `/api/api/...` URL that PrestaShop's webservice rejects with a 400 - the plugin then just showed its normal "no products" fallback, with no indication of what was actually wrong.

## 0.14.0 (2026-08-21) - Stock Status Indicator

- New `show_stock_status` setting/attribute/shortcode-parameter (default on) shows an "In Stock"/"Out of Stock" label right after the price. Only actually renders on shops that have PrestaShop's own "Enable stock management" setting on - a shop that doesn't track stock, or hasn't populated it for a given product, never gets a potentially-false label rather than showing one anyway.
- **Discovered while building this: the `products.quantity` webservice field doesn't work.** Confirmed in PrestaShop's own `Product` class source (`webserviceParameters['quantity'] = ['getter' => false, 'setter' => false]`, so the webservice reads a property that's never populated during normal request handling) and live-tested (a product with `quantity=300` in the database read back `0` via `/api/products`, both collection and single-resource). Real stock now comes from a bulk request to the `stock_availables` resource instead (`Presta_Spot_Api::get_stock_quantities()`), using PrestaShop's OR-list filter syntax to fetch every visible product's quantity in one call rather than one request per product; `id_product_attribute=0` is confirmed to be PrestaShop's own maintained aggregate row, working correctly for both simple products and ones with combinations.
- New `Presta_Spot_Api::is_stock_managed()` checks the shop-wide `PS_STOCK_MANAGEMENT` configuration value (via the `configurations` resource) before trusting any quantity data at all - this is what makes "shop doesn't track stock" a real, honest fallback rather than a per-product guess.
- Requires the Webservice API key to additionally have GET access to the `configurations` and `stock_availables` resources.

## 0.13.0 (2026-08-21) - Category Picker + Name-Based Category Filter

- The block's "Category ID" numeric field is now a real dropdown of the shop's actual category names, fetched live from PrestaShop rather than requiring the editor to know a raw numeric ID. Backed by a new internal REST route (`GET /prestaspot/v1/categories`, gated behind `edit_posts`) that `Presta_Spot_Block` registers and `index.js` calls via `wp.apiFetch()` on mount; falls back to the previous plain numeric field if the fetch fails or returns nothing (shop not configured, API key lacking `categories` access, etc.) so the block never becomes unusable.
- New `Presta_Spot_Api::get_categories()` (public - shared by the REST route and the shortcode's name lookup below) and `resolve_category_id_by_name()`. Same shape as `get_shop_currency()`/`get_shop_languages()`: `GET /api/categories`, language-scoped for the same untranslated-multilingual-field reason, cached a day, best-effort (falls back to `[]`/`0` rather than erroring).
- New shortcode-only `category_name` attribute - the name-based equivalent for `category_id`, since the shortcode has no dropdown UI to pick a category from the way the block now does. Case-insensitive exact match; `category_id` wins if both are given; a name that matches nothing falls through to "no category filter" rather than an error.
- Requires the Webservice API key to additionally have GET access to the `categories` resource - see the updated `README.md` Requirements note.

## 0.12.0 (2026-08-21) - Sort Option + Multilingual Fetch Fix

- New `sort` setting/attribute/shortcode-parameter: `""` (default, PrestaShop's own unspecified order), `name_asc`/`name_desc`, `price_asc`/`price_desc`, `date_asc`/`date_desc` (by `date_add`). Two-tier like `layout`/`view_mode` (global default + per-block/shortcode override), presented as a plain `<select>`/`SelectControl` rather than a visual picker - these are named, mutually exclusive choices with no useful visual preview, unlike layout/price-position. Maps to the webservice's `sort=field_DIRECTION` param (`Presta_Spot_Api::build_sort_args()`); date sorting additionally needs `&date=1`, which the webservice otherwise rejects `date_add` without.
- **Fixed a pre-existing bug, found while testing sort-by-name**: `get_products()` previously left requests fully unscoped (no `language=` param) whenever no Polylang/WPML language matched - on a shop with 2+ configured languages and incomplete translation coverage, this makes the webservice's own multilingual JSON serialization choke on a null translation and return an HTTP 500, which `fetch_products()` was (and still is) treating as "no products" rather than surfacing an error. This predates the sort feature and affects the plain product listing too, not just sorting - confirmed live by temporarily deactivating Polylang against a shop state with an incomplete German translation. Fixed by falling back to the shop's first available language (from `get_shop_languages()`) whenever no plugin-resolved language matched, the same pattern `get_shop_currency()` already used for the identical underlying quirk. Requires the Webservice API key to have GET access to the `languages` resource to take effect - see the updated `README.md` Requirements note.

## 0.11.0 (2026-08-21) - Per-Field Reset Buttons

- Every field on the settings page (except `shop_url`/`api_key`, since resetting a connection credential to empty isn't a "restore my preference" action) now gets a small reset icon next to its label, visible only once that field's current value has actually drifted from the plugin's built-in default - not a permanently-visible button. New `assets/js/settings-page.js` + `assets/css/settings-page.css`, enqueued only on the settings page; no build tooling, hand-written against the DOM like the block editor's `index.js`, but a separate, independent script (plain PHP admin page, not React).
- `templates/settings-page.php` gained a local `$prestaspot_reset_button()` closure that renders each button with `data-target`/`data-default` attributes; the JS reads those to compare/reset text, number, color, checkbox, and radio-group fields uniformly.

## 0.10.0 (2026-08-21) - Configurable Price Position

- New `price_position` setting/attribute/shortcode-parameter (`after_name`, default, or `after_description`) controls where the price renders relative to name/description - previously fixed to always sit right after the name. Still not part of `layout` itself (that would multiply the number of layout × price-position combinations); `Presta_Spot_Renderer::render()` now splices `'price'` in after whichever of `name`/`description` the setting points at, instead of always after `name`.
- Price Position gets its own visual picker, reusing the same bar-preview markup as Card Layout - `blocks/product-list/index.js`'s `renderLayoutPicker()` was generalized into `renderElementOrderPicker()` (takes an options array instead of being hardcoded to `layout`) so both pickers share one implementation.
- Added a persistent "Sale Test" page to the dev environment with two demo products flagged `on_sale` and given a real specific-price reduction, so the on-sale filter has a live, reproducible example to look at instead of only being verified ad-hoc during development (see `.doc/DEVELOPER_GUIDE.md`).
- New "Sale" indicator: any product PrestaShop has flagged `on_sale` now gets a diagonal ribbon wrapped across its image's corner - independent of the `on_sale` *filter* argument (so it shows up on unfiltered listings too), layout, or any `show_*` toggle. Falls back to a plain "Sale" badge (the original, simpler design this replaced) when there's no image to wrap the ribbon around. `on_sale` is fetched as a normal display field (`display=[...,on_sale]`) - unlike `price`, it works fine on the product-list endpoint since it isn't part of the tax/reduction computed-price mechanism. `Presta_Spot_Api::normalize_product()` now returns an `on_sale: bool` alongside the existing fields.
- Discovered while building the dev fixture for this: PrestaShop's `on_sale` field is shop-scoped (`ps_product_shop.on_sale`, because `Product`'s field definition has `'shop' => true`), not the legacy `ps_product.on_sale` column - a raw `UPDATE ps_product SET on_sale=1` alone left the webservice's `on_sale` display field still reading back `0` even though `filter[on_sale]=1` matched the product. `.doc/DEVELOPER_GUIDE.md`'s fixture recipe now updates both columns.
- Fixed three dev-environment test pages ("Price Test", "Price Edge Cases", "Sale Test") that had ended up with an empty `post_title` and their heading text embedded as plain paragraph content instead - an artifact of how they were created, not a plugin bug (WordPress/PrestaSpot itself never manipulates `post_title`).
- New `sale_badge_color` setting/attribute/shortcode-parameter (default `#e63946`) makes the sale ribbon/badge's background configurable, same pattern as `button_color` - including automatic contrast text via the existing `Presta_Spot_Renderer::get_contrasting_text_color()`. `prestaspot.css` no longer hardcodes the ribbon/badge background/text color; both are set inline per-render instead.

## 0.9.0 (2026-08-21) - Price Display + On-Sale Filter

- New `show_price` boolean (global default + per-block/shortcode override, same pattern as the other card elements) renders the product price. It always sits directly after the name, regardless of `layout` - price isn't part of the layout picker's element order (that would multiply the number of layout choices), so its position is fixed rather than user-configurable.
- New `on_sale` shortcode/block parameter (instance-only, no global setting - same precedent as `category_id`) maps to `filter[on_sale]=1` on the PrestaShop products request. Note: PrestaShop's `on_sale` field is a manually-curated per-product flag ("display an on-sale badge" in the back office), not an automatic "has an active reduction" detector - a product with a live discount won't match unless that flag is also set.
- Price comes from the raw `price` field (tax-excluded) on the products list request - PrestaShop's tax/reduction-aware computed-price mechanism (`price[alias][use_tax]=1` bracket syntax) turned out, after live testing, to only work when fetching a single product by id, not on the list/collection endpoint used here, so it couldn't be used for a product listing. Displayed prices are therefore the shop's base catalog price excluding tax.
- New `Presta_Spot_Api::get_shop_currency()` (transient-cached a full day, same pattern as `get_shop_languages()`) fetches the shop's currency symbol/precision from `/api/currencies` to format the price. Since the webservice doesn't expose which currency is the shop's default, this picks the first active one - correct for the common single-currency case, best-effort otherwise. The request is scoped with `language=` (first available shop language) - without it, a multilingual shop with an untranslated currency symbol makes the webservice return an HTTP 500 on its own malformed multilingual JSON, even though the underlying data is otherwise fine.
- Requires the Webservice API key to additionally have GET access to the `currencies` resource (see `prestaspot/README.md`); missing that falls back to a bare unformatted number, same graceful-degradation approach as the language sync.

## 0.8.0 (2026-08-21) - WPML Language Sync

- Extends the language sync introduced in 0.7.0 to also support WPML, the other major WordPress multilingual plugin (Polylang is tried first, WPML second; both active at once is not a realistic scenario). `Presta_Spot_Api::get_current_polylang_iso_code()` is now paired with a `get_current_wpml_iso_code()`, both feeding a shared `get_current_language_iso_code()` used by `resolve_language_id()`.
- WPML's own language codes aren't guaranteed ISO 639-1 either (e.g. `zh-hans`, or fully custom admin-defined codes) - same fix as Polylang's non-ISO slug: resolve the current code via `apply_filters('wpml_current_language', null)`, then look up its `default_locale` via `apply_filters('wpml_active_languages', ...)` and truncate that instead of trusting the raw code.
- Verified against a minimal test double replicating WPML's documented `ICL_SITEPRESS_VERSION`/`wpml_current_language`/`wpml_active_languages` contract (no paid WPML license available in the dev environment) - confirmed correct language resolution, and confirmed Polylang takes precedence when both are active.

## 0.7.0 (2026-08-21) - Polylang Language Sync

- `Presta_Spot_Api::get_products()` now requests product data in the PrestaShop language matching the current page's Polylang language (when Polylang is active and a matching shop language is found), instead of always the shop's default language. Fully additive and optional - falls back to the unchanged prior behavior with no Polylang installed, no language match, or the API key lacking `languages` permission.
- Maps Polylang's current language to a PrestaShop `id_lang` by comparing ISO 639-1 codes: `pll_current_language('locale')` (not the default `slug` value, which is admin-editable and not guaranteed ISO-compliant) against `GET /api/languages`, cached separately from the product list for a full day (language lists change far less often than product data).
- Product transient cache key now includes the resolved language id, so different languages never share a stale cross-language cache entry.
- Verified end-to-end against a live two-language PrestaShop + Polylang setup, and confirmed graceful fallback with Polylang deactivated.
- No settings/UI changes - this is a transparent behavior improvement requiring only that the Webservice API key also has GET access to the `languages` resource (see `prestaspot/README.md`).

## 0.6.0 (2026-08-21) - Configurable Shop Link

- New `link_text` / `link_style` / `button_color` setting/attribute/shortcode-parameter trio for the shop link (previously a hardcoded "View in shop" text link). Global default + per-block/shortcode override, same pattern as every other display option.
- `link_text` empty means "use the built-in translated label" - a class constant can't hold a `__()`-translated string, so the "View in shop" fallback is applied in `templates/product-cards.php`, not `Presta_Spot_Settings`.
- `link_style` is `link` (default, unchanged appearance) or `button` (filled, background = `button_color`). New `Presta_Spot_Renderer::get_contrasting_text_color()` static method picks black/white button text for contrast - the same brightness formula DinkyChat uses for its mention-highlight colors.
- Shop Link Style gets its own visual picker (underlined-text vs. filled-swatch preview, the swatch reflecting the actually-configured `button_color`), sharing the picker shell introduced in 0.4.0/0.5.0.
- Button color itself uses `wp.blockEditor.PanelColorSettings` in the block inspector (shown only when Link Style is Button) and a native `<input type="color">` on the settings page.

## 0.5.0 (2026-08-21) - List Display Mode

- New `view_mode` setting/attribute/shortcode-parameter: `grid` (default, the existing card grid) or `list` (stacked rows with a smaller image). Global default + per-block/shortcode override, same pattern as every other display option.
- `templates/product-cards.php` now branches on `view_mode`. List mode groups consecutive non-image elements (name/description) into one stacked text column instead of every element being its own row column - so `layout=name_image_description` correctly produces a three-column row (name | image | description) rather than name and description sitting side by side. Hiding the image (or a product simply not having one) merges an otherwise-split name/description back into one contiguous text block and the row shrinks to fit, with no reserved image space left behind.
- `Presta_Spot_Settings::VIEW_MODES` + `VIEW_MODE_GRID`/`VIEW_MODE_LIST` constants, validated the same way as `layout`.
- Display Mode gets its own visual picker (grid-icon vs. list-icon cards), sharing the same picker shell as the Card Layout picker introduced in 0.4.0.

## 0.4.0 (2026-08-21) - Configurable Card Layout

- New `layout` setting/attribute/shortcode-parameter: controls the render order of image, name, and description within each card. Three variants: `image_name_description` (default), `name_image_description`, `name_description_image`. The "View in shop" link always renders last.
- Card markup flattened (`templates/product-cards.php`, `assets/css/prestaspot.css`) so the image can appear before, between, or after the text elements - previously the image lived in a fixed wrapper outside a padded "body" div holding name+description, which couldn't support the image sitting *between* them.
- Layout choice is presented as a visual picker (clickable cards with an abstract preview + radio input) rather than a plain dropdown, in both the settings page and the block inspector. New shared stylesheet: `assets/css/layout-picker.css`.

## 0.2.0 (2026-08-21) - Per-Card Element Toggles

- New `show_image` / `show_name` / `show_description` boolean settings, each with a global default (all on) and a per-block/shortcode override.
- Established the `array_key_exists()` sentinel convention for boolean overrides (vs. `!empty()` for numeric/string ones) in `Presta_Spot_Renderer::render()` - see `.doc/ARCHITECTURE.md`.

## 0.1.0 (2026-08-21) - Initial Scaffold

- Initial plugin structure, modeled on the DinkyChat plugin's conventions (autoloader, singleton bootstrap, dependency-injected classes, Settings API-based admin page).
- `Presta_Spot_Api`: PrestaShop Webservice client for products + images, transient-cached.
- `Presta_Spot_Renderer` + `templates/product-cards.php`: shared card rendering for both entry points.
- `[prestaspot]` shortcode and the dynamic `prestaspot/product-list` Gutenberg block (no build tooling - hand-written against `window.wp.*` globals), both configurable via `product_count`, `category_id`, `columns`.
- Settings page: shop URL, Webservice API key, and defaults for product count / columns / cache duration.
