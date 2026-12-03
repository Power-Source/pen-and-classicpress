/* global document, window, Event */
'use strict';

(() => {
	const rootFields = {
		name: 'name', beschreibung: 'description', kategorie: 'category', ausloeser: 'trigger',
		wuerfelsichtbarkeit: 'roll_visibility', status: 'status', global: 'global',
		ausgabetext: 'output_text', ausgabesichtbarkeit: 'output_visibility'
	};
	const termFields = {
		operator: 'operator', art: 'type', wert: 'value', feld: 'reference',
		slot: 'slot', rundung: 'rounding', kommentar: 'comment'
	};
	const effectFields = {
		rolle: 'role', feld: 'field', operator: 'operator', quelle: 'source',
		betrag: 'amount', bezug: 'basis', rundung: 'rounding', kommentar: 'comment',
		untergrenze: 'minimum', obergrenze: 'maximum'
	};
	const conditionFields = { operator: 'operator', wert: 'value' };
	const own = (value, key) => Object.prototype.hasOwnProperty.call(value, key);
	const usedTerm = (row) => ['actor_field', 'target_field'].includes(row.art) ? Boolean(row.feld) : Boolean(row.wert.trim());
	function placeholderNames(model) {
		const names = ['regel', 'ergebnis'];
		model.berechnung.filter(usedTerm).forEach((row, index) => names.push(`schritt_${index + 1}`));
		model.wirkungen.filter((row) => row.feld).forEach((row, index) => {
			['vorher', 'nachher', 'aenderung'].forEach((part) => names.push(`wirkung_${index + 1}_${part}`));
		});
		return names;
	}
	function validOutput(text, names) {
		return !/[{}]/.test(text.replace(/\{([a-z0-9_]+)\}/g, (match, name) => names.includes(name) ? '' : match));
	}
	function remapPlaceholders(text, oldRows, newRows, prefix, invalidateRemoved = false) {
		return text.replace(new RegExp(`\\{${prefix}_(\\d+)([^}]*)\\}`, 'g'), (match, number, suffix) => {
			const index = newRows.indexOf(oldRows[Number(number) - 1]);
			return index < 0 ? (invalidateRemoved && oldRows[Number(number) - 1] ? `{entfernt_${prefix}_${number}${suffix}}` : match) : `{${prefix}_${index + 1}${suffix}}`;
		});
	}

	function parseText(text) {
		const result = JSON.parse(text);
		let pos = 0;
		const space = () => { while (/\s/.test(text[pos] || '') && pos < text.length) pos++; };
		const string = () => {
			const start = pos++;
			while (pos < text.length) {
				if (text[pos] === '\\') { pos += 2; continue; }
				if (text[pos++] === '"') return JSON.parse(text.slice(start, pos));
			}
		};
		const value = () => {
			space();
			if (text[pos] === '{') {
				pos++; space();
				const keys = new Set();
				while (text[pos] !== '}') {
					const key = string();
					if (keys.has(key)) throw new Error(`duplicate:${key}`);
					keys.add(key);
					space(); pos++; value(); space();
					if (text[pos] !== ',') break;
					pos++; space();
				}
				pos++;
			} else if (text[pos] === '[') {
				pos++; space();
				while (text[pos] !== ']') {
					value(); space();
					if (text[pos] !== ',') break;
					pos++; space();
				}
				pos++;
			} else if (text[pos] === '"') {
				string();
			} else {
				while (pos < text.length && !/[\s,\]}]/.test(text[pos])) pos++;
			}
			space();
		};
		value();
		return result;
	}

	function shape(object, fields, path) {
		if (!object || typeof object !== 'object' || Array.isArray(object)) return path;
		const keys = Object.keys(object);
		const expected = Object.keys(fields);
		const unknown = keys.find((key) => !own(fields, key));
		if (unknown) return `${path}.${unknown}`;
		const missing = expected.find((key) => !own(object, key) || typeof object[key] !== 'string');
		return missing ? `${path}.${missing}` : '';
	}

	function modelError(model, allowed) {
		if (!model || typeof model !== 'object' || Array.isArray(model)) return ['shape', 'Regel'];
		const allowedRoot = { ...rootFields, bedingung: 1, berechnung: 1, wirkungen: 1 };
		const unknown = Object.keys(model).find((key) => !own(allowedRoot, key));
		if (unknown) return ['shape', unknown];
		for (const key of Object.keys(rootFields)) {
			if (!own(model, key) || typeof model[key] !== 'string') return ['shape', key];
			if (allowed.root[key] && !allowed.root[key].includes(model[key])) return ['value', key];
		}
		const textFits = (text, limit) => {
			if (text.includes('\0') || text.includes('\r')) return false;
			for (const character of text) {
				const code = character.codePointAt(0);
				if (code >= 0xd800 && code <= 0xdfff) return false;
			}
			return new TextEncoder().encode(text).length <= limit;
		};
		if (!model.name.trim() || model.name.includes('\n') || !textFits(model.name, 200)) return ['value', 'name'];
		if (!model.beschreibung.trim() || !textFits(model.beschreibung, 2000)) return ['value', 'beschreibung'];
		if (model.kategorie.includes('\n') || !textFits(model.kategorie, 80)) return ['value', 'kategorie'];
		let error = shape(model.bedingung, conditionFields, 'bedingung');
		if (error) return ['shape', error];
		if (!allowed.condition.operator.includes(model.bedingung.operator)) return ['value', 'bedingung.operator'];
		const integer = (value) => /^-?(0|[1-9][0-9]{0,6})$/.test(value) && Math.abs(Number(value)) <= 1000000;
		if (model.bedingung.operator !== 'always' && !integer(model.bedingung.wert)) return ['value', 'bedingung.wert'];
		for (const [key, fields] of [['berechnung', termFields], ['wirkungen', effectFields]]) {
			if (!Array.isArray(model[key])) return ['shape', key];
			let used = 0;
			let diceCount = 0;
			for (let i = 0; i < model[key].length; i++) {
				const row = model[key][i];
				const path = `${key}[${i + 1}]`;
				error = shape(row, fields, path);
				if (error) return ['shape', error];
				for (const field of Object.keys(fields)) {
					if (allowed[key][field] && !allowed[key][field].includes(row[field])) return ['value', `${path}.${field}`];
				}
				if (!textFits(row.kommentar, 2000)) return ['value', `${path}.kommentar`];
				if (key === 'berechnung' && (row.wert.includes('\n') || !textFits(row.wert, 200))) return ['value', `${path}.wert`];
				if (key === 'berechnung' && row.operator === 'divide' && row.art === 'constant' && /^-?0+$/.test(row.wert.trim())) {
					return ['value', `${path}.wert (Division durch null)`];
				}
				if (key === 'berechnung' && row.kommentar && !row.wert && !row.feld) return ['value', `${path}.kommentar`];
				if (key === 'wirkungen' && row.kommentar && !row.feld) return ['value', `${path}.kommentar`];
				if (key === 'wirkungen') {
					if (!integer(row.betrag)) return ['value', `${path}.betrag`];
					if (row.untergrenze && !integer(row.untergrenze)) return ['value', `${path}.untergrenze`];
					if (row.obergrenze && !integer(row.obergrenze)) return ['value', `${path}.obergrenze`];
					if ((row.untergrenze || row.obergrenze) && !row.feld) return ['value', `${path}.feld`];
					if (row.untergrenze && row.obergrenze && Number(row.untergrenze) > Number(row.obergrenze)) return ['value', `${path}.untergrenze`];
					if (row.feld) used++;
					continue;
				}
				const field = ['actor_field', 'target_field'].includes(row.art);
				const item = ['actor_item', 'target_item'].includes(row.art);
				if (field && !row.feld) return ['value', `${path}.feld`];
				if (item && !row.slot) return ['value', `${path}.slot`];
				if ((item || ['used_item', 'npc_value'].includes(row.art)) && !row.wert.trim()) return ['value', `${path}.wert`];
				if (!field && !item && !row.wert.trim()) continue;
				if (row.art === 'constant' && !integer(row.wert.trim())) return ['value', `${path}.wert`];
				if (row.art === 'dice') {
					const match = row.wert.replace(/[ \t]/g, '').match(/^((?:[1-9]\d{0,2})?[wWdD](?:100|20|12|10|8|6|4)(?:\+(?:[1-9]\d{0,2})?[wWdD](?:100|20|12|10|8|6|4))*)([+-]\d{1,7})?$/);
					if (!match || Math.abs(Number(match[2] || 0)) > 1000000) return ['value', `${path}.wert`];
					const groups = match[1].split('+');
					if (groups.length > 10) return ['value', `${path}.wert`];
					for (const group of groups) {
						const die = group.match(/^([1-9]\d{0,2})?[wWdD](\d+)$/);
						if (!allowed.dice.includes(die[2])) return ['value', `${path}.wert (W${die[2]})`];
						diceCount += Number(die[1] || 1);
					}
					if (diceCount > 100) return ['value', `${path}.wert`];
				}
				used++;
			}
			if (key === 'berechnung' && !used) return ['value', 'berechnung'];
			if (key === 'wirkungen' && !used &&
				(model.status === 'active' || model.ausloeser || model.bedingung.operator !== 'always')) return ['value', 'wirkungen'];
		}
		if (!textFits(model.ausgabetext, 2000) || !validOutput(model.ausgabetext, placeholderNames(model))) return ['value', 'ausgabetext'];
		if (model.status === 'active' && model.ausloeser) {
			if (model.ausgabetext.trim() && model.ausgabesichtbarkeit === 'target') return ['value', 'ausgabesichtbarkeit'];
			const event = allowed.triggerEvents[model.ausloeser];
			const npc = ['npc_decision', 'npc_success', 'npc_failure'].includes(event);
			if (!npc && event !== 'item_use') return ['value', 'ausloeser'];
			const types = npc ? ['constant', 'dice', 'actor_field', 'actor_item', 'npc_value'] :
				['constant', 'dice', 'actor_field', 'actor_item', 'used_item'];
			const isUsed = usedTerm;
			const activeTerms = model.berechnung.filter(isUsed);
			const incompatible = model.berechnung.findIndex((row) =>
				isUsed(row) && !types.includes(row.art));
			if (incompatible !== -1) return ['value', `berechnung[${incompatible + 1}].art`];
			const npcValues = new Set(activeTerms.filter((row) => row.art === 'npc_value').map((row) => row.wert.trim()));
			if (npcValues.size > 1) return ['value', 'berechnung (verschiedene Bestiariumswerte)'];
			const target = model.wirkungen.findIndex((row) => row.feld && row.rolle !== 'actor');
			if (target !== -1) return ['value', `wirkungen[${target + 1}].rolle`];
		}
		return null;
	}

	function start(wizard) {
		const editor = wizard.querySelector('[data-physics-code]');
		if (!editor) return;
		const form = wizard.closest('form');
		const steps = Array.from(wizard.querySelectorAll('[data-physics-step]'));
		const input = editor.querySelector('[data-physics-code-input]');
		const feedback = editor.querySelector('[data-physics-code-feedback]');
		const suggestions = editor.querySelector('[data-physics-code-suggestions]');
		const originalNoValidate = form.noValidate;
		let dirty = false;
		let applying = false;
		const element = (container, name) => container.querySelector(`[name$="[${name}]"]`);
		const readFields = (container, fields) => Object.fromEntries(
			Object.entries(fields).map(([key, name]) => [key, element(container, name).value])
		);
		const writeFields = (container, fields, values) => {
			Object.entries(fields).forEach(([key, name]) => {
				const control = element(container, name);
				control.value = values[key];
				control.dispatchEvent(new Event('input', { bubbles: true }));
				control.dispatchEvent(new Event('change', { bubbles: true }));
			});
		};
		const rows = (selector) => Array.from(wizard.querySelectorAll(selector)).filter((row) => !row.hidden);
		const read = () => {
			const root = readFields(wizard, rootFields);
			root.bedingung = readFields(steps[2], conditionFields);
			root.berechnung = rows('[data-physics-term]').map((row) => readFields(row, termFields));
			root.wirkungen = rows('[data-physics-effect]').map((row) => readFields(row, effectFields));
			return root;
		};
		const output = element(wizard, 'output_text');
		const global = element(wizard, 'global');
		const globalBlock = wizard.querySelector('[data-physics-global-block]');
		const globalButton = form.querySelector('[data-physics-palette-global]');
		const removeGlobal = globalBlock.querySelector('[data-physics-global-remove]');
		const setGlobalVisible = (visible) => {
			globalBlock.hidden = !visible;
			globalButton.setAttribute('aria-pressed', String(visible));
		};
		globalButton.hidden = false;
		removeGlobal.hidden = false;
		setGlobalVisible(Boolean(global.value));
		globalButton.addEventListener('click', () => {
			setGlobalVisible(true);
			global.focus();
		});
		removeGlobal.addEventListener('click', () => {
			global.value = '';
			setGlobalVisible(false);
			global.dispatchEvent(new Event('change', { bubbles: true }));
			globalButton.focus();
		});
		const outputBlock = wizard.querySelector('[data-physics-output-block]');
		const outputButton = form.querySelector('[data-physics-palette-output]');
		const removeOutput = outputBlock.querySelector('[data-physics-output-remove]');
		const setOutputVisible = (visible) => {
			outputBlock.hidden = !visible;
			outputButton.setAttribute('aria-pressed', String(visible));
		};
		outputButton.hidden = false;
		removeOutput.hidden = false;
		setOutputVisible(Boolean(output.value.trim()));
		outputButton.addEventListener('click', () => {
			setOutputVisible(true);
			output.focus();
		});
		removeOutput.addEventListener('click', () => {
			if (output.value && !window.confirm(removeOutput.dataset.confirm)) return;
			output.value = '';
			element(wizard, 'output_visibility').value = 'gm';
			setOutputVisible(false);
			output.dispatchEvent(new Event('input', { bubbles: true }));
			outputButton.focus();
		});
		const palette = form.querySelector('[data-physics-palette]');
		const draggable = palette.querySelectorAll('[data-physics-palette-field], [data-physics-palette-die], [data-physics-palette-operator], [data-physics-palette-source], [data-physics-palette-trigger], [data-physics-palette-effect], [data-physics-palette-global], [data-physics-palette-output]');
		let dragged = null;
		draggable.forEach((button) => {
			button.draggable = true;
			button.addEventListener('dragstart', (event) => {
				dragged = button;
				event.dataTransfer.effectAllowed = 'copy';
				event.dataTransfer.setData('text/plain', button.textContent);
			});
			button.addEventListener('dragend', () => { dragged = null; });
		});
		wizard.addEventListener('dragover', (event) => {
			if (dragged) { event.preventDefault(); event.dataTransfer.dropEffect = 'copy'; }
		});
		wizard.addEventListener('drop', (event) => {
			if (!dragged) return;
			event.preventDefault();
			const target = event.target.closest('[data-physics-term], [data-physics-effect]');
			const bounds = target && target.getBoundingClientRect();
			const insertBefore = bounds && event.clientY < bounds.top + bounds.height / 2;
			const step = event.target.closest('[data-physics-step]');
			const isEffect = dragged.hasAttribute('data-physics-palette-effect');
			const isTerm = dragged.matches('[data-physics-palette-field], [data-physics-palette-die], [data-physics-palette-operator], [data-physics-palette-source]');
			if ((isTerm || isEffect) && step && step !== steps[isEffect ? 3 : 1]) {
				palette.querySelector('[data-physics-palette-feedback]').textContent = palette.querySelector('[data-physics-palette-feedback]').dataset.dropError;
				dragged = null;
				return;
			}
			dragged.click();
			const inserted = document.activeElement && document.activeElement.closest('[data-physics-term], [data-physics-effect]');
			if (target && inserted && target !== inserted && target.parentElement === inserted.parentElement) {
				moveRow(inserted, insertBefore ? target : target.nextSibling);
			}
			dragged = null;
		});
		const placeholderBox = wizard.querySelector('[data-physics-placeholders]');
		const updatePlaceholders = () => {
			const names = placeholderNames(read());
			placeholderBox.replaceChildren();
			names.forEach((name) => {
				const button = document.createElement('button');
				button.type = 'button';
				button.textContent = `{${name}}`;
				button.addEventListener('click', () => {
					output.setRangeText(`{${name}}`, output.selectionStart, output.selectionEnd, 'end');
					output.dispatchEvent(new Event('input', { bubbles: true }));
					output.focus();
				});
				placeholderBox.append(button, document.createTextNode(' '));
			});
			output.setCustomValidity(validOutput(output.value, names) ? '' : output.dataset.placeholderError);
		};
		let draggedRow = null;
		const orderControls = () => {
			wizard.querySelectorAll('[data-physics-order-controls]').forEach((controls) => { controls.hidden = false; });
		};
		const occupiedRows = (step, selector, term) => Array.from(step.querySelectorAll(selector)).filter((item) =>
			!item.hidden && (term ? usedTerm(readFields(item, termFields)) : Boolean(readFields(item, effectFields).feld)));
		const currentRows = () => ({
			terms: occupiedRows(steps[1], '[data-physics-term]', true),
			effects: occupiedRows(steps[3], '[data-physics-effect]', false)
		});
		let trackedRows = currentRows();
		const syncReferences = () => {
			if (applying) return;
			const current = currentRows();
			output.value = remapPlaceholders(output.value, trackedRows.terms, current.terms, 'schritt', true);
			output.value = remapPlaceholders(output.value, trackedRows.effects, current.effects, 'wirkung', true);
			trackedRows = current;
		};
		wizard.addEventListener('input', syncReferences);
		wizard.addEventListener('change', syncReferences);
		const moveRow = (row, before) => {
			const step = row.parentElement;
			const term = row.hasAttribute('data-physics-term');
			const selector = term ? '[data-physics-term]' : '[data-physics-effect]';
			step.insertBefore(row, before);
			step.querySelectorAll(selector).forEach((item, index) => {
				item.querySelectorAll('[name]').forEach((control) => { control.name = control.name.replace(/\[(terms|effects)\]\[\d+\]/, `[$1][${index}]`); });
				item.querySelector('legend').textContent = item.querySelector('legend').textContent.replace(/\d+$/, String(index + 1));
			});
			wizard.dispatchEvent(new Event('change', { bubbles: true }));
		};
		wizard.addEventListener('click', (event) => {
			const move = event.target.closest('[data-physics-move]');
			if (move) {
				const row = move.closest('[data-physics-term], [data-physics-effect]');
				const selector = row.hasAttribute('data-physics-term') ? '[data-physics-term]' : '[data-physics-effect]';
				const siblings = Array.from(row.parentElement.querySelectorAll(selector)).filter((item) => !item.hidden);
				const index = siblings.indexOf(row);
				const next = move.dataset.physicsMove === 'up' ? siblings[index - 1] : siblings[index + 1];
				if (next) moveRow(row, move.dataset.physicsMove === 'up' ? next : next.nextSibling);
				move.focus();
			}
			if (event.target.closest('[data-physics-add], [data-physics-remove]')) window.queueMicrotask(orderControls);
		});
		wizard.addEventListener('dragstart', (event) => {
			const handle = event.target.closest('[data-physics-drag]');
			if (!handle) return;
			draggedRow = handle.closest('[data-physics-term], [data-physics-effect]');
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData('text/plain', handle.textContent);
		});
		wizard.addEventListener('dragend', () => { draggedRow = null; });
		wizard.addEventListener('dragover', (event) => {
			const row = event.target.closest('[data-physics-term], [data-physics-effect]');
			if (draggedRow && row && row !== draggedRow && row.parentElement === draggedRow.parentElement) {
				event.preventDefault();
				event.dataTransfer.dropEffect = 'move';
			}
		});
		wizard.addEventListener('drop', (event) => {
			const row = event.target.closest('[data-physics-term], [data-physics-effect]');
			if (!draggedRow || !row || row === draggedRow || row.parentElement !== draggedRow.parentElement) return;
			event.preventDefault();
			const bounds = row.getBoundingClientRect();
			moveRow(draggedRow, event.clientY < bounds.top + bounds.height / 2 ? row : row.nextSibling);
			draggedRow = null;
		});
		orderControls();
		const available = (container, fields) => Object.fromEntries(Object.entries(fields).flatMap(([key, name]) => {
			const control = element(container, name);
			if (control.tagName !== 'SELECT') return [];
			return [[key, Array.from(control.options).filter((option) => !option.disabled && !option.hasAttribute('data-physics-unavailable')).map((option) => option.value)]];
		}));
		const allowed = () => ({
			root: available(wizard, rootFields),
			condition: available(steps[2], conditionFields),
			berechnung: available(steps[1].querySelector('[data-physics-term]'), termFields),
			wirkungen: available(steps[3].querySelector('[data-physics-effect]'), effectFields),
			dice: Array.from(form.querySelectorAll('[data-physics-palette-die]')).map((button) => button.dataset.physicsPaletteDie.slice(1)),
			triggerEvents: Object.fromEntries(Array.from(element(wizard, 'trigger').options).map((option) => [option.value, option.dataset.physicsEvent]))
		});
		const lock = (locked) => {
			steps.forEach((step) => { step.inert = locked; });
			form.querySelector('[data-physics-palette]').inert = locked;
			form.noValidate = locked || originalNoValidate;
		};
		const check = () => {
			if (input.value.length > 131072) return { error: editor.dataset.tooLarge };
			let model;
			try { model = parseText(input.value); }
			catch (error) {
				const position = error.message.match(/position (\d+)/);
				const line = position ? ` (${editor.dataset.line} ${input.value.slice(0, Number(position[1])).split('\n').length})` : '';
				return { error: error.message.startsWith('duplicate:') ?
					`${editor.dataset.duplicateKey} ${error.message.slice(10)}` : editor.dataset.invalidJson + line };
			}
			const problem = modelError(model, allowed());
			if (problem) return { error: `${problem[0] === 'shape' ? editor.dataset.invalidShape : editor.dataset.invalidValue} ${problem[1]}` };
			return { model };
		};
		const showCheck = () => {
			const checked = check();
			feedback.textContent = checked.error || editor.dataset.valid;
			input.setAttribute('aria-invalid', String(Boolean(checked.error)));
			return checked;
		};
		const refresh = () => {
			input.value = JSON.stringify(read(), null, 2);
			feedback.textContent = editor.dataset.applied;
			input.setAttribute('aria-invalid', 'false');
			suggestions.replaceChildren();
		};
		const resizeRows = (step, selector, kind, count) => {
			let visible = rows(selector);
			while (visible.length > count) {
				visible[visible.length - 1].querySelector('[data-physics-remove]').click();
				visible = rows(selector);
			}
			while (visible.length < count) {
				const button = step.querySelector(`[data-physics-add="${kind}"]`);
				if (button.disabled) return false;
				button.click();
				const next = rows(selector);
				if (next.length <= visible.length) return false;
				visible = next;
			}
			return true;
		};
		const apply = () => {
			if (!dirty) return true;
			const checked = showCheck();
			if (checked.error) { input.focus(); return false; }
			const model = checked.model;
			applying = true;
			lock(false);
			const resized = resizeRows(steps[1], '[data-physics-term]', 'term', model.berechnung.length) &&
				resizeRows(steps[3], '[data-physics-effect]', 'effect', model.wirkungen.length);
			if (!resized) {
				applying = false;
				lock(true);
				feedback.textContent = editor.dataset.invalidShape;
				input.focus();
				return false;
			}
			writeFields(wizard, rootFields, model);
			setGlobalVisible(Boolean(model.global));
			setOutputVisible(Boolean(model.ausgabetext.trim()));
			writeFields(steps[2], conditionFields, model.bedingung);
			rows('[data-physics-term]').forEach((row, index) => writeFields(row, termFields, model.berechnung[index]));
			rows('[data-physics-effect]').forEach((row, index) => writeFields(row, effectFields, model.wirkungen[index]));
			dirty = false;
			trackedRows = currentRows();
			applying = false;
			lock(false);
			feedback.textContent = editor.dataset.applied;
			suggestions.replaceChildren();
			return true;
		};
		const offer = () => {
			suggestions.replaceChildren();
			const start = input.value.lastIndexOf('\n', input.selectionStart - 1) + 1;
			const end = input.value.indexOf('\n', input.selectionStart);
			const lineEnd = end < 0 ? input.value.length : end;
			const before = input.value.slice(start, input.selectionStart);
			const match = before.match(/^\s*"([^"]+)"\s*:\s*"([^"\\]*)$/);
			if (!match) return;
			const key = match[1];
			const query = match[2].toLocaleLowerCase();
			const controls = [];
			for (const [fields, container] of [[rootFields, wizard], [conditionFields, steps[2]],
				[termFields, steps[1].querySelector('[data-physics-term]')], [effectFields, steps[3].querySelector('[data-physics-effect]')]]) {
				if (own(fields, key)) {
					const control = element(container, fields[key]);
					if (control.tagName === 'SELECT') controls.push(control);
				}
			}
			const seen = new Set();
			controls.forEach((control) => Array.from(control.options).forEach((option) => {
				if (!option.value || option.disabled || option.hasAttribute('data-physics-unavailable') || seen.has(option.value) ||
					!`${option.value} ${option.textContent}`.toLocaleLowerCase().includes(query)) return;
				seen.add(option.value);
				const button = document.createElement('button');
				button.type = 'button';
				button.textContent = `${option.textContent} · ${option.value}`;
				button.addEventListener('click', () => {
					const whole = input.value.slice(start, lineEnd);
					const valueStart = whole.indexOf(':') + 1;
					const suffix = whole.trimEnd().endsWith(',') ? ',' : '';
					input.setRangeText(` ${JSON.stringify(option.value)}${suffix}`, start + valueStart, lineEnd, 'end');
					input.dispatchEvent(new Event('input', { bubbles: true }));
					input.focus();
				});
				suggestions.append(button);
			}));
		};
		input.addEventListener('input', () => {
			dirty = true;
			lock(true);
			showCheck();
			offer();
		});
		input.addEventListener('click', offer);
		input.addEventListener('keyup', offer);
		editor.querySelector('[data-physics-code-apply]').addEventListener('click', apply);
		editor.querySelector('[data-physics-code-reset]').addEventListener('click', () => {
			if (dirty && !window.confirm(editor.dataset.confirmReset)) return;
			dirty = false;
			lock(false);
			refresh();
		});
		editor.addEventListener('toggle', () => {
			if (editor.open && !dirty) refresh();
			else if (!editor.open && dirty && !apply()) editor.open = true;
		});
		form.addEventListener('input', (event) => {
			if (event.target !== input) updatePlaceholders();
			if (!applying && !dirty && event.target !== input && editor.open) refresh();
		});
		form.addEventListener('change', (event) => {
			if (event.target !== input) updatePlaceholders();
			if (!applying && !dirty && event.target !== input && editor.open) refresh();
		});
		wizard.addEventListener('click', (event) => {
			if (event.target.closest('[data-physics-add], [data-physics-remove]')) window.queueMicrotask(updatePlaceholders);
			if (!applying && !dirty && editor.open && event.target.closest('[data-physics-add], [data-physics-remove]')) {
				window.queueMicrotask(() => { if (!dirty) refresh(); });
			}
		});
		form.addEventListener('submit', (event) => {
			if (!apply()) { event.preventDefault(); event.stopImmediatePropagation(); editor.open = true; input.focus(); }
		}, true);
		refresh();
		updatePlaceholders();
		editor.hidden = false;
	}

	if (typeof module !== 'undefined' && module.exports) module.exports = { parseText, modelError, placeholderNames, remapPlaceholders };
	if (typeof document !== 'undefined') document.querySelectorAll('[data-physics-wizard]').forEach(start);
})();
