/* global document, window */
'use strict';

const psppDirtyForms = new Set();
const psppPackPhysicsRows = (payload) => {
	const rows = { terms: [], effects: [] };
	const names = [];
	for (const [name, value] of payload.entries()) {
		const match = name.match(/^physics_formula\[(terms|effects)\]\[(\d+)\]\[([a-z_]+)\]$/);
		if (!match) continue;
		const list = rows[match[1]];
		const index = Number(match[2]);
		if (!list[index]) list[index] = {};
		list[index][match[3]] = value;
		names.push(name);
	}
	names.forEach((name) => payload.delete(name));
	payload.set('physics_formula_rows', JSON.stringify(rows));
};
const openRuleAnchor = () => {
	if (!['#pspp-rules-fields', '#pspp-rules-progression'].includes(window.location.hash)) return;
	const target = document.getElementById(window.location.hash.slice(1));
	for (let parent = target && target.parentElement; parent; parent = parent.parentElement) {
		if (parent.tagName === 'DETAILS') parent.open = true;
	}
	if (target) window.requestAnimationFrame(() => target.scrollIntoView());
};
openRuleAnchor();
window.addEventListener('hashchange', openRuleAnchor);
document.querySelectorAll('[data-dice-preview]').forEach((preview) => {
	const frame = preview.querySelector('[data-preview-frame]');
	if (!frame) return;
	const sides = frame.querySelector('[data-preview-sides]');
	const mechanic = frame.querySelector('[data-preview-mechanic]');
	const count = frame.querySelector('[data-preview-count]');
	const threshold = frame.querySelector('[data-preview-threshold]');
	const stage = frame.querySelector('[data-preview-stage]');
	const button = frame.querySelector('[data-preview-roll]');
	const update = () => {
		[[sides, 'dice'], [mechanic, 'dice_mechanics']].forEach(([select, key]) => {
			const checked = Array.from(preview.querySelectorAll(`input[name="dice_settings[${key}][]"]:checked`)).map((input) => input.value);
			Array.from(select.options).forEach((option) => { option.disabled = !checked.includes(option.value); });
			if (!checked.includes(select.value)) select.value = checked[0] || '';
		});
		const available = sides.value && mechanic.value;
		button.disabled = !available;
		frame.querySelector('[data-preview-unavailable]').hidden = Boolean(available);
		frame.querySelector('[data-preview-threshold-wrap]').hidden = mechanic.value !== 'pool';
		threshold.max = sides.value || '100';
		if (Number(threshold.value) > Number(threshold.max)) threshold.value = threshold.max;
	};
	preview.querySelectorAll('input[type="checkbox"]').forEach((input) => input.addEventListener('change', update));
	sides.addEventListener('change', update);
	mechanic.addEventListener('change', update);
	button.addEventListener('click', () => {
		if (!count.reportValidity() || (mechanic.value === 'pool' && !threshold.reportValidity())) return;
		const rolls = Array.from({length: Number(count.value)}, () => Math.floor(Math.random() * Number(sides.value)) + 1);
		const totals = {
			sum: () => rolls.reduce((sum, value) => sum + value, 0),
			pool: () => rolls.filter((value) => value >= Number(threshold.value)).length,
			highest: () => Math.max(...rolls),
			lowest: () => Math.min(...rolls)
		};
		stage.classList.remove('is-rolling');
		stage.replaceChildren();
		const template = frame.querySelector(`[data-preview-template="${sides.value}"]`);
		rolls.slice(0, 12).forEach((value, index) => {
			const die = template.content.firstElementChild.cloneNode(true);
			die.style.setProperty('--pspp-die-index', String(index));
			die.querySelector('.pspp-die-number').textContent = String(value);
			stage.append(die);
		});
		frame.querySelector('[data-preview-result-wrap]').hidden = false;
		frame.querySelector('[data-preview-description]').textContent = `${rolls.length}W${sides.value} · ${mechanic.selectedOptions[0].textContent}${mechanic.value === 'pool' ? ` · ≥ ${threshold.value}` : ''}`;
		frame.querySelector('[data-preview-result]').textContent = String(totals[mechanic.value]());
		frame.querySelector('[data-preview-rolls]').textContent = rolls.join(', ');
		frame.querySelector('[data-preview-remaining]').hidden = rolls.length <= 12;
		void stage.offsetWidth;
		stage.classList.add('is-rolling');
	});
	frame.hidden = false;
	update();
});
document.querySelectorAll('[data-item-outcomes]').forEach((editor) => {
	const rows = editor.querySelector('[data-item-outcome-rows]');
	const template = editor.querySelector('[data-item-outcome-template]');
	editor.querySelector('[data-item-outcome-add]').hidden = false;
	rows.querySelectorAll('[data-item-outcome-remove]').forEach((button) => { button.hidden = false; });
	let next = rows.querySelectorAll('[data-item-outcome]').length;
	const add = editor.querySelector('[data-item-outcome-add]');
	const updateAdd = () => { add.disabled = rows.querySelectorAll('[data-item-outcome]').length >= 20; };
	updateAdd();
	add.addEventListener('click', () => {
		if (rows.querySelectorAll('[data-item-outcome]').length >= 20) return;
		const fragment = template.content.cloneNode(true);
		fragment.querySelectorAll('[name]').forEach((field) => {
			field.name = field.name.replace('__INDEX__', String(next));
		});
		fragment.querySelector('[data-item-outcome-remove]').hidden = false;
		next++;
		rows.append(fragment);
		updateAdd();
	});
	rows.addEventListener('click', (event) => {
		const button = event.target.closest('[data-item-outcome-remove]');
		if (button) { button.closest('[data-item-outcome]').remove(); updateAdd(); }
	});
});
const psppInitPhysicsTerm = (term) => {
	const type = term.querySelector('[data-physics-type]');
	const operator = term.querySelector('[name$="[operator]"]');
	const update = () => {
		const field = type.value === 'actor_field' || type.value === 'target_field';
		const item = type.value === 'actor_item' || type.value === 'target_item';
		term.querySelector('[data-physics-value]').hidden = field;
		term.querySelector('[data-physics-field]').hidden = !field;
		term.querySelector('[data-physics-slot]').hidden = !item;
		term.querySelector('[data-physics-division]').hidden = operator.value !== 'divide';
	};
	type.addEventListener('change', update);
	operator.addEventListener('change', update);
	update();
};
const psppInitPhysicsEffect = (effect) => {
	const operator = effect.querySelector('[name$="[operator]"]');
	const update = () => {
		effect.querySelectorAll('[data-physics-percent]').forEach((label) => {
			label.hidden = !['percent_add', 'percent_subtract'].includes(operator.value);
		});
	};
	operator.addEventListener('change', update);
	update();
};
document.querySelectorAll('[data-physics-term]').forEach(psppInitPhysicsTerm);
document.querySelectorAll('[data-physics-effect]').forEach(psppInitPhysicsEffect);
document.querySelectorAll('[data-physics-wizard]').forEach((wizard) => {
	const steps = Array.from(wizard.querySelectorAll('[data-physics-step]'));
	const error = wizard.querySelector('[data-physics-error]');
	const form = wizard.closest('form');
	let current = 0;
	let invalidField = null;
	const clearWizardField = () => {
		if (invalidField) invalidField.removeAttribute('aria-invalid');
		invalidField = null;
	};
	form.addEventListener('input', (event) => { if (event.target === invalidField) clearWizardField(); });
	form.addEventListener('change', (event) => { if (event.target === invalidField) clearWizardField(); });
	wizard.querySelectorAll('[data-physics-required]').forEach((input) => {
		const hint = document.getElementById(input.getAttribute('aria-describedby'));
		const showError = () => {
			const missing = !input.value.trim();
			input.setCustomValidity(missing ? input.dataset.physicsRequired : '');
			hint.hidden = !missing;
			input.setAttribute('aria-invalid', String(missing));
		};
		input.addEventListener('input', showError);
		input.addEventListener('invalid', showError);
	});
	[
		{ kind: 'term', step: steps[1], selector: '[data-physics-term]',
			occupied: (row) => row.querySelector('[name$="[value]"]').value || row.querySelector('[name$="[reference]"]').value },
		{ kind: 'effect', step: steps[3], selector: '[data-physics-effect]',
			occupied: (row) => row.querySelector('[name$="[field]"]').value }
	].forEach(({ kind, step, selector, occupied }) => {
		const button = step.querySelector(`[data-physics-add="${kind}"]`);
		const rows = Array.from(step.querySelectorAll(selector));
		const blank = rows.find((row) => !occupied(row) && !row.hasAttribute('data-physics-preset-effect'));
		const template = blank ? blank.cloneNode(true) : null;
		const hasContent = rows.some(occupied);
		rows.forEach((row, index) => {
			row.querySelector('[data-physics-remove]').hidden = false;
			if (occupied(row) || row.hasAttribute('data-physics-preset-effect') || (kind === 'term' && !hasContent && index === 0)) return;
			row.hidden = true;
		});
		const choice = step.querySelector('[data-physics-add-choice]');
		if (choice) choice.hidden = false;
		const update = () => { button.disabled = !step.querySelector(`${selector}[hidden]`) && !template; };
		button.hidden = false;
		update();
		button.addEventListener('click', () => {
			let row = step.querySelector(`${selector}[hidden]`);
			if (!row && template) {
				row = template.cloneNode(true);
				const index = step.querySelectorAll(selector).length;
				row.querySelectorAll('[name]').forEach((input) => { input.name = input.name.replace(/\[(terms|effects)\]\[\d+\]/, `[$1][${index}]`); });
				row.querySelector('legend').textContent = row.querySelector('legend').textContent.replace(/\d+$/, String(index + 1));
				row.querySelector('[data-physics-remove]').hidden = false;
				(choice || button).before(row);
				if (kind === 'term') psppInitPhysicsTerm(row);
				else psppInitPhysicsEffect(row);
			}
			if (row) {
				row.hidden = false;
				if (choice) {
					const type = row.querySelector('[data-physics-type]');
					type.value = choice.querySelector('[data-physics-add-type]').value;
					type.dispatchEvent(new Event('change', { bubbles: true }));
				}
			}
			update();
		});
		step.addEventListener('click', (event) => {
			const remove = event.target.closest('[data-physics-remove]');
			if (!remove) return;
			const row = remove.closest(selector);
			row.querySelectorAll('[required]').forEach((input) => { input.required = false; });
			row.removeAttribute('data-physics-preset-effect');
			row.removeAttribute('data-physics-bound-preset');
			row.querySelectorAll('input').forEach((input) => { input.value = input.name.endsWith('[amount]') ? '0' : ''; });
			row.querySelectorAll('textarea').forEach((input) => { input.value = ''; });
			row.querySelectorAll('select').forEach((input) => { input.selectedIndex = 0; });
			if (kind === 'term') row.querySelector('[data-physics-type]').dispatchEvent(new Event('change', { bubbles: true }));
			else row.querySelector('[name$="[operator]"]').dispatchEvent(new Event('change', { bubbles: true }));
			row.hidden = true;
			(choice || button).before(row);
			step.querySelectorAll(selector).forEach((item, index) => {
				item.querySelectorAll('[name]').forEach((input) => { input.name = input.name.replace(/\[(terms|effects)\]\[\d+\]/, `[$1][${index}]`); });
				item.querySelector('legend').textContent = item.querySelector('legend').textContent.replace(/\d+$/, String(index + 1));
			});
			wizard.dispatchEvent(new Event('change', { bubbles: true }));
			button.focus();
			update();
		});
	});
	const palette = form.querySelector('[data-physics-palette]');
	const search = palette.querySelector('[data-physics-palette-search]');
	palette.querySelector('[data-physics-palette-search-wrap]').hidden = false;
	search.addEventListener('input', () => {
		const query = search.value.trim().toLocaleLowerCase();
		let hasMatches = false;
		palette.querySelectorAll('[data-physics-palette-group]').forEach((group) => {
			const groupMatches = group.querySelector('summary').textContent.toLocaleLowerCase().includes(query);
			let found = false;
			group.querySelectorAll('button').forEach((item) => {
				const matches = !query || groupMatches || `${item.textContent} ${item.title}`.toLocaleLowerCase().includes(query);
				item.hidden = !matches;
				found ||= matches;
			});
			group.hidden = Boolean(query) && !found;
			hasMatches ||= found;
			if (query && found) group.open = true;
		});
		palette.querySelector('[data-physics-palette-no-results]').hidden = !query || hasMatches;
	});
	palette.querySelectorAll('[data-physics-palette-field], [data-physics-palette-die], [data-physics-palette-operator], [data-physics-palette-source]').forEach((button) => {
		button.hidden = false;
		button.addEventListener('click', () => {
			const step = steps[1];
			const feedback = palette.querySelector('[data-physics-palette-feedback]');
			let row = Array.from(step.querySelectorAll('[data-physics-term]')).find((term) =>
				!term.hidden && term.querySelector('[data-physics-type]').value === 'constant' &&
				term.querySelector('[name$="[operator]"]').value === 'add' &&
				!term.querySelector('[name$="[value]"]').value && !term.querySelector('[name$="[reference]"]').value
			);
			if (!row) {
				const add = step.querySelector('[data-physics-add="term"]');
				if (add.disabled) { feedback.textContent = feedback.dataset.limit; return; }
				const hidden = step.querySelector('[data-physics-term][hidden]');
				add.click();
				const rows = step.querySelectorAll('[data-physics-term]');
				row = hidden || rows[rows.length - 1];
			}
			const type = row.querySelector('[data-physics-type]');
			const operator = button.dataset.physicsPaletteOperator;
			if (operator) {
				type.value = 'constant';
				type.dispatchEvent(new Event('change', { bubbles: true }));
				const select = row.querySelector('[name$="[operator]"]');
				select.value = operator;
				select.dispatchEvent(new Event('change', { bubbles: true }));
				feedback.textContent = '';
				row.querySelector('[name$="[value]"]').focus();
				return;
			}
			const field = button.dataset.physicsPaletteField;
			type.value = field ? palette.querySelector('[data-physics-palette-role]').value : (button.dataset.physicsPaletteSource || 'dice');
			type.dispatchEvent(new Event('change', { bubbles: true }));
			const input = row.querySelector(field ? '[name$="[reference]"]' : '[name$="[value]"]');
			input.value = field || button.dataset.physicsPaletteDie || '';
			input.dispatchEvent(new Event('change', { bubbles: true }));
			feedback.textContent = '';
			input.focus();
		});
	});
	palette.querySelectorAll('[data-physics-palette-trigger]').forEach((button) => {
		button.hidden = false;
		button.addEventListener('click', () => {
			const trigger = wizard.querySelector('[name="physics_formula[trigger]"]');
			trigger.value = button.dataset.physicsPaletteTrigger;
			trigger.dispatchEvent(new Event('change', { bubbles: true }));
			trigger.focus();
		});
	});
	palette.querySelectorAll('[data-physics-palette-effect]').forEach((button) => {
		button.hidden = false;
		button.addEventListener('click', () => {
			const step = steps[3];
			const add = step.querySelector('[data-physics-add="effect"]');
			const feedback = palette.querySelector('[data-physics-palette-feedback]');
			if (add.disabled) { feedback.textContent = feedback.dataset.effectLimit; return; }
			const hidden = step.querySelector('[data-physics-effect][hidden]');
			add.click();
			const rows = step.querySelectorAll('[data-physics-effect]');
			const row = hidden || rows[rows.length - 1];
			const field = row.querySelector('[name$="[field]"]');
			row.setAttribute('data-physics-preset-effect', '');
			if (button.hasAttribute('data-physics-palette-bounds')) {
				row.setAttribute('data-physics-bound-preset', '');
				row.querySelector('[data-physics-effect-bounds]').open = true;
			}
			field.required = true;
			row.querySelector('[name$="[role]"]').value = 'target';
			row.querySelector('[name$="[source]"]').value = 'result';
			const operator = row.querySelector('[name$="[operator]"]');
			operator.value = button.dataset.physicsPaletteEffect;
			operator.dispatchEvent(new Event('change', { bubbles: true }));
			feedback.textContent = '';
			field.focus();
		});
	});
	const validate = () => {
		const fail = (message, input) => {
			error.textContent = message;
			error.hidden = false;
			if (input) {
				if (input.matches('input, select, textarea')) {
					invalidField = input;
					input.setAttribute('aria-invalid', 'true');
				}
				input.focus();
			}
			return false;
		};
		for (const input of steps[current].querySelectorAll('input, select, textarea')) {
			if (!input.disabled && !input.checkValidity()) {
				error.textContent = wizard.dataset.stepError;
				error.hidden = false;
				input.reportValidity();
				return false;
			}
		}
		if (current === 0 && !steps[0].querySelector('[name="physics_formula[name]"]').value.trim()) {
			return fail(wizard.dataset.stepError, steps[0].querySelector('[name="physics_formula[name]"]'));
		}
		if (current === 0 && !steps[0].querySelector('[name="physics_formula[description]"]').value.trim()) {
			const input = steps[0].querySelector('[name="physics_formula[description]"]');
			input.dispatchEvent(new Event('input', { bubbles: true }));
			return fail(input.dataset.physicsRequired, input);
		}
		if (current === 1) {
			let used = 0;
			let diceCount = 0;
			for (const term of steps[current].querySelectorAll('[data-physics-term]')) {
				const type = term.querySelector('[data-physics-type]').value;
				const valueInput = term.querySelector('[name$="[value]"]');
				const value = valueInput.value.trim();
				const reference = term.querySelector('[name$="[reference]"]').value;
				const slot = term.querySelector('[name$="[slot]"]').value;
				const field = type === 'actor_field' || type === 'target_field';
				const item = type === 'actor_item' || type === 'target_item';
				if (!field && !item && type !== 'npc_value' && type !== 'used_item' && value === '') continue;
				if (field && !reference) return fail(wizard.dataset.fieldError, term.querySelector('[name$="[reference]"]'));
				if (item && !slot) return fail(wizard.dataset.slotError, term.querySelector('[name$="[slot]"]'));
				if ((item || type === 'npc_value' || type === 'used_item') && !value) return fail(wizard.dataset.propertyError, valueInput);
				if (type === 'constant' && (!/^-?(0|[1-9][0-9]{0,6})$/.test(value) || Math.abs(Number(value)) > 1000000)) {
					return fail(wizard.dataset.numberError, valueInput);
				}
				if (type === 'constant' && term.querySelector('[name$="[operator]"]').value === 'divide' && Number(value) === 0) {
					return fail(wizard.dataset.divisionError, valueInput);
				}
				if (type === 'dice') {
					const expression = value.replace(/[ \t]/g, '');
					const match = expression.match(/^((?:[1-9]\d{0,2})?[wWdD](?:100|20|12|10|8|6|4)(?:\+(?:[1-9]\d{0,2})?[wWdD](?:100|20|12|10|8|6|4))*)([+-]\d{1,7})?$/);
					if (!match || Math.abs(Number(match[2] || 0)) > 1000000) return fail(wizard.dataset.diceError, valueInput);
					const groups = match[1].split('+');
					if (groups.length > 10) return fail(wizard.dataset.diceError, valueInput);
					diceCount += groups.reduce((count, group) => count + Number(group.match(/^([1-9]\d{0,2})?[wWdD]/)[1] || 1), 0);
					if (diceCount > 100) return fail(wizard.dataset.diceError, valueInput);
				}
				used++;
			}
			if (!used) return fail(wizard.dataset.termsError, steps[current].querySelector('[data-physics-term]:not([hidden]) [name$="[value]"]'));
		}
		if (current === 3) {
			for (const row of steps[3].querySelectorAll('[data-physics-effect][data-physics-bound-preset]:not([hidden])')) {
				const min = row.querySelector('[name$="[minimum]"]');
				const max = row.querySelector('[name$="[maximum]"]');
				if (!min.value && !max.value) {
					row.querySelector('[data-physics-effect-bounds]').open = true;
					return fail(wizard.dataset.boundsError, min);
				}
			}
		}
		if (current === 4) {
			const hasEffect = Array.from(steps[3].querySelectorAll('[name$="[field]"]')).some((field) => field.value);
			const trigger = steps[0].querySelector('[name="physics_formula[trigger]"]').value;
			const condition = steps[2].querySelector('[name="physics_formula[condition][operator]"]').value;
			const status = steps[4].querySelector('[name="physics_formula[status]"]').value;
			if (!hasEffect && (trigger || condition !== 'always' || status === 'active')) {
				return fail(wizard.dataset.effectsError, steps[3].querySelector('[data-physics-effect]:not([hidden]) [name$="[field]"]') || steps[3].querySelector('[data-physics-add="effect"]'));
			}
		}
		return true;
	};
	form.addEventListener('submit', (event) => {
		clearWizardField();
		error.hidden = true;
		for (current = 0; current < steps.length; current++) {
			if (!validate()) { event.preventDefault(); break; }
		}
	});
});
document.querySelectorAll('[data-physics-ajax-url]').forEach((editor, index) => {
	const form = editor.closest('form');
	const dialog = editor.querySelector('[data-physics-error-dialog]');
	const serverError = editor.querySelector('[data-physics-server-error]');
	const error = editor.querySelector('[data-physics-error]');
	const button = editor.querySelector('[data-physics-save]');
	let markedField = null;
	let fieldHint = null;
	const clearFieldError = () => {
		if (!markedField) return;
		markedField.removeAttribute('aria-invalid');
		const described = (markedField.getAttribute('aria-describedby') || '').split(/\s+/).filter((id) => id && id !== fieldHint.id);
		if (described.length) markedField.setAttribute('aria-describedby', described.join(' '));
		else markedField.removeAttribute('aria-describedby');
		fieldHint.remove();
		markedField = null;
		fieldHint = null;
	};
	dialog.querySelector('[data-physics-error-close]').addEventListener('click', () => dialog.close());
	dialog.addEventListener('close', () => { if (markedField) markedField.focus(); });
	form.addEventListener('input', (event) => { if (event.target === markedField) clearFieldError(); });
	form.addEventListener('change', (event) => { if (event.target === markedField) clearFieldError(); });
	form.addEventListener('submit', async (event) => {
		if (event.defaultPrevented) return;
		event.preventDefault();
		const others = Array.from(psppDirtyForms).filter((entry) => entry !== form);
		if (others.length && !window.confirm(others[0].dataset.unsavedMessage)) return;
		clearFieldError();
		error.hidden = true;
		const payload = new FormData(form);
		if (editor.hasAttribute('data-physics-wizard')) psppPackPhysicsRows(payload);
		payload.set('action', editor.dataset.physicsAjaxAction || 'pspp_save_universe_physics');
		button.disabled = true;
		form.inert = true;
		let data;
		try {
			const response = await fetch(editor.dataset.physicsAjaxUrl, { method: 'POST', credentials: 'same-origin', body: payload });
			data = await response.json();
		} catch (error) {
			data = { success: false, data: { message: editor.dataset.physicsNetworkError } };
		}
		form.inert = false;
		button.disabled = false;
		if (data && data.success === true && data.data && typeof data.data.redirect === 'string') {
			psppDirtyForms.delete(form);
			if (new URL(data.data.redirect, window.location.href).href === window.location.href) window.location.reload();
			else window.location.assign(data.data.redirect);
			return;
		}
		serverError.textContent = data && data.data && typeof data.data.message === 'string' ? data.data.message : editor.dataset.physicsNetworkError;
		const field = data && data.data && typeof data.data.field === 'string' ? form.elements.namedItem(data.data.field) : null;
		if (field instanceof HTMLElement) {
			markedField = field;
			fieldHint = document.createElement('small');
			fieldHint.id = `pspp-physics-server-hint-${index}`;
			fieldHint.className = 'pspp-physics-required-error';
			fieldHint.textContent = serverError.textContent;
			field.insertAdjacentElement('afterend', fieldHint);
			field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'), fieldHint.id].filter(Boolean).join(' '));
			field.setAttribute('aria-invalid', 'true');
		}
		if (typeof dialog.showModal === 'function') dialog.showModal();
		else { error.textContent = serverError.textContent; error.hidden = false; error.focus(); }
	});
});
document.querySelectorAll('[data-physics-search]').forEach((input) => {
	const overview = input.closest('.pspp-physics-overview');
	const filter = overview.querySelector('[data-physics-filter]');
	const category = overview.querySelector('[data-physics-category]');
	const ruleGroup = overview.querySelector('[data-physics-rule-group]');
	const sort = overview.querySelector('[data-physics-sort]');
	const grid = overview.querySelector('[data-physics-grid]');
	const rules = Array.from(grid.querySelectorAll('[data-physics-rule]'));
	const count = overview.querySelector('[data-physics-count]');
	const pagination = overview.querySelector('[data-physics-pagination]');
	const previous = pagination.querySelector('[data-physics-prev]');
	const next = pagination.querySelector('[data-physics-next]');
	const collator = new Intl.Collator(undefined, { sensitivity: 'base', numeric: true });
	const pageSize = 9;
	let page = 0;
	const update = (resetPage = false) => {
		if (resetPage) page = 0;
		const needle = input.value.trim().toLocaleLowerCase();
		rules.sort((a, b) => {
			const name = collator.compare(a.dataset.physicsName, b.dataset.physicsName);
			if (sort.value === 'name-desc') return -name;
			if (sort.value === 'category') return collator.compare(a.dataset.physicsCategoryLabel, b.dataset.physicsCategoryLabel) || name;
			if (sort.value === 'status') return collator.compare(a.dataset.physicsStatus, b.dataset.physicsStatus) || name;
			return name;
		});
		rules.forEach((rule) => grid.append(rule));
		const matches = rules.filter((rule) =>
			rule.dataset.physicsSearchText.toLocaleLowerCase().includes(needle) &&
			(filter.value === 'all' || rule.dataset.physicsStatus === filter.value) &&
			(category.value === 'all' || rule.dataset.physicsCategory === category.value) &&
			(!ruleGroup.value || rule.dataset.physicsRuleGroup === ruleGroup.value));
		const pages = Math.ceil(matches.length / pageSize);
		page = Math.min(page, Math.max(0, pages - 1));
		const visible = new Set(matches.slice(page * pageSize, (page + 1) * pageSize));
		rules.forEach((rule) => { rule.hidden = !visible.has(rule); });
		count.textContent = matches.length ? count.dataset.template.replace(/%([123])\$d/g, (_, index) =>
			[matches.length, page + 1, pages][Number(index) - 1]) : count.dataset.empty;
		pagination.hidden = pages <= 1;
		previous.disabled = page === 0;
		next.disabled = page >= pages - 1;
	};
	input.addEventListener('input', () => update(true));
	[filter, category, ruleGroup, sort].forEach((control) => control.addEventListener('change', () => update(true)));
	previous.addEventListener('click', () => { page--; update(); });
	next.addEventListener('click', () => { page++; update(); });
	overview.querySelector('[data-physics-controls]').hidden = false;
	count.hidden = false;
	update();
});
document.querySelectorAll('[data-physics-tag]').forEach((button) => {
	button.hidden = false;
	button.addEventListener('click', () => {
		const form = button.closest('form');
		const target = form.querySelector('[data-physics-tag-target]').value;
		const input = form.elements.namedItem(`physics_trigger[${target}]`);
		const tags = input.value.split(',').map((tag) => tag.trim()).filter(Boolean);
		if (!tags.includes(button.dataset.physicsTag)) tags.push(button.dataset.physicsTag);
		input.value = tags.join(', ');
		input.dispatchEvent(new Event('input', { bubbles: true }));
		input.focus();
	});
});
document.querySelectorAll('[data-physics-new]').forEach((link) => {
	link.addEventListener('click', () => {
		const editor = document.getElementById('pspp-physics-new');
		if (editor) editor.open = true;
	});
});
document.querySelectorAll('[data-universe-tabs]').forEach((workspace) => {
	const navigation = workspace.querySelector('nav');
	const tabs = Array.from(navigation.querySelectorAll('[data-universe-tab]'));
	const panels = Array.from(workspace.querySelectorAll('[data-universe-panel]'));
	navigation.setAttribute('role', 'tablist');
	tabs.forEach((tab) => {
		tab.setAttribute('role', 'tab');
		tab.setAttribute('aria-controls', tab.hash.slice(1));
	});
	panels.forEach((panel) => {
		panel.setAttribute('role', 'tabpanel');
		const tab = tabs.find((entry) => entry.dataset.universeTab === panel.dataset.universePanel);
		panel.setAttribute('aria-labelledby', tab.id);
		if (!panel.id) panel.id = tab.hash.slice(1) + '-panel';
		tab.setAttribute('aria-controls', panel.id);
	});
	const select = (tab, focus) => {
		tabs.forEach((entry) => {
			const active = entry === tab;
			entry.setAttribute('aria-selected', String(active));
			entry.tabIndex = active ? 0 : -1;
		});
		panels.forEach((panel) => { panel.hidden = panel.dataset.universePanel !== tab.dataset.universeTab; });
		document.querySelectorAll('[data-universe-help]').forEach((help) => {
			help.hidden = !help.dataset.universeHelp.split(' ').includes(tab.dataset.universeTab);
		});
		if (focus) tab.focus();
	};
	const followHash = () => {
		const target = document.getElementById(window.location.hash.slice(1));
		const panel = target && workspace.contains(target) ? target.closest('[data-universe-panel]') : null;
		if (panel) select(tabs.find((tab) => tab.dataset.universeTab === panel.dataset.universePanel), false);
	};
	select(tabs[0], false);
	followHash();
	window.addEventListener('hashchange', followHash);
	tabs.forEach((tab, index) => {
		tab.addEventListener('click', () => select(tab, false));
		tab.addEventListener('keydown', (event) => {
			let next;
			if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
			else if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
			else if (event.key === 'Home') next = 0;
			else if (event.key === 'End') next = tabs.length - 1;
			else return;
			event.preventDefault();
			select(tabs[next], true);
		});
	});
});
document.querySelectorAll('[data-universe-settings]').forEach((settings) => {
	const navigation = settings.querySelector('[data-settings-nav]');
	const tabs = Array.from(navigation.querySelectorAll('[data-settings-tab]'));
	const panels = Array.from(settings.querySelectorAll('[data-settings-panel]'));
	const extras = Array.from(settings.querySelectorAll('[data-settings-extra]'));
	const available = tabs.filter((tab) => panels.some((panel) => panel.dataset.settingsPanel === tab.dataset.settingsTab));
	tabs.filter((tab) => !available.includes(tab)).forEach((tab) => { tab.hidden = true; });
	const select = (tab, focus) => {
		if (!tab) return;
		available.forEach((entry) => {
			const active = entry === tab;
			entry.setAttribute('aria-selected', String(active));
			entry.tabIndex = active ? 0 : -1;
		});
		panels.forEach((panel) => { panel.hidden = panel.dataset.settingsPanel !== tab.dataset.settingsTab; });
		extras.forEach((extra) => { extra.hidden = extra.dataset.settingsExtra !== tab.dataset.settingsTab; });
		settings.querySelectorAll('[data-settings-return]').forEach((field) => { field.value = tab.dataset.settingsTab; });
		if (focus) tab.focus();
	};
	const followHash = () => {
		const target = document.getElementById(window.location.hash.slice(1));
		const panel = target && settings.contains(target) ? target.closest('[data-settings-panel], [data-settings-extra]') : null;
		if (panel) {
			select(available.find((tab) => tab.dataset.settingsTab === (panel.dataset.settingsPanel || panel.dataset.settingsExtra)), false);
			const details = target.closest('details');
			if (details) details.open = true;
			const conditionDetails = target.id === 'pspp-settings-conditions' && target.querySelector('details');
			if (conditionDetails) conditionDetails.open = true;
		}
	};
	navigation.setAttribute('role', 'tablist');
	panels.forEach((panel) => {
		panel.setAttribute('role', 'tabpanel');
		panel.setAttribute('aria-labelledby', 'pspp-settings-tab-' + panel.dataset.settingsPanel);
	});
	extras.forEach((extra, index) => {
		if (!extra.id) extra.id = 'pspp-settings-extra-' + index;
		extra.setAttribute('role', 'tabpanel');
		extra.setAttribute('aria-labelledby', 'pspp-settings-tab-' + extra.dataset.settingsExtra);
	});
	available.forEach((tab, index) => {
		tab.setAttribute('role', 'tab');
		const controlled = extras.filter((extra) => extra.dataset.settingsExtra === tab.dataset.settingsTab).map((extra) => extra.id);
		tab.setAttribute('aria-controls', [tab.getAttribute('aria-controls'), ...controlled].join(' '));
		tab.addEventListener('click', () => {
			select(tab, false);
			window.history.replaceState(null, '', '#pspp-settings-' + tab.dataset.settingsTab);
		});
		tab.addEventListener('keydown', (event) => {
			let next;
			if (event.key === 'ArrowRight') next = (index + 1) % available.length;
			else if (event.key === 'ArrowLeft') next = (index + available.length - 1) % available.length;
			else if (event.key === 'Home') next = 0;
			else if (event.key === 'End') next = available.length - 1;
			else return;
			event.preventDefault();
			available[next].click();
			available[next].focus();
		});
	});
	settings.querySelectorAll('form').forEach((form) => {
		let invalid = false;
		form.addEventListener('invalid', (event) => {
			if (invalid) return;
			invalid = true;
			const panel = event.target.closest('[data-settings-panel]');
			if (panel) select(available.find((tab) => tab.dataset.settingsTab === panel.dataset.settingsPanel), false);
			queueMicrotask(() => { invalid = false; });
		}, true);
	});
	navigation.hidden = false;
	select(available[0], false);
	followHash();
	window.addEventListener('hashchange', followHash);
});
document.querySelectorAll('[data-universe-menu-toggle]').forEach((button) => {
	const navigation = document.getElementById(button.getAttribute('aria-controls'));
	const mobile = window.matchMedia('(max-width: 700px)');
	const update = () => {
		button.hidden = !mobile.matches;
		button.setAttribute('aria-expanded', String(!mobile.matches));
		navigation.dataset.collapsed = String(mobile.matches);
	};
	button.addEventListener('click', () => {
		const expanded = button.getAttribute('aria-expanded') === 'true';
		button.setAttribute('aria-expanded', String(!expanded));
		navigation.dataset.collapsed = String(expanded);
	});
	navigation.addEventListener('click', (event) => {
		if (mobile.matches && event.target.closest('a')) {
			button.setAttribute('aria-expanded', 'false');
			navigation.dataset.collapsed = 'true';
		}
	});
	mobile.addEventListener('change', update);
	update();
});
document.querySelectorAll('[data-universe-search]').forEach((search) => {
	const mobile = window.matchMedia('(max-width: 700px)');
	const input = search.querySelector('input[type="search"]');
	const summary = search.querySelector(':scope > summary');
	search.dataset.enhanced = 'true';
	const update = () => { search.open = !mobile.matches; };
	summary.addEventListener('click', () => {
		if (!search.open) requestAnimationFrame(() => input.focus());
	});
	search.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && mobile.matches && search.open && !event.defaultPrevented) {
			event.preventDefault();
			search.open = false;
			summary.focus();
		}
	});
	document.addEventListener('click', (event) => {
		if (mobile.matches && search.open && !search.contains(event.target)) search.open = false;
	});
	mobile.addEventListener('change', update);
	update();
});
document.querySelectorAll('[data-universe-filter]').forEach((filter) => {
	const summary = filter.querySelector('summary');
	const label = filter.querySelector('[data-universe-filter-label]');
	const options = filter.querySelector('fieldset');
	const position = () => {
		if (!filter.open) return;
		const anchor = summary.getBoundingClientRect();
		const below = window.innerHeight - anchor.bottom - 8;
		const above = anchor.top - 8;
		const desired = Math.min(384, window.innerHeight * 0.6);
		const upward = below < desired && above > below;
		filter.dataset.placement = upward ? 'above' : 'below';
		options.style.maxHeight = `${Math.max(44, Math.min(desired, upward ? above : below))}px`;
		options.style.removeProperty('--pspp-filter-shift');
		const bounds = options.getBoundingClientRect();
		const shift = bounds.left < 8 ? 8 - bounds.left : (bounds.right > window.innerWidth - 8 ? window.innerWidth - 8 - bounds.right : 0);
		options.style.setProperty('--pspp-filter-shift', `${shift}px`);
	};
	filter.addEventListener('toggle', position);
	window.addEventListener('resize', position);
	window.addEventListener('scroll', position, true);
	filter.addEventListener('change', (event) => {
		if (event.target.matches('input[type="radio"]')) {
			label.textContent = event.target.closest('label').textContent.trim();
		}
	});
	filter.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && filter.open) {
			event.preventDefault();
			filter.open = false;
			summary.focus();
		}
	});
	document.addEventListener('click', (event) => {
		if (filter.open && !filter.contains(event.target)) filter.open = false;
	});
});
document.querySelectorAll('[data-item-gallery]').forEach((select) => {
	const form = select.closest('form');
	const tagsInput = form.querySelector('[name="equipment[tags]"]');
	const slots = form.querySelectorAll('[data-gallery-slot-kind]');
	const configured = JSON.parse(select.dataset.galleryTags);
	const empty = form.querySelector('[data-item-gallery-empty]');
	const update = () => {
		const itemTags = tagsInput.value.split(',').map((tag) => tag.trim()).filter(Boolean);
		const slotTags = Array.from(slots).filter((slot) => slot.checked)
			.flatMap((slot) => [slot.value, slot.dataset.gallerySlotKind])
			.filter((tag) => tag !== select.dataset.galleryItemTag && configured.includes(tag));
		let matches = 0;
		let selectedMatches = true;
		Array.from(select.options).slice(1).forEach((option) => {
			const tags = JSON.parse(option.dataset.galleryImageTags);
			const match = itemTags.every((tag) => tags.includes(tag)) &&
				(!slotTags.length || slotTags.some((tag) => tags.includes(tag)));
			if (match) matches++;
			if (option.selected) selectedMatches = match;
			option.hidden = !match && !option.selected;
			option.disabled = !match && !option.selected;
		});
		select.setCustomValidity(selectedMatches ? '' : select.dataset.galleryMismatch);
		empty.hidden = matches > 0;
	};
	tagsInput.addEventListener('input', update);
	slots.forEach((slot) => slot.addEventListener('change', update));
	select.addEventListener('change', update);
	update();
});
document.querySelectorAll('[data-catalogue-gallery]').forEach((gallery) => {
	const search = gallery.querySelector('[data-catalogue-search]');
	const tag = gallery.querySelector('[data-catalogue-tag]');
	const kind = gallery.querySelector('[data-catalogue-kind]');
	const category = gallery.querySelector('[data-catalogue-category]');
	const update = () => {
		const query = search.value.trim().toLocaleLowerCase();
		gallery.querySelectorAll('[data-catalogue-entry]').forEach((entry) => {
			const tags = JSON.parse(entry.dataset.catalogueTags);
			const categories = JSON.parse(entry.dataset.catalogueCategories);
			entry.hidden = !entry.dataset.catalogueSearchText.toLocaleLowerCase().includes(query) ||
				(tag.value !== '' && !tags.includes(tag.value)) ||
				(kind.value !== '' && entry.dataset.catalogueKindValue !== kind.value) ||
				(category.value !== '' && !categories.includes(category.value));
		});
	};
	[search, tag, kind, category].forEach((control) => control.addEventListener('input', update));
});
document.querySelectorAll('[data-pspp-popup]').forEach((details) => {
	if (typeof HTMLDialogElement === 'undefined' || typeof HTMLDialogElement.prototype.showModal !== 'function') return;
	const summary = details.querySelector('summary');
	const content = details.querySelector('[data-pspp-popup-content]');
	const button = document.createElement('button');
	const dialog = document.createElement('dialog');
	const close = document.createElement('button');
	button.type = close.type = 'button';
	const label = summary.textContent.trim();
	button.append(...summary.childNodes);
	button.title = label;
	close.textContent = details.dataset.closeLabel;
	dialog.className = 'pspp-catalogue-dialog';
	dialog.setAttribute('aria-label', label);
	dialog.append(close, content);
	details.replaceWith(button, dialog);
	button.addEventListener('click', () => dialog.showModal());
	close.addEventListener('click', () => dialog.close());
	dialog.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !event.defaultPrevented) {
			event.preventDefault();
			dialog.close();
		}
	});
	dialog.addEventListener('close', () => button.focus());
	if (details.hasAttribute('data-pspp-popup-auto')) dialog.showModal();
});
document.querySelectorAll('[data-pspp-form]').forEach((form) => {
	if (form.hasAttribute('data-pspp-download')) return;
	form.addEventListener('input', () => psppDirtyForms.add(form));
	form.addEventListener('change', () => psppDirtyForms.add(form));
});
document.querySelectorAll('[data-loot-editor]').forEach((editor) => {
	const list = editor.querySelector('[data-loot-rows]');
	const template = editor.querySelector('[data-loot-template]');
	const add = editor.querySelector('[data-add-loot]');
	let next = Number(editor.dataset.nextIndex);
	const update = () => { add.disabled = list.children.length >= 30; };
	add.addEventListener('click', () => {
		if (list.children.length >= 30) return;
		list.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__INDEX__/g, String(next++)));
		psppDirtyForms.add(editor.closest('form'));
		list.lastElementChild.querySelector('input').focus();
		update();
	});
	list.addEventListener('click', (event) => {
		if (!event.target.closest('[data-remove-loot]')) return;
		event.target.closest('[data-loot-row]').remove();
		psppDirtyForms.add(editor.closest('form'));
		add.focus();
		update();
	});
	update();
});
document.querySelectorAll('[data-condition-editor]').forEach((editor) => {
	const list = editor.querySelector('[data-condition-rows]');
	const template = editor.querySelector('[data-condition-template]');
	const add = editor.querySelector('[data-add-condition]');
	let next = Number(editor.dataset.nextIndex);
	const configuredMaxRows = Number(editor.dataset.maxRows);
	const maxRows = Number.isSafeInteger(configuredMaxRows) && configuredMaxRows > 0 ? configuredMaxRows : 20;
	const update = () => {
		add.disabled = list.children.length >= maxRows;
		list.querySelectorAll('[data-remove-condition]').forEach((button) => {
			button.hidden = false;
			button.disabled = list.children.length <= 1;
		});
	};
	add.hidden = false;
	add.addEventListener('click', () => {
		if (list.children.length >= maxRows) return;
		list.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__INDEX__/g, String(next++)));
		psppDirtyForms.add(editor.closest('form'));
		const row = list.lastElementChild;
		if (row.matches('[data-condition-definition]')) {
			row.open = true;
			initializeConditionDefinition(row);
			row.querySelector('input:not([type="hidden"])').focus();
		} else {
			row.querySelector('select').focus();
		}
		update();
	});
	list.addEventListener('click', (event) => {
		const remove = event.target.closest('[data-remove-condition]');
		if (!remove || list.children.length <= 1) return;
		remove.closest('[data-condition-row]').remove();
		psppDirtyForms.add(editor.closest('form'));
		add.focus();
		update();
	});
	update();
});
function initializeConditionDefinition(row) {
	const resource = row.querySelector('[data-condition-resource]');
	const threshold = row.querySelector('[data-condition-threshold]');
	const helper = row.querySelector('[data-condition-modifier-helper]');
	const field = row.querySelector('[data-condition-modifier-field]');
	const amount = row.querySelector('[data-condition-modifier-amount]');
	const text = row.querySelector('textarea[name$="[modifiers]"]');
	const status = row.querySelector('[data-condition-modifier-status]');
	const updateThreshold = () => { threshold.hidden = !resource.value; };
	resource.addEventListener('change', updateThreshold);
	updateThreshold();
	helper.hidden = false;
	row.querySelector('[data-condition-modifier-add]').addEventListener('click', () => {
		const value = amount.value.trim();
		if (!field.value || !/^-?\d+$/.test(value) || Number(value) < -1000000 || Number(value) > 1000000) {
			status.textContent = helper.dataset.invalidMessage;
			return;
		}
		const label = field.selectedOptions[0].textContent;
		const uniqueLabel = !label.includes('|') && Array.from(field.options).filter((option) => option.value && option.textContent === label).length === 1;
		const keys = text.value.split(/\r?\n/).map((line) => line.split('|')[0].trim());
		if (keys.includes(field.value) || (uniqueLabel && keys.includes(label))) {
			status.textContent = helper.dataset.duplicateMessage;
			return;
		}
		text.value = (text.value.trim() ? text.value.trimEnd() + '\n' : '') + (uniqueLabel ? label : field.value) + ' | ' + value;
		text.dispatchEvent(new Event('input', { bubbles: true }));
		status.textContent = '';
		amount.value = '';
	});
}
document.querySelectorAll('[data-condition-definition]').forEach(initializeConditionDefinition);
window.addEventListener('beforeunload', (event) => {
	if (psppDirtyForms.size) {
		event.preventDefault();
		event.returnValue = '';
	}
});
document.addEventListener('submit', (event) => {
	if (event.defaultPrevented) return;
	if (event.target.hasAttribute('data-pspp-download')) return;
	const others = Array.from(psppDirtyForms).filter((form) => form !== event.target);
	if (others.length && !window.confirm(others[0].dataset.unsavedMessage)) {
		event.preventDefault();
		return;
	}
	if (!event.defaultPrevented) {
		psppDirtyForms.clear();
	}
});

