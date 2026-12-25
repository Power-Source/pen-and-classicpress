'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function runTableContext(code, context) {
	context.AbortController = AbortController;
	if (!context.document.addEventListener) context.document.addEventListener = () => {};
	if (!context.window.setTimeout) {
		context.window.setTimeout = () => 1;
		context.window.clearTimeout = () => {};
	}
	vm.runInNewContext(code, context);
}

async function checkVisibilityPolling() {
	const listeners = {};
	const feedback = { textContent: '' };
	const table = {
		dataset: { tableEndpoint: 'https://example.test/table', tableLabels: '{"error":"Error"}' },
		classList: { add() {} },
		querySelector(selector) { return selector === '[data-table-feedback]' ? feedback : null; },
		querySelectorAll() { return []; },
		addEventListener() {}
	};
	const document = {
		hidden: true, querySelector() { return table; },
		addEventListener(name, callback) { listeners[name] = callback; }
	};
	let tick, requests = 0, release;
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL, document,
		window: { location: { href: 'https://example.test/game' }, setInterval(callback) { tick = callback; return 1; }, clearInterval() {} },
		fetch() {
			requests++;
			return new Promise(resolve => { release = resolve; });
		}
	});
	assert.equal(requests, 0, 'A hidden table must not initiate an unnecessary read.');
	tick();
	assert.equal(requests, 0);
	document.hidden = false;
	listeners.visibilitychange();
	assert.equal(requests, 1, 'The table must refresh as soon as it becomes visible.');
	document.hidden = true; listeners.visibilitychange();
	document.hidden = false; listeners.visibilitychange();
	assert.equal(requests, 1, 'Visibility changes must not overlap a running read.');
	release({ ok: false, status: 500, json: async () => ({ message: 'Read failed' }) });
	await new Promise(resolve => setImmediate(resolve));
}

async function check(epoch) {
	const feedback = { textContent: '' };
	const buttons = [{ disabled: false }];
	const table = {
		dataset: {
			tableEndpoint: 'https://example.test/?rest_route=/ps-pen-paper/v1/campaigns/5/table',
			tableEpoch: epoch, tableNonce: 'nonce', tableUser: '7', tableLabels: '{"error":"Error"}'
		},
		classList: { add() {} },
		querySelector(selector) { return selector === '[data-table-feedback]' ? feedback : null; },
		querySelectorAll(selector) { return selector === '[data-presence], [data-turn-form] button' ? buttons : []; },
		addEventListener() {}
	};
	let cleared = false;
	let requested;
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL,
		document: { querySelector() { return table; }, hidden: false },
		window: {
			location: { href: 'https://example.test/game', hash: '' },
			setInterval() { return 1; }, clearInterval() { cleared = true; }
		},
		async fetch(url) {
			requested = url;
			return { ok: false, status: 409, async json() { return { code: 'scope_changed', message: 'Reload restored campaign' }; } };
		}
	});
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requested.searchParams.get('rest_route'), '/ps-pen-paper/v1/campaigns/5/table');
	assert.equal(requested.searchParams.get('scope_epoch'), epoch);
	assert.equal(feedback.textContent, 'Reload restored campaign');
	assert.equal(cleared, true);
	assert.equal(buttons[0].disabled, true);
}

async function checkQueuedRefresh() {
	const listeners = {};
	const feedback = { textContent: '' };
	const table = {
		dataset: { tableEndpoint: 'https://example.test/table', tableLabels: '{"error":"Error"}' },
		classList: { add() {} },
		querySelector(selector) { return selector === '[data-table-feedback]' ? feedback : null; },
		querySelectorAll() { return []; },
		addEventListener(name, callback) { listeners[name] = callback; }
	};
	let release;
	let requests = 0;
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL,
		document: { querySelector() { return table; }, hidden: false },
		window: { location: { href: 'https://example.test/game' }, setInterval() { return 1; }, clearInterval() {} },
		fetch() {
			requests++;
			if (requests === 1) return new Promise(resolve => { release = resolve; });
			return Promise.resolve({ ok: false, status: 500, json: async () => ({ message: 'Error' }) });
		}
	});
	listeners['pspp:table-refresh']();
	listeners['pspp:table-refresh']();
	assert.equal(requests, 1, 'Refreshes must not overlap an active request.');
	release({ ok: false, status: 500, json: async () => ({ message: 'Error' }) });
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests, 2, 'A refresh requested during polling must run afterwards.');
}

