// Isolated browser test: node tests/style-typography-ui.js
'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const {chromium} = require('playwright');

(async () => {
	const profile = path.resolve(__dirname, `.style-browser-${process.pid}`);
	fs.mkdirSync(profile);
	let browser;
	try {
		browser = await chromium.launchPersistentContext(profile, {
			headless: true,
			env: {...process.env, TMPDIR: profile},
		});
		const page = await browser.newPage();
		const css = fs.readFileSync(path.join(__dirname, '../assets/frontend.css'), 'utf8');
		await page.setContent('<style>body{font-size:21px} h2{font-size:32px} h3{font-size:27px}</style>' +
			'<div class="pspp-game" style="--pspp-fullscreen-font-size:22px"><section class="pspp-table-panel"><h2>Heading</h2><p>Text</p><input type="text"><button>Action</button></section><div class="pspp-sheet"><h3>Sheet</h3></div></div>');
		await page.addStyleTag({content: css});
		const measure = () => page.evaluate(() => {
			const size = (selector) => getComputedStyle(document.querySelector(selector)).fontSize;
			return {root: size('.pspp-game'), heading: size('h2'), sheet: size('h3'), input: size('input'),
				buttonHeight: document.querySelector('button').getBoundingClientRect().height,
				buttonWidth: document.querySelector('button').getBoundingClientRect().width,
				inputHeight: document.querySelector('input').getBoundingClientRect().height};
		});
		let result = await measure();
		assert.deepStrictEqual([result.root, result.heading, result.sheet, result.input], ['21px', '32px', '27px', '21px']);
		assert(result.buttonHeight >= 44 && result.buttonWidth >= 44 && result.inputHeight >= 44);
		await page.evaluate(() => document.body.classList.add('pspp-standalone'));
		for (const width of [320, 1440]) {
			await page.setViewportSize({width, height: 900});
			for (const size of [14, 22]) {
				await page.locator('.pspp-game').evaluate((element, value) => element.style.setProperty('--pspp-fullscreen-font-size', `${value}px`), size);
				result = await measure();
				assert.strictEqual(result.root, `${size}px`);
				assert.strictEqual(result.input, `${size}px`);
				assert(Math.abs(parseFloat(result.heading) - size * 1.35) < 0.01);
				assert(result.buttonHeight >= 44 && result.buttonWidth >= 44 && result.inputHeight >= 44);
			}
		}
		await page.locator('.pspp-game').evaluate((element) => element.style.removeProperty('--pspp-fullscreen-font-size'));
		assert.strictEqual((await measure()).root, '16px');
		await page.addStyleTag({content: '.pspp-standalone .pspp-game .pspp-table-panel h2 { font-size: 19px; }'});
		assert.strictEqual((await measure()).heading, '19px');
		console.log('Isolated theme, fullscreen and touch typography tests passed.');
	} finally {
		if (browser) { await browser.close(); }
		fs.rmSync(profile, {recursive: true, force: true});
	}
})().catch((error) => { console.error(error); process.exitCode = 1; });
