#!/usr/bin/env bash
# WEB-59 check: analytics and shop cookies stay on the site's own host (no
# Domain attribute), so they never reach other *.nostek.id sites such as the
# portal (CL-NOSTEK-NID-20261212-02). Throwaway WordPress + WooCommerce + Nostek
# Core (SQLite, PHP built-in server) served as http://nostek.test, headless
# Chromium (Playwright) with the real gtag.js (measurement hits blocked).
# Not part of CI (downloads ~55 MB); run by hand after changing analytics.php:
#   bash tools/test_cookie_scope_wp.sh   -> "RESULT cookie-scope-wp PASS n/n"
# Needs php (pdo_sqlite, curl, zip), curl, unzip, node + playwright.
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
PORT="${PORT:-8097}"
H="http://nostek.test:${PORT}"
SRV=""
cleanup() { [ -n "$SRV" ] && kill "$SRV" 2>/dev/null; rm -rf "$WORK"; }
trap cleanup EXIT

cd "$WORK"
for u in https://wordpress.org/latest.tar.gz \
	https://downloads.wordpress.org/plugin/sqlite-database-integration.zip \
	https://downloads.wordpress.org/plugin/woocommerce.zip \
	https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar; do
	curl -fsSL -o "$(basename "$u")" "$u"
done
tar xzf latest.tar.gz
cd wordpress
unzip -q ../sqlite-database-integration.zip -d wp-content/plugins
unzip -q ../woocommerce.zip -d wp-content/plugins
sed "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$PWD/wp-content/plugins/sqlite-database-integration#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	wp-content/plugins/sqlite-database-integration/db.copy > wp-content/db.php
cp wp-config-sample.php wp-config.php
ln -s "$REPO/plugins/nostek-core" wp-content/plugins/nostek-core
ln -s "$REPO/themes/nostek" wp-content/themes/nostek
wp() { php "$WORK/wp-cli.phar" --allow-root --path="$WORK/wordpress" "$@"; }
# Test-only admin password, generated here and never stored.
wp core install --url="$H" --title=T --admin_user=a --admin_password="$(head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n')" --admin_email=a@example.com --skip-email >/dev/null
wp option update home "$H" >/dev/null
wp option update siteurl "$H" >/dev/null
wp rewrite structure '/%postname%/' >/dev/null
wp config set NOSTEK_ENV production >/dev/null
wp config set NOSTEK_GA4_ID G-TEST12345 >/dev/null   # fake ID; hits to Google are blocked below
wp theme activate nostek >/dev/null
wp plugin activate nostek-core >/dev/null
wp plugin activate woocommerce >/dev/null 2>&1 || true   # WooCommerce on SQLite prints harmless DB errors here
echo "WordPress $(wp core version), WooCommerce $(wp plugin get woocommerce --field=version 2>/dev/null || true), Nostek Core $(wp plugin get nostek-core --field=version)"
php -S "127.0.0.1:${PORT}" >/dev/null 2>&1 &
SRV=$!
sleep 1

NODE_PATH="$(npm root -g 2>/dev/null || true)" H="$H" PORT="$PORT" node - <<'JS'
const { chromium } = require('playwright');
const H = process.env.H;
(async () => {
	const b = await chromium.launch({ args: [`--host-resolver-rules=MAP nostek.test 127.0.0.1, MAP portal.nostek.test 127.0.0.1`] });
	let ok = 0, n = 0;
	const check = (label, problems) => { n++; if (!problems.length) { ok++; console.log('ok   ' + label); } else { console.log('FAIL ' + label); for (const p of problems) console.log('       ' + p); } };
	const ctx = await b.newContext();
	await ctx.route(/google-analytics\.com|analytics\.google\.com|\/g\/collect/, (r) => r.abort());
	// Cookies an older version left on the whole domain (sent to every subdomain).
	const old = ['sbjs_current', 'sbjs_first', 'sbjs_udata', 'sbjs_session', '_ga', '_ga_TEST12345'];
	await ctx.addCookies(old.map((name) => ({ name, value: name.startsWith('_ga') ? 'GS2.1.s1$o1$g0$t1' : 'typ=typein', domain: '.nostek.test', path: '/' })));
	const p = await ctx.newPage();
	await p.goto(H + '/', { waitUntil: 'networkidle' });
	const jar = async () => (await ctx.cookies(H)).map((c) => ({ name: c.name, domain: c.domain }));
	let c = await jar();
	check('WooCommerce order attribution script is on the page (shop plugin active)', (await p.content()).includes('order-attribution') ? [] : ['missing']);
	check('before consent: old .nostek.test GA4 + sbjs cookies removed', c.filter((x) => x.domain.startsWith('.')).map((x) => `${x.name} ${x.domain}`));
	check('before consent: no sbjs_* and no _ga cookie at all', c.filter((x) => /^(sbjs_|_ga)/.test(x.name)).map((x) => x.name));
	check('banner offers Terima semua', (await p.$('.nostek-consent')) ? [] : ['no banner']);
	await p.click('text=Terima semua');
	await p.waitForFunction(() => /(^|; )_ga=/.test(document.cookie), null, { timeout: 15000 }).catch(() => {});
	await p.waitForTimeout(1500);
	c = await jar();
	const ga = c.filter((x) => /^_ga/.test(x.name));
	check('after consent: gtag.js set _ga and _ga_<id>', ga.length >= 2 ? [] : [`got ${JSON.stringify(ga)}`]);
	check('after consent: every cookie host-only (nostek.test, no leading dot)', c.filter((x) => x.domain !== 'nostek.test').map((x) => `${x.name} ${x.domain}`));
	await p.goto(H + '/?p=1', { waitUntil: 'networkidle' });
	c = await jar();
	check('next page: still no sbjs_* and no domain cookie', c.filter((x) => /^sbjs_/.test(x.name) || x.domain !== 'nostek.test').map((x) => `${x.name} ${x.domain}`));
	// What a sibling subdomain really receives: the Cookie header of a request to it.
	let sent = null;
	await ctx.route(/portal\.nostek\.test/, (r) => { sent = r.request().headers()['cookie'] || ''; r.fulfill({ status: 200, body: 'ok' }); });
	await p.goto(`http://portal.nostek.test:${process.env.PORT}/`);
	check('a sibling subdomain (portal.nostek.test) receives no cookie', sent === '' ? [] : [`Cookie: ${sent}`]);
	await b.close();
	console.log(`RESULT cookie-scope-wp ${ok === n ? 'PASS' : 'FAIL'} ${ok}/${n}`);
	process.exit(ok === n ? 0 : 1);
})();
JS
