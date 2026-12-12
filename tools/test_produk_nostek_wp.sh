#!/usr/bin/env bash
# SITE-SPLIT-1 end-to-end check: the "Nostek Dev" tab in the Services mega menu,
# the "Nostek Dev" footer column and the "Masuk" portal hand-off, on a
# throwaway WordPress (SQLite, PHP built-in server) with the nostek theme +
# Nostek Core and headless Chromium (Playwright). Not part of CI (downloads
# ~40 MB); run by hand after changing the header, footer or portal.js:
#   bash tools/test_produk_nostek_wp.sh   -> "RESULT produk-nostek-wp PASS n/n"
# SHOT_DIR=<dir> also saves screenshots there.
# Needs php (pdo_sqlite, gd), curl, unzip, node + playwright.
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
THEME_DIR="${THEME_DIR:-$REPO/themes/nostek}"
CORE_DIR="${CORE_DIR:-$REPO/plugins/nostek-core}"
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

# The page and the footer menu exactly as tools/setup_site.py creates them.
python3 - "$REPO/site/pages.json" "$WORK" <<'PY'
import json, sys
d = json.load(open(sys.argv[1]))
m = next(m for m in d["menus"] if m["slug"] == "footer-nostek-dev")
links = [json.dumps({"label": i["label"], "url": i["url"], "kind": "custom", "isTopLevelLink": True}, ensure_ascii=False) for i in m["items"]]
open(sys.argv[2] + "/menu.html", "w").write("\n".join(f"<!-- wp:navigation-link {l} /-->" for l in links))
PY
php -S "127.0.0.1:${PORT}" >/dev/null 2>&1 &
SRV=$!
sleep 1
# First run without the footer menu (theme fallback links), then with it.
FALLBACK_HTML="$(curl -s "$H/")"
MENU=$(wp post create "$WORK/menu.html" --post_type=wp_navigation --post_name=footer-nostek-dev --post_title="Footer Nostek Dev" --post_status=publish --porcelain)
echo "menu=$MENU"

