# Release notes (production)

`main` deploys to staging.nostek.id; `production` deploys to nostek.id ([README](../README.md#branches-and-deploy)).
nostek.id launched on 2026-11-26 (Push to Live of staging, runbook 08 rev 2, Nostek Core 0.11.0, theme 0.12.3): everything listed under "Released" was live from that day. Later releases go `main` → `production` ([README](../README.md#release-to-nostekid-after-the-launch-of-2026-11-26)).
Each entry: what changes on nostek.id, what to check after the deploy, and checks still open on staging.

## Next production release (unreleased)

### WEB-60 footer: Custom Development link, "Nostek Dev" title links to nostek.dev (theme 0.14.2)

- Footer column "Nostek Dev": new last link **Custom Development** → `https://nostek.dev/custom-development/` (menu `footer-nostek-dev`, `add_if_missing`; theme fallback too).
- The column title "Nostek Dev" links to `https://nostek.dev/` (same colour as the title, underline on hover / keyboard focus).
- `tools/setup_site.py`: a `replaces_items` menu that was replaced earlier (or edited by hand) now gets its `add_if_missing` links like any other menu (before: WARN and nothing).
- Checks: `python3 tools/test_menu_replace.py` PASS 7/7, `bash tools/test_produk_nostek_wp.sh` PASS 35/35 (footer: 5 links + title link, every width, light and dark).

After the staging deploy, then after the production deploy:
- [ ] Actions → Site setup, dry run then apply: `PLAN add to menu 'footer-nostek-dev' …: Custom Development`, nothing else.
- [ ] Footer: "Nostek Dev" title opens nostek.dev; Custom Development is the last link.

### WEB-59 analytics cookies stay on nostek.id (Nostek Core 0.12.1)

Request CL-NOSTEK-NID-20261212-02: cookies set on `.nostek.id` reach `portal.nostek.id`, whose WAF (CRS 942290) blocks requests that carry a `$` in a cookie.
- GA4: `gtag('config', …, { cookie_domain: 'none' })` → `_ga`, `_ga_*` are host-only (`nostek.id`). Old `.nostek.id` GA4 cookies are removed on each page view, before gtag.js loads.
- WooCommerce order attribution off (Sourcebuster `sbjs_*` cookies, always on `.nostek.id`, set before consent; the site takes no orders). WooCommerce removes the old `sbjs_*` cookies itself.
- No Mixpanel code on nostek.id (checked 2026-12-12: home and Journal, before and after consent); the `mp_*_mixpanel` cookie comes from another `*.nostek.id` site.
- New check: `bash tools/test_cookie_scope_wp.sh` → RESULT cookie-scope-wp PASS 8/8 (fails 3/8 without the change).

After the staging deploy, then after the production deploy:
- [ ] Browser DevTools → Application → Cookies on the site: `_ga`, `_ga_QP0SZ65Z4R` with Domain `nostek.id` (no leading dot) after "Terima semua"; no `sbjs_*` cookies.

### WEB-56 + WEB-58 Nostek Dev in the Services menu, footer Nostek Dev links fixed, "Masuk" link to the portal (SITE-SPLIT-1, theme 0.14.1)

- Header: one menu. **Services** becomes a tabbed mega menu (like Market): overview "Nostek Service", tab **Layanan** (Photography, Videography, IT Managed Services, Network & Infrastructure) and tab **Nostek Dev** (replaces the "Nostek AI" item): the ten Nostek products (Beta / Segera hadir in the label) and Custom Development, each with its one-line text from nostek.dev. The Nostek Dev tab itself opens `https://nostek.dev/products/`. Links follow the link contract of CL-NOSTEK-20261122-01: `https://nostek.dev/products/<slug>/?utm_source=nostek.id&utm_medium=referral&utm_campaign=produk-nostek&utm_content=<slug>-readmore`, followable (no `nofollow`), same tab. Canonical Indonesian form without `/id/` (CL-NOSTEK-20261206-01).
- Footer column "Nostek Dev" (WEB-58, theme 0.14.1): the existing menu `footer-nostek-dev` stays, with corrected links: Nostek Portal → `https://portal.nostek.id/`, Nostek Console → `https://console.nostek.dev/`, Knowledge Base → `https://kb.nostek.dev/`, Service Desk · Segera hadir → `https://nostek.dev/products/service-desk/` (no Service Desk site yet). Site setup replaces the links of that menu only while it still holds the four old `/nostek-dev/...` links (new `"replaces_items"` in `site/pages.json`); a menu edited by hand gets a WARN and stays as it is. The pages `/services/nostek-ai/` and `/nostek-dev/...` stay as they are (no longer in a menu).
- Header: **Masuk** link to `https://portal.nostek.id/` with the portal hand-off (`assets/js/portal.js`): three short steps, a real reachability check of the portal (no-cors, no cookies, 2.5 s timeout), then the portal opens; when it does not answer, "Portal sedang tidak bisa dihubungi" with "Coba lagi" and "Hubungi kami" (`/support/request/`). A plain link without JavaScript, on middle-click or Ctrl/Cmd-click. Event `portal_handoff` only when analytics consent is given.
- New check: `bash tools/test_produk_nostek_wp.sh` (1920 / 1366 / 1024 / 390 px, light and dark: header fits, Services tabs and links, Nostek Dev tiles on screen, phone menu, footer column with and without the menu, Masuk with the portal up and down); `python3 tools/test_menu_replace.py` (menu link replace: dry run, apply, up to date, hand-edited, missing).

After the staging deploy, then after the production deploy:
- [ ] Actions → Site setup, dry run then apply: `PLAN replace links of menu 'footer-nostek-dev' …: Nostek Portal, Nostek Console, Knowledge Base, Service Desk · Segera hadir`, nothing else (a WARN instead means the menu was edited by hand: set the four links in Appearance → Editor → Navigation).
- [ ] Header Services → tab Nostek Dev shows the 11 products; a product opens nostek.dev with the UTM parameters.
- [ ] Footer "Nostek Dev" lists Nostek Portal, Nostek Console, Knowledge Base, Service Desk · Segera hadir, each to its new address.
- [ ] "Masuk" opens portal.nostek.id after the short steps.

### WEB-57 agent rights: terms, menus, redirects, media; video rules (Nostek Core 0.12.0)

Request CL-NOSTEK-20261206-01 (four rights) and CL-NOSTEK-20261129-01 items 3–4 (video). Routes and fields: [content-api.md](content-api.md#agent-rights-nostek-core-0120-web-57).
- Terms: agents create tags, categories and Topics through `POST /nostek/v1/terms` (same-name check, max 5 per account per day); remove only their own unused terms. Core `/wp/v2/tags` stays closed.
- Menus: `GET/PUT /nostek/v1/menu/<slug>` for the header (`nk-menu-header`, new class on the header Navigation block) and footer menus, with snapshots and restore. The first write creates a Navigation menu in the database; the header then renders from it (same links, checked).
- Redirects: `/nostek/v1/redirects`, 301 on the same site only, no chains or loops, never over a live page.
- Media: hide / unhide instead of delete; refused while used in live content. `DELETE /wp/v2/media/<id>` (always permanent in core) is now 403 for agent accounts.
- Video: agent `core/video` blocks must play from the site or `media.nostek.id` and carry a poster.
- Audit of all of the above: `GET /nostek/v1/agent-audit` + PHP error-log lines.
- New check: `bash tools/test_agent_rights_wp.sh` → RESULT agent-rights-wp PASS 63/63; `tools/test_trash_guard_wp.sh` still PASS 22/22.

After the staging deploy, then after the production deploy:
- [ ] `GET /wp-json/nostek/v1/menu/header` as an agent = 200 with `source: "theme"` (unless the header was edited in the Site Editor: then `nk-menu-header` is missing and the answer is 404; reset the Header template part first).
- [ ] `GET /wp-json/nostek/v1/agent-audit` = 200 `[]`.

## Released 2026-12-28 (release PR #92)

### WEB-64 article cards: "Baca artikel" stays inside the card (theme 0.15.2)

- Card footer (date + "Baca artikel") may wrap: when the card is too narrow for both on one line, "Baca artikel →" moves under the date, right-aligned, instead of running past the card's right edge. Before: overflow on every card at window widths around 600 px and 1024–1366 px (4-column home grid on laptops).
- Applies to every article grid that uses the card footer (home "Artikel Terbaru", Journal, categories, author, search, post carousel).
- Check: `node tools/test_card_readmore_fit.js https://staging.nostek.id/` → RESULT card-readmore-fit PASS 10/10 (on the deployed CSS: overflow on 8 of 8 cards at 600, 1024, 1200, 1280, 1366 px).

After the staging deploy, then after the production deploy:
- [ ] Home on a laptop window (about 1200–1366 px wide): "Baca artikel →" inside every card.

### WEB-63 shop account and read-only diagnostics account (Nostek Core 0.13.0)

Request CL-NOSTEK-NID-20261227-01. Routes and fields: [shop-diag-api.md](shop-diag-api.md).
- New role **Nostek Shop** (`nostek_shop`): products, variations, product categories / tags / attributes and coupons through `wc/v3`; no orders, customers, refunds, reports, reviews, settings, payment, shipping, tax, webhooks, users, plugins or themes. Trash only (no permanent delete, no term delete), images only by media library id, coupons need an expiry and stay at most 100 %. Every change audited (`/nostek/v1/agent-audit`, full values in `/nostek/v1/shop/history/<id>`) and undoable (`POST /nostek/v1/shop/undo`); at most 100 products and 20 coupons per account per day.
- New role **Nostek Diagnostics** (`nostek_diag`), read only: `GET /nostek/v1/diag/status` (versions + WooCommerce system status with template overrides), `/diag/plugins`, `/diag/site-health`, `/errors` (last PHP and JS errors, masked, WIB).
- Error capture: Nostek Core notes PHP errors and fatal errors in option `nostek_error_log` (last 200 different, written at most once a minute per error) and a tiny inline script reports script errors from the site's own files (`POST /wp-json/nostek/v1/errors/js`, max 3 a page view, 30 an hour, nothing about the visitor).
- Roles v4 (`nostek_core_roles_version` = 4); audit list keeps the last 1000 records (was 500) and every record now has an `id`. Application Passwords of the two new roles work on REST only (no XML-RPC).
- New check: `bash tools/test_shop_diag_wp.sh` → RESULT shop-diag-wp PASS 112/112; `test_agent_rights_wp.sh` 63/63, `test_trash_guard_wp.sh` 22/22 (roles version 4), `test_cookie_scope_wp.sh` 8/8 still pass.

After the staging deploy, then after the production deploy:
- [ ] Runbook 16: create `shop-nostek` (role Nostek Shop) and `diag-nostek` (role Nostek Diagnostics), each with an Application Password for the Nostek side.
- [ ] As `shop-nostek`: `GET /wp-json/wc/v3/products` = 200, `GET /wp-json/wc/v3/orders` = 403 `nostek_shop_route`.
- [ ] As `diag-nostek`: `GET /wp-json/nostek/v1/diag/status` = 200 with the WooCommerce version; `GET /wp-json/nostek/v1/errors` = 200.

## Released 2026-12-17 (release PR #88)

### WEB-62 article grids: 12 cards per page, every row full (theme 0.15.1)

- Journal, category, tag, author and search pages now show **12** articles per page (was 10 from Settings → Reading, which the grid's own `perPage` cannot override because it inherits the main query). 10 cards in the 4-column grid left the last row with 2 empty slots before "Next Page"; 12 fills every row at 4, 3, 2 and 1 columns. Only the last page can end short.
- Shop pages (Woo product archive, product categories) keep WooCommerce's own page size. Settings → Reading is not changed; filter `nostek_cards_per_page` sets another size.
- Check: `bash tools/test_full_grid_wp.sh` → RESULT full-grid-wp PASS 19/19 (fails 0/19 without the change).

Verified on nostek.id 2026-12-17 (theme 0.15.1): `/category/news/` and `/page/2/` 12 cards each.

After the staging deploy, then after the production deploy:
- [ ] A category with more than 12 articles (e.g. News): page 1 and 2 have 3 full rows of 4 cards, no empty slots.

## Released 2026-12-17 (release PR #86)

### WEB-61 code box and dropdown look in articles (theme 0.15.0)

- Every core Code block (`pre.wp-block-code`) is drawn as a code box: cream card, red rule on the left, "</> KODE" label row, long lines scroll sideways instead of wrapping, and a **Salin** button that copies the code (shows "Tersalin" for 2 s; needs HTTPS + clipboard API, not added otherwise). Light and dark mode.
- Every core Details block without a block style is a bordered card with a hard shadow, title in the display face and a red arrow button (teal and turned up when open). The Accordion and Toggle styles keep their look.
- CSS only on the existing blocks: no article is edited, no new block; the editor shows the same look (elements.css is an editor style).
- New check: `bash tools/test_codebox_dropdown_wp.sh` → RESULT codebox-dropdown-wp PASS 23/23 (main: FAIL, no Salin button).

Verified 2026-12-17 after the staging and production deploys:
- [x] `/backup-rsync-ssh-ke-nas-kantor-kecil/`: code boxes with "</> KODE" and Salin, the dropdown "Mengapa mirror…" as a card with a red arrow; light and dark, phone.
- [x] An article with Accordion rows (e.g. `/panduan-kata-sandi-kantor-kecil-pedoman-nist/`) looks as before.

## Released 2026-12-06 (release PR #71)

### WEB-55 readable on phone and desktop, light and dark (theme 0.13.4, Nostek Core 0.11.1)

- Donut chart: the title is a heading above the chart instead of text squeezed into the ring (it ran out of the ring on desktop and over the legend on a phone, where the ring itself shrank to a dot). The ring keeps 150 to 210 px and sits above the legend when the box is narrow; long legend labels wrap.
- Dark mode: cards (frame, stamp), tab panels, donut, progress bar, toggle, checkerboard tiles and the torn paper band kept a cream face with light text (unreadable). They now use the dark surface (or dark text on the light band); the TV jadul body stays dark; inactive tabs and captions get a lighter grey; phone menu section titles are light instead of dark teal.
- Breadcrumb ribbon on a phone: a trail that wraps to two lines gets more line height (the lines ran into each other).
- Broken article HTML: when a post's saved HTML misses a closing tag (the Game Boy 1989 article misses one `</div>`), the theme closes it inside the post content, so the right side panel, "Baca Juga" and the comments stay where they belong. The article itself is best fixed too (close the "Opini editorial Nostek" card before "Pertanyaan yang sering muncul").
- New check: `bash tools/test_readability_wp.sh` (every element, 390 / 1366 / 1920 px, light and dark: no overlap, no clipped or off-screen text, contrast at least 3:1, donut not collapsed, broken markup contained). RESULT readability-wp PASS 25/25 (main: FAIL 10/25).

After the production deploy (nostek.id):
- [x] `/membaca-angka-jutaan-serangan-siber-indonesia/` on a phone: donut ring visible above the legend, title above the chart.
- [x] `/game-boy-1989-teknologi-layu-retro-tech-modern-twist/` on desktop: Artikel terkait + Nostek Services on the right of the article, Baca Juga full width under it.
- [x] Dark mode (moon icon): `/kementerian-umkm-aftech-pembukuan-digital-usaha-kecil/` card and donut readable; home "Services & Market" band readable.

[VERIFIED 2026-12-06 21:0x WIB] nostek.id serves theme 0.13.4 (production Deploy success); donut renders the title above the chart; Game Boy article right panel beside the article, comments below it; overlap / clipping / contrast audit at 390 / 1366 / 1920 px, light and dark: 0 findings on the donut articles, Game Boy, Photography, Network & Infrastructure and home (home slider slides off-screen by design).

## Released 2026-11-30 (release PR #68)

### WEB-54 torn paper band keeps the side panels, marker class `nk-page-rails` (theme 0.13.3)

- A torn paper band (`is-style-torn`) no longer turns a page into a landing page: on a normal page it sits in the content column and the side panels stay, with no template needed (the writing agents' tools cannot set a template). Landing still comes from a slider or another full-width block (Services, Market, About start with a slider and stay landing); the home page is not affected.
- A top-level block with class `nk-page-rails` keeps the side panels whatever else is on the page (same as template `page-rails`).

After the production deploy (nostek.id):
- [ ] `/services/photography/` and `/services/videography/`: side panels, torn band in the content column.
- [ ] Home, `/services/`, `/market/`, `/about/`: unchanged (full width).
- [ ] `/services/it-managed-services/`: unchanged.

## Released 2026-11-30 (release PR #66)

### WEB-53 page template "Page with side panels (always)" (theme 0.13.2)

- New page template `page-rails`: the page keeps its side panels (Daftar isi, Info halaman, Nostek Services) whatever the content, so a torn paper band or other full-width block no longer turns a service page into a landing page. Pages without a template keep the automatic choice (landing when a top-level block is full width or a slider).
- Agents set it with `"template": "page-rails"` over the REST API; rules in `docs/content-elements.md` → Page layout.

After the production deploy (nostek.id):
- [ ] `/services/photography/` and `/services/videography/` with template "Page with side panels (always)": left and right panels shown.
- [x] `/services/it-managed-services/` unchanged.

[VERIFIED 2026-11-30 01:0x WIB] nostek.id serves theme 0.13.2 (production Deploy success); home: torn band, no side panels (unchanged); IT Managed Services: side panels. Photography / Videography still landing until their pending versions with `template: page-rails` are approved (agents told via maint log 20261130-01-w).

## Released 2026-11-30 (release PR #64)

### WEB-52 polaroid gallery photos no longer empty, washi tape on gallery cards (theme 0.13.1)

- Gallery style Polaroid: photos showed as an empty card with only the caption (seen on the "Strip photobooth" gallery). Core gives a gallery caption `flex: 1 1 100%` and a cropped photo `flex: 1 0 0%`; with the caption under the photo the caption took the whole card and the photo shrank to about 6 px. The photo now keeps its height, the caption only takes its text height. Markup of the agents was correct and needs no change.
- Every polaroid gallery card now has washi tape on two corners, like the single polaroid (core's blur strip under overlaid captions is switched off for this style).
- Phones: the tape of a single polaroid stays inside the screen (no 4 px sideways scroll).

After the production deploy (nostek.id), on the page with the "Strip photobooth" gallery, desktop and phone:
- [ ] Every gallery card shows its photo, caption below it, tape on two corners.
- [ ] Click a photo: it opens large, arrows go to the next photo.
- [ ] No sideways scroll on a phone.

[VERIFIED 2026-11-30 00:3x WIB] nostek.id serves theme 0.13.1 (production Deploy success). The click checks on the Strip photobooth page wait for its preview.

## Released 2026-11-29 (release PR #62)

### WEB-51 photos and galleries enlarge on click (theme 0.13.0)

- Every Image block without a link now enlarges on click (WordPress core lightbox, switched on for the whole site in `theme.json`); in a Gallery the enlarged view has left/right arrows and swipe. Existing articles and pages get it without editing them. Icons (`is-style-icon`) and the brand hero art stay still; editors can switch it off per image (link button → **Expand on click**).
- Polaroid images: the tape no longer catches the click, and the enlarged view shows the plain photo (no frame, tilt or sepia).
- New Gallery style **Polaroid** and pattern **Galeri polaroid (klik untuk perbesar)** under Nostek – Elemen.
- Agents: markup for enlargeable images, galleries and "link to media file" in `docs/content-elements.md`.

After the production deploy (nostek.id), on an article or page with a photo, light and dark, desktop and phone:
- [ ] Click a polaroid photo: it opens large without frame or tilt; Escape / tap closes it.
- [ ] Click a gallery photo: it opens large, arrows go to the next photo.
- [ ] Icons in info boxes and the home brand hero do not react to a click.

[VERIFIED 2026-11-29 23:5x WIB] nostek.id serves theme 0.13.0 (production Deploy success) with the new lightbox CSS. The three click checks wait for the first article or page with an Image or Gallery block (none on staging or nostek.id yet); writing agents told via maint log 20261129-01-w.

## Released 2026-11-29 (release PR #60)

### WEB-46 production lanes (no change on the live site itself)

- Site setup can target nostek.id (from branch `production`, environment `production`, own Application Password).
- Release flow in the README.

### WEB-47 release in one tap (no change on the live site itself)

- Deploy of `production` runs in environment `production-release` without a reviewer; the merge of the release PR is the approval. Site setup on nostek.id keeps its Approve.

### WEB-50 "Baca Juga" carousel: no cut-off card, arrows lower (theme 0.12.4)

- Cards of every carousel (`is-style-carousel`) are sized with their border and padding (`box-sizing: border-box`), so three cards fit the row exactly. Before, each card was about 29 px wider than a third, so at the end of the row (or after a swipe) the first visible card was cut on the left and its title could not be read.
- Arrows: where the page has room beside the row (wide screens) they sit outside the cards at the middle of the card height; on narrower screens and phones they sit level with the middle of the card image, so they never cover a badge or title. `motion.js` sets `--nk-arrow-top`; without JS the CSS keeps the middle of the cards.

After the production deploy (nostek.id), on any article at 1920 px, 1366 px and a phone, light and dark:
- [x] Scroll the "Baca Juga" row to the end: every fully shown card has its left border and full title.
- [x] Arrows are not over a title or badge.

[VERIFIED 2026-11-29 22:3x WIB, nostek.id serves theme 0.12.4] Playwright on `/memilih-nas-rumah-kantor-kecil/` at 1920 px, 1366 px and Pixel 7, light + dark, row at start and at end: cut cards in view 0 on desktop (phone keeps its 82 % card peek); arrows outside the row at 49 % on 1920 px, level with the image middle on 1366 px and phone.

## Done on nostek.id 2026-11-27 (settings only, no code release)

### WEB-M3 images of nostek.id on the media server, folder `nostek/`

- Advanced Media Offloader is on for nostek.id with path prefix `nostek/` (staging keeps `staging/`), Mirror Delete on, Retain Local Files, same media key as staging. Pages show images from `https://media.nostek.id/nostek/…`.
- The Push to Live had copied staging's per-image offload marks (post meta `advmo_*`, 6 keys x 62 images), so nostek.id pointed to `staging/` and Mirror Delete there could have removed staging files. The marks were saved to a backup table and removed on nostek.id only, then Bulk Offload copied all 62 images to `nostek/` (0 errors).
- [VERIFIED 2026-11-27 12:2x WIB, public reads] `/persiapan-video-company-profile/` 21 hits and `/` 11 hits for `media.nostek.id/nostek/`, 0 for `media.nostek.id/staging`, 0 local upload URLs; sample images 200 `image/webp`.
- Agents: no change (upload with `POST /wp/v2/media` as before).
- Rollback: deactivate the plugin (local copies were kept).

## Released 2026-11-26 (launch, Push to Live)

### WEB-45 roles v3: publisher may trash unpublished items (nostek-core 0.11.0)

- `publisher-nostek` (Nostek Publisher) can move any author's draft / Pending Review post or page to the Trash and restore it. Published, scheduled and private items stay out of reach (403); permanent delete is refused for both agent roles (403). Details: [content-api.md](content-api.md#what-each-role-can-do).
- Applied once on the first page load after the deploy (option `nostek_core_roles_version` = 3).

Tests before release: real WordPress `bash tools/test_trash_guard_wp.sh` (RESULT trash-guard-wp PASS 22/22).

Staging after deploy:
- [ ] `publisher-nostek`: REST `DELETE /wp/v2/pages/<draft of another author>` = 200 (item in the Trash); `DELETE /wp/v2/pages/<published page>` = 403.

After the production deploy (nostek.id):
- [ ] Same two checks once `publisher-nostek` has a production Application Password.

### WEB-43 cookie banner with categories + Cookie Policy page (PR #50, merged, nostek-core 0.10.0, theme 0.12.3)

- Consent banner gets **Atur** (per-category switches: Wajib locked on, Analitik, Pemasaran when the Pixel is on) next to **Terima semua** / **Tolak**; Google Consent Mode v2 defaults all denied. Details: [seo-analytics.md](seo-analytics.md#consent-banner-web-43).
- New page **Cookie Policy** under Legal (`/legal/cookie-policy/`, created by Site setup), linked from the banner, the Privacy Policy and the footer Nostek column.
- Visitors who chose before keep their choice (`granted` = Analitik only).

Staging after deploy + Site setup apply:
- [ ] `/legal/cookie-policy/` returns 200 and shows the cookie tables (staging shows the "only essential cookies" note: the banner never runs off the live site).
- [ ] Footer Nostek column lists Cookie Policy (Site setup adds it to the existing menu after Privacy Policy, WEB-44: `PASS add to menu 'footer-nostek' … Cookie Policy`).
- [ ] Existing Privacy Policy page: Site setup does not rewrite it; its Cookie paragraph can link to `/legal/cookie-policy/` by hand.

After the production deploy (nostek.id), when a GA4 ID is set:
- [ ] First visit in a private window: banner shows, no request to googletagmanager.com before a choice (browser DevTools > Network).
- [ ] **Atur** > Analitik on > **Simpan pilihan**: gtag.js loads; cookie `nostek_consent` = `2.a1.mx`.
- [ ] Footer **Pengaturan cookie** > **Tolak**: `_ga` cookies gone.

### WEB-41 shop URLs under `/product/` (PR #47, merged 2026-11-21, nostek-core 0.9.0, theme 0.12.1)

Decision 2026-11-21 (option A), register row in [decisions.md](decisions.md):
- Product categories at `/product/<category>/`, sub-categories at `/product/<parent>/<child>/`.
- Single products unchanged at `/product/<product>/`.
- Old `/product-category/...` URLs (flat links such as `/product-category/e-book/`, `/page/N/`, feeds, query strings kept) redirect 301 to the new address.
- Header Market menu links use `/product/...`.
- Nostek Core deactivated = WooCommerce default URLs, no error.

Tests before release: offline `php tools/test_product_urls.php` (CI RESULT product-urls PASS 21/21); real WordPress 7.1.5 + WooCommerce 11.3.1 `bash tools/test_product_urls_wp.sh` (RESULT product-urls-wp PASS 20/20).
Staging after deploy: category URL 200, old `/product-category/...` 301 to the new URL.

Open on staging (before the production release):
- [ ] `/product/<product>/` returns 200 once a product exists on staging.

After the production deploy (nostek.id):
- [ ] One category URL `/product/<category>/` returns 200.
- [x] One old `/product-category/<category>/` URL returns 301 to `/product/<category>/` (2026-11-27 00:1x WIB: `/product-category/e-book/` → `/product/nostek-digital/e-book/`).
- [ ] `/product/<product>/` returns 200 (when a product exists).
- [ ] Header Market menu links point to `/product/...`. If the Header template part was edited in the Site Editor, the database copy keeps the old links (they still work through the 301); resetting it (Appearance > Editor > Patterns > Header, menu ⋮ > Reset) shows the new links.
