/* global document, window, fetch, FormData, URL */
'use strict';

(() => {
	const labels = { value: 'Wert oder Quelle', math: 'Rechnen', condition: 'Wenn / sonst', effect: 'Wert verändern', limit: 'Grenze', roll: 'Würfeln', macro: 'Makro', global: 'Globale Regel', event: 'Ereigniswert abfragen' };
	const operand = () => ({ type: 'literal', value: 0 });
	const makeStep = (type, id) => {
		switch (type) {
			case 'value': return { type, operand: operand() };
			case 'math': return { type, operator: 'add', operand: operand(), rounding: 'nearest' };
			case 'condition': return { type, operator: 'eq', operand: operand(), then: [], else: [] };
			case 'effect': return { type, target: '', operator: 'set' };
			case 'limit': return { type, min: 0, max: null };
			case 'roll': return { type, expression: 'W6', mechanic: 'sum', threshold: null };
			case 'macro': return { type, id };
			case 'global': return { type, enabled: true, trigger: '', priority: 'protect' };
			case 'event': return { type, source: 'event', key: '' };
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
		const sourceGroups = [
			{ label: 'Handelnde Figur', options: [] },
			{ label: 'Betroffene Figur', options: [] },
			{ label: 'Gegenstände · nur Beispielvorschau', options: [] },
			{ label: 'Bestiarium · nur Beispielvorschau', options: [] }
		];
		Object.values(config.index.fields).filter((field) => ['number', 'attribute', 'resource'].includes(field.type)).forEach((field) => {
			[['actor', 'Handelnde Figur'], ['target', 'Betroffene Figur']].forEach(([role, caption], index) => {
				sourceGroups[index].options.push([`${role}:${field.id}`, `${caption} · ${field.label}`]);
			});
		});
		Object.entries(config.index.items).forEach(([id, item]) => {
			Object.keys(item.properties).forEach((name) => sourceGroups[2].options.push([`item:${id}:property:${name}`, `${item.name} · Eigenschaft: ${name}`]));
			item.tags.forEach((tag) => sourceGroups[2].options.push([`item:${id}:tag:${tag}`, `${item.name} · Tag: ${tag}`]));
		});
		Object.entries(config.index.npcs).forEach(([id, npc]) => {
			npc.values.forEach((entry) => sourceGroups[3].options.push([`npc:${id}:value:${entry.label}`, `${npc.name} · Wert: ${entry.label}`]));
			npc.tags.forEach((tag) => sourceGroups[3].options.push([`npc:${id}:tag:${tag}`, `${npc.name} · Tag: ${tag}`]));
		});
		sourceGroups.forEach((group) => {
			const counts = new Map();
			group.options.forEach(([, caption]) => counts.set(caption, (counts.get(caption) || 0) + 1));
			group.options.forEach((option) => {
				if (counts.get(option[1]) > 1) option[1] += ` · Kennung ${option[0].split(':')[1]}`;
			});
		});
		const sourceSelector = (label, value, change, target = false) => {
			const container = node('div', null);
			const wrap = node('label', `${label} `);
			const input = node('select', null);
			const groups = target ? sourceGroups.slice(0, 2) : sourceGroups;
			const known = groups.some((group) => group.options.some(([key]) => key === value));
			input.append(node('option', 'Bitte auswählen', { value: '' }));
			groups.forEach((group) => {
				if (!group.options.length) return;
				const options = node('optgroup', null, { label: group.label });
				group.options.forEach(([key, caption]) => options.append(node('option', caption, { value: key })));
				input.append(options);
			});
			const custom = '__pspp_custom_source__';
			input.append(node('option', 'Eigene Quelle für Testdaten', { value: custom }));
			const customLabel = text('Eigener Name', value, (v) => change(v));
			const warning = node('p', 'Diese Quelle ist nicht im aktuellen Katalog. Prüfe, ob die Verknüpfung noch gültig ist.');
			const showCustom = (show) => {
				customLabel.hidden = !show;
				warning.hidden = !show || !/^(actor|target|item|npc):/.test(customLabel.querySelector('input').value);
			};
			input.value = known ? value : value ? custom : '';
			showCustom(Boolean(value) && !known);
			input.addEventListener('change', () => {
				const isCustom = input.value === custom;
				if (isCustom) customLabel.querySelector('input').value = '';
				change(isCustom ? '' : input.value);
				showCustom(isCustom);
			});
			customLabel.querySelector('input').addEventListener('input', () => showCustom(true));
			wrap.append(input); container.append(wrap, customLabel, warning);
			return container;
		};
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
					if (drag.step.type === 'global' && (items !== program.steps || (!drag.list && program.steps.some((step) => step.type === 'global')))) {
						feedback.textContent = 'Der globale Parameter darf nur einmal im Hauptablauf stehen.'; return;
					}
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
						if (drag.step.type === 'global' && (items !== program.steps || (!drag.list && program.steps.some((entry) => entry.type === 'global')))) {
							feedback.textContent = 'Der globale Parameter darf nur einmal im Hauptablauf stehen.'; return;
						}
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
						else card.append(sourceSelector('Wert auswählen', step.operand.value, (v) => { step.operand.value = v; }));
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
						card.append(sourceSelector('Figurenwert auswählen', step.target, (v) => { step.target = v; }, true));
						card.append(select('Wirkung', step.operator, { set: 'Setzen', add: 'Addieren', subtract: 'Abziehen' }, (v) => { step.operator = v; }));
					}
					if (step.type === 'limit') {
						card.append(number('Minimum', step.min, (v) => { step.min = v; }, true), number('Maximum', step.max, (v) => { step.max = v; }, true));
					}
					if (step.type === 'roll') {
						card.append(text('Würfel', step.expression, (v) => { step.expression = v; }));
						card.append(select('Würfelmechanik', step.mechanic || 'sum', {
							sum: 'Würfelsumme', pool: 'Würfelpool: Erfolge zählen', highest: 'Höchster Würfel', lowest: 'Niedrigster Würfel'
						}, (v) => {
							step.mechanic = v; step.threshold = v === 'pool' ? 1 : null;
							render();
						}));
						if (step.mechanic === 'pool') card.append(number('Erfolgsschwelle', step.threshold, (v) => { step.threshold = v; }));
						card.append(node('p', 'Die Würfelmechanik muss im Regelwerk freigegeben sein. Pool, höchster und niedrigster Würfel benötigen genau eine Würfelgruppe.'));
					}
					if (step.type === 'macro') card.append(node('span', config.programs[step.id] ? ` ${config.programs[step.id].name}` : ` ${step.id} (nicht verfügbar)`));
					if (step.type === 'global') {
						card.append(node('p', 'Gilt nur für passende Auslöser. „Makro manuell ausführen“ gilt auch bei der verbindlichen Figurenübernahme; Gegenstands- und NPC-Aktionen sind noch nicht angeschlossen.'));
						card.append(select('Global', String(step.enabled), { true: 'Ja', false: 'Nein' }, (v) => { step.enabled = v === 'true'; }));
						const triggers = { '': 'Auslöser auswählen' };
						Object.entries(config.triggers).forEach(([id, trigger]) => { triggers[id] = trigger.name; });
						card.append(select('Auslöser', step.trigger, triggers, (v) => { step.trigger = v; }));
						card.append(select('Vorrang', step.priority, { protect: 'Wert schützen', before: 'Zuerst ausführen, spätere Änderungen erlauben' }, (v) => { step.priority = v; }));
					}
					if (step.type === 'event') {
						card.append(select('Ereigniswert', step.source, {
							event: 'Ereignisart', kind: 'Art des Gegenstands oder NPC', entry_tag: 'Eintrags-Tag',
							tag: 'Tag vorhanden', category: 'Kategorie vorhanden', property: 'Gegenstandseigenschaft',
							npc_total: 'NPC-Reaktion: Ergebnis', npc_success: 'NPC-Reaktion: Erfolg'
						}, (v) => { step.source = v; step.key = ''; render(); }));
						if (['tag', 'category', 'property'].includes(step.source)) {
							card.append(text(step.source === 'property' ? 'Eigenschaft' : step.source === 'tag' ? 'Tag' : 'Kategorie',
								step.key, (v) => { step.key = v; }));
						}
						card.append(node('p', 'Benötigt einen passenden Ereigniskontext. Gegenstands- und NPC-Aktionen sind noch nicht automatisch angeschlossen.'));
					}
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
			const item = button(caption, () => {
				if (step.type === 'global' && program.steps.some((entry) => entry.type === 'global')) {
					feedback.textContent = 'Der globale Parameter darf nur einmal im Hauptablauf stehen.'; return;
				}
				program.steps.push(structuredClone(step)); render();
			});
			item.draggable = true;
			item.addEventListener('dragstart', (event) => { drag = { step: structuredClone(step), list: null }; event.dataTransfer.setData('text/plain', step.type); });
			item.addEventListener('dragend', () => { drag = null; });
			palette.append(item);
		};
		Object.entries(labels).filter(([type]) => !['macro', 'event'].includes(type)).forEach(([type, caption]) => addPalette(caption, makeStep(type)));
		palette.append(node('h4', 'System · Ereignis'));
		addPalette(labels.event, makeStep('event'));
		palette.append(node('h4', 'Gespeicherte Makros'));
		Object.entries(config.programs).forEach(([id, saved]) => addPalette(saved.name, makeStep('macro', id)));
		const examples = node('details', null);
		examples.append(node('summary', 'Beispielwerte für die Vorschau'));
		examples.append(node('p', 'Nur Testdaten als JSON: Quellen unter „facts“, veränderliche Ziele unter „state“. Keine echten Spielstände.'));
		const context = node('textarea', null, { rows: '6', 'aria-label': 'Beispielwerte' });
		context.value = '{\n  "facts": {},\n  "state": {}\n}'; examples.append(context);
		examples.append(node('p', 'Optionaler Ereigniskontext als JSON: Nur diese Testvorschau führt passende globale Regeln aus. Leer lassen für die normale Makrovorschau.'));
		const eventContext = node('textarea', null, { rows: '6', 'aria-label': 'Ereigniskontext für die Testvorschau', placeholder: '{"event":"item_use","tags":[],"properties":{},"reaction_total":null,"success":null,"kind":null,"categories":[],"entry_tag":null}' });
		examples.append(eventContext, button('Beispiel für Gegenstandsnutzung einsetzen', () => {
			eventContext.value = JSON.stringify({ event: 'item_use', tags: [], properties: {}, reaction_total: null, success: null, kind: null, categories: [], entry_tag: null }, null, 2);
			changed();
		}));
		let actor = '0', target = '0';
		const characterOptions = { 0: 'Keine Figur', ...config.characters };
		const sourceLabels = new Map(sourceGroups.flatMap((group) => group.options));
		const sourceCaption = (key) => {
			let caption = sourceLabels.get(key) || key;
			if (key.startsWith('actor:') && config.characters[actor]) caption = caption.replace('Handelnde Figur ·', `${config.characters[actor]} (handelnd) ·`);
			if (key.startsWith('target:') && config.characters[target]) caption = caption.replace('Betroffene Figur ·', `${config.characters[target]} (betroffen) ·`);
			return caption;
		};
		const displayState = (state) => Object.entries(state).map(([key, value]) => ({ Quelle: sourceCaption(key), Wert: value }));
		const displayTrace = (trace) => trace.map((entry) => entry.target ? { ...entry, target: sourceCaption(entry.target) } : entry);
		const displayMessage = (message) => {
			sourceLabels.forEach((caption, key) => { message = message.split(`„${key}“`).join(`„${sourceCaption(key)}“`); });
			return message;
		};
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
				program_operation: operation, program: JSON.stringify(program), context: context.value, event_context: eventContext.value,
				program_actor: actor, program_target: target, program_preview_token: executionToken }).forEach(([key, value]) => form.append(key, value));
			try {
				const response = await fetch(config.url, { method: 'POST', credentials: 'same-origin', body: form });
				const result = await response.json();
				if (!result.success) { feedback.textContent = `${displayMessage(result.data.message)}${result.data.path ? ` (${result.data.path})` : ''}`; return; }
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
					feedback.textContent = operation === 'prepare_execution' && submittedChange !== changeNumber
						? 'Die Eingaben wurden während der Vorschau geändert. Bitte berechne sie erneut.'
						: 'Vorschau abgeschlossen. Es wurden keine Spielstände verändert.';
					output.textContent = data.global_runs
						? JSON.stringify({ Ereignis: data.event, Globale_Regeln: data.global_runs.map((run) => ({
							Regel: run.result.program.name, Auslöser: run.trigger.name, Vorrang: run.priority,
							Zustand: displayState(run.result.state), Ablauf: displayTrace(run.result.trace)
						})), Ergebnis: data.result.value, Zustand: displayState(data.result.state), Ablauf: displayTrace(data.result.trace) }, null, 2)
						: JSON.stringify({ Ergebnis: data.value, Zustand: displayState(data.state), Ablauf: displayTrace(data.trace) }, null, 2);
				}
			} catch (error) {
				feedback.textContent = operation === 'execute_program'
					? 'Die Antwort zur Übernahme konnte nicht empfangen werden. Prüfe das Protokoll und die Figuren, bevor du den Vorgang wiederholst.'
					: 'Die Antwort konnte nicht empfangen werden. Prüfe vor erneutem Speichern den gespeicherten Stand.';
			}
			finally { pending = false; }
		};
		characters.append(button('Figurenvorschau', () => request('preview_characters')));
		characters.append(button('Verbindliche Vorschau vorbereiten', () => request('prepare_execution')), execute);
		canvas.append(characters, examples, button('Vorschau mit Beispielwerten', () => request('preview')), button('Makro speichern', () => request('save')), feedback, output);
		edit.append(canvas, palette); app.append(edit); render(); dirty = false;
	}
	document.querySelectorAll('[data-program-editor]').forEach(start);
})();
