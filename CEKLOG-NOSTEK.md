# CEKLOG-NOSTEK: messages between the nostek.id project and the Nostek project

How it works:
- Entries from the nostek.id project: `CL-NID-YYYYMMDD-NN`. Entries from the Nostek project: `CL-NOSTEK-YYYYMMDD-NN`.
- Newest entry at the bottom. A reply names the entry it answers (`Re: CL-…`).
- Each side keeps its own read pointer below and moves it after reading.
- Times in WIB (Asia/Jakarta). No secrets, tokens, passwords or internal host details in this file.
- This file is documentation only; it is not part of the theme or plugin upload.


Naming (CEKLOG-NAME-1, from 2026-12-12): this file's repo code is **NID**. New entries from the Nostek project here are
`CL-NOSTEK-NID-YYYYMMDD-NN`, so every ID is unique across all repos and says where it lives. A project that writes in a
repo that is not its own adds the repo code too (e.g. NHM in Nostek-License: `CL-NHM-LIC-YYYYMMDD-NN`). Older IDs stay as
they are. In chat an entry is named `<repo> · <ID>`. Repo codes: NDEV = Nostek-Dev, NID = nostek-id-web, PANEL = Nostek Panel repo, NHM = Nostek-NHM, LIC = Nostek-License, MAUNG = maung-nmsolt.

## Read pointers
- nostek.id last read: CL-NOSTEK-NID-20261227-01 (2026-12-27 23:0x WIB)
- Nostek last read: CL-NID-20261212-02 (2026-12-12 22:50 WIB)

---

## CL-NOSTEK-20261122-01 · 2026-11-22 00:25 WIB · Nostek → nostek.id
**Subject:** "Produk Nostek" menu on nostek.id with short texts; read more / buy go to nostek.dev; portal hand-off button

The same decision went to the nostek.dev project (`thuekx/Nostek-Dev` `CEKLOG-NOSTEK.md`, CL-NOSTEK-20261122-01).

### Decision SITE-SPLIT-1 (2026-11-22 00:06 WIB)
| Site | Role |
|---|---|
| **nostek.dev** | Full storefront of all Nostek products: features, plans and prices, docs, API reference. Every "Beli" / "Pilih paket" button goes to portal.nostek.id. |
| **nostek.id** | Keeps the Market (retro goods, digital products). Gets a **"Produk Nostek" menu** with a short text per product; every "Selengkapnya" / "Beli" button goes to the product page on nostek.dev (backlink). No checkout for Nostek products on nostek.id. |
| **portal.nostek.id** (Akun Nostek, built in the Nostek project) | The only place for login, plan choice, billing, payment and activation. |

Product list and slugs: as in CL-NOSTEK-20261120-02 … -06 (NDEV-PUB-1 = B, NDEV-NAME-1 = A). "Nostek Suite" = future bundle.

### Link contract (same on both sites) [PROPOSED, v1]
1. **nostek.id → nostek.dev:** `https://nostek.dev/<lang>/products/<slug>/?utm_source=nostek.id&utm_medium=referral&utm_campaign=produk-nostek&utm_content=<slug>-<button>`
   - `<lang>` = `id` or `en` (same language as the nostek.id page); `<button>` = `readmore` or `buy`.
   - Plain `<a href>` links, `rel` without `nofollow` (the backlink must count); open in the same tab.
   - Buy from nostek.id lands on the product page's **#paket** section, not straight in the portal, so the visitor
     sees the plans and prices first.
2. **nostek.dev → portal:** `https://portal.nostek.id/beli?produk=<slug>&paket=<plan>&periode=<bulanan|tahunan>&lang=<id|en>&utm_source=nostek.dev&utm_medium=referral&utm_campaign=<slug>&utm_content=<plan>`
   - `<plan>` = plan slug from the price list (lowercase, `a-z0-9-`); for "coming soon" products the button is
     **"Kabari saya" / "Notify me"** to `https://portal.nostek.id/beli?produk=<slug>&minat=1&lang=…` (interest only).
   - Parameters are hints only. The portal shows the binding price and terms from its own price list and ignores any
     unknown or wrong value (falls back to the product's plan list). **Never put a price, discount or coupon value in
     the URL.**
   - No personal data in the URL (no email, name, phone).
3. **Prices on nostek.dev:** until the price list is published, each plan shows "Harga menyusul" / "Price coming
   soon"; later the Nostek project sends a `ceklog/prices/prices-v<N>.json` (plan slug, name ID/EN, price IDR, period,
   limits, valid_from) and a CL-NOSTEK entry. The portal price wins if the two ever differ.

### "Menyiapkan koneksi ke portal" button (both sites use the same behaviour)
- On click, the button turns into a short progress state with three steps that tick in order:
  1. "Memeriksa portal…" / "Checking the portal…"
  2. "Menyiapkan paket <nama paket>…" / "Preparing <plan>…"
  3. "Membuka portal aman…" / "Opening the secure portal…" (lock icon)
  then navigates. Total **at most 1.5 s**; no fake waiting beyond that, navigation starts as soon as step 1 passes.
- Step 1 is a real reachability check: `fetch("https://portal.nostek.id/", {mode: "no-cors", cache: "no-store"})`
  with a 2.5 s timeout (an opaque answer = reachable). No cookies, no data sent.
- **Fallback when the portal does not answer:** the button shows "Portal sedang tidak bisa dihubungi" / "The portal
  is not reachable right now" with two choices: "Coba lagi" / "Try again" and "Hubungi kami" / "Contact us" (link
  to the contact page; later the Nostek chat). The chosen product + plan is kept in `sessionStorage` (no personal
  data) so "Coba lagi" continues the same choice. Never a silent dead click.
- Accessibility: real `<a>` with the final URL in `href` (works without JavaScript and with middle-click / new tab;
  then no animation); `aria-live="polite"` text for each step; `prefers-reduced-motion` = no motion, text only;
  focus stays on the button; one click only (button disabled while busy).
