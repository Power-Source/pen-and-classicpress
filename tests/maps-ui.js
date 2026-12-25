'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

function node() {
	return {
		dataset: {}, events: {}, children: [], isConnected: true, classList: { toggle() {} },
		addEventListener(type, handler) { this.events[type] = handler; },
		setAttribute(name, value) { this[name] = value; },
		removeAttribute() {},
		replaceChildren(...children) {
			this.children.forEach(child => { child.isConnected = false; });
			this.children = children;
			children.forEach(child => { child.parent = this; });
		},
		append(...children) { children.forEach(child => { child.parent = this; }); this.children.push(...children); },
		replaceWith(child) { this.parent.children.splice(this.parent.children.indexOf(this), 1, child); child.parent = this.parent; },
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

async function tokenImages() {
	const imageScene = { ...scene, tokens: [
		{ ...scene.tokens[0], image_key: 'first' },
		{ ...scene.tokens[0], id: 'second', image_key: 'second' }
	] };
	const elements = {};
	Object.keys(selectors).forEach(selector => { elements[selector] = node(); });
	const map = {
		dataset: { mapState: JSON.stringify({ scene: imageScene, ping: null }), mapLabels: '{}', mapEndpoint: '/map' },
		querySelector(selector) { return elements[selector] || null; },
		querySelectorAll() { return []; }, closest() { return null; }, removeAttribute() {}, dispatchEvent() {}
	};
	const doc = {
		hidden: true, querySelectorAll(selector) { return selector === '[data-map]' ? [map] : []; },
		createElementNS(namespace, name) { const result = node(); result.tagName = name; return result; }
	};
	let resolveFirst;
	const requests = [];
	const fetch = async url => {
		requests.push(url);
		if (requests.length === 1) return { ok: false, status: 500, json: async () => ({ code: 'scope_busy' }) };
		if (requests.length === 2) await new Promise(resolve => { resolveFirst = resolve; });
		return { ok: true, json: async () => ({ image: 'data:image/png;base64,test' }) };
	};
	const testWindow = {
		location: { href: 'https://example.test/' }, setInterval() {}, clearInterval() {},
		setTimeout(callback, delay) { if (delay !== 20000) queueMicrotask(callback); }, clearTimeout() {}
	};
	vm.runInNewContext(fs.readFileSync('assets/maps.js', 'utf8'), { document: doc, window: testWindow, CustomEvent, console, fetch, AbortController, URL });
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests.length, 2, 'Only the first image may load while it is pending; a busy read must be retried.');
	const oldGroup = elements['[data-map-tokens]'].children[0];
	elements['[data-map-grid-toggle]'].events.click();
	const newGroup = elements['[data-map-tokens]'].children[0];
	resolveFirst();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests.length, 3, 'The next image must load after the first finishes.');
	assert.equal(oldGroup.children.some(child => child.tagName === 'image'), false, 'A stale render received an image.');
	assert.equal(newGroup.children.some(child => child.tagName === 'image'), true, 'The current marker did not receive its image.');
	assert.equal(elements['[data-map-tokens]'].children[1].children.some(child => child.tagName === 'image'), true);
	console.log('Serialized marker images, busy retry and stale render passed.');
}
tokenImages().catch(error => { console.error(error); process.exitCode = 1; });

async function unchangedPolls() {
	let current = { scene: { ...scene, tokens: [{ ...scene.tokens[0], image_key: 'retry-image' }] }, ping: null };
	const elements = {};
	Object.keys(selectors).forEach(selector => { elements[selector] = node(); });
	const map = {
		dataset: { mapState: JSON.stringify(current), mapLabels: JSON.stringify({ error: 'Fehler' }), mapEndpoint: '/map' },
		querySelector(selector) { return elements[selector] || null; },
		querySelectorAll() { return []; }, closest() { return null; }, removeAttribute() {}, dispatchEvent() {}
	};
	const doc = {
		hidden: true, querySelectorAll(selector) { return selector === '[data-map]' ? [map] : []; },
		createElementNS(namespace, name) { const result = node(); result.tagName = name; return result; }
	};
	let tick;
	let images = 0;
	let mapRequests = 0;
	let now = 0;
	let blockNext = false;
	let releaseSlow;
	const performance = { now: () => now };
	const testWindow = {
		location: { href: 'https://example.test/' }, setInterval(callback) { tick = callback; }, clearInterval() {},
		setTimeout() {}, clearTimeout() {}
	};
	const fetch = async url => {
		if (String(url).includes('/tokens/')) {
			images++;
			return images === 1
				? { ok: false, status: 500, json: async () => ({ message: 'Bildfehler' }) }
				: { ok: true, json: async () => ({ image: 'data:image/png;base64,test' }) };
		}
		mapRequests++;
		if (blockNext) {
			blockNext = false;
			await new Promise(resolve => { releaseSlow = resolve; });
		}
		return { ok: true, json: async () => JSON.parse(JSON.stringify(current)) };
	};
	vm.runInNewContext(fs.readFileSync('assets/maps.js', 'utf8'), { document: doc, window: testWindow, CustomEvent, console, fetch, AbortController, URL, performance });
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(images, 1, 'Initial marker image request was not made.');
	doc.hidden = false;
	await tick();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(images, 2, 'An unchanged poll must retry a failed marker image.');
	const retained = elements['[data-map-tokens]'].children[0];
	assert.equal(retained.children.some(child => child.tagName === 'image'), true);
	await tick();
	assert.equal(elements['[data-map-tokens]'].children[0], retained, 'An unchanged map poll replaced the existing marker.');
	current = { scene: { ...current.scene, tokens: [{ ...current.scene.tokens[0], name: 'Neue Wache' }] }, ping: null };
	await tick();
	assert.notEqual(elements['[data-map-tokens]'].children[0], retained, 'A changed map was not rendered.');
	assert.equal(elements['[data-map-tokens]'].children[0].children.at(-1).textContent, 'Neue Wache');
	blockNext = true;
	const slow = tick();
	now = 5000;
	releaseSlow();
	await slow;
	const afterSlow = mapRequests;
	await tick();
	now = 9999;
	await tick();
	assert.equal(mapRequests, afterSlow, 'Slow map reads must have a five-second pause before the next poll.');
	now = 10000;
	await tick();
	assert.equal(mapRequests, afterSlow + 1, 'Map polling must resume after the full pause.');
	blockNext = true;
	const fast = tick();
	now = 14999;
	releaseSlow();
	await fast;
	const afterFast = mapRequests;
	await tick();
	assert.equal(mapRequests, afterFast + 1, 'A map read shorter than five seconds must not add a polling pause.');
	console.log('Unchanged map polls retain the DOM and retry failed images.');
}
unchangedPolls().catch(error => { console.error(error); process.exitCode = 1; });