async function checkReadTimeout() {
	const listeners = {};
	const feedback = { textContent: '' };
	const buttons = [{ disabled: false }];
	const timers = new Map();
	let timerId = 0;
	const requests = [];
	const controls = { addEventListener(name, callback) { this[name] = callback; } };
	let releaseWrite, tick;
	const table = {
		dataset: { tableEndpoint: 'https://example.test/table', tableLabels: '{"error":"Error","read_timeout":"Read timed out"}' },
		classList: { add() {} },
		querySelector(selector) { return selector === '[data-table-feedback]' ? feedback :
			selector === '[data-presence-controls]' ? controls : selector === '#pspp-away-note' ? { value: '' } : null; },
		querySelectorAll(selector) { return selector === '[data-presence], [data-turn-form] button' ? buttons : []; },
		addEventListener(name, callback) { listeners[name] = callback; }
	};
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL, AbortController,
		document: { querySelector() { return table; }, hidden: false },
		window: {
			location: { href: 'https://example.test/game' }, setInterval(callback) { tick = callback; return 1; }, clearInterval() {},
			setTimeout(callback, delay) { timers.set(++timerId, { callback, delay }); return timerId; },
			clearTimeout(id) { timers.delete(id); }
		},
		fetch(url, options) {
			requests.push(options);
			if (requests.length === 1) return new Promise((resolve, reject) => {
				options.signal.addEventListener('abort', () => reject(new Error('Aborted')));
			});
			if (requests.length === 3) return new Promise(resolve => { releaseWrite = resolve; });
			return Promise.resolve({ ok: false, status: 500, json: async () => ({ message: 'Read failed' }) });
		}
	});
	assert.equal(buttons[0].disabled, true);
	assert.equal(timers.size, 1, 'A table read must have a timeout.');
	const timeout = [...timers.values()][0];
	assert.equal(timeout.delay, 20000);
	timeout.callback();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(buttons[0].disabled, false);
	assert.equal(feedback.textContent, 'Read timed out');
	assert.equal(requests.length, 1, 'A timed-out request must not be repeated automatically.');
	listeners['pspp:table-refresh']();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests.length, 2);
	assert.equal(requests[1].method, 'GET');
	assert.equal(timers.size, 0);
	controls.click({ target: { closest() { return { dataset: { presence: 'join' } }; } } });
	assert.equal(requests[2].method, 'POST');
	assert.equal(requests[2].signal, undefined);
	assert.equal(timers.size, 0, 'Write requests must not be aborted as reads.');
	tick(); tick();
	assert.equal(requests.length, 3, 'A pending write must never be repeated by the polling timer.');
	releaseWrite({ ok: false, status: 500, json: async () => ({ message: 'Write failed' }) });
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(feedback.textContent, 'Write failed');
}

async function checkGroupLink() {
	const panels = ['play', 'sheet'].map(name => ({ dataset: { tablePanel: name }, hidden: false }));
	const feedback = { textContent: '' };
	let scrolled = false;
	const target = { closest() { return panels[0]; }, scrollIntoView() { scrolled = true; } };
	const table = {
		dataset: { tableEndpoint: 'https://example.test/table', tableLabels: '{}', tableUser: '7' },
		classList: { add() {}, toggle() {} },
		querySelector(selector) { return selector === '[data-table-feedback]' ? feedback : null; },
		querySelectorAll(selector) { return selector === '[data-table-panel]' ? panels : []; },
		contains(node) { return node === target; },
		addEventListener() {}
	};
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL,
		document: { querySelector() { return table; }, getElementById() { return target; }, hidden: true },
		window: { location: { hash: '#pspp-adventure-group-42' }, addEventListener() {}, setInterval() { return 1; }, clearInterval() {} },
		async fetch() { return { ok: false, status: 409, async json() { return { code: 'scope_changed', message: 'Reload' }; } }; }
	});
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(panels[0].hidden, false);
	assert.equal(panels[1].hidden, true);
	assert.equal(scrolled, true);
}

