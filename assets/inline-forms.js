(function () {
	'use strict';

	const table = document.querySelector('.pspp-table');
	if (!table || typeof window.fetch !== 'function' || typeof window.DOMParser !== 'function') return;
	const labels = JSON.parse(table.dataset.inlineLabels || '{}');
	const panels = ['folio', 'equipment', 'story', 'settings', 'rules', 'handouts'];

	function status(panel, role, message) {
		let node = panel.querySelector(':scope > .pspp-inline-status');
		if (!node) {
			node = document.createElement('p');
			node.className = 'pspp-inline-status';
			panel.prepend(node);
		}
		node.setAttribute('role', role);
		node.tabIndex = -1;
		node.textContent = message;
		node.scrollIntoView({ block: 'nearest' });
		node.focus({ preventScroll: true });
	}

	document.addEventListener('submit', async function (event) {
		const form = event.target;
		if (event.defaultPrevented || !form.matches || !form.matches('form') || !table.contains(form)) return;
		const operation = form.querySelector('[name="pspp_operation"]');
		const panel = form.closest('[data-table-panel]');
		if (!operation || !panel || !panels.includes(panel.dataset.tablePanel) || form.hasAttribute('data-pspp-download') ||
			form.hasAttribute('data-pspp-reload') || (form.method || 'get').toLowerCase() !== 'post' || form.closest('[data-turn-form]')) return;
		const action = new URL(form.getAttribute('action') || window.location.href, window.location.href);
		if (action.origin !== window.location.origin) return;
		const editor = panel.querySelector('[data-program-dirty="1"]');
		if (editor && !editor.contains(form)) {
			event.preventDefault();
			status(panel, 'alert', labels.editorDirty);
			return;
		}
		event.preventDefault();
		if (form.getAttribute('aria-busy') === 'true') return;
		const fields = new FormData(form);
		if (event.submitter && event.submitter.name) fields.append(event.submitter.name, event.submitter.value);
		const controls = Array.from(panel.querySelectorAll('input, select, textarea, button')).map(function (control) { return [control, control.disabled]; });
		controls.forEach(function (entry) { entry[0].disabled = true; });
		panel.setAttribute('aria-busy', 'true');
		form.setAttribute('aria-busy', 'true');
		let sent = false;
		try {
			const response = await fetch(action, { method: 'POST', body: fields, credentials: 'same-origin', cache: 'no-store', redirect: 'follow' });
			sent = true;
			const html = await response.text();
			const document2 = new DOMParser().parseFromString(html, 'text/html');
			if (!response.ok) {
				const message = document2.querySelector('.wp-die-message');
				status(panel, 'alert', message && message.textContent.trim() ? message.textContent.trim() : labels.failed);
				return;
			}
			const fresh = document2.querySelector('.pspp-table [data-table-panel="' + panel.dataset.tablePanel + '"]');
			if (!fresh) {
				status(panel, 'alert', labels.reload);
				return;
			}
			const notice = document2.querySelector('.notice-success p');
			const message = notice ? notice.textContent.trim() : labels.saved;
			const nodes = Array.from(fresh.childNodes).map(function (node) { return document.adoptNode(node); });
			panel.replaceChildren.apply(panel, nodes);
			panel.dispatchEvent(new Event('pspp:content-rendered', { bubbles: true }));
			table.dispatchEvent(new Event('pspp:table-refresh'));
			status(panel, 'status', message + ' ' + labels.refresh);
		} catch (error) {
			status(panel, 'alert', sent ? labels.unknown : labels.failed);
		} finally {
			controls.forEach(function (entry) { if (entry[0].isConnected) entry[0].disabled = entry[1]; });
			panel.removeAttribute('aria-busy');
			if (form.isConnected) form.removeAttribute('aria-busy');
		}
	});
}());