document.querySelectorAll('[data-character-resource]').forEach((field) => {
	const current = field.querySelector('[data-character-number="current"]');
	const maximum = field.querySelector('[data-character-number="maximum"]');
	const validate = () => {
		current.setCustomValidity(Number(current.value) > Number(maximum.value) ? field.dataset.rangeMessage : '');
	};
	field.addEventListener('input', validate);
	validate();
});

document.querySelectorAll('[data-rules-editor]').forEach((editor) => {
	const form = editor.closest('form');
	const list = editor.querySelector('[data-fields]');
	const template = editor.querySelector('[data-field-template]');
	const addButton = editor.querySelector('[data-add-field]');
	const status = editor.querySelector('[data-rules-status]');
	const limit = Number(editor.dataset.limit);
	let nextIndex = list.children.length;
	const locked = editor.dataset.structureLocked === 'true';

	const markDirty = () => {
		psppDirtyForms.add(form);
		status.textContent = editor.dataset.unsavedMessage;
	};

	const validateRange = (field) => {
		const numeric = field.querySelector('[data-numeric]');
		const type = field.querySelector('[data-field-type]').value;
		const isNumeric = ['number', 'attribute', 'resource'].includes(type);
		numeric.hidden = !isNumeric;
		numeric.disabled = !isNumeric;
		field.querySelector('[data-resource-note]').hidden = type !== 'resource';
		const choiceSettings = field.querySelector('[data-choice-settings]');
		choiceSettings.hidden = type !== 'choice';
		choiceSettings.querySelectorAll('textarea,input').forEach((input) => { input.disabled = type !== 'choice'; });
		const textSettings = field.querySelector('[data-text-settings]');
		const isText = ['text', 'textarea'].includes(type);
		textSettings.hidden = !isText;
		textSettings.querySelectorAll('textarea').forEach((input) => { input.disabled = !isText; });
		const min = numeric.querySelector('[data-number="min"]');
		const max = numeric.querySelector('[data-number="max"]');
		const start = numeric.querySelector('[data-number="start"]');
		const valid = !isNumeric || (Number(min.value) <= Number(max.value) && Number(start.value) >= Number(min.value) && Number(start.value) <= Number(max.value));
		start.setCustomValidity(valid ? '' : editor.dataset.rangeMessage);
	};

	const refresh = () => {
		const fields = Array.from(list.children);
		fields.forEach((field, index) => {
			field.querySelector('[data-field-number]').textContent = String(index + 1);
			field.querySelector('[data-field-actions]').hidden = false;
			field.querySelector('[data-move="up"]').disabled = index === 0;
			field.querySelector('[data-move="down"]').disabled = index === fields.length - 1;
			validateRange(field);
		});
		addButton.disabled = locked || fields.length >= limit;
	};

	editor.addEventListener('input', (event) => {
		markDirty();
		const field = event.target.closest('.pspp-field');
		if (field) {
			validateRange(field);
		}
	});

	editor.addEventListener('change', (event) => {
		markDirty();
		const field = event.target.closest('.pspp-field');
		if (field) {
			validateRange(field);
		}
	});

	addButton.addEventListener('click', () => {
		if (locked || list.children.length >= limit) {
			status.textContent = editor.dataset.limitMessage;
			return;
		}
		const content = template.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
		list.insertAdjacentHTML('beforeend', content);
		refresh();
		markDirty();
		list.lastElementChild.querySelector('[data-field-label]').focus();
	});

	list.addEventListener('click', (event) => {
		const button = event.target.closest('button');
		if (!button) {
			return;
		}
		const field = button.closest('.pspp-field');
		if (button.hasAttribute('data-remove')) {
			if (!window.confirm(editor.dataset.removeMessage)) {
				return;
			}
			const next = field.nextElementSibling || field.previousElementSibling;
			field.remove();
			refresh();
			(next ? next.querySelector('[data-field-label]') : addButton).focus();
		} else if (button.dataset.move === 'up' && field.previousElementSibling) {
			list.insertBefore(field, field.previousElementSibling);
		} else if (button.dataset.move === 'down' && field.nextElementSibling) {
			list.insertBefore(field.nextElementSibling, field);
		} else {
			return;
		}
		refresh();
		markDirty();
		status.textContent = editor.dataset.changeMessage;
		if (button.isConnected) {
			// Keep keyboard focus usable when the moved button becomes disabled.
			field.querySelector('[data-field-label]').focus();
		}
	});

	addButton.hidden = locked;
	refresh();
});
