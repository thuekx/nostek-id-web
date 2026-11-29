#!/usr/bin/env bash
# WEB-51 end-to-end check: polaroid images and galleries enlarge on click (core
# lightbox) with the nostek theme, on a throwaway WordPress (SQLite, PHP built-in
# server) and headless Chromium (Playwright). Not part of CI (downloads ~30 MB);
# run by hand after changing theme.json lightbox settings, elements.css or the
# lightbox filter in functions.php:
#   bash tools/test_image_lightbox_wp.sh   -> "RESULT image-lightbox-wp PASS n/n"
# THEME_DIR=<dir> tests another copy of the theme (e.g. an old release).
# SHOT_DIR=<dir> also saves screenshots there.
# Needs php (pdo_sqlite, gd, curl, zip), curl, unzip, node + playwright.
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
THEME_DIR="${THEME_DIR:-$REPO/themes/nostek}"
WORK="$(mktemp -d)"
PORT="${PORT:-8098}"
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
for n in 1 2 3; do
	php -r '$i=imagecreatetruecolor(1600,1000);imagefill($i,0,0,imagecolorallocate($i,40*'"$n"',120,150));imagestring($i,5,700,480,"photo '"$n"'",imagecolorallocate($i,255,255,255));imagepng($i,"'"$WORK/p$n.png"'");'
done
I1=$(wp media import "$WORK/p1.png" --porcelain)
I2=$(wp media import "$WORK/p2.png" --porcelain)
I3=$(wp media import "$WORK/p3.png" --porcelain)
u() { wp eval "echo wp_get_attachment_image_url($1,'large');"; }
U1=$(u "$I1"); U2=$(u "$I2"); U3=$(u "$I3"); F1=$(wp eval "echo wp_get_attachment_url($I1);")
# Portrait photos (photobooth strips) for a gallery far down the page: WordPress
# gives those images loading="lazy" + sizes="auto" (WEB-52 empty-photo case).
php -r '$i=imagecreatetruecolor(600,1400);imagefill($i,0,0,imagecolorallocate($i,180,60,60));imagepng($i,"'"$WORK/strip.png"'");'
LOW=""
for n in 1 2 3 4 5 6; do
	S=$(wp media import "$WORK/strip.png" --porcelain); SU=$(u "$S")
	LOW="$LOW<!-- wp:image {\"id\":$S,\"sizeSlug\":\"large\",\"linkDestination\":\"none\"} -->
<figure class=\"wp-block-image size-large\"><img src=\"$SU\" alt=\"Strip $n\" class=\"wp-image-$S\"/><figcaption class=\"wp-element-caption\">Tema $n</figcaption></figure>
<!-- /wp:image -->
"
done
FILL=""
for n in $(seq 1 40); do FILL="$FILL<!-- wp:paragraph -->
<p>Isi paragraf panjang nomor $n untuk mendorong galeri ke bawah halaman.</p>
<!-- /wp:paragraph -->
"; done

# The markup below is the same as in docs/content-elements.md.
cat > "$WORK/post.html" <<HTML
<!-- wp:image {"id":$I1,"sizeSlug":"large","linkDestination":"none","className":"is-style-polaroid"} -->
<figure class="wp-block-image size-large is-style-polaroid" id="t-polaroid"><img src="$U1" alt="Polaroid" class="wp-image-$I1"/><figcaption class="wp-element-caption">Polaroid</figcaption></figure>
<!-- /wp:image -->

