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
	}, gallery_tags: ['Heilung'], chapter_tags: ['123'], categories: { item: ['Waffen'], npc: ['Tiere'] }, event_tags: { item_use: ['Aktion'] },
		time_sources: [{ key: 'universe:time:cycle_count:abc', label: 'Zyklusumlauf · Mond' }],
		symbols: [
			{ id: 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', kind: 'source', value: 'universe:time:cycle_count:abc', active: true },
			{ id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', kind: 'tag', scope: 'universe', label: 'Natur', value: 'Natur', active: true },
			{ id: 'cccccccc-cccc-4ccc-8ccc-cccccccccccc', kind: 'category', scope: 'npc', label: 'Pflanzen', value: 'Pflanzen', active: true }
		],
		libraries: {
			basic: { label: 'Grundbausteine', description: 'Grundfunktionen.', available: true },
			player: { label: 'Figuren', description: 'Figurenwerte.', available: true },
			math: { label: 'Berechnungen', description: 'Rechnen.', available: true },
			npcs: { label: 'Bestiarium', description: 'Bestiariumwerte.', available: true },
			items: { label: 'Gegenstände', description: 'Gegenstandswerte.', available: true },
			tags: { label: 'Tags', description: 'Tags.', available: true },
			time: { label: 'Universumszeit', description: 'Zeitwerte.', available: true },
			currency: { label: 'Währung', description: 'Währung.', available: false }
		} },
	triggers: { 'trigger-a': { name: 'Gegenstand benutzen' } },
	characters: {}, universe: 1, revision: 1, epoch: 'epoch', timeConfigured: true,
	clock: { units: [{ name: 'Stunde', length: 24 }, { name: 'Tag', length: null }],
		cycles: [{ name: 'Mond', unit: 'Tag', length: 3, offset: 0 }] },
	restUrl: '/rest/physics-engine', restNonce: 'rest-nonce'
};
const root = new Element('section');
root.dataset.programConfig = JSON.stringify(config);
root.app = new Element('div');
root.append(root.app);
const inlineRoot = new Element('section');
inlineRoot.dataset.programConfig = JSON.stringify({
	...config, inline: true, scope: 'round', campaignSchedule: true, currentTick: 7, editablePrograms: ['id1'],
	programs: { id1: config.program }, schedulePaused: true,
	schedule: { start: 10, interval: 1, count: 2, next: 0, actor: 0, target: 0 }
});
inlineRoot.app = new Element('div');
inlineRoot.append(inlineRoot.app);
const windowEvents = {};
const window = {
	location: { href: 'https://example.test/admin?pspp_program=id1#pspp-program-editor' },
	history: { replaceState() {} },
	addEventListener: (type, handler) => { windowEvents[type] ||= handler; }
};
let resolveSave;
let previewError = false;
let savedProgram;
const restRequests = [];
const fetch = async (url, options) => {
	if (url === '/campaign/physics-engine') {
		restRequests.push({ body: JSON.parse(options.body), options, url });
		return { ok: true, json: async () => ({ program: config.program, value: true, trace: [], state: {} }) };
	}
	if (url === config.restUrl) {
		const body = JSON.parse(options.body);
		restRequests.push({ body, options });
		if (body.operation === 'schedule') {
			return { ok: true, json: async () => ({ revision: 1, schedule: {
				start: body.at, interval: body.interval, count: body.count, next: 0,
				actor: body.participants.actor, target: body.participants.target
			} }) };
		}
		if (body.operation === 'create_symbol') {
			config.index.symbols ||= [];
			const symbol = {
				id: '88888888-8888-4888-8888-888888888888', kind: body.kind, scope: body.scope,
				label: body.label, value: body.key, active: false
			};
			config.index.symbols.push(symbol);
			return { ok: true, json: async () => ({ universe_revision: Number(body.revision) + 1, symbols: config.index.symbols }) };
		}
		if (body.operation === 'save') {
			savedProgram = body.program;
			return new Promise((resolve) => { resolveSave = resolve; });
		}
		if (previewError) return { ok: false, json: async () => ({ message: 'Baustein root/2 ist blockiert.', data: { path: 'root/2' } }) };
		if (body.operation === 'execute') return { ok: true, json: async () => ({ executed: true }) };
		return { ok: true, json: async () => ({ token: 'preview', result: {
			program: config.program, value: 1, state: {}, trace: [{ path: 'root/1', type: 'value', value: 1 }]
		} }) };
	}
	throw new Error(`Unexpected physics API URL: ${url}`);
};
vm.runInNewContext(fs.readFileSync(require.resolve('../assets/program-editor.js'), 'utf8'), {
	document: { createElement: (tag) => new Element(tag), querySelectorAll: (selector) => selector === '[data-program-editor]' ? [root, inlineRoot] : [] },
	window, URL, fetch, structuredClone, TextEncoder
});

