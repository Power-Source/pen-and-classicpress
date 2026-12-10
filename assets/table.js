(function () {
	'use strict';

	const table = document.querySelector('.pspp-table');
	if (!table) return;
	const labels = JSON.parse(table.dataset.tableLabels);
	const panels = Array.from(table.querySelectorAll('[data-table-panel]'));
	const tabs = table.querySelectorAll('[data-table-view]');
	const feedback = table.querySelector('[data-table-feedback]');
	const controls = table.querySelector('[data-presence-controls]');
	const activeControls = table.querySelector('[data-presence-active]');
	const join = table.querySelector('[data-presence="join"]');
	const turnForm = table.querySelector('[data-turn-form]');
	const endpoint = table.dataset.tableEndpoint;
	const epoch = table.dataset.tableEpoch || '';
	const userId = Number(table.dataset.tableUser);
	const dock = table.querySelector('[data-table-chat]');
	const desktopLayout = typeof window.matchMedia === 'function' ? window.matchMedia('(min-width: 1050px)') : null;
	let sharing = false;
	let busy = false;
	let refreshPending = false;
	let turnRevision = 0;
	let turnDirty = false;
	let stopped = false;
	let initialized = false;
	let timer;
	let conditionSnapshot;
	let drawerOpener;
	let previousPlaying;
	let currentView;
	let clearChatUnread = function () {};
	const portraits = new Map();
	const drawerViews = ['sheet', 'dice', 'log', 'rules', 'handouts'];

	function renderPortrait(portrait, member) {
		if (!member.portrait_key) return;
		if (!portraits.has(member.portrait_key)) {
			const url = new URL(endpoint, window.location.href);
			if (url.searchParams.has('rest_route')) url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/table\/?$/, '/participants/' + member.id + '/portrait'));
			else url.pathname = url.pathname.replace(/\/table\/?$/, '/participants/' + member.id + '/portrait');
			url.searchParams.set('scope_epoch', epoch);
			url.searchParams.set('key', member.portrait_key);
			portraits.set(member.portrait_key, fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-WP-Nonce': table.dataset.tableNonce } }).then(async function (response) {
				const data = await response.json();
				if (!response.ok) throw new Error(data.message || labels.error);
				return data.image;
			}));
		}
		portraits.get(member.portrait_key).then(function (source) {
			if (stopped || !portrait.isConnected) return;
			const image = document.createElement('img');
			image.src = source;
			image.alt = '';
			image.style.cssText = member.portrait_style;
			portrait.replaceChildren(image);
		}).catch(function (error) {
			portraits.delete(member.portrait_key);
			if (!portrait.isConnected) return;
			const message = document.createElement('small');
			message.setAttribute('role', 'alert');
			message.textContent = error.message || labels.error;
			portrait.append(message);
		});
	}

	table.classList.add('pspp-table-ready');
	for (let node = table; node.parentElement; node = node.parentElement) {
		Array.from(node.parentElement.children).forEach(function (sibling) {
			if (sibling !== node && sibling.id !== 'wpadminbar') sibling.setAttribute('inert', '');
		});
		if (node.parentElement === document.body) break;
	}
	function chatOnScreen() {
		return dock && dock.open && !(desktopLayout && desktopLayout.matches &&
			table.classList.contains('pspp-session-collapsed') && !table.classList.contains('pspp-chat-floating'));
	}
	function showView(view, reveal) {
		if (view !== 'chat' && !panels.some(function (panel) { return panel.dataset.tablePanel === view; })) view = 'play';
		const firstView = currentView === undefined;
		currentView = view;
		if (reveal && desktopLayout && desktopLayout.matches) {
			const column = view === 'group' ? 'group' : ['chat', 'dice', 'log', 'rules', 'handouts'].includes(view) ? 'session' : '';
			const button = column && table.querySelector('[data-table-column-toggle="' + column + '"]');
			if (button) {
				table.classList.remove('pspp-' + column + '-collapsed');
				button.setAttribute('aria-expanded', 'true');
			}
		}
		const stage = view === 'group' || view === 'chat' ? 'play' : view;
		table.classList.toggle('pspp-table-group-open', view === 'group');
		const drawer = drawerViews.includes(view);
		const playing = ['play', 'adventures', 'group', 'chat'].includes(view) || drawer;
		table.classList.toggle('pspp-table-playing', playing);
		table.classList.toggle('pspp-table-drawer-open', drawer);
		panels.forEach(function (panel) {
			const name = panel.dataset.tablePanel;
			panel.hidden = name !== stage && !(name === 'group' && playing) && !(name === 'play' && drawer);
		});
		const groupControls = table.querySelector('[data-group-controls]');
		if (groupControls) groupControls.open = view === 'group';
		const management = table.querySelector('[data-table-management]');
		if (management && !playing) management.open = true;
		else if (management && previousPlaying === false) management.open = false;
		previousPlaying = playing;
		if (dock) {
			if (desktopLayout && desktopLayout.matches && table.classList.contains('pspp-chat-floating')) {
				if (view === 'chat' || firstView) dock.open = true;
			} else {
				dock.open = view === 'chat' || !!(desktopLayout && desktopLayout.matches && !['dice', 'log', 'rules', 'handouts'].includes(view));
			}
			if (chatOnScreen()) clearChatUnread();
		}
		tabs.forEach(function (tab) {
			if (tab.dataset.tableView === view) tab.setAttribute('aria-current', 'page');
			else tab.removeAttribute('aria-current');
		});
	}

	const hashes = { '#pspp-play': 'play', '#pspp-chat': 'chat', '#pspp-sheet': 'sheet', '#pspp-group': 'group', '#pspp-group-adventures': 'play', '#pspp-dice': 'dice', '#pspp-log': 'log', '#pspp-rulebook': 'rules', '#pspp-settings': 'settings', '#pspp-story': 'story', '#pspp-folio': 'folio', '#pspp-handouts': 'handouts', '#pspp-equipment': 'equipment' };
	function followHash() {
		const target = document.getElementById(window.location.hash.slice(1));
		const panel = target && table.contains(target) ? target.closest('[data-table-panel]') : null;
		showView(hashes[window.location.hash] || (panel ? panel.dataset.tablePanel : table.dataset.tableInitialView || 'play'), true);
		if (panel && target !== panel) target.scrollIntoView({ block: 'start' });
	}
	if (panels.length) {
		followHash();
		window.addEventListener('hashchange', followHash);
		if (desktopLayout && desktopLayout.addEventListener) desktopLayout.addEventListener('change', function () { showView(currentView); });
		table.addEventListener('click', function (event) {
			const link = event.target.closest('a[href^="#pspp-"]');
			if (link && hashes[link.hash]) {
				const view = hashes[link.hash];
				if (drawerViews.includes(view) && !link.closest('.pspp-table-drawer')) drawerOpener = link;
				showView(view, true);
				if (drawerViews.includes(view)) {
					const panel = panels.find(function (item) { return item.dataset.tablePanel === view; });
					const close = panel && panel.querySelector('[data-table-drawer-close]');
					if (close) close.focus({preventScroll:true});
				} else if (link.hasAttribute('data-table-drawer-close') && drawerOpener) {
					drawerOpener.focus({preventScroll:true});
				}
				if (link.hasAttribute('data-group-toggle')) table.querySelector('[data-group-controls]').open = true;
			}
		});
		table.addEventListener('keydown', function (event) {
			if (event.key !== 'Escape' || !table.classList.contains('pspp-table-drawer-open')) return;
			event.preventDefault();
			showView('play');
			window.location.hash = '#pspp-play';
			if (drawerOpener) drawerOpener.focus({preventScroll:true});
		});
	}

	table.querySelectorAll('[data-table-column-toggle]').forEach(function (button) {
		button.addEventListener('click', function () {
			const name = button.dataset.tableColumnToggle;
			const collapsed = table.classList.toggle('pspp-' + name + '-collapsed');
			button.setAttribute('aria-expanded', String(!collapsed));
			if (name === 'session' && !collapsed && dock && dock.open) clearChatUnread();
		});
	});

	const chatPlacement = table.querySelector('[data-chat-placement]');
	if (chatPlacement && dock) {
		chatPlacement.addEventListener('click', function () {
			const floating = table.classList.toggle('pspp-chat-floating');
			chatPlacement.setAttribute('aria-pressed', String(floating));
			chatPlacement.textContent = floating ? chatPlacement.dataset.inlineLabel : chatPlacement.dataset.floatingLabel;
			if (floating) dock.open = true;
			else showView(currentView);
			if (chatOnScreen()) clearChatUnread();
		});
	}

	table.querySelectorAll('[data-table-resize]').forEach(function (separator) {
		const name = separator.dataset.tableResize;
		const minimum = name === 'group' ? 180 : 260;
		const maximum = name === 'group' ? 500 : 600;
		const fallback = name === 'group' ? 240 : 360;
		function width(name, defaultWidth) {
			return parseFloat(window.getComputedStyle(table).getPropertyValue('--pspp-' + name + '-width')) || defaultWidth;
		}
		function resize(value) {
			const workspace = table.querySelector('.pspp-table-desktop');
			const other = name === 'group' ? width('session', 360) : width('group', 240);
			const limit = Math.max(minimum, Math.min(maximum, workspace.clientWidth - other - 260));
			const next = Math.max(minimum, Math.min(limit, Math.round(value)));
			table.style.setProperty('--pspp-' + name + '-width', next + 'px');
			separator.setAttribute('aria-valuemax', String(limit));
			separator.setAttribute('aria-valuenow', String(next));
		}
		separator.addEventListener('pointerdown', function (event) {
			if (event.button !== 0) return;
			separator.setPointerCapture(event.pointerId);
			event.preventDefault();
		});
		separator.addEventListener('pointermove', function (event) {
			if (!separator.hasPointerCapture(event.pointerId)) return;
			const bounds = table.querySelector('.pspp-table-desktop').getBoundingClientRect();
			resize(name === 'group' ? event.clientX - bounds.left : bounds.right - event.clientX);
		});
		separator.addEventListener('keydown', function (event) {
			if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
			event.preventDefault();
			const direction = event.key === 'ArrowRight' ? 1 : -1;
			resize(width(name, fallback) + direction * (name === 'group' ? 20 : -20));
		});
	});

	function render(state) {
		const conditions = table.querySelector('[data-table-conditions]');
		if (conditions && (Array.isArray(state.own_conditions) || state.own_conditions === null) && JSON.stringify(state.own_conditions) !== conditionSnapshot) {
			conditionSnapshot = JSON.stringify(state.own_conditions);
			const content = document.createDocumentFragment();
			if (state.own_conditions && state.own_conditions.length) {
				const container = document.createElement('div');
				container.className = 'pspp-character-conditions';
				const title = document.createElement('h4');
				title.textContent = labels.conditions;
				const list = document.createElement('ul');
				state.own_conditions.forEach(function (condition) {
					const item = document.createElement('li');
					const name = document.createElement('strong');
					name.textContent = condition.label;
					const details = document.createElement('span');
					const parts = [labels['condition_' + condition.scope]];
					if (condition.also_local) parts.push(labels.condition_also_local);
					if (condition.block_actions) parts.push(labels.condition_block_actions);
					if (condition.block_join) parts.push(labels.condition_block_join);
					details.textContent = ' · ' + parts.join(' · ');
					item.append(name, details);
					list.append(item);
				});
				container.append(title, list);
				content.append(container);
			}
			conditions.replaceChildren(content);
		}
		const messages = table.querySelector('[data-physics-messages]');
		if (messages && state.physics_messages) {
			const current = Array.from(messages.children).map(function (item) { return Number(item.dataset.physicsMessageId); });
			const next = state.physics_messages.map(function (message) { return message.id; });
			if (current.length !== next.length || current.some(function (id, index) { return id !== next[index]; })) {
				const fragment = document.createDocumentFragment();
				state.physics_messages.forEach(function (message) {
					const item = document.createElement('li');
					item.dataset.physicsMessageId = message.id;
					item.textContent = message.text;
					item.style.whiteSpace = 'pre-line';
					fragment.append(item);
				});
				messages.replaceChildren(fragment);
			}
		}
		const list = table.querySelector('[data-table-members]');
		if (list) {
			const fragment = document.createDocumentFragment();
			state.members.forEach(function (member) {
				const item = document.createElement('li');
				item.dataset.memberId = member.id;
				item.dataset.memberStatus = member.status;
				item.classList.toggle('is-turn', member.id === state.turn.user_id && state.turn.available);
				const portrait = document.createElement('span');
				portrait.className = 'pspp-portrait';
				portrait.setAttribute('aria-hidden', 'true');
				portrait.textContent = Array.from(member.name)[0] || '';
				renderPortrait(portrait, member);
				const info = document.createElement('div');
				const name = document.createElement('strong');
				name.textContent = member.name;
				const role = document.createElement('small');
				role.textContent = labels[member.role];
				const status = document.createElement('span');
				status.textContent = labels[member.status] + (member.note ? ' · ' + member.note : '');
				info.append(name, role, status);
				item.append(portrait, info);
				fragment.append(item);
			});
			list.replaceChildren(fragment);
		}
		table.querySelectorAll('[data-table-turn]').forEach(function (banner) {
			banner.textContent = !state.turn.available ? labels.unavailable : (state.turn.user_id ? labels.turn + ' ' : '') + state.turn.name;
		});
		if (turnForm && !turnDirty) {
			const select = turnForm.querySelector('select');
			select.querySelectorAll('option:not([value="0"])').forEach(function (option) { option.remove(); });
			state.members.forEach(function (member) {
				const option = document.createElement('option');
				option.value = member.id;
				option.textContent = member.name;
				select.append(option);
			});
			select.value = state.turn.available ? String(state.turn.user_id) : '0';
			turnRevision = state.turn.revision;
		}
		if (activeControls) activeControls.hidden = !sharing;
		if (join) join.hidden = sharing;
		const self = state.members.find(function (member) { return member.id === userId; });
		if (controls) controls.hidden = !self;
		const rolls = table.querySelector('[data-chat-rolls]');
		if (rolls && state.chat_rolls) {
			const current = new Map(Array.from(rolls.children).map(function (item) { return [Number(item.dataset.rollId), item]; }));
			const ids = new Set(state.chat_rolls.map(function (roll) { return roll.id; }));
			Array.from(rolls.children).forEach(function (item) { if (!ids.has(Number(item.dataset.rollId))) item.remove(); });
			state.chat_rolls.forEach(function (roll) {
				if (current.has(roll.id)) return;
				const item = document.createElement('li');
				item.dataset.rollId = roll.id;
				item.textContent = roll.text;
				rolls.append(item);
			});
		}
	}

	async function request(input) {
		const url = new URL(endpoint, window.location.href);
		url.searchParams.set('scope_epoch', epoch);
		url.searchParams.set('player_view', table.dataset.tablePlayerView || '0');
		const response = await fetch(url, {
			method: input ? 'POST' : 'GET',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { 'X-WP-Nonce': table.dataset.tableNonce, 'Content-Type': 'application/json' },
			body: input ? JSON.stringify(input) : undefined
		});
		const data = await response.json();
		if (!response.ok) {
			if (data.code === 'presence_inactive') {
				sharing = false;
				if (activeControls) activeControls.hidden = true;
				if (join) join.hidden = false;
			}
			if (response.status === 401 || response.status === 403 || data.code === 'scope_changed') {
				stopped = true;
				window.clearInterval(timer);
				table.querySelectorAll('[data-presence], [data-turn-form] button').forEach(function (button) { button.disabled = true; });
			}
			throw new Error(data.message || labels.error);
		}
		return data;
	}

	async function update(input) {
		if (busy || stopped) return;
		busy = true;
		table.querySelectorAll('[data-presence], [data-turn-form] button').forEach(function (button) { button.disabled = true; });
		try {
			const state = await request(input);
			if (!initialized) {
				const self = state.members.find(function (member) { return member.id === userId; });
				sharing = !!self && ['online', 'afk'].includes(self.status);
				initialized = true;
			}
			if (input && ['join', 'afk', 'back'].includes(input.operation)) sharing = true;
			if (input && input.operation === 'leave') sharing = false;
			if (input && input.operation === 'turn') turnDirty = false;
			render(state);
			feedback.textContent = input && input.operation !== 'heartbeat' ? (sharing ? labels.sharing : (input.operation === 'leave' ? labels.stopped : '')) : '';
		} catch (error) {
			feedback.textContent = error.message || labels.error;
		} finally {
			busy = false;
			if (!stopped) table.querySelectorAll('[data-presence], [data-turn-form] button').forEach(function (button) { button.disabled = false; });
			if (refreshPending && !stopped) {
				refreshPending = false;
				update();
			}
		}
	}

	if (controls) {
		controls.addEventListener('click', function (event) {
			const button = event.target.closest('[data-presence]');
			if (!button) return;
			const operation = button.dataset.presence;
			update({ operation: operation, note: table.querySelector('#pspp-away-note').value });
		});
	}
	if (turnForm) {
		turnForm.hidden = false;
		turnForm.addEventListener('change', function () { turnDirty = true; });
		turnForm.addEventListener('submit', function (event) {
			event.preventDefault();
			update({ operation: 'turn', user_id: Number(turnForm.querySelector('select').value), revision: turnRevision });
		});
	}

	if (dock) {
		const badge = dock.querySelector('[data-chat-unread]');
		const sessionBadge = table.querySelector('[data-session-unread]');
		const known = new Set();
		let unread = 0;
		function updateBadge() {
			[badge, sessionBadge].forEach(function (item) {
				if (!item) return;
				item.hidden = !unread;
				item.textContent = labels.new + ': ' + unread;
			});
		}
		clearChatUnread = function () {
			unread = 0;
			updateBadge();
		};
		new MutationObserver(function () {
			const ids = Array.from(dock.querySelectorAll('.psource-chat-row[id]')).map(function (row) { return row.id; });
			if (!ids.length) return;
			ids.forEach(function (id) {
				if (!known.has(id)) unread += 1;
				known.add(id);
			});
			if (chatOnScreen()) unread = 0;
			updateBadge();
		}).observe(dock.querySelector('.pspp-chat-body'), { childList: true, subtree: true });
		dock.addEventListener('toggle', function () {
			if (chatOnScreen()) clearChatUnread();
		});
		dock.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && dock.open && !(desktopLayout && desktopLayout.matches && !table.classList.contains('pspp-chat-floating'))) {
				dock.open = false;
				dock.querySelector('summary').focus();
			}
		});
	}

	table.addEventListener('pspp:table-refresh', function () {
		if (busy) refreshPending = true;
		else update();
	});
	timer = window.setInterval(function () {
		if (!document.hidden) update(sharing ? { operation: 'heartbeat' } : undefined);
	}, 30000);
	update();
}());
