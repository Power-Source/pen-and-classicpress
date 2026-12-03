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
	index: { dice: ['6', '20'], dice_mechanics: ['sum'], fields: {}, items: {
		12: { entry_tag: '11111111-1111-4111-8111-111111111111', name: 'Elixier', properties: {}, tags: ['Heilung'], categories: ['Tränke'] },
		13: { entry_tag: null, name: 'Alter Gegenstand', properties: {}, tags: [] }
	}, npcs: {
		20: { entry_tag: '22222222-2222-4222-8222-222222222222', name: 'Wolf', properties: [{ label: 'Rolle', value: 'Jäger' }],
			values: [{ label: 'Mut', value: 12 }], level: 3, tags: ['Wald'], categories: ['Tiere'] }
	}, gallery_tags: ['Heilung'], chapter_tags: ['123'], categories: { item: ['Waffen'], npc: ['Tiere'] }, event_tags: { item_use: ['Aktion'] } },
	triggers: { 'trigger-a': { name: 'Gegenstand benutzen' } },
	characters: {}, universe: 1, revision: 1, epoch: 'epoch', nonce: 'nonce', url: '/ajax',
	restUrl: '/rest/program-execution', ruleUrl: '/rest/rule-containers', restNonce: 'rest-nonce',
	ruleContainers: { existing: { version: 1, name: 'Alter Container', description: 'Bestehende Daten', macros: ['id2'], result_type: 'any' } }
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
const ruleRequests = [];
const fetch = async (url, options) => {
	if (url === '/player-preview') {
		restRequests.push({ body: JSON.parse(options.body), options, url });
		return { ok: true, json: async () => ({ program: config.program, value: true, trace: [], state: {} }) };
	}
	if (url === config.ruleUrl) {
		const body = JSON.parse(options.body); ruleRequests.push(body);
		if (body.operation === 'save') return { ok: true, json: async () => ({ id: 'rule1', revision: 2 }) };
		return { ok: true, json: async () => ({ value: 15, trace: [{ path: 'root/1/macro/1', type: 'value', value: 15 }] }) };
	}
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
	window, URL, FormData, fetch, structuredClone, TextEncoder
});

