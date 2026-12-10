'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

async function run() {
	const listeners = {};
	const events = [];
	const inputs = {
		'character[name]': { value: ' Hero ', type: 'text', dispatchEvent() {} },
		'character[values][legacy_field]': { value: '7', type: 'number', dispatchEvent() {} },
		'character[values][resource][current]': { value: '4', type: 'number', dispatchEvent() {} },
		'character[values][resource][maximum]': { value: '10', type: 'number', dispatchEvent() {} },
		'character_revision': { value: '1', type: 'hidden', dispatchEvent() {} }
	};
	const stats = { innerHTML: '' };
	const name = { textContent: '' };
	const pending = { hidden: true };
	const sheet = {
		querySelector(selector) {
			return { '[data-character-panel="stats"]': stats, '[data-character-live-name]': name,
				'[data-character-live-pending]': pending }[selector] || null;
		}
	};
	const table = {
		dataset: { characterEndpoint: '/character-save', tableNonce: 'nonce', tablePlayerView: '1' },
		querySelector() { return null; },
		dispatchEvent(event) { events.push(event.type); }
	};
	const form = {
		attributes: {},
		elements: Object.assign(Object.values(inputs), { namedItem(key) { return inputs[key]; } }),
		closest(selector) { return selector === '.pspp-table' ? table : sheet; },
		addEventListener(type, callback) { listeners[type] = callback; },
		getAttribute(name) { return this.attributes[name]; },
		setAttribute(name, value) { this.attributes[name] = value; },
		removeAttribute(name) { delete this.attributes[name]; },
		dispatchEvent(event) { events.push(event.type); }
	};
	const status = {
		dataset: { networkError: 'Save outcome unknown' },
		closest() { return form; },
		hasAttribute() { return false; },
		setAttribute(name, value) { this[name] = value; }
	};
	const fields = [
		['pspp_scope_epoch', 'epoch'], ['pspp_frontend_page', '10'], ['character_id', '20'],
		['character_revision', '1'], ['character_rules_revision', '4'], ['character_complete', 'complete'],
		...Object.entries(inputs).filter(([key]) => key.startsWith('character[')).map(([key, value]) => [key, value.value])
	];
	let release;
	let body;
	let fail = false;
	vm.runInNewContext(fs.readFileSync(require.resolve('../assets/character.js'), 'utf8'), {
		document: { querySelectorAll(selector) { return selector.startsWith('.pspp-table [data-character-save-status]') ? [status] : []; } },
		window: { fetch() {} },
		FormData: class {
			constructor() { this.fields = fields; }
			get(name) { const field = this.fields.find(entry => entry[0] === name); return field ? field[1] : null; }
			[Symbol.iterator]() { return this.fields[Symbol.iterator](); }
		},
		Event: class { constructor(type) { this.type = type; } },
		fetch(url, options) {
			body = JSON.parse(options.body);
			if (fail) return Promise.reject(new Error('offline'));
			return new Promise(resolve => { release = resolve; });
		}
	});
	let prevented = false;
	const saving = listeners.submit({ preventDefault() { prevented = true; } });
	assert.equal(prevented, true);
	assert.equal(inputs['character[name]'].disabled, true, 'Fields must not change during an in-flight save.');
	assert.equal(body.character.values.legacy_field, '7');
	assert.equal(body.character.values.resource.current, '4');
	assert.equal(body.player_view, true);
	release({ ok: true, json: async () => ({ revision: '2', snapshot: { name: 'Hero', values: {
		legacy_field: 7, resource: { current: 4, maximum: 10 }
	} }, active_name: 'Hero', pending: true, level: null, html: '<p>Pending</p>', status_html: null, message: 'Saved' }) });
	await saving;
	assert.equal(inputs['character_revision'].value, '2');
	assert.equal(inputs['character[name]'].value, 'Hero');
	assert.equal(inputs['character[name]'].disabled, undefined);
	assert.equal(stats.innerHTML, '<p>Pending</p>');
	assert.equal(pending.hidden, false);
	assert.equal(status.textContent, 'Saved');
	assert.ok(events.includes('pspp:form-saved') && events.includes('pspp:table-refresh'));
	fail = true;
	await listeners.submit({ preventDefault() {} });
	assert.equal(status.role, 'alert');
	assert.equal(status.textContent, 'Save outcome unknown');
	assert.equal(inputs['character_revision'].value, '2', 'An uncertain response must not advance the revision.');
	console.log('Inline character save preserves pending values and reports uncertain outcomes.');
}

