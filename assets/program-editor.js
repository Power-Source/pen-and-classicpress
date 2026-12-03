/* global document, window, fetch, FormData, URL */
'use strict';

(() => {
	let editorCount = 0;
	const labels = { value: 'Wert oder Quelle', variable: 'Variable speichern', math: 'Rechnen', condition: 'Wenn / sonst', effect: 'Wert verändern', limit: 'Grenze', roll: 'Würfeln', macro: 'Physikregel aufrufen', global: 'Globale Regel', event: 'Ereigniswert abfragen' };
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
		const triggerCaption = (trigger) => trigger.event === 'program_execution' && trigger.name === 'Makro manuell ausführen'
			? 'Physikregel manuell ausführen' : trigger.name;
		const app = root.querySelector('[data-program-app]');
		const edit = node('div', null, { class: 'pspp-physics-workspace' });
		const canvas = node('div', null);
		const palette = node('aside', null, { class: 'pspp-trigger-palette', 'aria-label': 'Baustein- und Regelbibliothek' });
		let drag = null, dirty = false, ruleDirty = false, changeNumber = 0, pending = false, previewToken = '';
		const openSteps = new WeakSet();
		const changed = () => { dirty = true; changeNumber++; previewToken = ''; execute.disabled = true; };
		canvas.addEventListener('input', changed);
		canvas.addEventListener('change', changed);
		window.addEventListener('beforeunload', (event) => {
			if (dirty || ruleDirty) { event.preventDefault(); event.returnValue = ''; }
		});
		const feedback = node('p', '', { role: 'status', 'aria-live': 'polite' });
		const output = node('div', null, { 'aria-label': 'Vorschauergebnis', 'aria-live': 'polite' });
		const execute = button('Vorschau verbindlich übernehmen', () => request('execute_program'));
		execute.disabled = true;
		const sourceGroups = [
			{ label: 'Handelnde Figur', options: [] },
			{ label: 'Betroffene Figur', options: [] },
			{ label: 'Gegenstandsvorlagen', options: [] },
			{ label: 'Bestiariumsvorlagen', options: [] },
			{ label: 'Spielervorschau', options: [['actor:name', 'Spielercharakter · Name'], ['actor:avatar:present', 'Spielercharakter · Avatar vorhanden']] }
		];
		const utf8Length = (value) => new TextEncoder().encode(value).length;
		const npcSourceIssue = (tag, kind, entry) => {
			if (utf8Length(`npc:${tag}:${kind}:${entry.label}`) > 200) return 'Die Quellenkennung ist länger als 200 Bytes.';
			if (kind === 'property' && utf8Length(entry.value) > 200) return 'Der Eigenschaftswert ist länger als 200 Bytes.';
			return '';
		};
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
			if (npc.level !== null && npc.level !== undefined) sourceGroups[3].options.push([`npc:${npc.entry_tag}:level`, `${npc.name} · Stufe`]);
			npc.properties.forEach((entry) => {
				if (!npcSourceIssue(npc.entry_tag, 'property', entry)) sourceGroups[3].options.push([`npc:${npc.entry_tag}:property:${entry.label}`, `${npc.name} · Eigenschaft: ${entry.label}`]);
			});
			npc.values.forEach((entry) => {
				if (!npcSourceIssue(npc.entry_tag, 'value', entry)) sourceGroups[3].options.push([`npc:${npc.entry_tag}:value:${entry.label}`, `${npc.name} · Wert: ${entry.label}`]);
			});
			npc.tags.forEach((tag) => sourceGroups[3].options.push([`npc:${npc.entry_tag}:tag:${tag}`, `${npc.name} · Tag: ${tag}`]));
		});
		Object.entries(config.index.player_slots || {}).forEach(([id, slot]) => sourceGroups[4].options.push([`actor:slot:${id}:occupied`, `Slot ${slot.label} · belegt`]));
		Object.values(config.index.fields).filter((field) => field.type === 'resource').forEach((field) => sourceGroups[4].options.push([`actor:resource:${field.id}:maximum`, `${field.label} · Maximum`]));
		Object.values(config.index.items).filter((item) => item.entry_tag).forEach((item) => sourceGroups[4].options.push([`actor:inventory:entry:${item.entry_tag}`, `Inventar · ${item.name}`]));
		const inventoryTags = new Set(Object.values(config.index.items).flatMap((item) => item.tags || []));
		[...inventoryTags].sort((a, b) => a.localeCompare(b, 'de')).forEach((tag) => sourceGroups[4].options.push([`actor:inventory:tag:${tag}`, `Inventar · Tag ${tag}`]));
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
		canvas.append(text('Name der Physikregel', program.name, (v) => { program.name = v; }, { required: 'required' }));
		const descriptionLabel = node('label', 'Beschreibung der Physikregel ');
		const description = node('textarea', null, { required: 'required' });
		description.value = program.description;
		description.addEventListener('input', () => { program.description = description.value; });
		descriptionLabel.append(description); canvas.append(descriptionLabel);
		const steps = node('div', null); canvas.append(steps);
		const stepDetail = (step) => {
			if (step.type === 'macro') return config.programs[step.id]?.name || `${step.id} (nicht verfügbar)`;
			if (step.type === 'variable') return step.name || 'Name fehlt';
			if (step.type === 'roll') return step.expression;
			if (step.type === 'event') return step.key || step.source;
			if (step.type === 'global') return config.triggers[step.trigger] ? triggerCaption(config.triggers[step.trigger]) : 'Auslöser auswählen';
			if (step.type === 'effect') return step.target || 'Ziel auswählen';
			if (step.type === 'limit') return `${step.min ?? '–'} bis ${step.max ?? '–'}`;
			if (step.operand) {
				const value = step.operand.value === '' ? 'auswählen' : String(step.operand.value);
				const operator = { add: '+', subtract: '−', multiply: '×', divide: '÷', eq: '=', neq: '≠', gt: '>', gte: '≥', lt: '<', lte: '≤' }[step.operator] || '';
				return `${operator} ${value}`.trim();
			}
			return '';
		};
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
					const card = node('details', null, { class: 'pspp-program-step', draggable: 'true' });
					card.open = openSteps.has(step);
					card.addEventListener('toggle', () => { if (card.open) openSteps.add(step); else openSteps.delete(step); });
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
					const summary = node('summary', null);
					const detail = node('span', stepDetail(step), { class: 'pspp-program-step-detail' });
					summary.append(node('strong', `${index + 1}. ${labels[step.type]}`), detail);
					card.append(summary);
					card.addEventListener('input', () => { detail.textContent = stepDetail(step); });
					card.addEventListener('change', () => { detail.textContent = stepDetail(step); });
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
						const dice = { '': 'Würfel auswählen' };
						config.index.dice.forEach((sides) => { dice[`W${sides}`] = `W${sides}`; });
						if (config.index.dice.length) {
							card.append(select('Erlaubter Würfel', dice[step.expression] ? step.expression : '', dice, (v) => {
								if (v) { step.expression = v; render(); }
							}));
						} else card.append(node('p', 'Im Universum ist noch kein Würfel freigegeben.', { role: 'status' }));
						const dieWarning = node('p', 'Der Würfelausdruck enthält einen im Universum nicht freigegebenen Würfel.', { role: 'status' });
						const checkDice = () => {
							dieWarning.hidden = ![...step.expression.matchAll(/[wWdD](100|20|12|10|8|6|4)(?!\d)/g)]
								.some((match) => !config.index.dice.includes(match[1]));
						};
						card.append(text('Würfel', step.expression, (v) => { step.expression = v; checkDice(); }), dieWarning);
						checkDice();
						const mechanicLabels = {
							sum: 'Würfelsumme', pool: 'Würfelpool: Erfolge zählen', highest: 'Höchster Würfel', lowest: 'Niedrigster Würfel'
						};
						const mechanic = step.mechanic || 'sum', mechanics = {};
						config.index.dice_mechanics.forEach((key) => { mechanics[key] = mechanicLabels[key]; });
						if (!Object.hasOwn(mechanics, mechanic)) mechanics[mechanic] = `${mechanicLabels[mechanic]} (nicht freigegeben)`;
						card.append(select('Würfelmechanik', mechanic, mechanics, (v) => {
							step.mechanic = v; step.threshold = v === 'pool' ? 1 : null;
							render();
						}));
						if (!config.index.dice_mechanics.includes(mechanic)) card.append(node('p', 'Diese Würfelmechanik ist im Universum nicht freigegeben.', { role: 'status' }));
						if (step.mechanic === 'pool') card.append(number('Erfolgsschwelle', step.threshold, (v) => { step.threshold = v; }));
						card.append(node('p', 'Die Würfelmechanik muss im Regelwerk freigegeben sein. Pool, höchster und niedrigster Würfel benötigen genau eine Würfelgruppe.'));
					}
					if (step.type === 'macro') card.append(node('span', config.programs[step.id] ? ` ${config.programs[step.id].name}` : ` ${step.id} (nicht verfügbar)`));
					if (step.type === 'global') {
						card.append(node('p', 'Gilt nur für passende Auslöser. „Physikregel manuell ausführen“ gilt auch bei der verbindlichen Figurenübernahme; Gegenstands- und NPC-Aktionen sind noch nicht angeschlossen.'));
						card.append(select('Global', String(step.enabled), { true: 'Ja', false: 'Nein' }, (v) => { step.enabled = v === 'true'; }));
						const triggers = { '': 'Auslöser auswählen' };
						Object.entries(config.triggers).forEach(([id, trigger]) => { triggers[id] = triggerCaption(trigger); });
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
		palette.append(node('h4', 'Bausteine und Physikregeln'));
		const editorUrl = (id) => {
			const url = new URL(window.location.href);
			if (id) url.searchParams.set('pspp_program', id);
			else url.searchParams.delete('pspp_program');
			url.hash = 'pspp-program-editor';
			return url.href;
		};
		palette.append(node('a', '+ Neue Physikregel', { href: editorUrl('') }));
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
		const paletteTabs = node('div', null, { class: 'pspp-settings-tabs', role: 'tablist', 'aria-label': 'Bausteinbereiche' });
		const palettePanels = node('div', null);
		const paletteId = `pspp-program-palette-${++editorCount}`;
		const sectionDefinitions = [
			['basic', 'Grundbausteine'], ['player', 'Spieler'], ['math', 'Berechnungen'], ['npcs', 'Bestiarium'],
			['items', 'Gegenstände'], ['tags', 'Tags']
		];
		if (config.index.currency) sectionDefinitions.push(['currency', 'Währung']);
		const sections = sectionDefinitions.map(([key, title]) => {
			const tab = button(title, () => activateTab(key, false));
			tab.setAttribute('role', 'tab'); tab.setAttribute('id', `${paletteId}-${key}-tab`);
			tab.setAttribute('aria-controls', `${paletteId}-${key}`);
			const panel = node('section', null, { id: `${paletteId}-${key}`, role: 'tabpanel', 'aria-labelledby': `${paletteId}-${key}-tab` });
			paletteTabs.append(tab); palettePanels.append(panel);
			return { key, tab, panel };
		});
		const activateTab = (key, focus) => {
			sections.forEach((section) => {
				const active = section.key === key;
				section.tab.setAttribute('aria-selected', String(active)); section.tab.tabIndex = active ? 0 : -1;
				section.panel.hidden = !active;
				if (active && focus) section.tab.focus();
			});
		};
		sections.forEach((section, index) => section.tab.addEventListener('keydown', (event) => {
			let next;
			if (event.key === 'ArrowRight') next = (index + 1) % sections.length;
			else if (event.key === 'ArrowLeft') next = (index + sections.length - 1) % sections.length;
			else if (event.key === 'Home') next = 0;
			else if (event.key === 'End') next = sections.length - 1;
			else return;
			event.preventDefault(); activateTab(sections[next].key, true);
		}));
		const panel = (key) => sections.find((section) => section.key === key).panel;
		['value', 'variable', 'condition', 'effect', 'global', 'event'].forEach((type) => addPalette(panel('basic'), labels[type], makeStep(type)));
		const playerPanel = panel('player');
		playerPanel.append(node('p', 'Die handelnde Figur liefert ihre Zahlenwerte. Name, Avatar, Ressourcenmaximum, Inventar und Slots sind bisher nur in der lesenden Spielervorschau verfügbar; Spielaktionen und Wirkungen sind dort noch nicht angeschlossen.'));
		const playerSource = (key) => ({ type: 'value', operand: { type: 'source', value: key } });
		addPalette(playerPanel, 'Name des Spielercharakters', playerSource('actor:name'));
		addPalette(playerPanel, 'Avatar vorhanden', playerSource('actor:avatar:present'));
		Object.values(config.index.fields).filter((field) => ['number', 'attribute', 'resource'].includes(field.type)).forEach((field) => {
			const progression = config.index.progression;
			const role = progression && field.id === progression.experience_field ? ' · Erfahrung' :
				(progression && field.id === progression.level_field ? ' · Stufe' : '');
			addPalette(playerPanel, field.label.toLocaleLowerCase('de') === role.slice(3).toLocaleLowerCase('de') ? field.label : `${field.label}${role}`, playerSource(`actor:${field.id}`));
			if (field.type === 'resource') addPalette(playerPanel, `${field.label} · Maximum`, playerSource(`actor:resource:${field.id}:maximum`));
		});
		Object.entries(config.index.player_slots || {}).forEach(([id, slot]) => {
			addPalette(playerPanel, `Slot „${slot.label}“ belegt`, playerSource(`actor:slot:${id}:occupied`));
		});
		[...inventoryTags].sort((a, b) => a.localeCompare(b, 'de')).forEach((tag) => {
			addPalette(playerPanel, `Inventar enthält Tag „${tag}“`, playerSource(`actor:inventory:tag:${tag}`));
		});
		Object.values(config.index.items).filter((item) => item.entry_tag).forEach((item) => {
			addPalette(playerPanel, `Inventar enthält „${item.name}“`, playerSource(`actor:inventory:entry:${item.entry_tag}`));
		});
		['math', 'limit', 'roll'].forEach((type) => {
			const step = makeStep(type);
			if (type === 'roll') {
				if (config.index.dice.length) step.expression = `W${config.index.dice[0]}`;
				if (config.index.dice_mechanics.length) {
					step.mechanic = config.index.dice_mechanics[0];
					step.threshold = step.mechanic === 'pool' ? 1 : null;
				}
			}
			addPalette(panel('math'), labels[type], step);
		});
		const tagValueStep = (value) => ({ type: 'value', operand: { type: 'literal', value } });
		const eventTagStep = (source, key) => ({ type: 'event', source, key });
		const addEntryCheck = (container, caption, entryTag) => {
			container.append(button(caption, () => {
				program.steps.push(eventTagStep('entry_tag', ''), {
					type: 'condition', operator: 'eq', operand: { type: 'literal', value: entryTag }, then: [], else: []
				});
				render();
			}));
		};
		const cataloguePanel = (kind, entries, title) => {
			const area = panel(kind);
			const search = node('input', null, { type: 'search', 'aria-label': `${title} suchen`, placeholder: 'Name oder Kategorie' });
			const list = node('div', null);
			const renderEntries = () => {
				const query = search.value.trim().toLocaleLowerCase('de');
				const groups = new Map();
				Object.values(entries).forEach((entry) => {
					const categories = entry.categories?.length ? entry.categories : [null];
					if (query && !`${entry.name} ${(entry.tags || []).join(' ')} ${categories.map((category) => category ?? 'Ohne Kategorie').join(' ')}`.toLocaleLowerCase('de').includes(query)) return;
					categories.forEach((category) => {
						if (!groups.has(category)) groups.set(category, []);
						groups.get(category).push(entry);
					});
				});
				list.replaceChildren();
				if (!groups.size) { list.append(node('p', 'Keine passenden Einträge gefunden.')); return; }
				[...groups.entries()].sort((a, b) => (a[0] ?? 'Ohne Kategorie').localeCompare(b[0] ?? 'Ohne Kategorie', 'de')).forEach(([category, records]) => {
					const group = node('details', null); group.append(node('summary', category ?? 'Ohne Kategorie'));
					if (category !== null) {
						addPalette(group, `Kategorie „${category}“ als Wert`, tagValueStep(category));
						addPalette(group, `Kategorie „${category}“ im Ereignis prüfen`, eventTagStep('category', category));
					}
					const counts = new Map();
					records.forEach((entry) => counts.set(entry.name, (counts.get(entry.name) || 0) + 1));
					records.sort((a, b) => a.name.localeCompare(b.name, 'de')).forEach((entry) => {
						const caption = counts.get(entry.name) > 1 ? `${entry.name} · ${entry.entry_tag || 'Tag fehlt'}` : entry.name;
						const row = node('div', null); row.append(node('strong', caption));
						if (entry.entry_tag) {
							addPalette(row, `Eintrags-Tag von „${caption}“ als Wert`, tagValueStep(entry.entry_tag));
							addEntryCheck(row, `Eintrag „${caption}“ im Ereignis prüfen`, entry.entry_tag);
						} else row.append(node('p', 'Eintrags-Tag fehlt: Vorlage erneut speichern.'));
						(entry.tags || []).forEach((tag) => {
							addPalette(row, `Tag „${tag}“ als Wert`, tagValueStep(tag));
							addPalette(row, `Tag „${tag}“ im Ereignis prüfen`, eventTagStep('tag', tag));
						});
						if (kind === 'npcs') {
							if (entry.level !== null && entry.level !== undefined) row.append(node('p', `Stufe: ${entry.level}`));
							(entry.values || []).forEach((value) => row.append(node('p', `${value.label}: ${value.value}`)));
							(entry.properties || []).forEach((property) => row.append(node('p', `${property.label}: ${property.value}`)));
							if (entry.entry_tag) {
								const sourceStep = (key) => ({ type: 'value', operand: { type: 'source', value: `npc:${entry.entry_tag}:${key}` } });
								if (entry.level !== null && entry.level !== undefined) addPalette(row, 'Stufe als Quelle', sourceStep('level'));
								[['value', entry.values || [], 'Wert'], ['property', entry.properties || [], 'Eigenschaft']].forEach(([kind, fields, label]) => {
									fields.forEach((field) => {
										const issue = npcSourceIssue(entry.entry_tag, kind, field);
										if (issue) row.append(node('p', `${label} „${field.label}“ kann nicht als Quelle verwendet werden: ${issue}`));
										else addPalette(row, `${label} „${field.label}“ als Quelle`, sourceStep(`${kind}:${field.label}`));
									});
								});
							}
						}
						group.append(row);
					});
					list.append(group);
				});
			};
			search.addEventListener('input', renderEntries);
			area.append(node('p', 'Eintrags-Tags und Kategorien können als Werte oder Ereignisbedingungen verwendet werden.'), search, list);
			renderEntries();
		};
		cataloguePanel('npcs', config.index.npcs, 'Bestiarium');
		cataloguePanel('items', config.index.items, 'Gegenstände');
		if (config.index.currency) {
			const currency = config.index.currency, currencyPanel = panel('currency');
			currencyPanel.append(node('p', `${currency.name} (${currency.symbol}). Währungswerte können als Textwerte eingefügt werden. Buchungen und Guthaben sind noch nicht an die Universumsphysik angeschlossen.`));
			addPalette(currencyPanel, 'Währungskennung als Wert', tagValueStep(currency.id));
			addPalette(currencyPanel, 'Währungsname als Wert', tagValueStep(currency.name));
			addPalette(currencyPanel, 'Währungssymbol als Wert', tagValueStep(currency.symbol));
		}
		const tagPanel = panel('tags');
		tagPanel.append(node('p', 'Tags können als Werte oder als Prüfung im Ereigniskontext eingefügt werden. Eigene Tags werden in der Physikregel gespeichert; automatische Spielaktionen sind noch nicht angeschlossen.'));
		const customTag = node('input', null, { 'aria-label': 'Eigenes Tag', placeholder: 'Tag eingeben' });
		const addCustomTag = (asEvent) => {
			const value = customTag.value.trim();
			if (!value) { feedback.textContent = 'Gib ein Tag ein.'; return; }
			program.steps.push(asEvent ? eventTagStep('tag', value) : tagValueStep(value)); render();
		};
		tagPanel.append(customTag, button('Eigenes Tag als Wert hinzufügen', () => addCustomTag(false)),
			button('Eigenes Tag im Ereignis prüfen', () => addCustomTag(true)));
		const tagSources = new Map();
		const addTagSource = (source, value, caption) => tagSources.set(`${source}\0${value}`, { source, value, caption });
		(config.index.gallery_tags || []).forEach((tag) => addTagSource('tag', tag, tag));
		(config.index.chapter_tags || []).forEach((tag) => addTagSource('tag', tag, tag));
		Object.values(config.index.items).concat(Object.values(config.index.npcs)).forEach((entry) => {
			(entry.tags || []).forEach((tag) => addTagSource('tag', tag, tag));
			(entry.categories || []).forEach((category) => addTagSource('category', category, `Kategorie · ${category}`));
			if (entry.entry_tag) addTagSource('entry_tag', entry.entry_tag, `Eintrag · ${entry.name}`);
		});
		Object.values(config.index.categories || {}).forEach((categories) => categories.forEach((category) => addTagSource('category', category, `Kategorie · ${category}`)));
		Object.values(config.index.event_tags || {}).forEach((tags) => tags.forEach((tag) => addTagSource('tag', tag, tag)));
		if (config.index.currency) addTagSource('currency', config.index.currency.id, `Währung · ${config.index.currency.name}`);
		const tagCounts = new Map();
		tagSources.forEach(({ caption }) => tagCounts.set(caption, (tagCounts.get(caption) || 0) + 1));
		[...tagSources.values()].sort((a, b) => a.caption.localeCompare(b.caption, 'de')).forEach(({ source, value, caption }) => {
			if (tagCounts.get(caption) > 1) caption += ` · ${value}`;
			const row = node('div', null); row.append(node('strong', caption));
			addPalette(row, `„${caption}“ als Wert`, tagValueStep(value));
			if (source === 'entry_tag') addEntryCheck(row, `„${caption}“ im Ereignis prüfen`, value);
			else if (source !== 'currency') addPalette(row, `„${caption}“ im Ereignis prüfen`, eventTagStep(source, value));
			tagPanel.append(row);
		});
		activateTab('basic', false);
		palette.append(paletteTabs, palettePanels, node('h4', 'Gespeicherte Physikregeln'));
		const librarySearch = node('input', null, { type: 'search', 'aria-label': 'Physikregeln suchen', placeholder: 'Name, Beschreibung oder Kennung' });
		const libraryFilter = node('select', null, { 'aria-label': 'Physikregeln nach Geltung filtern' });
		Object.entries({ all: 'Alle Physikregeln', normal: 'Ohne globale Regel', active: 'Globale Regeln · aktiv', inactive: 'Globale Regeln · deaktiviert' })
			.forEach(([value, caption]) => libraryFilter.append(node('option', caption, { value })));
		libraryFilter.value = 'all';
		const libraryTrigger = node('select', null, { 'aria-label': 'Physikregeln nach Auslöser filtern' });
		libraryTrigger.append(node('option', 'Alle Auslöser', { value: '' }));
		Object.entries(config.triggers).forEach(([id, trigger]) => libraryTrigger.append(node('option', triggerCaption(trigger), { value: id })));
		const libraryStatus = node('p', '', { role: 'status', 'aria-live': 'polite' });
		const libraryList = node('div', null, { class: 'pspp-program-library-list' });
		const libraryNav = node('nav', null, { 'aria-label': 'Seiten der Regelbibliothek' });
		let libraryPage = 0;
		const previousPage = button('Zurück', () => { libraryPage--; renderLibrary(); });
		const nextPage = button('Weiter', () => { libraryPage++; renderLibrary(); });
		libraryNav.append(previousPage, nextPage);
		const renderLibrary = () => {
			const query = librarySearch.value.trim().toLocaleLowerCase('de');
			const matches = Object.entries(config.programs).filter(([id, saved]) => {
				const global = saved.steps.find((step) => step.type === 'global');
				const type = global ? (global.enabled ? 'active' : 'inactive') : 'normal';
				return (libraryFilter.value === 'all' || libraryFilter.value === type) &&
					(!libraryTrigger.value || (global && global.trigger === libraryTrigger.value)) &&
					`${saved.name} ${saved.description} ${id}`.toLocaleLowerCase('de').includes(query);
			}).sort((a, b) => a[1].name.localeCompare(b[1].name, 'de') || a[0].localeCompare(b[0]));
			const pages = Math.max(1, Math.ceil(matches.length / 10));
			libraryPage = Math.max(0, Math.min(libraryPage, pages - 1));
			libraryStatus.textContent = matches.length
				? `${matches.length} ${matches.length === 1 ? 'Physikregel' : 'Physikregeln'} · Seite ${libraryPage + 1} von ${pages}`
				: 'Keine passenden Physikregeln gefunden.';
			libraryList.replaceChildren();
			matches.slice(libraryPage * 10, libraryPage * 10 + 10).forEach(([id, saved]) => {
				const entry = node('div', null, { class: 'pspp-program-library-entry' });
				const global = saved.steps.find((step) => step.type === 'global');
				entry.append(node('strong', saved.name));
				entry.append(node('small', global ? `Globale Regel · ${global.enabled ? 'aktiv' : 'deaktiviert'} · ${config.triggers[global.trigger] ? triggerCaption(config.triggers[global.trigger]) : 'Kein Auslöser'}` : 'Physikregel'));
				entry.append(node('small', `Kennung: ${id}`));
				if (id === config.id) entry.append(node('span', 'Wird bearbeitet', { 'aria-current': 'true' }));
				else entry.append(node('a', 'Bearbeiten', { href: editorUrl(id), 'aria-label': `${saved.name} bearbeiten` }));
				if (id !== config.id) addPalette(entry, 'Als Baustein hinzufügen', makeStep('macro', id));
				addPalette(entry, 'Kennung als Wert', tagValueStep(id));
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
		examples.append(node('p', 'Optionaler Ereigniskontext als JSON: Nur diese Testvorschau führt passende globale Regeln aus. Leer lassen für die normale Regelvorschau.'));
		const eventContext = node('textarea', null, { rows: '6', 'aria-label': 'Ereigniskontext für die Testvorschau', placeholder: '{"event":"item_use","tags":[],"properties":{},"reaction_total":null,"success":null,"kind":null,"categories":[],"entry_tag":null}' });
		examples.append(eventContext, button('Beispiel für Gegenstandsnutzung einsetzen', () => {
			eventContext.value = JSON.stringify({ event: 'item_use', tags: [], properties: {}, reaction_total: null, success: null, kind: null, categories: [], entry_tag: null }, null, 2);
			changed();
		}));
		let actor = '0', target = '0', resultType = 'any';
		const playerRounds = config.playerRounds || {};
		let playerRound = Object.keys(playerRounds)[0] || '';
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
		characters.append(node('p', 'Die Vorschau liest freigegebene Universumsfiguren und ausgewählte Katalogvorlagen und verändert keine Spielstände. Gegenstandsgebrauch und NPC-Reaktionen sind noch nicht automatisch an die Universumsphysik angeschlossen.'));
		const untaggedItems = Object.values(config.index.items).filter((item) => !item.entry_tag).length;
		const untaggedNpcs = Object.values(config.index.npcs).filter((npc) => !npc.entry_tag).length;
		if (untaggedItems || untaggedNpcs) {
			characters.append(node('p', `${untaggedItems} ${untaggedItems === 1 ? 'Gegenstandsvorlage' : 'Gegenstandsvorlagen'} und ${untaggedNpcs} ${untaggedNpcs === 1 ? 'Bestiariumsvorlage' : 'Bestiariumsvorlagen'} haben noch kein Eintrags-Tag. Speichere die betreffenden Vorlagen erneut, damit sie auswählbar werden.`, { role: 'status' }));
		}
		characters.append(select('Handelnde Figur', actor, characterOptions, (v) => { actor = v; }),
			select('Betroffene Figur', target, characterOptions, (v) => { target = v; }));
		const pathLabel = (path) => path.replace(/^root/, 'Ablauf').replace(/\/then/g, ' → Wenn erfüllt')
			.replace(/\/else/g, ' → Sonst').replace(/\/macro/g, ' → Physikregel').replace(/\/(\d+)/g, ' → Baustein $1');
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
				else if (entry.type === 'macro') caption += ` · ${run.macros[entry.macro_id]?.name || 'Physikregel'}`;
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
				const player = operation === 'preview_player';
				const rest = player || ['prepare_execution', 'execute_program'].includes(operation);
				const round = playerRounds[playerRound];
				if (player && !round) { feedback.textContent = 'Wähle eine eigene aktive Spielrunde aus.'; return; }
				const response = player
					? await fetch(round.url, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
						headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
						body: JSON.stringify({ epoch: round.epoch, program: submittedProgram }) })
					: rest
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
					config.programs[config.id] = submittedProgram; renderLibrary(); refreshRuleMacros();
					if (submittedChange === changeNumber) {
						dirty = false;
						feedback.textContent = 'Physikregel gespeichert. Andere geöffnete Formulare benötigen einen Seitenneuladevorgang.';
					} else {
						feedback.textContent = 'Physikregel gespeichert; spätere Änderungen im Editor sind noch nicht gespeichert.';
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
						data.global_runs.forEach((run) => showRun(run.result, `Globale Regel: ${run.result.program.name} · ${triggerCaption(run.trigger)}`, submittedCharacters));
						showRun(data.result, `Physikregel: ${data.result.program.name}`, submittedCharacters);
					} else { showRun(data, `Physikregel: ${data.program.name}`, submittedCharacters); }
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
		const characterPreview = node('details', null);
		characterPreview.append(node('summary', 'Vorschau mit Universumsfiguren'), characters);
		const playerPreview = node('details', null);
		playerPreview.append(node('summary', 'Vorschau mit eigenem Spielcharakter'),
			node('p', 'Nur deine eigene aktive Teilnahme: Werte einschließlich Ausrüstung, Avatar, Inventar und Slots. Diese Vorschau verändert nichts und unterstützt noch keine Wirkungen, Regelaufrufe oder Ereignisse.'));
		if (playerRound) {
			playerPreview.append(select('Eigene Spielrunde', playerRound, Object.fromEntries(Object.entries(playerRounds).map(([id, round]) => [id, round.name])), (value) => { playerRound = value; }),
				button('Spielervorschau', () => request('preview_player')));
		} else playerPreview.append(node('p', 'Keine eigene aktive Teilnahme in diesem Universum gefunden.'));
		examples.append(button('Vorschau mit Beispielwerten', () => request('preview')));
		canvas.append(button('Physikregel speichern', () => request('save')), characterPreview, playerPreview, examples, feedback, output);
		edit.append(palette, canvas); app.append(edit);
		const rulePanel = node('section', null, { class: 'pspp-card', 'aria-label': 'Regelcontainer' });
		rulePanel.append(node('p', 'Diese früher gespeicherten Container bleiben getrennt erhalten. Neue Physikregeln werden oben direkt als Ablauf erstellt.'));
		config.ruleContainers ||= {};
		let ruleId = '', ruleVersion = 0, rulePending = false;
		const blankRule = () => ({ version: 1, name: '', description: '', macros: [], result_type: 'any' });
		let rule = blankRule();
		const ruleFeedback = node('p', '', { role: 'status', 'aria-live': 'polite' });
		const ruleOutput = node('div', null, { 'aria-label': 'Regelvorschau', 'aria-live': 'polite' });
		const ruleSelector = node('select', null, { 'aria-label': 'Regel auswählen' });
		const refreshRuleSelector = () => {
			ruleSelector.replaceChildren(node('option', 'Neue Regel', { value: '' }));
			Object.entries(config.ruleContainers).sort((a, b) => a[1].name.localeCompare(b[1].name, 'de')).forEach(([id, saved]) => {
				ruleSelector.append(node('option', saved.name, { value: id }));
			});
			ruleSelector.value = ruleId;
		};
		const ruleName = node('input', null, { 'aria-label': 'Name der Regel' });
		const ruleDescription = node('textarea', null, { 'aria-label': 'Beschreibung der Regel', rows: '3' });
		const ruleResult = node('select', null, { 'aria-label': 'Ergebnistyp der Regel' });
		Object.entries({ any: 'Keine Typvorgabe', number: 'Zahl', text: 'Text oder Tag', boolean: 'Ja / Nein' })
			.forEach(([value, caption]) => ruleResult.append(node('option', caption, { value })));
		const ruleMacro = node('select', null, { 'aria-label': 'Physikregel für den Container auswählen' });
		const ruleSteps = node('ol', null, { class: 'pspp-rule-steps', 'aria-label': 'Physikregeln des Containers' });
		const markRuleChanged = () => { ruleDirty = true; ruleVersion++; ruleOutput.replaceChildren(); };
		const dropRuleMacro = (index) => {
			if (!drag || drag.step.type !== 'macro' || !config.programs[drag.step.id]) {
				ruleFeedback.textContent = 'Ziehe eine gespeicherte Physikregel in den Container.'; return;
			}
			if (drag.ruleIndex !== undefined) {
				const from = drag.ruleIndex;
				if (from < index) index--;
				rule.macros.splice(from, 1);
			}
			rule.macros.splice(index, 0, drag.step.id);
			drag = null; ruleFeedback.textContent = ''; markRuleChanged(); renderRuleSteps();
		};
		ruleSteps.addEventListener('dragover', (event) => { event.preventDefault(); event.stopPropagation(); });
		ruleSteps.addEventListener('drop', (event) => {
			event.preventDefault(); event.stopPropagation(); dropRuleMacro(rule.macros.length);
		});
		const refreshRuleMacros = () => {
			const current = ruleMacro.value;
			ruleMacro.replaceChildren(node('option', 'Physikregel auswählen', { value: '' }));
			Object.entries(config.programs).sort((a, b) => a[1].name.localeCompare(b[1].name, 'de')).forEach(([id, macro]) => {
				ruleMacro.append(node('option', macro.name, { value: id }));
			});
			ruleMacro.value = current;
		};
		const renderRuleSteps = () => {
			ruleSteps.replaceChildren();
			rule.macros.forEach((id, index) => {
				const row = node('li', null, { draggable: 'true' });
				row.addEventListener('dragstart', (event) => {
					event.stopPropagation(); drag = { step: makeStep('macro', id), ruleIndex: index };
					event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', 'macro');
				});
				row.addEventListener('dragend', () => { drag = null; });
				row.addEventListener('dragover', (event) => { event.preventDefault(); event.stopPropagation(); });
				row.addEventListener('drop', (event) => { event.preventDefault(); event.stopPropagation(); dropRuleMacro(index); });
				row.append(node('span', config.programs[id]?.name || 'Physikregel nicht verfügbar'));
				const up = button('Nach oben', () => {
					[rule.macros[index - 1], rule.macros[index]] = [rule.macros[index], rule.macros[index - 1]];
					markRuleChanged(); renderRuleSteps();
				});
				up.disabled = index === 0;
				const down = button('Nach unten', () => {
					[rule.macros[index + 1], rule.macros[index]] = [rule.macros[index], rule.macros[index + 1]];
					markRuleChanged(); renderRuleSteps();
				});
				down.disabled = index === rule.macros.length - 1;
				row.append(up, down, button('Entfernen', () => { rule.macros.splice(index, 1); markRuleChanged(); renderRuleSteps(); }));
				ruleSteps.append(row);
			});
		};
		const loadRule = () => {
			rule = ruleId ? structuredClone(config.ruleContainers[ruleId]) : blankRule();
			ruleName.value = rule.name; ruleDescription.value = rule.description; ruleResult.value = rule.result_type;
			ruleDirty = false; ruleVersion++; ruleOutput.replaceChildren(); renderRuleSteps();
		};
		ruleSelector.addEventListener('change', () => {
			if (rulePending) { ruleSelector.value = ruleId; ruleFeedback.textContent = 'Warte, bis die laufende Anfrage abgeschlossen ist.'; return; }
			if (ruleDirty) { ruleSelector.value = ruleId; ruleFeedback.textContent = 'Speichere oder verwirf zuerst die Änderungen an der Regel.'; return; }
			ruleId = ruleSelector.value; loadRule(); ruleFeedback.textContent = '';
		});
		ruleName.addEventListener('input', () => { rule.name = ruleName.value; markRuleChanged(); });
		ruleDescription.addEventListener('input', () => { rule.description = ruleDescription.value; markRuleChanged(); });
		ruleResult.addEventListener('change', () => { rule.result_type = ruleResult.value; markRuleChanged(); });
		const ruleContext = node('textarea', null, { rows: '4', 'aria-label': 'Testwerte der Regel' });
		ruleContext.value = '{\n  "facts": {},\n  "state": {}\n}';
		ruleContext.addEventListener('input', () => { ruleOutput.replaceChildren(); });
		const ruleRequest = async (operation) => {
			if (rulePending) return;
			if (operation === 'preview' && (!ruleId || ruleDirty)) {
				ruleFeedback.textContent = 'Speichere die Regel vor der Vorschau.'; return;
			}
			let context;
			if (operation === 'preview') {
				try { context = JSON.parse(ruleContext.value); }
				catch (error) { ruleFeedback.textContent = 'Die Testwerte sind kein gültiges JSON.'; return; }
			}
			const submittedVersion = ruleVersion, submittedRule = structuredClone(rule), submittedId = ruleId, submittedContext = ruleContext.value;
			rulePending = true; ruleFeedback.textContent = ''; ruleOutput.replaceChildren();
			try {
				const response = await fetch(config.ruleUrl, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
					body: JSON.stringify({ operation, rule_id: submittedId, revision: String(config.revision), epoch: config.epoch,
						...(operation === 'save' ? { container: submittedRule } : { context }) }) });
				const data = await response.json();
				if (!response.ok) {
					ruleFeedback.textContent = data.data?.path ? `${data.message} (${pathLabel(data.data.path)})` : data.message;
					return;
				}
				if (operation === 'save') {
					ruleId = data.id; config.revision = data.revision; config.ruleContainers[ruleId] = submittedRule;
					ruleDirty = submittedVersion !== ruleVersion; refreshRuleSelector();
					ruleFeedback.textContent = ruleDirty ? 'Regel gespeichert; spätere Änderungen sind noch nicht gespeichert.' : 'Regel gespeichert.';
				} else {
					if (submittedVersion !== ruleVersion || submittedContext !== ruleContext.value) {
						ruleFeedback.textContent = 'Die Eingaben wurden während der Vorschau geändert. Bitte prüfe die Regel erneut.'; return;
					}
					ruleFeedback.textContent = 'Regelvorschau abgeschlossen. Es wurden keine Spielstände verändert.';
					ruleOutput.append(node('p', `Endergebnis: ${shownValue(data.value)}`));
					const trace = node('ol', null);
					data.trace.forEach((entry) => trace.append(node('li', `${pathLabel(entry.path)} · ${labels[entry.type]} · ${shownValue(entry.value)}`)));
					ruleOutput.append(trace);
				}
			} catch (error) {
				ruleFeedback.textContent = operation === 'save'
					? 'Die Antwort zum Speichern fehlt. Prüfe den gespeicherten Stand, bevor du es erneut versuchst.'
					: 'Die Vorschauantwort konnte nicht empfangen werden.';
			} finally { rulePending = false; }
		};
		const ruleField = (caption, input) => {
			const label = node('label', `${caption} `); label.append(input); return label;
		};
		const ruleDetails = node('details', null);
		ruleDetails.append(node('summary', 'Beschreibung (erforderlich) und Ergebnistyp'), ruleField('Beschreibung der Regel', ruleDescription), ruleField('Ergebnistyp', ruleResult));
		const ruleTest = node('details', null);
		ruleTest.append(node('summary', 'Regel mit Testwerten prüfen'), ruleField('Testwerte als JSON', ruleContext),
			button('Regel mit Testwerten prüfen', () => ruleRequest('preview')));
		rulePanel.append(ruleField('Regel auswählen', ruleSelector), ruleField('Name der Regel', ruleName), ruleDetails,
			node('p', 'Gespeicherte Physikregeln aus der Bibliothek hierher ziehen oder unten auswählen. Die Reihenfolge lässt sich auch mit den Pfeilen ändern.'),
			ruleSteps, ruleField('Physikregel', ruleMacro),
			button('Physikregel zum Container hinzufügen', () => {
				if (!ruleMacro.value || !config.programs[ruleMacro.value]) { ruleFeedback.textContent = 'Wähle eine gespeicherte Physikregel.'; return; }
				rule.macros.push(ruleMacro.value); markRuleChanged(); renderRuleSteps();
			}), button('Änderungen an der Regel verwerfen', () => { loadRule(); ruleFeedback.textContent = 'Änderungen verworfen.'; }),
			button('Container speichern', () => ruleRequest('save')), ruleTest, ruleFeedback, ruleOutput);
		if (Object.keys(config.ruleContainers).length) {
			const legacy = node('details', null);
			legacy.append(node('summary', 'Bisherige Regelcontainer verwalten'), rulePanel);
			app.append(legacy);
		}
		refreshRuleSelector(); refreshRuleMacros(); loadRule(); render(); dirty = false;
	}
	document.querySelectorAll('[data-program-editor]').forEach(start);
})();
