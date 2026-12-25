'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

(async () => {
	const profile = path.resolve(__dirname, `.help-browser-${process.pid}`);
	fs.mkdirSync(profile);
	let browser;
	try {
		browser = await chromium.launchPersistentContext(profile, { headless: true, env: { ...process.env, TMPDIR: profile } });
		const page = await browser.newPage();
		await page.route('http://localhost/fixture', route => route.fulfill({ status: 500, body: '{}' }));
		await page.setContent(`<div class="pspp-table" data-table-labels="{}" data-table-endpoint="http://localhost/fixture" data-table-initial-view="sheet">
			<div data-table-feedback></div><section data-table-panel="play"></section>
			<section data-table-panel="sheet"><details data-pspp-popup data-close-label="Schließen">
			<summary>Inventarhilfe</summary><div data-pspp-popup-content>Hinweis</div></details></section></div>`);
		await page.addScriptTag({ content: fs.readFileSync(path.join(__dirname, '../assets/admin.js'), 'utf8') });
		await page.addScriptTag({ content: fs.readFileSync(path.join(__dirname, '../assets/table.js'), 'utf8') });
		await page.getByRole('button', { name: 'Inventarhilfe' }).click();
		assert.equal(await page.locator('dialog[open]').count(), 1);
		await page.keyboard.press('Escape');
		assert.equal(await page.locator('dialog[open]').count(), 0);
		assert.equal(await page.locator('.pspp-table').evaluate(e => e.classList.contains('pspp-table-drawer-open')), true);
		assert.equal(await page.getByRole('button', { name: 'Inventarhilfe' }).evaluate(e => document.activeElement === e), true);
		console.log('Help Escape closes the dialog without closing the character drawer.');
	} finally {
		if (browser) await browser.close();
		fs.rmSync(profile, { recursive: true, force: true });
	}
})().catch(error => { console.error(error); process.exitCode = 1; });
