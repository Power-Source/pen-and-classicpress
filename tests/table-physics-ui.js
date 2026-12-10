'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class Element {
	constructor() { this.dataset = {}; this.events = {}; this.selectors = {}; this.value = ''; }
	querySelector(selector) { return this.selectors[selector] || null; }
	querySelectorAll(selector) { return this.selectors[selector] || []; }
	addEventListener(type, handler) { this.events[type] = handler; }
	dispatch(type, event = {}) { return this.events[type](event); }
	focus() { this.focused = true; }
	append() {}
	setAttribute() {}
	replaceChildren(root) { this.selectors['[data-program-editor]'] = root; }
}

const host = new Element(), mount = new Element(), scope = new Element(), status = new Element();
const summary = new Element(), close = new Element(), reload = new Element();
Object.assign(host.selectors, {
	'[data-physics-scope]': scope, '[data-physics-load]': reload, '[data-physics-editor-status]': status,
	'[data-physics-editor-host]': mount, '[data-physics-close]': close, summary
});
host.dataset = { physicsUrl: '/physics-editor', physicsNonce: 'nonce' };
scope.value = 'round'; scope.selectedIndex = 0; scope.options = [{ text: 'Runde' }];
const search = new Element(), filterScope = new Element(), count = new Element(), book = new Element();
const entries = ['Größe berechnen', 'Ausdauer verändern'].map((textContent, i) => Object.assign(new Element(), {
	textContent, dataset: { physicsReferenceScope: i ? 'round' : 'universe' }
}));
Object.assign(book.selectors, {
	'[data-physics-reference-search]': search, '[data-physics-reference-scope]': filterScope,
	'[data-physics-reference-status]': count, '[data-physics-reference-entry]': entries
});
filterScope.value = 'all'; book.contains = (entry) => entries.includes(entry);
const source = fs.readFileSync(require.resolve('../assets/program-editor.js'), 'utf8');
const helpers = source.slice(source.indexOf('\tconst node = '), source.indexOf('\tfunction start(root)'));
const handlers = source.slice(source.indexOf("\tinitializeOnce('[data-physics-rulebook]'"), source.lastIndexOf('})();'));
let requests = 0, discard = false, fail = false, release;
vm.runInNewContext(`(() => { const initializeOnce = (selector, initialize) => document.querySelectorAll(selector).forEach(initialize); ${helpers} const start = () => {}; ${handlers} })()`, {
	URL, window: { location: { href: 'https://example.test/table' }, confirm: () => discard },
	document: {
		createElement: () => new Element(),
		getElementById: () => entries[0],
		querySelectorAll: (selector) => selector === '[data-table-physics]' ? [host] : [book]
	},
	fetch: async (url, options) => {
		requests++;
		assert.equal(options.headers['X-WP-Nonce'], 'nonce');
		await new Promise((resolve) => { release = resolve; });
		return { ok: !fail, json: async () => fail ? { message: 'Keine Berechtigung.' } : { scope: new URL(url).searchParams.get('scope') } };
	}
});
const flush = () => new Promise((resolve) => setImmediate(resolve));

(async () => {
	assert.equal(requests, 0);
	host.open = true; host.dispatch('toggle'); release(); await flush();
	assert.equal(requests, 1);
	const original = mount.querySelector('[data-program-editor]');
	assert.equal(JSON.parse(original.dataset.programConfig).scope, 'round');
	close.dispatch('click');
	assert.equal(host.open, false); assert.equal(summary.focused, true);
	host.open = true; host.dispatch('toggle');
	assert.equal(requests, 1); assert.equal(mount.querySelector('[data-program-editor]'), original);
	original.dataset.programDirty = '1';
	scope.value = 'campaign'; scope.dispatch('change');
	assert.equal(scope.value, 'round'); assert.equal(requests, 1);
	discard = true; original.dataset.programPending = '1';
	scope.value = 'campaign'; scope.dispatch('change');
	assert.equal(scope.value, 'round'); assert.equal(requests, 1);
	assert.match(status.textContent, /laufenden Vorgangs/);
	original.dataset.programPending = '0'; fail = true;
	scope.value = 'campaign'; scope.dispatch('change'); release(); await flush();
	assert.equal(scope.value, 'round'); assert.equal(mount.querySelector('[data-program-editor]'), original);
	assert.equal(status.textContent, 'Keine Berechtigung.'); assert.equal(original.dataset.programDirty, '1');
	fail = false; scope.value = 'campaign'; scope.dispatch('change');
	assert.equal(scope.disabled, true);
	reload.dispatch('click'); assert.equal(requests, 3);
	release(); await flush();
	assert.equal(JSON.parse(mount.querySelector('[data-program-editor]').dataset.programConfig).scope, 'campaign');
	assert.equal(original.dataset.programDirty, '0'); assert.equal(scope.disabled, false);
	let prevented = false;
	host.dispatch('keydown', { key: 'Escape', preventDefault() { prevented = true; } });
	assert.equal(prevented, true); assert.equal(host.open, false);

	search.value = 'GRÖ'; search.dispatch('input');
	assert.equal(entries[0].hidden, false); assert.equal(entries[1].hidden, true);
	assert.equal(count.textContent, '1 von 2 Physikregeln');
	filterScope.value = 'round'; filterScope.dispatch('change');
	assert.equal(count.textContent, '0 von 2 Physikregeln');
	book.dispatch('click', { target: { closest: () => ({ hash: '#rule' }) } });
	assert.equal(search.value, ''); assert.equal(filterScope.value, 'all');
	assert.equal(entries[0].open, true); assert.equal(entries[0].hidden, false);
	assert.equal(count.textContent, '2 von 2 Physikregeln');
	console.log('Table physics lazy loading, retained edits, scope safeguards and rule reference navigation passed.');
})().catch((error) => { console.error(error); process.exitCode = 1; });
