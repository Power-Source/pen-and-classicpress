/* global document, Event */
'use strict';

const initializeStyleOnce = window.psppInit || ((selector, initialize) => document.querySelectorAll(selector).forEach(initialize));

initializeStyleOnce('[data-style-editor]', (editor) => {
	const preview = editor.querySelector('[data-style-preview]');
	const rows = Array.from(editor.querySelectorAll('[data-style-color]'));
	const status = editor.querySelector('[data-contrast-status]');
	const error = editor.querySelector('[data-style-error]');
	const reset = editor.querySelector('[data-style-defaults]');
	const resetDetails = editor.querySelector('[data-design-defaults]');
	const detailRows = Array.from(editor.querySelectorAll('[data-design-color]'));
	const detailOptions = Array.from(editor.querySelectorAll('[data-design-option]'));
	const fontSize = editor.querySelector('[name="style_font_size"]');

	const luminance = (color) => {
		const channels = [1, 3, 5].map((offset) => {
			const value = parseInt(color.slice(offset, offset + 2), 16) / 255;
			return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
		});
		return channels[0] * 0.2126 + channels[1] * 0.7152 + channels[2] * 0.0722;
	};
	const contrast = (first, second) => {
		const a = luminance(first);
		const b = luminance(second);
		return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
	};
	const update = () => {
		const colors = {};
		const colorsValid = rows.every((row) => {
			const value = row.querySelector('[data-color-value]').value;
			if (!/^#[0-9a-f]{6}$/i.test(value)) {
				return false;
			}
			colors[row.dataset.styleColor] = value.toLowerCase();
			return true;
		});
		const details = {};
		const detailsValid = detailRows.every((row) => {
			const value = row.querySelector('[data-design-color-value]').value;
			details[row.dataset.designColor] = value.toLowerCase();
			return value === '' || /^#[0-9a-f]{6}$/i.test(value);
		});
		const valid = colorsValid && detailsValid;
		error.hidden = valid;
		if (!valid) {
			return;
		}
		rows.forEach((row) => {
			const color = colors[row.dataset.styleColor];
			row.querySelector('[data-color-picker]').value = color;
			preview.style.setProperty(`--pspp-${row.dataset.styleColor}`, color);
		});
		const primaryText = contrast(colors.primary, '#ffffff') >= contrast(colors.primary, '#000000') ? '#ffffff' : '#000000';
		const inheritedColors = {
			chrome: colors.primary, 'chrome-text': primaryText, stage: colors.background,
			feed: colors.surface, 'feed-text': colors.text, sheet: colors.surface, 'sheet-text': colors.text,
			group: colors.primary, 'group-text': primaryText, session: colors.surface, 'session-text': colors.text,
			control: colors.surface, 'control-text': colors.text, field: colors.surface, 'field-text': colors.text,
			'feed-border': colors.accent, 'sheet-border': colors.border,
			'group-border': colors.border, 'session-border': colors.border,
			'control-border': colors.border, 'field-border': colors.border,
		};
		detailRows.forEach((row) => {
			const value = row.querySelector('[data-design-color-value]').value;
			const property = `--pspp-design-${row.dataset.designColor}`;
			row.querySelector('[data-design-picker]').value = value || inheritedColors[row.dataset.designColor];
			if (value) {
				preview.style.setProperty(property, value);
			} else {
				preview.style.removeProperty(property);
			}
		});
		detailOptions.forEach((select) => {
			const property = `--pspp-design-${select.dataset.designOption}`;
			const value = select.options[select.selectedIndex].dataset.css;
			if (value) { preview.style.setProperty(property, value); } else { preview.style.removeProperty(property); }
		});
		if (fontSize && /^(1[4-9]|2[0-2])$/.test(fontSize.value)) {
			preview.style.setProperty('--pspp-fullscreen-font-size', `${fontSize.value}px`);
		}
		preview.style.setProperty('--pspp-primary-text', primaryText);
		const contrastColors = {
			...colors,
			'chrome-effective': details.chrome || colors.primary,
			'chrome-text-effective': details['chrome-text'] || primaryText,
			'feed-effective': details.feed || colors.surface,
			'feed-text-effective': details['feed-text'] || colors.text,
			'sheet-effective': details.sheet || colors.surface,
			'sheet-text-effective': details['sheet-text'] || colors.text,
			'group-desktop-effective': details.group || colors.primary,
			'group-desktop-text-effective': details['group-text'] || primaryText,
			'group-mobile-effective': details.group || colors.surface,
			'group-mobile-text-effective': details['group-text'] || colors.text,
			'session-effective': details.session || colors.surface,
			'session-text-effective': details['session-text'] || colors.text,
			'control-effective': details.control || colors.surface,
			'control-text-effective': details['control-text'] || colors.text,
			'field-effective': details.field || colors.surface,
			'field-text-effective': details['field-text'] || colors.text,
		};
		status.querySelectorAll('[data-contrast-pair]').forEach((line) => {
			const [first, second] = line.dataset.contrastPair.split(' ');
			const ratio = contrast(contrastColors[first], contrastColors[second]);
			const warning = ratio < 4.5;
			line.classList.toggle('pspp-contrast-warning', warning);
			line.textContent = `${line.dataset.label}: ${ratio.toLocaleString(document.documentElement.lang || 'de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2})}:1 - ${warning ? status.dataset.warning : status.dataset.good}`;
		});
	};

	rows.forEach((row) => {
		const picker = row.querySelector('[data-color-picker]');
		const value = row.querySelector('[data-color-value]');
		picker.hidden = false;
		picker.addEventListener('input', () => {
			value.value = picker.value;
			value.dispatchEvent(new Event('input', {bubbles: true}));
		});
		value.addEventListener('input', update);
	});
	detailRows.forEach((row) => {
		const picker = row.querySelector('[data-design-picker]');
		const value = row.querySelector('[data-design-color-value]');
		picker.hidden = false;
		picker.addEventListener('input', () => {
			value.value = picker.value;
			value.dispatchEvent(new Event('input', {bubbles: true}));
		});
		value.addEventListener('input', update);
	});
	detailOptions.forEach((select) => select.addEventListener('change', update));
	const previewHelp = editor.querySelector('[data-design-preview-help]');
	editor.querySelectorAll('[data-design-edit]').forEach((button) => {
		const row = detailRows.find((candidate) => candidate.dataset.designColor === button.dataset.designEdit);
		if (!row) { return; }
		button.hidden = false;
		button.addEventListener('click', () => row.querySelector('[data-design-color-value]').focus());
		if (previewHelp) { previewHelp.hidden = false; }
	});
	if (fontSize) { fontSize.addEventListener('input', update); }
	if (resetDetails) {
		resetDetails.hidden = false;
		resetDetails.addEventListener('click', () => {
			detailRows.forEach((row) => { row.querySelector('[data-design-color-value]').value = ''; });
			detailOptions.forEach((select) => { select.value = 'default'; });
			update();
		});
	}
	reset.hidden = false;
	reset.addEventListener('click', () => {
		rows.forEach((row) => {
			const value = row.querySelector('[data-color-value]');
			value.value = row.dataset.default;
			value.dispatchEvent(new Event('input', {bubbles: true}));
		});
	});
	update();
});