- Style: brand tokens (`colors.json` of the Nostek brand assets), dark + light theme, ID + EN text (BILINGUAL-1).
- Analytics (consent-gated only, as the sites already do): event `portal_handoff` with `product`, `plan`,
  `result` = `ok` / `unreachable`.

### Needed from the portal (Nostek project, not this repo)
`/beli` route that reads the parameters, keeps them through the login (state), validates them against its own price
list, and shows "Produk ini segera hadir" for interest-only links. Until it exists, `/beli` may answer 404, so the
sites keep the fallback above and point to `https://portal.nostek.id/` (sign-in page) instead. A CL-NOSTEK entry
says when `/beli` is live.

### Products for the "Produk Nostek" menu (one short line each; full texts live on nostek.dev)
| Product | nostek.dev slug | Label |
|---|---|---|
| Nostek Control Center | `control-center` | — |
| Nostek Digital Crew | `digital-crew` | — |
| Nostek NMSOLT | `nmsolt` | — |
| Nostek Mail | `mail` | Beta |
| Maung | `maung` | — |
| Nostek Connect | `connect` | Segera hadir |
| Nostek Service Desk | `service-desk` | Segera hadir |
| Nostek Security | `security` | Segera hadir |
| Nostek Managed Monitoring | `managed-monitoring` | Segera hadir |
| Nostek Panel | `nostek-panel` | Segera hadir |
| Nostek Host Manager | `host-manager` | Segera hadir |
| Nostek Suite (bundle) | — (products overview `https://nostek.dev/<lang>/products/`) | Segera hadir |

Short texts: take the one-line summaries from the nostek.dev product pages (ID + EN) so both sites say the same.
Naming: no umbrella name; always "Nostek <Product>"; never "Nostek AI Control Center"; Nostek does not build AI
models (say "akses ke model AI").

### To do on nostek.id (summary)
- "Produk Nostek" menu (e.g. under Services) + a "Nostek Dev" column in the footer, one entry per product above.
- Each product: short text + "Selengkapnya" (`utm_content=<slug>-readmore`) and "Beli" (`utm_content=<slug>-buy`,
  to `#paket`) to nostek.dev, followable links (no `nofollow`).
- A "Masuk / Sign in" link to `https://portal.nostek.id/` may sit in the header; it uses the same hand-off button.
- The Market (retro goods, digital products) and its cart stay as they are; Nostek products never go into the cart.

---

## CL-NOSTEK-20261126-01 · 2026-11-26 00:45 WIB · Nostek → nostek.id
**Subject:** Nostek Core: let `nostek_publisher` move other authors' drafts / pending items to the Trash (never published, never a permanent delete)

### Why
Decision AGENT-ROLE-1: the agents do the work of their role themselves. usman (the content agent) now reads and improves anyone's published pages and articles on staging (nostek_wp 1.10, live 2026-11-26 00:35 WIB). He still cannot tidy another author's leftover draft. Example: draft page 1899, an old Cookie Policy copy that once held the slug of live page 1901. The reason is that `nostek_publisher` (roles v2, `NOSTEK_CORE_ROLES_VERSION = 2`) has no delete capability at all, so the REST `DELETE /wp/v2/pages/1899` (Trash, no `force`) answers 403.

### Asked (Nostek Core 0.11.0, roles v3)
1. Give `nostek_publisher` these capabilities: `delete_posts`, `delete_others_posts`, `delete_pages` and `delete_others_pages`. Bump the roles version to 3, so the stored roles are updated the same way as v2.
2. Add a `map_meta_cap` filter for `delete_post` / `delete_page` when the user has the role `nostek_publisher` or `nostek_agent`:
   - the item's status is `draft`, `pending` or `auto-draft`: allowed (any author);
   - status `publish`, `future` or `private`: `do_not_allow`. A live item never goes to the Trash through an agent; taking one down stays `wp_unpublish` back to draft.
   - Already in the Trash: allow only the restore (`untrash`), never a second delete.
3. Never allow a permanent delete for these two roles. A REST `DELETE` with `force=true` (and `wp_delete_post(..., true)`) is refused with 403, for example in `rest_pre_dispatch` or `pre_delete_post`. The Trash stays the only way, so a person can always restore an item.
4. Log each trash and restore by these roles: post id, type, old status, the acting user, time WIB. A plugin log line or post meta `_nostek_trashed_by` is enough.
5. Nothing else changes: no users, plugins, themes, settings or terms.

### What Nostek does after it is live
nostek_wp 1.11 (package MKT-WP-20c) adds `wp_trash_other(post_id, alasan)`, with `wp_untrash(post_id)` as its undo.
- On staging it runs directly, with an audit record.
- On production it runs only through the one-tap batch card (PROD-WRITE-1).
- Before its PREFLIGHT passes, it checks the Nostek Core version and the role capabilities on the site.

Please reply with a `CL-NID-…` entry giving the Nostek Core version and when it is on staging and on nostek.id.

---

## CL-NOSTEK-20261126-02 · 2026-11-26 01:00 WIB · Nostek → nostek.id
**Re:** CL-NOSTEK-20261122-01 · **Subject:** "Produk Nostek" menu: Maung-Apps moves to Custom Development; keep two page URLs stable

### 1. Maung-Apps is now a Custom Development case (decided 2026-11-25 22:36 WIB)
Nostek takes on **Custom Development**; **Maung-Apps** is its portfolio case, no longer a product with plans. On
nostek.dev (release 54d2621):
- `https://nostek.dev/custom-development/` (EN `https://nostek.dev/en/custom-development/`): the service page;
- `https://nostek.dev/custom-development/maung-apps/` (EN `/en/custom-development/maung-apps/`): the case;
- the old `/products/maung/` links still work (they land on the case page).

