'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const { TextEncoder } = require('node:util');
const vm = require('node:vm');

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
		c: { id: 'c', label: 'Notiz', type: 'text' }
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
		{ id: 'cccccccc-cccc-4ccc-8ccc-cccccccccccc', kind: 'source', value: 'universe:time:cycle_count:abc', label: 'Zyklusumlauf · Mond', active: true }
	]
} };
const display = source.slice(source.indexOf("\t\tlet actor = '0'"), source.indexOf('\t\tconst characters = '));
config.characters = { 7: 'Mira', 8: 'Ada' };
const { sourceSelector, displayState, displayTrace, displayMessage, selectActor } = vm.runInNewContext(
	`(() => { ${helpers} const program = config.program; ${selectors} ${display} return { sourceSelector, displayState, displayTrace, displayMessage, selectActor: (id) => { actor = id; } }; })()`, {
	config, document: { createElement: (tag) => new Element(tag) }, TextEncoder
});
assert.equal(config.program.steps[0].operand.type, 'symbol');
assert.equal(config.program.steps[0].operand.value, '33333333-3333-4333-8333-333333333333');
assert.equal(config.program.steps[1].target, '33333333-3333-4333-8333-333333333333');
assert.equal(config.program.steps[2].key, '99999999-9999-4999-8999-999999999999');
const options = (select) => select.children.flatMap((child) => child.tag === 'optgroup' ? child.children : [child]);
let current = 'actor:a';
let ui = sourceSelector('Wert auswählen', current, (value) => { current = value; });
let select = ui.querySelector('select');
assert.equal(select.value, '33333333-3333-4333-8333-333333333333');
assert.equal(options(select).find((option) => option.value === select.value).textContent, 'Handelnde Figur · Geschick · Kennung a');
assert.equal(options(select).some((option) => option.value === 'actor:c'), false);
assert.equal(options(select).find((option) => option.value === '66666666-6666-4666-8666-666666666666').textContent, 'Elixier · Eintrags-Tag');
assert.equal(options(select).find((option) => option.value === '77777777-7777-4777-8777-777777777777').textContent, 'Elixier · Eigenschaft: Stärke');
assert.equal(options(select).find((option) => option.value === '88888888-8888-4888-8888-888888888888').textContent, 'Nebelwache · Wert: Mut');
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