async function adventureImages() {
	const images = [{ dataset: { adventureImage: '/first' }, hidden: true }, { dataset: { adventureImage: '/second' }, hidden: true }];
	const feedback = { textContent: '' };
	const root = {
		isConnected: true, dataset: { imageNonce: 'nonce', imageView: 'overview', imageError: 'Bildfehler' },
		querySelectorAll() { return images; }, querySelector() { return feedback; }
	};
	const document = { querySelectorAll(selector) { return selector === '[data-adventure-images]' ? [root] : []; } };
	let observerCallback;
	const window = {
		setTimeout, clearTimeout,
		IntersectionObserver: class {
			constructor(callback) { observerCallback = callback; }
			observe() {}
			disconnect() {}
		}
	};
	const requests = [];
	const fetch = async (url, options) => {
		requests.push({ url, options });
		return url === '/first'
			? { ok: true, json: async () => ({ image: 'data:image/png;base64,AAAA' }) }
			: { ok: false, json: async () => ({ message: 'Bild nicht verfügbar' }) };
	};
	vm.runInNewContext(fs.readFileSync('assets/maps.js', 'utf8'), { document, window, fetch, AbortController, console });
	assert.equal(requests.length, 0, 'Adventure images loaded before the map became visible.');
	observerCallback([{ isIntersecting: true }]);
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests.length, 2);
	assert.equal(requests[0].options.headers['X-WP-Nonce'], 'nonce');
	assert.equal(requests[0].options.headers['X-PSPP-View'], 'overview');
	assert.equal(images[0].src, 'data:image/png;base64,AAAA');
	assert.equal(images[0].hidden, false);
	assert.equal(images[1].hidden, true);
	assert.equal(feedback.textContent, 'Bild nicht verfügbar');
	console.log('Adventure object images load lazily and report failures.');
}
adventureImages().catch(error => { console.error(error); process.exitCode = 1; });

async function revokedAdventureImage() {
	const image = { dataset: { adventureImage: '/portrait' }, hidden: true };
	const alreadyRevoked = { dataset: { adventureImage: '/revoked', adventurePortraitRevoked: 'true' }, hidden: true };
	const feedback = { textContent: '' };
	const root = {
		isConnected: true, dataset: { imageNonce: 'nonce', imageView: 'overview', imageError: 'Bildfehler' },
		querySelectorAll() { return [image, alreadyRevoked]; }, querySelector() { return feedback; }
	};
	const document = { querySelectorAll(selector) { return selector === '[data-adventure-images]' ? [root] : []; } };
	let release;
	let requests = 0;
	vm.runInNewContext(fs.readFileSync('assets/maps.js', 'utf8'), {
		document, window: { setTimeout, clearTimeout }, AbortController, console,
		fetch() { requests++; return new Promise(resolve => { release = resolve; }); }
	});
	image.dataset.adventurePortraitRevoked = 'true';
	release({ ok: true, json: async () => ({ image: 'data:image/png;base64,AAAA' }) });
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(image.hidden, true, 'A pending image must not reappear after portrait revocation.');
	assert.equal(image.src, undefined);
	assert.equal(requests, 1, 'An already revoked portrait must not cause another image request.');
}
revokedAdventureImage().catch(error => { console.error(error); process.exitCode = 1; });

async function revokedAdventureRetry() {
	const image = { dataset: { adventureImage: '/portrait' }, hidden: true };
	const feedback = { textContent: '' };
	const root = {
		isConnected: true, dataset: { imageNonce: 'nonce', imageView: 'overview', imageError: 'Bildfehler' },
		querySelectorAll() { return [image]; }, querySelector() { return feedback; }
	};
	const document = { querySelectorAll(selector) { return selector === '[data-adventure-images]' ? [root] : []; } };
	const timers = new Map();
	let timerId = 0, requests = 0;
	vm.runInNewContext(fs.readFileSync('assets/maps.js', 'utf8'), {
		document, AbortController, console,
		window: {
			setTimeout(callback) { timers.set(++timerId, callback); return timerId; },
			clearTimeout(id) { timers.delete(id); }
		},
		async fetch() { requests++; return { ok: false, json: async () => ({ code: 'scope_busy' }) }; }
	});
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests, 1);
	image.dataset.adventurePortraitRevoked = 'true';
	[...timers.values()][0]();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests, 1, 'A revoked portrait must not retry a busy response.');
	assert.equal(feedback.textContent, '');
}
revokedAdventureRetry().catch(error => { console.error(error); process.exitCode = 1; });
