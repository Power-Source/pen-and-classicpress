/* global document, window, fetch, URL */
'use strict';

(() => {
	const initializeOnce = window.psppInit || ((selector, initialize) => document.querySelectorAll(selector).forEach(initialize));
	let editorCount = 0;
	const labels = { value: 'Wert oder Quelle', variable: 'Variable speichern', math: 'Rechnen', condition: 'Wenn / sonst', outcome: 'Ergebnisbereich', effect: 'Wert verändern', condition_effect: 'Charakterzustand verändern', group_effect: 'Gruppenwerte verändern', limit: 'Grenze', roll: 'Würfeln', macro: 'Physikregel aufrufen', message: 'Frontend-Ausgabe', global: 'Globale Regel', event: 'Ereigniswert abfragen' };
	const operand = () => ({ type: 'literal', value: 0 });
	const makeStep = (type, id) => {
		switch (type) {
			case 'value': return { type, operand: operand() };
			case 'variable': return { type, name: '' };
			case 'math': return { type, operator: 'add', operand: operand(), rounding: 'nearest' };
			case 'condition': return { type, operator: 'eq', operand: operand(), then: [], else: [] };
			case 'outcome': return { type, min: 1, max: 5, label: 'Fehlschlag', then: [], else: [] };
			case 'effect': return { type, target: '', operator: 'set' };
			case 'condition_effect': return { type, condition: '', role: 'actor', scope: 'local', operation: 'set' };
			case 'group_effect': return { type, selectors: [''], domain: 'item', field_type: 'property', field: '', operator: 'add' };
			case 'limit': return { type, min: 0, max: null };
			case 'roll': return { type, expression: 'W6', mechanic: 'sum', threshold: null };
			case 'macro': return { type, id };
			case 'message': return { type, text: '', visibility: 'group' };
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
		const localScope = config.inline && config.scope !== 'universe';
		const triggerCaption = (trigger) => trigger.event === 'program_execution' && trigger.name === 'Makro manuell ausführen'
			? 'Physikregel manuell ausführen' : trigger.name;
		const app = root.querySelector('[data-program-app]');
		const edit = node('div', null, { class: 'pspp-physics-workspace' });
		const canvas = node('div', null);
		const palette = node('aside', null, { class: 'pspp-trigger-palette', 'aria-label': 'Baustein- und Regelbibliothek' });
		let drag = null, dirty = false, changeNumber = 0, pending = false, previewToken = '';
		const openSteps = new WeakSet();
		const changed = () => { dirty = true; root.dataset.programDirty = '1'; changeNumber++; previewToken = ''; execute.disabled = true; };
		canvas.addEventListener('input', changed);
		canvas.addEventListener('change', changed);
		window.addEventListener('beforeunload', (event) => {
			if (root.dataset.programDirty === '1') { event.preventDefault(); event.returnValue = ''; }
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
			{ label: 'Spielervorschau', options: [['actor:name', 'Spielercharakter · Name'], ['actor:avatar:present', 'Spielercharakter · Avatar vorhanden']] },
			{ label: 'Universumszeit', options: [] },
			{ label: 'Tischkontext (Inventar und Raster)', options: [] }
		];
		const symbols = config.index.symbols || [];
		const sourceId = (key) => symbols.find((symbol) => symbol.kind === 'source' && symbol.value === key)?.id || '';
		const effectSources = new Set();
		const addEffectSource = (key) => { const id = sourceId(key); if (id && (!localScope || /^(actor|target):/.test(key))) effectSources.add(id); };
		const numericProperty = (value) => typeof value === 'string' && /^-?(0|[1-9][0-9]{0,6})$/.test(value) && Math.abs(Number(value)) <= 1000000;
		const symbolId = (kind, value, scope) => symbols.find((symbol) => symbol.kind === kind && symbol.value === value &&
			(!scope || symbol.scope === scope) && symbol.active)?.id || '';
		const addSource = (group, key, caption) => {
			const id = sourceId(key);
			if (id) sourceGroups[group].options.push([id, caption]);
		};
		sourceGroups[4].options = [];
		const utf8Length = (value) => new TextEncoder().encode(value).length;
		const npcSourceIssue = (tag, kind, entry) => {
			if (utf8Length(`npc:${tag}:${kind}:${entry.label}`) > 200) return 'Die Quellenkennung ist länger als 200 Bytes.';
			if (kind === 'property' && utf8Length(entry.value) > 200) return 'Der Eigenschaftswert ist länger als 200 Bytes.';
			return '';
		};
		Object.values(config.index.fields).filter((field) => ['number', 'attribute', 'resource'].includes(field.type)).forEach((field) => {
			[['actor', 'Handelnde Figur'], ['target', 'Betroffene Figur']].forEach(([role, caption], index) => {
				addSource(index, `${role}:${field.id}`, `${caption} · ${field.label}`);
				addEffectSource(`${role}:${field.id}`);
			});
		});
		Object.values(config.index.fields).filter((field) => field.type === 'choice' || (field.type === 'text' && field.choices?.length)).forEach((field) => {
			[['actor', 'Handelnde Figur'], ['target', 'Betroffene Figur']].forEach(([role, caption], index) => {
				addSource(index, `choice:${role}:${field.id}`, `${caption} · Auswahl · ${field.label} (Text)`);
			});
		});
		Object.values(config.index.items).forEach((item) => {
			if (!item.entry_tag) return;
			addSource(2, `item:${item.entry_tag}:entry_tag`, `${item.name} · Eintrags-Tag`);
			Object.entries(item.properties).forEach(([name, value]) => {
				const key = `item:${item.entry_tag}:property:${name}`;
				addSource(2, key, `${item.name} · Eigenschaft: ${name}`);
				if (numericProperty(value)) addEffectSource(key);
			});
			item.tags.forEach((tag) => addSource(2, `item:${item.entry_tag}:tag:${tag}`, `${item.name} · Tag: ${tag}`));
		});
		Object.values(config.index.npcs).forEach((npc) => {
			if (!npc.entry_tag) return;
			addSource(3, `npc:${npc.entry_tag}:entry_tag`, `${npc.name} · Eintrags-Tag`);
			if (npc.level !== null && npc.level !== undefined) {
				addSource(3, `npc:${npc.entry_tag}:level`, `${npc.name} · Stufe`);
			}
			npc.properties.forEach((entry) => {
				if (!npcSourceIssue(npc.entry_tag, 'property', entry)) {
					const key = `npc:${npc.entry_tag}:property:${entry.label}`;
					addSource(3, key, `${npc.name} · Eigenschaft: ${entry.label}`);
					if (numericProperty(entry.value)) addEffectSource(key);
				}
			});
			npc.values.forEach((entry) => {
				if (!npcSourceIssue(npc.entry_tag, 'value', entry)) {
					const key = `npc:${npc.entry_tag}:value:${entry.label}`;
					addSource(3, key, `${npc.name} · Wert: ${entry.label}`);
					addEffectSource(key);
				}
			});
			npc.tags.forEach((tag) => addSource(3, `npc:${npc.entry_tag}:tag:${tag}`, `${npc.name} · Tag: ${tag}`));
		});
		addSource(4, 'actor:name', 'Spielercharakter · Name');
		addSource(4, 'actor:avatar:present', 'Spielercharakter · Avatar vorhanden');
		Object.entries(config.index.player_slots || {}).forEach(([id, slot]) => addSource(4, `actor:slot:${id}:occupied`, `Slot ${slot.label} · belegt`));
		Object.values(config.index.fields).filter((field) => field.type === 'resource').forEach((field) => addSource(4, `actor:resource:${field.id}:maximum`, `${field.label} · Maximum`));
		(config.index.time_sources || []).forEach((source) => addSource(5, source.key, source.label));
		Object.values(config.index.items).filter((item) => item.entry_tag).forEach((item) => addSource(4, `actor:inventory:entry:${item.entry_tag}`, `Inventar · ${item.name}`));
		const inventoryTags = new Set(Object.values(config.index.items).flatMap((item) => item.tags || []));
		[...inventoryTags].sort((a, b) => a.localeCompare(b, 'de')).forEach((tag) => addSource(4, `actor:inventory:tag:${tag}`, `Inventar · Tag ${tag}`));
		(config.index.table_sources || []).forEach((source) => {
			const role = /^(actor|target):inventory:instance:/.exec(source.value)?.[1];
			const caption = role ? `${role === 'actor' ? 'Handelnde Figur' : 'Betroffene Figur'} · ${source.label}` : source.label;
			addSource(6, source.value, caption);
		});
		(config.index.instance_effect_sources || []).forEach(addEffectSource);
		(config.index.participant_effect_sources || []).forEach(addEffectSource);
		(config.index.map_object_effect_sources || []).forEach(addEffectSource);
		sourceGroups.forEach((group) => {
			const counts = new Map();
			group.options.forEach(([, caption]) => counts.set(caption, (counts.get(caption) || 0) + 1));
			group.options.forEach((option) => {
				if (counts.get(option[1]) > 1) {
					const source = symbols.find((symbol) => symbol.id === option[0]);
					const identity = source?.value || option[0];
					option[1] += ` · Kennung ${identity.replace(/^(?:choice:)?(actor|target):/, '')}`;
				}
			});
		});
		const sourceSelector = (label, value, change, target = false, allowCustom = !config.inline, watchGroups = false) => {
			const container = node('div', null);
			const wrap = node('label', `${label} `);
			const input = node('select', null);
			const groups = target ? sourceGroups.map((group) => ({ ...group, options: group.options.filter(([id]) => effectSources.has(id)) })) : sourceGroups;
			if (watchGroups) {
				groups.push({ label: 'Alle Einträge mit Tag', options: symbols
					.filter((symbol) => symbol.kind === 'tag' && symbol.active)
					.map((symbol) => [symbol.id, symbol.label]) });
				groups.push({ label: 'Alle Einträge einer Kategorie', options: symbols
					.filter((symbol) => symbol.kind === 'category' && symbol.active)
					.map((symbol) => [symbol.id, `${symbol.scope === 'item' ? 'Gegenstände' : 'Bestiarium'} · ${symbol.label}`]) });
				groups.push({ label: 'Einzelner Katalogeintrag', options: symbols
					.filter((symbol) => ['item', 'bestiary_entry'].includes(symbol.kind) && symbol.active)
					.map((symbol) => [symbol.id, symbol.label]) });
			} else if (target && !localScope) {
				groups.push({ label: 'Wechselwirkung', options: [['event:changed_target', 'Der gerade geänderte Wert']] });
			}
			const known = groups.some((group) => group.options.some(([key]) => key === value));
			const legacy = groups.flatMap((group) => group.options).find(([id]) => symbols.some((symbol) => symbol.id === id && symbol.value === value));
			input.append(node('option', 'Bitte auswählen', { value: '' }));
			groups.forEach((group) => {
				if (!group.options.length) return;
				const options = node('optgroup', null, { label: group.label });
				group.options.forEach(([key, caption]) => options.append(node('option', caption, { value: key })));
				input.append(options);
			});
			const custom = '__pspp_custom_source__';
			if (allowCustom) input.append(node('option', 'Eigene Quelle für Testdaten', { value: custom }));
			const customLabel = text('Eigener Name', value, (v) => change(v));
			const warning = node('p', 'Diese Quelle ist nicht im aktuellen Katalog. Ältere ID-Verknüpfungen müssen anhand des Eintrags-Tags neu ausgewählt werden.');
			const showCustom = (show) => {
				customLabel.hidden = !show;
				warning.hidden = !show || !/^(actor|target|item|npc):/.test(customLabel.querySelector('input').value);
			};
			input.value = known ? value : legacy ? legacy[0] : value && allowCustom ? custom : '';
			showCustom(allowCustom && Boolean(value) && !known && !legacy);
			if (!allowCustom && value && !known && !legacy) warning.hidden = false;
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
		const migrateReferences = (items) => items.forEach((step) => {
			if (step.operand?.type === 'source') {
				const id = sourceId(step.operand.value);
				if (id) step.operand = { type: 'symbol', value: id };
			} else if (step.operand?.type === 'literal' && typeof step.operand.value === 'string') {
				const symbol = symbols.find((entry) => entry.active && entry.value === step.operand.value &&
					['tag', 'category', 'item', 'bestiary_entry', 'physics_rule', 'event_trigger', 'group'].includes(entry.kind));
				if (symbol) step.operand = { type: 'symbol', value: symbol.id };
			}
			if (step.type === 'effect') {
				const id = sourceId(step.target);
				if (id) step.target = id;
			}
			if (step.type === 'event' && ['tag', 'category'].includes(step.source) && !/^[0-9a-f-]{36}$/i.test(step.key)) {
				const id = symbolId(step.source, step.key, step.source === 'tag' ? 'universe' : undefined);
				if (id) step.key = id;
			}
			if (['condition', 'outcome'].includes(step.type)) {
				migrateReferences(step.then);
				migrateReferences(step.else);
			}
		});
		migrateReferences(program.steps);
		const text = (label, value, change, attrs = {}) => {
			const wrap = node('label', `${label} `);
			const input = node('input', null, Object.assign({ type: 'text' }, attrs));
			input.value = value;
			input.addEventListener('input', () => change(input.value));
			wrap.append(input);
			return wrap;
		};
		const multiline = (label, value, change) => {
			const wrap = node('label', `${label} `);
			const input = node('textarea', null, { rows: '3' });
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
		const effectControls = (card, step) => {
			card.append(select('Wirkung', step.operator, {
				set: 'Setzen', add: 'Addieren', subtract: 'Abziehen',
				percent_add: 'Prozent des Zielwerts addieren', percent_subtract: 'Prozent des Zielwerts abziehen'
			}, (v) => {
				step.operator = v;
				if (v.startsWith('percent_')) step.rounding = step.rounding ?? 'nearest';
				else delete step.rounding;
				render();
			}));
			if (step.operator.startsWith('percent_')) {
				card.append(select('Rundung des Anteils', step.rounding, { down: 'Abwärts', nearest: 'Nächste Zahl', up: 'Aufwärts' }, (v) => { step.rounding = v; }));
			}
		};
		const authoring = node('fieldset', null, { class: 'pspp-physics-authoring' });
		authoring.disabled = !!config.inherited;
		canvas.append(authoring);
		authoring.append(text('Name der Physikregel', program.name, (v) => { program.name = v; }, { required: 'required' }));
		const descriptionLabel = node('label', 'Beschreibung der Physikregel ');
		const description = node('textarea', null, { required: 'required' });
		description.value = program.description;
		description.addEventListener('input', () => { program.description = description.value; });
		descriptionLabel.append(description); authoring.append(descriptionLabel);
		const playerActionLabel = node('label', null, { class: 'pspp-physics-player-action' });
		const playerAction = node('input', null, { type: 'checkbox' });
		playerAction.checked = program.player_action === true;
		playerAction.addEventListener('change', () => {
			if (playerAction.checked) program.player_action = true;
			else delete program.player_action;
		});
		playerActionLabel.append(playerAction, node('span', 'Spielenden am Tisch als Aktion anbieten'));
		authoring.append(playerActionLabel, node('p', 'Name und gegebenenfalls Varianten dieser Regel sind für Mitspielende sichtbar. Die Spielleitung prüft und bestätigt jede Aktion.'));
		if (!localScope) {
			authoring.append(select('Weitergabe an bestehende Exemplare', program.instance_propagation ?? 'none', {
			none: 'Keine Weitergabe',
			operation: 'Dieselbe Wirkung auf eigene Werte anwenden',
			copy: 'Neuen Vorlagenwert übernehmen'
		}, (value) => {
			if (value === 'none') delete program.instance_propagation;
			else program.instance_propagation = value;
		}));
			authoring.append(node('p', 'Die Weitergabe an bestehende Exemplare ist noch nicht umgesetzt. Bei „Keine Weitergabe“ können Vorlagenwirkungen manuell und bei angebundenen Spielereignissen verbindlich übernommen werden; andere Einstellungen sind nur für die Vorschau verfügbar.'));
		} else {
			authoring.append(node('p', 'Runden- und Kampagnenregeln verändern Figurenwerte, nicht universumsweite Katalogvorlagen. Regeln übergeordneter Bereiche stehen als wiederverwendbare Bausteine bereit.'));
		}
		const steps = node('div', null); authoring.append(steps);
		const stepDetail = (step) => {
			if (step.type === 'macro') return config.programs[step.id]?.name || `${step.id} (nicht verfügbar)`;
			if (step.type === 'variable') return step.name || 'Name fehlt';
			if (step.type === 'roll') return step.expression;
			if (step.type === 'message') return step.text || 'Mitteilung eingeben';
			if (step.type === 'event') return step.key || step.source;
			if (step.type === 'global') return config.triggers[step.trigger] ? triggerCaption(config.triggers[step.trigger]) : 'Auslöser auswählen';
			if (step.type === 'effect') return symbols.find((symbol) => symbol.id === step.target)?.label || step.target || 'Ziel auswählen';
			if (step.type === 'condition_effect') return symbols.find((symbol) => symbol.id === step.condition)?.label || step.condition || 'Zustand auswählen';
			if (step.type === 'group_effect') return step.field || 'Gruppe und Wert auswählen';
			if (step.type === 'limit') return `${step.min ?? '–'} bis ${step.max ?? '–'}`;
			if (step.type === 'outcome') return `${step.label}: ${step.min}–${step.max}`;
			if (step.operand) {
				const value = step.operand.value === '' ? 'auswählen' :
					(step.operand.type === 'symbol' ? symbols.find((symbol) => symbol.id === step.operand.value)?.label : '') ||
					(step.operand.type === 'condition' ? symbols.find((symbol) => symbol.id === step.operand.value.split(':')[1])?.label : '') ||
					String(step.operand.value);
				const operator = { add: '+', subtract: '−', multiply: '×', divide: '÷', percent: 'Prozent:', eq: '=', neq: '≠', gt: '>', gte: '≥', lt: '<', lte: '≤' }[step.operator] || '';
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
				const choices = {};
				Object.entries(labels).forEach(([type, caption]) => {
					if (localScope && type === 'group_effect') return;
					if (type !== 'global' || items === program.steps) choices[type] = caption;
				});
				const insertion = node('select', null, { 'aria-label': `Baustein in ${title || 'Ablauf'} einfügen` });
				insertion.append(node('option', 'Baustein auswählen', { value: '' }));
				Object.entries(choices).forEach(([type, caption]) => insertion.append(node('option', caption, { value: type })));
				const macroChoice = node('select', null, { 'aria-label': `Physikregel für ${title || 'Ablauf'} auswählen`, hidden: 'hidden' });
				insertion.addEventListener('change', () => {
					const isMacro = insertion.value === 'macro';
					macroChoice.hidden = !isMacro;
					if (isMacro) {
						macroChoice.replaceChildren(node('option', 'Gespeicherte Physikregel auswählen', { value: '' }));
						Object.entries(config.programs).filter(([id]) => id !== config.id).forEach(([id, saved]) => {
							macroChoice.append(node('option', saved.name, { value: id }));
						});
					}
				});
				area.append(insertion, macroChoice, button('Hier einfügen', () => {
					const selected = insertion.value;
					if (!selected) { feedback.textContent = 'Wähle zuerst einen Baustein aus.'; return; }
					const id = selected === 'macro' ? macroChoice.value : undefined;
					if (selected === 'macro' && !id) { feedback.textContent = 'Wähle die aufzurufende Physikregel aus.'; return; }
					if (selected === 'global' && program.steps.some((step) => step.type === 'global')) {
						feedback.textContent = 'Der globale Parameter darf nur einmal im Hauptablauf stehen.'; return;
					}
					items.push(makeStep(selected, id)); render();
				}));
				area.addEventListener('dragover', (event) => { event.preventDefault(); event.stopPropagation(); });
				area.addEventListener('drop', (event) => {
					event.preventDefault(); event.stopPropagation();
					if (!drag) return;
					if (drag.step.type === 'global' && (items !== program.steps || (!drag.list && program.steps.some((step) => step.type === 'global')))) {
						feedback.textContent = 'Der globale Parameter darf nur einmal im Hauptablauf stehen.'; return;
					}
					if (drag.list === items && items.includes(drag.step)) items.splice(items.indexOf(drag.step), 1);
					else if (drag.list) {
						if (['condition', 'outcome'].includes(drag.step.type) && contains(drag.step, items)) return;
						drag.list.splice(drag.list.indexOf(drag.step), 1);
					}
					items.push(drag.step); drag = null; render();
				});
				items.forEach((step, index) => {
					const card = node('details', null, { class: 'pspp-program-step', draggable: String(!config.inherited) });
					card.open = openSteps.has(step);
					card.addEventListener('toggle', () => { if (card.open) openSteps.add(step); else openSteps.delete(step); });
					card.addEventListener('dragstart', (event) => { event.stopPropagation(); drag = { list: items, step }; event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', step.type); });
					card.addEventListener('dragend', () => { drag = null; });
					card.addEventListener('dragover', (event) => { event.preventDefault(); event.stopPropagation(); });
					card.addEventListener('drop', (event) => {
						event.preventDefault(); event.stopPropagation();
						if (!drag || drag.step === step || (['condition', 'outcome'].includes(drag.step.type) && contains(drag.step, items))) return;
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
						const kind = step.operand.type === 'literal' ? typeof step.operand.value :
							step.operand.type === 'symbol' ? (symbols.find((symbol) => symbol.id === step.operand.value)?.kind === 'source' ? 'source' : 'symbol') : step.operand.type;
						card.append(select('Quelle', kind, { number: 'Zahl', string: 'Text', boolean: 'Ja / Nein', source: 'Quelle', condition: 'Aktiver Charakterzustand', symbol: 'Indexwert (z. B. Tag oder Kategorie)', variable: 'Variable im Ablauf' }, (v) => {
							step.operand.type = ['source', 'condition', 'symbol', 'variable'].includes(v) ? v : 'literal';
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
						else if (kind === 'condition') {
							const options = { '': 'Zustand und Figur auswählen' };
							symbols.filter((symbol) => symbol.active && symbol.kind === 'condition').forEach((symbol) => {
								options[`actor:${symbol.id}`] = `Handelnde Figur · ${symbol.label}`;
								options[`target:${symbol.id}`] = `Betroffene Figur · ${symbol.label}`;
							});
							if (step.operand.value && !options[step.operand.value]) options[step.operand.value] = `${step.operand.value} (nicht verfügbar)`;
							card.append(select('Zustand auswählen', step.operand.value, options, (v) => { step.operand.value = v; }));
						}
						else if (kind === 'symbol') {
							const options = { '': 'Indexwert auswählen' };
							symbols.filter((symbol) => symbol.active && symbol.kind !== 'source').forEach((symbol) => { options[symbol.id] = symbol.label; });
							if (step.operand.value && !options[step.operand.value]) options[step.operand.value] = `${step.operand.value} (nicht verfügbar)`;
							card.append(select('Indexwert auswählen', step.operand.value, options, (v) => { step.operand.value = v; }));
						}
						else if (kind === 'variable') card.append(text('Variablenname', step.operand.value, (v) => { step.operand.value = v; }));
						else card.append(sourceSelector('Wert auswählen', step.operand.value, (v) => { step.operand.value = v; }));
					}
					if (step.type === 'variable') card.append(text('Variablenname', step.name, (v) => { step.name = v; }));
					if (step.type === 'message') {
						card.append(multiline('Mitteilung', step.text, (v) => { step.text = v; }));
						card.append(node('p', 'Der Platzhalter {Ergebnis} wird beim Ausführen durch den aktuellen Wert ersetzt.'));
						card.append(select('Sichtbarkeit', step.visibility, {
							group: 'Im Spiel sichtbar', actor: 'Nur für handelnde Figur', target: 'Nur für betroffene Figur', gm: 'Nur für Spielleitung'
						}, (v) => { step.visibility = v; }));
						card.append(node('p', 'Wähle die Sichtbarkeit passend zu den verwendeten Quellen. Werte aus Figuren- oder Bestiariumseinträgen können vertraulich sein.'));
					}
					if (step.type === 'math') {
						card.append(select('Rechenart', step.operator, { add: '+', subtract: '−', multiply: '×', divide: '÷', percent: 'Prozent des aktuellen Werts' }, (v) => { step.operator = v; }));
						card.append(select('Rundung', step.rounding, { down: 'Abwärts', nearest: 'Nächste Zahl', up: 'Aufwärts' }, (v) => { step.rounding = v; }));
					}
					if (step.type === 'condition') {
						card.append(select('Vergleich', step.operator, { eq: '=', neq: '≠', gt: '>', gte: '≥', lt: '<', lte: '≤' }, (v) => { step.operator = v; }));
						card.append(list(step.then, 'Wenn erfüllt'), list(step.else, 'Sonst'));
					}
					if (step.type === 'outcome') {
						card.append(text('Ergebnisname', step.label, (v) => { step.label = v; }));
						card.append(number('Von', step.min, (v) => { step.min = v; }));
						card.append(number('Bis', step.max, (v) => { step.max = v; }));
						card.append(node('p', 'Grenzen sind einschließlich. Bei nicht passendem Wert läuft „Sonst“ weiter, etwa zum nächsten Ergebnisbereich.'));
						card.append(list(step.then, `${step.label || 'Ergebnis'} · ${step.min}–${step.max}`), list(step.else, 'Sonst'));
					}
					if (step.type === 'effect') {
						card.append(sourceSelector('Wirkungsziel auswählen', step.target, (v) => { step.target = v; }, true));
						card.append(node('p', 'Ein konkretes Inventarziel verändert nur dieses Exemplar, nicht seine Vorlage oder andere Exemplare. Offene Ausrüstungsanträge und Reservierungen müssen zuerst geklärt werden.'));
						if (!localScope) card.append(node('p', 'Vorlagenwirkungen können ohne Weitergabe an Exemplare übernommen werden. Der gerade geänderte Wert ist nur in einer Wechselwirkung verfügbar.'));
						effectControls(card, step);
					}
					if (step.type === 'condition_effect') {
						const conditions = { '': 'Zustand auswählen' };
						symbols.filter((symbol) => symbol.kind === 'condition' && symbol.active).forEach((symbol) => {
							conditions[symbol.id] = symbol.label;
						});
						if (step.condition && !conditions[step.condition]) conditions[step.condition] = `${step.condition} (nicht verfügbar)`;
						card.append(select('Zustand', step.condition, conditions, (v) => { step.condition = v; }));
						card.append(select('Figur', step.role, { actor: 'Handelnde Figur', target: 'Betroffene Figur' }, (v) => { step.role = v; }));
						card.append(select('Geltung', step.scope, { local: 'Nur diese Kampagne', universe: 'Universumsweit' }, (v) => { step.scope = v; }));
						card.append(select('Wirkung', step.operation, { set: 'Setzen', remove: 'Entfernen' }, (v) => { step.operation = v; }));
						card.append(node('p', 'Automatische Änderungen benötigen die Freigabe der Universumsleitung. Universumsweite Änderungen benötigen einen verknüpften Basisbogen.'));
					}
					if (step.type === 'group_effect') {
						card.append(select('Bereich', step.domain, { item: 'Gegenstandsvorlagen', npc: 'Bestiariumsvorlagen' }, (v) => {
							step.domain = v; step.field_type = 'property'; render();
						}));
						const selectors = { '': 'Tag oder Kategorie auswählen' };
						symbols.filter((symbol) => symbol.active && (symbol.kind === 'tag' ||
							(symbol.kind === 'category' && symbol.scope === step.domain))).forEach((symbol) => {
							selectors[symbol.id] = `${symbol.kind === 'tag' ? 'Tag' : 'Kategorie'} · ${symbol.label}`;
						});
						step.selectors.forEach((id, i) => {
							const options = { ...selectors };
							if (id && !options[id]) options[id] = `${id} (für diesen Bereich nicht verfügbar)`;
							card.append(select('Alle Bedingungen müssen zutreffen', id, options, (v) => { step.selectors[i] = v; }));
							if (step.selectors.length > 1) card.append(button('Bedingung entfernen', () => { step.selectors.splice(i, 1); render(); }));
						});
						if (step.selectors.length < 8) card.append(button('Tag oder Kategorie hinzufügen', () => { step.selectors.push(''); render(); }));
						if (step.domain === 'npc') card.append(select('Art des Werts', step.field_type, { property: 'Eigenschaft', value: 'Bestiariumswert' }, (v) => { step.field_type = v; }));
						card.append(text('Name des Werts', step.field, (v) => { step.field = v; }));
						effectControls(card, step);
						card.append(node('p', 'Die Wirkung wird auf jede passende Vorlage angewendet. Alle ausgewählten Tags und Kategorien müssen zutreffen; fehlende oder nichtnumerische Werte brechen die Ausführung ab.'));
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
						card.append(node('p', 'Gilt bei passenden manuellen Ausführungen, angebundenen Spielereignissen oder Wertänderungen.'));
						card.append(select('Global', String(step.enabled), { true: 'Ja', false: 'Nein' }, (v) => { step.enabled = v === 'true'; }));
						const triggers = { '': 'Auslöser auswählen' };
						Object.entries(config.triggers).forEach(([id, trigger]) => { triggers[id] = triggerCaption(trigger); });
						card.append(select('Auslöser', step.trigger, triggers, (v) => {
							step.trigger = v;
							if (config.triggers[v]?.event === 'value_changed') step.watch = '';
							else delete step.watch;
							changed(); render();
						}));
						if (config.triggers[step.trigger]?.event === 'value_changed') {
							card.append(sourceSelector('Überwachten Wert auswählen', step.watch || '', (v) => { step.watch = v; }, true, false, true));
							card.append(node('p', 'Ein Tag, eine Kategorie oder ein Eintrag überwacht Wertänderungen der zugehörigen Gegenstands- und Bestiariumsvorlagen. Endlose Wechselwirkungen brechen die gesamte Ausführung ab.'));
						}
						card.append(select('Vorrang', step.priority, { protect: 'Wert schützen', before: 'Zuerst ausführen, spätere Änderungen erlauben' }, (v) => { step.priority = v; }));
					}
					if (step.type === 'event') {
						card.append(select('Ereigniswert', step.source, {
							event: 'Ereignisart', kind: 'Art des Gegenstands, NPC oder Aktion', entry_tag: 'Eintrags-Tag',
							tag: 'Tag vorhanden', category: 'Kategorie vorhanden', property: 'Ereigniseigenschaft',
							npc_total: 'NPC-Reaktion: Ergebnis', npc_success: 'NPC-Reaktion: Erfolg',
							changed_before: 'Wertänderung: vorher', changed_after: 'Wertänderung: nachher', changed_target: 'Wertänderung: Ziel'
						}, (v) => { step.source = v; step.key = ''; render(); }));
						if (['tag', 'category', 'property'].includes(step.source)) {
							card.append(text(step.source === 'property' ? 'Eigenschaft' : step.source === 'tag' ? 'Tag' : 'Kategorie',
								step.key, (v) => { step.key = v; }));
						}
						card.append(node('p', 'Wird anhand des aktiven Spielereignisses ausgewertet.'));
					}
					area.append(card);
				});
				return area;
			}
			steps.append(list(program.steps, 'Ablauf'));
		};
		const contains = (step, target) => {
			if (!['condition', 'outcome'].includes(step.type)) return false;
			return step.then === target || step.else === target ||
				[...step.then, ...step.else].some((child) => contains(child, target));
		};
		palette.append(node('h4', 'Bausteine und Physikregeln'));
		const editorUrl = (id) => {
			const url = new URL(window.location.href);
			if (id) url.searchParams.set('pspp_program', id);
			else url.searchParams.delete('pspp_program');
			url.hash = 'pspp-program-editor';
			return url.href;
		};
		const ruleLink = (caption, id) => {
			const link = node('a', caption, { href: editorUrl(id) });
			if (config.inline) link.addEventListener('click', (event) => {
				event.preventDefault();
				root.dispatchEvent(new CustomEvent('pspp-open-physics-rule', { bubbles: true, detail: { id } }));
			});
			return link;
		};
		palette.append(ruleLink('+ Neue Physikregel', ''));
		const addPalette = (container, caption, step) => {
			const item = button(caption, () => {
				if (step.type === 'global' && program.steps.some((entry) => entry.type === 'global')) {
					feedback.textContent = 'Der globale Parameter darf nur einmal im Hauptablauf stehen.'; return;
				}
				program.steps.push(structuredClone(step)); render();
			});
			item.disabled = !!config.inherited;
			item.draggable = !config.inherited;
			item.addEventListener('dragstart', (event) => { drag = { step: structuredClone(step), list: null }; event.dataTransfer.setData('text/plain', step.type); });
			item.addEventListener('dragend', () => { drag = null; });
			container.append(item);
		};
		const paletteTabs = node('div', null, { class: 'pspp-settings-tabs', role: 'tablist', 'aria-label': 'Bausteinbereiche' });
		const palettePanels = node('div', null);
		const paletteId = `pspp-program-palette-${++editorCount}`;
		const libraries = config.index.libraries || {};
		const sectionDefinitions = Object.entries(libraries).filter(([, library]) => library.available)
			.map(([key, library]) => [key, library.label, library.description]);
		palette.append(node('p', 'Wähle eine Basisbibliothek und füge ihre Bausteine in den Ablauf ein. Gespeicherte Physikregeln lassen sich anschließend miteinander kombinieren.'));
		const sections = sectionDefinitions.map(([key, title, description]) => {
			const tab = button(title, () => activateTab(key, false));
			tab.setAttribute('role', 'tab'); tab.setAttribute('id', `${paletteId}-${key}-tab`);
			tab.setAttribute('aria-controls', `${paletteId}-${key}`);
			const panel = node('section', null, { id: `${paletteId}-${key}`, role: 'tabpanel', 'aria-labelledby': `${paletteId}-${key}-tab` });
			panel.append(node('p', description));
			paletteTabs.append(tab); palettePanels.append(panel);
			return { key, tab, panel, description };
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
		const unusedPanels = new Map();
		const panel = (key) => sections.find((section) => section.key === key)?.panel ||
			(unusedPanels.get(key) || (() => {
				const value = node('section', null, { hidden: 'hidden' });
				unusedPanels.set(key, value);
				return value;
			})());
		['value', 'variable', 'condition', 'outcome', 'effect', 'condition_effect', 'group_effect', 'message', 'global', 'event']
			.filter((type) => !localScope || type !== 'group_effect')
			.forEach((type) => addPalette(panel('basic'), labels[type], makeStep(type)));
		const playerPanel = panel('player');
		const playerSource = (key) => ({ type: 'value', operand: sourceId(key)
			? { type: 'symbol', value: sourceId(key) } : { type: 'source', value: key } });
		(config.index.time_sources || []).forEach((source) => addPalette(panel('time'), source.label, playerSource(source.key)));
		addPalette(playerPanel, 'Name des Spielercharakters', playerSource('actor:name'));
		addPalette(playerPanel, 'Avatar vorhanden', playerSource('actor:avatar:present'));
		Object.values(config.index.fields).filter((field) => ['number', 'attribute', 'resource'].includes(field.type)).forEach((field) => {
			const progression = config.index.progression;
			const role = progression && field.id === progression.experience_field ? ' · Erfahrung' :
				(progression && field.id === progression.level_field ? ' · Stufe' : '');
			addPalette(playerPanel, field.label.toLocaleLowerCase('de') === role.slice(3).toLocaleLowerCase('de') ? field.label : `${field.label}${role}`, playerSource(`actor:${field.id}`));
			if (field.type === 'resource') addPalette(playerPanel, `${field.label} · Maximum`, playerSource(`actor:resource:${field.id}:maximum`));
		});
		Object.values(config.index.fields).filter((field) => field.type === 'choice' || (field.type === 'text' && field.choices?.length)).forEach((field) => {
			addPalette(playerPanel, `${field.label} · Auswahl (Text)`, playerSource(`choice:actor:${field.id}`));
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
		(config.index.table_sources || []).forEach((source) => addPalette(playerPanel, source.label, playerSource(source.value)));
		['math', 'limit', ...(config.index.dice.length ? ['roll'] : [])].forEach((type) => {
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
		const symbolValueStep = (id) => ({ type: 'value', operand: { type: 'symbol', value: id } });
		const tagValueStep = (value, kind = 'tag', scope = 'universe') => {
			const id = symbolId(kind, value, scope);
			return id ? symbolValueStep(id) : { type: 'value', operand: { type: 'literal', value } };
		};
		const eventTagStep = (source, key, scope) => ({
			type: 'event', source, key: ['tag', 'category'].includes(source)
				? symbolId(source, key, source === 'tag' ? 'universe' : scope) || key : key
		});
		const addEntryCheck = (container, caption, entryTag) => {
			container.append(button(caption, () => {
				program.steps.push(eventTagStep('entry_tag', ''), {
					type: 'condition', operator: 'eq', operand: symbolValueStep(entryTag).operand, then: [], else: []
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
						const categoryScope = kind === 'items' ? 'item' : 'npc';
						addPalette(group, `Kategorie „${category}“ als Wert`, tagValueStep(category, 'category', categoryScope));
						addPalette(group, `Kategorie „${category}“ im Ereignis prüfen`, eventTagStep('category', category, categoryScope));
					}
					const counts = new Map();
					records.forEach((entry) => counts.set(entry.name, (counts.get(entry.name) || 0) + 1));
					records.sort((a, b) => a.name.localeCompare(b.name, 'de')).forEach((entry) => {
						const caption = counts.get(entry.name) > 1 ? `${entry.name} · ${entry.entry_tag || 'Tag fehlt'}` : entry.name;
						const row = node('div', null); row.append(node('strong', caption));
						if (entry.entry_tag) {
							addPalette(row, `Eintrags-Tag von „${caption}“ als Wert`, symbolValueStep(entry.entry_tag));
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
								const sourceStep = (key) => playerSource(`npc:${entry.entry_tag}:${key}`);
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
			addPalette(currencyPanel, 'Währungskennung als Wert', { type: 'value', operand: { type: 'literal', value: currency.id } });
			addPalette(currencyPanel, 'Währungsname als Wert', { type: 'value', operand: { type: 'literal', value: currency.name } });
			addPalette(currencyPanel, 'Währungssymbol als Wert', { type: 'value', operand: { type: 'literal', value: currency.symbol } });
		}
		const tagPanel = panel('tags');
		tagPanel.append(node('p', 'Tags erhalten eine stabile Kennung und können als Werte oder Ereignisbedingungen eingefügt werden. Ereignisbedingungen werden mit den aktiven Spielereignissen abgeglichen.'));
		const customTag = node('input', null, { 'aria-label': 'Eigenes Tag', placeholder: 'Tag eingeben' });
		const addCustomTag = async (asEvent) => {
			const value = customTag.value.trim();
			if (!value) { feedback.textContent = 'Gib ein Tag ein.'; return; }
			if (pending) return;
			pending = true;
			feedback.textContent = '';
			try {
				const response = await fetch(config.restUrl, {
					method: 'POST', credentials: 'same-origin', cache: 'no-store',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
					body: JSON.stringify({ operation: 'create_symbol', kind: 'tag', scope: 'universe',
						key: value, label: value, revision: String(config.revision), epoch: config.epoch })
				});
				const payload = await response.json();
				if (!response.ok) throw new Error(payload.message || 'Das Tag konnte nicht im Symbolindex angelegt werden.');
				config.revision = payload.universe_revision;
				symbols.splice(0, symbols.length, ...payload.symbols);
				config.index.symbols = symbols;
				const symbol = payload.symbols.find((entry) => entry.kind === 'tag' &&
					(entry.value === value || entry.label === value || entry.aliases?.includes(value)));
				if (!symbol) throw new Error('Das gespeicherte Tag fehlt in der Antwort des Symbolindex.');
				program.steps.push(asEvent
					? { type: 'event', source: 'tag', key: symbol.id }
					: symbolValueStep(symbol.id));
				customTag.value = '';
				render();
			} catch (error) {
				feedback.textContent = error instanceof Error ? error.message : 'Das Tag konnte nicht im Symbolindex angelegt werden.';
			} finally {
				pending = false;
			}
		};
		if (config.canCreateSymbols !== false) {
			tagPanel.append(customTag, button('Eigenes Tag als Wert hinzufügen', () => addCustomTag(false)),
				button('Eigenes Tag im Ereignis prüfen', () => addCustomTag(true)));
		}
		const tagSources = new Map();
		const addTagSource = (source, value, caption, scope = 'universe') =>
			tagSources.set(`${source}\0${scope}\0${value}`, { source, value, caption, scope });
		(config.index.gallery_tags || []).forEach((tag) => addTagSource('tag', tag, tag));
		(config.index.chapter_tags || []).forEach((tag) => addTagSource('tag', tag, tag));
		Object.values(config.index.items).forEach((entry) => {
			(entry.tags || []).forEach((tag) => addTagSource('tag', tag, tag));
			(entry.categories || []).forEach((category) => addTagSource('category', category, `Kategorie · ${category}`, 'item'));
			if (entry.entry_tag) addTagSource('entry_tag', entry.entry_tag, `Eintrag · ${entry.name}`);
		});
		Object.values(config.index.npcs).forEach((entry) => {
			(entry.tags || []).forEach((tag) => addTagSource('tag', tag, tag));
			(entry.categories || []).forEach((category) => addTagSource('category', category, `Kategorie · ${category}`, 'npc'));
			if (entry.entry_tag) addTagSource('entry_tag', entry.entry_tag, `Eintrag · ${entry.name}`);
		});
		Object.entries(config.index.categories || {}).forEach(([scope, categories]) =>
			categories.forEach((category) => addTagSource('category', category, `Kategorie · ${category}`, scope)));
		Object.values(config.index.event_tags || {}).forEach((tags) => tags.forEach((tag) => addTagSource('tag', tag, tag)));
		if (config.index.currency) addTagSource('currency', config.index.currency.id, `Währung · ${config.index.currency.name}`);
		const tagCounts = new Map();
		tagSources.forEach(({ caption }) => tagCounts.set(caption, (tagCounts.get(caption) || 0) + 1));
		[...tagSources.values()].sort((a, b) => a.caption.localeCompare(b.caption, 'de')).forEach(({ source, value, caption, scope }) => {
			if (tagCounts.get(caption) > 1) caption += ` · ${value}`;
			const row = node('div', null); row.append(node('strong', caption));
			addPalette(row, `„${caption}“ als Wert`, source === 'entry_tag'
				? symbolValueStep(value) : tagValueStep(value, source, scope));
			if (source === 'entry_tag') addEntryCheck(row, `„${caption}“ im Ereignis prüfen`, value);
			else if (source !== 'currency') addPalette(row, `„${caption}“ im Ereignis prüfen`, eventTagStep(source, value, scope));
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
				else if (!config.editablePrograms || config.editablePrograms.includes(id)) {
					const link = ruleLink('Bearbeiten', id);
					link.setAttribute('aria-label', `${saved.name} bearbeiten`); entry.append(link);
				} else entry.append(node('span', 'Aus übergeordnetem Geltungsbereich · hier nur als Baustein verwendbar'));
				if (id !== config.id) addPalette(entry, 'Als Baustein hinzufügen', makeStep('macro', id));
				addPalette(entry, 'Kennung als Wert', tagValueStep(id, 'physics_rule'));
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
		let actor = '0', target = '0', resultType = 'any';
		const mapTokens = { actor: '', target: '' };
		const playerRounds = config.playerRounds || {};
		let playerRound = Object.keys(playerRounds)[0] || '';
		const characterOptions = { 0: 'Keine Figur', ...config.characters };
		const sourceLabels = new Map(sourceGroups.flatMap((group) => group.options));
		sourceGroups.forEach((group) => group.options.forEach(([id, caption]) => {
			const source = symbols.find((symbol) => symbol.id === id);
			if (source) sourceLabels.set(source.value, caption);
		}));
		const sourceCaption = (key, selection = { actor, target }) => {
			let caption = sourceLabels.get(key) || key;
			if ((key.startsWith('actor:') || key.startsWith('choice:actor:')) && config.characters[selection.actor]) caption = caption.replace('Handelnde Figur ·', `${config.characters[selection.actor]} (handelnd) ·`);
			if ((key.startsWith('target:') || key.startsWith('choice:target:')) && config.characters[selection.target]) caption = caption.replace('Betroffene Figur ·', `${config.characters[selection.target]} (betroffen) ·`);
			return caption;
		};
		const displayState = (state, selection) => Object.entries(state).map(([key, value]) => ({ Quelle: sourceCaption(key, selection), Wert: value }));
		const displayTrace = (trace, selection) => trace.map((entry) => entry.target ? { ...entry, target: sourceCaption(entry.target, selection) } : entry);
		const displayMessage = (message, selection) => {
			sourceLabels.forEach((caption, key) => { message = message.split(`„${key}“`).join(`„${sourceCaption(key, selection)}“`); });
			return message;
		};
		const characters = node('fieldset', null);
		const previewCaption = config.inline ? 'Vorschau mit Figuren am Tisch' : 'Vorschau mit Universumsfiguren';
		characters.append(node('legend', previewCaption));
		characters.append(node('p', config.inline
			? 'Wähle die handelnde und gegebenenfalls betroffene Figur dieses Tisches. Die Vorschau verändert nichts. Speichere die Regel, bereite die verbindliche Vorschau vor und übernimm sie ausdrücklich. Gemeinsame Ressourcen können dabei den Universumsbasisbogen verändern.'
			: 'Die Vorschau liest freigegebene Universumsfiguren, ihre konkreten Inventare und ausgewählte Katalogvorlagen und verändert keine Spielstände. Figuren-, Exemplar- und Vorlagenwirkungen können anschließend verbindlich übernommen werden; Vorlagenwirkungen nur ohne Weitergabe an bestehende Exemplare.'));
		const untaggedItems = Object.values(config.index.items).filter((item) => !item.entry_tag).length;
		const untaggedNpcs = Object.values(config.index.npcs).filter((npc) => !npc.entry_tag).length;
		if (untaggedItems || untaggedNpcs) {
			characters.append(node('p', `${untaggedItems} ${untaggedItems === 1 ? 'Gegenstandsvorlage' : 'Gegenstandsvorlagen'} und ${untaggedNpcs} ${untaggedNpcs === 1 ? 'Bestiariumsvorlage' : 'Bestiariumsvorlagen'} haben noch kein Eintrags-Tag. Speichere die betreffenden Vorlagen erneut, damit sie auswählbar werden.`, { role: 'status' }));
		}
		const actorControl = select('Handelnde Figur', actor, characterOptions, (v) => { actor = v; });
		const targetControl = select('Betroffene Figur', target, characterOptions, (v) => { target = v; });
		characters.append(actorControl, targetControl);
		let actionKind = '', actionTags = '', actionRequestId = '';
		if (config.inline) {
			const actionChanged = () => { changeNumber++; previewToken = ''; execute.disabled = true; };
			const actionFields = node('div', null);
			actionFields.addEventListener('input', (event) => event.stopPropagation());
			actionFields.addEventListener('change', (event) => event.stopPropagation());
			const kindControl = text('Aktionskennung', actionKind, (value) => { actionKind = value; actionChanged(); },
				{ 'aria-label': 'Aktionskennung', maxlength: '40', autocomplete: 'off' });
			const tagsControl = text('Aktions-Tags (kommagetrennt)', actionTags, (value) => { actionTags = value; actionChanged(); },
				{ 'aria-label': 'Aktions-Tags (kommagetrennt)', autocomplete: 'off' });
			let requests = config.actionRequests || [];
			let requestSignature = JSON.stringify(requests);
			{
				const recommendation = node('div', null, { 'aria-live': 'polite' });
				const choices = { '': 'Keine eingereichte Spielaktion' };
				requests.forEach((request) => { choices[request.id] = `${config.characters[request.actor] || request.actor}: ${request.rule_name ? request.rule_name + ' – ' : ''}${request.description}`; });
				const requestControl = select('Eingereichte Spielaktion', '', choices, (id) => {
					actionRequestId = id;
					const request = requests.find((entry) => entry.id === id);
					recommendation.replaceChildren();
					if (request && request.rule_id) {
						if (request.rule_id === config.id) recommendation.append(node('p', `Gewählte Aktion: ${request.rule_name}`));
						else if (config.programs[request.rule_id]) {
							recommendation.append(button(`Physikregel „${request.rule_name}“ öffnen`, () => {
								root.dispatchEvent(new CustomEvent('pspp-open-physics-rule', { bubbles: true, detail: { id: request.rule_id, requestId: request.id } }));
							}));
						} else recommendation.append(node('p', 'Die gewünschte Physikregel ist nicht mehr verfügbar. Wähle eine andere Regel oder lehne die Aktion ab.', { role: 'status' }));
					}
					actorControl.querySelector('select').disabled = !!request;
					targetControl.querySelector('select').disabled = !!request && (!!request.target || !!request.target_token);
					kindControl.querySelector('input').disabled = !!request;
					tagsControl.querySelector('input').disabled = !!request;
					if (request) {
						actor = String(request.actor); target = String(request.target);
						if (request.target_token && config.mapTokens && config.mapTokens[request.target_token]) {
							mapTokens.target = request.target_token;
						}
						actorControl.querySelector('select').value = actor;
						targetControl.querySelector('select').value = target;
						actionKind = request.action.kind; actionTags = request.action.tags.join(', ');
						kindControl.querySelector('input').value = actionKind;
						tagsControl.querySelector('input').value = actionTags;
					}
					actionChanged();
				});
				actionFields.append(requestControl, recommendation);
				if (root.dataset.actionRequest && requests.some((entry) => entry.id === root.dataset.actionRequest)) {
					const input = requestControl.querySelector('select');
					input.value = root.dataset.actionRequest;
					input.dispatchEvent(new Event('change'));
				}
				root.addEventListener('pspp-table-actions', (event) => {
					const updated = event.detail.filter((entry) => !entry.decision).map((entry) => entry.request);
					const signature = JSON.stringify(updated);
					if (signature === requestSignature) return;
					requestSignature = signature;
					requests = updated;
					const input = requestControl.querySelector('select');
					input.replaceChildren(node('option', 'Keine eingereichte Spielaktion', { value: '' }),
						...requests.map((request) => node('option', `${config.characters[request.actor] || request.actor}: ${request.rule_name ? request.rule_name + ' – ' : ''}${request.description}`, { value: request.id })));
					if (actionRequestId && !requests.some((request) => request.id === actionRequestId)) {
						actionRequestId = ''; actor = '0'; target = '0'; actionKind = ''; actionTags = '';
						actorControl.querySelector('select').disabled = false; actorControl.querySelector('select').value = actor;
						targetControl.querySelector('select').disabled = false; targetControl.querySelector('select').value = target;
						kindControl.querySelector('input').disabled = false; kindControl.querySelector('input').value = '';
						tagsControl.querySelector('input').disabled = false; tagsControl.querySelector('input').value = '';
						actionChanged();
						recommendation.replaceChildren();
						feedback.textContent = 'Die ausgewählte Spielaktion ist nicht mehr offen. Wähle eine andere Aktion.';
					}
					input.value = actionRequestId;
				});
			}
			actionFields.append(node('p', 'Lasse die Aktionskennung leer, um die Regel manuell auszuführen. Eine Kennung wie „attack“, „spell“ oder „skill“ löst globale Spielaktionsregeln aus; diese können Kennung und Tags im Ablauf prüfen.'),
				kindControl, tagsControl);
			characters.append(actionFields);
		}
		if (config.mapTokens) {
			const options = { '': 'Passende Figur automatisch', ...config.mapTokens };
			characters.append(node('p', 'Rasterquellen lesen nur die veröffentlichte Karte. Marker können auch NSCs oder Objekte sein. Luftlinie: Hundertstel Rasterzellen, aufgerundet; keine automatische Meter- oder Bewegungsregel.'));
			['actor', 'target'].forEach((role) => {
				const control = select(role === 'actor' ? 'Ausgangsmarker' : 'Zielmarker', mapTokens[role], options,
					(value) => { mapTokens[role] = value; });
				characters.append(control);
			});
		}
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
				else if (entry.type === 'condition_effect') caption += ` · ${entry.definition.label} · ${entry.role === 'actor' ? 'Handelnde Figur' : 'Betroffene Figur'} · ${entry.scope === 'local' ? 'Kampagne' : 'Universumsweit'} · ${entry.operation === 'set' ? 'setzen' : 'entfernen'}`;
				else if (entry.type === 'variable') caption += ` · ${entry.name}: ${shownValue(entry.value)}`;
				else if (entry.type === 'condition') caption += entry.matched ? ' · erfüllt' : ' · nicht erfüllt';
				else if (entry.type === 'outcome') caption += ` · ${entry.label} (${entry.min}–${entry.max}) · ${entry.matched ? 'getroffen' : 'nicht getroffen'}`;
				else if (entry.type === 'roll') caption += ` · ${entry.roll.expression}: ${shownValue(entry.value)}`;
				else if (entry.type === 'message') caption += ` · ${entry.message}`;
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
			root.dataset.programPending = '1';
			const submittedChange = changeNumber;
			const submittedCharacters = { actor, target };
			const submittedProgram = structuredClone(program);
			const executionToken = previewToken;
			previewToken = ''; execute.disabled = true;
			feedback.textContent = ''; output.textContent = '';
			try {
				const player = operation === 'preview_player';
				if (config.inline && !player && operation !== 'save' &&
					((actionKind.trim() && !/^[a-z][a-z0-9_-]{0,39}$/.test(actionKind.trim())) ||
						(!actionKind.trim() && actionTags.trim()))) {
					feedback.textContent = 'Gib eine Aktionskennung mit kleinen lateinischen Buchstaben, Ziffern, Bindestrich oder Unterstrich ein. Tags benötigen eine Aktionskennung.';
					return;
				}
				const round = playerRounds[playerRound];
				if (player && !round) { feedback.textContent = 'Wähle eine eigene aktive Spielrunde aus.'; return; }
				const response = player
					? await fetch(round.url, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
						headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
						body: JSON.stringify({ epoch: round.epoch, program: submittedProgram }) })
					: await fetch(config.restUrl, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
						headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
						body: JSON.stringify({ operation: {
							save: 'save', preview_characters: 'preview', prepare_execution: 'prepare', execute_program: 'execute'
						}[operation], program_id: config.id, program: submittedProgram, revision: String(config.revision),
						epoch: config.epoch, result_type: resultType, participants: { actor: Number(actor), target: Number(target) },
						...(config.inline && actionKind.trim() ? { action: {
							kind: actionKind.trim(),
							tags: [...new Set(actionTags.split(',').map((tag) => tag.trim()).filter(Boolean))]
						} } : {}),
						...(actionRequestId && operation !== 'save' ? { action_request_id: actionRequestId } : {}),
						...(config.mapTokens ? { map_tokens: { ...mapTokens } } : {}), token: executionToken }) });
				const payload = await response.json();
				const result = response.ok
					? { success: true, data: payload }
					: { success: false, data: { message: payload.message, path: payload.data && payload.data.path } };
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
					if (config.editablePrograms && !config.editablePrograms.includes(config.id)) config.editablePrograms.push(config.id);
					config.programs[config.id] = submittedProgram; renderLibrary();
					if (submittedChange === changeNumber) {
						dirty = false;
						root.dataset.programDirty = '0';
						feedback.textContent = 'Physikregel gespeichert. Andere geöffnete Formulare benötigen einen Seitenneuladevorgang.';
					} else {
						feedback.textContent = 'Physikregel gespeichert; spätere Änderungen im Editor sind noch nicht gespeichert.';
					}
					if (!config.inline) {
						const url = new URL(window.location.href); url.searchParams.set('pspp_program', config.id); url.hash = 'pspp-program-editor';
						window.history.replaceState(null, '', url);
					}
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
						(data.chain_runs || []).forEach((run) => showRun(run.result, `Wechselwirkung: ${run.result.program.name}`, submittedCharacters));
					} else { showRun(data, `Physikregel: ${data.program.name}`, submittedCharacters); }
				}
			} catch (error) {
				feedback.textContent = operation === 'execute_program'
					? 'Die Antwort zur Übernahme konnte nicht empfangen werden. Prüfe das Protokoll und die Figuren, bevor du den Vorgang wiederholst.'
					: 'Die Antwort konnte nicht empfangen werden. Prüfe vor erneutem Speichern den gespeicherten Stand.';
			}
			finally { pending = false; root.dataset.programPending = '0'; }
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
		characterPreview.open = !!root.dataset.actionRequest;
		characterPreview.append(node('summary', previewCaption), characters);
		const playerPreview = node('details', null);
		playerPreview.append(node('summary', 'Vorschau mit eigenem Spielcharakter'),
			node('p', 'Nur deine eigene aktive Teilnahme: Werte einschließlich Ausrüstung, Avatar, Inventar und Slots. Wirkungen auf eigene Zahlenwerte werden nur simuliert und nicht gespeichert. Gruppenwirkungen, Regelaufrufe und Ereignisse werden noch nicht unterstützt.'));
		if (playerRound) {
			playerPreview.append(select('Eigene Spielrunde', playerRound, Object.fromEntries(Object.entries(playerRounds).map(([id, round]) => [id, round.name])), (value) => { playerRound = value; }),
				button('Spielervorschau', () => request('preview_player')));
		} else playerPreview.append(node('p', 'Keine eigene aktive Teilnahme in diesem Universum gefunden.'));
		const schedulePanel = node('details', null);
		schedulePanel.append(node('summary', 'Zeitgesteuerte Ausführung'));
		schedulePanel.addEventListener('input', (event) => event.stopPropagation());
		schedulePanel.addEventListener('change', (event) => event.stopPropagation());
		if (!config.timeConfigured) {
			schedulePanel.append(node('p', 'Richte zuerst die Universumszeit ein.'));
		} else {
			let scheduleAt = config.schedule ? String(config.schedule.start) : '';
			let scheduleInterval = String(config.schedule?.interval ?? 0), scheduleCount = String(config.schedule?.count ?? 1);
			let scheduleActor = String(config.schedule?.actor ?? 0), scheduleTarget = String(config.schedule?.target ?? 0);
			let scheduleSelector = config.scheduleSelector || '';
			let scheduleCandidates = (config.scheduleCandidates || []).map(Number);
			const scheduleStatus = node('p', '', { role: 'status' });
			const showSchedule = () => {
				const schedule = config.schedule;
				scheduleStatus.textContent = schedule
					? config.schedulePaused ? 'Nach dem Import pausiert. Prüfe und speichere den Zeitplan erneut, um ihn zu aktivieren.' : schedule.next < schedule.count
						? `Nächster Termin: ${schedule.start + schedule.next * schedule.interval} (${schedule.next + 1} von ${schedule.count}).`
						: config.campaignSchedule ? 'Alle Termine ausgeführt.' : 'Alle Termine ausgeführt; erneutes Erreichen nach Zurückstellen löst wieder aus.'
					: 'Kein Termin eingerichtet.';
			};
			const saveSchedule = async (remove) => {
				if (pending) return;
				if (!config.id || dirty) { scheduleStatus.textContent = 'Speichere zuerst die Physikregel.'; return; }
				if (!remove && (!/^-?\d+$/.test(scheduleAt) || !Number.isSafeInteger(Number(scheduleAt)) || Math.abs(Number(scheduleAt)) > 1000000000000)) {
					scheduleStatus.textContent = 'Gib einen gültigen Zeitpunkt in kleinsten Zeiteinheiten ein.'; return;
				}
				if (!remove && (!/^\d+$/.test(scheduleInterval) || !/^\d+$/.test(scheduleCount) ||
					Number(scheduleCount) < 1 || Number(scheduleCount) > 1000 ||
					(Number(scheduleCount) === 1 ? Number(scheduleInterval) !== 0 : Number(scheduleInterval) < 1) ||
					Number(scheduleInterval) > 1000000000000 ||
					Number(scheduleAt) + (Number(scheduleCount) - 1) * Number(scheduleInterval) > 1000000000000)) {
					scheduleStatus.textContent = 'Prüfe Abstand und Anzahl der Ausführungen.'; return;
				}
				if (!remove && scheduleSelector && scheduleActor === '0') {
					scheduleStatus.textContent = 'Wähle für die dynamische Zielauswahl eine handelnde Figur.'; return;
				}
				if (!remove && scheduleSelector && scheduleCandidates.includes(Number(scheduleActor))) {
					scheduleStatus.textContent = 'Die handelnde Figur darf nicht im Zielkreis stehen.'; return;
				}
				pending = true; previewToken = ''; execute.disabled = true;
				try {
					const response = await fetch(config.restUrl, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
						headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
						body: JSON.stringify({ operation: 'schedule', program_id: config.id, at: remove ? null : Number(scheduleAt),
							interval: remove ? 0 : Number(scheduleInterval), count: remove ? 1 : Number(scheduleCount),
							participants: { actor: Number(scheduleActor), target: scheduleSelector ? 0 : Number(scheduleTarget) },
							...(config.campaignSchedule ? { selector_id: scheduleSelector, candidate_ids: scheduleSelector ? scheduleCandidates : [] } : {}),
							revision: String(config.revision), epoch: config.epoch }) });
					const payload = await response.json();
					if (!response.ok) { scheduleStatus.textContent = payload.message; return; }
					config.revision = payload.revision; config.schedule = payload.schedule; config.schedulePaused = false;
					config.scheduleSelector = payload.selector_id || '';
					config.scheduleCandidates = payload.candidate_ids || [];
					showSchedule();
				} catch (error) {
					scheduleStatus.textContent = 'Die Antwort zum Zeitplan konnte nicht empfangen werden. Lade den gespeicherten Stand neu.';
				} finally { pending = false; }
			};
			const intervalField = number('Abstand in kleinsten Zeiteinheiten (0 bei einmaliger Ausführung)', scheduleInterval, (value) => { scheduleInterval = String(value); });
			const unitScales = {}; let scale = 1;
			(config.clock?.units || []).forEach((unit) => {
				unitScales[unit.name] = scale;
				if (unit.length !== null) scale *= unit.length;
			});
			const cycleOptions = { '': 'Abstand selbst eingeben' };
			(config.clock?.cycles || []).forEach((cycle) => {
				const duration = unitScales[cycle.unit] * cycle.length;
				if (Number.isSafeInteger(duration) && duration > 0 && duration <= 1000000000000) {
					cycleOptions[cycle.name] = `${cycle.name} (${duration} kleinste Zeiteinheiten)`;
				}
			});
			const targetField = select('Betroffene Figur', scheduleTarget, characterOptions, (value) => { scheduleTarget = value; });
			const targetSelect = targetField.querySelector('select');
			targetSelect.disabled = !!scheduleSelector;
			const selectors = { '': 'Fest gewählte Figur' };
			Object.entries(config.programs || {}).forEach(([id, program]) => { selectors[id] = program.name; });
			if (scheduleSelector && !selectors[scheduleSelector]) selectors[scheduleSelector] = 'Nicht mehr verfügbare Zielregel';
			const candidatePanel = node('fieldset', null);
			candidatePanel.append(node('legend', 'Zielkreis (keine Auswahl: alle verfügbaren Figuren)'));
			const candidateOptions = { ...config.characters };
			scheduleCandidates.forEach((id) => { if (!candidateOptions[id]) candidateOptions[id] = `Nicht mehr verfügbar #${id}`; });
			Object.entries(candidateOptions).forEach(([id, name]) => {
				const label = node('label', null);
				const input = node('input', null, { type: 'checkbox', value: id });
				input.checked = scheduleCandidates.includes(Number(id));
				input.addEventListener('change', () => {
					scheduleCandidates = input.checked
						? [...scheduleCandidates, Number(id)].sort((a, b) => a - b)
						: scheduleCandidates.filter((candidate) => candidate !== Number(id));
				});
				label.append(input, document.createTextNode(` ${name}`));
				candidatePanel.append(label);
			});
			candidatePanel.hidden = !scheduleSelector;
			const selectorField = select('Dynamische Zielregel', scheduleSelector, selectors, (value) => {
				scheduleSelector = value;
				targetSelect.disabled = !!value;
				candidatePanel.hidden = !value;
			});
			schedulePanel.append(node('p', 'Der Termin verwendet die kleinste Einheit der Universumszeit. Ein bereits vergangener Termin wird beim Anlegen nicht nachträglich ausgeführt.'),
				number('Erster Zeitpunkt', scheduleAt, (value) => { scheduleAt = String(value); }),
				select('Oder Abstand eines Zyklus übernehmen', '', cycleOptions, (value) => {
					const cycle = (config.clock?.cycles || []).find((entry) => entry.name === value);
					if (cycle) {
						scheduleInterval = String(unitScales[cycle.unit] * cycle.length);
						intervalField.querySelector('input').value = scheduleInterval;
					}
				}), intervalField,
				number('Anzahl der Ausführungen', scheduleCount, (value) => { scheduleCount = String(value); }),
				select('Handelnde Figur', scheduleActor, characterOptions, (value) => { scheduleActor = value; }));
			if (config.campaignSchedule) schedulePanel.append(selectorField, candidatePanel,
				node('p', 'Die Zielregel bewertet den Zielkreis bei jedem Termin neu. Die höchste Zahl gewinnt; Ja lässt zu, Nein schließt aus. Bei Gleichstand gewinnt die niedrigste Kennung. Die Zielregel darf keine Wirkungen oder Nachrichten ausführen.'));
			schedulePanel.append(targetField,
				button('Zeitplan speichern', () => saveSchedule(false)), button('Zeitplan entfernen', () => saveSchedule(true)), scheduleStatus);
			showSchedule();
			if (config.campaignSchedule) schedulePanel.append(node('p', `Aktueller Zeitpunkt beim Laden: ${config.currentTick}. Vor dem Planen bei Bedarf den Generator neu laden.`),
				node('p', 'Der Zeitplan läuft nur in dieser Kampagne oder Runde. Pausierte Runden führen keine Termine aus; ausstehende Termine werden nach dem Fortsetzen nachgeholt. Bereits ausgeführte Termine bleiben auch beim Zurückstellen der Zeit erledigt.'));
			if (config.scheduleError) schedulePanel.append(node('p', `Letzter Fehler der Zeitautomatik: ${config.scheduleError}`, { role: 'alert' }));
		}
		const saveProgram = button('Physikregel speichern', () => request('save'));
		if (config.inherited) {
			saveProgram.disabled = true;
			canvas.append(node('p', 'Diese übergeordnete Physikregel kann hier für die eingereichte Aktion geprüft, aber nicht bearbeitet oder gespeichert werden.'));
		}
		canvas.append(saveProgram, characterPreview);
		if (!config.inline) canvas.append(playerPreview, schedulePanel);
		else if (config.campaignSchedule) canvas.append(schedulePanel);
		canvas.append(feedback, output);
		edit.append(palette, canvas); app.append(edit);
		render(); dirty = false; root.dataset.programDirty = '0';
	}
	initializeOnce('[data-program-editor]', start);
	initializeOnce('[data-entity-wiki]', (select) => {
		select.addEventListener('change', () => {
			const title = select.selectedOptions[0]?.dataset.wikiTitle;
			const input = select.closest('form').querySelector('input[name$="[name]"]');
			if (title && input) {
				input.value = title;
				input.dispatchEvent(new Event('input', { bubbles: true }));
			}
		});
	});
	initializeOnce('[data-table-workshop]', (host) => {
		const close = () => { host.open = false; host.querySelector('summary').focus(); };
		host.querySelector('[data-workshop-close]').addEventListener('click', close);
		host.addEventListener('keydown', (event) => {
			if (event.key === 'Escape' && !event.defaultPrevented) { event.preventDefault(); close(); }
		});
	});
	initializeOnce('[data-written-rule-search]', (search) => {
		const book = search.closest('section');
		const category = book.querySelector('[data-written-rule-category]');
		const filter = () => {
			const query = search.value.trim().toLocaleLowerCase('de');
			book.querySelectorAll('[data-written-rule-entry]').forEach((entry) => {
				const categories = entry.dataset.writtenRuleCategories.split(' ');
				entry.hidden = (category.value !== '' && !categories.includes(category.value)) ||
					!entry.textContent.toLocaleLowerCase('de').includes(query);
			});
		};
		category.disabled = false;
		search.addEventListener('input', filter);
		category.addEventListener('change', filter);
	});
	initializeOnce('[data-game-rule-physics-link]', (link) => {
		link.addEventListener('click', () => {
			const entry = document.getElementById(link.hash.slice(1));
			if (!entry) return;
			const book = entry.closest('[data-physics-rulebook]');
			if (book) {
				const search = book.querySelector('[data-physics-reference-search]');
				search.value = ''; book.querySelector('[data-physics-reference-scope]').value = 'all';
				search.dispatchEvent(new Event('input'));
			}
			entry.open = true;
		});
	});
	initializeOnce('[data-physics-rulebook]', (book) => {
		const search = book.querySelector('[data-physics-reference-search]');
		const scope = book.querySelector('[data-physics-reference-scope]');
		const status = book.querySelector('[data-physics-reference-status]');
		const entries = Array.from(book.querySelectorAll('[data-physics-reference-entry]'));
		const filter = () => {
			const query = search.value.trim().toLocaleLowerCase('de');
			let visible = 0;
			entries.forEach((entry) => {
				entry.hidden = (scope.value !== 'all' && entry.dataset.physicsReferenceScope !== scope.value) ||
					!entry.textContent.toLocaleLowerCase('de').includes(query);
				if (!entry.hidden) visible++;
			});
			status.textContent = `${visible} von ${entries.length} Physikregeln`;
		};
		search.addEventListener('input', filter);
		scope.addEventListener('change', filter);
		book.addEventListener('click', (event) => {
			const link = event.target.closest('[data-physics-reference-link]');
			if (!link) return;
			const entry = document.getElementById(link.hash.slice(1));
			if (entry && book.contains(entry)) {
				search.value = ''; scope.value = 'all'; filter(); entry.open = true;
			}
		});
	});
	initializeOnce('[data-table-physics]', (host) => {
		const scope = host.querySelector('[data-physics-scope]');
		const loadButton = host.querySelector('[data-physics-load]');
		const status = host.querySelector('[data-physics-editor-status]');
		const mount = host.querySelector('[data-physics-editor-host]');
		let loading = false, loadedScope = scope.value;
		const load = async (id = '', requestId = '') => {
			if (loading) return;
			const previous = mount.querySelector('[data-program-editor]');
			if (previous?.dataset.programPending === '1') {
				status.textContent = 'Warte auf die Antwort des laufenden Vorgangs.'; scope.value = loadedScope; return;
			}
			if (previous?.dataset.programDirty === '1' && !window.confirm('Ungespeicherte Änderungen verwerfen und den Generator neu öffnen?')) {
				scope.value = loadedScope; return;
			}
			loading = true; loadButton.disabled = true; scope.disabled = true;
			status.textContent = 'Physikgenerator wird geladen.';
			try {
				const url = new URL(host.dataset.physicsUrl, window.location.href);
				url.searchParams.set('scope', scope.value);
				url.searchParams.set('program_id', id);
				const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store',
					headers: { 'X-WP-Nonce': host.dataset.physicsNonce } });
				const config = await response.json();
				if (!response.ok) throw new Error(config.message || 'Der Physikgenerator konnte nicht geladen werden.');
				const root = node('section', null, { 'data-program-editor': '', class: 'pspp-card' });
				root.dataset.programConfig = JSON.stringify(config);
				root.dataset.actionRequest = requestId;
				root.append(node('h3', `Physikgenerator · ${scope.options[scope.selectedIndex].text}`));
				root.append(node('div', null, { 'data-program-app': '' }));
				start(root);
				if (previous) previous.dataset.programDirty = '0';
				mount.replaceChildren(root); loadedScope = scope.value;
				status.textContent = '';
			} catch (error) {
				scope.value = loadedScope;
				status.textContent = error.message || 'Der Physikgenerator konnte nicht geladen werden. Versuche es erneut.';
			} finally { loading = false; loadButton.disabled = false; scope.disabled = false; }
		};
		loadButton.addEventListener('click', () => load());
		host.addEventListener('toggle', () => {
			if (host.open && !mount.querySelector('[data-program-editor]')) load();
		});
		const close = () => { host.open = false; host.querySelector('summary').focus(); };
		host.querySelector('[data-physics-close]').addEventListener('click', close);
		host.addEventListener('keydown', (event) => {
			if (event.key === 'Escape' && !event.defaultPrevented) { event.preventDefault(); close(); }
		});
		scope.addEventListener('change', () => { if (mount.querySelector('[data-program-editor]')) load(); });
		host.addEventListener('pspp-open-physics-rule', (event) => load(event.detail.id, event.detail.requestId || ''));
	});
})();
