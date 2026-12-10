/* global document, window, Event */
'use strict';

const initializeOnce = window.psppInit || ((selector, initialize) => document.querySelectorAll(selector).forEach(initialize));

initializeOnce('[data-dice-controller]', (controller) => {
	const form = controller.querySelector('form');
	const stage = controller.querySelector('[data-dice-stage]');
	if (stage && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
		stage.classList.add('is-rolling');
	}
	if (!form) {
		return;
	}
	const quick = controller.querySelector('[data-dice-quick]');
	const count = quick.querySelector('[data-dice-count]');
	const expression = form.querySelector('[data-dice-expression]');
	const character = form.querySelector('[name="roll[character]"]');
	const attribute = form.querySelector('[name="roll[attribute]"]');
	quick.hidden = false;
	quick.querySelectorAll('[data-choose-die]').forEach((button) => {
		button.addEventListener('click', () => {
			if (!count.reportValidity()) {
				return;
			}
			expression.value = `${Number(count.value)}W${button.dataset.chooseDie}`;
			expression.dispatchEvent(new Event('input', {bubbles: true}));
		});
	});
	const validate = () => {
		attribute.setCustomValidity(attribute.value && !character.value ? attribute.dataset.attributeError : '');
	};
	character.addEventListener('change', validate);
	attribute.addEventListener('change', validate);
	validate();

	const table = controller.closest('.pspp-table');
	const result = controller.querySelector('[data-roll-result]');
	if (table && result && controller.dataset.diceUrl && typeof window.fetch === 'function') {
		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (form.getAttribute('aria-busy') === 'true') return;
			const submit = form.querySelector('[type="submit"]');
			const progress = form.querySelector('[data-roll-progress]');
			const fields = new FormData(form);
			const roll = {};
			for (const [key, value] of fields) {
				const match = /^roll\[([a-z]+)\]$/.exec(key);
				if (match && typeof value === 'string') roll[match[1]] = value;
			}
			form.setAttribute('aria-busy', 'true');
			submit.disabled = true;
			progress.setAttribute('role', 'status');
			progress.textContent = progress.dataset.message;
			result.replaceChildren();
			try {
				const response = await fetch(controller.dataset.diceUrl, {
					method: 'POST', credentials: 'same-origin', cache: 'no-store',
					headers: { 'X-WP-Nonce': table.dataset.tableNonce, 'Content-Type': 'application/json' },
					body: JSON.stringify({
						scope_epoch: table.dataset.tableEpoch || '',
						rules_revision: fields.get('roll_rules_revision'),
						player_view: table.dataset.tablePlayerView === '1',
						roll
					})
				});
				const data = await response.json();
				if (!response.ok) {
					progress.setAttribute('role', 'alert');
					progress.textContent = typeof data.message === 'string' ? data.message : controller.dataset.diceNetworkError;
					return;
				}
				if (typeof data.html !== 'string' || typeof data.message !== 'string') throw new Error('Invalid response');
				result.innerHTML = data.html;
				progress.textContent = data.message;
				const rolledStage = result.querySelector('[data-dice-stage]');
				if (rolledStage && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) rolledStage.classList.add('is-rolling');
				table.dispatchEvent(new Event('pspp:table-refresh'));
			} catch (error) {
				progress.setAttribute('role', 'alert');
				progress.textContent = controller.dataset.diceNetworkError;
			} finally {
				form.removeAttribute('aria-busy');
				submit.disabled = false;
			}
		});
	}
});

document.addEventListener('submit', (event) => {
	const form = event.target;
	if (event.defaultPrevented || !form.querySelector('[name="pspp_operation"][value="roll_dice"]')) {
		return;
	}
	form.setAttribute('aria-busy', 'true');
	form.querySelector('[type="submit"]').disabled = true;
	const progress = form.querySelector('[data-roll-progress]');
	progress.textContent = progress.dataset.message;
});

window.addEventListener('pageshow', () => {
	document.querySelectorAll('[data-dice-controller] form').forEach((form) => {
		form.removeAttribute('aria-busy');
		form.querySelector('[type="submit"]').disabled = false;
		form.querySelector('[data-roll-progress]').textContent = '';
	});
});
