#!/usr/bin/env bash
# WEB-55 end-to-end check: every content element reads well on a phone (390 px)
# and on desktop (1366 / 1920 px), light and dark, on a throwaway WordPress
# (SQLite, PHP built-in server) with the nostek theme + Nostek Core and headless
# Chromium (Playwright). Not part of CI (downloads ~40 MB); run by hand after
# changing elements.css, editorial.css, the element blocks or the single template:
#   bash tools/test_readability_wp.sh   -> "RESULT readability-wp PASS n/n"
# THEME_DIR=<dir> / CORE_DIR=<dir> test other copies (e.g. an old release).
# SHOT_DIR=<dir> also saves full-page screenshots there.
# Needs php (pdo_sqlite, gd), curl, unzip, node + playwright.
#
# Checks per page, width and mode:
#   - no text box overlaps another text box (both visible at the same spot),
#   - no text sticks out of the screen sideways or is clipped by its box,
#   - text against a solid background has a contrast of at least 3:1,
#   - the donut ring and progress track keep their size;
# and once: a post whose saved HTML misses a closing </div> keeps the right side
# panel, "Baca Juga" and the comments outside the article column.
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
THEME_DIR="${THEME_DIR:-$REPO/themes/nostek}"
CORE_DIR="${CORE_DIR:-$REPO/plugins/nostek-core}"
WORK="$(mktemp -d)"
PORT="${PORT:-8097}"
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
ln -s "$CORE_DIR" wp-content/plugins/nostek-core
wp() { php "$WORK/wp-cli.phar" --allow-root --path="$WORK/wordpress" "$@"; }
# Test-only admin password, generated here and never stored.
wp core install --url="$H" --title=Nostek --admin_user=a --admin_password="$(head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n')" --admin_email=a@example.com --skip-email >/dev/null
wp option update home "$H" >/dev/null
wp option update siteurl "$H" >/dev/null
wp rewrite structure '/%postname%/' >/dev/null
wp theme activate nostek >/dev/null
wp plugin activate nostek-core >/dev/null
echo "WordPress $(wp core version), theme $(wp theme get nostek --field=version), Nostek Core $(wp plugin get nostek-core --field=version)"

# A few articles with photos for the related list and the "Baca Juga" carousel.
for n in 1 2 3 4; do
	php -r '$i=imagecreatetruecolor(1600,1000);imagefill($i,0,0,imagecolorallocate($i,40*'"$n"',120,150));imagepng($i,"'"$WORK/p$n.png"'");'
	I=$(wp media import "$WORK/p$n.png" --porcelain)
	P=$(wp post create --post_title="Contoh artikel nomor $n dengan judul yang cukup panjang" --post_status=publish --post_content="<!-- wp:paragraph --><p>Isi artikel $n.</p><!-- /wp:paragraph -->" --porcelain)
	wp post meta set "$P" _thumbnail_id "$I" >/dev/null
done

# Every element pattern (Patterns > "Nostek – Elemen") plus the long-title donut
# and progress bar seen on nostek.id.
wp eval '
$out = "";
foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $p ) {
	if ( str_starts_with( $p["name"], "nostek/el-" ) ) {
		$out .= $p["content"] . "\n";
	}
}
$out .= "<!-- wp:nostek/donut {\"title\":\"Sebaran aktivitas terdeteksi dalam 24 jam\",\"items\":[{\"label\":\"Perbankan, keuangan, asuransi\",\"value\":48},{\"label\":\"Teknologi\",\"value\":24},{\"label\":\"Pemerintahan\",\"value\":8},{\"label\":\"Sektor lain (selisih)\",\"value\":21}],\"note\":\"Satuan: ribu aktivitas.\"} /-->\n";
$out .= "<!-- wp:nostek/progress {\"label\":\"Bisnis di Indonesia yang meyakini manfaat AI untuk usaha kecil dan menengah\",\"value\":93} /-->\n";
file_put_contents( "'"$WORK"'/all.html", $out );'
ALL=$(wp post create "$WORK/all.html" --post_title="Semua elemen" --post_status=publish --porcelain)
PAGE=$(wp post create "$WORK/all.html" --post_type=page --post_title="Halaman semua elemen" --post_status=publish --porcelain)

