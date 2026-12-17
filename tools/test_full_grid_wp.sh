#!/usr/bin/env bash
# WEB-62 end-to-end check: article grids (blog, category, tag, author, search)
# show 12 cards per page, so every row of the 4/3/2-column grid is full and
# only the last page can end short; Settings > Reading stays at WordPress's 10.
# Throwaway WordPress (SQLite, PHP built-in server) + headless Chromium
# (Playwright). Not part of CI (downloads ~30 MB); run by hand after changing
# the page size in functions.php or the grid templates:
#   bash tools/test_full_grid_wp.sh -> "RESULT full-grid-wp PASS n/n"
# THEME_DIR=<dir> tests another copy of the theme (e.g. an old release).
# SHOT_DIR=<dir> also saves screenshots there.
# Needs php (pdo_sqlite, gd, curl, zip), curl, unzip, node + playwright.
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
THEME_DIR="${THEME_DIR:-$REPO/themes/nostek}"
WORK="$(mktemp -d)"
PORT="${PORT:-8099}"
H="http://127.0.0.1:${PORT}"
SRV=""
cleanup() { [ -n "$SRV" ] && kill "$SRV" 2>/dev/null; rm -rf "$WORK"; }
trap cleanup EXIT

cd "$WORK"
for u in https://wordpress.org/latest.tar.gz \
	https://downloads.wordpress.org/plugin/sqlite-database-integration.zip \
	https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar; do
	curl -fsSL -o "$(basename "$u")" "$u"
done
tar xzf latest.tar.gz
cd wordpress
unzip -q ../sqlite-database-integration.zip -d wp-content/plugins
sed "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$PWD/wp-content/plugins/sqlite-database-integration#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	wp-content/plugins/sqlite-database-integration/db.copy > wp-content/db.php
cp wp-config-sample.php wp-config.php
ln -s "$THEME_DIR" wp-content/themes/nostek
wp() { php "$WORK/wp-cli.phar" --allow-root --path="$WORK/wordpress" "$@"; }
# Test-only admin password, generated here and never stored.
wp core install --url="$H" --title=T --admin_user=a --admin_password="$(head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n')" --admin_email=a@example.com --skip-email >/dev/null
wp option update home "$H" >/dev/null
wp option update siteurl "$H" >/dev/null
wp rewrite structure '/%postname%/' >/dev/null
wp theme activate nostek >/dev/null
echo "WordPress $(wp core version), theme $(wp theme get nostek --field=version)"

# 27 posts in category "news", tag "t", author a, all with "kabel" in the title:
# 12 + 12 + 3 cards.
CAT=$(wp term create category News --slug=news --porcelain)
for i in $(seq -w 1 27); do
	wp post create --post_title="Kabel laut $i" --post_content="<!-- wp:paragraph --><p>Isi $i.</p><!-- /wp:paragraph -->" \
		--post_status=publish --post_author=1 --post_category="$CAT" --tags_input=t --post_date="2026-12-01 10:$i:00" --porcelain >/dev/null
done
wp post delete 1 --force >/dev/null
PAGE=$(wp post create --post_type=page --post_title=Journal --post_status=publish --porcelain)
wp option update show_on_front page >/dev/null
wp option update page_for_posts "$PAGE" >/dev/null
echo "posts_per_page option: $(wp option get posts_per_page)"
php -S "127.0.0.1:${PORT}" >/dev/null 2>&1 &
SRV=$!
sleep 1

NODE_PATH="$(npm root -g 2>/dev/null || true)" H="$H" SHOT_DIR="${SHOT_DIR:-}" node - <<'JS'
const { chromium } = require('playwright');
(async () => {
	const b = await chromium.launch();
	const p = await b.newPage({ viewport: { width: 1600, height: 1000 } });
	let ok = 0, n = 0;
	const check = (name, got, want) => { n++; if (got === want) { ok++; console.log('ok   ' + name); } else console.log(`FAIL ${name}: got '${got}' want '${want}'`); };
	const cards = () => p.locator('.nk-cards .wp-block-post').count();
	const rows = () => p.evaluate(() => { const t = {}; document.querySelectorAll('.nk-cards .wp-block-post').forEach((e) => { const y = Math.round(e.getBoundingClientRect().top); t[y] = (t[y] || 0) + 1; }); return Object.values(t); });
	const H = process.env.H;
	const lists = { blog: '/journal/', category: '/category/news/', tag: '/tag/t/', author: '/author/a/', search: '/?s=kabel' };
	for (const [name, path] of Object.entries(lists)) {
		const page = (k) => k === 1 ? path : path.includes('?') ? `/page/${k}/${path}` : `${path}page/${k}/`;
		await p.goto(H + page(1), { waitUntil: 'networkidle' });
		check(`${name}: page 1 has 12 cards`, await cards(), 12);
		await p.goto(H + page(2), { waitUntil: 'networkidle' });
		check(`${name}: page 2 has 12 cards`, await cards(), 12);
		await p.goto(H + page(3), { waitUntil: 'networkidle' });
		check(`${name}: page 3 has the last 3 cards`, await cards(), 3);
	}
	for (const [w, cols] of [[1600, 4], [1100, 3], [700, 2], [390, 1]]) {
		await p.setViewportSize({ width: w, height: 1000 });
		await p.goto(H + '/category/news/page/2/', { waitUntil: 'networkidle' });
		const r = await rows();
		check(`${w}px: ${cols} columns, every row full`, r.every((x) => x === cols) && r.length === 12 / cols, true);
		if (process.env.SHOT_DIR && w === 1600) await p.screenshot({ path: `${process.env.SHOT_DIR}/web62-category-p2.png`, fullPage: true });
	}
	await b.close();
	console.log(`RESULT full-grid-wp ${ok === n ? 'PASS' : 'FAIL'} ${ok}/${n}`);
	process.exit(ok === n ? 0 : 1);
})().catch((e) => { console.log('RESULT full-grid-wp FAIL ' + e.message); process.exit(1); });
JS
