(function () {
	'use strict';

	const root = document.querySelector('[data-narration]');
	if (!root) return;
	const nonce = document.querySelector('[data-table-nonce]');
	const labels = JSON.parse(root.dataset.narrationLabels);
	const endpoint = root.dataset.narrationEndpoint;
	let signature = '';
	let busy = false;
	let draftOpen = false;

	function element(tag, text, className) {
		const node = document.createElement(tag);
		if (text) node.textContent = text;
		if (className) node.className = className;
		return node;
	}

	async function call(body) {
		const response = await fetch(endpoint, {
			method: body ? 'POST' : 'GET',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { 'X-WP-Nonce': nonce ? nonce.dataset.tableNonce : '', 'Content-Type': 'application/json' },
			body: body ? JSON.stringify(body) : undefined
		});
		const data = await response.json();
		if (!response.ok) throw new Error(data.message || labels.error);
		return data;
	}

	function status(message) {
		let live = root.querySelector('[data-narration-status]');
		if (!live) {
			live = element('p', '', 'pspp-narration-status');
			live.dataset.narrationStatus = '';
			live.setAttribute('role', 'status');
			root.append(live);
		}
		live.textContent = message;
	}

	async function send(body) {
		if (busy) return;
		busy = true;
		root.setAttribute('aria-busy', 'true');
		try {
			render(await call(body), true);
			return true;
		} catch (error) {
			status(error.message || labels.error);
		} finally {
			busy = false;
			root.removeAttribute('aria-busy');
		}
	}

	function composer(library, canUniverse) {
		const form = element('form', '', 'pspp-narration-form');
		const title = element('strong', labels.newTitle);
		const catalog = element('select');
		catalog.setAttribute('aria-label', labels.catalog);
		catalog.append(new Option(labels.catalog, ''));
		(library || []).forEach(function (entry) { catalog.append(new Option((entry.scope === 'universe' ? labels.universePrefix + ' ' : '') + entry.title, String(entry.id))); });
		const text = element('textarea');
		text.rows = 4; text.maxLength = 4000; text.required = true; text.setAttribute('aria-label', labels.text);
		const choices = element('textarea');
		choices.rows = 3; choices.setAttribute('aria-label', labels.choices); choices.placeholder = labels.choicesHint;
		const label = element('label');
		const reply = element('input');
		reply.type = 'checkbox'; reply.checked = true;
		label.append(reply, document.createTextNode(' ' + labels.allowReply));
		const button = element('button', labels.publish);
		button.type = 'submit';
		const save = element('button', labels.saveCatalog);
		save.type = 'button';
		save.addEventListener('click', function () {
			if (!text.value.trim()) { text.focus(); return; }
			send({ operation: 'save_draft', text: text.value, choices: choices.value.split('\n'), reply: reply.checked }).then(function (done) { if (done) status(labels.catalogSaved); });
		});
		const shareUniverse = element('button', labels.saveUniverse);
		shareUniverse.type = 'button';
		shareUniverse.addEventListener('click', function () {
			if (!text.value.trim()) { text.focus(); return; }
			send({ operation: 'save_universe_draft', text: text.value, choices: choices.value.split('\n'), reply: reply.checked }).then(function (done) { if (done) status(labels.universeSaved); });
		});
		const dropUniverse = element('button', labels.removeUniverse);
		dropUniverse.type = 'button'; dropUniverse.hidden = true;
		dropUniverse.addEventListener('click', function () {
			send({ operation: 'remove_universe_draft', catalog_id: catalog.value }).then(function (done) { if (done) status(labels.universeRemoved); });
		});
		catalog.addEventListener('change', function () {
			const entry = (library || []).find(function (item) { return String(item.id) === catalog.value; });
			dropUniverse.hidden = !(canUniverse && entry && entry.scope === 'universe');
			if (!entry) return;
			text.value = entry.text;
			choices.value = entry.choices;
			reply.checked = entry.reply;
			draftOpen = true;
		});
		form.append(title);
		if (library && library.length) form.append(catalog);
		form.append(text, choices, label, button, save);
		if (canUniverse) form.append(shareUniverse, dropUniverse);
		form.addEventListener('input', function () { draftOpen = text.value !== '' || choices.value !== ''; });
		form.addEventListener('submit', async function (event) {
			event.preventDefault();
			const lines = choices.value.split('\n').map(function (line) { return line.trim(); }).filter(Boolean).slice(0, 6);
			if (await send({ operation: 'publish', text: text.value, choices: lines, reply: reply.checked })) draftOpen = false;
		});
		return form;
	}

	function render(state, force) {
		const narration = state.narration;
		const next = JSON.stringify(state);
		if (next === signature && !force) return;
		if (!force && root.contains(document.activeElement) && document.activeElement.tagName === 'TEXTAREA') return;
		if (draftOpen && !force && narration && narration.is_gm) { signature = next; return; }
		signature = next;
		const nodes = [];
		if (narration) {
			const card = element('article', '', 'pspp-narration-card' + (narration.open ? '' : ' is-closed'));
			const head = element('strong', labels.title + (narration.open ? '' : ' · ' + labels.closed));
			card.append(head, element('p', narration.text, 'pspp-multiline'));
			const mine = narration.mine;
			if (narration.open && narration.member && !narration.is_gm) {
				const list = element('div', '', 'pspp-narration-choices');
				narration.choices.forEach(function (choice) {
					const button = element('button', choice.label);
					button.type = 'button';
					button.setAttribute('aria-pressed', mine && mine.choice_id === choice.id ? 'true' : 'false');
					button.addEventListener('click', function () {
						const field = card.querySelector('textarea');
						send({ operation: 'respond', narration_id: narration.id, choice_id: choice.id, reply: field ? field.value : '' });
					});
					list.append(button);
				});
				if (narration.choices.length) card.append(list);
				if (narration.reply) {
					const form = element('form', '', 'pspp-narration-reply');
					const field = element('textarea');
					field.rows = 2; field.maxLength = 400; field.value = mine ? mine.reply : ''; field.setAttribute('aria-label', labels.reply); field.placeholder = labels.reply;
					const button = element('button', labels.send);
					button.type = 'submit';
					form.append(field, button);
					form.addEventListener('submit', function (event) {
						event.preventDefault();
						send({ operation: 'respond', narration_id: narration.id, choice_id: mine ? mine.choice_id : '', reply: field.value });
					});
					card.append(form);
				}
				if (mine) card.append(element('p', labels.sent, 'pspp-narration-sent'));
			} else if (!narration.is_gm) {
				if (narration.choices.length) {
					const list = element('ul');
					narration.choices.forEach(function (choice) {
						list.append(element('li', choice.label + (mine && mine.choice_id === choice.id ? ' · ' + labels.chosen : '')));
					});
					card.append(list);
				}
				if (mine && mine.reply) card.append(element('p', mine.reply, 'pspp-multiline'));
			}
			if (narration.is_gm) {
				const answers = element('div', '', 'pspp-narration-answers');
				answers.append(element('strong', labels.answers));
				if (!narration.responses.length) answers.append(element('p', labels.none));
				const list = element('ul');
				narration.responses.forEach(function (answer) {
					const choice = narration.choices.find(function (item) { return item.id === answer.choice_id; });
					list.append(element('li', answer.name + ': ' + (choice ? choice.label : labels.noChoice) + (answer.reply ? ' – ' + answer.reply : '')));
				});
				answers.append(list);
				card.append(answers);
				if (narration.open) {
					const close = element('button', labels.close);
					close.type = 'button';
					close.addEventListener('click', function () { send({ operation: 'close', narration_id: narration.id }); });
					card.append(close);
				}
				const keep = element('button', labels.saveCatalog);
				keep.type = 'button';
				keep.addEventListener('click', function () {
					send({ operation: 'save_draft', text: narration.text, reply: narration.reply, choices: narration.choices.map(function (choice) { return choice.label + (choice.tags.length ? ' | ' + choice.tags.join(', ') : ''); }) }).then(function (done) { if (done) status(labels.catalogSaved); });
				});
				card.append(keep);
			}
			nodes.push(card);
		}
		if (narration ? narration.is_gm : state.can_publish) {
			const details = element('details');
			details.open = !narration;
			details.append(element('summary', labels.newTitle), composer(state.library, state.can_universe));
			nodes.push(details);
		}
		root.replaceChildren(...nodes);
		root.hidden = nodes.length === 0;
	}

	function poll() {
		if (document.hidden || busy) return;
		call().then(function (state) { render(state, false); }).catch(function () {});
	}

	call().then(function (state) { render(state, true); }).catch(function () { root.hidden = true; });
	window.setInterval(poll, 5000);
	document.addEventListener('visibilitychange', poll);
})();