(async () => {
	assert.ok(byText(inlineRoot, 'summary', 'Zeitgesteuerte Ausführung'));
	assert.ok(byText(inlineRoot, 'p', 'Aktueller Zeitpunkt beim Laden: 7. Vor dem Planen bei Bedarf den Generator neu laden.'));
	assert.ok(byText(inlineRoot, 'p', 'Nach dem Import pausiert. Prüfe und speichere den Zeitplan erneut, um ihn zu aktivieren.'));
	byText(inlineRoot, 'button', 'Zeitplan speichern').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(restRequests[0].body.operation, 'schedule');
	assert.ok(byText(inlineRoot, 'p', 'Nächster Termin: 10 (1 von 2).'));
	restRequests.length = 0;
	const scheduleStart = byText(root, 'label', 'Erster Zeitpunkt ').querySelector('input');
	const scheduleCount = byText(root, 'label', 'Anzahl der Ausführungen ').querySelector('input');
	const scheduleCycle = byText(root, 'label', 'Oder Abstand eines Zyklus übernehmen ').querySelector('select');
	scheduleStart.value = '10'; scheduleStart.dispatch('input');
	scheduleCount.value = '3'; scheduleCount.dispatch('input');
	scheduleCycle.value = 'Mond'; scheduleCycle.dispatch('change');
	byText(root, 'button', 'Zeitplan speichern').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(restRequests[0].body.operation, 'schedule');
	assert.equal(restRequests[0].body.at, 10);
	assert.equal(restRequests[0].body.interval, 72);
	assert.equal(restRequests[0].body.count, 3);
	restRequests.length = 0;
	const search = byLabel(root, 'Physikregeln suchen');
	const filter = byLabel(root, 'Physikregeln nach Geltung filtern');
	const trigger = byLabel(root, 'Physikregeln nach Auslöser filtern');
	const status = all(root).find((element) => element.role === 'status' && element.textContent.includes('Physikregeln · Seite'));
	const list = all(root).find((element) => element.class === 'pspp-program-library-list');
	const next = byText(root, 'button', 'Weiter');
	assert.ok(byText(root, 'p', '1 Gegenstandsvorlage und 0 Bestiariumsvorlagen haben noch kein Eintrags-Tag. Speichere die betreffenden Vorlagen erneut, damit sie auswählbar werden.'));
	assert.equal(byText(root, 'summary', 'Bisherige Regelcontainer verwalten'), undefined);
	assert.equal(byText(root, 'button', 'Währung'), undefined);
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

	trigger.value = ''; trigger.dispatch('change'); filter.value = 'all'; filter.dispatch('change');
	search.value = 'Probe 4'; search.dispatch('input');
	const transfer = { setData() {} };
	const insertion = byLabel(root, 'Baustein in Ablauf einfügen');
	assert.ok(insertion);
	const ruleChoice = byLabel(root, 'Physikregel für Ablauf auswählen');
	assert.ok(ruleChoice.hidden);
	insertion.value = 'macro'; insertion.dispatch('change');
	assert.equal(ruleChoice.hidden, false);
	assert.equal(ruleChoice.children[0].textContent, 'Gespeicherte Physikregel auswählen');
	insertion.value = ''; insertion.dispatch('change');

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
	const elseArea = all(condition).find((element) => element.tag === 'section' && byText(element, 'strong', 'Sonst'));
	const nestedType = byLabel(elseArea, 'Baustein in Sonst einfügen');
	nestedType.value = 'message'; nestedType.dispatch('change');
	byText(elseArea, 'button', 'Hier einfügen').dispatch('click');
	condition = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '2. Wenn / sonst'));
	let message = all(condition).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '1. Frontend-Ausgabe'));
	message.open = true; message.dispatch('toggle');
	condition = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '2. Wenn / sonst'));
	message = all(condition).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '1. Frontend-Ausgabe'));
	const messageText = all(message).find((element) => element.tag === 'textarea');
	messageText.value = 'Schaden: {Ergebnis}'; messageText.dispatch('input');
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
	byText(root, 'button', 'Gruppenwerte verändern').dispatch('click');
	let group = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '5. Gruppenwerte verändern'));
	const domain = group.children.find((element) => element.tag === 'label' && element.textContent === 'Bereich ').querySelector('select');
	domain.value = 'npc'; domain.dispatch('change');
	group = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '5. Gruppenwerte verändern'));
	let selector = group.children.find((element) => element.tag === 'label' && element.textContent === 'Alle Bedingungen müssen zutreffen ').querySelector('select');
	selector.value = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'; selector.dispatch('change');
	byText(group, 'button', 'Tag oder Kategorie hinzufügen').dispatch('click');
	group = all(root).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '5. Gruppenwerte verändern'));
	selector = group.children.filter((element) => element.tag === 'label' && element.textContent === 'Alle Bedingungen müssen zutreffen ')[1].querySelector('select');
	selector.value = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'; selector.dispatch('change');
	const field = group.children.find((element) => element.tag === 'label' && element.textContent === 'Name des Werts ').querySelector('input');
	field.value = 'Mut'; field.dispatch('input');
	const propagation = all(root).find((element) => element.tag === 'label' && element.textContent === 'Weitergabe an bestehende Exemplare ').querySelector('select');
	assert.equal(propagation.value, 'none');
	assert.ok(byText(root, 'p', 'Die Weitergabe an bestehende Exemplare ist noch nicht umgesetzt. Bei „Keine Weitergabe“ können Vorlagenwirkungen manuell und bei angebundenen Spielereignissen verbindlich übernommen werden; andere Einstellungen sind nur für die Vorschau verfügbar.'));
	propagation.value = 'copy'; propagation.dispatch('change');
	byText(root, 'button', 'Physikregel speichern').dispatch('click');
	assert.equal(savedProgram.instance_propagation, 'copy');
	assert.equal(savedProgram.steps[1].operand.value, '11111111-1111-4111-8111-111111111111');
	assert.equal(savedProgram.steps[1].else[0].type, 'message');
	assert.equal(savedProgram.steps[1].else[0].text, 'Schaden: {Ergebnis}');
	assert.equal(savedProgram.steps[1].else[0].visibility, 'group');
	assert.equal(savedProgram.steps[2].name, 'Bonus');
	assert.equal(savedProgram.steps[3].operand.type, 'variable');
	assert.equal(savedProgram.steps[3].operand.value, 'Bonus');
	assert.deepEqual(savedProgram.steps[4].selectors, ['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'cccccccc-cccc-4ccc-8ccc-cccccccccccc']);
	assert.equal(savedProgram.steps[4].domain, 'npc');
	assert.equal(savedProgram.steps[4].field, 'Mut');
	const title = all(root).find((element) => element.tag === 'input' && element.value === 'Aktuelle Regel');
	title.value = 'Noch nicht gespeichert'; title.dispatch('input');
	resolveSave({ ok: true, json: async () => ({ id: 'id1', revision: 2 }) });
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
	const timeTab = byText(root, 'button', 'Universumszeit'); timeTab.dispatch('click');
	const timePanel = all(root).find((element) => element.id === timeTab['aria-controls']);
	byText(timePanel, 'button', 'Zyklusumlauf · Mond').dispatch('click');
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
	await new Promise((resolve) => setImmediate(resolve));
	byText(root, 'button', 'Berechnungen').dispatch('click');
	byText(root, 'button', 'Rechnen').dispatch('click');
	propagation.value = 'operation'; propagation.dispatch('change');
	byText(root, 'button', 'Physikregel speichern').dispatch('click');
	assert.equal(savedProgram.instance_propagation, 'operation');
	assert.ok(savedProgram.steps.some((step) => step.type === 'value' && step.operand.value === 'npc:22222222-2222-4222-8222-222222222222:level'));
	assert.ok(savedProgram.steps.some((step) => step.type === 'value' && step.operand.type === 'symbol' && step.operand.value === 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'));
	assert.deepEqual(savedProgram.steps.slice(-7).map((step) => step.type), ['event', 'condition', 'event', 'value', 'value', 'event', 'math']);
	assert.equal(savedProgram.steps.at(-6).operand.value, '22222222-2222-4222-8222-222222222222');
	assert.equal(savedProgram.steps.at(-5).key, 'Tiere');
	assert.equal(savedProgram.steps.at(-2).key, '88888888-8888-4888-8888-888888888888');
	resolveSave({ ok: true, json: async () => ({ id: 'id1', revision: 3 }) });
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(byText(root, 'button', 'Währung'), undefined);
	const currencyConfig = structuredClone(config);
	currencyConfig.program.instance_propagation = 'copy';
	currencyConfig.playerRounds = { 7: { name: 'Eigene Runde', epoch: 'round-epoch', url: '/campaign/physics-engine' } };
	currencyConfig.index.libraries.currency.available = true;
	currencyConfig.index.currency = { id: '33333333-3333-4333-8333-333333333333', name: 'Taler', symbol: 'T' };
	currencyConfig.index.fields = { xp: { id: '55555555-5555-4555-8555-555555555555', label: 'EP', type: 'number' } };
	currencyConfig.index.symbols = [{
		id: '66666666-6666-4666-8666-666666666666', kind: 'source', scope: 'runtime',
		label: 'Spielercharakter · EP', value: `actor:${currencyConfig.index.fields.xp.id}`, active: true
	}];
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
		document: { createElement: (tag) => new Element(tag), querySelectorAll: (selector) => selector === '[data-program-editor]' ? [currencyRoot] : [] },
		window, URL, fetch, structuredClone, TextEncoder
	});
	assert.equal(byText(currencyRoot, 'summary', 'Bisherige Regelcontainer verwalten'), undefined);
	assert.ok(all(currencyRoot).find((element) => element.tag === 'label' && element.textContent === 'Name der Physikregel '));
	const savedPropagation = all(currencyRoot).find((element) => element.tag === 'label' && element.textContent === 'Weitergabe an bestehende Exemplare ').querySelector('select');
	assert.equal(savedPropagation.value, 'copy');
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
	assert.ok(all(currencyRoot).some((element) => element.tag === 'select' && element.value === '66666666-6666-4666-8666-666666666666'));
	byText(currencyRoot, 'button', 'Spielervorschau').dispatch('click');
	await new Promise((resolve) => setTimeout(resolve, 0));
	assert.equal(restRequests.at(-1).url, '/campaign/physics-engine');
	assert.equal(restRequests.at(-1).body.epoch, 'round-epoch');
	assert.ok(byText(currencyRoot, 'p', 'Ergebnis: Ja'));
	const diceConfig = structuredClone(config);
	diceConfig.index.dice = ['20']; diceConfig.index.dice_mechanics = ['pool'];
	diceConfig.program.steps = [{ type: 'roll', expression: '2W6', mechanic: 'sum', threshold: null }];
	const diceRoot = new Element('section');
	diceRoot.dataset.programConfig = JSON.stringify(diceConfig); diceRoot.app = new Element('div'); diceRoot.append(diceRoot.app);
	vm.runInNewContext(fs.readFileSync(require.resolve('../assets/program-editor.js'), 'utf8'), {
		document: { createElement: (tag) => new Element(tag), querySelectorAll: (selector) => selector === '[data-program-editor]' ? [diceRoot] : [] },
		window, URL, fetch, structuredClone, TextEncoder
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
	savedPropagation.value = 'none'; savedPropagation.dispatch('change');
	byText(currencyRoot, 'button', 'Physikregel speichern').dispatch('click');
	assert.equal(Object.hasOwn(savedProgram, 'instance_propagation'), false);
	resolveSave({ ok: true, json: async () => ({ id: 'id1', revision: 2 }) });
	await new Promise((resolve) => setImmediate(resolve));
	const chainConfig = structuredClone(config);
	const watchTrigger = 'b2000001-0000-4000-8000-000000000002';
	const watchedSource = '66666666-6666-4666-8666-666666666666';
	chainConfig.triggers[watchTrigger] = { name: 'Wertänderung', event: 'value_changed' };
	chainConfig.index.fields = { experience: { id: 'experience', label: 'Erfahrung', type: 'number' } };
	const watchedTag = '77777777-7777-4777-8777-777777777777';
	const conditionId = '55555555-5555-4555-8555-555555555555';
	chainConfig.index.symbols = [
		{ id: watchedSource, kind: 'source', value: 'actor:experience', active: true },
		{ id: watchedTag, kind: 'tag', value: 'Pflanze', label: 'Pflanze', active: true },
		{ id: '99999999-9999-4999-8999-999999999999', kind: 'category', scope: 'npc', value: 'Wald', label: 'Wald', active: true },
		{ id: '11111111-1111-4111-8111-111111111111', kind: 'item', value: '11111111-1111-4111-8111-111111111111', label: 'Elixier', active: true },
		{ id: conditionId, kind: 'condition', value: conditionId, label: 'Verletzt', active: true }
	];
	chainConfig.program.steps = [
		{ type: 'global', enabled: true, trigger: 'trigger-a', priority: 'before' },
		{ type: 'effect', target: '', operator: 'subtract' },
		{ type: 'value', operand: { type: 'symbol', value: watchedTag } }
	];
	const chainRoot = new Element('section');
	chainRoot.dataset.programConfig = JSON.stringify(chainConfig); chainRoot.app = new Element('div'); chainRoot.append(chainRoot.app);
	vm.runInNewContext(fs.readFileSync(require.resolve('../assets/program-editor.js'), 'utf8'), {
		document: { createElement: (tag) => new Element(tag), querySelectorAll: (selector) => selector === '[data-program-editor]' ? [chainRoot] : [] },
		window, URL, fetch, structuredClone, TextEncoder
	});
	const indexedOperand = all(chainRoot).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '3. Wert oder Quelle'));
	assert.equal(byText(indexedOperand, 'label', 'Quelle ').querySelector('select').value, 'symbol');
	assert.equal(byText(indexedOperand, 'label', 'Indexwert auswählen ').querySelector('select').value, watchedTag);
	let triggerSelect = all(chainRoot).find((element) => element.tag === 'label' && element.textContent === 'Auslöser ').querySelector('select');
	triggerSelect.value = watchTrigger; triggerSelect.dispatch('change');
	const watchSelect = all(chainRoot).find((element) => element.tag === 'label' && element.textContent === 'Überwachten Wert auswählen ').querySelector('select');
	assert.ok(all(watchSelect).find((option) => option.value === watchedTag && option.textContent === 'Pflanze'));
	assert.ok(all(watchSelect).find((option) => option.value === '99999999-9999-4999-8999-999999999999' && option.textContent === 'Bestiarium · Wald'));
	assert.ok(all(watchSelect).find((option) => option.value === '11111111-1111-4111-8111-111111111111'));
	const effectSelect = all(chainRoot).find((element) => element.tag === 'label' && element.textContent === 'Wirkungsziel auswählen ').querySelector('select');
	assert.ok(all(effectSelect).find((option) => option.value === 'event:changed_target'));
	effectSelect.value = 'event:changed_target'; effectSelect.dispatch('change');
	watchSelect.value = watchedSource; watchSelect.dispatch('change');
	byText(chainRoot, 'button', 'Physikregel speichern').dispatch('click');
	assert.equal(savedProgram.steps[0].trigger, watchTrigger);
	assert.equal(savedProgram.steps[0].watch, watchedSource);
	assert.equal(savedProgram.steps[1].target, 'event:changed_target');
	resolveSave({ ok: true, json: async () => ({ id: 'id1', revision: 2 }) });
	await new Promise((resolve) => setImmediate(resolve));
	const groupWatchSelect = all(chainRoot).find((element) => element.tag === 'label' && element.textContent === 'Überwachten Wert auswählen ').querySelector('select');
	groupWatchSelect.value = watchedTag; groupWatchSelect.dispatch('change');
	byText(chainRoot, 'button', 'Physikregel speichern').dispatch('click');
	assert.equal(savedProgram.steps[0].watch, watchedTag);
	resolveSave({ ok: true, json: async () => ({ id: 'id1', revision: 3 }) });
	await new Promise((resolve) => setImmediate(resolve));
	triggerSelect = all(chainRoot).find((element) => element.tag === 'label' && element.textContent === 'Auslöser ').querySelector('select');
	triggerSelect.value = 'trigger-a'; triggerSelect.dispatch('change');
	byText(chainRoot, 'button', 'Physikregel speichern').dispatch('click');
	assert.equal(Object.hasOwn(savedProgram.steps[0], 'watch'), false);
	resolveSave({ ok: true, json: async () => ({ id: 'id1', revision: 3 }) });
	await new Promise((resolve) => setImmediate(resolve));
	const outcomeInsertion = byLabel(chainRoot, 'Baustein in Ablauf einfügen');
	outcomeInsertion.value = 'outcome'; outcomeInsertion.dispatch('change');
	byText(chainRoot, 'button', 'Hier einfügen').dispatch('click');
	let outcomeCard = all(chainRoot).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '4. Ergebnisbereich'));
	assert.ok(outcomeCard);
	outcomeCard.open = true; outcomeCard.dispatch('toggle');
	const outcomeLabel = all(outcomeCard).find((element) => element.tag === 'label' && element.textContent === 'Ergebnisname ').querySelector('input');
	const outcomeMin = all(outcomeCard).find((element) => element.tag === 'label' && element.textContent === 'Von ').querySelector('input');
	const outcomeMax = all(outcomeCard).find((element) => element.tag === 'label' && element.textContent === 'Bis ').querySelector('input');
	outcomeLabel.value = 'Treffer'; outcomeLabel.dispatch('input');
	outcomeMin.value = '6'; outcomeMin.dispatch('input');
	outcomeMax.value = '14'; outcomeMax.dispatch('input');
	assert.ok(byText(outcomeCard, 'p', 'Grenzen sind einschließlich. Bei nicht passendem Wert läuft „Sonst“ weiter, etwa zum nächsten Ergebnisbereich.'));
	byText(chainRoot, 'button', 'Physikregel speichern').dispatch('click');
	assert.deepEqual(savedProgram.steps[3], {
		type: 'outcome', min: 6, max: 14, label: 'Treffer', then: [], else: []
	});
	resolveSave({ ok: true, json: async () => ({ id: 'id1', revision: 4 }) });
	await new Promise((resolve) => setImmediate(resolve));
	byText(chainRoot, 'button', 'Charakterzustand verändern').dispatch('click');
	const conditionCard = all(chainRoot).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '5. Charakterzustand verändern'));
	const conditionSelect = byText(conditionCard, 'label', 'Zustand ').querySelector('select');
	assert.ok(all(conditionSelect).find((option) => option.value === conditionId && option.textContent === 'Verletzt'));
	conditionSelect.value = conditionId; conditionSelect.dispatch('change');
	const roleSelect = byText(conditionCard, 'label', 'Figur ').querySelector('select');
	roleSelect.value = 'target'; roleSelect.dispatch('change');
	const scopeSelect = byText(conditionCard, 'label', 'Geltung ').querySelector('select');
	scopeSelect.value = 'universe'; scopeSelect.dispatch('change');
	const operationSelect = byText(conditionCard, 'label', 'Wirkung ').querySelector('select');
	operationSelect.value = 'remove'; operationSelect.dispatch('change');
	byText(chainRoot, 'button', 'Physikregel speichern').dispatch('click');
	assert.deepEqual(savedProgram.steps[4], { type: 'condition_effect', condition: conditionId, role: 'target', scope: 'universe', operation: 'remove' });
	resolveSave({ ok: true, json: async () => ({ id: 'id1', revision: 5 }) });
	await new Promise((resolve) => setImmediate(resolve));
	byText(chainRoot, 'button', 'Wert oder Quelle').dispatch('click');
	let valueCard = all(chainRoot).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '6. Wert oder Quelle'));
	const conditionValueKind = byText(valueCard, 'label', 'Quelle ').querySelector('select');
	conditionValueKind.value = 'condition'; conditionValueKind.dispatch('change');
	valueCard = all(chainRoot).find((element) => element.class === 'pspp-program-step' && byText(element, 'strong', '6. Wert oder Quelle'));
	const activeCondition = byText(valueCard, 'label', 'Zustand auswählen ').querySelector('select');
	assert.ok(all(activeCondition).find((option) => option.value === `target:${conditionId}` && option.textContent === 'Betroffene Figur · Verletzt'));
	activeCondition.value = `target:${conditionId}`; activeCondition.dispatch('change');
	byText(chainRoot, 'button', 'Physikregel speichern').dispatch('click');
	assert.deepEqual(savedProgram.steps[5], { type: 'value', operand: { type: 'condition', value: `target:${conditionId}` } });
	resolveSave({ ok: true, json: async () => ({ id: 'id1', revision: 6 }) });
	await new Promise((resolve) => setImmediate(resolve));

	const actionConfig = structuredClone(config); actionConfig.inline = true; actionConfig.scope = 'universe';
	const actionRoot = new Element('section');
	actionRoot.dataset.programConfig = JSON.stringify(actionConfig);
	actionRoot.app = new Element('div'); actionRoot.append(actionRoot.app);
	const actionRequests = [];
	const actionFetch = async (url, options) => {
		const body = JSON.parse(options.body); actionRequests.push(body);
		return { ok: true, json: async () => body.operation === 'execute' ? { executed: true } : {
			token: 'action-preview', result: { program: actionConfig.program, value: 1, state: {}, trace: [] }
		} };
	};
	vm.runInNewContext(fs.readFileSync(require.resolve('../assets/program-editor.js'), 'utf8'), {
		document: { createElement: (tag) => new Element(tag), querySelectorAll: (selector) => selector === '[data-program-editor]' ? [actionRoot] : [] },
		window: { location: { href: 'https://example.test/physics' }, history: { replaceState() {} }, addEventListener() {} },
		URL, fetch: actionFetch, structuredClone, TextEncoder
	});
	const actionKind = byLabel(actionRoot, 'Aktionskennung');
	const actionTags = byLabel(actionRoot, 'Aktions-Tags (kommagetrennt)');
	actionTags.value = 'Combat'; actionTags.dispatch('input');
	byText(actionRoot, 'button', 'Verbindliche Vorschau vorbereiten').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(actionRequests.length, 0);
	assert.ok(byText(actionRoot, 'p', 'Gib eine Aktionskennung mit kleinen lateinischen Buchstaben, Ziffern, Bindestrich oder Unterstrich ein. Tags benötigen eine Aktionskennung.'));
	assert.equal(actionRoot.dataset.programDirty, '0');
	actionKind.value = 'attack'; actionKind.dispatch('input');
	actionTags.value = 'Combat, Nahkampf'; actionTags.dispatch('input');
	byText(actionRoot, 'button', 'Verbindliche Vorschau vorbereiten').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.deepEqual(actionRequests[0].action, { kind: 'attack', tags: ['Combat', 'Nahkampf'] });
	assert.equal(actionRoot.dataset.programDirty, '0');
	const actionExecute = byText(actionRoot, 'button', 'Vorschau verbindlich übernehmen');
	assert.equal(actionExecute.disabled, false);
	actionTags.value = 'Magie'; actionTags.dispatch('input');
	assert.equal(actionExecute.disabled, true);
	assert.equal(actionRoot.dataset.programDirty, '0');
	byText(actionRoot, 'button', 'Verbindliche Vorschau vorbereiten').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	actionExecute.dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.deepEqual(actionRequests[2].action, { kind: 'attack', tags: ['Magie'] });
	const incoming = { id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', actor: 42, target: 0,
		action: { kind: 'spell', tags: ['Magie'] }, description: 'Ich wirke einen Zauber.' };
	const actionPicker = byText(actionRoot, 'label', 'Eingereichte Spielaktion ').querySelector('select');
	actionRoot.dispatch('pspp-table-actions', { detail: [{ request: incoming, decision: null }] });
	assert.ok(actionPicker.children.some((option) => option.value === incoming.id));
	actionPicker.value = incoming.id; actionPicker.dispatch('change');
	byText(actionRoot, 'button', 'Verbindliche Vorschau vorbereiten').dispatch('click');
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(actionRequests[3].action_request_id, incoming.id);
	assert.equal(actionExecute.disabled, false);
	actionRoot.dispatch('pspp-table-actions', { detail: [{ request: incoming, decision: { status: 'withdrawn' } }] });
	assert.equal(actionPicker.value, '');
	assert.equal(actionExecute.disabled, true);
	assert.equal(actionKind.value, '');
	assert.equal(actionKind.disabled, false);
	assert.ok(byText(actionRoot, 'p', 'Die ausgewählte Spielaktion ist nicht mehr offen. Wähle eine andere Aktion.'));

	console.log('Universumsphysik-Editor: OK');
})().catch((error) => { console.error(error); process.exitCode = 1; });
