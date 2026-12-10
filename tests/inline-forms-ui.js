'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

async function run(response, panelName = 'folio') {
	let submit;
	const events = [];
	const statuses = [];
	const operation = {};
	const panel = {
		dataset: { tablePanel: panelName },
		querySelector() { return null; },
		querySelectorAll() { return []; },
		setAttribute() {}, removeAttribute() {},
		replaceChildren() { this.replaced = true; },
		dispatchEvent(event) { events.push(event.type); },
		prepend(node) { statuses.push(node); this.status = node; }
	};
	const table = {
		dataset: { inlineLabels: JSON.stringify({ saved: 'Gespeichert.', failed: 'Fehler', refresh: 'Aktualisiert.', reload: 'Neu laden' }) },
		contains() { return true; }, dispatchEvent(event) { events.push(event.type); }
	};
	const form = {
		method: 'post', getAttribute(name) { return name === 'action' ? '/page/' : null; }, hasAttribute() { return false; },
		matches() { return true; }, querySelector(selector) { return selector.includes('pspp_operation') ? operation : null; },
		closest(selector) { return selector === '[data-table-panel]' ? panel : null; }, setAttribute() {}, removeAttribute() {}, isConnected: true
	};
	const fresh = { childNodes: [{}] };
	vm.runInNewContext(fs.readFileSync(require.resolve('../assets/inline-forms.js'), 'utf8'), {
		URL, JSON, Event: class { constructor(type) { this.type = type; } }, FormData: class { append() {} },
		DOMParser: class { parseFromString() { return { querySelector: (s) => s.includes('data-table-panel') ? response.fresh && fresh : s === '.wp-die-message' ? response.die : null }; } },
		window: { location: { href: 'http://x.test/page/', origin: 'http://x.test' }, fetch() {}, DOMParser: class {} },
		document: { querySelector: () => table, adoptNode: (n) => n, addEventListener(type, cb) { submit = cb; }, createElement: () => ({ focus() {}, scrollIntoView() {}, setAttribute() {} }) },
		fetch: async () => ({ ok: response.ok, text: async () => '' })
	});
	let prevented = false;
	await submit({ target: form, defaultPrevented: false, preventDefault() { prevented = true; }, submitter: null });
	return { prevented, panel, events, status: panel.status };
}

(async () => {
	let result = await run({ ok: true, fresh: true });
	assert.ok(result.prevented && result.panel.replaced);
	assert.ok(result.events.includes('pspp:content-rendered'));
	assert.match(result.status.textContent, /Gespeichert/);
	result = await run({ ok: false, die: { textContent: ' Keine Berechtigung. ' } });
	assert.ok(!result.panel.replaced);
	assert.equal(result.status.textContent, 'Keine Berechtigung.');
	result = await run({ ok: true }, 'sheet');
	assert.ok(!result.prevented);
})();
