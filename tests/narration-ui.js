'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

function node(tag = '') {
	return {
		tag, dataset: {}, children: [], events: {},
		append(...children) { this.children.push(...children); },
		replaceChildren(...children) { this.children = children; },
		addEventListener(type, handler) { this.events[type] = handler; },
		setAttribute() {}, removeAttribute() {}, contains() { return false; },
		querySelector(selector) {
			if (selector === '[data-narration-status]') return this.children.find(child => child.dataset.narrationStatus === '') || null;
			return null;
		}
	};
}

function choice(node) {
	if (node.tag === 'button' && node.events.click) return node;
	for (const child of node.children) {
		const found = choice(child);
		if (found) return found;
	}
	return null;
}

function state(text) {
	return { narration: { id: 1, text, open: true, member: true, is_gm: false,
		choices: [{ id: 'one', label: 'Weiter' }], reply: false, mine: null }, can_publish: false };
}

async function main() {
	const root = node();
	root.dataset = { narrationEndpoint: '/narration', narrationLabels: JSON.stringify({ title: 'Erzählung', error: 'Fehler' }) };
	const documentEvents = {};
	const document = {
		hidden: false, activeElement: null,
		querySelector(selector) { return selector === '[data-narration]' ? root : null; },
		createElement: node, addEventListener(type, handler) { documentEvents[type] = handler; }
	};
	let now = 0;
	const performance = { now: () => now };
	let tick;
	const requests = [];
	const fetch = (url, options) => new Promise((resolve, reject) => {
		requests.push({ options, resolve, reject });
		if (options.signal) options.signal.addEventListener('abort', () => reject(Object.assign(new Error('aborted'), { name: 'AbortError' })));
	});
	const timers = new Map();
	let timerId = 0;
	const window = {
		setInterval(callback) { tick = callback; },
		setTimeout(callback) {
			const id = ++timerId;
			timers.set(id, () => { timers.delete(id); callback(); });
			return id;
		},
		clearTimeout(id) { timers.delete(id); }
	};
	const flush = () => new Promise(resolve => setImmediate(resolve));
	const resolve = (request, data) => request.resolve({ ok: true, json: async () => data });
	vm.runInNewContext(fs.readFileSync('assets/narration.js', 'utf8'), { document, window, fetch, AbortController, console, performance });

	tick(); tick();
	assert.equal(requests.length, 1, 'An unfinished initial request must prevent overlapping polls.');
	resolve(requests[0], state('Anfang'));
	await flush();
	tick(); tick();
	assert.equal(requests.length, 2, 'Only one poll may be in flight.');
	choice(root).events.click();
	assert.equal(requests.length, 3, 'A player action must not wait for a slow read.');
	resolve(requests[2], state('Aktuell'));
	await flush();
	resolve(requests[1], state('Veraltet'));
	await flush();
	assert.equal(root.children[0].children[1].textContent, 'Aktuell', 'An old poll overwrote the action result.');
	document.hidden = true;
	tick();
	assert.equal(requests.length, 3, 'Hidden pages must not poll.');
	document.hidden = false;
	tick();
	requests[3].reject(new Error('Netzwerkfehler'));
	await flush();
	assert.equal(root.querySelector('[data-narration-status]').textContent, 'Netzwerkfehler', 'Polling errors must be visible.');
	tick();
	assert.equal(requests.length, 5, 'A failed poll must not block later refreshes.');
	resolve(requests[4], state('Aktuell'));
	await flush();
	assert.equal(root.querySelector('[data-narration-status]').textContent, '', 'A successful unchanged refresh must clear its previous error.');
	tick();
	assert.equal(timers.size, 1, 'A read must have a bounded timeout.');
	[...timers.values()][0]();
	await flush();
	assert.equal(root.querySelector('[data-narration-status]').textContent, 'Fehler', 'A timed-out read must report an error.');
	tick();
	assert.equal(requests.length, 7, 'A timed-out read must not block later refreshes.');
	resolve(requests[6], state('Aktuell'));
	await flush();

	tick();
	for (let attempt = 0; attempt < 4; attempt++) {
		requests[7 + attempt].resolve({ ok: false, json: async () => ({ code: 'scope_busy', message: 'Tisch ist belegt' }) });
		await flush();
		if (attempt < 3) {
			[...timers.values()].at(-1)();
			await flush();
		}
	}
	assert.equal(requests.length, 11, 'A locked read may retry only three times.');
	assert.equal(root.querySelector('[data-narration-status]').textContent, 'Tisch ist belegt', 'An exhausted lock error must be visible.');

	tick();
	requests[11].resolve({ ok: false, json: async () => ({ code: 'scope_busy', message: 'Tisch ist belegt' }) });
	await flush();
	[...timers.values()].at(-1)();
	await flush();
	resolve(requests[12], state('Wieder erreichbar'));
	await flush();
	assert.equal(root.children[0].children[1].textContent, 'Wieder erreichbar', 'A read should recover after a transient lock.');

	tick();
	requests[13].resolve({ ok: false, json: async () => ({ code: 'scope_busy', message: 'Tisch ist belegt' }) });
	await flush();
	choice(root).events.click();
	assert.equal(requests[14].options.method, 'POST');
	requests[14].resolve({ ok: false, json: async () => ({ code: 'scope_busy', message: 'Aktion gesperrt' }) });
	await flush();
	[...timers.values()].at(-1)();
	await flush();
	assert.equal(requests.length, 15, 'A failed action must not retry, and its older read must not restart.');
	assert.equal(root.querySelector('[data-narration-status]').textContent, 'Aktion gesperrt', 'Action errors must remain visible.');

	tick();
	now = 5000;
	resolve(requests[15], state('Langsamer Abruf'));
	await flush();
	tick();
	now = 9999;
	tick();
	assert.equal(requests.length, 16, 'Slow reads must have a five-second pause before the next scheduled poll.');
	choice(root).events.click();
	assert.equal(requests.length, 17, 'A player action must not be delayed by the polling pause.');
	resolve(requests[16], state('Spielaktion'));
	await flush();
	documentEvents.visibilitychange();
	assert.equal(requests.length, 18, 'Returning to the table must refresh without waiting for the polling pause.');
	resolve(requests[17], state('Zurück am Tisch'));
	await flush();
	tick();
	assert.equal(requests.length, 19, 'A fast manual refresh must restore normal polling.');
	resolve(requests[18], state('Zurück am Tisch'));
	await flush();

	tick();
	now = 14999;
	resolve(requests[19], state('Noch einmal langsam'));
	await flush();
	now = 19999;
	tick();
	assert.equal(requests.length, 21, 'Scheduled polling must resume after the full pause.');
	resolve(requests[20], state('Wieder aktuell'));
	await flush();

	tick();
	now = 24998;
	resolve(requests[21], state('Knapp unter fünf Sekunden'));
	await flush();
	tick();
	assert.equal(requests.length, 23, 'A read shorter than five seconds must not add a polling pause.');
	now = 29998;
	requests[22].reject(new Error('Langsamer Netzwerkfehler'));
	await flush();
	tick();
	assert.equal(requests.length, 23, 'A slow failed read must also pause scheduled polls.');
	assert.equal(root.querySelector('[data-narration-status]').textContent, 'Langsamer Netzwerkfehler');
	console.log('Narration polls recover from temporary locks without retrying actions or overwriting newer results.');
}

main().catch(error => { console.error(error); process.exitCode = 1; });