<!-- wp:gallery {"linkTo":"none","className":"is-style-polaroid"} -->
<figure class="wp-block-gallery has-nested-images columns-default is-cropped is-style-polaroid" id="t-gallery"><!-- wp:image {"id":$I1,"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="$U1" alt="Satu" class="wp-image-$I1"/><figcaption class="wp-element-caption">Satu</figcaption></figure>
<!-- /wp:image -->

<!-- wp:image {"id":$I2,"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="$U2" alt="Dua" class="wp-image-$I2"/><figcaption class="wp-element-caption">Dua</figcaption></figure>
<!-- /wp:image -->

<!-- wp:image {"id":$I3,"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="$U3" alt="Tiga" class="wp-image-$I3"/><figcaption class="wp-element-caption">Tiga</figcaption></figure>
<!-- /wp:image --></figure>
<!-- /wp:gallery -->

<!-- wp:image {"id":$I2,"sizeSlug":"large","linkDestination":"media"} -->
<figure class="wp-block-image size-large" id="t-link"><a href="$F1"><img src="$U2" alt="Link" class="wp-image-$I2"/></a></figure>
<!-- /wp:image -->

<!-- wp:image {"id":$I3,"width":"58px","sizeSlug":"full","className":"is-style-icon"} -->
<figure class="wp-block-image size-full is-resized is-style-icon" id="t-icon"><img src="$U3" alt="" class="wp-image-$I3" style="width:58px"/></figure>
<!-- /wp:image -->

<!-- wp:image {"id":$I3,"sizeSlug":"large","lightbox":{"enabled":false}} -->
<figure class="wp-block-image size-large" id="t-off"><img src="$U3" alt="Off" class="wp-image-$I3"/></figure>
<!-- /wp:image -->

$FILL
<!-- wp:gallery {"columns":3,"linkTo":"none","className":"is-style-polaroid"} -->
<figure class="wp-block-gallery has-nested-images columns-3 is-cropped is-style-polaroid" id="t-gallery-low">$LOW</figure>
<!-- /wp:gallery -->
HTML
PID=$(wp post create "$WORK/post.html" --post_title="Lightbox test" --post_status=publish --porcelain)
URL=$(wp post url "$PID")
php -S "127.0.0.1:${PORT}" >/dev/null 2>&1 &
SRV=$!
sleep 1

# Browser half: real clicks against the rendered page.
NODE_PATH="$(npm root -g 2>/dev/null || true)" URL="$URL" SHOT_DIR="${SHOT_DIR:-}" node - <<'JS'
const { chromium } = require('playwright');
(async () => {
	const b = await chromium.launch();
	const p = await b.newPage({ viewport: { width: 1280, height: 900 } });
	let ok = 0, n = 0;
	const check = (name, got, want) => { n++; if (got === want) { ok++; console.log('ok   ' + name); } else console.log(`FAIL ${name}: got '${got}' want '${want}'`); };
	const shot = async (f, full = false) => { if (process.env.SHOT_DIR) await p.screenshot({ path: `${process.env.SHOT_DIR}/${f}`, fullPage: full }); };
	await p.goto(process.env.URL, { waitUntil: 'networkidle' });
	const has = (sel) => p.locator(`${sel} [data-wp-interactive], ${sel}[data-wp-interactive]`).count().then((c) => c > 0);
	check('polaroid image can enlarge', await has('#t-polaroid'), true);
	const top = await p.locator('#t-gallery img').evaluateAll((a) => a.map((e) => Math.round(e.getBoundingClientRect().height)));
	check('top polaroid gallery photos are drawn (height > 100 px): ' + top.join(','), top.every((h) => h > 100), true);
	check('gallery images can enlarge (3)', await p.locator('#t-gallery figure.wp-block-image[data-wp-interactive]').count(), 3);
	check('image linked to the media file keeps its link, no lightbox', await has('#t-link') + '/' + await p.locator('#t-link a').count(), 'false/1');
	check('icon image stays still', await has('#t-icon'), false);
	check('lightbox switched off per image stays still', await has('#t-off'), false);
	check('one lightbox overlay on the page', await p.locator('.wp-lightbox-overlay').count(), 1);
	await shot('web51-page.png', true);

	const ov = p.locator('.wp-lightbox-overlay');
	await p.locator('#t-polaroid img').click({ position: { x: 40, y: 40 } });   // near the taped corner
	await p.waitForTimeout(800);
	check('click on polaroid opens the overlay', await ov.evaluate((e) => e.classList.contains('active')), true);
	const fig = ov.locator('.lightbox-image-container figure').first();
	check('enlarged polaroid has no tilt', await fig.evaluate((e) => getComputedStyle(e).transform), 'none');
	check('enlarged polaroid has no frame padding', await fig.evaluate((e) => getComputedStyle(e).paddingTop), '0px');
	const w = await ov.locator('.lightbox-image-container img').first().evaluate((e) => Math.round(e.getBoundingClientRect().width));
	check('enlarged polaroid is wider than the page image', w > (await p.locator('#t-polaroid img').evaluate((e) => e.getBoundingClientRect().width)), true);
	await shot('web51-polaroid-open.png');
	await p.keyboard.press('Escape');
	await p.waitForTimeout(800);
	check('Escape closes the overlay', await ov.evaluate((e) => e.classList.contains('active')), false);

	await p.locator('#t-gallery figure.wp-block-image img').nth(0).click();
	await p.waitForTimeout(800);
	check('click on a gallery photo opens the overlay', await ov.evaluate((e) => e.classList.contains('active')), true);
	check('gallery overlay shows next/previous buttons', await ov.locator('.wp-lightbox-navigation-button-next').isVisible(), true);
	await shot('web51-gallery-open.png');
	await p.keyboard.press('Escape');
	await p.waitForTimeout(600);

	const low = p.locator('#t-gallery-low');
	check('far-down gallery photos are lazy', await low.locator('img[loading="lazy"]').count(), 6);
	await low.scrollIntoViewIfNeeded();
	await p.waitForTimeout(1200);
	const hs = await low.locator('img').evaluateAll((a) => a.map((e) => Math.round(e.getBoundingClientRect().height)));
	check('far-down polaroid gallery photos are drawn (height > 100 px): ' + hs.join(','), hs.every((h) => h > 100), true);
	const tape = await low.locator('figure.wp-block-image').first().evaluate((f) => { const b = getComputedStyle(f, '::before'), a = getComputedStyle(f, '::after'); return [b.content, a.content, b.width, b.backdropFilter, b.pointerEvents].join(' '); });
	check('polaroid gallery cards carry two tape pieces (no core blur strip)', tape, '"" "" 64px none none');
	check('far-down gallery photos loaded', await low.locator('img').evaluateAll((a) => a.every((e) => e.complete && e.naturalWidth > 0)), true);
	await shot('web52-gallery-low.png');
	await low.locator('img').nth(1).click();
	await p.waitForTimeout(800);
	check('far-down gallery photo opens large', await ov.evaluate((e) => e.classList.contains('active')), true);
	await p.keyboard.press('Escape');
	await p.waitForTimeout(600);

	await Promise.all([p.waitForURL(/\.png$/), p.locator('#t-link a').click()]);
	check('linked image opens the media file', /\.png$/.test(p.url()), true);
	await p.setViewportSize({ width: 390, height: 844 });
	await p.goto(process.env.URL, { waitUntil: 'networkidle' });
	await p.locator('#t-gallery-low').scrollIntoViewIfNeeded();
	await p.waitForTimeout(1000);
	check('phone: no sideways scroll from the tape', await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
	const ph = await p.locator('#t-gallery-low img').evaluateAll((a) => a.map((e) => Math.round(e.getBoundingClientRect().height)));
	check('phone: polaroid gallery photos are drawn: ' + ph.join(','), ph.every((h) => h > 100), true);
	await shot('web52-gallery-phone.png');
	await b.close();
	console.log(`RESULT image-lightbox-wp ${ok === n ? 'PASS' : 'FAIL'} ${ok}/${n}`);
	process.exit(ok === n ? 0 : 1);
})().catch((e) => { console.log('RESULT image-lightbox-wp FAIL ' + e.message); process.exit(1); });
JS
