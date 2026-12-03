'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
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
const config = { index: {
	fields: {
		a: { id: 'a', label: 'Geschick', type: 'attribute' },
		b: { id: 'b', label: 'Geschick', type: 'attribute' },
		c: { id: 'c', label: 'Notiz', type: 'text' }
	},
	items: { 12: { entry_tag: '11111111-1111-4111-8111-111111111111', name: 'Elixier', properties: { Stärke: '2' }, tags: ['Trank'] } },
	npcs: { 34: { entry_tag: '22222222-2222-4222-8222-222222222222', name: 'Nebelwache', values: [{ label: 'Mut' }], tags: ['Wache'] } }
} };
const display = source.slice(source.indexOf("\t\tlet actor = '0'"), source.indexOf('\t\tconst characters = '));
config.characters = { 7: 'Mira', 8: 'Ada' };
const { sourceSelector, displayState, displayTrace, displayMessage, selectActor } = vm.runInNewContext(
	`(() => { ${helpers} ${selectors} ${display} return { sourceSelector, displayState, displayTrace, displayMessage, selectActor: (id) => { actor = id; } }; })()`, {
	config, document: { createElement: (tag) => new Element(tag) }
});
const options = (select) => select.children.flatMap((child) => child.tag === 'optgroup' ? child.children : [child]);
let current = 'actor:a';
let ui = sourceSelector('Wert auswählen', current, (value) => { current = value; });
let select = ui.querySelector('select');
assert.equal(select.value, 'actor:a');
assert.equal(options(select).find((option) => option.value === current).textContent, 'Handelnde Figur · Geschick · Kennung a');
assert.equal(options(select).some((option) => option.value === 'actor:c'), false);
assert.equal(options(select).find((option) => option.value === 'item:11111111-1111-4111-8111-111111111111:entry_tag').textContent, 'Elixier · Eintrags-Tag');
assert.equal(options(select).find((option) => option.value === 'item:11111111-1111-4111-8111-111111111111:property:Stärke').textContent, 'Elixier · Eigenschaft: Stärke');
assert.equal(options(select).find((option) => option.value === 'npc:22222222-2222-4222-8222-222222222222:value:Mut').textContent, 'Nebelwache · Wert: Mut');
select.value = 'npc:22222222-2222-4222-8222-222222222222:value:Mut'; select.dispatch('change');
assert.equal(current, 'npc:22222222-2222-4222-8222-222222222222:value:Mut');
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
assert.equal(options(select).some((option) => option.value.startsWith('item:')), false);
select.value = 'target:a'; select.dispatch('change');
assert.equal(current, 'target:a');
select.value = '__pspp_custom_source__'; select.dispatch('change');
assert.equal(current, '');
assert.equal(ui.children[1].hidden, false);
