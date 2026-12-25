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
	const document = {
		hidden: false, activeElement: null,
		querySelector(selector) { return selector === '[data-narration]' ? root : null; },
		createElement: node, addEventListener() {}
	};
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
		setTimeout(callback) { timers.set(++timerId, callback); return timerId; },
		clearTimeout(id) { timers.delete(id); }
	};
	const flush = () => new Promise(resolve => setImmediate(resolve));
	const resolve = (request, data) => request.resolve({ ok: true, json: async () => data });
	vm.runInNewContext(fs.readFileSync('assets/narration.js', 'utf8'), { document, window, fetch, AbortController, console });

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
	console.log('Narration polls do not overlap or overwrite newer actions.');
}

main().catch(error => { console.error(error); process.exitCode = 1; });