(async () => {
	const search = byLabel(root, 'Physikregeln suchen');
	const filter = byLabel(root, 'Physikregeln nach Geltung filtern');
	const trigger = byLabel(root, 'Physikregeln nach Auslöser filtern');
	const status = all(root).find((element) => element.role === 'status' && element.textContent.includes('Physikregeln · Seite'));
	const list = all(root).find((element) => element.class === 'pspp-program-library-list');
	const next = byText(root, 'button', 'Weiter');
	assert.ok(byText(root, 'p', '1 Gegenstandsvorlage und 0 Bestiariumsvorlagen haben noch kein Eintrags-Tag. Speichere die betreffenden Vorlagen erneut, damit sie auswählbar werden.'));
	assert.ok(byText(root, 'summary', 'Bisherige Regelcontainer verwalten'));
	assert.equal(status.textContent, '1000 Physikregeln · Seite 1 von 100');
	assert.equal(list.children.length, 10);
	next.dispatch('click');
	assert.equal(status.textContent, '1000 Physikregeln · Seite 2 von 100');
	assert.equal(list.children[0].children[0].textContent, 'Makro 0010');
	search.value = 'Probe 777'; search.dispatch('input');
	assert.equal(status.textContent, '1 Physikregel · Seite 1 von 1');
	assert.equal(list.children[0].children[0].textContent, 'Makro 0777');
	assert.equal(byText(list, 'a', 'Bearbeiten').href.includes('pspp_program=id777'), true);
	assert.ok(byText(list, 'small', 'Kennung: id777'));
	search.value = 'id777'; search.dispatch('input');
	assert.equal(status.textContent, '1 Physikregel · Seite 1 von 1');
	assert.equal(list.children[0].children[0].textContent, 'Makro 0777');
	search.value = ''; search.dispatch('input');
	filter.value = 'active'; filter.dispatch('change');
	trigger.value = 'trigger-a'; trigger.dispatch('change');
	assert.equal(status.textContent, '250 Physikregeln · Seite 1 von 25');
	trigger.value = 'missing'; trigger.dispatch('change');
	assert.equal(status.textContent, 'Keine passenden Physikregeln gefunden.');
	const unchanged = {};
	windowEvents.beforeunload(unchanged);
	assert.equal(unchanged.defaultPrevented, undefined);

	const ruleName = byLabel(root, 'Name der Regel');
	const ruleDescription = byLabel(root, 'Beschreibung der Regel');
	const ruleMacro = byLabel(root, 'Physikregel für den Container auswählen');
	byLabel(root, 'Regel auswählen').value = 'existing'; byLabel(root, 'Regel auswählen').dispatch('change');
	assert.equal(ruleName.value, 'Alter Container');
	assert.equal(ruleDescription.value, 'Bestehende Daten');
	byLabel(root, 'Regel auswählen').value = ''; byLabel(root, 'Regel auswählen').dispatch('change');
	ruleName.value = 'Kosten'; ruleName.dispatch('input');
	ruleDescription.value = 'Berechnet Kosten.'; ruleDescription.dispatch('input');
	ruleMacro.value = 'id2'; byText(root, 'button', 'Physikregel zum Container hinzufügen').dispatch('click');
	ruleMacro.value = 'id3'; byText(root, 'button', 'Physikregel zum Container hinzufügen').dispatch('click');
	const ruleSteps = byLabel(root, 'Physikregeln des Containers');
	const transfer = { setData() {} };
	ruleSteps.children[0].dispatch('dragstart', { dataTransfer: transfer });
	ruleSteps.dispatch('drop', { dataTransfer: transfer });
	assert.equal(ruleSteps.children[0].children[0].textContent, 'Makro 0003');
	trigger.value = ''; trigger.dispatch('change'); filter.value = 'all'; filter.dispatch('change');
	search.value = 'Probe 4'; search.dispatch('input');
	byText(list.children[0], 'button', 'Als Baustein hinzufügen').dispatch('dragstart', { dataTransfer: transfer });
	ruleSteps.children[0].dispatch('drop', { dataTransfer: transfer });
	assert.equal(ruleSteps.children[0].children[0].textContent, 'Makro 0004');
	byText(ruleSteps.children[0], 'button', 'Entfernen').dispatch('click');
	byLabel(root, 'Ergebnistyp der Regel').value = 'number';
	byLabel(root, 'Ergebnistyp der Regel').dispatch('change');
	byText(root, 'button', 'Regel mit Testwerten prüfen').dispatch('click');
	assert.ok(byText(root, 'p', 'Speichere die Regel vor der Vorschau.'));
	byText(root, 'button', 'Container speichern').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(ruleRequests[0].operation, 'save');
	assert.deepEqual(ruleRequests[0].container.macros, ['id3', 'id2']);
	assert.equal(ruleRequests[0].container.result_type, 'number');
	byText(root, 'button', 'Regel mit Testwerten prüfen').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(ruleRequests[1].rule_id, 'rule1');
	assert.ok(byText(root, 'p', 'Endergebnis: 15'));
	ruleName.value = 'Geändert'; ruleName.dispatch('input');
	byLabel(root, 'Regel auswählen').value = ''; byLabel(root, 'Regel auswählen').dispatch('change');
	assert.ok(byText(root, 'p', 'Speichere oder verwirf zuerst die Änderungen an der Regel.'));
	byText(root, 'button', 'Änderungen an der Regel verwerfen').dispatch('click');
	assert.equal(ruleName.value, 'Kosten');
	const afterLegacyEdit = {};
	windowEvents.beforeunload(afterLegacyEdit);
	assert.equal(afterLegacyEdit.defaultPrevented, undefined);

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
	assert.equal(condition.tag, 'details');
	assert.equal(condition.open, false);
	condition.open = true; condition.dispatch('toggle');
	let kind = condition.children.find((element) => element.tag === 'label' && element.textContent === 'Quelle ').querySelector('select');
	kind.value = 'string'; kind.dispatch('change');
	condition = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '2. Wenn / sonst'));
	assert.equal(condition.open, true);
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
	byText(root, 'button', 'Physikregel speichern').dispatch('click');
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
	assert.equal(byText(root, 'p', 'Physikregel gespeichert; spätere Änderungen im Editor sind noch nicht gespeichert.').textContent.includes('noch nicht gespeichert'), true);

	const bestiary = byText(root, 'button', 'Bestiarium');
	bestiary.dispatch('click');
	assert.equal(bestiary['aria-selected'], 'true');
	const bestiaryPanel = all(root).find((element) => element.id === bestiary['aria-controls']);
	assert.equal(bestiaryPanel.hidden, false);
	assert.ok(byText(bestiaryPanel, 'summary', 'Tiere'));
	assert.ok(byText(bestiaryPanel, 'button', 'Tag „Wald“ als Wert'));
	assert.ok(byText(bestiaryPanel, 'p', 'Stufe: 3'));
	assert.ok(byText(bestiaryPanel, 'p', 'Mut: 12'));
	assert.ok(byText(bestiaryPanel, 'button', 'Eigenschaft „Rolle“ als Quelle'));
	byText(bestiaryPanel, 'button', 'Stufe als Quelle').dispatch('click');
	byText(bestiaryPanel, 'button', 'Eintrag „Wolf“ im Ereignis prüfen').dispatch('click');
	byText(bestiaryPanel, 'button', 'Kategorie „Tiere“ im Ereignis prüfen').dispatch('click');
	const itemTab = byText(root, 'button', 'Gegenstände'); itemTab.dispatch('click');
	const itemPanel = all(root).find((element) => element.id === itemTab['aria-controls']);
	assert.ok(byText(itemPanel, 'summary', 'Tränke'));
	const itemSearch = byLabel(root, 'Gegenstände suchen');
	itemSearch.value = 'Elixier'; itemSearch.dispatch('input');
	assert.equal(byText(itemPanel, 'strong', 'Alter Gegenstand'), undefined);
	byText(itemPanel, 'button', 'Eintrags-Tag von „Elixier“ als Wert').dispatch('click');
	const tagsTab = byText(root, 'button', 'Tags'); tagsTab.dispatch('click');
	const tagsPanel = all(root).find((element) => element.id === tagsTab['aria-controls']);
	assert.ok(byText(tagsPanel, 'button', '„123“ als Wert'));
	assert.ok(byText(tagsPanel, 'button', '„Kategorie · Waffen“ als Wert'));
	assert.ok(byText(tagsPanel, 'button', '„Eintrag · Wolf“ als Wert'));
	byLabel(root, 'Eigenes Tag').value = 'Mondnacht';
	byText(tagsPanel, 'button', 'Eigenes Tag im Ereignis prüfen').dispatch('click');
	byText(root, 'button', 'Berechnungen').dispatch('click');
	byText(root, 'button', 'Rechnen').dispatch('click');
	byText(root, 'button', 'Physikregel speichern').dispatch('click');
	assert.ok(savedProgram.steps.some((step) => step.type === 'value' && step.operand.value === 'npc:22222222-2222-4222-8222-222222222222:level'));
	assert.deepEqual(savedProgram.steps.slice(-6).map((step) => step.type), ['event', 'condition', 'event', 'value', 'event', 'math']);
	assert.equal(savedProgram.steps.at(-5).operand.value, '22222222-2222-4222-8222-222222222222');
	assert.equal(savedProgram.steps.at(-4).key, 'Tiere');
	assert.equal(savedProgram.steps.at(-2).key, 'Mondnacht');
	resolveSave({ json: async () => ({ success: true, data: { id: 'id1', revision: 3 } }) });
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(byText(root, 'button', 'Währung'), undefined);
	const currencyConfig = structuredClone(config);
	currencyConfig.ruleContainers = {};
	currencyConfig.playerRounds = { 7: { name: 'Eigene Runde', epoch: 'round-epoch', url: '/player-preview' } };
	currencyConfig.index.currency = { id: '33333333-3333-4333-8333-333333333333', name: 'Taler', symbol: 'T' };
	currencyConfig.index.fields = { xp: { id: '55555555-5555-4555-8555-555555555555', label: 'EP', type: 'number' } };
	currencyConfig.index.progression = { experience_field: currencyConfig.index.fields.xp.id, level_field: 'level' };
	currencyConfig.index.player_slots = { kopf: { label: 'Kopf' } };
	currencyConfig.index.npcs[21] = { entry_tag: null, name: 'Alte Wache', tags: ['avatar'], categories: [],
		properties: [], values: [{ label: 'Mut', value: 4 }], level: 2 };
	currencyConfig.index.npcs[22] = { entry_tag: '44444444-4444-4444-8444-444444444444', name: 'Lange Eigenschaften', tags: [], categories: [],
		properties: [{ label: 'Grenze', value: 'ä'.repeat(100) }, { label: 'Überlang', value: 'ä'.repeat(101) },
			{ label: 'ä'.repeat(75), value: 'OK' }, { label: 'ä'.repeat(76), value: 'OK' }], values: [], level: null };
	const currencyRoot = new Element('section');
	currencyRoot.dataset.programConfig = JSON.stringify(currencyConfig);
	currencyRoot.app = new Element('div'); currencyRoot.append(currencyRoot.app);
	vm.runInNewContext(fs.readFileSync(require.resolve('../assets/program-editor.js'), 'utf8'), {
		document: { createElement: (tag) => new Element(tag), querySelectorAll: () => [currencyRoot] },
		window, URL, FormData, fetch, structuredClone, TextEncoder
	});
	assert.equal(byText(currencyRoot, 'summary', 'Bisherige Regelcontainer verwalten'), undefined);
	assert.ok(all(currencyRoot).find((element) => element.tag === 'label' && element.textContent === 'Name der Physikregel '));
	const playerPanel = all(currencyRoot).find((element) => element.role === 'tabpanel' && element.id.endsWith('-player'));
	assert.ok(byText(playerPanel, 'button', 'EP · Erfahrung'));
	assert.ok(byText(playerPanel, 'button', 'Slot „Kopf“ belegt'));
	assert.ok(byText(playerPanel, 'button', 'Inventar enthält Tag „Heilung“'));
	const legacyNpcRow = all(currencyRoot).find((element) => element.tag === 'div' && element.children.some((child) => child.tag === 'strong' && child.textContent === 'Alte Wache'));
	assert.ok(byText(legacyNpcRow, 'button', 'Tag „avatar“ als Wert'));
	assert.ok(byText(legacyNpcRow, 'p', 'Mut: 4'));
	assert.ok(byText(legacyNpcRow, 'p', 'Eintrags-Tag fehlt: Vorlage erneut speichern.'));
	assert.equal(byText(legacyNpcRow, 'button', 'Stufe als Quelle'), undefined);
	const longNpcRow = all(currencyRoot).find((element) => element.tag === 'div' && element.children.some((child) => child.tag === 'strong' && child.textContent === 'Lange Eigenschaften'));
	assert.ok(byText(longNpcRow, 'button', 'Eigenschaft „Grenze“ als Quelle'));
	assert.ok(byText(longNpcRow, 'p', 'Eigenschaft „Überlang“ kann nicht als Quelle verwendet werden: Der Eigenschaftswert ist länger als 200 Bytes.'));
	assert.ok(byText(longNpcRow, 'button', `Eigenschaft „${'ä'.repeat(75)}“ als Quelle`));
	assert.ok(byText(longNpcRow, 'p', `Eigenschaft „${'ä'.repeat(76)}“ kann nicht als Quelle verwendet werden: Die Quellenkennung ist länger als 200 Bytes.`));
	const currencyTab = byText(currencyRoot, 'button', 'Währung'); assert.ok(currencyTab);
	currencyTab.dispatch('click');
	const currencyPanel = all(currencyRoot).find((element) => element.id === currencyTab['aria-controls']);
	byText(currencyPanel, 'button', 'Währungskennung als Wert').dispatch('click');
	assert.ok(all(currencyRoot).some((element) => element.tag === 'input' && element.value === currencyConfig.index.currency.id));
	byText(currencyPanel, 'button', 'Währungsname als Wert').dispatch('click');
	byText(currencyPanel, 'button', 'Währungssymbol als Wert').dispatch('click');
	assert.ok(all(currencyRoot).some((element) => element.tag === 'input' && element.value === 'Taler'));
	assert.ok(all(currencyRoot).some((element) => element.tag === 'input' && element.value === 'T'));
	assert.ok(byText(currencyRoot, 'button', '„Währung · Taler“ als Wert'));
	byText(currencyRoot, 'button', 'Wenn / sonst').dispatch('click');
	let outerCondition = all(currencyRoot).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '4. Wenn / sonst'));
	outerCondition.open = true; outerCondition.dispatch('toggle');
	const branch = outerCondition.children.find((element) => element.class === 'pspp-program-list' && byText(element, 'strong', 'Wenn erfüllt'));
	const firstValue = all(currencyRoot).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '1. Wert oder Quelle'));
	firstValue.dispatch('dragstart', { dataTransfer: transfer }); branch.dispatch('drop', { dataTransfer: transfer });
	outerCondition = all(currencyRoot).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '3. Wenn / sonst'));
	assert.equal(outerCondition.open, true);
	assert.ok(byText(outerCondition, 'strong', '1. Wert oder Quelle'));
	outerCondition.dispatch('dragstart', { dataTransfer: transfer });
	outerCondition.children.find((element) => element.class === 'pspp-program-list' && byText(element, 'strong', 'Wenn erfüllt')).dispatch('drop', { dataTransfer: transfer });
	assert.ok(all(currencyRoot).includes(outerCondition));
	byText(currencyRoot, 'button', 'Kennung als Wert').dispatch('click');
	assert.ok(all(currencyRoot).some((element) => element.tag === 'input' && element.value === 'id0'));
	byText(playerPanel, 'button', 'EP · Erfahrung').dispatch('click');
	assert.ok(all(currencyRoot).some((element) => element.tag === 'select' && element.value === `actor:${currencyConfig.index.fields.xp.id}`));
	byText(currencyRoot, 'button', 'Spielervorschau').dispatch('click');
	await new Promise((resolve) => setTimeout(resolve, 0));
	assert.equal(restRequests.at(-1).url, '/player-preview');
	assert.equal(restRequests.at(-1).body.epoch, 'round-epoch');
	assert.ok(byText(currencyRoot, 'p', 'Ergebnis: Ja'));
	const diceConfig = structuredClone(config);
	diceConfig.index.dice = ['20']; diceConfig.index.dice_mechanics = ['pool'];
	diceConfig.program.steps = [{ type: 'roll', expression: '2W6', mechanic: 'sum', threshold: null }];
	const diceRoot = new Element('section');
	diceRoot.dataset.programConfig = JSON.stringify(diceConfig); diceRoot.app = new Element('div'); diceRoot.append(diceRoot.app);
	vm.runInNewContext(fs.readFileSync(require.resolve('../assets/program-editor.js'), 'utf8'), {
		document: { createElement: (tag) => new Element(tag), querySelectorAll: () => [diceRoot] },
		window, URL, FormData, fetch, structuredClone, TextEncoder
	});
	let oldRoll = all(diceRoot).find((element) => element.class === 'pspp-program-step');
	assert.ok(byText(oldRoll, 'p', 'Diese Würfelmechanik ist im Universum nicht freigegeben.'));
	assert.equal(byText(oldRoll, 'p', 'Der Würfelausdruck enthält einen im Universum nicht freigegebenen Würfel.').hidden, false);
	assert.equal(oldRoll.children.find((element) => element.tag === 'label' && element.textContent === 'Würfel ').querySelector('input').value, '2W6');
	byText(diceRoot, 'button', 'Berechnungen').dispatch('click');
	byText(diceRoot, 'button', 'Würfeln').dispatch('click');
	const newRoll = all(diceRoot).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '2. Würfeln'));
	assert.equal(newRoll.children.find((element) => element.tag === 'label' && element.textContent === 'Würfel ').querySelector('input').value, 'W20');
	assert.equal(newRoll.children.find((element) => element.tag === 'label' && element.textContent === 'Würfelmechanik ').querySelector('select').value, 'pool');
	assert.ok(newRoll.children.find((element) => element.tag === 'label' && element.textContent === 'Erfolgsschwelle '));
	console.log('Universumsphysik-Editor: OK');
})().catch((error) => { console.error(error); process.exitCode = 1; });