async function checkSheetNavigation() {
	const feedback = { textContent: '' };
	const management = { open: false };
	const panels = ['play', 'sheet', 'rules', 'dice', 'story'].map(name => ({
		dataset: { tablePanel: name }, hidden: false,
		closest() { return this; }
	}));
	let followHash;
	const location = { hash: '' };
	const table = {
		dataset: { tableEndpoint: 'https://example.test/table', tableLabels: '{}', tableInitialView: 'sheet' },
		classList: { add() {}, toggle() {} },
		querySelector(selector) { return selector === '[data-table-feedback]' ? feedback : selector === '[data-table-management]' ? management : null; },
		querySelectorAll(selector) { return selector === '[data-table-panel]' ? panels : []; },
		contains(node) { return panels.includes(node); },
		addEventListener() {}
	};
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL,
		document: { querySelector() { return table; }, getElementById(id) { return panels.find(panel => id === 'pspp-' + panel.dataset.tablePanel); }, hidden: true },
		window: { location, addEventListener(name, callback) { if (name === 'hashchange') followHash = callback; }, setInterval() { return 1; }, clearInterval() {} },
		async fetch() { return { ok: false, status: 409, async json() { return { code: 'scope_changed', message: 'Reload' }; } }; }
	});
	assert.equal(panels[1].hidden, false, 'A direct character URL must open its sheet.');
	assert.equal(panels[0].hidden, false, 'Opening a sheet must keep the scene visible.');
	location.hash = '#pspp-play';
	followHash();
	assert.equal(panels[0].hidden, false, 'Closing the sheet must return to the same table.');
	assert.equal(panels[1].hidden, true);
	location.hash = '#pspp-sheet';
	followHash();
	assert.equal(panels[1].hidden, false, 'The own sheet must reopen without navigation or character selection.');
	location.hash = '#pspp-rulebook';
	followHash();
	assert.equal(panels[0].hidden, false, 'The handbook must not replace the scene.');
	assert.equal(panels[2].hidden, false, 'A handbook link must open the handbook.');
	assert.equal(panels[1].hidden, true, 'Opening another tool must close the previous drawer.');
	location.hash = '#pspp-dice';
	followHash();
	assert.equal(panels[0].hidden, false, 'Dice must not replace the scene.');
	assert.equal(panels[3].hidden, false, 'A dice link must open the dice drawer.');
	location.hash = '#pspp-story';
	followHash();
	assert.equal(panels[0].hidden, true, 'Preparation must remain a full workspace.');
	assert.equal(panels[4].hidden, false);
	assert.equal(management.open, true);
	location.hash = '#pspp-play';
	followHash();
	assert.equal(management.open, false, 'Returning to play should not leave the preparation menu covering the table.');
}

