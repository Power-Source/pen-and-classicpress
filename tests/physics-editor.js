'use strict';

const assert = require('node:assert/strict');
const { parseText, modelError, remapPlaceholders } = require('../assets/physics-editor.js');

const allowed = {
	root: { ausloeser: ['', 'item_use'], wuerfelsichtbarkeit: ['gm'], status: ['draft', 'active'], global: ['', 'yes', 'no'], ausgabesichtbarkeit: ['gm', 'group', 'actor', 'target'] },
	condition: { operator: ['always', 'gte', 'lte'] },
	berechnung: { operator: ['add', 'divide'], art: ['constant', 'actor_field', 'dice'], feld: ['', 'field-id'], slot: [''], rundung: ['nearest'] },
	wirkungen: { rolle: ['actor'], feld: ['', 'field-id'], operator: ['add'], quelle: ['result'], bezug: ['current'], rundung: ['nearest'] },
	dice: ['6'], triggerEvents: { item_use: 'item_use' }
};
const model = {
	name: 'Test', beschreibung: 'Regel', kategorie: 'Kampf', ausloeser: '', wuerfelsichtbarkeit: 'gm', status: 'draft', global: '', ausgabetext: '', ausgabesichtbarkeit: 'gm',
	bedingung: { operator: 'always', wert: '0' },
	berechnung: [{ operator: 'add', art: 'constant', wert: '5', feld: '', slot: '', rundung: 'nearest', kommentar: '  Test <tag>\n' }],
	wirkungen: []
};
assert.deepEqual(parseText(JSON.stringify(model)), model);
assert.equal(modelError(model, allowed), null);
const longCategory = structuredClone(model);
longCategory.kategorie = 'ä'.repeat(41);
assert.deepEqual(modelError(longCategory, allowed), ['value', 'kategorie']);
assert.throws(() => parseText('{"name":"a","name":"b"}'), /duplicate:name/);
assert.throws(() => parseText('{"row":{"x":"a","x":"b"}}'), /duplicate:x/);
assert.throws(() => parseText('{"name": process.exit()}'), SyntaxError);
const unknown = structuredClone(model);
unknown.berechnung[0].art = 'execute';
assert.deepEqual(modelError(unknown, allowed), ['value', 'berechnung[1].art']);
const missing = structuredClone(model);
delete missing.berechnung[0].kommentar;
assert.deepEqual(modelError(missing, allowed), ['shape', 'berechnung[1].kommentar']);
const zero = structuredClone(model);
zero.berechnung[0].operator = 'divide';
zero.berechnung[0].wert = '0';
assert.deepEqual(modelError(zero, allowed), ['value', 'berechnung[1].wert (Division durch null)']);
const stale = structuredClone(model);
stale.berechnung[0].art = 'actor_field';
stale.berechnung[0].feld = 'missing-id';
assert.deepEqual(modelError(stale, allowed), ['value', 'berechnung[1].feld']);
const die = structuredClone(model);
die.berechnung[0].art = 'dice';
die.berechnung[0].wert = 'W20';
assert.deepEqual(modelError(die, allowed), ['value', 'berechnung[1].wert (W20)']);
const active = structuredClone(model);
active.status = 'active';
assert.deepEqual(modelError(active, allowed), ['value', 'wirkungen']);
const automatic = structuredClone(model);
automatic.status = 'active';
automatic.ausloeser = 'item_use';
automatic.wirkungen.push({ rolle: 'actor', feld: 'field-id', operator: 'add', quelle: 'result', betrag: '0', bezug: 'current', rundung: 'nearest', kommentar: '', untergrenze: '', obergrenze: '' });
automatic.berechnung[0].art = 'actor_field';
automatic.berechnung[0].feld = 'field-id';
assert.equal(modelError(automatic, allowed), null);
const many = structuredClone(automatic);
many.berechnung = Array.from({ length: 150 }, () => structuredClone(model.berechnung[0]));
many.wirkungen = Array.from({ length: 70 }, () => structuredClone(automatic.wirkungen[0]));
assert.equal(modelError(many, allowed), null);
const bounded = structuredClone(automatic);
bounded.wirkungen[0].untergrenze = '5';
bounded.wirkungen[0].obergrenze = '3';
assert.deepEqual(modelError(bounded, allowed), ['value', 'wirkungen[1].untergrenze']);
automatic.berechnung[0].art = 'variable';
allowed.berechnung.art.push('variable');
assert.deepEqual(modelError(automatic, allowed), ['value', 'berechnung[1].art']);
const oversized = structuredClone(model);
oversized.berechnung[0].kommentar = 'ä'.repeat(1001);
assert.deepEqual(modelError(oversized, allowed), ['value', 'berechnung[1].kommentar']);
const output = structuredClone(model);
output.ausgabetext = '{regel}: {schritt_1} = {ergebnis}';
assert.equal(modelError(output, allowed), null);
output.ausgabetext = '{wirkung_1_nachher}';
assert.deepEqual(modelError(output, allowed), ['value', 'ausgabetext']);
const first = {}, second = {};
assert.equal(remapPlaceholders('{schritt_1} {schritt_2} {wirkung_1_vorher}', [first, second], [second, first], 'schritt'),
	'{schritt_2} {schritt_1} {wirkung_1_vorher}');
assert.equal(remapPlaceholders('{wirkung_1_vorher} {wirkung_2_nachher}', [first, second], [second, first], 'wirkung'),
	'{wirkung_2_vorher} {wirkung_1_nachher}');
assert.equal(remapPlaceholders('{schritt_1} {schritt_2}', [first, second], [second], 'schritt', true),
	'{entfernt_schritt_1} {schritt_1}');
assert.equal(remapPlaceholders('{schritt_1}', [second], [first, second], 'schritt', true), '{schritt_2}');
assert.equal(remapPlaceholders('{wirkung_1_nachher}', [first], [], 'wirkung', true), '{entfernt_wirkung_1_nachher}');
output.ausgabetext = '{ergebnis';
assert.deepEqual(modelError(output, allowed), ['value', 'ausgabetext']);
