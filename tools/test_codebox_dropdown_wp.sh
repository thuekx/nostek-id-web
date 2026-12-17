#!/usr/bin/env bash
# WEB-61 end-to-end check: code box and dropdown look on every core/code and
# unstyled core/details block, with the nostek theme, on a throwaway WordPress (SQLite, PHP built-in
# server) and headless Chromium (Playwright). Not part of CI (downloads ~30 MB);
# run by hand after changing the code box or dropdown CSS in elements.css or the
# "Salin" button in motion.js:
#   bash tools/test_codebox_dropdown_wp.sh -> "RESULT codebox-dropdown-wp PASS n/n"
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

# Test photos: a 1600x1000 PNG each, so the lightbox has something bigger to show.

LONG="rsync -avh --delete --max-delete=100 -e ssh /srv/data/ backup@nas.local:/volume1/backup/data/ --exclude-from=/etc/rsync-exclude.txt"
# Markup as the article agents write it (core blocks only, no block style on the dropdown).
cat > "$WORK/post.html" <<HTML
<!-- wp:paragraph -->
<p>Paragraf pembuka.</p>
<!-- /wp:paragraph -->

<!-- wp:code -->
<pre class="wp-block-code" id="t-code"><code>rsync -avhn --delete -e ssh /srv/data/ backup@nas.local:/volume1/backup/data/
$LONG</code></pre>
<!-- /wp:code -->

<!-- wp:details -->
<details class="wp-block-details" id="t-dd"><summary>Mengapa mirror saja tidak cukup sebagai backup</summary><!-- wp:paragraph -->
<p>Mirror menyalin penghapusan juga.</p>
<!-- /wp:paragraph --></details>
<!-- /wp:details -->

<!-- wp:details {"className":"is-style-accordion"} -->
<details class="wp-block-details is-style-accordion" id="t-acc"><summary>Accordion</summary><!-- wp:paragraph -->
<p>Isi accordion.</p>
<!-- /wp:paragraph --></details>
<!-- /wp:details -->

<!-- wp:details {"className":"is-style-toggle"} -->
<details class="wp-block-details is-style-toggle" id="t-tog"><summary>Toggle</summary><!-- wp:paragraph -->
<p>Isi toggle.</p>
<!-- /wp:paragraph --></details>
<!-- /wp:details -->
HTML
PID=$(wp post create "$WORK/post.html" --post_title="Codebox test" --post_status=publish --porcelain)
URL=$(wp post url "$PID")
php -S "127.0.0.1:${PORT}" >/dev/null 2>&1 &
SRV=$!
sleep 1