async function checkSessionNavigation() {
	const panels = ['play', 'group', 'dice'].map(name => ({ dataset: { tablePanel: name }, hidden: false }));
	const classes = new Set();
	const button = {
		dataset: { tableColumnToggle: 'session' }, attributes: {},
		addEventListener(name, callback) { this[name] = callback; },
		setAttribute(name, value) { this.attributes[name] = value; }
	};
	const dock = {
		open: false, draft: 'unfinished message',
		querySelector(selector) { return selector === '.pspp-chat-body' ? {} : null; },
		addEventListener() {}
	};
	const feedback = { textContent: '' };
	const table = {
		dataset: { tableEndpoint: 'https://example.test/table', tableLabels: '{}' },
		classList: {
			add(name) { classes.add(name); },
			remove(name) { classes.delete(name); },
			contains(name) { return classes.has(name); },
			toggle(name, force) {
				const value = force === undefined ? !classes.has(name) : force;
				if (value) classes.add(name); else classes.delete(name);
				return value;
			}
		},
		querySelector(selector) {
			if (selector === '[data-table-chat]') return dock;
			if (selector === '[data-table-column-toggle="session"]') return button;
			if (selector === '[data-table-feedback]') return feedback;
			return null;
		},
		querySelectorAll(selector) {
			if (selector === '[data-table-panel]') return panels;
			if (selector === '[data-table-column-toggle]') return [button];
			return [];
		},
		addEventListener() {}
	};
	let followHash;
	const location = { href: 'https://example.test/game', hash: '#pspp-chat' };
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL,
		MutationObserver: class { observe() {} },
		document: { querySelector() { return table; }, getElementById() { return null; }, hidden: true },
		window: {
			location, matchMedia() { return { matches: true, addEventListener() {} }; },
			addEventListener(name, callback) { if (name === 'hashchange') followHash = callback; },
			setInterval() { return 1; }, clearInterval() {}
		},
		async fetch() { return { ok: false, status: 409, async json() { return { code: 'scope_changed', message: 'Reload' }; } }; }
	});
	assert.equal(dock.open, true);
	assert.equal(panels[0].hidden, false, 'Chat must leave the scene visible.');
	location.hash = '#pspp-dice';
	followHash();
	assert.equal(dock.open, false);
	assert.equal(panels[2].hidden, false);
	button.click();
	assert.equal(button.attributes['aria-expanded'], 'false');
	location.hash = '#pspp-chat';
	followHash();
	assert.equal(button.attributes['aria-expanded'], 'true', 'A session link must reopen the collapsed session.');
	assert.equal(dock.open, true);
	assert.equal(dock.draft, 'unfinished message', 'Switching tools must preserve the existing chat.');
	assert.equal(panels[2].hidden, true);
	classes.add('pspp-chat-floating');
	location.hash = '#pspp-dice';
	followHash();
	assert.equal(dock.open, true, 'A floating chat must stay open while using another tool.');
	dock.open = false;
	location.hash = '#pspp-play';
	followHash();
	assert.equal(dock.open, false, 'A manually closed floating chat must stay closed.');
	location.hash = '#pspp-chat';
	followHash();
	assert.equal(dock.open, true, 'The chat link must reopen the floating chat.');
	await new Promise(resolve => setImmediate(resolve));
}

async function checkPortrait(endpoint) {
	function element() {
		return { dataset: {}, style: {}, children: [], isConnected: true, classList: { add() {}, toggle() {} },
			setAttribute() {}, append(...children) { this.children.push(...children); },
			replaceChildren(...children) { this.children = children; } };
	}
	const members = element();
	const feedback = { textContent: '' };
	const table = {
		dataset: { tableEndpoint: endpoint, tableEpoch: 'epoch', tableNonce: 'nonce', tableUser: '7', tableLabels: '{}' },
		classList: { add() {} }, addEventListener() {},
		querySelector(selector) { return selector === '[data-table-members]' ? members : selector === '[data-table-feedback]' ? feedback : null; },
		querySelectorAll() { return []; }
	};
	let tick;
	let shared = true;
	const requests = [];
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL,
		document: { querySelector() { return table; }, createElement: element, createDocumentFragment: element, hidden: false },
		window: { location: { href: 'https://example.test/game', hash: '' }, setInterval(callback) { tick = callback; return 1; }, clearInterval() {} },
		async fetch(url, options) {
			requests.push({ url, options });
			const portrait = ( url.searchParams.get('rest_route') || url.pathname ).endsWith('/portrait');
			return { ok: true, async json() { return portrait ? { image: 'data:image/png;base64,test' } : {
				members: [{ id: 7, name: shared ? 'Hero' : 'Player', status: 'unreported', role: 'player',
					portrait_key: shared ? 'image-key' : '', portrait_style: 'object-fit:contain;' }],
				turn: { user_id: 0, available: true }
			}; } };
		}
	});
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(feedback.textContent, '');
	assert.equal(requests.length, 2);
	const imageRequest = requests[1];
	assert.equal(imageRequest.url.searchParams.get('scope_epoch'), 'epoch');
	assert.equal(imageRequest.options.headers['X-WP-Nonce'], 'nonce');
	assert.equal(imageRequest.url.searchParams.get('key'), 'image-key');
	assert.equal(imageRequest.url.searchParams.get('rest_route') || imageRequest.url.pathname, '/ps-pen-paper/v1/campaigns/5/participants/7/portrait');
	assert.equal(members.children[0].children[0].children[0].children[0].src, 'data:image/png;base64,test');
	tick();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests.length, 3, 'Unchanged portraits should reuse the protected image cache.');
	shared = false;
	tick();
	await new Promise(resolve => setImmediate(resolve));
	const portrait = members.children[0].children[0].children[0];
	assert.equal(portrait.textContent, 'P');
	assert.equal(portrait.children.length, 0, 'Revoked portrait remained visible after polling.');
}

