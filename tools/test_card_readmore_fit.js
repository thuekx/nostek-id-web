// WEB-64: "Baca artikel" must stay inside every article card at every width.
// Loads a live page (default https://nostek.id/) and serves the local
// editorial.css in place of the deployed one, then measures each card.
// Usage: node tools/test_card_readmore_fit.js [url]
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const url = process.argv[2] || 'https://nostek.id/';
const css = fs.readFileSync(path.join(__dirname, '../themes/nostek/assets/css/editorial.css'));
const widths = [360, 390, 600, 800, 1024, 1200, 1280, 1366, 1440, 1920];

(async () => {
	const browser = await chromium.launch();
	let fail = 0;
	let checks = 0;
	for (const w of widths) {
		const ctx = await browser.newContext({ viewport: { width: w, height: 900 } });
		await ctx.route(/themes\/nostek\/assets\/css\/editorial\.css/, (r) => r.fulfill({ contentType: 'text/css', body: css }));
		const page = await ctx.newPage();
		await page.goto(url, { waitUntil: 'networkidle', timeout: 60000 });
		const r = await page.evaluate(() => {
			let n = 0, over = 0;
			document.querySelectorAll('.nk-cards .wp-block-post-template > li').forEach((li) => {
				const a = li.querySelector('.wp-block-read-more');
				if (!a) return;
				n++;
				const lb = li.getBoundingClientRect();
				const cs = getComputedStyle(li);
				const inner = lb.right - parseFloat(cs.paddingRight) - parseFloat(cs.borderRightWidth);
				if (a.getBoundingClientRect().right > inner + 0.5) over++;
			});
			return { n, over };
		});
		checks++;
		const ok = r.n > 0 && r.over === 0;
		if (!ok) fail++;
		console.log(`${ok ? 'PASS' : 'FAIL'} width=${w} cards=${r.n} overflow=${r.over}`);
		await ctx.close();
	}
	await browser.close();
	console.log(`RESULT card-readmore-fit ${fail ? 'FAIL' : 'PASS'} ${checks - fail}/${checks}`);
	process.exit(fail ? 1 : 0);
})();
