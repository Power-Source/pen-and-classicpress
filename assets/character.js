(function () {
	'use strict';

	function updateStats(sheet, html) {
		const stats = sheet.querySelector('[data-character-panel="stats"]');
		stats.innerHTML = html;
		const overview = sheet.querySelector('[data-character-live-overview-stats]');
		if (!overview) return;
		const active = stats.querySelector('.pspp-sheet');
		if (!active) throw new Error('Missing active character snapshot');
		overview.innerHTML = active.innerHTML;
	}

	document.querySelectorAll('[data-image-view]').forEach(function (fields) {
		const image = fields.querySelector('[data-image-view-preview]');
		if (!image) return;
		function update() {
			const x = fields.querySelector('[name="image_view[x]"]');
			const y = fields.querySelector('[name="image_view[y]"]');
			const fit = fields.querySelector('[name="image_view[fit]"]');
			if (!x.checkValidity() || !y.checkValidity()) return;
			image.style.objectPosition = x.value + '% ' + y.value + '%';
			image.style.objectFit = fit.value;
		}
		fields.addEventListener('input', update);
		fields.addEventListener('change', update);
	});

	document.querySelectorAll('[data-character-allocation]').forEach(function (counter) {
		const inputs = Array.from(counter.closest('form').querySelectorAll('[data-character-allocation-field] input'));
		const budget = Number(counter.dataset.pointBudget);
		function update() {
			const spent = inputs.reduce(function (total, input) { return total + Number(input.value); }, 0);
			inputs.forEach(function (input) { input.setCustomValidity(Number.isFinite(spent) && spent > budget ? counter.dataset.pointError : ''); });
			if (!Number.isFinite(spent)) return;
			counter.textContent = counter.dataset.pointMessage.replace('%1$d', budget).replace('%2$d', budget - spent);
		}
		inputs.forEach(function (input) { input.addEventListener('input', update); });
		update();
	});

	document.querySelectorAll('[data-character-tabs]').forEach(function (sheet) {
		const navigation = sheet.querySelector('.pspp-character-tab-nav');
		const tabs = Array.from(navigation.querySelectorAll('[data-character-tab]'));
		const panels = Array.from(sheet.querySelectorAll('[data-character-panel]'));
		navigation.setAttribute('role', 'tablist');
		tabs.forEach(function (tab) {
			tab.setAttribute('role', 'tab');
			tab.setAttribute('aria-controls', tab.hash.slice(1));
		});
		panels.forEach(function (panel) {
			panel.setAttribute('role', 'tabpanel');
			const tab = tabs.find(function (candidate) { return candidate.dataset.characterTab === panel.dataset.characterPanel; });
			panel.setAttribute('aria-labelledby', tab.id);
		});
		function select(tab, focus) {
			tabs.forEach(function (candidate) {
				const active = candidate === tab;
				candidate.setAttribute('aria-selected', String(active));
				candidate.tabIndex = active ? 0 : -1;
			});
			panels.forEach(function (panel) { panel.hidden = panel.dataset.characterPanel !== tab.dataset.characterTab; });
			if (focus) tab.focus();
		}
		function followHash() {
			const target = document.getElementById(window.location.hash.slice(1));
			const panel = target && sheet.contains(target) ? target.closest('[data-character-panel]') : null;
			if (panel) select(tabs.find(function (tab) { return tab.dataset.characterTab === panel.dataset.characterPanel; }), false);
			else if (window.location.hash === '#pspp-adventures') select(tabs.find(function (tab) { return tab.dataset.characterTab === 'adventures'; }), false);
		}
		select(tabs[0], false);
		followHash();
		window.addEventListener('hashchange', followHash);
		tabs.forEach(function (tab, index) {
			tab.addEventListener('click', function () { select(tab, false); });
			tab.addEventListener('keydown', function (event) {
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

	document.querySelectorAll('.pspp-table [data-character-save-status], .pspp-table [data-character-context-status]').forEach(function (status) {
		const form = status.closest('form');
		const table = form.closest('.pspp-table');
		const sheet = form.closest('[data-character-tabs]');
		const contextForm = status.hasAttribute('data-character-context-status');
		const endpoint = contextForm ? table.dataset.characterContextEndpoint : table.dataset.characterEndpoint;
		if (!sheet || !endpoint || typeof window.fetch !== 'function') return;
		form.addEventListener('submit', async function (event) {
			event.preventDefault();
			if (form.getAttribute('aria-busy') === 'true') return;
			const fields = new FormData(form);
			const character = { name: fields.get('character[name]'), values: Object.create(null) };
			const overrides = Object.create(null);
			const resources = Object.create(null);
			for (const [key, value] of fields) {
				if (typeof value !== 'string') continue;
				if (contextForm) {
					const override = /^overrides\[([^\[\]]+)\]$/.exec(key);
					const resource = /^context_resources\[([^\[\]]+)\]\[(mode|current|maximum)\]$/.exec(key);
					if (override) overrides[override[1]] = value;
					if (resource) {
						if (!resources[resource[1]]) resources[resource[1]] = Object.create(null);
						resources[resource[1]][resource[2]] = value;
					}
					continue;
				}
				const match = /^character\[values\]\[([^\[\]]+)\](?:\[(current|maximum)\])?$/.exec(key);
				if (!match) continue;
				if (match[2]) {
					if (!character.values[match[1]]) character.values[match[1]] = Object.create(null);
					character.values[match[1]][match[2]] = value;
				} else character.values[match[1]] = value;
			}
			const controls = Array.from(form.elements).map(function (control) { return [control, control.disabled]; });
			controls.forEach(function (entry) { entry[0].disabled = true; });
			form.setAttribute('aria-busy', 'true');
			status.setAttribute('role', 'status');
			status.textContent = '';
			try {
				const payload = {
					scope_epoch: fields.get('pspp_scope_epoch'), player_view: table.dataset.tablePlayerView === '1',
					page_id: Number(fields.get('pspp_frontend_page')), character_id: Number(fields.get('character_id')),
					revision: fields.get('character_revision'), rules_revision: fields.get('character_rules_revision')
				};
				if (contextForm) {
					Object.assign(payload, { base_revision: fields.get('base_revision'), complete: fields.get('context_complete'),
						overrides, note: fields.get('context_note'), resources });
				} else Object.assign(payload, { complete: fields.get('character_complete'), character });
				const response = await fetch(endpoint, {
					method: 'POST', credentials: 'same-origin', cache: 'no-store',
					headers: { 'X-WP-Nonce': table.dataset.tableNonce, 'Content-Type': 'application/json' },
					body: JSON.stringify(payload)
				});
				const data = await response.json();
				if (!response.ok) {
					status.setAttribute('role', 'alert');
					status.textContent = typeof data.message === 'string' ? data.message : status.dataset.networkError;
					return;
				}
				if (typeof data.revision !== 'string' || !data.snapshot || typeof data.snapshot.name !== 'string' ||
					!data.snapshot.values || typeof data.html !== 'string' || typeof data.active_name !== 'string' ||
					typeof data.pending !== 'boolean' || (data.status_html !== null && typeof data.status_html !== 'string') ||
					(data.level !== null && typeof data.level !== 'string') ||
					(contextForm && (!data.context || typeof data.context.note !== 'string' || !data.context.overrides || !data.context.resources)) ||
					typeof data.message !== 'string') throw new Error('Invalid response');
				const setValue = function (name, value) {
					const field = form.elements.namedItem(name);
					if (field && field.type !== 'hidden' && !field.readOnly) {
						field.value = String(value);
						field.dispatchEvent(new Event('input', { bubbles: true }));
					}
				};
				if (contextForm) {
					Object.keys(overrides).forEach(function (id) { setValue('overrides[' + id + ']', data.context.overrides[id] ?? ''); });
					Object.keys(resources).forEach(function (id) {
						const resource = data.context.resources[id] || { mode: 'inherit' };
						['mode', 'current', 'maximum'].forEach(function (key) { setValue('context_resources[' + id + '][' + key + ']', resource[key] ?? ''); });
					});
					setValue('context_note', data.context.note);
					sheet.querySelector('[data-character-context-note]').textContent = data.context.note;
				} else {
					setValue('character[name]', data.snapshot.name);
					Object.entries(data.snapshot.values).forEach(function (entry) {
						const name = 'character[values][' + entry[0] + ']';
						if (entry[1] && typeof entry[1] === 'object') {
							Object.entries(entry[1]).forEach(function (part) { setValue(name + '[' + part[0] + ']', part[1]); });
						} else setValue(name, entry[1]);
					});
				}
				form.elements.namedItem('character_revision').value = data.revision;
				updateStats(sheet, data.html);
				sheet.querySelector('[data-character-live-name]').textContent = data.active_name;
				sheet.querySelector('[data-character-live-pending]').hidden = !data.pending;
				const level = sheet.querySelector('[data-character-live-level]');
				if (level) {
					level.hidden = data.level === null;
					level.querySelector('strong').textContent = data.level || '';
				}
				const tableStatus = table.querySelector('.pspp-table-character-status');
				if (tableStatus && data.status_html !== null) tableStatus.outerHTML = data.status_html;
				form.dispatchEvent(new Event('pspp:form-saved'));
				table.dispatchEvent(new Event('pspp:table-refresh'));
				status.textContent = data.message;
			} catch (error) {
				status.setAttribute('role', 'alert');
				status.textContent = status.dataset.networkError;
			} finally {
				controls.forEach(function (entry) { entry[0].disabled = entry[1]; });
				form.removeAttribute('aria-busy');
			}
		});
	});

	document.querySelectorAll('.pspp-table [data-character-tabs]').forEach(function (sheet) {
		const table = sheet.closest('.pspp-table');
		const status = sheet.querySelector('[data-character-review-status]');
		if (!status || !table.dataset.characterReviewEndpoint || typeof window.fetch !== 'function') return;
		sheet.addEventListener('submit', async function (event) {
			const form = event.target;
			if (!form.matches('form') || !form.querySelector('[name="pspp_operation"][value="review_character"]')) return;
			const submitter = event.submitter;
			if (!submitter || submitter.name !== 'decision' || !['approve', 'reject'].includes(submitter.value)) return;
			event.preventDefault();
			if (form.getAttribute('aria-busy') === 'true') return;
			const fields = new FormData(form);
			const buttons = Array.from(form.querySelectorAll('button')).map(function (button) { return [button, button.disabled]; });
			buttons.forEach(function (entry) { entry[0].disabled = true; });
			form.setAttribute('aria-busy', 'true');
			status.setAttribute('role', 'status');
			status.textContent = '';
			try {
				const response = await fetch(table.dataset.characterReviewEndpoint, {
					method: 'POST', credentials: 'same-origin', cache: 'no-store',
					headers: { 'X-WP-Nonce': table.dataset.tableNonce, 'Content-Type': 'application/json' },
					body: JSON.stringify({
						scope_epoch: fields.get('pspp_scope_epoch'), player_view: table.dataset.tablePlayerView === '1',
						page_id: Number(fields.get('pspp_frontend_page')), character_id: Number(fields.get('character_id')),
						revision: fields.get('character_revision'), decision: submitter.value
					})
				});
				const data = await response.json();
				if (!response.ok) {
					status.setAttribute('role', 'alert');
					status.textContent = typeof data.message === 'string' ? data.message : status.dataset.networkError;
					return;
				}
				if (typeof data.html !== 'string' || typeof data.active_name !== 'string' || typeof data.pending !== 'boolean' ||
					(data.level !== null && typeof data.level !== 'string') ||
					(data.status_html !== null && typeof data.status_html !== 'string') || typeof data.message !== 'string') throw new Error('Invalid response');
				updateStats(sheet, data.html);
				sheet.querySelector('[data-character-live-name]').textContent = data.active_name;
				sheet.querySelector('[data-character-live-pending]').hidden = !data.pending;
				const level = sheet.querySelector('[data-character-live-level]');
				if (level) {
					level.hidden = data.level === null;
					level.querySelector('strong').textContent = data.level || '';
				}
				const tableStatus = table.querySelector('.pspp-table-character-status');
				if (tableStatus && data.status_html !== null) tableStatus.outerHTML = data.status_html;
				form.dispatchEvent(new Event('pspp:form-saved'));
				table.dispatchEvent(new Event('pspp:table-refresh'));
				status.textContent = data.message + ' ' + status.dataset.refreshWarning;
			} catch (error) {
				status.setAttribute('role', 'alert');
				status.textContent = status.dataset.networkError;
			} finally {
				buttons.forEach(function (entry) { entry[0].disabled = entry[1]; });
				form.removeAttribute('aria-busy');
			}
		});
	});

	document.querySelectorAll('.pspp-table [data-character-panel="inventory"]').forEach(function (panel) {
		const sheet = panel.closest('[data-character-tabs]');
		const table = panel.closest('.pspp-table');
		const status = sheet && sheet.querySelector('[data-inventory-status]');
		if (!sheet || !status || !table.dataset.inventoryEndpoint || typeof window.fetch !== 'function') return;
		const dirty = new Set();
		const operations = ['equip_items', 'review_gear', 'grant_item', 'remove_items', 'set_item_outside', 'use_item', 'review_item_use', 'end_item_effect'];
		function markDirty(event) {
			const form = event.target.closest('form');
			if (form && form.closest('[data-character-inventory]')) dirty.add(form);
		}
		sheet.addEventListener('input', markDirty);
		sheet.addEventListener('change', markDirty);
		sheet.addEventListener('submit', async function (event) {
			const form = event.target;
			const inventory = form.closest('[data-character-inventory]');
			const operation = form.querySelector('[name="pspp_operation"]');
			if (!inventory || !operation || !operations.includes(operation.value)) return;
			event.preventDefault();
			if (sheet.hasAttribute('data-inventory-busy')) return;
			if (Array.from(dirty).some(function (other) { return other !== form && sheet.contains(other); })) {
				status.setAttribute('role', 'alert');
				status.textContent = status.dataset.dirtyError;
				return;
			}
			const fields = new FormData(form);
			if (event.submitter && event.submitter.name) fields.append(event.submitter.name, event.submitter.value);
			fields.append('pspp_player_view', table.dataset.tablePlayerView);
			const body = new URLSearchParams(fields);
			// REST authenticates with the header; the form nonce is for the non-AJAX fallback.
			body.delete('_wpnonce');
			const controls = Array.from(inventory.querySelectorAll('input, select, textarea, button')).map(function (control) { return [control, control.disabled]; });
			controls.forEach(function (entry) { entry[0].disabled = true; });
			inventory.setAttribute('aria-busy', 'true');
			sheet.setAttribute('data-inventory-busy', '');
			status.setAttribute('role', 'status');
			status.textContent = '';
			try {
				const response = await fetch(table.dataset.inventoryEndpoint, {
					method: 'POST', credentials: 'same-origin', cache: 'no-store',
					headers: { 'X-WP-Nonce': table.dataset.tableNonce, 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
					body: body
				});
				const data = await response.json();
				if (!response.ok) {
					status.setAttribute('role', 'alert');
					status.textContent = typeof data.message === 'string' ? data.message : status.dataset.networkError;
					return;
				}
				if (typeof data.inventory_html !== 'string' || typeof data.loadout_html !== 'string' ||
					typeof data.html !== 'string' || typeof data.active_name !== 'string' || typeof data.pending !== 'boolean' ||
					(data.level !== null && typeof data.level !== 'string') ||
					(data.status_html !== null && typeof data.status_html !== 'string') || typeof data.message !== 'string') throw new Error('Invalid response');
				const template = document.createElement('template');
				template.innerHTML = data.inventory_html;
				const next = template.content.firstElementChild;
				if (!next || !next.matches('[data-character-inventory]') || next.nextElementSibling) throw new Error('Invalid inventory');
				const currentInventory = panel.querySelector('[data-character-inventory]');
				const loadout = sheet.querySelector('[data-character-live-loadout]');
				if (!currentInventory || !loadout) throw new Error('Missing inventory');
				updateStats(sheet, data.html);
				sheet.querySelector('[data-character-live-name]').textContent = data.active_name;
				sheet.querySelector('[data-character-live-pending]').hidden = !data.pending;
				loadout.innerHTML = data.loadout_html;
				const level = sheet.querySelector('[data-character-live-level]');
				if (level) {
					level.hidden = data.level === null;
					level.querySelector('strong').textContent = data.level || '';
				}
				const tableStatus = table.querySelector('.pspp-table-character-status');
				if (tableStatus && data.status_html !== null) tableStatus.outerHTML = data.status_html;
				form.dispatchEvent(new Event('pspp:form-saved'));
				dirty.delete(form);
				currentInventory.replaceWith(next);
				next.dispatchEvent(new Event('pspp:content-rendered', { bubbles: true }));
				loadout.dispatchEvent(new Event('pspp:content-rendered', { bubbles: true }));
				table.dispatchEvent(new Event('pspp:table-refresh'));
				status.textContent = data.message + ' ' + status.dataset.refreshWarning;
			} catch (error) {
				status.setAttribute('role', 'alert');
				status.textContent = status.dataset.networkError;
			} finally {
				controls.forEach(function (entry) { entry[0].disabled = entry[1]; });
				inventory.removeAttribute('aria-busy');
				sheet.removeAttribute('data-inventory-busy');
			}
		});
	});
}());
