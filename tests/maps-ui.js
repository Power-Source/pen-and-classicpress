'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

function node() {
	return {
		dataset: {}, events: {}, children: [], classList: { toggle() {} },
		addEventListener(type, handler) { this.events[type] = handler; },
		setAttribute(name, value) { this[name] = value; },
		removeAttribute() {},
		replaceChildren(...children) { this.children = children; },
		append(...children) { this.children.push(...children); },
		querySelectorAll() { return []; }
	};
}

const scene = {
	id: 1, publication: 1, asset_id: 0, width: 1000, height: 700, grid: 0,
	grid_visible: false, markers: [], can_mark: false, title: 'Szene', text: '',
	tokens: [
		{ id: 'visible', name: 'Wache', type: 'npc', entity_id: 42, visible: true, x: 1000, y: 2000, color: '#000000' },
		{ id: 'hidden', name: 'Verborgen', type: 'npc', entity_id: 43, visible: false, x: 1000, y: 2000, color: '#000000' }
	]
};
const selectors = {};
[
	'[data-map-svg]', '[data-map-image]', '[data-map-tokens]', '[data-map-pings]', '[data-map-markers]',
	'[data-map-feedback]', '[data-map-grid-toggle]', '[data-map-tools]', '.pspp-map-viewport',
	'.pspp-map-help', '[data-map-title]', '[data-map-text]', '[data-map-description]',
	'[data-map-grid]', '[data-map-selection]'
].forEach(selector => { selectors[selector] = node(); });
const svg = selectors['[data-map-svg]'];
svg.setPointerCapture = () => {};
svg.getScreenCTM = () => ({ a: 1 });
const events = [];
const root = {
	dataset: { mapState: JSON.stringify({ scene, ping: null }), mapLabels: JSON.stringify({ figure_target: 'Ziel:' }) },
	querySelector(selector) { return selectors[selector] || null; },
	querySelectorAll() { return []; },
	closest() { return null; },
	removeAttribute() {},
	dispatchEvent(event) {
		events.push(event);
		if (event.type === 'pspp:map-target') event.detail.accepted = true;
	}
};
const document = {
	hidden: true,
	querySelectorAll(selector) { return selector === '[data-map]' ? [root] : []; },
	createElementNS() { return node(); }
};
const window = { setInterval() {}, clearInterval() {}, setTimeout() {}, clearTimeout() {} };
class CustomEvent {
	constructor(type, options) { this.type = type; this.detail = options.detail; }
}
vm.runInNewContext(fs.readFileSync('assets/maps.js', 'utf8'), { document, window, CustomEvent, console });

function target(id) {
	return { closest(selector) { return selector === '[data-token-id]' ? { dataset: { tokenId: id, movable: 'false' } } : null; } };
}
svg.events.pointerdown({ button: 0, pointerId: 1, clientX: 0, clientY: 0, target: target('visible') });
assert.equal(events.filter(event => event.type === 'pspp:map-target').pop().detail.id, 42);
assert.equal(selectors['[data-map-feedback]'].textContent, 'Ziel: Wache');
svg.events.pointercancel({ pointerId: 1, type: 'pointercancel' });
svg.events.keydown({ key: 'Enter', target: target('visible'), preventDefault() {} });
assert.equal(events.filter(event => event.type === 'pspp:map-target').length, 2, 'NPC must also be selectable by keyboard.');
svg.events.keydown({ key: 'Enter', target: target('hidden'), preventDefault() {} });
assert.equal(events.filter(event => event.type === 'pspp:map-target').length, 2, 'Hidden figures must not be selectable as targets.');
console.log('Map target selection by pointer and keyboard passed.');

async function objectControls() {
	const rootId = 'c96387aa-d73b-40cb-99f6-2961bc873cd0';
	const item = { name: 'Kiste', kind: 'supply', properties: { Zustand: '7' }, slots: { inside: { label: 'Innen', kind: '*' } } };
	const objectScene = {
		id: 2, publication: 1, revision: 1, asset_id: 0, width: 1000, height: 700, grid: 0,
		grid_visible: false, markers: [], can_mark: true, title: 'Objektszene', text: '',
		placement_options: [{ id: 11, name: 'Schlüssel', type: 'object', kind: 'supply' }],
		tokens: [{ id: rootId, name: 'Kiste', type: 'object', visible: true, x: 1000, y: 2000, color: '#000000', can_move: true,
			object: { items: { [rootId]: { item } }, slots: {} } }]
	};
	const elements = {};
	Object.keys(selectors).forEach(selector => { elements[selector] = node(); });
	elements['[data-map-object-panel]'] = node();
	elements['[data-map-object-info]'] = node();
	const map = {
		dataset: { mapState: JSON.stringify({ scene: objectScene, ping: null }), mapLabels: JSON.stringify({
			object_contents: 'Inhalt', object_empty_slot: 'Leer', object_choose: 'Auswählen', object_add: 'Hinzufügen',
			object_save: 'Speichern', figure_saved: 'Gespeichert'
		}), mapEndpoint: '/map' },
		querySelector(selector) { return elements[selector] || null; },
		querySelectorAll() { return []; }, closest() { return null; }, removeAttribute() {}, dispatchEvent() {}
	};
	const doc = {
		hidden: true, querySelectorAll(selector) { return selector === '[data-map]' ? [map] : []; },
		createElement() { return node(); }, createElementNS() { return node(); }
	};
	const calls = [];
	const fetch = async (url, request) => {
		calls.push(JSON.parse(request.body));
		return { ok: true, json: async () => ({ scene: objectScene, ping: null }) };
	};
	vm.runInNewContext(fs.readFileSync('assets/maps.js', 'utf8'), { document: doc, window, CustomEvent, console, fetch, AbortController });
	elements['[data-map-svg]'].events.keydown({ key: 'Enter', target: target(rootId), preventDefault() {} });
	assert.equal(elements['[data-map-object-panel]'].hidden, false);
	const section = elements['[data-map-object-info]'].children[0];
	assert.equal(section.children[0].textContent, 'Kiste');
	const propertyForm = section.children[1];
	propertyForm.children[0].children[0].value = '3';
	propertyForm.events.submit({ preventDefault() {} });
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(calls[0].operation, 'object_property_set');
	assert.equal(calls[0].instance_id, rootId);
	assert.equal(calls[0].value, '3');
	const slotForm = section.children[2].children[1];
	slotForm.children[0].value = '11';
	slotForm.events.submit({ preventDefault() {} });
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(calls[1].operation, 'object_content_add');
	assert.equal(calls[1].slot, 'inside');
	assert.equal(calls[1].item_id, 11);
	console.log('Object property and content controls passed.');
}
objectControls().catch(error => { console.error(error); process.exitCode = 1; });
