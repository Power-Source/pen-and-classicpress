/* global document, window */
'use strict';

const psppDirtyForms = new Set();
const psppInitializers = [];
let psppInitCount = 0;
function psppInit(selector, initialize) {
	const seen = new WeakSet();
	const run = (root) => {
		if (root.matches && root.matches(selector) && !seen.has(root)) { seen.add(root); initialize(root, psppInitCount++); }
		root.querySelectorAll(selector).forEach((element) => {
			if (seen.has(element)) return;
			seen.add(element);
			initialize(element, psppInitCount++);
		});
	};
	psppInitializers.push(run);
	run(document);
}
window.psppInit = psppInit;
document.addEventListener('pspp:content-rendered', (event) => {
	psppInitializers.forEach((run) => run(event.target));
});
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
psppInit('[data-dice-preview]', (preview) => {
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
psppInit('[data-item-outcomes]', (editor) => {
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
psppInit('[data-physics-ajax-url]', (editor, index) => {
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
		if (event.submitter?.name) payload.set(event.submitter.name, event.submitter.value);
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
psppInit('[data-universe-tabs]', (workspace) => {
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
psppInit('[data-universe-settings]', (settings) => {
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
psppInit('[data-universe-menu-toggle]', (button) => {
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
psppInit('[data-universe-search]', (search) => {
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
psppInit('[data-universe-filter]', (filter) => {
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
psppInit('[data-item-gallery]', (select) => {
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
psppInit('[data-catalogue-gallery]', (gallery) => {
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
psppInit('[data-pspp-popup]', (details) => {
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
function psppTrackForm(form) {
	if (form.hasAttribute('data-pspp-download')) return;
	form.addEventListener('input', () => psppDirtyForms.add(form));
	form.addEventListener('change', () => psppDirtyForms.add(form));
	form.addEventListener('pspp:form-saved', () => psppDirtyForms.delete(form));
}
psppInit('[data-pspp-form]', psppTrackForm);
psppInit('[data-loot-editor]', (editor) => {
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
psppInit('[data-condition-editor]', (editor) => {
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
psppInit('[data-condition-definition]', initializeConditionDefinition);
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

psppInit('[data-character-resource]', (field) => {
	const current = field.querySelector('[data-character-number="current"]');
	const maximum = field.querySelector('[data-character-number="maximum"]');
	const validate = () => {
		current.setCustomValidity(Number(current.value) > Number(maximum.value) ? field.dataset.rangeMessage : '');
	};
	field.addEventListener('input', validate);
	validate();
});

psppInit('[data-rules-editor]', (editor) => {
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
