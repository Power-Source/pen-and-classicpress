'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync(require.resolve('../assets/admin.js'), 'utf8');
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
