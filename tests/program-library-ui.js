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
	index: { fields: {}, items: {
		12: { entry_tag: '11111111-1111-4111-8111-111111111111', name: 'Elixier', properties: {}, tags: [] },
		13: { entry_tag: null, name: 'Alter Gegenstand', properties: {}, tags: [] }
	}, npcs: {} }, triggers: { 'trigger-a': { name: 'Gegenstand benutzen' } },
	characters: {}, universe: 1, revision: 1, epoch: 'epoch', nonce: 'nonce', url: '/ajax',
	restUrl: '/rest/program-execution', restNonce: 'rest-nonce'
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
let previewError = false;
let savedProgram;
const restRequests = [];
const fetch = async (url, options) => {
	if (url === config.restUrl) {
		const body = JSON.parse(options.body);
		restRequests.push({ body, options });
		if (previewError) return { ok: false, json: async () => ({ message: 'Baustein root/2 ist blockiert.', data: { path: 'root/2' } }) };
		if (body.operation === 'execute') return { ok: true, json: async () => ({ executed: true }) };
		return { ok: true, json: async () => ({ token: 'preview', result: {
			program: config.program, value: 1, state: {}, trace: [{ path: 'root/1', type: 'value', value: 1 }]
		} }) };
	}
	if (options.body.values.program_operation === 'save') {
		savedProgram = JSON.parse(options.body.values.program);
		return new Promise((resolve) => { resolveSave = resolve; });
	}
	if (previewError) return { json: async () => ({ success: false, data: { message: 'Baustein root/2 ist blockiert.', path: 'root/2' } }) };
	return { json: async () => ({ success: true, data: { token: 'preview', result: {
		program: config.program, value: 1, state: {}, trace: [{ path: 'root/1', type: 'value', value: 1 }]
	} } }) };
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
	assert.ok(byText(root, 'p', '1 Gegenstandsvorlage und 0 Bestiariumsvorlagen haben noch kein Eintrags-Tag. Speichere die betreffenden Vorlagen erneut, damit sie auswählbar werden.'));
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
	assert.equal(restRequests[0].body.operation, 'prepare');
	assert.equal(restRequests[0].options.headers['X-WP-Nonce'], 'rest-nonce');
	assert.equal(restRequests[0].body.result_type, 'any');
	assert.deepEqual(restRequests[0].body.participants, { actor: 0, target: 0 });
	assert.equal(byText(root, 'li', 'Ablauf → Baustein 1 · Wert oder Quelle · 1').textContent.includes('Baustein 1'), true);
	search.value = 'Probe 1'; search.dispatch('input');
	assert.equal(execute.disabled, false);
	execute.dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(restRequests[1].body.operation, 'execute');
	assert.equal(restRequests[1].body.token, 'preview');
	assert.ok(byText(root, 'p', 'Die Vorschau wurde verbindlich übernommen und protokolliert.'));
	const resultType = all(root).find((element) => element.tag === 'label' && element.textContent === 'Erwartetes Endergebnis der verbindlichen Vorschau ').querySelector('select');
	resultType.value = 'number'; resultType.dispatch('change');
	byText(root, 'button', 'Verbindliche Vorschau vorbereiten').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(restRequests[2].body.result_type, 'number');
	resultType.value = 'text'; resultType.dispatch('change');
	assert.equal(execute.disabled, true);
	previewError = true;
	byText(root, 'button', 'Verbindliche Vorschau vorbereiten').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(execute.disabled, true);
	assert.ok(byText(root, 'p', 'Ablauf → Baustein 2 ist blockiert.'));
	trigger.value = ''; trigger.dispatch('change');
	filter.value = 'all'; filter.dispatch('change');
	search.value = 'Probe 777'; search.dispatch('input');
	byText(list, 'button', 'Als Baustein hinzufügen').dispatch('click');
	assert.equal(execute.disabled, true);
	const changed = { preventDefault() { this.defaultPrevented = true; } };
	windowEvents.beforeunload(changed);
	assert.equal(changed.defaultPrevented, true);

	byText(root, 'button', 'Wenn / sonst').dispatch('click');
	let condition = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '2. Wenn / sonst'));
	let kind = condition.children.find((element) => element.tag === 'label' && element.textContent === 'Quelle ').querySelector('select');
	kind.value = 'string'; kind.dispatch('change');
	condition = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '2. Wenn / sonst'));
	const tagChoice = condition.children.find((element) => element.tag === 'label' && element.textContent === 'Oder Eintrag ').querySelector('select');
	assert.equal(tagChoice.children[1].textContent, 'Gegenstand · Elixier');
	tagChoice.value = '11111111-1111-4111-8111-111111111111'; tagChoice.dispatch('change');
	byText(root, 'button', 'Variable speichern').dispatch('click');
	let variable = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '3. Variable speichern'));
	let name = variable.children.find((element) => element.tag === 'label' && element.textContent === 'Variablenname ').querySelector('input');
	name.value = 'Bonus'; name.dispatch('input');
	byText(root, 'button', 'Wert oder Quelle').dispatch('click');
	let value = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '4. Wert oder Quelle'));
	const valueKind = value.children.find((element) => element.tag === 'label' && element.textContent === 'Quelle ').querySelector('select');
	valueKind.value = 'variable'; valueKind.dispatch('change');
	value = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '4. Wert oder Quelle'));
	name = value.children.find((element) => element.tag === 'label' && element.textContent === 'Variablenname ').querySelector('input');
	name.value = 'Bonus'; name.dispatch('input');
	byText(root, 'button', 'Makro speichern').dispatch('click');
	assert.equal(savedProgram.steps[1].operand.value, '11111111-1111-4111-8111-111111111111');
	assert.equal(savedProgram.steps[2].name, 'Bonus');
	assert.equal(savedProgram.steps[3].operand.type, 'variable');
	assert.equal(savedProgram.steps[3].operand.value, 'Bonus');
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