async function checkConditions() {
	function element() {
		return { children: [], append(...children) { this.children.push(...children); },
			replaceChildren(...children) { this.children = children; } };
	}
	const conditions = element();
	const feedback = { textContent: '' };
	const table = {
		dataset: { tableEndpoint: 'https://example.test/table', tableUser: '7',
			tableLabels: JSON.stringify({ conditions: 'Folgen', condition_local: 'Lokal', condition_block_actions: 'Gesperrt' }) },
		classList: { add() {} }, addEventListener() {},
		querySelector(selector) { return selector === '[data-table-conditions]' ? conditions : selector === '[data-table-feedback]' ? feedback : null; },
		querySelectorAll() { return []; }
	};
	let tick;
	let ownConditions = [];
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL,
		document: { querySelector() { return table; }, createElement: element, createDocumentFragment: element, hidden: false },
		window: { location: { href: 'https://example.test/game' }, setInterval(callback) { tick = callback; return 1; }, clearInterval() {} },
		async fetch() { return { ok: true, async json() { return { members: [], turn: {}, own_conditions: ownConditions }; } }; }
	});
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(conditions.children[0].children.length, 0);
	ownConditions = [{ label: '<b>Gefangen</b>', scope: 'local', also_local: false, block_actions: true, block_join: false }];
	tick();
	await new Promise(resolve => setImmediate(resolve));
	const container = conditions.children[0].children[0];
	const item = container.children[1].children[0];
	assert.equal(item.children[0].textContent, '<b>Gefangen</b>');
	assert.equal(item.children[1].textContent, ' · Lokal · Gesperrt');
	tick();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(conditions.children[0].children[0], container, 'Unchanged consequences should not be re-rendered.');
	ownConditions = [];
	tick();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(conditions.children[0].children.length, 0, 'Removed consequences remained visible.');
	ownConditions = [{ label: 'Gefangen', scope: 'local', block_actions: true }];
	tick();
	await new Promise(resolve => setImmediate(resolve));
	ownConditions = null;
	tick();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(conditions.children[0].children.length, 0, 'Consequences remained visible after losing the participant.');
	assert.equal(feedback.textContent, '');
}

