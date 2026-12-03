'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class Element {
	constructor(tag) {
		this.tag = tag; this.children = []; this.events = {}; this.value = ''; this.disabled = false;
		this.dataset = {}; this.parent = null; this.textContent = ''; this.hidden = false;
	}
	setAttribute(key, value) { this[key] = value; }
	append(...children) { children.forEach((child) => { child.parent = this; this.children.push(child); }); }
	replaceChildren(...children) { this.children = []; this.append(...children); }
	addEventListener(type, handler) { (this.events[type] ||= []).push(handler); }
	dispatch(type, event = {}) {
		event.target ||= this;
		event.preventDefault ||= () => { event.defaultPrevented = true; };
		event.stopPropagation ||= () => { event.stopped = true; };
		(this.events[type] || []).forEach((handler) => handler(event));
		if (!event.stopped && this.parent) this.parent.dispatch(type, event);
	}
	querySelector(selector) {
		if (selector === '[data-program-app]') return this.app || null;
		for (const child of this.children) {
			if (child.tag === selector) return child;
			const match = child.querySelector(selector);
			if (match) return match;
		}
		return null;
	}
}

const all = (root) => [root, ...root.children.flatMap(all)];
const byText = (root, tag, text) => all(root).find((element) => element.tag === tag && element.textContent === text);
const byLabel = (root, label) => all(root).find((element) => element['aria-label'] === label);
const program = (name, description, steps = []) => ({ version: 2, name, description, steps });
const programs = {};
for (let index = 0; index < 1000; index++) {
	const steps = index % 2 ? [] : [{ type: 'global', enabled: index % 4 === 0, trigger: 'trigger-a', priority: 'protect' }];
	programs[`id${index}`] = program(`Makro ${String(index).padStart(4, '0')}`, `Probe ${index}`, steps);
}
const config = {
	program: program('Aktuelle Regel', 'Beschreibung'), programs, id: 'id1',
	index: { fields: {}, items: {}, npcs: {} }, triggers: { 'trigger-a': { name: 'Gegenstand benutzen' } },
	characters: {}, universe: 1, revision: 1, epoch: 'epoch', nonce: 'nonce', url: '/ajax'
};
const root = new Element('section');
root.dataset.programConfig = JSON.stringify(config);
root.app = new Element('div');
root.append(root.app);
const windowEvents = {};
const window = {
	location: { href: 'https://example.test/admin?pspp_program=id1#pspp-program-editor' },
	history: { replaceState() {} },
	addEventListener: (type, handler) => { windowEvents[type] = handler; }
};
class FormData {
	constructor() { this.values = {}; }
	append(key, value) { this.values[key] = value; }
}
let resolveSave;
const fetch = async (url, options) => {
	if (options.body.values.program_operation === 'save') {
		return new Promise((resolve) => { resolveSave = resolve; });
	}
	return { json: async () => ({ success: true, data: { token: 'preview', result: { program: config.program, value: 1, state: {}, trace: [] } } }) };
};
vm.runInNewContext(fs.readFileSync(require.resolve('../assets/program-editor.js'), 'utf8'), {
	document: { createElement: (tag) => new Element(tag), querySelectorAll: () => [root] },
	window, URL, FormData, fetch, structuredClone
});

(async () => {
	const search = byLabel(root, 'Makros suchen');
	const filter = byLabel(root, 'Makros nach Geltung filtern');
	const trigger = byLabel(root, 'Makros nach Auslöser filtern');
	const status = all(root).find((element) => element.role === 'status' && element.textContent.includes('Makros · Seite'));
	const list = all(root).find((element) => element.class === 'pspp-program-library-list');
	const next = byText(root, 'button', 'Weiter');
	assert.equal(status.textContent, '1000 Makros · Seite 1 von 100');
	assert.equal(list.children.length, 10);
	next.dispatch('click');
	assert.equal(status.textContent, '1000 Makros · Seite 2 von 100');
	assert.equal(list.children[0].children[0].textContent, 'Makro 0010');
	search.value = 'Probe 777'; search.dispatch('input');
	assert.equal(status.textContent, '1 Makro · Seite 1 von 1');
	assert.equal(list.children[0].children[0].textContent, 'Makro 0777');
	assert.equal(byText(list, 'a', 'Bearbeiten').href.includes('pspp_program=id777'), true);
	search.value = ''; search.dispatch('input');
	filter.value = 'active'; filter.dispatch('change');
	trigger.value = 'trigger-a'; trigger.dispatch('change');
	assert.equal(status.textContent, '250 Makros · Seite 1 von 25');
	trigger.value = 'missing'; trigger.dispatch('change');
	assert.equal(status.textContent, 'Keine passenden Makros gefunden.');
	const unchanged = {};
	windowEvents.beforeunload(unchanged);
	assert.equal(unchanged.defaultPrevented, undefined);

	byText(root, 'button', 'Verbindliche Vorschau vorbereiten').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	const execute = byText(root, 'button', 'Vorschau verbindlich übernehmen');
	assert.equal(execute.disabled, false);
	search.value = 'Probe 1'; search.dispatch('input');
	assert.equal(execute.disabled, false);
	trigger.value = ''; trigger.dispatch('change');
	filter.value = 'all'; filter.dispatch('change');
	search.value = 'Probe 777'; search.dispatch('input');
	byText(list, 'button', 'Als Baustein hinzufügen').dispatch('click');
	assert.equal(execute.disabled, true);
	const changed = { preventDefault() { this.defaultPrevented = true; } };
	windowEvents.beforeunload(changed);
	assert.equal(changed.defaultPrevented, true);

	byText(root, 'button', 'Makro speichern').dispatch('click');
	const title = all(root).find((element) => element.tag === 'input' && element.value === 'Aktuelle Regel');
	title.value = 'Noch nicht gespeichert'; title.dispatch('input');
	resolveSave({ json: async () => ({ success: true, data: { id: 'id1', revision: 2 } }) });
	await new Promise((resolve) => setImmediate(resolve));
	search.value = 'Aktuelle Regel'; search.dispatch('input');
	assert.equal(list.children[0].children[0].textContent, 'Aktuelle Regel');
	assert.equal(byText(list, 'span', 'Wird bearbeitet').textContent, 'Wird bearbeitet');
	assert.equal(byText(list, 'button', 'Als Baustein hinzufügen'), undefined);
	assert.equal(title.value, 'Noch nicht gespeichert');
	assert.equal(byText(root, 'p', 'Makro gespeichert; spätere Änderungen im Editor sind noch nicht gespeichert.').textContent.includes('noch nicht gespeichert'), true);
	console.log('Makrobibliothek: OK');
})().catch((error) => { console.error(error); process.exitCode = 1; });