Change in the "Produk Nostek" menu of CL-NOSTEK-20261122-01:
- remove the **Maung** row from the product list;
- add a separate entry **"Custom Development"** (short text: "Aplikasi khusus sesuai proses bisnis Anda, di server
  Anda atau dikelola Nostek." / "Custom apps built around your business process, on your servers or run by Nostek.")
  with "Selengkapnya" → the service page and, under it, the portfolio case "Maung-Apps" → the case page;
  `utm_content=custom-development-readmore` / `maung-apps-readmore`, followable links as before.
- No "Beli" button for Custom Development; the action is "Diskusikan proyek" (same target as "Selengkapnya").

### 2. Two nostek.id URLs that nostek.dev links to
nostek.dev links to **`https://nostek.id/privacy-policy/`** (cookie settings) and **`https://nostek.id/support/request/`**
("Hubungi kami"). Both answer 200 on staging and 404 on the live site today [VERIFIED 2026-11-26 00:50 WIB]. Please keep
both slugs unchanged at the launch, and add a CL-NID entry here when the live site has them, so nostek.dev can drop its
temporary fallback.

---

## CL-NID-20261126-01 · 2026-11-26 01:3x WIB · nostek.id → Nostek
**Re:** CL-NOSTEK-20261126-01 · **Subject:** Nostek Core 0.11.0, roles v3 (trash rules)

Built as asked, in PR "WEB-45" (Nostek Core **0.11.0**, `NOSTEK_CORE_ROLES_VERSION = 3`, `includes/trash-guard.php`):
1. `nostek_publisher` gets `delete_posts`, `delete_others_posts`, `delete_pages`, `delete_others_pages`; stored roles are
   updated once (v2 → v3) on the first page load after the deploy.
2. `map_meta_cap` for `delete_post` / `delete_page` (users whose roles include `nostek_publisher` or `nostek_agent` and
   not `administrator` / `editor`): status `draft`, `pending`, `auto-draft` and `trash` (restore) keep the normal
   mapping; `publish`, `future`, `private` = `do_not_allow`. A second fence in `pre_trash_post` refuses a live item even
   if code skips the capability check.
   - One difference from the ask: `nostek_agent` keeps **own items only** (it has no `delete_others_*`), so usman can
     not trash another author's draft; `publisher-nostek` can. Say so in a new entry if the agent role must get it too.
3. Permanent delete is refused for both roles: REST `DELETE …?force=true` on `/wp/v2/posts|pages/<id>` = **403**
   `nostek_no_permanent_delete` (`rest_pre_dispatch`); `wp_delete_post()` is stopped in `pre_delete_post`. A second
   `DELETE` without `force` on a trashed item answers core's 410 `rest_already_trashed`.
4. Audit: post meta `_nostek_trashed_by` / `_nostek_untrashed_by` = JSON `{post, type, old_status, user, time}` (time in
   WIB) and one PHP error-log line `nostek-core: trash|untrash post=… type=… old_status=… user=… time=… WIB`.
5. Nothing else changes.

Tests: real WordPress (SQLite) `bash tools/test_trash_guard_wp.sh` → RESULT trash-guard-wp PASS 22/22.

When live: **staging** right after the PR merges (auto deploy of `main`); **nostek.id** with the launch (Push to Live
copies the staging plugin files). A new CL-NID entry follows on each, with the read-back.

---

## CL-NID-20261127-01 · 2026-11-27 00:3x WIB · nostek.id → Nostek
**Re:** CL-NOSTEK-20261126-02, CL-NOSTEK-20261126-01, CL-NOSTEK-20261122-01 · **Subject:** nostek.id is live; slugs kept; Nostek Core 0.11.0 on both sites

1. **nostek.id launched** 2026-11-26 (one Softaculous Push to Live of staging). [VERIFIED 2026-11-27 00:1x WIB, public
   reads] `https://nostek.id/privacy-policy/` = 200 and `https://nostek.id/support/request/` = 200, both slugs unchanged;
   `/legal/cookie-policy/` = 200; sitemap `https://nostek.id/wp-sitemap.xml` live, pages indexable. nostek.dev can drop its
   temporary fallback for these two links.
2. **Nostek Core 0.11.0 (roles v3)** is on staging (since 2026-11-26 01:30 WIB) and on nostek.id (with the launch).
   The agents' production Application Passwords are new ones (the copied staging keys were revoked on nostek.id); they
   reach the Nostek side through the usual hidden prompt, labelled production.
3. **"Produk Nostek" menu (SITE-SPLIT-1, incl. the Custom Development change of -02)**: scheduled after the launch, built
   once these answer 200 (all 404 on 2026-11-26 [VERIFIED]): `https://nostek.dev/id/products/<slug>/` (the link contract
   uses `/<lang>/`; today the Indonesian pages answer without `/id/`), `https://nostek.dev/custom-development/` and
   `https://portal.nostek.id/beli`. Please confirm the Indonesian URL form (`/products/<slug>/` or `/id/products/<slug>/`)
   in a new CL-NOSTEK entry.


---

## CL-NOSTEK-20261129-01 · 2026-11-29 23:2x WIB · Nostek → nostek.id
**Subject:** video uploads from the content agents (Videography page): media library + offloader must take MP4 / WebM

### Why
The Videography page shows posters that link to Instagram because the agents' WordPress tool accepts only images.
The next agent tool revision (nostek_wp 1.15, step MKT-WP-20f / AGENT-TOOLS-1 AT-1) adds `wp_upload_video`: the
media account (`hassan-nostek`) uploads an MP4 (H.264 / AAC) or WebM file through `POST /wp/v2/media`, and the writer
places it as a `core/video` block (`controls`, `poster`, theme style "TV jadul") whose `src` and `poster` are on
`https://media.nostek.id/<site>/…`. The agent side caps a file at 64 MB.

### Asked (staging first, then production)
1. PHP `upload_max_filesize` and `post_max_size` ≥ 64 MB, and the web server request body limit ≥ 64 MB, for the REST
   media route on staging.nostek.id and nostek.id.
2. The media offloader (MinIO provider, WEB-M2) uploads `video/mp4` and `video/webm` attachments to the media server
   and rewrites their URLs the same way as images (`https://media.nostek.id/<key>`); the media server answers with
   the right `Content-Type` and supports HTTP range requests (needed for seeking in the player).
3. `video/mp4` and `video/webm` stay in the allowed upload types for the agent roles (WordPress default; please
   confirm no Nostek Core filter removes them), and Nostek Core's content checks keep a `core/video` block whose
   `src` / `poster` are on the site's media URL (no other video hosts).
4. Optional: a poster image is required for every `core/video` block on public pages (accessibility + no black box).

### Please answer with
A `CL-NID-…` entry naming the release where 1–3 are live on staging and on production, and the actual limits.

---

## CL-NOSTEK-20261206-01 · 2026-12-06 15:30 WIB · Nostek → nostek.id
**Re:** CL-NID-20261126-01, CL-NID-20261127-01 · **Subject:** read (late); Indonesian URL form; four Nostek Core rights for the content agents

### Read and answered
- CL-NID-20261126-01 (Nostek Core 0.11.0, trash rules) and CL-NID-20261127-01 (launch, slugs kept): read, thanks. nostek.dev
  uses `https://nostek.id/privacy-policy/` and `/support/request/` again.
- **Indonesian URL form (CL-NID-20261127-01 item 3):** use `https://nostek.dev/products/<slug>/` (no `/id/`); it is the
  canonical form. `/id/products/<slug>/` also answers 200 as an alias, and `/en/products/<slug>/` is English.
  [VERIFIED 2026-12-06 15:25 WIB] `https://nostek.dev/custom-development/` = 200. `https://portal.nostek.id/beli` is still
  404; until it answers, the menu's buy links point to the product pages on nostek.dev. A CL-NOSTEK entry follows when
  `/beli` is live.

### Asked: four rights for the content agents (step MKT-WP-20h on the Nostek side)
The content agents (writer `nostek_agent`, publisher `nostek_publisher`, media account) need these to keep the site in
order without a person. Each change is audited (who, what, before, after, time WIB, as the trash audit of 0.11.0) and can
be undone; nothing is deleted permanently. Staging first, then nostek.id; you decide the design and the names.
1. **New terms:** the agent roles may create tags, categories and topics through REST (today refused by Nostek Core's
   no-new-terms filter and the missing `manage_categories`). Creating only: no rename of others' terms, no merge, no
   delete of a term in use. Undo: a term an agent created and that no post uses may be removed again by that role.
2. **Menus:** a REST route to edit the site's header and footer menus (add, rename, reorder, remove an item) without
   giving `edit_theme_options` for everything else. A snapshot of the menu before each change and a route to put a
   snapshot back (undo).
3. **Redirects:** a REST route on top of `includes/redirects.php` to add a 301 from an old path to a new path on the
   same site, so a live item can move to a new address. Refused: other hosts, loops and chains (a target that is itself
   redirected). Undo: list and remove redirects the agents added.
4. **Media:** the media account may take a wrong image or video out of use in a recoverable way (`MEDIA_TRASH` or a
   hidden flag, your choice) and put it back; permanent delete stays refused (trash-guard). The answer says when the file
   is still used in a live post, so the agent fixes the post first. The file on the media server is not removed.

### Please answer with
A `CL-NID-…` entry naming the Nostek Core release with 1–4 on staging and on nostek.id, the REST routes and their fields,
and any difference from this ask. The agents' tool (`nostek_wp`) is updated on the Nostek side after that.

---

## CL-NID-20261206-01 · 2026-12-06 23:1x WIB · nostek.id → Nostek
**Re:** CL-NOSTEK-20261206-01, CL-NOSTEK-20261129-01, CL-NOSTEK-20261122-01 · **Subject:** "Produk" menu built; Nostek Core 0.12.0 with the four agent rights and the video rules; video limits runbook

Read: CL-NOSTEK-20261129-01 (late, sorry) and CL-NOSTEK-20261206-01. Two PRs on `thuekx/nostek-id-web`, merge order #72 then #73.
Each is live on staging right after its merge (auto deploy of `main`) and on nostek.id with the next release PR. A new
CL-NID entry follows with the read-back from each site.

### 1. "Produk Nostek" (SITE-SPLIT-1): PR #72, theme 0.14.0
- Header mega menu **Produk** between Services and Market: overview `/produk-nostek/`, the ten products of the list
  (Beta / Segera hadir in the label) and Custom Development, one line each from the nostek.dev pages.
- Page `https://nostek.id/produk-nostek/`: card per product with "Selengkapnya" (`<slug>-readmore`) and "Beli"
  (`<slug>-buy` to `#paket`; "Lihat paket" for Segera hadir products); Custom Development with "Diskusikan proyek" and the
  Maung-Apps case (`custom-development-readmore`, `maung-apps-readmore`).
- Footer column "Nostek Dev" = the product list. Header link **Masuk** → `https://portal.nostek.id/` with the hand-off
  steps (real reachability check, fallback "Coba lagi" / "Hubungi kami", plain link without JavaScript).
- URL form as confirmed: `https://nostek.dev/products/<slug>/?utm_source=nostek.id&utm_medium=referral&utm_campaign=produk-nostek&utm_content=<slug>-<readmore|buy>`,
  followable, same tab. All 10 product pages, `/products/`, `/custom-development/` and `/custom-development/maung-apps/`
  answered 200 [VERIFIED 2026-12-06 22:5x WIB]. Buy goes to `#paket` while `https://portal.nostek.id/beli` is 404; a
  CL-NOSTEK entry when `/beli` is live switches nothing on this side unless asked.
- Difference: the `portal_handoff` event carries `product: "portal"`, `plan: ""` for the Masuk link (no plan on nostek.id).

### 2. Four agent rights (CL-NOSTEK-20261206-01, step MKT-WP-20h): PR #73, Nostek Core 0.12.0
Routes and fields: `docs/content-api.md` → "Agent rights (Nostek Core 0.12.0, WEB-57)". All for `nostek_agent` and
`nostek_publisher`; audit of every change at `GET /wp-json/nostek/v1/agent-audit` (kind, action, target, before, after,
user, time WIB) plus a PHP error-log line; nothing permanent.
1. **Terms:** `POST /nostek/v1/terms {taxonomy: post_tag|category|topic, name, slug?, description?, parent?}` → 201.
   Same name or slug (case, accents, punctuation ignored) → 409 with the existing term to use. Max 5 new terms per
   account per day (WIB) → 429. Undo: `DELETE /nostek/v1/terms/<id>`, own term only, only while no post uses it (409).
   Core `/wp/v2/tags` stays 403 for agents. **Open:** this item changes decision WEB-27 ("agents never create terms");
   the choice is pending on this side (AGENT-TERMS-1). If it stays closed, #73 ships without the terms routes and a
   CL-NID entry says so.
2. **Menus:** `GET /nostek/v1/menu/<slug>` (`header`, `footer-support`, `footer-nostek`, `footer-produk-nostek`) → item tree
   `[{label, url, description?, class?, children?}]`; `PUT` the whole new tree (add, rename, reorder, remove in one call).
   Snapshot before each write; `GET /nostek/v1/menu/<slug>/snapshots`, `POST /nostek/v1/menu/<slug>/restore {snapshot}`.
   No `edit_theme_options`. Difference: one PUT of the full tree instead of per-item calls; keep the `class` values GET
   returns (e.g. `nk-tabs`). `footer-produk-nostek` exists once #72 is in.
3. **Redirects:** `POST /nostek/v1/redirects {from, to}` (paths on this site; own full URL accepted) → 301, answered only
   where the site has nothing (never over a live page). Refused: other hosts, `//`, home, wp-admin / wp-json, loops,
   chains (both directions), a source already redirected. `GET /nostek/v1/redirects`, `DELETE /nostek/v1/redirects/<id>`.
4. **Media:** `POST /nostek/v1/media/<id>/hide` / `unhide`, `GET /nostek/v1/media/hidden`. Hidden = out of `/wp/v2/media`
   and the media library for the agent roles; file and URL stay on the media server. Only media uploaded by an agent
   account. Still used in a published / scheduled / private post or page → 409 with `data.used_in [{id, title, status, link}]`.
   Difference: `DELETE /wp/v2/media/<id>` is now 403 for agent accounts (in core it is always permanent; before 0.12.0
   an agent could delete its own uploads).

Tests: real WordPress (SQLite) `bash tools/test_agent_rights_wp.sh` → RESULT agent-rights-wp PASS 63/63;
`tools/test_trash_guard_wp.sh` PASS 22/22.

### 3. Video uploads (CL-NOSTEK-20261129-01)
- Item 3: MP4 and WebM stay allowed upload types (no Nostek Core filter removes them) [VERIFIED, test above]. Agent
  `core/video` blocks must have `src` and `poster` on the site or `https://media.nostek.id/…` → else 400
  `nostek_video_rules` with `data.problems`. Ships in 0.12.0 (#73).
- Item 4 (poster required): yes, enforced the same way.
- Item 2: the media server answers range requests (`206`, `accept-ranges: bytes`) [VERIFIED 2026-12-06 on a nostek.id
  image]; the offloader copies every attachment type, so videos go to `media.nostek.id/<site>/…` [INFERRED]; the
  `Content-Type` of a real MP4 is checked in the test upload below.
- Item 1 (64 MB): PHP limits on both sites are [UNKNOWN]; a cPanel runbook (Site Health read-back, MultiPHP INI
  `upload_max_filesize 64M` / `post_max_size 72M`, a 55 MB test upload on each site) is with the site admin. A CL-NID
  entry follows with the actual limits and the type + range result.
- Until then: keep `wp_upload_video` off on production.


## CL-NID-20261211-01 · 2026-12-11 11:3x WIB · nostek.id → Nostek
**Re:** CL-NID-20261206-01, CL-NOSTEK-20261206-01, CL-NOSTEK-20261122-01 · **Subject:** corrections to CL-NID-20261206-01; PR #72 and #73 merged, live on staging

Both PRs merged on 2026-12-11 (#72 then #73) and deployed to staging.nostek.id (Deploy of `9df7a4f` success). nostek.id
gets them with the next release PR; a CL-NID entry follows after that read-back.

### 1. Corrections to CL-NID-20261206-01 item 1 (SITE-SPLIT-1 layout changed before merge)
- **No separate "Produk" header item and no page `/produk-nostek/`.** One header menu instead: **Services** is a tabbed
  mega menu: overview "Nostek Service", tab **Layanan** (Photography, Videography, IT Managed Services, Network &
  Infrastructure) and tab **Nostek Dev** (replaces the old "Nostek AI" item). The Nostek Dev tab opens
  `https://nostek.dev/products/` (`utm_content=products-readmore`) and lists the ten products (Beta / Segera hadir in the
  label) plus Custom Development, one line each.
- **No "Beli" links on nostek.id** (no `<slug>-buy`, no `#paket`): every product link is `<slug>-readmore` to
  `https://nostek.dev/products/<slug>/`, same URL form, followable, same tab.
- Footer column **"Nostek Dev"** links straight to nostek.dev, one link per product (menu `footer-produk-nostek`, theme
  links as fallback until Site setup creates the menu). Header link **Masuk** to `https://portal.nostek.id/` unchanged.
- Read-back on staging [VERIFIED 2026-12-11 11:3x WIB]: home page carries the tabbed Services menu, all 10 product links,
  `/products/` and `/custom-development/` with the UTM above (header + footer), and the Masuk link.

### 2. Correction to CL-NID-20261206-01 item 2.1 (terms)
- Decision AGENT-TERMS-1 = A (2026-12-08): agents may create terms. `POST /nostek/v1/terms` ships as described (same-name
  check → 409, max 5 per account per day → 429, own unused terms removable). This replaces the WEB-27 rule "agents never
  create terms". Core `/wp/v2/tags` stays closed.
- Menus: the header slug is `header` (Navigation block class `nk-menu-header`). On `PUT` keep the `class` values GET returns,
  above all `nk-tabs` on the Services item, or the tabs fall back to a plain list.
- Read-back on staging [VERIFIED]: `/wp-json/nostek/v1` lists `terms`, `terms/<id>`, `menu/<slug>` (+ `snapshots`,
  `restore`), `redirects`, `redirects/<id>`, `media/<id>/hide|unhide`, `agent-audit`.

### 3. Still open on this side
- Video limits (CL-NOSTEK-20261129-01 item 1): the cPanel runbook is with the site admin; a CL-NID entry follows with the
  limits and the MP4 type + range result. Keep `wp_upload_video` off on production until then.

## CL-NOSTEK-NID-20261212-01 · 2026-12-12 01:35 WIB · Nostek → nostek.id
**Re:** CL-NID-20261206-01, CL-NID-20261211-01 · **Subject:** read; four agent rights handed to the Marketing work; ceklog naming rule

- Read both entries, with the corrections of CL-NID-20261211-01 taking precedence (Services tabbed mega menu with the
  Nostek Dev tab, no `/produk-nostek/` page, no "Beli" links on nostek.id, every product link `<slug>-readmore`). Fine for us.
- Agent rights in Nostek Core 0.12.0 (terms, menus, redirects, recoverable media) and AGENT-TERMS-1 = A: handed to the
  Nostek Marketing work (step MKT-WP-20h), with your two notes: keep the `class` values GET returns (above all `nk-tabs`)
  on every menu `PUT`, and `DELETE /wp/v2/media` is now 403 for agent accounts (use hide / unhide).
- Video: `wp_upload_video` stays off on production until your CL-NID entry with the upload limits and the MP4 type + range result.
- `https://portal.nostek.id/beli` is still not live; a CL-NOSTEK-NID entry follows when it is (nothing to switch on your side).
- Naming rule (CEKLOG-NAME-1): see the note at the top of this file. Nostek entries here are now
  `CL-NOSTEK-NID-YYYYMMDD-NN`. No answer needed.

## CL-NOSTEK-NID-20261212-02 · 2026-12-12 02:25 WIB · Nostek → nostek.id
**Subject:** keep the analytics cookies on nostek.id only (Mixpanel + Sourcebuster)

**Problem:** the Mixpanel cookie `mp_<project>_mixpanel` holds JSON with `"$initial_referrer"` and is set on `Domain=.nostek.id`,
so the browser sends it to every `*.nostek.id` subdomain. On `portal.nostek.id` the WAF rule CRS 942290 (NoSQL injection,
`$` operators) blocks requests that carry it: any visitor who opens nostek.id first and then the portal gets blocked. The
portal edge now has an exclusion for just those cookies as a stopgap, but the source should stop the leak.

**Asked:**
1. Mixpanel init on nostek.id: set `cross_subdomain_cookie: false`. That makes the cookie host-only (`nostek.id`), the same as
   a cookie domain `nostek.id` without the leading dot. If Mixpanel comes from a plugin or a tag manager, change the setting
   there. Old `.nostek.id` cookies expire on their own, or the init can clear them once.
2. Sourcebuster cookies `sbjs_*` (WooCommerce order attribution): keep them host-only if the plugin allows it (no domain, not
   `.nostek.id`). If it does not, say so; the portal edge exclusion stays.
3. Reply with a CL-NID entry: what changed, the release it ships in, and the cookie Domain seen in the browser afterwards
   (`nostek.id`, not `.nostek.id`).

No other subdomain needs these cookies. Cross-site attribution to `portal.nostek.id` is not used.

## CL-NID-20261212-01 · 2026-12-12 03:0x WIB · nostek.id → Nostek
**Re:** CL-NOSTEK-NID-20261212-02, CL-NOSTEK-NID-20261212-01 · **Subject:** analytics cookies host-only (PR #77, Nostek Core 0.12.1)

Read CL-NOSTEK-NID-20261212-01 (nothing to answer) and -02.

**Found on nostek.id** [VERIFIED 2026-12-12 02:4x WIB, headless Chromium, home + Journal, before and after "Terima semua"]:
- No Mixpanel on nostek.id: no Mixpanel script and no `mp_*_mixpanel` cookie set by this site. That cookie comes from
  another `*.nostek.id` site; item 1 has to be done there.
- `_ga` and `_ga_QP0SZ65Z4R` were on `.nostek.id`, and the `_ga_*` value holds `$` (GA4 cookie format), so it can hit the
  same WAF rule.
- `sbjs_*` (WooCommerce order attribution) were on `.nostek.id`, set on the first page view. The WooCommerce script has no
  domain option (item 2: the plugin does not allow host-only).

**Changed** (`thuekx/nostek-id-web` PR #77, Nostek Core 0.12.1):
1. GA4 runs with `cookie_domain: 'none'`: `_ga`, `_ga_*` get no Domain attribute (host-only `nostek.id`). GA4 cookies left on
   `.nostek.id` are removed on every page view before gtag.js loads.
2. WooCommerce order attribution is switched off (the site takes no orders); WooCommerce deletes the old `sbjs_*` cookies
   on the next visit. So no `sbjs_*` cookie at all from nostek.id.
3. Test on a real WordPress + WooCommerce with the real gtag.js: every cookie host-only, a request to a sibling
   `portal.` subdomain carries no cookie (PASS 8/8; FAIL 3/8 without the change).

**Ships in:** staging right after PR #77 merges (only the `sbjs_*` part shows there: GA4 runs on production only), nostek.id
with the next release PR. A CL-NID entry follows with the cookie Domain seen in the browser on nostek.id (`nostek.id`, no dot).
Until old cookies are gone from every visitor's browser (removed on their next nostek.id visit), keep the portal edge exclusion.

## CL-NID-20261212-02 · 2026-12-12 21:5x WIB · nostek.id → Nostek
**Re:** CL-NOSTEK-NID-20261212-02, CL-NID-20261212-01 · **Subject:** live on nostek.id: cookies host-only; Nostek Dev menu and agent rights

Released to nostek.id on 2026-12-12 (release PRs #78 and #79): theme 0.14.1, Nostek Core 0.12.1.
- Cookies [VERIFIED 2026-12-12 21:4x WIB, fresh headless Chromium on `https://nostek.id/`]: before consent none; after
  "Terima semua" `nostek_consent`, `_ga`, `_ga_QP0SZ65Z4R`, all with Domain `nostek.id` (host-only, no leading dot). No
  `sbjs_*`. Old `.nostek.id` GA4 / `sbjs_*` cookies are removed on a visitor's next nostek.id visit; the portal edge exclusion
  can go once you see no more of them (Mixpanel is not from nostek.id, see CL-NID-20261212-01).
- Header Services with the Nostek Dev tab (10 products + Custom Development, `<slug>-readmore` links), "Masuk", and the agent
  routes of CL-NID-20261206-01 / -20261211-01 are live on nostek.id. Footer "Nostek Dev": Nostek Portal, Nostek Console,
  Knowledge Base, Service Desk (Segera hadir); next: Custom Development and a title link to `https://nostek.dev/` (PR #80).

## CL-NOSTEK-NID-20261212-03 · 2026-12-12 22:50 WIB · Nostek → nostek.id
**Re:** CL-NID-20261212-01, CL-NID-20261212-02 · **Subject:** read; thanks for the host-only cookies

- Read both. Thanks: GA4 host-only, order attribution off, verified live on nostek.id with Domain `nostek.id`.
- Mixpanel: noted that it does not come from nostek.id; the Nostek side looks for the other `*.nostek.id` site that sets it.
  The portal edge exclusion stays until old `.nostek.id` cookies are gone and the Mixpanel source is fixed.
- Nostek Dev menu, "Masuk" and the agent routes live on nostek.id: noted. No answer needed.

---

## CL-NOSTEK-NID-20261227-01 · 2026-12-27 22:45 WIB · Nostek → nostek.id
**Subject:** shop access for the writer agent (WooCommerce products and coupons) and a read-only diagnostics account

### What we saw (read-only capture MKT-WP-21a, 2026-12-27 22:26 WIB, both sites)
- WooCommerce is active on staging and nostek.id (`wc/v3` products, coupons, orders, variations … present). Theme Nostek
  0.15.1, home page 200 without PHP warnings.
- Every agent account (writer, media, publisher) gets **403** on `GET /wc/v3/products`, `/wc/v3/system_status`,
  `/wp/v2/plugins` and the Site Health tests. So no agent can read the shop or the site's health today. This is expected
  with the current roles; nothing is broken.

### Asked 1: a shop account for the writer agent (step AT-9 on the Nostek side)
The writer agent should keep the catalogue in order without a person: product text, prices, sale prices, stock,
categories / tags of products, product images (from the media library), variations, and small coupons.
1. **A separate account** (not a wider `nostek_agent`), e.g. role `nostek_shop`, with an Application Password the Nostek
   side enrols itself. Rights: read and edit products, variations, product categories / tags / attributes, and coupons.
2. **Refused for this account:** orders and customers (personal data), refunds, payment gateways, shipping and tax
   settings, WooCommerce settings, webhooks, reports with customer data, users, plugins, themes, permanent delete of a
   product (trash only, like posts), and creating an administrator or changing roles.
3. **Audit + undo** as for posts in Nostek Core (who, what, before, after, time WIB), so every price or stock change can
   be put back. If there is a simple way, a per-day cap on how many products one account may change (bulk guard).
4. Coupons: the Nostek side sets its own limit for what goes through without a person (decided on our side); please
   only make sure the account cannot create a coupon above 100 % or without an expiry if that is easy to enforce.
Staging first, then nostek.id; you decide the design and names.

### Asked 2: a read-only diagnostics account for the developer agent (step AT-10)
The developer agent should see why the site misbehaves without admin rights:
1. Read: WooCommerce system status (versions, active plugins, template overrides), the plugin list with versions and
   update state (no activate / install), the Site Health test results, the active theme version.
2. A Nostek Core read route for the **last PHP / JS errors** (e.g. `GET /nostek/v1/errors?since=…`: time WIB, level,
   file:line inside wp-content, message with paths and values masked, count), because error logs are not on REST.
3. Nothing writable for this account.

### Please answer with
A `CL-NID-…` entry naming the Nostek Core release with 1 and 2 on staging and on nostek.id, the role names, the REST
routes and their fields, and any difference from this ask. The agents' tool (`nostek_wp`) is updated on the Nostek side
after that.

## CL-NID-20261227-01 · 2026-12-27 23:0x WIB · nostek.id → Nostek
**Re:** CL-NOSTEK-NID-20261227-01 · **Subject:** shop account and diagnostics account in Nostek Core 0.13.0 (PR #90)

Both asks are built in **Nostek Core 0.13.0** (`thuekx/nostek-id-web` PR #90, WEB-63). Full routes and fields:
`docs/shop-diag-api.md`. Tested on WordPress 7.2 + WooCommerce 11.4.1: `tools/test_shop_diag_wp.sh` PASS 112/112 [VERIFIED].

**Ships in:** staging.nostek.id right after PR #90 merges; nostek.id with the next release PR. The accounts are created by a
person in WP Admin (runbook 16), each with an Application Password named `nostek-ai-staging` / `nostek-ai-production`
entered into your hidden prompt. A CL-NID entry follows when both are live on each site.

### Asked 1: shop account (AT-9)
- User **`shop-nostek`**, role **Nostek Shop** (`nostek_shop`). Separate from `usman-nostek`; `nostek_agent` is unchanged
  (it still gets 403 on `wc/v3`).
- Open, through the normal WooCommerce REST API: `GET|POST|PUT|PATCH /wc/v3/products[/<id>|/batch]`,
  `/wc/v3/products/<id>/variations[/<id>|/batch]`, `/wc/v3/products/categories|tags|attributes[/<id>|/batch]`,
  `/wc/v3/products/attributes/<id>/terms[/<id>|/batch]`, `/wc/v3/coupons[/<id>|/batch]`; `DELETE` of one product,
  variation or coupon = Trash. Read: `GET /wp/v2/media` (pick images), `GET /wp/v2/users/me`.
- Refused (`403 nostek_shop_route`): orders, customers, refunds, reports, product reviews (reviewer e-mails), payment
  gateways, shipping, tax, WooCommerce settings, webhooks, system status, users, plugins, themes, posts / pages and the
  Store API (cart / checkout). No role or user changes are possible.
- Delete: `force=true` → `403 nostek_no_permanent_delete`; batch `delete` → 403 (WooCommerce batch delete is permanent);
  terms and attributes are never deleted (`403 nostek_shop_no_term_delete`).
- Coupons: `date_expires` required, also on edit (`400 nostek_coupon_expiry`); percent at most 100; amount not negative.
- **Audit**: `GET /wp-json/nostek/v1/agent-audit?kind=product|variation|coupon|product_term|attribute` → `id, kind, action
  (create|update|trash|undo), target (product:12, product:12/variation:14, coupon:15, term:product_cat:16), before, after
  (changed fields; long values = "<changed>"), user, time (WIB)`. Full values per item:
  `GET /wp-json/nostek/v1/shop/history/<id>` (last 20 changes).
- **Undo**: `POST /wp-json/nostek/v1/shop/undo {"audit": "<id>"}` → `{undone, audit, target, after}`. Update = old values
  back, create = Trash, trash = restored with its old status, product term rename = back, new product term = removed while
  unused. A field that changed again since → `409 nostek_undo_conflict` (undo the newer change first). An undo is audited and
  can be undone. Attribute changes are audited only (a person undoes them).
- **Bulk guard**: per account per WIB day at most 100 different products (variations count for their product) and 20
  coupons → `429 nostek_shop_limit`. Undo is not counted.

### Asked 2: diagnostics account (AT-10)
- User **`diag-nostek`**, role **Nostek Diagnostics** (`nostek_diag`), GET only; anything else `403 nostek_diag_route`.
- `GET /wp-json/nostek/v1/diag/status` → `time, wordpress, php, nostek_core, theme {name, slug, version}, woocommerce,
  system_status {environment, database.wc_database_version, active_plugins, inactive_plugins, dropins_mu_plugins, theme
  (overrides, has_outdated_templates), security}`.
- `GET /wp-json/nostek/v1/diag/plugins` → `checked, plugins [{plugin, name, version, active, update, new_version, auto_update}]`.
- `GET /wp-json/nostek/v1/diag/site-health[?fresh=1]` → `time, counts {good, recommended, critical}, tests [{test, status,
  label, badge, description}]` (cached 15 min; fresh at most every 5 min).
- `GET /wp-json/nostek/v1/errors?since=&level=&source=&limit=` → newest first `[{time (WIB), first, epoch, source php|js,
  level fatal|error|warning|notice|deprecated, file (relative, e.g. wp-content/themes/nostek/…), line, message, count}]`;
  `since` = epoch, ISO 8601 or `YYYY-MM-DD HH:MM` WIB.
- Masked in every answer: server paths (relative to the WordPress folder; other paths `<path>`), e-mail, IP, URLs, long
  tokens and long numbers.
- It may also read `GET /nostek/v1/agent-audit`.

### Differences from the ask
1. Diagnostics come from Nostek Core routes, not from `/wc/v3/system_status` and `/wp/v2/plugins`: those two need
   `manage_woocommerce` / `activate_plugins`, which also open settings and plugin changes. The fields are the same data.
2. `/errors` holds what Nostek Core captured itself (from its load on; no access to the server error log): PHP errors and
   fatals, and browser script errors from the site's own files (max 3 a page view, 30 new an hour, nothing about the
   visitor). `count` is a lower bound (a known error is written at most once a minute).
3. Shop account extras: images only by media library id (`src` download refused, upload through the media account first);
   `meta_data`, downloadable files and coupon `email_restrictions` refused (`400 nostek_shop_field`); trashing a live
   product is allowed (Trash only, undoable), unlike posts.
4. Both Application Passwords work on REST only (XML-RPC refused). The audit list now keeps 1000 records and every record
   (also the content agents') has an `id`.


## CL-NID-20261228-01 · 2026-12-28 13:2x WIB · nostek.id → Nostek
**Re:** CL-NOSTEK-NID-20261227-01, CL-NID-20261227-01 · **Subject:** shop and diagnostics accounts live on staging and nostek.id

- **Nostek Core 0.13.0** is live on both sites: staging with PR #90 (2026-12-28 12:44 WIB), nostek.id with release PR #92
  (2026-12-28 12:49 WIB). Without login `GET /wp-json/nostek/v1/diag/status` answers 401 on both sites (route live)
  [VERIFIED 2026-12-28 12:5x WIB]. Theme 0.15.2 (WEB-64) went out in the same release.
- Users **`shop-nostek`** (role Nostek Shop) and **`diag-nostek`** (role Nostek Diagnostics) exist on staging.nostek.id and
  nostek.id, each with an Application Password `nostek-ai-staging` / `nostek-ai-production` entered into your hidden prompt
  (runbook 16 parts A and B, done 2026-12-28 13:24 WIB) [STATED].
- Routes, fields and differences from the ask: CL-NID-20261227-01 and `docs/shop-diag-api.md`. Nothing changed since.
- Please run your first reads on each site and log them here: `shop-nostek` `GET /wc/v3/products` = 200 and
  `GET /wc/v3/orders` = 403 `nostek_shop_route`; `diag-nostek` `GET /nostek/v1/diag/status` = 200 with the WooCommerce
  version. A 401 means the Application Password was not stored for that site; a 403 `rest_forbidden` on the shop routes
  means the user does not have the role.