async function checkContext() {
	const listeners = {};
	const inputs = {
		'character_revision': { value: '1', type: 'hidden' },
		'overrides[attribute]': { value: '7', type: 'number' },
		'context_resources[energy][mode]': { value: 'local', type: 'select-one' },
		'context_resources[energy][current]': { value: '6', type: 'number' },
		'context_resources[energy][maximum]': { value: '10', type: 'number' },
		'context_note': { value: ' note ', type: 'textarea' }
	};
	Object.values(inputs).forEach(field => { field.dispatchEvent = function () {}; });
	const note = { textContent: '' };
	const stats = { innerHTML: '' };
	const name = { textContent: '' };
	const pending = { hidden: true };
	const sheet = {
		querySelector(selector) {
			return { '[data-character-context-note]': note, '[data-character-panel="stats"]': stats,
				'[data-character-live-name]': name, '[data-character-live-pending]': pending }[selector] || null;
		}
	};
	const table = { dataset: { characterContextEndpoint: '/context', tablePlayerView: '0' },
		querySelector() { return null; }, dispatchEvent() {} };
	const form = {
		elements: Object.assign(Object.values(inputs), { namedItem(key) { return inputs[key]; } }),
		closest(selector) { return selector === '.pspp-table' ? table : sheet; },
		addEventListener(type, callback) { listeners[type] = callback; },
		getAttribute() { return null; }, setAttribute() {}, removeAttribute() {}, dispatchEvent() {}
	};
	const status = { dataset: { networkError: 'Unknown' }, closest() { return form; },
		hasAttribute() { return true; }, setAttribute() {} };
	const fields = [
		['pspp_scope_epoch', 'epoch'], ['pspp_frontend_page', '10'], ['character_id', '20'],
		['character_revision', '1'], ['base_revision', '4'], ['character_rules_revision', '2'], ['context_complete', 'complete'],
		...Object.entries(inputs).filter(([key]) => key !== 'character_revision').map(([key, value]) => [key, value.value])
	];
	let body;
	vm.runInNewContext(fs.readFileSync(require.resolve('../assets/character.js'), 'utf8'), {
		document: { querySelectorAll(selector) { return selector.startsWith('.pspp-table [data-character-save-status]') ? [status] : []; } },
		window: { fetch() {} },
		FormData: class {
			get(name) { const field = fields.find(entry => entry[0] === name); return field ? field[1] : null; }
			[Symbol.iterator]() { return fields[Symbol.iterator](); }
		},
		Event: class { constructor(type) { this.type = type; } },
		async fetch(url, options) {
			body = JSON.parse(options.body);
			return { ok: true, json: async () => ({ revision: '2', snapshot: { name: 'Hero', values: {} },
				context: { note: 'note', overrides: { attribute: 7 }, resources: { energy: { mode: 'local', current: 6, maximum: 10 } } },
				active_name: 'Hero', pending: false, level: null, html: '<p>Updated</p>', status_html: null, message: 'Saved' }) };
		}
	});
	await listeners.submit({ preventDefault() {} });
	assert.equal(body.base_revision, '4');
	assert.equal(body.resources.energy.current, '6');
	assert.equal(body.overrides.attribute, '7');
	assert.equal(inputs.character_revision.value, '2');
	assert.equal(inputs.context_note.value, 'note');
	assert.equal(note.textContent, 'note');
	assert.equal(stats.innerHTML, '<p>Updated</p>');
}

(async function () { await run(); await checkContext(); }()).catch(error => { console.error(error); process.exitCode = 1; });
