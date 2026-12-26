'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const { TextEncoder } = require('node:util');
const vm = require('node:vm');
const path = require('node:path');

function phpFiles(directory) {
	return fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
		const file = path.join(directory, entry.name);
		return entry.isDirectory() ? phpFiles(file) : entry.name.endsWith('.php') ? [file] : [];
	});
}

const enqueues = phpFiles(path.join(__dirname, '../includes'))
	.flatMap((file) => [...fs.readFileSync(file, 'utf8')
		.matchAll(/wp_enqueue_script\(\s*'ps-pen-paper-program-editor'\s*,[^\n]*'assets\/program-editor\.js'[^\n]*?array\(\),\s*'([^']+)'/g)]
		.map((match) => match[1]));
assert.equal(enqueues.length, 3, 'Unexpected number of program editor enqueues.');
assert.equal(new Set(enqueues).size, 1, 'Program editor enqueues use different cache versions.');

class Element {
	constructor(tag) { this.tag = tag; this.children = []; this.events = {}; this.value = ''; this.hidden = false; }
	setAttribute(key, value) { this[key] = value; }
	append(...children) { this.children.push(...children); }
	addEventListener(type, handler) { (this.events[type] ||= []).push(handler); }
	dispatch(type) { (this.events[type] || []).forEach((handler) => handler()); }
	querySelector(tag) {
		for (const child of this.children) {
			if (child.tag === tag) return child;
			const match = child.querySelector(tag);
			if (match) return match;
		}
		return null;
	}
}

const source = fs.readFileSync(require.resolve('../assets/program-editor.js'), 'utf8');
const writtenSearch = new Element('input'), writtenCategory = new Element('select');
writtenCategory.disabled = true;
const writtenEntries = [
	{ textContent: 'Hoher Sprung', dataset: { writtenRuleCategories: '1:bewegung 1:sprung' } },
	{ textContent: 'Leiser Schritt', dataset: { writtenRuleCategories: '1:bewegung' } },
	{ textContent: 'Hoher Sprung anderswo', dataset: { writtenRuleCategories: '2:bewegung' } },
	{ textContent: 'Freie Entscheidung', dataset: { writtenRuleCategories: '' } }
];
const writtenBook = {
	querySelector: () => writtenCategory,
	querySelectorAll: () => writtenEntries
};
writtenSearch.closest = () => writtenBook;
const writtenFilter = source.slice(source.indexOf("\tinitializeOnce('[data-written-rule-search]'"),
	source.indexOf("\tinitializeOnce('[data-game-rule-physics-link]'"));
vm.runInNewContext('const initializeOnce = (selector, initialize) => document.querySelectorAll(selector).forEach(initialize);\n' + writtenFilter, { document: { querySelectorAll: () => [writtenSearch] } });
assert.equal(writtenCategory.disabled, false);
writtenCategory.value = '1:bewegung'; writtenCategory.dispatch('change');
assert.deepEqual(writtenEntries.map((entry) => entry.hidden), [false, false, true, true]);
writtenSearch.value = 'SPRUNG'; writtenSearch.dispatch('input');
assert.deepEqual(writtenEntries.map((entry) => entry.hidden), [false, true, true, true]);
writtenCategory.value = '1:sprung'; writtenCategory.dispatch('change');
assert.deepEqual(writtenEntries.map((entry) => entry.hidden), [false, true, true, true]);
writtenCategory.value = ''; writtenCategory.dispatch('change');
assert.deepEqual(writtenEntries.map((entry) => entry.hidden), [false, true, false, true]);
writtenSearch.value = ''; writtenSearch.dispatch('input');
assert.deepEqual(writtenEntries.map((entry) => entry.hidden), [false, false, false, false]);
const helpers = source.slice(source.indexOf('\tconst node = '), source.indexOf('\tfunction start(root)'));
const selectors = source.slice(source.indexOf('\t\tconst sourceGroups = '), source.indexOf('\t\tconst number = '));
const config = { program: { steps: [
	{ type: 'value', operand: { type: 'source', value: 'actor:a' } },
	{ type: 'effect', target: 'actor:a', operator: 'add' },
	{ type: 'event', source: 'tag', key: 'Wache' }
] }, index: {
	fields: {
		a: { id: 'a', label: 'Geschick', type: 'attribute' },
		b: { id: 'b', label: 'Geschick', type: 'attribute' },
		c: { id: 'c', label: 'Notiz', type: 'text' },
		d: { id: 'd', label: 'Herkunft', type: 'choice', choices: ['1', 'Andere'] },
		e: { id: 'e', label: 'Beruf', type: 'text', choices: ['Heiler'] }
	},
	items: { 12: { entry_tag: '11111111-1111-4111-8111-111111111111', name: 'Elixier', properties: { Stärke: '2', Farbe: 'Blau' }, tags: ['Trank'] } },
	npcs: { 34: { entry_tag: '22222222-2222-4222-8222-222222222222', name: 'Nebelwache', properties: [], values: [{ label: 'Mut', value: 3 }], tags: ['Wache'] } },
	time_sources: [
		{ key: 'universe:time:cycle:abc', label: 'Zyklus · Mond' },
		{ key: 'universe:time:cycle_count:abc', label: 'Zyklusumlauf · Mond' }
	],
	symbols: [
		{ id: '33333333-3333-4333-8333-333333333333', kind: 'source', value: 'actor:a', label: 'Handelnde Figur · Geschick', active: true },
		{ id: '44444444-4444-4444-8444-444444444444', kind: 'source', value: 'target:a', label: 'Betroffene Figur · Geschick', active: true },
		{ id: '55555555-5555-4555-8555-555555555555', kind: 'source', value: 'actor:b', label: 'Handelnde Figur · Geschick', active: true },
		{ id: '66666666-6666-4666-8666-666666666666', kind: 'source', value: 'item:11111111-1111-4111-8111-111111111111:entry_tag', label: 'Elixier · Eintrags-Tag', active: true },
		{ id: '77777777-7777-4777-8777-777777777777', kind: 'source', value: 'item:11111111-1111-4111-8111-111111111111:property:Stärke', label: 'Elixier · Eigenschaft: Stärke', active: true },
		{ id: '88888888-8888-4888-8888-888888888888', kind: 'source', value: 'npc:22222222-2222-4222-8222-222222222222:value:Mut', label: 'Nebelwache · Wert: Mut', active: true },
		{ id: '99999999-9999-4999-8999-999999999999', kind: 'tag', scope: 'universe', value: 'Wache', active: true },
		{ id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', kind: 'source', value: 'item:11111111-1111-4111-8111-111111111111:property:Farbe', label: 'Elixier · Eigenschaft: Farbe', active: true },
		{ id: 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', kind: 'source', value: 'universe:time:cycle:abc', label: 'Zyklus · Mond', active: true },
		{ id: 'cccccccc-cccc-4ccc-8ccc-cccccccccccc', kind: 'source', value: 'universe:time:cycle_count:abc', label: 'Zyklusumlauf · Mond', active: true },
		{ id: '17171717-1717-4717-8717-171717171717', kind: 'source', value: 'choice:actor:d', label: 'Herkunft', active: true },
		{ id: '18181818-1818-4818-8818-181818181818', kind: 'source', value: 'choice:target:d', label: 'Herkunft', active: true },
		{ id: '19191919-1919-4919-8919-191919191919', kind: 'source', value: 'choice:actor:e', label: 'Beruf', active: true }
	]
} };
const instanceKey = 'actor:inventory:instance:abababab-abab-4bab-8bab-abababababab:property:Haltbarkeit';
const textKey = 'actor:inventory:instance:abababab-abab-4bab-8bab-abababababab:property:Farbe';
config.index.table_sources = [
	{ id: '12121212-1212-4212-8212-121212121212', kind: 'source', value: instanceKey, label: 'Konkrete Axt · Haltbarkeit', active: true },
	{ id: '13131313-1313-4313-8313-131313131313', kind: 'source', value: textKey, label: 'Konkrete Axt · Farbe', active: true },
	{ id: '14141414-1414-4414-8414-141414141414', kind: 'source', value: instanceKey.replace('actor:', 'target:'), label: 'Konkrete Axt · Haltbarkeit', active: true },
	{ id: '15151515-1515-4515-8515-151515151515', kind: 'source', value: 'target:npc:value:Mut', label: 'Betroffene Figur · NPC · Wert: Mut', active: true },
	{ id: '16161616-1616-4616-8616-161616161616', kind: 'source', value: 'target:npc:property:Farbe', label: 'Betroffene Figur · NPC · Eigenschaft: Farbe', active: true }
];
config.index.symbols.push(...config.index.table_sources);
config.index.instance_effect_sources = [instanceKey, instanceKey.replace('actor:', 'target:')];
config.index.participant_effect_sources = ['target:npc:value:Mut'];
const display = source.slice(source.indexOf("\t\tlet actor = '0'"), source.indexOf('\t\tconst characters = '));
config.characters = { 7: 'Mira', 8: 'Ada' };
const { sourceSelector, displayState, displayTrace, displayMessage, selectActor } = vm.runInNewContext(
	`(() => { ${helpers} const program = config.program; ${selectors} ${display} return { sourceSelector, displayState, displayTrace, displayMessage, selectActor: (id) => { actor = id; } }; })()`, {
	config, localScope: false, document: { createElement: (tag) => new Element(tag) }, TextEncoder
});
assert.equal(config.program.steps[0].operand.type, 'symbol');
assert.equal(config.program.steps[0].operand.value, '33333333-3333-4333-8333-333333333333');
assert.equal(config.program.steps[1].target, '33333333-3333-4333-8333-333333333333');
assert.equal(config.program.steps[2].key, '99999999-9999-4999-8999-999999999999');
const options = (select) => select.children.flatMap((child) => child.tag === 'optgroup' ? child.children : [child]);
const localSelector = vm.runInNewContext(
	`(() => { ${helpers} const program = config.program; ${selectors} return sourceSelector; })()`, {
		config: { ...config, inline: true }, localScope: true, document: { createElement: (tag) => new Element(tag) }, TextEncoder
	}
);
const localTargets = options(localSelector('Figurenwert', '', () => {}, true, false).querySelector('select')).map((option) => option.value);
assert.ok(localTargets.includes('33333333-3333-4333-8333-333333333333'));
assert.ok(localTargets.includes('44444444-4444-4444-8444-444444444444'));
assert.equal(localTargets.includes('77777777-7777-4777-8777-777777777777'), false);
assert.equal(localTargets.includes('88888888-8888-4888-8888-888888888888'), false);
assert.equal(localTargets.includes('event:changed_target'), false);
assert.equal(localTargets.includes('__pspp_custom_source__'), false);
assert.ok(localTargets.includes('12121212-1212-4212-8212-121212121212'), 'A concrete numeric property is missing from local effect targets.');
assert.equal(localTargets.includes('13131313-1313-4313-8313-131313131313'), false, 'A text property was offered as a numeric effect target.');
assert.ok(localTargets.includes('15151515-1515-4515-8515-151515151515'), 'A concrete NPC value is missing from local effect targets.');
assert.equal(localTargets.includes('16161616-1616-4616-8616-161616161616'), false, 'A text NPC property was offered as a numeric effect target.');
let current = 'actor:a';
let ui = sourceSelector('Wert auswählen', current, (value) => { current = value; });
let select = ui.querySelector('select');
assert.equal(select.value, '33333333-3333-4333-8333-333333333333');
assert.equal(options(select).find((option) => option.value === select.value).textContent, 'Handelnde Figur · Geschick · Kennung a');
assert.equal(options(select).some((option) => option.value === 'actor:c'), false);
assert.match(options(select).find((option) => option.value === '17171717-1717-4717-8717-171717171717').textContent, /Herkunft \(Text\)/);
assert.equal(options(select).filter((option) => option.value === '17171717-1717-4717-8717-171717171717').length, 1);
assert.ok(options(select).some((option) => option.value === '18181818-1818-4818-8818-181818181818'));
assert.ok(options(select).some((option) => option.value === '19191919-1919-4919-8919-191919191919'));
const choiceOnlySelector = vm.runInNewContext(
	`(() => { ${helpers} const program = config.program; ${selectors} return sourceSelector; })()`, {
		config: { ...config, index: { ...config.index, fields: { d: config.index.fields.d } } },
		localScope: false, document: { createElement: (tag) => new Element(tag) }, TextEncoder
	}
);
assert.ok(options(choiceOnlySelector('Quelle', '', () => {}).querySelector('select'))
	.some((option) => option.value === '17171717-1717-4717-8717-171717171717'));
assert.equal(options(select).find((option) => option.value === '66666666-6666-4666-8666-666666666666').textContent, 'Elixier · Eintrags-Tag');
assert.equal(options(select).find((option) => option.value === '77777777-7777-4777-8777-777777777777').textContent, 'Elixier · Eigenschaft: Stärke');
assert.equal(options(select).find((option) => option.value === '88888888-8888-4888-8888-888888888888').textContent, 'Nebelwache · Wert: Mut');
assert.equal(options(select).find((option) => option.value === '12121212-1212-4212-8212-121212121212').textContent, 'Handelnde Figur · Konkrete Axt · Haltbarkeit');
assert.equal(options(select).find((option) => option.value === '14141414-1414-4414-8414-141414141414').textContent, 'Betroffene Figur · Konkrete Axt · Haltbarkeit');
assert.equal(options(select).find((option) => option.value === 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb').textContent, 'Zyklus · Mond');
assert.equal(options(select).find((option) => option.value === 'cccccccc-cccc-4ccc-8ccc-cccccccccccc').textContent, 'Zyklusumlauf · Mond');
select.value = '88888888-8888-4888-8888-888888888888'; select.dispatch('change');
assert.equal(current, '88888888-8888-4888-8888-888888888888');
assert.equal(ui.children[1].hidden, true);

current = 'actor:removed';
ui = sourceSelector('Wert auswählen', current, (value) => { current = value; });
select = ui.querySelector('select');
assert.equal(select.value, '__pspp_custom_source__');
assert.equal(ui.children[1].hidden, false);

selectActor('7');
assert.equal(displayState({ 'actor:a': 6 })[0].Quelle, 'Mira (handelnd) · Geschick · Kennung a');
assert.equal(displayState({ 'choice:actor:d': '1' })[0].Quelle, 'Mira (handelnd) · Auswahl · Herkunft (Text)');
assert.equal(displayTrace([{ target: 'actor:a', after: 7 }])[0].target, 'Mira (handelnd) · Geschick · Kennung a');
assert.equal(displayMessage('Die benötigte Quelle „actor:a“ ist nicht verfügbar.'), 'Die benötigte Quelle „Mira (handelnd) · Geschick · Kennung a“ ist nicht verfügbar.');
assert.equal(displayState({ custom: 2 })[0].Quelle, 'custom');
selectActor('8');
assert.equal(displayState({ 'actor:a': 6 }, { actor: '7', target: '0' })[0].Quelle, 'Mira (handelnd) · Geschick · Kennung a');
assert.equal(ui.children[2].hidden, false);
assert.equal(ui.querySelector('input').value, 'actor:removed');
assert.equal(current, 'actor:removed');
ui.querySelector('input').value = 'eigene_testquelle';
ui.querySelector('input').dispatch('input');
assert.equal(current, 'eigene_testquelle');
assert.equal(ui.children[2].hidden, true);

ui = sourceSelector('Figurenwert auswählen', '', (value) => { current = value; }, true);
select = ui.querySelector('select');
assert.equal(options(select).some((option) => option.value === '66666666-6666-4666-8666-666666666666'), false);
assert.equal(options(select).some((option) => option.value === 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'), false);
assert.equal(options(select).some((option) => option.value === 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'), false);
assert.equal(options(select).some((option) => option.value === 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'), false);
assert.equal(options(select).some((option) => option.value === '17171717-1717-4717-8717-171717171717'), false);
assert.equal(options(select).some((option) => option.value === '18181818-1818-4818-8818-181818181818'), false);
assert.equal(options(select).some((option) => option.value === '77777777-7777-4777-8777-777777777777'), true);
assert.equal(options(select).some((option) => option.value === '88888888-8888-4888-8888-888888888888'), true);
select.value = '77777777-7777-4777-8777-777777777777'; select.dispatch('change');
assert.equal(current, '77777777-7777-4777-8777-777777777777');
select.value = '44444444-4444-4444-8444-444444444444'; select.dispatch('change');
assert.equal(current, '44444444-4444-4444-8444-444444444444');
select.value = '__pspp_custom_source__'; select.dispatch('change');
assert.equal(current, '');
assert.equal(ui.children[1].hidden, false);

ui = sourceSelector('Überwachten Wert auswählen', '', (value) => { current = value; }, true, false);
select = ui.querySelector('select');
assert.equal(options(select).some((option) => option.value === '__pspp_custom_source__'), false);
select.value = '88888888-8888-4888-8888-888888888888'; select.dispatch('change');
assert.equal(current, '88888888-8888-4888-8888-888888888888');
ui = sourceSelector('Überwachten Wert auswählen', 'fehlendes-symbol', () => {}, true, false);
assert.equal(ui.children[2].hidden, false);

const mapControls = source.slice(source.indexOf('\t\tif (config.mapTokens) {'), source.indexOf('\t\tconst pathLabel = '));
const markerId = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
const markerControls = vm.runInNewContext(
	`(() => { ${helpers} const program = config.program; ${selectors} ${display}
		const characters = node('div', null); ${mapControls} return { characters, mapTokens }; })()`, {
		config: { ...config, mapTokens: { [markerId]: 'Tor · object' } }, localScope: true,
		document: { createElement: (tag) => new Element(tag) }, TextEncoder
	}
);
const markerSelect = markerControls.characters.children.find((child) => child.textContent === 'Ausgangsmarker ').querySelector('select');
assert.deepEqual(markerSelect.children.map((option) => [option.value, option.textContent]), [['', 'Passende Figur automatisch'], [markerId, 'Tor · object']]);
markerSelect.value = markerId; markerSelect.dispatch('change');
assert.equal(markerControls.mapTokens.actor, markerId);
