'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync(require.resolve('../assets/admin.js'), 'utf8');
const packStart = source.indexOf('const psppPackPhysicsRows =');
const packEnd = source.indexOf('\nconst openRuleAnchor', packStart);
assert.ok(packStart >= 0 && packEnd > packStart);
const packRows = vm.runInNewContext(source.slice(packStart, packEnd) + '\npsppPackPhysicsRows');
const payload = new FormData();
payload.set('physics_formula[name]', 'Große Regel');
payload.set('physics_formula_complete', 'complete');
for (let index = 0; index < 150; index++) {
	payload.set(`physics_formula[terms][${index}][value]`, index === 149 ? 'Ende \\ "Ä"' : String(index));
	payload.set(`physics_formula[terms][${index}][type]`, 'constant');
}
for (let index = 0; index < 70; index++) payload.set(`physics_formula[effects][${index}][field]`, String(index));
packRows(payload);
assert.equal(Array.from(payload.keys()).length, 3);
const packed = JSON.parse(payload.get('physics_formula_rows'));
assert.equal(packed.terms.length, 150);
assert.equal(packed.terms[149].value, 'Ende \\ "Ä"');
assert.equal(packed.effects.length, 70);
assert.equal(payload.get('physics_formula_complete'), 'complete');
const start = source.indexOf("document.querySelectorAll('[data-physics-tag]')");
const end = source.indexOf("document.querySelectorAll('[data-physics-new]')", start);
assert.ok(start >= 0 && end > start);

const fields = Object.fromEntries(['tags', 'any_tags', 'exclude_tags'].map(name => [name, {
	value: '', events: [], focused: false,
	dispatchEvent(event) { this.events.push(event.type); },
	focus() { this.focused = true; }
}]));
const target = { value: 'tags' };
const form = {
	querySelector() { return target; },
	elements: { namedItem(name) { return fields[name.match(/^physics_trigger\[(\w+)\]$/)[1]]; } }
};
const button = {
	hidden: true, dataset: { physicsTag: 'Aktion' },
	closest() { return form; },
	addEventListener(type, handler) { this[type] = handler; }
};
vm.runInNewContext(source.slice(start, end), {
	document: { querySelectorAll() { return [button]; } },
	Event: class { constructor(type) { this.type = type; } }
});
assert.equal(button.hidden, false);
for (const name of ['tags', 'any_tags', 'exclude_tags']) {
	target.value = name;
	button.click();
	button.click();
	assert.equal(fields[name].value, 'Aktion');
	assert.equal(fields[name].focused, true);
	assert.deepEqual(fields[name].events, ['input', 'input']);
}

const searchStart = source.indexOf("const search = palette.querySelector('[data-physics-palette-search]');");
const searchEnd = source.indexOf("\n\tpalette.querySelectorAll('[data-physics-palette-field]", searchStart);
assert.ok(searchStart >= 0 && searchEnd > searchStart);
const search = { value: '', addEventListener(type, handler) { this[type] = handler; } };
const wrap = { hidden: true };
const noResults = { hidden: true };
const group = (title, names) => ({
	hidden: false, open: false, buttons: names.map(textContent => ({ textContent, hidden: false })),
	querySelector() { return { textContent: title }; },
	querySelectorAll() { return this.buttons; }
});
const groups = [group('Universum · Figurenwerte', ['Stärke', 'Leben']), group('Bestiarium · Zahlenquelle', ['Zahlenwert'])];
const palette = {
	querySelector(selector) {
		return { '[data-physics-palette-search]': search, '[data-physics-palette-search-wrap]': wrap,
			'[data-physics-palette-no-results]': noResults }[selector];
	},
	querySelectorAll() { return groups; }
};
vm.runInNewContext(source.slice(searchStart, searchEnd), { palette });
assert.equal(wrap.hidden, false);
search.value = 'stärke';
search.input();
assert.equal(groups[0].hidden, false);
assert.equal(groups[0].open, true);
assert.equal(groups[0].buttons[1].hidden, true);
assert.equal(groups[1].hidden, true);
search.value = 'bestiarium';
search.input();
assert.equal(groups[1].hidden, false);
assert.equal(groups[1].buttons[0].hidden, false);
search.value = 'unbekannt';
search.input();
assert.equal(noResults.hidden, false);
search.value = '';
search.input();
assert.equal(noResults.hidden, true);
assert.ok(groups.every(item => !item.hidden && item.buttons.every(button => !button.hidden)));

const effectStart = source.indexOf("palette.querySelectorAll('[data-physics-palette-effect]')");
const effectEnd = source.indexOf('\n\tconst validate =', effectStart);
assert.ok(effectStart >= 0 && effectEnd > effectStart);
const effectButton = {
	hidden: true, dataset: { physicsPaletteEffect: 'add' },
	hasAttribute(name) { return name === 'data-physics-palette-bounds' && this.bounds; },
	addEventListener(type, handler) { this[type] = handler; }
};
const field = { required: false, focus() { this.focused = true; } };
const role = { value: 'actor' };
const effectSource = { value: 'constant' };
const operator = { value: 'subtract', dispatchEvent(event) { this.event = event.type; } };
const bounds = { open: false };
const effect = {
	setAttribute(name) { this.preset = name; },
	querySelector(selector) {
		return { '[name$="[field]"]': field, '[name$="[role]"]': role,
			'[name$="[source]"]': effectSource, '[name$="[operator]"]': operator, '[data-physics-effect-bounds]': bounds }[selector];
	}
};
const add = { disabled: false, click() { this.clicked = true; } };
const feedback = { textContent: '', dataset: { effectLimit: 'Limit' } };
const step = {
	querySelector(selector) { return selector === '[data-physics-add="effect"]' ? add : effect; },
	querySelectorAll() { return [effect]; }
};
const effectPalette = {
	querySelectorAll() { return [effectButton]; },
	querySelector() { return feedback; }
};
vm.runInNewContext(source.slice(effectStart, effectEnd), {
	palette: effectPalette, steps: [null, null, null, step],
	Event: class { constructor(type) { this.type = type; } }
});
effectButton.click();
assert.equal(add.clicked, true);
assert.equal(effect.preset, 'data-physics-preset-effect');
assert.equal(field.required, true);
assert.equal(field.focused, true);
assert.equal(role.value, 'target');
assert.equal(effectSource.value, 'result');
assert.equal(operator.value, 'add');
assert.equal(operator.event, 'change');
effectButton.bounds = true;
effectButton.click();
assert.equal(bounds.open, true);
assert.equal(effect.preset, 'data-physics-bound-preset');
add.disabled = true;
effectButton.click();
assert.equal(feedback.textContent, 'Limit');
