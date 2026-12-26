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
		const basic = {background: '#f1f5f9', surface: '#ffffff', text: '#172033', primary: '#334155', accent: '#1d4ed8', border: '#64748b'};
		const rows = Object.entries(basic).map(([name, value]) => `<div data-style-color="${name}" data-default="${value}"><input data-color-value value="${value}"><input type="color" data-color-picker hidden></div>`).join('');
		const details = ['chrome', 'chrome-text', 'stage', 'feed', 'feed-text', 'sheet', 'sheet-text', 'group', 'group-text', 'session', 'session-text', 'control', 'control-text', 'field', 'field-text', 'feed-border', 'sheet-border', 'group-border', 'session-border', 'control-border', 'field-border'].map((name) =>
			`<div data-design-color="${name}"><input id="detail-${name}" data-design-color-value value=""><input type="color" data-design-picker hidden></div>`).join('');
		await page.setContent(`<div data-style-editor>${rows}${details}
			<select data-design-option="radius"><option value="default" data-css="">Standard</option><option value="rounded" data-css="16px">Abgerundet</option></select>
			<select data-design-option="markers"><option value="default" data-css="">Nur Zahlen</option><option value="dots" data-css="inline-flex">Zahlen und Punkte</option></select>
			<button data-design-defaults hidden>Details zurücksetzen</button>
			<input name="style_font_size" value="16"><button data-style-defaults hidden>Reset</button><p data-style-error hidden>Ungültige Farben</p>
			<p data-design-preview-help hidden>Bereich auswählen</p>
			<div data-contrast-status data-good="gut" data-warning="Warnung"><p data-contrast-pair="sheet-text-effective sheet-effective" data-label="Bogen"></p><p data-contrast-pair="chrome-text-effective chrome-effective" data-label="Leiste"></p></div>
			<div class="pspp-game pspp-style-preview" data-style-preview><button class="preview-control">Aktion</button><button class="button button-primary">Primär</button><input class="preview-field" type="text"><input class="preview-search" type="search"><select class="preview-select"><option>Auswahl</option></select><textarea class="preview-textarea"></textarea><div class="pspp-design-demo"><div class="pspp-design-demo-toolbar">Tisch<button type="button" data-design-edit="chrome" aria-controls="detail-chrome" aria-label="Werkzeugleisten gestalten" hidden></button></div><div class="pspp-design-demo-group">Gruppe<button type="button" data-design-edit="group" aria-controls="detail-group" aria-label="Gruppenbereich gestalten" hidden></button></div><div class="pspp-design-demo-stage"><button type="button" data-design-edit="stage" aria-controls="detail-stage" aria-label="Spielfläche gestalten" hidden></button></div><div class="pspp-design-demo-session">Sitzung</div><div class="pspp-design-demo-feed">Verlauf</div><div class="pspp-sheet"><dl class="pspp-character-values"><div class="pspp-character-value"><dt>Mut</dt><dd>3 <span class="pspp-character-markers" aria-hidden="true"><span class="is-filled"></span><span class="is-filled"></span><span class="is-filled"></span><span></span><span></span></span></dd></div></dl></div></div></div></div>`);
		await page.addStyleTag({content: css});
		await page.addStyleTag({content: fs.readFileSync(path.join(__dirname, '../assets/equipment.css'), 'utf8')});
		await page.locator('[data-style-preview]').evaluate((preview) => {
			preview.insertAdjacentHTML('beforeend', '<div class="pspp-universe-search"><label class="pspp-universe-search-field"><input type="search"></label></div>');
		});
		assert.strictEqual(await page.locator('[data-design-edit="stage"]').isHidden(), true);
		await page.addScriptTag({path: path.join(__dirname, '../assets/styles.js')});
		assert.strictEqual(await page.locator('.pspp-character-markers').isHidden(), true);
		for (const width of [320, 1440]) {
			await page.setViewportSize({width, height: 900});
			await page.locator('[data-design-option="markers"]').selectOption('dots');
			assert.strictEqual(await page.locator('.pspp-character-markers').isVisible(), true);
			assert.strictEqual(await page.locator('.pspp-character-markers > span').count(), 5);
			assert.strictEqual(await page.locator('.pspp-character-markers .is-filled').count(), 3);
			assert.match(await page.locator('.pspp-character-value dd').textContent(), /3/);
		}
		await page.locator('[data-design-option="markers"]').selectOption('default');
		assert.strictEqual(await page.locator('.pspp-character-markers').isHidden(), true);
		assert.strictEqual(await page.locator('[data-design-preview-help]').isVisible(), true);
		assert.strictEqual(await page.locator('[data-design-color="chrome"] [data-design-picker]').inputValue(), basic.primary);
		assert.strictEqual(await page.locator('[data-design-color="chrome-text"] [data-design-picker]').inputValue(), '#ffffff');
		assert.strictEqual(await page.locator('[data-design-color="stage"] [data-design-picker]').inputValue(), basic.background);
		assert.strictEqual(await page.locator('[data-design-color="feed-border"] [data-design-picker]').inputValue(), basic.accent);
		assert.strictEqual(await page.locator('[data-design-color="sheet-border"] [data-design-picker]').inputValue(), basic.border);
		assert.strictEqual(await page.locator('[data-design-color="control-border"] [data-design-picker]').inputValue(), basic.border);
		assert.strictEqual(await page.locator('[data-design-color="field-border"] [data-design-picker]').inputValue(), basic.border);
		await page.locator('[data-style-color="primary"] [data-color-value]').fill('#ffffff');
		assert.strictEqual(await page.locator('[data-design-color="chrome"] [data-design-picker]').inputValue(), '#ffffff');
		assert.strictEqual(await page.locator('[data-design-color="chrome-text"] [data-design-picker]').inputValue(), '#000000');
		assert.strictEqual(await page.locator('[data-design-color="chrome"] [data-design-color-value]').inputValue(), '');
		await page.locator('[data-style-color="primary"] [data-color-value]').fill(basic.primary);
		for (const width of [320, 1440]) {
			await page.setViewportSize({width, height: 900});
			await page.getByRole('button', {name: 'Spielfläche gestalten'}).click();
			assert.strictEqual(await page.locator('#detail-stage').evaluate((element) => document.activeElement === element), true);
			assert.strictEqual(await page.locator('#detail-stage').inputValue(), '');
		}
		await page.getByRole('button', {name: 'Gruppenbereich gestalten'}).focus();
		await page.keyboard.press('Enter');
		assert.strictEqual(await page.locator('#detail-group').evaluate((element) => document.activeElement === element), true);
		await page.locator('[data-design-color="chrome"] [data-design-color-value]').fill('#123456');
		await page.locator('[data-design-color="feed"] [data-design-color-value]').fill('#abcdef');
		await page.locator('[data-design-color="sheet"] [data-design-color-value]').fill('#aabbcc');
		await page.locator('[data-design-color="group"] [data-design-color-value]').fill('#224466');
		await page.locator('[data-design-color="session"] [data-design-color-value]').fill('#123456');
		await page.locator('[data-design-color="feed-border"] [data-design-color-value]').fill('#113355');
		await page.locator('[data-design-color="sheet-border"] [data-design-color-value]').fill('#224466');
		await page.locator('[data-design-color="group-border"] [data-design-color-value]').fill('#335577');
		await page.locator('[data-design-color="session-border"] [data-design-color-value]').fill('#446688');
		for (const [selector, property, expected] of [
			['.pspp-design-demo-feed', 'borderTopColor', 'rgb(17, 51, 85)'],
			['.pspp-design-demo-group', 'borderRightColor', 'rgb(51, 85, 119)'],
			['.pspp-design-demo-session', 'borderLeftColor', 'rgb(68, 102, 136)'],
			['.pspp-sheet', 'borderTopColor', 'rgb(34, 68, 102)'],
			['.pspp-character-value', 'borderBottomColor', 'rgb(34, 68, 102)'],
		]) {
			assert.strictEqual(await page.locator(selector).evaluate((element, prop) => getComputedStyle(element)[prop], property), expected);
		}
		await page.locator('[data-design-color="control"] [data-design-color-value]').fill('#204060');
		await page.locator('[data-design-color="control-text"] [data-design-color-value]').fill('#ffffff');
		await page.locator('[data-design-color="field"] [data-design-color-value]').fill('#333333');
		await page.locator('[data-design-color="field-text"] [data-design-color-value]').fill('#ffffff');
		await page.locator('[data-design-color="control-border"] [data-design-color-value]').fill('#456789');
		await page.locator('[data-design-color="field-border"] [data-design-color-value]').fill('#789abc');
		for (const [selector, background] of [['.preview-control', 'rgb(32, 64, 96)'], ['.preview-field', 'rgb(51, 51, 51)'], ['.preview-search', 'rgb(51, 51, 51)']]) {
			assert.deepStrictEqual(await page.locator(selector).evaluate((element) => {
				const style = getComputedStyle(element); return [style.backgroundColor, style.color];
			}), [background, 'rgb(255, 255, 255)']);
		}
		assert.strictEqual(await page.locator('.preview-control').evaluate((element) => getComputedStyle(element).borderTopColor), 'rgb(69, 103, 137)');
		assert.strictEqual(await page.locator('.preview-field').evaluate((element) => getComputedStyle(element).borderTopColor), 'rgb(120, 154, 188)');
		assert.strictEqual(await page.locator('.preview-search').evaluate((element) => getComputedStyle(element).borderTopColor), 'rgb(120, 154, 188)');
		assert.deepStrictEqual(await page.locator('.pspp-universe-search-field input').evaluate((element) => {
			const style = getComputedStyle(element); return [style.backgroundColor, style.borderTopWidth];
		}), ['rgba(0, 0, 0, 0)', '0px']);
		assert.strictEqual(await page.locator('.preview-select').evaluate((element) => getComputedStyle(element).borderTopColor), 'rgb(120, 154, 188)');
		assert.strictEqual(await page.locator('.preview-textarea').evaluate((element) => getComputedStyle(element).borderTopColor), 'rgb(120, 154, 188)');
		assert.strictEqual(await page.locator('.button-primary').evaluate((element) => getComputedStyle(element).borderTopColor), 'rgb(51, 65, 85)');
		assert.strictEqual(await page.locator('.pspp-design-demo-session').evaluate((element) => getComputedStyle(element).backgroundColor), 'rgb(18, 52, 86)');
		assert.strictEqual(await page.locator('.pspp-design-demo-group').evaluate((element) => getComputedStyle(element).backgroundColor), 'rgb(34, 68, 102)');
		await page.locator('[data-design-color="sheet-text"] [data-design-color-value]').fill('#aabbcc');
		assert.match(await page.locator('[data-contrast-pair^="sheet-text"]').textContent(), /1,00:1 - Warnung/);
		await page.locator('[data-design-color="sheet-text"] [data-design-color-value]').fill('');
		assert.match(await page.locator('[data-contrast-pair^="sheet-text"]').textContent(), /gut/);
		await page.locator('[data-design-option="radius"]').selectOption('rounded');
		await page.locator('[name="style_font_size"]').fill('22');
		const design = await page.evaluate(() => ({
			chrome: getComputedStyle(document.querySelector('.pspp-design-demo-toolbar')).backgroundColor,
			feed: getComputedStyle(document.querySelector('.pspp-design-demo-feed')).backgroundColor,
			sheet: getComputedStyle(document.querySelector('.pspp-sheet')).backgroundColor,
			radius: getComputedStyle(document.querySelector('.pspp-sheet')).borderRadius,
			size: getComputedStyle(document.querySelector('.pspp-style-preview')).fontSize,
		}));
		assert.deepStrictEqual(design, {chrome: 'rgb(18, 52, 86)', feed: 'rgb(171, 205, 239)', sheet: 'rgb(170, 187, 204)', radius: '16px', size: '22px'});
		await page.locator('[data-design-color="sheet"] [data-design-color-value]').fill('invalid');
		assert.strictEqual(await page.locator('[data-style-error]').isHidden(), false);
		assert.strictEqual(await page.locator('.pspp-sheet').evaluate((element) => getComputedStyle(element).backgroundColor), 'rgb(170, 187, 204)');
		await page.locator('[data-design-color="sheet"] [data-design-color-value]').fill('');
		assert.strictEqual(await page.locator('[data-style-error]').isHidden(), true);
		assert.strictEqual(await page.locator('.pspp-sheet').evaluate((element) => getComputedStyle(element).backgroundColor), 'rgb(255, 255, 255)');
		await page.locator('[data-design-defaults]').click();
		assert.strictEqual(await page.locator('.preview-control').evaluate((element) => getComputedStyle(element).borderTopColor), 'rgb(100, 116, 139)');
		assert.strictEqual(await page.locator('.preview-field').evaluate((element) => getComputedStyle(element).borderTopColor), 'rgb(100, 116, 139)');
		assert.strictEqual(await page.locator('.preview-search').evaluate((element) => getComputedStyle(element).borderTopColor), 'rgb(100, 116, 139)');
		assert.strictEqual(await page.locator('[data-design-color="session"] [data-design-color-value]').inputValue(), '');
		assert.strictEqual(await page.locator('[data-design-color="session"] [data-design-picker]').inputValue(), basic.surface);
		assert.strictEqual(await page.locator('[data-design-option="radius"]').inputValue(), 'default');
		assert.strictEqual(await page.locator('[data-style-color="primary"] [data-color-value]').inputValue(), basic.primary);
		const mapCss = fs.readFileSync(path.join(__dirname, '../assets/maps.css'), 'utf8');
		await page.setContent(`<div class="pspp-game" style="--pspp-surface:#fff;--pspp-text:#172033;--pspp-primary:#334155;--pspp-primary-text:#fff;--pspp-border:#64748b;--pspp-background:#f1f5f9;--pspp-accent:#1d4ed8;--pspp-design-chrome:#102030;--pspp-design-chrome-text:#fff;--pspp-design-stage:#334455;--pspp-design-feed:#123456;--pspp-design-feed-text:#fff;--pspp-design-feed-border:#113355;--pspp-design-sheet-border:#224466;--pspp-design-group-border:#335577;--pspp-design-session-border:#446688">
			<div class="pspp-table-ready pspp-table-playing" style="--pspp-design-group:#224466;--pspp-design-group-text:#ffffff;--pspp-design-session:#123456;--pspp-design-session-text:#ffffff">
				<header class="pspp-table-header">
					<div><span class="pspp-eyebrow">Spielleitung</span><h2>Runde</h2><p class="round-summary">Rundenstatus</p></div>
					<div class="pspp-table-header-actions"><div class="pspp-table-physics-panel">
						<p class="editor-help">Hinweis</p><p role="status">Zeitplan gespeichert</p>
					</div></div>
				</header>
				<details class="pspp-chat-dock"><summary>Chat</summary>Nachrichten</details>
				<aside class="pspp-table-panel pspp-table-group"><h2>Gruppe</h2><a href="#">Anwesenheit</a><ul class="pspp-party"><li>Mitglied</li></ul></aside>
				<div class="pspp-table-separator pspp-group-separator" style="width:8px;height:40px"></div>
				<div class="pspp-table-separator pspp-session-separator" style="width:8px;height:40px"></div>
				<aside class="pspp-session"><div class="pspp-session-content"><div class="session-fixture" style="background:var(--pspp-surface);color:var(--pspp-text)">Chat</div></div></aside>
			<div class="pspp-table-desktop"><div class="pspp-scene pspp-has-map"><div class="pspp-map"><div class="pspp-map-tools"><button>Karte</button><div class="pspp-map-assistance"><details class="pspp-map-help"><summary>Hilfe</summary><p>Hinweis</p></details></div></div><div class="pspp-map-viewport"></div></div>
			<div class="pspp-table-feed"><div class="pspp-table-outputs"><ul><li>Nachricht</li></ul></div><div class="pspp-narration"><details>Erzählung</details></div><div class="pspp-table-journal"><div class="pspp-card">Eintrag</div></div></div></div></div></div>
			<div class="pspp-table-ready"><div class="pspp-scene"><div class="pspp-scene-caption"></div><div class="pspp-table-feed" id="no-map-feed">Verlauf ohne Karte</div></div></div>
			<div style="width:100%"><div class="pspp-character-overview-values pspp-sheet"><dl class="pspp-character-values"><div class="pspp-character-value"><dt>EinbesonderslangerAttributnameohnedazwischenliegendeLeerzeichen</dt><dd>123</dd></div></dl></div></div></div>`);
		await page.addStyleTag({content: css});
		await page.addStyleTag({content: mapCss});
		for (const width of [320, 1440]) {
			await page.setViewportSize({width, height: 900});
			assert.strictEqual(await page.locator('.round-summary').evaluate((element) => getComputedStyle(element).display), 'none');
			assert.notStrictEqual(await page.locator('.editor-help').evaluate((element) => getComputedStyle(element).display), 'none');
			assert.notStrictEqual(await page.locator('.pspp-table-physics-panel [role="status"]').evaluate((element) => getComputedStyle(element).display), 'none');
		}
		const actual = await page.evaluate(() => {
			const read = (selector) => { const style = getComputedStyle(document.querySelector(selector)); return [style.backgroundColor, style.color]; };
			return {toolbar: read('.pspp-map-tools'), assistance: read('.pspp-map-assistance'),
				map: read('.pspp-map-viewport'), feed: read('.pspp-table-feed'),
				physics: read('.pspp-table-physics-panel'), output: read('.pspp-table-outputs ul'),
				journal: read('.pspp-table-journal .pspp-card')};
		});
		assert.deepStrictEqual(actual.toolbar, ['rgb(16, 32, 48)', 'rgb(255, 255, 255)']);
		assert.deepStrictEqual(actual.assistance, ['rgba(0, 0, 0, 0)', 'rgb(255, 255, 255)']);
		await page.locator('.pspp-map-help').evaluate((element) => { element.open = true; });
		assert.deepStrictEqual(await page.locator('.pspp-map-help').evaluate((element) => {
			const style = getComputedStyle(element); return [style.backgroundColor, style.color];
		}), ['rgb(255, 255, 255)', 'rgb(23, 32, 51)']);
		assert.strictEqual(actual.map[0], 'rgb(51, 68, 85)');
		assert.deepStrictEqual(actual.feed, ['rgb(18, 52, 86)', 'rgb(255, 255, 255)']);
		assert.strictEqual(await page.locator('.pspp-table-feed').first().evaluate((element) => getComputedStyle(element).borderTopColor), 'rgb(17, 51, 85)');
		assert.strictEqual(await page.locator('.pspp-group-separator').evaluate((element) => getComputedStyle(element).backgroundColor), 'rgb(51, 85, 119)');
		assert.strictEqual(await page.locator('.pspp-session-separator').evaluate((element) => getComputedStyle(element).backgroundColor), 'rgb(68, 102, 136)');
		assert.strictEqual(await page.locator('.pspp-sheet').evaluate((element) => getComputedStyle(element).outlineColor), 'rgb(34, 68, 102)');
		await page.locator('.pspp-group-separator').evaluate((element) => {
			Object.assign(element.style, {position: 'fixed', top: '0', left: '0', zIndex: '20000'});
			element.closest('.pspp-table-ready').style.zIndex = '200000';
		});
		await page.locator('.pspp-group-separator').hover();
		assert.strictEqual(await page.locator('.pspp-group-separator').evaluate((element) => getComputedStyle(element).backgroundColor), 'rgb(29, 78, 216)');
		assert.deepStrictEqual(await page.locator('#no-map-feed').evaluate((element) => {
			const style = getComputedStyle(element); return [style.backgroundColor, style.color];
		}), ['rgb(18, 52, 86)', 'rgb(255, 255, 255)']);
		assert.strictEqual(actual.physics[1], 'rgb(23, 32, 51)');
		assert.deepStrictEqual(actual.output, ['rgb(255, 255, 255)', 'rgb(23, 32, 51)']);
		assert.deepStrictEqual(actual.journal, ['rgb(255, 255, 255)', 'rgb(23, 32, 51)']);
		assert.deepStrictEqual(await page.locator('.session-fixture').evaluate((element) => {
			const style = getComputedStyle(element); return [style.backgroundColor, style.color];
		}), ['rgb(18, 52, 86)', 'rgb(255, 255, 255)']);
		await page.locator('.pspp-game').evaluate((game) => {
			game.style.setProperty('--pspp-design-chrome', '#ffffff');
			game.style.setProperty('--pspp-design-chrome-text', '#172033');
			game.style.setProperty('--pspp-surface', '#172033');
			game.style.setProperty('--pspp-text', '#ffffff');
		});
		const darkSurfaces = await page.evaluate(() => {
			const read = (selector) => { const style = getComputedStyle(document.querySelector(selector)); return [style.backgroundColor, style.color]; };
			return {toolbar: read('.pspp-map-tools'), assistance: read('.pspp-map-assistance'), narration: read('.pspp-narration details')};
		});
		assert.deepStrictEqual(darkSurfaces.toolbar, ['rgb(255, 255, 255)', 'rgb(23, 32, 51)']);
		assert.deepStrictEqual(darkSurfaces.assistance, ['rgba(0, 0, 0, 0)', 'rgb(23, 32, 51)']);
		assert.deepStrictEqual(await page.locator('.pspp-map-help').evaluate((element) => {
			const style = getComputedStyle(element); return [style.backgroundColor, style.color];
		}), ['rgb(23, 32, 51)', 'rgb(255, 255, 255)']);
		assert.deepStrictEqual(darkSurfaces.narration, ['rgb(23, 32, 51)', 'rgb(255, 255, 255)']);
		for (const width of [320, 1440]) {
			await page.setViewportSize({width, height: 900});
			const dock = page.locator('.pspp-chat-dock');
			assert.strictEqual(await dock.isVisible(), width >= 1050);
			await dock.evaluate((element) => { element.open = true; });
			assert.strictEqual(await dock.isVisible(), true);
			await dock.evaluate((element) => { element.open = false; });
			const group = await page.locator('.pspp-table-group').evaluate((element) => {
				const style = getComputedStyle(element); return [style.backgroundColor, style.color, getComputedStyle(element.querySelector('a')).color, getComputedStyle(element.querySelector('li')).color];
			});
			assert.deepStrictEqual(group, ['rgb(34, 68, 102)', 'rgb(255, 255, 255)', 'rgb(255, 255, 255)', 'rgb(255, 255, 255)']);
			const fits = await page.locator('.pspp-sheet').evaluate((sheet) => sheet.scrollWidth <= sheet.clientWidth);
			assert(fits, `Character sheet overflows at ${width}px`);
			assert(await page.locator('.pspp-sheet').evaluate((sheet) => Math.abs(sheet.getBoundingClientRect().width - Math.min(1100, sheet.parentElement.getBoundingClientRect().width)) < 1));
		}
		await page.setContent(`<div class="pspp-game" style="--pspp-background:#eee;--pspp-surface:#fff;--pspp-text:#172033;--pspp-border:#64748b">
			<div class="pspp-table-adventure"><div class="pspp-table-adventure-board"><aside class="pspp-table-result">Ergebnis</aside><div class="pspp-table-story-card"><div class="pspp-adventure-map" style="aspect-ratio:1000/700;--pspp-adventure-aspect:1.428571">
				<details class="pspp-adventure-map-token" style="--pspp-token-x:10%;--pspp-token-y:10%;--pspp-token-color:#c76b73"><summary>Oben</summary><div class="pspp-adventure-map-popup"><form><button>Verwenden</button></form></div></details>
				<details class="pspp-adventure-map-token pspp-adventure-map-token-bottom" style="--pspp-token-x:85%;--pspp-token-y:85%;--pspp-token-color:#6d9c8b"><summary>Unten</summary><div class="pspp-adventure-map-popup"><form><button>Nehmen</button></form></div></details>
			</div></div><div class="pspp-table-actions">Aktionen</div></div></div></div>`);
		await page.addStyleTag({content: css});
		for (const width of [320, 1440]) {
			await page.setViewportSize({width, height: 900});
			const stacked = await page.locator('.pspp-table-adventure-board').evaluate((board) => {
				const story = board.querySelector('.pspp-table-story-card').getBoundingClientRect();
				const actions = board.querySelector('.pspp-table-actions').getBoundingClientRect();
				const result = board.querySelector('.pspp-table-result').getBoundingClientRect();
				return story.bottom <= actions.top && actions.bottom <= result.top;
			});
			assert(stacked, `Adventure text and results overlap the map at ${width}px`);
			assert(await page.locator('.pspp-adventure-map').evaluate((map) => map.getBoundingClientRect().height <= innerHeight / 2 + 1));
			for (const [name, button] of [['Oben', 'Verwenden'], ['Unten', 'Nehmen']]) {
				const marker = page.locator('details.pspp-adventure-map-token').filter({has: page.getByText(name, {exact: true})});
				await marker.locator('summary').focus();
				await page.keyboard.press('Enter');
				assert.strictEqual(await marker.getByRole('button', {name: button}).isVisible(), true);
				const bounds = await marker.locator('.pspp-adventure-map-popup').evaluate((popup) => {
					const p = popup.getBoundingClientRect(), map = popup.closest('.pspp-adventure-map').getBoundingClientRect();
					return p.left >= map.left - 1 && p.right <= map.right + 1 && p.top >= map.top - 1 && p.bottom <= map.bottom + 1;
				});
				assert(bounds, `Adventure map popup overflows at ${width}px: ${name}`);
				await marker.locator('summary').click();
			}
		}
		console.log('Isolated theme, fullscreen and touch typography tests passed.');
	} finally {
		if (browser) { await browser.close(); }
		fs.rmSync(profile, {recursive: true, force: true});
	}
})().catch((error) => { console.error(error); process.exitCode = 1; });
