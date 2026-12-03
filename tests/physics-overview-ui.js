'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync(require.resolve('../assets/admin.js'), 'utf8');
const start = source.indexOf("document.querySelectorAll('[data-physics-search]')");
const end = source.indexOf("document.querySelectorAll('[data-physics-tag]')", start);
assert.ok(start >= 0 && end > start);

const control = (value = '') => ({
	value, hidden: true, disabled: false,
	addEventListener(type, handler) { this[type] = handler; }
});
const search = control();
const status = control('all');
const category = control('all');
const ruleGroup = control('');
const sort = control('name');
const previous = control();
const next = control();
const pagination = {
	hidden: true,
	querySelector(selector) { return selector === '[data-physics-prev]' ? previous : next; }
};
const count = { hidden: true, dataset: { template: '%1$d Regeln · Seite %2$d von %3$d', empty: 'Keine' } };
const controls = { hidden: true };
const cards = Array.from({ length: 21 }, (_, index) => {
	const name = `Regel ${String(index + 1).padStart(2, '0')}`;
	return { hidden: false, dataset: {
		physicsName: name, physicsSearchText: `${name} Beschreibung`,
		physicsCategory: index % 2 ? 'npc' : 'manual',
		physicsRuleGroup: index % 2 ? 'Kampf' : 'Heilung',
		physicsCategoryLabel: index % 2 ? 'NPC-Reaktion' : 'Manuell',
		physicsStatus: index % 3 ? 'draft' : 'active'
	} };
}).reverse();
const grid = {
	children: cards,
	querySelectorAll() { return this.children; },
	append(card) { this.children.splice(this.children.indexOf(card), 1); this.children.push(card); }
};
const elements = {
	'[data-physics-filter]': status, '[data-physics-category]': category, '[data-physics-rule-group]': ruleGroup, '[data-physics-sort]': sort,
	'[data-physics-grid]': grid, '[data-physics-count]': count, '[data-physics-pagination]': pagination,
	'[data-physics-controls]': controls
};
const overview = { querySelector(selector) { return elements[selector]; } };
search.closest = () => overview;
vm.runInNewContext(source.slice(start, end), { document: { querySelectorAll: () => [search] } });

const visible = () => grid.children.filter(card => !card.hidden).map(card => card.dataset.physicsName);
assert.deepEqual(visible(), Array.from({ length: 9 }, (_, i) => `Regel ${String(i + 1).padStart(2, '0')}`));
assert.equal(count.textContent, '21 Regeln · Seite 1 von 3');
assert.equal(previous.disabled, true);
next.click();
assert.equal(visible()[0], 'Regel 10');
next.click();
assert.deepEqual(visible(), ['Regel 19', 'Regel 20', 'Regel 21']);
assert.equal(next.disabled, true);
previous.click();
assert.equal(visible()[0], 'Regel 10');
search.value = 'regel 01';
search.input();
assert.deepEqual(visible(), ['Regel 01']);
assert.equal(count.textContent, '1 Regeln · Seite 1 von 1');
assert.equal(pagination.hidden, true);
search.value = 'nicht vorhanden';
search.input();
assert.equal(count.textContent, 'Keine');
search.value = '';
search.input();
category.value = 'npc';
category.change();
status.value = 'active';
status.change();
assert.deepEqual(visible(), ['Regel 04', 'Regel 10', 'Regel 16']);
ruleGroup.value = 'Heilung';
ruleGroup.change();
assert.deepEqual(visible(), []);
ruleGroup.value = 'Kampf';
ruleGroup.change();
assert.deepEqual(visible(), ['Regel 04', 'Regel 10', 'Regel 16']);
ruleGroup.value = '';
ruleGroup.change();
status.value = 'all';
status.change();
category.value = 'all';
category.change();
sort.value = 'name-desc';
sort.change();
assert.equal(visible()[0], 'Regel 21');