async function checkActionItems() {
	function element() {
		return { children: [], events: {}, attributes: {}, value: '', textContent: '',
			append(...children) { this.children.push(...children); },
			replaceChildren(...children) { this.children = children; },
			setAttribute(name, value) { this.attributes[name] = value; },
			addEventListener(type, handler) { this.events[type] = handler; }, focus() {}, reportValidity() { return true; } };
	}
	const empty = { value: '', textContent: 'Keiner', cloneNode() { return { ...this }; } };
	const select = { value: '', options: [empty], events: {}, focused: false,
		replaceChildren(...options) { this.options = options; }, append(option) { this.options.push(option); },
		addEventListener(type, handler) { this.events[type] = handler; }, focus() { this.focused = true; } };
	const actionFeedback = { textContent: '' };
	const feedback = { textContent: '' };
	const picker = element(), search = element(), drop = element(), selected = element(), issue = element(), variant = element(), variantLabel = element();
	const mapTargets = element();
	mapTargets.querySelectorAll = function () { return this.children; };
	const description = { value: 'Ich greife an.' }, target = element(), submit = { disabled: false };
	target.value = '0';
	const fields = { '[name="item"]': select, '[data-action-choices]': picker, '[data-action-search]': search,
		'[data-action-drop]': drop, '[data-action-selected]': selected, '[data-action-issue]': issue, '[data-action-variant-label]': variantLabel,
		'[data-action-map-targets]': mapTargets, '[name="variant"]': variant, '[name="description"]': description, '[name="target"]': target, 'button[type="submit"]': submit };
	const form = { events: {}, querySelector(selector) { return fields[selector] || null; },
		reset() { variant.value = ''; select.value = ''; search.value = ''; },
		addEventListener(type, handler) { this.events[type] = handler; } };
	const actionPanel = { querySelector(selector) { return selector === '[data-action-form]' ? form :
		selector === '[data-action-feedback]' ? actionFeedback : null; }, addEventListener() {} };
	const table = {
		dataset: { tableEndpoint: 'https://example.test/table', tableUser: '7',
			tableLabels: JSON.stringify({ action_item_missing: 'Gegenstand fehlt', action_item_choose: 'Bitte auswählen', action_target_missing: 'Ziel fehlt',
				action_free: 'Freier Versuch', action_rule_missing: 'Aktion fehlt', action_variant_choose: 'Variante wählen',
				action_rule_empty: 'Keine Aktionen', action_sent: 'Gesendet' }) },
		classList: { add() {} }, events: {}, addEventListener(type, handler) { this.events[type] = handler; },
		querySelector(selector) { return selector === '[data-table-actions]' ? actionPanel :
			selector === '[data-table-feedback]' ? feedback : null; },
		querySelectorAll() { return []; }
	};
	let tick, requests = 0, submitted;
	let items = [{ id: 'one', name: '<Trank>' }];
	let choices = [{ id: 'rule-1', name: 'Zauber', variants: ['Feuer', 'Eis'] }];
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL, Uint8Array, document: { querySelector() { return table; }, createElement: element, hidden: false },
		window: { location: { href: 'https://example.test/game' }, crypto: { getRandomValues(bytes) { return bytes; } },
			setInterval(callback) { tick = callback; return 1; }, clearInterval() {} },
		async fetch(url, options) {
			requests++;
			if (options.method === 'POST') {
				assert.equal(submit.disabled, true, 'The submit button must be disabled while sending.');
				submitted = JSON.parse(options.body);
			}
			return { ok: true, async json() { return { members: [], turn: {}, own_action_items: items, own_action_choices: choices }; } };
		}
	});
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(select.options[1].textContent, '<Trank>');
	select.value = 'one';
	const options = select.options;
	tick(); await new Promise(resolve => setImmediate(resolve));
	assert.equal(select.options, options, 'Unchanged inventory must not interrupt the selection.');
	items = [{ id: 'one', name: 'Trank' }, { id: 'two', name: 'Schlüssel' }];
	tick(); await new Promise(resolve => setImmediate(resolve));
	assert.equal(select.value, 'one', 'A still available item must remain selected.');
	assert.equal(select.options[2].textContent, 'Schlüssel');
	items = [{ id: 'two', name: 'Schlüssel' }];
	tick(); await new Promise(resolve => setImmediate(resolve));
	assert.equal(select.value, '__missing_item__');
	assert.equal(actionFeedback.textContent, 'Gegenstand fehlt');
	const requestCount = requests;
	await form.events.submit({ preventDefault() {} });
	assert.equal(submit.disabled, false, 'The submit button must be restored after sending.');
	assert.equal(requests, requestCount, 'An action must not be sent after losing its selected item.');
	assert.equal(select.focused, true);
	items = [{ id: 'one', name: 'Trank' }, { id: 'two', name: 'Schlüssel' }];
	tick(); await new Promise(resolve => setImmediate(resolve));
	assert.equal(select.value, '__missing_item__', 'The item choice must remain explicit after another update.');
	select.value = ''; select.events.change();
	assert.equal(actionFeedback.textContent, '');
	assert.equal(picker.children[1].textContent, 'Zauber');
	picker.children[1].events.click();
	assert.equal(selected.textContent, 'Zauber');
	assert.equal(variantLabel.hidden, false);
	variant.value = 'Feuer';
	await form.events.submit({ preventDefault() {} });
	assert.equal(submitted.rule_id, 'rule-1');
	assert.equal(submitted.variant, 'Feuer');
	assert.equal(Object.hasOwn(submitted, 'action'), false, 'The browser must not invent physics identifiers or tags.');
	picker.children[1].events.dragstart({ dataTransfer: { setData(type, value) { this.type = type; this.value = value; } } });
	drop.events.drop({ preventDefault() {}, dataTransfer: { getData() { return 'rule-1'; } } });
	assert.equal(selected.textContent, 'Zauber', 'Dragging a rule must select it.');
	variant.value = 'Eis';
	choices = [{ id: 'rule-1', name: 'Zauber', variants: ['Feuer', 'Eis'], issue: 'Bitte wende dich an die Spielleitung.' }];
	tick(); await new Promise(resolve => setImmediate(resolve));
	assert.equal(variant.value, 'Eis', 'Refreshing a rule must preserve an available variant.');
	assert.equal(issue.hidden, false);
	assert.equal(issue.textContent, 'Bitte wende dich an die Spielleitung.');
	const blocked = requests;
	await form.events.submit({ preventDefault() {} });
	assert.equal(requests, blocked, 'An unavailable rule must not be submitted after a refresh.');
	assert.equal(actionFeedback.textContent, issue.textContent);
	choices = [{ id: 'rule-1', name: 'Zauber', variants: ['Feuer', 'Eis'], issue: '' }];
	tick(); await new Promise(resolve => setImmediate(resolve));
	assert.equal(issue.hidden, true, 'A corrected rule must no longer show an issue.');
	assert.equal(actionFeedback.textContent, '', 'A resolved issue must not remain as an error.');
	choices = [{ id: 'rule-1', name: 'Zauber', variants: ['Feuer', 'Eis'], issue: 'Bitte wende dich an die Spielleitung.' }];
	tick(); await new Promise(resolve => setImmediate(resolve));
	picker.children[0].events.click();
	assert.equal(issue.hidden, true, 'The reason must disappear when a usable action is selected.');
	picker.children[1].events.click();
	choices = [];
	tick(); await new Promise(resolve => setImmediate(resolve));
	assert.equal(selected.textContent, 'Aktion fehlt');
	const before = requests;
	await form.events.submit({ preventDefault() {} });
	assert.equal(requests, before, 'A removed rule must not silently become a free action.');
	table.events['pspp:map-targets']({ detail: [{ id: 42, name: 'Wache' }] });
	table.events['pspp:map-target']({ detail: { id: 42 } });
	assert.equal(target.value, '42', 'Selecting a visible NPC on the map must choose it as the action target.');
	table.events['pspp:map-targets']({ detail: [] });
	assert.equal(target.value, '__missing_target__', 'A hidden or removed target must not become an untargeted action.');
	assert.equal(actionFeedback.textContent, 'Ziel fehlt');
	const beforeMissingTarget = requests;
	await form.events.submit({ preventDefault() {} });
	assert.equal(requests, beforeMissingTarget, 'An action with a missing map target must not be sent.');
	target.value = '0'; target.events.change();
	assert.equal(actionFeedback.textContent, '');
}

