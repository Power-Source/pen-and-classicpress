/* global document, window, fetch, FormData, URL */
'use strict';

(() => {
	const labels = { value: 'Wert oder Quelle', variable: 'Variable speichern', math: 'Rechnen', condition: 'Wenn / sonst', effect: 'Wert verändern', limit: 'Grenze', roll: 'Würfeln', macro: 'Makro', global: 'Globale Regel', event: 'Ereigniswert abfragen' };
	const operand = () => ({ type: 'literal', value: 0 });
	const makeStep = (type, id) => {
		switch (type) {
			case 'value': return { type, operand: operand() };
			case 'variable': return { type, name: '' };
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
		const edit = node('div', null, { class: 'pspp-physics-workspace' });
		const canvas = node('div', null);
		const palette = node('aside', null, { class: 'pspp-trigger-palette', 'aria-label': 'Makrobibliothek' });
		let drag = null, dirty = false, changeNumber = 0, pending = false, previewToken = '';
		const changed = () => { dirty = true; changeNumber++; previewToken = ''; execute.disabled = true; };
		canvas.addEventListener('input', changed);
		canvas.addEventListener('change', changed);
		window.addEventListener('beforeunload', (event) => {
			if (dirty) { event.preventDefault(); event.returnValue = ''; }
		});
		const feedback = node('p', '', { role: 'status', 'aria-live': 'polite' });
		const output = node('div', null, { 'aria-label': 'Vorschauergebnis', 'aria-live': 'polite' });
		const execute = button('Vorschau verbindlich übernehmen', () => request('execute_program'));
		execute.disabled = true;
		const sourceGroups = [
			{ label: 'Handelnde Figur', options: [] },
			{ label: 'Betroffene Figur', options: [] },
			{ label: 'Gegenstandsvorlagen', options: [] },
			{ label: 'Bestiariumsvorlagen', options: [] }
		];
		Object.values(config.index.fields).filter((field) => ['number', 'attribute', 'resource'].includes(field.type)).forEach((field) => {
			[['actor', 'Handelnde Figur'], ['target', 'Betroffene Figur']].forEach(([role, caption], index) => {
				sourceGroups[index].options.push([`${role}:${field.id}`, `${caption} · ${field.label}`]);
			});
		});
		Object.values(config.index.items).forEach((item) => {
			if (!item.entry_tag) return;
			sourceGroups[2].options.push([`item:${item.entry_tag}:entry_tag`, `${item.name} · Eintrags-Tag`]);
			Object.keys(item.properties).forEach((name) => sourceGroups[2].options.push([`item:${item.entry_tag}:property:${name}`, `${item.name} · Eigenschaft: ${name}`]));
			item.tags.forEach((tag) => sourceGroups[2].options.push([`item:${item.entry_tag}:tag:${tag}`, `${item.name} · Tag: ${tag}`]));
		});
		Object.values(config.index.npcs).forEach((npc) => {
			if (!npc.entry_tag) return;
			sourceGroups[3].options.push([`npc:${npc.entry_tag}:entry_tag`, `${npc.name} · Eintrags-Tag`]);
			npc.values.forEach((entry) => sourceGroups[3].options.push([`npc:${npc.entry_tag}:value:${entry.label}`, `${npc.name} · Wert: ${entry.label}`]));
			npc.tags.forEach((tag) => sourceGroups[3].options.push([`npc:${npc.entry_tag}:tag:${tag}`, `${npc.name} · Tag: ${tag}`]));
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
			const warning = node('p', 'Diese Quelle ist nicht im aktuellen Katalog. Ältere ID-Verknüpfungen müssen anhand des Eintrags-Tags neu ausgewählt werden.');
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
						const kind = step.operand.type === 'literal' ? typeof step.operand.value : step.operand.type;
						card.append(select('Quelle', kind, { number: 'Zahl', string: 'Text', boolean: 'Ja / Nein', source: 'Quelle', variable: 'Variable im Ablauf' }, (v) => {
							step.operand.type = ['source', 'variable'].includes(v) ? v : 'literal';
							step.operand.value = v === 'number' ? 0 : v === 'boolean' ? false : '';
							render();
						}));
						if (kind === 'number') card.append(number('Wert', step.operand.value, (v) => { step.operand.value = v; }));
						else if (kind === 'boolean') card.append(select('Wert', String(step.operand.value), { true: 'Ja', false: 'Nein' }, (v) => { step.operand.value = v === 'true'; }));
						else if (kind === 'string') {
							card.append(text('Wert', step.operand.value, (v) => { step.operand.value = v; }));
							if (step.type === 'condition') {
								const tags = { '': 'Eintrags-Tag auswählen' };
								Object.values(config.index.items).forEach((item) => { if (item.entry_tag) tags[item.entry_tag] = `Gegenstand · ${item.name}`; });
								Object.values(config.index.npcs).forEach((npc) => { if (npc.entry_tag) tags[npc.entry_tag] = `Bestiarium · ${npc.name}`; });
								card.append(select('Oder Eintrag', tags[step.operand.value] ? step.operand.value : '', tags, (v) => {
									if (v) { step.operand.value = v; render(); }
								}));
							}
						}
						else if (kind === 'variable') card.append(text('Variablenname', step.operand.value, (v) => { step.operand.value = v; }));
						else card.append(sourceSelector('Wert auswählen', step.operand.value, (v) => { step.operand.value = v; }));
					}
					if (step.type === 'variable') card.append(text('Variablenname', step.name, (v) => { step.name = v; }));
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
		palette.append(node('h4', 'Makrobibliothek'));
		const editorUrl = (id) => {
			const url = new URL(window.location.href);
			if (id) url.searchParams.set('pspp_program', id);
			else url.searchParams.delete('pspp_program');
			url.hash = 'pspp-program-editor';
			return url.href;
		};
		palette.append(node('a', '+ Neues Makro', { href: editorUrl('') }));
		const blocks = node('details', null);
		blocks.append(node('summary', 'Grundbausteine'));
		const addPalette = (container, caption, step) => {
			const item = button(caption, () => {
				if (step.type === 'global' && program.steps.some((entry) => entry.type === 'global')) {
					feedback.textContent = 'Der globale Parameter darf nur einmal im Hauptablauf stehen.'; return;
				}
				program.steps.push(structuredClone(step)); render();
			});
			item.draggable = true;
			item.addEventListener('dragstart', (event) => { drag = { step: structuredClone(step), list: null }; event.dataTransfer.setData('text/plain', step.type); });
			item.addEventListener('dragend', () => { drag = null; });
			container.append(item);
		};
		Object.entries(labels).filter(([type]) => !['macro', 'event'].includes(type)).forEach(([type, caption]) => addPalette(blocks, caption, makeStep(type)));
		addPalette(blocks, labels.event, makeStep('event'));
		palette.append(blocks, node('h4', 'Gespeicherte Makros'));
		const librarySearch = node('input', null, { type: 'search', 'aria-label': 'Makros suchen', placeholder: 'Name oder Beschreibung' });
		const libraryFilter = node('select', null, { 'aria-label': 'Makros nach Geltung filtern' });
		Object.entries({ all: 'Alle Makros', normal: 'Ohne globale Regel', active: 'Globale Regeln · aktiv', inactive: 'Globale Regeln · deaktiviert' })
			.forEach(([value, caption]) => libraryFilter.append(node('option', caption, { value })));
		libraryFilter.value = 'all';
		const libraryTrigger = node('select', null, { 'aria-label': 'Makros nach Auslöser filtern' });
		libraryTrigger.append(node('option', 'Alle Auslöser', { value: '' }));
		Object.entries(config.triggers).forEach(([id, trigger]) => libraryTrigger.append(node('option', trigger.name, { value: id })));
		const libraryStatus = node('p', '', { role: 'status', 'aria-live': 'polite' });
		const libraryList = node('div', null, { class: 'pspp-program-library-list' });
		const libraryNav = node('nav', null, { 'aria-label': 'Seiten der Makrobibliothek' });
		let libraryPage = 0;
		const previousPage = button('Zurück', () => { libraryPage--; renderLibrary(); });
		const nextPage = button('Weiter', () => { libraryPage++; renderLibrary(); });
		libraryNav.append(previousPage, nextPage);
		const renderLibrary = () => {
			const query = librarySearch.value.trim().toLocaleLowerCase('de');
			const matches = Object.entries(config.programs).filter(([, saved]) => {
				const global = saved.steps.find((step) => step.type === 'global');
				const type = global ? (global.enabled ? 'active' : 'inactive') : 'normal';
				return (libraryFilter.value === 'all' || libraryFilter.value === type) &&
					(!libraryTrigger.value || (global && global.trigger === libraryTrigger.value)) &&
					`${saved.name} ${saved.description}`.toLocaleLowerCase('de').includes(query);
			}).sort((a, b) => a[1].name.localeCompare(b[1].name, 'de') || a[0].localeCompare(b[0]));
			const pages = Math.max(1, Math.ceil(matches.length / 10));
			libraryPage = Math.max(0, Math.min(libraryPage, pages - 1));
			libraryStatus.textContent = matches.length
				? `${matches.length} ${matches.length === 1 ? 'Makro' : 'Makros'} · Seite ${libraryPage + 1} von ${pages}`
				: 'Keine passenden Makros gefunden.';
			libraryList.replaceChildren();
			matches.slice(libraryPage * 10, libraryPage * 10 + 10).forEach(([id, saved]) => {
				const entry = node('div', null, { class: 'pspp-program-library-entry' });
				const global = saved.steps.find((step) => step.type === 'global');
				entry.append(node('strong', saved.name));
				entry.append(node('small', global ? `Globale Regel · ${global.enabled ? 'aktiv' : 'deaktiviert'} · ${config.triggers[global.trigger]?.name || 'Kein Auslöser'}` : 'Makro'));
				if (id === config.id) entry.append(node('span', 'Wird bearbeitet', { 'aria-current': 'true' }));
				else entry.append(node('a', 'Bearbeiten', { href: editorUrl(id), 'aria-label': `${saved.name} bearbeiten` }));
				if (id !== config.id) addPalette(entry, 'Als Baustein hinzufügen', makeStep('macro', id));
				libraryList.append(entry);
			});
			previousPage.disabled = libraryPage === 0;
			nextPage.disabled = libraryPage >= pages - 1;
			libraryNav.hidden = pages === 1;
		};
		const filterLibrary = () => { libraryPage = 0; renderLibrary(); };
		librarySearch.addEventListener('input', filterLibrary);
		libraryFilter.addEventListener('change', filterLibrary);
		libraryTrigger.addEventListener('change', filterLibrary);
		palette.append(librarySearch, libraryFilter, libraryTrigger, libraryStatus, libraryList, libraryNav);
		renderLibrary();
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
		let actor = '0', target = '0', resultType = 'any';
		const characterOptions = { 0: 'Keine Figur', ...config.characters };
		const sourceLabels = new Map(sourceGroups.flatMap((group) => group.options));
		const sourceCaption = (key, selection = { actor, target }) => {
			let caption = sourceLabels.get(key) || key;
			if (key.startsWith('actor:') && config.characters[selection.actor]) caption = caption.replace('Handelnde Figur ·', `${config.characters[selection.actor]} (handelnd) ·`);
			if (key.startsWith('target:') && config.characters[selection.target]) caption = caption.replace('Betroffene Figur ·', `${config.characters[selection.target]} (betroffen) ·`);
			return caption;
		};
		const displayState = (state, selection) => Object.entries(state).map(([key, value]) => ({ Quelle: sourceCaption(key, selection), Wert: value }));
		const displayTrace = (trace, selection) => trace.map((entry) => entry.target ? { ...entry, target: sourceCaption(entry.target, selection) } : entry);
		const displayMessage = (message, selection) => {
			sourceLabels.forEach((caption, key) => { message = message.split(`„${key}“`).join(`„${sourceCaption(key, selection)}“`); });
			return message;
		};
		const characters = node('fieldset', null);
		characters.append(node('legend', 'Vorschau mit Universumsfiguren'));
		characters.append(node('p', 'Die Vorschau liest freigegebene Universumsfiguren und ausgewählte Katalogvorlagen und verändert keine Spielstände. Gegenstandsgebrauch und NPC-Reaktionen sind noch nicht automatisch an freie Makros angeschlossen.'));
		const untaggedItems = Object.values(config.index.items).filter((item) => !item.entry_tag).length;
		const untaggedNpcs = Object.values(config.index.npcs).filter((npc) => !npc.entry_tag).length;
		if (untaggedItems || untaggedNpcs) {
			characters.append(node('p', `${untaggedItems} ${untaggedItems === 1 ? 'Gegenstandsvorlage' : 'Gegenstandsvorlagen'} und ${untaggedNpcs} ${untaggedNpcs === 1 ? 'Bestiariumsvorlage' : 'Bestiariumsvorlagen'} haben noch kein Eintrags-Tag. Speichere die betreffenden Vorlagen erneut, damit sie auswählbar werden.`, { role: 'status' }));
		}
		characters.append(select('Handelnde Figur', actor, characterOptions, (v) => { actor = v; }),
			select('Betroffene Figur', target, characterOptions, (v) => { target = v; }));
		const pathLabel = (path) => path.replace(/^root/, 'Ablauf').replace(/\/then/g, ' → Wenn erfüllt')
			.replace(/\/else/g, ' → Sonst').replace(/\/macro/g, ' → Makro').replace(/\/(\d+)/g, ' → Baustein $1');
		const shownValue = (value) => value === null ? 'noch kein Wert' : typeof value === 'boolean' ? (value ? 'Ja' : 'Nein') : String(value);
		const showRun = (run, title, selection) => {
			const section = node('section', null);
			section.append(node('h5', title), node('p', `Ergebnis: ${shownValue(run.value)}`));
			const trace = node('ol', null);
			run.trace.forEach((entry) => {
				let caption = `${pathLabel(entry.path)} · ${labels[entry.type] || entry.type}`;
				if (entry.target) caption += ` · ${sourceCaption(entry.target, selection)}: ${shownValue(entry.before)} → ${shownValue(entry.after)}`;
				else if (entry.type === 'variable') caption += ` · ${entry.name}: ${shownValue(entry.value)}`;
				else if (entry.type === 'condition') caption += entry.matched ? ' · erfüllt' : ' · nicht erfüllt';
				else if (entry.type === 'roll') caption += ` · ${entry.roll.expression}: ${shownValue(entry.value)}`;
				else if (entry.type === 'macro') caption += ` · ${run.macros[entry.macro_id]?.name || 'Makro'}`;
				else if (entry.type !== 'global') caption += ` · ${shownValue(entry.value)}`;
				trace.append(node('li', caption));
			});
			section.append(trace);
			const state = displayState(run.state, selection);
			if (state.length) {
				const values = node('ul', null);
				state.forEach((item) => values.append(node('li', `${item.Quelle}: ${shownValue(item.Wert)}`)));
				section.append(node('h5', 'Werte nach diesem Ablauf'), values);
			}
			output.append(section);
		};
		const request = async (operation) => {
			if (pending) return;
			pending = true;
			const submittedChange = changeNumber;
			const submittedCharacters = { actor, target };
			const submittedProgram = structuredClone(program);
			const executionToken = previewToken;
			previewToken = ''; execute.disabled = true;
			feedback.textContent = ''; output.textContent = '';
			const form = new FormData();
			Object.entries({ action: 'pspp_physics_program', campaign_id: config.universe, _wpnonce: config.nonce,
				pspp_scope_epoch: config.epoch, universe_revision: config.revision, program_id: config.id,
				program_operation: operation, program: JSON.stringify(submittedProgram), context: context.value, event_context: eventContext.value,
				program_actor: actor, program_target: target, program_preview_token: executionToken }).forEach(([key, value]) => form.append(key, value));
			try {
				const rest = ['prepare_execution', 'execute_program'].includes(operation);
				const response = rest
					? await fetch(config.restUrl, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
						headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
						body: JSON.stringify({ operation: operation === 'prepare_execution' ? 'prepare' : 'execute',
							program_id: config.id, program: submittedProgram, revision: String(config.revision), epoch: config.epoch, result_type: resultType,
							participants: { actor: Number(actor), target: Number(target) }, token: executionToken }) })
					: await fetch(config.url, { method: 'POST', credentials: 'same-origin', body: form });
				const payload = await response.json();
				const result = rest
					? (response.ok ? { success: true, data: payload } : { success: false, data: { message: payload.message, path: payload.data && payload.data.path } })
					: payload;
				if (!result.success) {
					const path = result.data.path;
					let message = displayMessage(result.data.message, submittedCharacters);
					if (path) message = message.includes(path)
						? message.split(`Baustein ${path}`).join(pathLabel(path)).split(path).join(pathLabel(path))
						: `${message} (${pathLabel(path)})`;
					feedback.textContent = message;
					return;
				}
				if (operation === 'save') {
					config.id = result.data.id; config.revision = result.data.revision;
					config.programs[config.id] = submittedProgram; renderLibrary();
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
					feedback.textContent = submittedChange !== changeNumber
						? 'Die Eingaben wurden während der Vorschau geändert. Bitte berechne sie erneut.'
						: 'Vorschau abgeschlossen. Es wurden keine Spielstände verändert.';
					if (data.global_runs) {
						data.global_runs.forEach((run) => showRun(run.result, `Globale Regel: ${run.result.program.name} · ${run.trigger.name}`, submittedCharacters));
						showRun(data.result, `Makro: ${data.result.program.name}`, submittedCharacters);
					} else { showRun(data, `Makro: ${data.program.name}`, submittedCharacters); }
				}
			} catch (error) {
				feedback.textContent = operation === 'execute_program'
					? 'Die Antwort zur Übernahme konnte nicht empfangen werden. Prüfe das Protokoll und die Figuren, bevor du den Vorgang wiederholst.'
					: 'Die Antwort konnte nicht empfangen werden. Prüfe vor erneutem Speichern den gespeicherten Stand.';
			}
			finally { pending = false; }
		};
		characters.append(button('Figurenvorschau', () => request('preview_characters')));
		const resultTypeField = select('Erwartetes Endergebnis der verbindlichen Vorschau', resultType,
			{ any: 'Keine Typvorgabe', number: 'Zahl', text: 'Text oder Tag', boolean: 'Ja / Nein' }, (value) => { resultType = value; });
		resultTypeField.querySelector('select').addEventListener('change', (event) => {
			event.stopPropagation(); changeNumber++; previewToken = ''; execute.disabled = true;
		});
		characters.append(resultTypeField);
		characters.append(button('Verbindliche Vorschau vorbereiten', () => request('prepare_execution')), execute);
		canvas.append(characters, examples, button('Vorschau mit Beispielwerten', () => request('preview')), button('Makro speichern', () => request('save')), feedback, output);
		edit.append(palette, canvas); app.append(edit); render(); dirty = false;
	}
	document.querySelectorAll('[data-program-editor]').forEach(start);
})();
