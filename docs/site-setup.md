# Site setup: terms, base pages, menu and reading settings

The header and footer menus are part of the theme (`themes/nostek/parts/header.html`, `footer.html`) and link to fixed paths:
`/journal/`, `/topics/`, `/services/`, `/market/`, `/about/`. Those pages are created by `tools/setup_site.py` from `site/pages.json`.

| Page | Slug | Role |
|---|---|---|
| Home | `home` | Static front page; its layout comes from the theme template `front-page`, the page text is not shown |
| Journal | `journal` | Posts page (all articles, newest first) |
| Topics | `topics` | Lists every Topic (`nostek/topics-list` block); each Topic lives at `/topics/<slug>/` |
| Services, Market, About | `services`, `market`, `about` | Banner slider on top; Market also shows the newest WooCommerce products as a carousel |

The same run creates the Journal categories and the Topics listed in `site/pages.json` (agents never create terms):

| Kind | Slugs |
|---|---|
| Journal categories | `news`, `insights`, `guides-tutorials`, `reviews`, `founders-note` |
| Topics | `ai`, `cybersecurity`, `cloud-infrastructure`, `networking`, `gadget-hardware`, `software-applications`, `digital-business` |

Names and descriptions are only the starting text: a term that already exists is never changed, so edit them in wp-admin.

Footer menus (`menus` in `site/pages.json`) are created as Navigation menus when missing. A menu that already exists keeps its items, order and labels; the run only adds a link marked `"add_if_missing": true` whose URL is not in the menu yet, right after the link listed before it in the spec (else at the end): `PLAN add to menu '<slug>' id=<n>: <label>` on a dry run, `PASS add to menu …` with *apply*. A link removed by hand is not added again unless it carries that mark, so mark only new pages (first use: Cookie Policy in `footer-nostek`, WEB-44). A menu with `"replaces_items"` (the link URLs it was first created with, in order) gets all its links replaced by the spec's items, but only while it still holds exactly those links: `PLAN replace links of menu '<slug>' id=<n>: …` / `PASS replace links …`; once replaced, `SKIP … links up to date`; a menu replaced earlier or edited by hand keeps its links and only gets its `add_if_missing` links (first use: `footer-nostek-dev`, WEB-58; Custom Development added that way in WEB-60).

## Run from GitHub (no local Python needed)

1. Add two repository secrets: `STAGING_WP_USER` (a staging Administrator) and `STAGING_WP_APP_PASSWORD` (that user's Application Password).
2. Actions → **Site setup** → **Run workflow** (branch `main`). Unticked *apply* = dry run (`PLAN` / `SKIP` lines); run again with *apply* ticked to write (`PASS` lines).

The workflow only ever targets `https://staging.nostek.id`.

## Run locally

Needs an **Administrator** user with an Application Password (Settings > Reading needs `manage_options`). Credentials come from the environment only.

```
export NOSTEK_WP_URL=https://staging.nostek.id
export NOSTEK_WP_USER=<admin user>
read -rs NOSTEK_WP_APP_PASSWORD && export NOSTEK_WP_APP_PASSWORD   # hidden prompt
python3 tools/setup_site.py            # dry run: PLAN / SKIP lines
python3 tools/setup_site.py --apply    # PASS lines
```

- A term or page whose slug already exists is left untouched (`SKIP`), so running it again is safe.
- Exception: a page entry may list its earlier placeholder texts under `replaces`. When the live page still holds exactly one of them (nobody edited it), the run swaps in the new content (`PLAN/PASS update page …`). A page edited in wp-admin is never touched. This is how Services, Market and About got their banner sliders (WEB-12).
- If a slug is held by a page in the Trash, the run stops with `FAIL … was created as '<slug>-2'`: empty the Trash or rename that page, then run again.
- cPanel Directory Privacy (HTTP basic auth) and Application Passwords both use the `Authorization` header, so the REST API (this tool and `publish_article.py`) cannot log in while Directory Privacy protects the site. Keep staging private with the under-construction plugin instead, or lift Directory Privacy for the run.
- ModSecurity on the host can block REST requests whose body holds block markup: the run then stops with `FAIL … from the web server/firewall, not WordPress (HTML error page)`. On staging, switch ModSecurity off for `staging.nostek.id` (cPanel → ModSecurity).

## Demo content cleanup (staging)

`tools/cleanup_demo.py` (Actions → **Demo cleanup**, same secrets as Site setup) moves the old theme's demo posts, pages and WooCommerce products on staging to the **Trash**; nothing is deleted for good (Trash → Restore, 30 days). It keeps the pages in `site/pages.json`, the pages under `keep_pages` (`shop`, `cart`, `checkout`, `my-account`, `privacy-policy`, `refund_returns`) and every post sent with `publish_article.py` (post meta `nostek_source_id`). Media is never touched. It refuses to run against `nostek.id`.

Dry run first (`SCAN` and `PLAN trash …` lines, last line `DRY RUN ok: would move N item(s)`), then *apply* (`PROGRESS k/N trashed …`, last line `PASS moved N item(s)`). An item WordPress cannot trash (for example a PHP error in an old plugin's hook, `HTTP 500 … | PHP: …`) is printed as `FAIL k/N trash …` and skipped; the run continues and ends with `FAIL moved X of N item(s) …`. Choose `posts,pages` to leave products until the Market module.