async function checkLiveJournal() {
	const listeners = {};
	const feedback = { textContent: '' };
	const scroller = { scrollHeight: 1000, clientHeight: 200, scrollTop: 100,
		getBoundingClientRect() { return { top: 0, bottom: 200 }; } };
	let opened = false;
	let html = '';
	let head = 8;
	const journal = {
		dataset: { journalPage: '1', journalPageId: '4', journalHead: '7' },
		querySelector() { return opened ? {} : null; },
		querySelectorAll() { return [{ dataset: { journalEventId: '7' },
			getBoundingClientRect() { return { top: html ? 90 : 50, bottom: html ? 110 : 70 }; } }]; },
		contains() { return false; },
		closest() { return scroller; },
		set innerHTML(value) { html = value; }
	};
	const table = {
		dataset: { tableEndpoint: 'https://example.test/table', tableLabels: '{}', tableUser: '7' },
		classList: { add() {} },
		querySelector(selector) { return selector === '[data-journal-head]' ? journal :
			selector === '[data-table-feedback]' ? feedback : null; },
		querySelectorAll() { return []; },
		addEventListener(name, callback) { listeners[name] = callback; }
	};
	const requests = [];
	let tick;
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL,
		document: { querySelector() { return table; }, hidden: false },
		window: { location: { href: 'https://example.test/game' }, setInterval(callback) { tick = callback; return 1; }, clearInterval() {} },
		async fetch(url) {
			requests.push(url);
			return { ok: true, async json() { return { members: [], turn: {}, journal_head: head,
				...(url.searchParams.has('journal_head') ? { journal_html: '<p>new</p>' } : {}) }; } };
		}
	});
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests[0].searchParams.get('journal_head'), '7');
	assert.equal(requests[0].searchParams.get('journal_page_id'), '4');
	assert.equal(journal.dataset.journalHead, '8');
	assert.equal(scroller.scrollTop, 140, 'Refreshing must preserve the visible event position.');
	opened = true; head = 9;
	tick(); await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests[1].searchParams.has('journal_head'), false, 'Open event details must not be replaced.');
	assert.equal(journal.dataset.journalHead, '8');
	opened = false;
	tick(); await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests[2].searchParams.get('journal_head'), '8');
	assert.equal(journal.dataset.journalHead, '9');
	journal.dataset.journalPage = '2';
	tick(); await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests[3].searchParams.has('journal_head'), false, 'Older journal pages must not be replaced.');
}