NODE_PATH="$(npm root -g 2>/dev/null || true)" H="$H" FALLBACK_HTML="$FALLBACK_HTML" SHOT_DIR="${SHOT_DIR:-}" node - <<'JS'
const { chromium } = require('playwright');
const H = process.env.H;
const UTM = /^https:\/\/nostek\.dev\/[a-z0-9\/-]*\?utm_source=nostek\.id&utm_medium=referral&utm_campaign=produk-nostek&utm_content=[a-z0-9-]+-(readmore|buy)(#paket)?$/;
(async () => {
	const b = await chromium.launch();
	let ok = 0, n = 0;
	const check = (label, problems) => { n++; if (!problems.length) { ok++; console.log('ok   ' + label); } else { console.log('FAIL ' + label); for (const p of problems.slice(0, 12)) console.log('       ' + p); } };

	// Footer "Nostek Dev": Portal, Console, Knowledge Base, Service Desk (coming soon); theme fallback before the menu exists.
	const FOOT = [['Nostek Portal', 'https://portal.nostek.id/'], ['Nostek Console', 'https://console.nostek.dev/'], ['Knowledge Base', 'https://kb.nostek.dev/'], ['Service Desk · Segera hadir', 'https://nostek.dev/products/service-desk/'], ['Custom Development', 'https://nostek.dev/custom-development/']];
	const fb = (process.env.FALLBACK_HTML.match(/nk-menu-footer-nostek-dev[\s\S]*?<\/nav>/) || [''])[0];
	check('footer fallback (theme links) = the 5 Nostek Dev links', FOOT.every(([, u]) => fb.includes(`href="${u}"`)) && (fb.match(/href="/g) || []).length === 5 ? [] : [fb.slice(0, 300)]);

	for (const [w, h] of [[1920, 1080], [1366, 768], [1024, 768], [390, 844]]) for (const mode of ['light', 'dark']) {
		const ctx = await b.newContext({ viewport: { width: w, height: h } });
		await ctx.addInitScript((m) => { localStorage.setItem('nostek-mode', m); }, mode);
		await ctx.route('https://portal.nostek.id/**', (r) => r.fulfill({ status: 200, body: 'portal' }));
		const p = await ctx.newPage();
		await p.goto(H + '/', { waitUntil: 'networkidle' });
		await p.evaluate(() => document.querySelectorAll('.nostek-consent').forEach((e) => e.remove()));
		const tag = `${w}px ${mode}`;

		// Header: one row of items, nothing off-screen or overlapping.
		check(`${tag} header fits`, await p.evaluate(() => {
			const res = []; const vw = document.documentElement.clientWidth;
			const items = [...document.querySelectorAll('.nk-header .nk-brand, .nk-header ul.nk-mega > li > .wp-block-navigation-item__content, .nk-header .wp-block-navigation__responsive-container-open, .nk-header .nk-mini-cart, .nk-header .nk-tools > *')]
				.filter((e) => e.offsetParent !== null);
			const rs = items.map((e) => [e, e.getBoundingClientRect()]);
			for (const [e, r] of rs) if (r.right > vw + 1 || r.left < -1) res.push(`off-screen ${e.className || e.tagName} ${Math.round(r.left)}-${Math.round(r.right)}`);
			for (let i = 0; i < rs.length; i++) for (let j = i + 1; j < rs.length; j++) { const [a, x] = rs[i], [c, y] = rs[j]; if (a.contains(c) || c.contains(a)) continue;
				if (Math.min(x.right, y.right) - Math.max(x.left, y.left) > 2 && Math.min(x.bottom, y.bottom) - Math.max(x.top, y.top) > 2) res.push(`overlap ${a.textContent.trim().slice(0, 15) || a.className} / ${c.textContent.trim().slice(0, 15) || c.className}`); }
			const masuk = document.querySelector('.nk-masuk');
			if (!masuk || masuk.offsetParent === null) res.push('no visible Masuk link');
			return res;
		}));

		// Services menu: tabs Layanan + Nostek Dev, no separate Produk item.
		check(`${tag} Services menu: tabs Layanan + Nostek Dev (11 links, UTM, followable), no Produk / Nostek AI item`, await p.evaluate((re) => {
			const res = []; const top = [...document.querySelectorAll('ul.nk-mega > li > .wp-block-navigation-item__content')].map((a) => a.textContent.trim());
			if (top.some((t) => t.startsWith('Produk'))) res.push(`top: ${top.join(' | ')}`);
			const svc = [...document.querySelectorAll('ul.nk-mega > li.has-child')].find((li) => li.querySelector(':scope > .wp-block-navigation-item__content .wp-block-navigation-item__label').textContent.trim() === 'Services');
			if (!svc) return ['no Services menu'];
			const tabs = [...svc.querySelectorAll(':scope > .wp-block-navigation__submenu-container > li.has-child > .wp-block-navigation-item__content .wp-block-navigation-item__label')].map((a) => a.textContent.trim());
			if (tabs.join('|') !== 'Layanan|Nostek Dev') res.push(`tabs: ${tabs.join(' | ')}`);
			if ([...svc.querySelectorAll('a')].some((a) => /nostek-ai/.test(a.getAttribute('href')))) res.push('still links /services/nostek-ai/');
			const dev = [...svc.querySelectorAll(':scope > .wp-block-navigation__submenu-container > li.has-child')].find((li) => li.querySelector(':scope > .wp-block-navigation-item__content .wp-block-navigation-item__label').textContent.trim() === 'Nostek Dev');
			const links = dev ? [...dev.querySelectorAll(':scope > .wp-block-navigation__submenu-container > li > a')] : [];
			if (links.length !== 11) res.push(`Nostek Dev links ${links.length}`);
			for (const a of links) { if (!new RegExp(re).test(a.href)) res.push(`bad url ${a.href}`); if (/nofollow/.test(a.rel)) res.push(`nofollow ${a.href}`); }
			return res;
		}, UTM.source));

		if (w >= 1024) {
			// Open Services (click, as on the site), pick the Nostek Dev tab, check the tiles are on screen.
			const svcSel = 'ul.nk-mega > li.nk-tabs';
			await p.click(`${svcSel} > button.wp-block-navigation-submenu__toggle, ${svcSel} > .wp-block-navigation-item__content`);
			await p.waitForTimeout(400);
			const devTab = p.locator(`${svcSel} > .wp-block-navigation__submenu-container > li.has-child > .wp-block-navigation-item__content`, { hasText: 'Nostek Dev' });
			await devTab.hover();
			await p.waitForTimeout(400);
			check(`${tag} Nostek Dev tab opens, 11 tiles on screen`, await p.evaluate((sel) => {
				const li = [...document.querySelectorAll(`${sel} > .wp-block-navigation__submenu-container > li.has-child`)].find((x) => x.querySelector(':scope > .wp-block-navigation-item__content .wp-block-navigation-item__label').textContent.trim() === 'Nostek Dev');
				if (!li) return ['no tab'];
				const box = li.querySelector(':scope > .wp-block-navigation__submenu-container');
				const vw = document.documentElement.clientWidth, vh = window.innerHeight; const res = [];
				const tiles = [...box.querySelectorAll(':scope > li')].filter((t) => { const r = t.getBoundingClientRect(); return r.width > 20 && r.height > 20; });
				if (tiles.length !== 11) res.push(`visible tiles ${tiles.length} (tab open: ${li.classList.contains('is-tab-open')})`);
				for (const t of tiles) { const r = t.getBoundingClientRect(); if (r.left < -8 || r.right > vw + 8) res.push(`off-screen x ${t.textContent.trim().slice(0, 20)}`); if (vw >= 1300 && r.bottom > vh + 1) res.push(`below the screen ${t.textContent.trim().slice(0, 20)} (${Math.round(r.bottom)})`); }
				return res;
			}, svcSel));
			if (process.env.SHOT_DIR) await p.screenshot({ path: `${process.env.SHOT_DIR}/web56-mega-${w}-${mode}.png` });
			await p.keyboard.press('Escape');
		} else {
			await p.click('.wp-block-navigation__responsive-container-open');
			await p.waitForTimeout(400);
			check(`${tag} phone menu shows Nostek Dev`, await p.evaluate(() => {
				const a = [...document.querySelectorAll('.wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation-item__label')].find((e) => e.textContent.trim() === 'Nostek Dev');
				return a && a.getBoundingClientRect().width > 0 ? [] : ['Nostek Dev not visible in open phone menu'];
			}));
			if (process.env.SHOT_DIR) await p.screenshot({ path: `${process.env.SHOT_DIR}/web56-phone-menu-${mode}.png` });
			await p.goto(H + '/', { waitUntil: 'networkidle' });
			await p.evaluate(() => document.querySelectorAll('.nostek-consent').forEach((e) => e.remove()));
		}

		// Footer column from the wp_navigation menu.
		check(`${tag} footer "Nostek Dev" column: Portal, Console, Knowledge Base, Service Desk, Custom Development; title links to nostek.dev`, await p.evaluate((foot) => {
			const nav = document.querySelector('.nk-menu-footer-nostek-dev');
			if (!nav) return ['no footer nav'];
			const a = [...nav.querySelectorAll('a')].map((x) => [x.textContent.trim(), x.href]);
			const res = JSON.stringify(a) === JSON.stringify(foot) ? [] : [`links ${JSON.stringify(a)}`];
			const head = nav.closest('.wp-block-column').querySelector('h2');
			if (!head || head.textContent.trim() !== 'Nostek Dev') res.push('heading');
			const ha = head && head.querySelector('a');
			if (!ha || ha.href !== 'https://nostek.dev/') res.push(`heading link ${ha && ha.href}`);
			else if (getComputedStyle(ha).color !== getComputedStyle(head).color) res.push('heading link colour differs from heading');
			return res;
		}, FOOT));

		await ctx.close();
	}

	// Masuk hand-off: portal up = steps then navigate; portal down = message + retry, no navigation.
	for (const up of [true, false]) {
		const ctx = await b.newContext({ viewport: { width: 1366, height: 768 } });
		let nav = null;
		await ctx.route('https://portal.nostek.id/**', (r) => {
			if (r.request().isNavigationRequest()) { nav = r.request().url(); return r.fulfill({ status: 200, contentType: 'text/html', body: '<title>portal</title>' }); }
			return up ? r.fulfill({ status: 200, body: '' }) : r.abort();
		});
		const p = await ctx.newPage();
		await p.goto(H + '/', { waitUntil: 'networkidle' });
		await p.evaluate(() => document.querySelectorAll('.nostek-consent').forEach((e) => e.remove()));
		const href = await p.getAttribute('.nk-masuk', 'href');
		const seen = [];
		await p.exposeFunction('nkSeen', (t) => seen.push(t));
		await p.evaluate(() => { new MutationObserver(() => { const s = document.querySelector('.nk-portal-status'); if (s) window.nkSeen(s.textContent); }).observe(document.body, { subtree: true, childList: true, characterData: true }); });
		const t0 = Date.now();
		await p.click('.nk-masuk');
		if (up) {
			await p.waitForURL('https://portal.nostek.id/**', { timeout: 5000 }).catch(() => {});
			const ms = Date.now() - t0;
			const res = [];
			if (nav !== href) res.push(`navigated to ${nav}, expected ${href}`);
			if (!seen.some((t) => /Memeriksa/.test(t)) || !seen.some((t) => /Membuka portal aman/.test(t))) res.push(`steps seen: ${[...new Set(seen)].join(' / ')}`);
			if (ms > 2500) res.push(`took ${ms} ms`);
			check('Masuk: portal up -> three steps, then the portal opens', res);
		} else {
			await p.waitForSelector('.nk-portal-status.is-down', { timeout: 5000 }).catch(() => {});
			const res = await p.evaluate(() => { const s = document.querySelector('.nk-portal-status.is-down'); const r = [];
				if (!s) return ['no unreachable message'];
				if (!/tidak bisa dihubungi/.test(s.textContent)) r.push(s.textContent);
				if (!s.querySelector('button') || !s.querySelector('a[href="/support/request/"]')) r.push('no Coba lagi / Hubungi kami');
				return r; });
			if (nav) res.push(`navigated anyway to ${nav}`);
			check('Masuk: portal down -> message with Coba lagi + Hubungi kami, no dead click', res);
		}
		await ctx.close();
	}
	await b.close();
	console.log(`RESULT produk-nostek-wp ${ok === n ? 'PASS' : 'FAIL'} ${ok}/${n}`);
	process.exit(ok === n ? 0 : 1);
})();
JS