NODE_PATH="$(npm root -g 2>/dev/null || true)" URL="$URL" LONG="$LONG" SHOT_DIR="${SHOT_DIR:-}" node - <<'JS'
const { chromium } = require('playwright');
(async () => {
	const b = await chromium.launch();
	const ctx = await b.newContext({ viewport: { width: 1366, height: 900 } });
	await ctx.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: new URL(process.env.URL).origin });
	const p = await ctx.newPage();
	let ok = 0, n = 0;
	const check = (name, got, want) => { n++; if (got === want) { ok++; console.log('ok   ' + name); } else console.log(`FAIL ${name}: got '${got}' want '${want}'`); };
	const css = (sel, prop, pseudo) => p.locator(sel).first().evaluate((e, a) => getComputedStyle(e, a[1] || null)[a[0]], [prop, pseudo]);
	const shot = async (f) => { if (process.env.SHOT_DIR) { const r = await p.evaluate(() => { const a = document.querySelector('#t-code').getBoundingClientRect(), z = document.querySelector('#t-tog').getBoundingClientRect(); return { x: 0, y: a.top + scrollY - 20, width: innerWidth, height: z.bottom - a.top + 40 }; }); await p.screenshot({ path: `${process.env.SHOT_DIR}/${f}`, clip: r, fullPage: true }); } };
	const lum = (c) => { const v = c.match(/[\d.]+/g).slice(0, 3).map((x) => { x /= 255; return x <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4; }); return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2]; };
	const contrast = (a, b2) => { const [l1, l2] = [lum(a), lum(b2)].sort((x, y) => y - x); return (l1 + 0.05) / (l2 + 0.05); };
	await p.goto(process.env.URL, { waitUntil: 'networkidle' });

	for (const mode of ['light', 'dark']) {
		await p.evaluate((m) => { document.documentElement.dataset.mode = m; }, mode);
		check(`${mode}: code box red rule on the left`, await css('#t-code', 'borderLeftWidth'), '6px');
		check(`${mode}: code box label`, await css('#t-code', 'content', '::before'), '"</> KODE"');
		const ct = contrast(await css('#t-code code', 'color'), await css('#t-code', 'backgroundColor'));
		check(`${mode}: code text contrast >= 7 (${ct.toFixed(1)})`, ct >= 7, true);
		const st = contrast(await css('#t-dd > summary', 'color'), await css('#t-dd', 'backgroundColor'));
		check(`${mode}: dropdown title contrast >= 7 (${st.toFixed(1)})`, st >= 7, true);
		await shot(`web61-${mode}-d.png`);
	}
	await p.evaluate(() => { document.documentElement.dataset.mode = 'light'; });
	check('code lines do not wrap', await css('#t-code code', 'whiteSpace'), 'pre');
	check('long line scrolls inside the code box', await p.locator('#t-code code').evaluate((e) => e.scrollWidth > e.clientWidth && getComputedStyle(e).overflowX === 'auto'), true);
	check('one Salin button per code box', await p.locator('#t-code .nk-code-copy').count(), 1);
	await p.locator('#t-code .nk-code-copy').click();
	const clip = await p.evaluate(() => navigator.clipboard.readText());
	check('Salin copies the code (without the button text)', clip.endsWith(process.env.LONG) && !clip.includes('Salin') && clip.startsWith('rsync -avhn'), true);
	check('button says Tersalin after the copy', await p.locator('#t-code .nk-code-copy').textContent(), 'Tersalin');

	check('dropdown: bordered card', await css('#t-dd', 'borderTopWidth'), '2px');
	check('dropdown: no native marker', await css('#t-dd > summary', 'listStyleType'), 'none');
	check('dropdown: red arrow button when closed', await css('#t-dd > summary', 'backgroundColor', '::after'), 'rgb(224, 68, 42)');
	await p.locator('#t-dd > summary').click();
	await p.waitForTimeout(300);
	check('dropdown: opens on click', await p.locator('#t-dd').evaluate((e) => e.open), true);
	check('dropdown: teal arrow button when open', await css('#t-dd > summary', 'backgroundColor', '::after'), 'rgb(77, 122, 110)');
	check('accordion style keeps its look (no card shadow)', await css('#t-acc', 'boxShadow'), 'none');
	check('accordion style keeps its numbered title', (await css('#t-acc > summary', 'content', '::before')).includes('counter'), true);
	check('toggle style keeps its switch', await css('#t-tog > summary', 'borderRadius', '::after'), '12px');
	await p.locator('#t-dd > summary').click();

	await p.setViewportSize({ width: 390, height: 844 });
	await p.reload({ waitUntil: 'networkidle' });
	check('phone: no sideways page scroll', await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
	check('phone: Salin button inside the code box', await p.evaluate(() => { const a = document.querySelector('#t-code').getBoundingClientRect(), c = document.querySelector('#t-code .nk-code-copy').getBoundingClientRect(); return c.right <= a.right && c.left >= a.left; }), true);
	for (const mode of ['light', 'dark']) { await p.evaluate((m) => { document.documentElement.dataset.mode = m; }, mode); await shot(`web61-${mode}-hp.png`); }
	await b.close();
	console.log(`RESULT codebox-dropdown-wp ${ok === n ? 'PASS' : 'FAIL'} ${ok}/${n}`);
	process.exit(ok === n ? 0 : 1);
})().catch((e) => { console.log('RESULT codebox-dropdown-wp FAIL ' + e.message); process.exit(1); });
JS