async function checkAdventurePortraitRevocation() {
	const feedback = { textContent: '' };
	const image = {
		dataset: { adventurePortraitOwner: '7', adventurePortraitKey: 'shared' }, hidden: false, src: 'data:image/png;base64,AAAA',
		removeAttribute(name) { if (name === 'src') delete this.src; }
	};
	const otherImage = {
		dataset: { adventurePortraitOwner: '8', adventurePortraitKey: 'other' }, hidden: false, src: 'data:image/png;base64,BBBB',
		removeAttribute(name) { if (name === 'src') delete this.src; }
	};
	const table = {
		dataset: { tableEndpoint: 'https://example.test/table', tableLabels: '{}', tableUser: '7' },
		classList: { add() {} },
		querySelector(selector) { return selector === '[data-table-feedback]' ? feedback : null; },
		querySelectorAll(selector) { return selector === '[data-adventure-portrait-owner]' ? [image, otherImage] : []; },
		addEventListener() {}
	};
	let tick;
	let members = [{ id: 7, portrait_key: 'shared' }, { id: 8, portrait_key: 'other' }];
	runTableContext(fs.readFileSync(require.resolve('../assets/table.js'), 'utf8'), {
		URL, document: { querySelector() { return table; }, hidden: false },
		window: { location: { href: 'https://example.test/game' }, setInterval(callback) { tick = callback; return 1; }, clearInterval() {} },
		async fetch() { return { ok: true, async json() { return { members, turn: {} }; } }; }
	});
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(image.hidden, false, 'An unchanged shared portrait must remain visible.');
	members = [{ id: 7, portrait_key: 'replacement' }, { id: 8, portrait_key: 'other' }];
	tick();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(image.hidden, true, 'A revoked portrait must disappear on the next table refresh.');
	assert.equal(image.src, undefined, 'A revoked portrait must lose its image source.');
	assert.equal(image.dataset.adventurePortraitRevoked, 'true');
	assert.equal(otherImage.hidden, false, 'Another participant’s shared portrait must remain visible.');
}

(async function () {
	await check('11111111-1111-4111-8111-111111111111');
	await check('');
	await checkQueuedRefresh();
	await checkReadTimeout();
	await checkVisibilityPolling();
	await checkAdventurePortraitRevocation();
	await checkGroupLink();
	await checkSheetNavigation();
	await checkSessionNavigation();
	await checkPortrait('https://example.test/?rest_route=/ps-pen-paper/v1/campaigns/5/table');
	await checkPortrait('https://example.test/ps-pen-paper/v1/campaigns/5/table');
	await checkConditions();
	await checkActionItems();
	await checkLiveJournal();
	console.log('Table requests retain REST query parameters and epoch; replaced contexts stop polling and edits.');
}()).catch(error => { console.error(error); process.exitCode = 1; });
