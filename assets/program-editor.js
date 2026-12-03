/* global document, window, fetch, FormData, URL */
'use strict';

(() => {
	const labels = { value: 'Wert oder Quelle', math: 'Rechnen', condition: 'Wenn / sonst', effect: 'Wert verändern', limit: 'Grenze', roll: 'Würfeln', macro: 'Makro' };
	const operand = () => ({ type: 'literal', value: 0 });
	const makeStep = (type, id) => {
		switch (type) {
			case 'value': return { type, operand: operand() };
			case 'math': return { type, operator: 'add', operand: operand(), rounding: 'nearest' };
			case 'condition': return { type, operator: 'eq', operand: operand(), then: [], else: [] };
			case 'effect': return { type, target: '', operator: 'set' };
			case 'limit': return { type, min: 0, max: null };
			case 'roll': return { type, expression: 'W6' };
			case 'macro': return { type, id };
		}
		throw new Error('Unbekannter Baustein');
	};
	const node = (tag, text, attrs = {}) => {
		const el = document.createElement(tag);
		if (text !== null) el.textContent = text;
		Object.entries(attrs).forEach(([key, value]) => el.setAttribute(key, value));
		return el;
	};
	const button = (text, action) => {
		const el = node('button', text, { type: 'button' });
		el.addEventListener('click', action);
		return el;
	};
	function start(root) {
		const config = JSON.parse(root.dataset.programConfig);
		const program = config.program;
		const app = root.querySelector('[data-program-app]');
		let drag = null, dirty = false, changeNumber = 0, pending = false, previewToken = '';
		const changed = () => { dirty = true; changeNumber++; previewToken = ''; execute.disabled = true; };
		root.addEventListener('input', changed);
		root.addEventListener('change', changed);
		window.addEventListener('beforeunload', (event) => {
			if (dirty) { event.preventDefault(); event.returnValue = ''; }
		});
		const edit = node('div', null, { class: 'pspp-physics-workspace' });
		const canvas = node('div', null);
		const palette = node('aside', null, { class: 'pspp-trigger-palette' });
		const feedback = node('p', '', { role: 'status', 'aria-live': 'polite' });
		const output = node('pre', '', { 'aria-label': 'Vorschauergebnis' });
		const execute = button('Vorschau verbindlich übernehmen', () => request('execute_program'));
		execute.disabled = true;
		const sources = node('datalist', null, { id: `pspp-program-sources-${config.universe}` });
		Object.values(config.index.fields).forEach((field) => {
			['actor', 'target'].forEach((role) => sources.append(node('option', field.label, { value: `${role}:${field.id}` })));
		});
		Object.entries(config.index.items).forEach(([id, item]) => {
			Object.keys(item.properties).forEach((name) => sources.append(node('option', `${item.name}: ${name}`, { value: `item:${id}:property:${name}` })));
			item.tags.forEach((tag) => sources.append(node('option', `${item.name}: ${tag}`, { value: `item:${id}:tag:${tag}` })));
		});
		Object.entries(config.index.npcs).forEach(([id, npc]) => {
			npc.values.forEach((entry) => sources.append(node('option', `${npc.name}: ${entry.label}`, { value: `npc:${id}:value:${entry.label}` })));
			npc.tags.forEach((tag) => sources.append(node('option', `${npc.name}: ${tag}`, { value: `npc:${id}:tag:${tag}` })));
		});
		const text = (label, value, change, attrs = {}) => {
			const wrap = node('label', `${label} `);
			const input = node('input', null, Object.assign({ type: 'text' }, attrs));
			input.value = value;
			input.addEventListener('input', () => change(input.value));
			wrap.append(input);
			return wrap;
		};
		const select = (label, value, options, change) => {
			const wrap = node('label', `${label} `);
			const input = node('select', null);
			Object.entries(options).forEach(([key, caption]) => input.append(node('option', caption, { value: key })));
			input.value = value;
			input.addEventListener('change', () => change(input.value));
			wrap.append(input);
			return wrap;
		};
		const number = (label, value, change, nullable = false) => text(label, value === null ? '' : String(value), (v) => {
			change(nullable && v === '' ? null : (/^-?\d+$/.test(v) ? Number(v) : v));
		}, { type: 'number', step: '1' });
		canvas.append(text('Titel', program.name, (v) => { program.name = v; }, { required: 'required' }));
		const descriptionLabel = node('label', 'Beschreibung ');
		const description = node('textarea', null, { required: 'required' });
		description.value = program.description;
		description.addEventListener('input', () => { program.description = description.value; });
		descriptionLabel.append(description); canvas.append(descriptionLabel);
		const steps = node('div', null); canvas.append(steps);
		const render = () => {
			changed();
			steps.replaceChildren();
			function list(items, title) {
				const area = node('section', null, { class: 'pspp-program-list' });
				if (title) area.append(node('strong', title));
				area.addEventListener('dragover', (event) => { event.preventDefault(); event.stopPropagation(); });
				area.addEventListener('drop', (event) => {
					event.preventDefault(); event.stopPropagation();
					if (!drag) return;
					if (drag.list === items && items.includes(drag.step)) items.splice(items.indexOf(drag.step), 1);
					else if (drag.list) {
						if (drag.step.type === 'condition' && contains(drag.step, items)) return;
						drag.list.splice(drag.list.indexOf(drag.step), 1);
					}
					items.push(drag.step); drag = null; render();
				});
				items.forEach((step, index) => {
					const card = node('div', null, { class: 'pspp-program-step', draggable: 'true' });
					card.addEventListener('dragstart', (event) => { event.stopPropagation(); drag = { list: items, step }; event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', step.type); });
					card.addEventListener('dragend', () => { drag = null; });
					card.addEventListener('dragover', (event) => { event.preventDefault(); event.stopPropagation(); });
					card.addEventListener('drop', (event) => {
						event.preventDefault(); event.stopPropagation();
						if (!drag || drag.step === step || (drag.step.type === 'condition' && contains(drag.step, items))) return;
						if (drag.list) drag.list.splice(drag.list.indexOf(drag.step), 1);
						items.splice(items.indexOf(step), 0, drag.step); drag = null; render();
					});
					card.append(node('strong', `${index + 1}. ${labels[step.type]}`));
					card.append(button('↑', () => { if (index) { [items[index - 1], items[index]] = [items[index], items[index - 1]]; render(); } }));
					card.append(button('↓', () => { if (index + 1 < items.length) { [items[index + 1], items[index]] = [items[index], items[index + 1]]; render(); } }));
					card.append(button('Entfernen', () => { items.splice(index, 1); render(); }));
					if (step.operand) {
						const kind = step.operand.type === 'source' ? 'source' : typeof step.operand.value;
						card.append(select('Quelle', kind, { number: 'Zahl', string: 'Text', boolean: 'Ja / Nein', source: 'Quelle' }, (v) => {
							step.operand.type = v === 'source' ? 'source' : 'literal';
							step.operand.value = v === 'number' ? 0 : v === 'boolean' ? false : '';
							render();
						}));
						if (kind === 'number') card.append(number('Wert', step.operand.value, (v) => { step.operand.value = v; }));
						else if (kind === 'boolean') card.append(select('Wert', String(step.operand.value), { true: 'Ja', false: 'Nein' }, (v) => { step.operand.value = v === 'true'; }));
						else if (kind === 'string') card.append(text('Wert', step.operand.value, (v) => { step.operand.value = v; }));
						else card.append(text('Quellenschlüssel', step.operand.value, (v) => { step.operand.value = v; }, { list: sources.id }));
					}
					if (step.type === 'math') {
						card.append(select('Rechenart', step.operator, { add: '+', subtract: '−', multiply: '×', divide: '÷' }, (v) => { step.operator = v; }));
						card.append(select('Rundung', step.rounding, { down: 'Abwärts', nearest: 'Nächste Zahl', up: 'Aufwärts' }, (v) => { step.rounding = v; }));
					}
					if (step.type === 'condition') {
						card.append(select('Vergleich', step.operator, { eq: '=', neq: '≠', gt: '>', gte: '≥', lt: '<', lte: '≤' }, (v) => { step.operator = v; }));
						card.append(list(step.then, 'Wenn erfüllt'), list(step.else, 'Sonst'));
					}
					if (step.type === 'effect') {
						card.append(text('Zielschlüssel', step.target, (v) => { step.target = v; }, { list: sources.id }));
						card.append(select('Wirkung', step.operator, { set: 'Setzen', add: 'Addieren', subtract: 'Abziehen' }, (v) => { step.operator = v; }));
					}
					if (step.type === 'limit') {
						card.append(number('Minimum', step.min, (v) => { step.min = v; }, true), number('Maximum', step.max, (v) => { step.max = v; }, true));
					}
					if (step.type === 'roll') card.append(text('Würfel', step.expression, (v) => { step.expression = v; }));
					if (step.type === 'macro') card.append(node('span', config.programs[step.id] ? ` ${config.programs[step.id].name}` : ` ${step.id} (nicht verfügbar)`));
					area.append(card);
				});
				return area;
			}
			steps.append(list(program.steps, 'Ablauf'));
		};
		const contains = (step, target) => step.then === target || step.else === target ||
			[...step.then, ...step.else].some((child) => child.type === 'condition' && contains(child, target));
		palette.append(node('h4', 'Bausteine'));
		const addPalette = (caption, step) => {
			const item = button(caption, () => { program.steps.push(structuredClone(step)); render(); });
			item.draggable = true;
			item.addEventListener('dragstart', (event) => { drag = { step: structuredClone(step), list: null }; event.dataTransfer.setData('text/plain', step.type); });
			item.addEventListener('dragend', () => { drag = null; });
			palette.append(item);
		};
		Object.entries(labels).filter(([type]) => type !== 'macro').forEach(([type, caption]) => addPalette(caption, makeStep(type)));
		palette.append(node('h4', 'Gespeicherte Makros'));
		Object.entries(config.programs).forEach(([id, saved]) => addPalette(saved.name, makeStep('macro', id)));
		const examples = node('details', null);
		examples.append(node('summary', 'Beispielwerte für die Vorschau'));
		examples.append(node('p', 'Nur Testdaten als JSON: Quellen unter „facts“, veränderliche Ziele unter „state“. Keine echten Spielstände.'));
		const context = node('textarea', null, { rows: '6', 'aria-label': 'Beispielwerte' });
		context.value = '{\n  "facts": {},\n  "state": {}\n}'; examples.append(context);
		let actor = '0', target = '0';
		const characterOptions = { 0: 'Keine Figur', ...config.characters };
		const characters = node('fieldset', null);
		characters.append(node('legend', 'Vorschau mit Universumsfiguren'));
		characters.append(node('p', 'Nur freigegebene Universumsfiguren. Die Vorschau verändert noch keinen Spielstand. Gegenstands- und NPC-Quellen sind hier noch nicht angeschlossen.'));
		characters.append(select('Handelnde Figur', actor, characterOptions, (v) => { actor = v; }),
			select('Betroffene Figur', target, characterOptions, (v) => { target = v; }));
		const request = async (operation) => {
			if (pending) return;
			pending = true;
			const submittedChange = changeNumber;
			const executionToken = previewToken;
			previewToken = ''; execute.disabled = true;
			feedback.textContent = ''; output.textContent = '';
			const form = new FormData();
			Object.entries({ action: 'pspp_physics_program', campaign_id: config.universe, _wpnonce: config.nonce,
				pspp_scope_epoch: config.epoch, universe_revision: config.revision, program_id: config.id,
				program_operation: operation, program: JSON.stringify(program), context: context.value,
				program_actor: actor, program_target: target, program_preview_token: executionToken }).forEach(([key, value]) => form.append(key, value));
			try {
				const response = await fetch(config.url, { method: 'POST', credentials: 'same-origin', body: form });
				const result = await response.json();
				if (!result.success) { feedback.textContent = `${result.data.message}${result.data.path ? ` (${result.data.path})` : ''}`; return; }
				if (operation === 'save') {
					config.id = result.data.id; config.revision = result.data.revision;
					if (submittedChange === changeNumber) {
						dirty = false;
						feedback.textContent = 'Makro gespeichert. Andere geöffnete Formulare benötigen einen Seitenneuladevorgang.';
					} else {
						feedback.textContent = 'Makro gespeichert; spätere Änderungen im Editor sind noch nicht gespeichert.';
					}
					const url = new URL(window.location.href); url.searchParams.set('pspp_program', config.id); url.hash = 'pspp-program-editor';
					window.history.replaceState(null, '', url);
				} else if (operation === 'execute_program') {
					feedback.textContent = 'Die Vorschau wurde verbindlich übernommen und protokolliert.';
				} else {
					const data = operation === 'prepare_execution' ? result.data.result : result.data;
					if (operation === 'prepare_execution' && submittedChange === changeNumber) {
						previewToken = result.data.token; execute.disabled = false;
					}
					feedback.textContent = 'Vorschau abgeschlossen. Es wurden keine Spielstände verändert.';
					output.textContent = JSON.stringify({ Ergebnis: data.value, Zustand: data.state, Ablauf: data.trace }, null, 2);
				}
			} catch (error) { feedback.textContent = 'Die Antwort konnte nicht empfangen werden. Prüfe vor erneutem Speichern den gespeicherten Stand.'; }
			finally { pending = false; }
		};
		characters.append(button('Figurenvorschau', () => request('preview_characters')));
		characters.append(button('Verbindliche Vorschau vorbereiten', () => request('prepare_execution')), execute);
		canvas.append(characters, examples, button('Vorschau mit Beispielwerten', () => request('preview')), button('Makro speichern', () => request('save')), feedback, output, sources);
		edit.append(canvas, palette); app.append(edit); render(); dirty = false;
	}
	document.querySelectorAll('[data-program-editor]').forEach(start);
})();