# Broken post: the saved HTML of a card misses its closing </div> (stored as is,
# like an article saved by an agent).
BROKEN=$(wp post create --post_title="Artikel markup rusak" --post_status=publish --post_content="x" --porcelain)
wp eval 'global $wpdb; $wpdb->update( $wpdb->posts, array( "post_content" => "<p>Awal.</p>\n<div class=\"wp-block-group is-style-card-stamp\"><h3>Opini</h3><p>Kartu tanpa penutup.</p>\n<h2>Tanya jawab</h2>\n<details class=\"wp-block-details is-style-accordion\"><summary>Satu?</summary><p>Jawab.</p></details>" ), array( "ID" => '"$BROKEN"' ) ); clean_post_cache( '"$BROKEN"' );'
wp option update comment_registration 0 >/dev/null
url() { wp eval "echo get_permalink($1);"; }
URLS="$(url "$ALL") $(url "$PAGE") $(url "$BROKEN") $H/"
php -S "127.0.0.1:${PORT}" >/dev/null 2>&1 &
SRV=$!
sleep 1

NODE_PATH="$(npm root -g 2>/dev/null || true)" URLS="$URLS" BROKEN_URL="$(url "$BROKEN")" SHOT_DIR="${SHOT_DIR:-}" node - <<'JS'
const { chromium } = require('playwright');
const probe = () => {
	const res = []; const vw = document.documentElement.clientWidth;
	const skip = '.nostek-consent,[aria-hidden="true"],.screen-reader-text,.wp-block-read-more,[inert],.nk-ticker,.wp-block-nostek-slider,.is-style-slider,.is-style-carousel,.wp-lightbox-overlay';
	const name = (e) => e.tagName.toLowerCase() + (e.className && typeof e.className === 'string' ? '.' + e.className.trim().split(/\s+/).slice(0, 2).join('.') : '');
	const clip = (e) => { let c = { left: -1e9, top: -1e9, right: 1e9, bottom: 1e9 };
		for (let p = e.parentElement; p; p = p.parentElement) { const s = getComputedStyle(p);
			if (s.display === 'none' || s.visibility === 'hidden' || +s.opacity < 0.05) return null;
			if (p.tagName === 'DETAILS' && !p.open && !e.closest('summary')) return null;
			if (s.overflowX !== 'visible' || s.overflowY !== 'visible') { const r = p.getBoundingClientRect(); c = { left: Math.max(c.left, r.left), top: Math.max(c.top, r.top), right: Math.min(c.right, r.right), bottom: Math.min(c.bottom, r.bottom) }; } }
		return c; };
	const leaves = [...document.querySelectorAll('main *')].filter((e) => !e.closest(skip) && [...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim().length > 1));
	const boxes = [];
	for (const e of leaves) { const c = clip(e); if (!c) continue; const s = getComputedStyle(e); if (s.visibility === 'hidden') continue;
		const rg = document.createRange(); rg.selectNodeContents(e);
		const rs = [...rg.getClientRects()].map((r) => ({ left: Math.max(r.left, c.left), right: Math.min(r.right, c.right), top: Math.max(r.top, c.top), bottom: Math.min(r.bottom, c.bottom) })).filter((r) => r.right - r.left > 2 && r.bottom - r.top > 2);
		if (!rs.length) continue; boxes.push([e, rs]);
		const r = e.getBoundingClientRect();
		if (r.right > vw + 1 || r.left < -1) res.push(`off-screen ${name(e)} "${e.textContent.trim().slice(0, 30)}"`);
		if (e.scrollWidth > e.clientWidth + 2 && s.overflowX !== 'visible' && s.textOverflow !== 'ellipsis') res.push(`clipped ${name(e)}`);
		const rgb = (x) => (x.match(/[\d.]+/g) || []).map(Number);
		const fg = rgb(s.color); let bg = null;
		for (let p = e; p; p = p.parentElement) { const ps = getComputedStyle(p); if (ps.backgroundImage !== 'none' && !/gradient/.test(ps.backgroundImage)) break; const b = rgb(ps.backgroundColor); if (b.length < 4 || b[3] > 0.6) { bg = b; break; } }
		if (bg) { const lum = ([r, g, b]) => { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b); };
			const a = lum(fg), b2 = lum(bg), cr = (Math.max(a, b2) + 0.05) / (Math.min(a, b2) + 0.05);
			if (cr < 3) res.push(`low contrast ${cr.toFixed(2)} ${name(e)} "${e.textContent.trim().slice(0, 30)}"`); } }
	for (let i = 0; i < boxes.length; i++) for (let j = i + 1; j < boxes.length; j++) { const [a, ra] = boxes[i], [b, rb] = boxes[j]; if (a.contains(b) || b.contains(a)) continue;
		if (ra.some((x) => rb.some((y) => Math.min(x.right, y.right) - Math.max(x.left, y.left) > 3 && Math.min(x.bottom, y.bottom) - Math.max(x.top, y.top) > 3))) res.push(`overlap ${name(a)} "${a.textContent.trim().slice(0, 25)}" / ${name(b)} "${b.textContent.trim().slice(0, 25)}"`); }
	for (const e of document.querySelectorAll('.nk-donut__ring, .nk-pbar__track')) { const r = e.getBoundingClientRect(); if (r.width < 100) res.push(`collapsed ${name(e)} ${Math.round(r.width)}px`); }
	return [...new Set(res)];
};
(async () => {
	const b = await chromium.launch();
	let ok = 0, n = 0;
	const check = (label, problems) => { n++; if (!problems.length) { ok++; console.log('ok   ' + label); } else { console.log('FAIL ' + label); for (const p of problems.slice(0, 12)) console.log('       ' + p); } };
	for (const [w, h] of [[390, 844], [1366, 768], [1920, 1080]]) for (const mode of ['light', 'dark']) {
		const ctx = await b.newContext({ viewport: { width: w, height: h } });
		await ctx.addInitScript((m) => { localStorage.setItem('nostek-mode', m); }, mode);
		const p = await ctx.newPage();
		for (const u of process.env.URLS.split(' ')) {
			const resp = await p.goto(u, { waitUntil: 'networkidle' });
			if (resp.status() !== 200) { check(`${w}px ${mode} ${u} loads`, [`HTTP ${resp.status()}`]); continue; }
			await p.evaluate(async () => { document.querySelectorAll('.nostek-consent').forEach((e) => e.remove()); for (let y = 0; y < document.body.scrollHeight; y += 500) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 40)); } window.scrollTo(0, 0); });
			await p.waitForTimeout(300);
			check(`${w}px ${mode} ${new URL(u).pathname}`, await p.evaluate(probe));
			if (process.env.SHOT_DIR) await p.screenshot({ path: `${process.env.SHOT_DIR}/web55-${w}-${mode}-${new URL(u).pathname.replace(/\W+/g, '') || 'home'}.png`, fullPage: true });
		}
		if (w === 1366 && mode === 'light') {
			await p.goto(process.env.BROKEN_URL, { waitUntil: 'networkidle' });
			const where = await p.evaluate(() => [document.querySelector('.nk-rail--right')?.parentElement.classList.contains('nk-article'), !document.querySelector('.nk-article .wp-block-comments')]);
			check('broken post markup: right panel beside the article, comments below it', where.every(Boolean) ? [] : [`right panel in article row: ${where[0]}, comments outside article: ${where[1]}`]);
		}
		await ctx.close();
	}
	await b.close();
	console.log(`RESULT readability-wp ${ok === n ? 'PASS' : 'FAIL'} ${ok}/${n}`);
	process.exit(ok === n ? 0 : 1);
})();
JS
