'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const handlers = {};
const submit = { disabled: false };
const progress = {
	dataset: { message: 'Würfelt …' }, textContent: '', attributes: {},
	setAttribute(name, value) { this.attributes[name] = value; }
};
const character = { value: '', addEventListener() {} };
const attribute = { value: '', dataset: {}, addEventListener() {}, setCustomValidity() {} };
const expression = { value: '1W6' };
const form = {
	attributes: {},
	addEventListener(name, callback) { handlers[name] = callback; },
	setAttribute(name, value) { this.attributes[name] = value; },
	getAttribute(name) { return this.attributes[name]; },
	removeAttribute(name) { delete this.attributes[name]; },
	querySelector(selector) {
		return {
			'[data-dice-expression]': expression, '[name="roll[character]"]': character,
			'[name="roll[attribute]"]': attribute, '[type="submit"]': submit,
			'[data-roll-progress]': progress
		}[selector];
	}
};
const result = {
	innerHTML: 'old result',
	replaceChildren() { this.innerHTML = ''; },
	querySelector() { return null; }
};
const quick = { hidden: true, querySelector() { return {}; }, querySelectorAll() { return []; } };
const table = {
	dataset: { tableNonce: 'nonce', tableEpoch: 'epoch', tablePlayerView: '1' },
	dispatchEvent(event) { this.event = event.type; }
};
const controller = {
	dataset: { diceUrl: '/rolls', diceNetworkError: 'Prüfe den Verlauf, bevor du erneut würfelst.' },
	closest() { return table; },
	querySelector(selector) { return { form, '[data-dice-quick]': quick, '[data-roll-result]': result }[selector] || null; }
};
let response;
let request;
const fetch = async (url, options) => {
	request = { url, options };
	if (response instanceof Error) throw response;
	return response;
};
class FormData {
	constructor() {
		this.fields = [
			['roll_rules_revision', '3'], ['roll[expression]', '1W6'],
			['roll[visibility]', 'group'], ['roll[character]', ''],
			['roll[attribute]', ''], ['roll[label]', 'Probe']
		];
	}
	[Symbol.iterator]() { return this.fields[Symbol.iterator](); }
	get(key) { return this.fields.find(entry => entry[0] === key)?.[1]; }
}
class Event { constructor(type) { this.type = type; } }
vm.runInNewContext(fs.readFileSync(require.resolve('../assets/dice.js'), 'utf8'), {
	document: { querySelectorAll() { return [controller]; }, addEventListener() {} },
	window: { fetch, matchMedia() { return { matches: true }; }, addEventListener() {} },
	FormData, Event, fetch
});

(async () => {
	response = { ok: true, async json() { return { html: '<output>5</output>', message: 'Gespeichert' }; } };
	let prevented = false;
	await handlers.submit({ preventDefault() { prevented = true; } });
	assert.equal(prevented, true);
	assert.equal(result.innerHTML, '<output>5</output>');
	assert.equal(progress.textContent, 'Gespeichert');
	assert.equal(table.event, 'pspp:table-refresh');
	assert.equal(request.options.headers['X-WP-Nonce'], 'nonce');
	assert.deepEqual(JSON.parse(request.options.body), {
		scope_epoch: 'epoch', rules_revision: '3', player_view: true,
		roll: { expression: '1W6', visibility: 'group', character: '', attribute: '', label: 'Probe' }
	});
	response = new Error('network');
	await handlers.submit({ preventDefault() {} });
	assert.equal(result.innerHTML, '');
	assert.match(progress.textContent, /Prüfe den Verlauf/);
	assert.equal(progress.attributes.role, 'alert');
	assert.equal(submit.disabled, false);
	console.log('Inline dice preserves the engine request and reports uncertain network outcomes.');
})().catch(error => { console.error(error); process.exitCode = 1; });
