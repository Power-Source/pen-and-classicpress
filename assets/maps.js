(function () {
	'use strict';

	document.querySelectorAll('[data-map-token-editor]').forEach(function (editor) {
		const rows = editor.querySelector('[data-map-token-rows]');
		const add = editor.querySelector('[data-map-add-token]');
		let index = rows.children.length;
		add.hidden = false;
		add.addEventListener('click', function () {
			if (rows.children.length >= 30) {
				editor.querySelector('[data-map-editor-feedback]').textContent = editor.dataset.limitMessage;
				return;
			}
			const fragment = editor.querySelector('template').content.cloneNode(true);
			fragment.querySelectorAll('[name]').forEach(function (input) { input.name = input.name.replace('__INDEX__', String(index)); });
			index++;
			rows.append(fragment);
			rows.lastElementChild.querySelector('input:not([type="hidden"])').focus();
			editor.dispatchEvent(new Event('change', {bubbles:true}));
		});
		editor.addEventListener('click', function (event) {
			const remove = event.target.closest('[data-map-remove-token]');
			if (!remove) return;
			remove.closest('[data-map-token-row]').remove();
			editor.dispatchEvent(new Event('change', {bubbles:true}));
		});
	});

	document.querySelectorAll('[data-adventure-images]').forEach(function (root) {
		const images = Array.from(root.querySelectorAll('[data-adventure-image]'));
		if (!images.length) return;
		const feedback = root.querySelector('[data-adventure-image-feedback]');
		let started = false;
		async function load() {
			if (started) return;
			started = true;
			for (const image of images) {
				if (!root.isConnected) break;
				if (image.dataset.adventurePortraitRevoked === 'true') continue;
				try {
					let data;
					for (let attempt = 0; ; attempt++) {
						if (image.dataset.adventurePortraitRevoked === 'true') break;
						const controller = new AbortController();
						const timeout = window.setTimeout(function () { controller.abort(); }, 20000);
						let response;
						try {
							response = await fetch(image.dataset.adventureImage, {
								credentials:'same-origin', cache:'no-store', signal:controller.signal,
								headers:{'X-WP-Nonce':root.dataset.imageNonce, 'X-PSPP-View':root.dataset.imageView}
							});
							data = await response.json();
						} finally { window.clearTimeout(timeout); }
						if (response.ok) break;
						if (data.code !== 'scope_busy' || attempt >= 3) throw new Error(data.message || root.dataset.imageError);
						await new Promise(function (resolve) { window.setTimeout(resolve, 200 * (attempt + 1)); });
					}
					if (image.dataset.adventurePortraitRevoked === 'true') continue;
					if (typeof data.image !== 'string' || !/^data:image\/(?:png|jpeg|webp);base64,/.test(data.image)) {
						throw new Error(root.dataset.imageError);
					}
					if (root.isConnected && image.dataset.adventurePortraitRevoked !== 'true') { image.src = data.image; image.hidden = false; }
				} catch (error) {
					if (root.isConnected && image.dataset.adventurePortraitRevoked !== 'true') feedback.textContent = error.message || root.dataset.imageError;
				}
			}
		}
		if ('IntersectionObserver' in window) {
			const observer = new window.IntersectionObserver(function (entries) {
				if (entries.some(function (entry) { return entry.isIntersecting; })) { observer.disconnect(); load(); }
			});
			observer.observe(root);
		} else { load(); }
	});

	document.querySelectorAll('[data-map]').forEach(function (root, mapIndex) {
		const preview = root.dataset.mapPreview === 'true';
		const labels = JSON.parse(root.dataset.mapLabels);
		const svg = root.querySelector('[data-map-svg]');
		const image = root.querySelector('[data-map-image]');
		const tokenLayer = root.querySelector('[data-map-tokens]');
		const pingLayer = root.querySelector('[data-map-pings]');
		const markerLayer = root.querySelector('[data-map-markers]');
		const markerButton = root.querySelector('[data-map-marker]');
		const markerLabel = root.querySelector('[data-map-marker-label]');
		const markerRemove = root.querySelector('[data-map-marker-remove]');
		const feedback = root.querySelector('[data-map-feedback]');
		const form = root.querySelector('[data-map-move]');
		const pingButton = root.querySelector('[data-map-ping]');
		const gridToggle = root.querySelector('[data-map-grid-toggle]');
		const figures = root.querySelector('[data-map-figures]');
		const figureList = root.querySelector('[data-map-figure-list]');
		const figureVisible = root.querySelector('[data-map-figure-visible]');
		const figureCenter = root.querySelector('[data-map-figure-center]');
		const figureVisibility = root.querySelector('[data-map-figure-visibility]');
		const figureRemove = root.querySelector('[data-map-figure-remove]');
		const objectPanel = root.querySelector('[data-map-object-panel]');
		const objectInfo = root.querySelector('[data-map-object-info]');
		const stage = preview ? null : root.closest('.pspp-scene');
		const fallback = stage && stage.querySelector('[data-map-fallback]');
		const pointers = new Map();
		const tokenImages = new Map();
		let state = JSON.parse(root.dataset.mapState);
		let selected = '';
		let imageKey = state.scene ? state.scene.id + ':' + state.scene.asset_id : '';
		let view = {x:0,y:0,w:1000,h:700};
		let drag = null;
		let pinchDistance = 0;
		let busy = false;
		let loading = false;
		let refreshPromise = Promise.resolve();
		let imageQueue = Promise.resolve();
		let renderedState = null;
		let stopped = false;
		let pingMode = false;
		let markerMode = false;
		let showGrid = true;
		let selectedMarker = '';
		let placement = 0;
		let placementSnapshot = '';
		let objectSnapshot = '';
		let pingId = '';
		let pingTimer;
		let timer;
		root.removeAttribute('data-map-state');

		function reportError(error) {
			feedback.textContent = error.message || labels.error;
			if (root.hidden && stage) {
				const status = document.querySelector('[data-table-feedback]');
				if (status) status.textContent = feedback.textContent;
			}
		}
		function element(name, attributes, text) {
			const node = document.createElementNS('http://www.w3.org/2000/svg', name);
			Object.entries(attributes).forEach(function (entry) { node.setAttribute(entry[0], entry[1]); });
			if (text !== undefined) node.textContent = text;
			return node;
		}
		function point(event) {
			const p = svg.createSVGPoint();
			p.x = event.clientX;
			p.y = event.clientY;
			return p.matrixTransform(svg.getScreenCTM().inverse());
		}
		function applyView() {
			svg.setAttribute('viewBox', [view.x,view.y,view.w,view.h].join(' '));
		}
		function fit() {
			if (!state.scene) return;
			view = {x:0,y:0,w:state.scene.width,h:state.scene.height};
			applyView();
		}
		function zoom(factor, center) {
			if (!state.scene) return;
			const width = Math.max(state.scene.width / 6, Math.min(state.scene.width, view.w / factor));
			const ratio = width / view.w;
			const c = center || {x:view.x + view.w / 2,y:view.y + view.h / 2};
			view = {x:c.x - (c.x - view.x) * ratio,y:c.y - (c.y - view.y) * ratio,w:width,h:width * state.scene.height / state.scene.width};
			view.x = Math.max(0, Math.min(state.scene.width - view.w, view.x));
			view.y = Math.max(0, Math.min(state.scene.height - view.h, view.y));
			applyView();
		}
		function select(id, fill = true) {
			selected = id;
			const token = state.scene && state.scene.tokens.find(function (item) {return item.id === id;});
			root.querySelector('[data-map-selection]').textContent = token ? labels.selected + ' ' + token.name : '';
			tokenLayer.querySelectorAll('[data-token-id]').forEach(function (node) {node.classList.toggle('is-selected', node.dataset.tokenId === id);});
			if (figureVisibility && figureRemove) {
				const manageable = !!(state.scene && state.scene.can_mark && token && (token.entity_id || token.object));
				figureVisibility.hidden = !manageable;
				figureRemove.hidden = !manageable;
				if (manageable) {
					const caption = token.visible === false ? labels.figure_show : labels.figure_hide;
					figureVisibility.querySelector('span').textContent = caption;
					figureVisibility.title = caption;
					const removeCaption = token.object ? labels.object_delete : labels.figure_remove;
					figureRemove.querySelector('span').textContent = removeCaption;
					figureRemove.title = removeCaption;
				}
			}
			if (form && token) {
				form.elements.token.value = id;
				if (fill) {
					form.elements.x.value = token.x / 100;
					form.elements.y.value = token.y / 100;
				}
			}
			renderObject(token);
		}
		function renderObject(token) {
			if (!objectPanel || !objectInfo) return;
			const available = !!(state.scene && state.scene.can_mark && token && token.object);
			objectPanel.hidden = !available;
			if (!available) {objectSnapshot = '';return;}
			const snapshot = JSON.stringify([token.id, token.object, state.scene.placement_options]);
			if (snapshot === objectSnapshot) return;
			objectSnapshot = snapshot;
			objectInfo.replaceChildren();
			const inventory = token.object;
			function renderItem(id, parent) {
				const instance = inventory.items[id];
				const section = document.createElement('section');
				const heading = document.createElement('strong');
				heading.textContent = instance.item.name;
				section.append(heading);
				if (id !== token.id) {
					const remove = document.createElement('button');
					remove.type = 'button'; remove.textContent = labels.object_content_delete;
					remove.addEventListener('click', function () {
						if (window.confirm(labels.object_delete_confirm)) action('object_content_delete', {x:token.x,y:token.y}, token.id,
							{instance_id:id,confirm_delete:true});
					});
					section.append(remove);
				}
				Object.entries(instance.item.properties).forEach(function (entry) {
					const propertyForm = document.createElement('form');
					const label = document.createElement('label');
					label.textContent = entry[0];
					const input = document.createElement('input');
					input.value = entry[1]; input.maxLength = 1000;
					label.append(input);
					const button = document.createElement('button');
					button.type = 'submit'; button.textContent = labels.object_save;
					propertyForm.append(label, button);
					propertyForm.addEventListener('submit', function (event) {
						event.preventDefault();
						if (input.value !== entry[1]) action('object_property_set', {x:token.x,y:token.y}, token.id,
							{instance_id:id,property:entry[0],value:input.value});
					});
					section.append(propertyForm);
				});
				Object.entries(instance.item.slots || {}).forEach(function (entry) {
					const slot = document.createElement('div');
					const caption = document.createElement('strong');
					caption.textContent = labels.object_contents + ' · ' + entry[1].label;
					slot.append(caption);
					const child = Object.entries(inventory.placements || {}).find(function (location) {
						return location[1].container === id && location[1].slot === entry[0];
					});
					if (child) { renderItem(child[0], slot); }
					else {
						const form = document.createElement('form');
						const select = document.createElement('select');
						select.setAttribute('aria-label', labels.object_choose + ' · ' + entry[1].label);
						const empty = document.createElement('option');
						empty.value = ''; empty.textContent = labels.object_empty_slot;
						select.append(empty);
						(state.scene.placement_options || []).filter(function (option) {
							return option.type === 'object' && (entry[1].kind === '*' || option.kind === entry[1].kind);
						}).forEach(function (option) {
							const choice = document.createElement('option');
							choice.value = String(option.id); choice.textContent = option.name; select.append(choice);
						});
						const button = document.createElement('button');
						button.type = 'submit'; button.textContent = labels.object_add;
						form.append(select, button);
						form.addEventListener('submit', function (event) {
							event.preventDefault();
							if (select.value) action('object_content_add', {x:token.x,y:token.y}, token.id,
								{instance_id:id,slot:entry[0],item_id:Number(select.value)});
						});
						slot.append(form);
					}
					section.append(slot);
				});
				parent.append(section);
			}
			renderItem(token.id, objectInfo);
		}
		function selectTarget(token) {
			if (!preview && token && token.visible !== false &&
				((token.type === 'npc' && token.entity_id) || token.type === 'object')) {
				const detail = {id:token.type === 'object' ? token.id : token.entity_id,type:token.type,accepted:false};
				root.dispatchEvent(new CustomEvent('pspp:map-target', {bubbles:true,detail:detail}));
				if (detail.accepted) feedback.textContent = labels.figure_target + ' ' + token.name;
			}
		}
		async function request(url, input) {
			const controller = new AbortController();
			const timeout = window.setTimeout(function () {controller.abort();}, 20000);
			try {
				const response = await fetch(url, {
					method:input ? 'POST' : 'GET',credentials:'same-origin',cache:'no-store',signal:controller.signal,
					headers:{'X-WP-Nonce':root.dataset.mapNonce,'X-PSPP-View':root.dataset.mapView || 'overview','Content-Type':'application/json'},
					body:input ? JSON.stringify(input) : undefined
				});
				const data = await response.json();
				if (!response.ok) {
					if (response.status === 401 || (response.status === 403 && data.code !== 'image_not_released')) {
						stopped = true;
						window.clearInterval(timer);
						state = {scene:null,ping:null};
						root.hidden = true;
						image.removeAttribute('href');
						tokenLayer.replaceChildren();
						pingLayer.replaceChildren();
						const status = document.querySelector('[data-table-feedback]');
						if (status) status.textContent = data.message || labels.error;
					}
					const error = new Error(data.message || labels.error);
					error.code = data.code;
					throw error;
				}
				return data;
			} finally {window.clearTimeout(timeout);}
		}
		function requestTokenImage(url) {
			const load = imageQueue.then(async function () {
				for (let attempt = 0; ; attempt++) {
					try {
						return (await request(url)).image;
					} catch (error) {
						if (error.code !== 'scope_busy' || attempt >= 3 || stopped) throw error;
						await new Promise(function (resolve) {window.setTimeout(resolve, 200 * (attempt + 1));});
					}
				}
			});
			imageQueue = load.then(function () {}, function () {});
			return load;
		}
		async function render(next) {
			const previous = state.scene;
			state = next;
			const scene = state.scene;
			root.hidden = !scene;
			if (stage) stage.classList.toggle('pspp-has-map', !!scene);
			if (fallback) fallback.hidden = !!scene;
			if (!scene) {
				if (!preview) root.dispatchEvent(new CustomEvent('pspp:map-targets', {bubbles:true,detail:[]}));
				image.removeAttribute('href');
				tokenLayer.replaceChildren();
				markerLayer.replaceChildren();
				pingLayer.replaceChildren();
				imageKey = '';
				if (state === next) renderedState = JSON.stringify(next);
				return;
			}
			const changed = !previous || previous.id !== scene.id || previous.publication !== scene.publication;
			if (!preview) root.dispatchEvent(new CustomEvent('pspp:map-targets', {bubbles:true,detail:scene.tokens.filter(function (token) {
				return token.visible !== false && ((token.type === 'npc' && token.entity_id) || token.type === 'object');
			}).map(function (token) { return {id:token.type === 'object' ? token.id : token.entity_id,name:token.name}; })}));
			const canvas = !!(scene.asset_id || scene.grid || scene.tokens.length || scene.markers.length || scene.can_mark);
			root.querySelector('[data-map-tools]').hidden = !canvas;
			root.querySelector('.pspp-map-viewport').hidden = !canvas;
			root.querySelector('.pspp-map-help').hidden = !canvas;
			const movement = root.querySelector('.pspp-map-movement');
			if (movement) movement.hidden = !canvas;
			root.querySelector('[data-map-title]').textContent = scene.title;
			root.querySelector('[data-map-text]').textContent = scene.text;
			root.querySelector('[data-map-description]').hidden = !scene.text;
			if (changed) {selected = ''; placement = 0; drag = null; pointers.clear(); tokenLayer.replaceChildren(); pingLayer.replaceChildren(); fit();}
			image.setAttribute('width', scene.width);
			image.setAttribute('height', scene.height);
			const key = scene.id + ':' + scene.asset_id;
			if (imageKey !== key) {
				image.removeAttribute('href');
				if (scene.asset_id) {
					const data = await request(root.dataset.mapEndpoint.replace(/\/map$/, '/maps/' + scene.id + '/images/' + scene.asset_id));
					image.setAttribute('href', data.image);
				}
				imageKey = key;
			}
			const grid = root.querySelector('[data-map-grid]');
			grid.replaceChildren();
			if (pingButton) pingButton.hidden = !scene.can_ping;
			if (markerButton) {markerButton.hidden = !scene.can_mark;markerRemove.hidden = !scene.can_mark || !selectedMarker;markerLabel.hidden = !scene.can_mark || !markerMode;}
			if (figures) {
				figures.hidden = !scene.can_mark;
				const placed = new Set(scene.tokens.map(function (token) { return token.entity_id; }).filter(Boolean));
				const choices = (scene.placement_options || []).filter(function (entry) { return !placed.has(entry.id); });
				if (!choices.some(function (entry) { return entry.id === placement; })) placement = 0;
				figureCenter.hidden = !placement;
				const snapshot = JSON.stringify(choices);
				if (snapshot !== placementSnapshot) {
					placementSnapshot = snapshot;
					figureList.replaceChildren();
					choices.forEach(function (entry) {
						const button = document.createElement('button');
						button.type = 'button';
						button.draggable = true;
						button.dataset.figureId = String(entry.id);
						button.textContent = (entry.type === 'npc' ? labels.figure_npc : (entry.type === 'object' ? labels.figure_object : labels.figure_player)) + ' · ' + entry.name;
						button.setAttribute('aria-pressed', String(entry.id === placement));
						button.addEventListener('click', function () {
							placement = entry.id;
							feedback.textContent = labels.figure_choose;
							render(state).catch(reportError);
						});
						button.addEventListener('dragstart', function (event) {
							event.dataTransfer.setData('application/x-pspp-map-figure', String(entry.id));
							event.dataTransfer.effectAllowed = 'copy';
						});
						figureList.append(button);
					});
					if (!choices.length) {
						const empty = document.createElement('p');
						empty.textContent = labels.figure_empty;
						figureList.append(empty);
					}
				}
				figureList.querySelectorAll('[data-figure-id]').forEach(function (button) {
					button.setAttribute('aria-pressed', String(Number(button.dataset.figureId) === placement));
				});
			}
			gridToggle.hidden = !scene.grid || !scene.grid_visible;
			gridToggle.setAttribute('aria-pressed', String(showGrid));
			if (scene.grid && scene.grid_visible && showGrid) {
				const id = 'pspp-map-grid-' + mapIndex;
				const pattern = element('pattern', {id:id,width:scene.grid,height:scene.grid,patternUnits:'userSpaceOnUse'});
				pattern.append(element('path', {d:'M ' + scene.grid + ' 0 L 0 0 0 ' + scene.grid,fill:'none',stroke:'#ffffff','stroke-opacity':0.35,'stroke-width':1,'vector-effect':'non-scaling-stroke'}));
				const defs = element('defs', {});
				defs.append(pattern);
				grid.append(defs, element('rect', {width:scene.width,height:scene.height,fill:'url(#' + id + ')'}));
			}
			const radius = Math.max(12, Math.min(scene.width, scene.height) / 30);
			const currentImages = new Set(scene.tokens.map(function (token) {return token.image_key;}).filter(Boolean));
			tokenImages.forEach(function (value, key) {if (!currentImages.has(key)) tokenImages.delete(key);});
			markerLayer.replaceChildren();
			if (!scene.markers.some(function (item) {return item.id === selectedMarker;})) selectedMarker = '';
			scene.markers.forEach(function (marker) {
				const group = element('g', {'data-marker-id':marker.id,transform:'translate(' + marker.x / 10000 * scene.width + ',' + marker.y / 10000 * scene.height + ')','data-movable':scene.can_mark ? 'true' : 'false',class:marker.id === selectedMarker ? 'is-selected' : ''});
				group.append(element('title', {}, marker.label));
				group.append(element('circle', {r:marker.size / 100 * scene.width,fill:marker.color,'fill-opacity':0.22,stroke:marker.color,'stroke-width':3,'stroke-dasharray':'10 6','vector-effect':'non-scaling-stroke'}));
				group.append(element('text', {'text-anchor':'middle','font-size':radius * 0.8,class:'pspp-map-token-name','aria-hidden':'true'}, marker.label));
				markerLayer.append(group);
			});
			tokenLayer.replaceChildren();
			scene.tokens.forEach(function (token, index) {
				const group = element('g', {'data-token-id':token.id,transform:'translate(' + token.x / 10000 * scene.width + ',' + token.y / 10000 * scene.height + ')',tabindex:token.can_move || token.type === 'object' || (token.type === 'npc' && token.entity_id && token.visible !== false) ? 0 : -1,role:'button','aria-label':token.name,'data-movable':token.can_move ? 'true' : 'false',class:token.visible === false ? 'is-hidden-figure' : ''});
				group.append(element('title', {}, token.name));
				group.append(element(token.type === 'object' ? 'rect' : 'circle', token.type === 'object' ? {x:-radius,y:-radius,width:radius * 2,height:radius * 2,rx:4,fill:token.color} : {r:radius,fill:token.color}));
				const initial = element('text', {y:radius * 0.32,'text-anchor':'middle','font-size':radius,'aria-hidden':'true'}, Array.from(token.name)[0]);
				group.append(initial);
				if (token.image_key && !preview) {
					const clipId = 'pspp-map-token-clip-' + mapIndex + '-' + index;
					const clip = element('clipPath', {id:clipId});
					clip.append(element(token.type === 'object' ? 'rect' : 'circle', token.type === 'object' ? {x:-radius,y:-radius,width:radius * 2,height:radius * 2,rx:4} : {r:radius}));
					group.append(clip);
					if (!tokenImages.has(token.image_key)) {
						const url = new URL(root.dataset.mapEndpoint, window.location.href);
						if (url.searchParams.has('rest_route')) url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/map\/?$/, '/map/tokens/' + token.id + '/image'));
						else url.pathname = url.pathname.replace(/\/map\/?$/, '/map/tokens/' + token.id + '/image');
						url.searchParams.set('key', token.image_key);
						tokenImages.set(token.image_key, requestTokenImage(url.toString()));
					}
					const loadingImage = tokenImages.get(token.image_key);
					loadingImage.then(function (source) {
						if (stopped || !group.isConnected) return;
						const graphic = element('image', {x:-radius,y:-radius,width:radius * 2,height:radius * 2,'clip-path':'url(#' + clipId + ')',preserveAspectRatio:'xMidYMid slice',href:source,'pointer-events':'none'});
						initial.replaceWith(graphic);
					}).catch(function (error) {
						if (tokenImages.get(token.image_key) === loadingImage) tokenImages.delete(token.image_key);
						if (group.isConnected) reportError(error);
					});
				}
				group.append(element('text', {y:radius * 1.8,'text-anchor':'middle','font-size':radius * 0.6,class:'pspp-map-token-name','aria-hidden':'true'}, token.name));
				tokenLayer.append(group);
			});
			renderObject(scene.tokens.find(function (token) {return token.id === selected;}));
			if (form) {
				const dirty = form.contains(document.activeElement);
				const own = scene.tokens.filter(function (token) {return token.can_move;});
				const selectNode = form.elements.token;
				selectNode.replaceChildren();
				const placeholder = document.createElement('option');
				placeholder.value = '';
				placeholder.textContent = own.length ? labels.choose : labels.none;
				selectNode.append(placeholder);
				own.forEach(function (token) {const option = document.createElement('option');option.value = token.id;option.textContent = token.name;selectNode.append(option);});
				form.querySelectorAll('input,select,button').forEach(function (input) {input.disabled = !own.length || busy;});
				if (!own.some(function (token) {return token.id === selected;})) selected = '';
				selectNode.value = selected;
				select(selected, !dirty || changed);
			}
			if (state.ping && state.ping.id !== pingId && state.ping.expires_in > 0) {
				pingId = state.ping.id;
				feedback.textContent = labels.ping_from + ' ' + state.ping.name + ' · X ' + state.ping.x / 100 + ' % · Y ' + state.ping.y / 100 + ' %';
				pingLayer.replaceChildren();
				const group = element('g', {transform:'translate(' + state.ping.x / 10000 * scene.width + ',' + state.ping.y / 10000 * scene.height + ')'});
				group.append(element('circle', {r:radius * 1.7,class:'pspp-map-ping'}), element('text', {y:-radius * 2,'text-anchor':'middle','font-size':radius * 0.8,class:'pspp-map-token-name'}, state.ping.name));
				pingLayer.append(group);
				window.clearTimeout(pingTimer);
				pingTimer = window.setTimeout(function () {pingLayer.replaceChildren();}, state.ping.expires_in * 1000);
			} else if (changed) {pingLayer.replaceChildren();pingId = '';}
			if (state === next) renderedState = JSON.stringify(next);
		}
		let nextPollAt = 0;
		async function refresh() {
			if (preview || busy || loading || stopped || pointers.size || document.hidden || performance.now() < nextPollAt) return;
			loading = true;
			const started = performance.now();
			refreshPromise = (async function () {
				try {
					const next = await request(root.dataset.mapEndpoint);
					const missingImage = next.scene && next.scene.tokens.some(function (token) {
						return token.image_key && !tokenImages.has(token.image_key);
					});
					if (!pointers.size && (renderedState !== JSON.stringify(next) ||
						renderedState !== JSON.stringify(state) || missingImage)) await render(next);
				}
				catch (error) {reportError(error);}
				finally {
					const finished = performance.now();
					nextPollAt = finished - started >= 5000 ? finished + 5000 : 0;
					loading = false;
				}
			}());
			await refreshPromise;
		}
		async function action(operation, position, tokenId, extra) {
			if (preview || stopped || !state.scene) return;
			if (busy) {feedback.textContent = labels.wait;await render(state);return;}
			const expectedScene = state.scene.id;
			const expectedPublication = state.scene.publication;
			const previousTokens = new Set(state.scene.tokens.map(function (token) {return token.id;}));
			busy = true;
			if (form) form.querySelectorAll('input,select,button').forEach(function (input) {input.disabled = true;});
			try {
				await refreshPromise;
				if (stopped || !state.scene || state.scene.id !== expectedScene || state.scene.publication !== expectedPublication) throw new Error(labels.wait);
				const next = await request(root.dataset.mapEndpoint, {operation:operation,scene_id:state.scene.id,revision:state.scene.revision,publication:state.scene.publication,...(extra || {}),token_id:tokenId,x:Math.max(0,Math.min(10000,Math.round(position.x))),y:Math.max(0,Math.min(10000,Math.round(position.y)))});
				await render(next);
				if (operation === 'figure_add') {
					placement = 0;
					const added = next.scene.tokens.find(function (token) { return !previousTokens.has(token.id); });
					if (added) select(added.id);
				}
				feedback.textContent = operation === 'move' ? labels.moved : (operation.indexOf('figure_') === 0 || operation.indexOf('object_') === 0 ? labels.figure_saved : (operation.indexOf('marker') === 0 ? labels.marker_saved : labels.ping));
			} catch (error) {
				feedback.textContent = error.message || labels.error;
				if (!stopped) {
					try {await render(await request(root.dataset.mapEndpoint));}
					catch (refreshError) {feedback.textContent += ' ' + (refreshError.message || labels.error);}
				}
			} finally {
				busy = false;
				if (!stopped && form) form.querySelectorAll('input,select,button').forEach(function (input) {input.disabled = !state.scene || !state.scene.tokens.some(function (token) {return token.can_move;});});
			}
		}
		root.querySelectorAll('[data-map-zoom]').forEach(function (button) {button.addEventListener('click', function () {if (button.dataset.mapZoom === 'fit') fit();else zoom(button.dataset.mapZoom === 'in' ? 1.4 : 1 / 1.4);});});
		gridToggle.addEventListener('click', function () {showGrid = !showGrid;render(state).catch(reportError);});
		if (pingButton) pingButton.addEventListener('click', function () {
			pingMode = !pingMode;pingButton.setAttribute('aria-pressed', String(pingMode));
			if (pingMode && markerButton) {markerMode = false;markerButton.setAttribute('aria-pressed', 'false');markerLabel.hidden = true;}
		});
		if (markerButton) {
			markerButton.addEventListener('click', function () {
				markerMode = !markerMode;markerButton.setAttribute('aria-pressed', String(markerMode));markerLabel.hidden = !markerMode;
				if (markerMode && pingButton) {pingMode = false;pingButton.setAttribute('aria-pressed', 'false');markerLabel.focus();}
			});
			markerRemove.addEventListener('click', function () {if (selectedMarker) {const id = selectedMarker;selectedMarker = '';action('marker_remove',{x:0,y:0},undefined,{marker_id:id});}});
		}
		if (figureVisibility && figureRemove) {
			figureCenter.addEventListener('click', function () {
				if (placement) action('figure_add', {x:5000,y:5000}, undefined, {entity_id:placement,visible:figureVisible.checked});
			});
			figureVisibility.addEventListener('click', function () {
				const token = state.scene && state.scene.tokens.find(function (item) { return item.id === selected; });
				if (token) action('figure_visibility', {x:token.x,y:token.y}, token.id, {visible:token.visible === false});
			});
			figureRemove.addEventListener('click', function () {
				const token = state.scene && state.scene.tokens.find(function (item) { return item.id === selected; });
				if (token && (!token.object || window.confirm(labels.object_delete_confirm))) {
					action('figure_remove', {x:token.x,y:token.y}, token.id, token.object ? {confirm_delete:true} : undefined);
				}
			});
			svg.addEventListener('dragover', function (event) {
				if (state.scene && state.scene.can_mark && Array.from(event.dataTransfer.types).includes('application/x-pspp-map-figure')) event.preventDefault();
			});
			svg.addEventListener('drop', function (event) {
				const id = Number(event.dataTransfer.getData('application/x-pspp-map-figure'));
				if (!state.scene || !state.scene.can_mark || !Number.isSafeInteger(id) || id < 1) return;
				event.preventDefault();
				const p = point(event);
				if (p.x < 0 || p.y < 0 || p.x > state.scene.width || p.y > state.scene.height) return;
				action('figure_add', {x:p.x / state.scene.width * 10000,y:p.y / state.scene.height * 10000}, undefined, {entity_id:id,visible:figureVisible.checked});
			});
		}
		if (form) {
			form.elements.token.addEventListener('change', function () {select(form.elements.token.value);});
			form.addEventListener('submit', function (event) {event.preventDefault();action('move',{x:Number(form.elements.x.value) * 100,y:Number(form.elements.y.value) * 100},form.elements.token.value);});
		}
		svg.addEventListener('error', function (event) {if (event.target === image) feedback.textContent = labels.image;}, true);
		svg.addEventListener('wheel', function (event) {if (!state.scene) return;event.preventDefault();zoom(event.deltaY < 0 ? 1.15 : 1 / 1.15, point(event));}, {passive:false});
		svg.addEventListener('keydown', function (event) {
			const node = event.target.closest('[data-token-id]');
			if (node && (event.key === 'Enter' || event.key === ' ')) {
				event.preventDefault();
				select(node.dataset.tokenId);
				selectTarget(state.scene.tokens.find(function (token) { return token.id === node.dataset.tokenId; }));
				if (node.dataset.movable === 'true' && form) {form.closest('details').open = true;form.elements.x.focus();}
			}
		});
		svg.addEventListener('pointerdown', function (event) {
			if (!state.scene || event.button > 0) return;
			if (busy) {feedback.textContent = labels.wait;return;}
			svg.setPointerCapture(event.pointerId);
			pointers.set(event.pointerId,{x:event.clientX,y:event.clientY});
			if (pointers.size > 1) {drag = null;pinchDistance = 0;return;}
			const node = event.target.closest('[data-token-id]');
			const movable = node && node.dataset.movable === 'true' && !preview;
			const markerNode = !node && !preview ? event.target.closest('[data-marker-id]') : null;
			const markerMovable = markerNode && markerNode.dataset.movable === 'true';
			if (node) {
				select(node.dataset.tokenId);
				selectTarget(state.scene.tokens.find(function (token) { return token.id === node.dataset.tokenId; }));
			}
			if (markerMovable) {
				selectedMarker = markerNode.dataset.markerId;
				markerLayer.querySelectorAll('[data-marker-id]').forEach(function (item) {item.classList.toggle('is-selected', item === markerNode);});
				markerRemove.hidden = false;
			}
			drag = {id:event.pointerId,x:event.clientX,y:event.clientY,view:{...view},scale:svg.getScreenCTM().a,token:movable ? node.dataset.tokenId : '',marker:markerMovable ? markerNode.dataset.markerId : '',moved:false};
		});
		svg.addEventListener('pointermove', function (event) {
			if (!pointers.has(event.pointerId) || !state.scene) return;
			pointers.set(event.pointerId,{x:event.clientX,y:event.clientY});
			if (pointers.size === 2) {
				const pair = Array.from(pointers.values());
				const distance = Math.hypot(pair[0].x - pair[1].x,pair[0].y - pair[1].y);
				if (pinchDistance) zoom(distance / pinchDistance,point({clientX:(pair[0].x + pair[1].x) / 2,clientY:(pair[0].y + pair[1].y) / 2}));
				pinchDistance = distance;return;
			}
			if (!drag) return;
			if (Math.hypot(event.clientX - drag.x,event.clientY - drag.y) > 4) drag.moved = true;
			if (!drag.moved) return;
			if (drag.marker) {
				const p = point(event);
				const node = markerLayer.querySelector('[data-marker-id="' + drag.marker + '"]');
				if (node) node.setAttribute('transform','translate(' + p.x + ',' + p.y + ')');
			} else if (drag.token) {
				const p = point(event);
				const token = tokenLayer.querySelector('[data-token-id="' + drag.token + '"]');
				if (token) token.setAttribute('transform','translate(' + p.x + ',' + p.y + ')');
			} else {
				view.x = Math.max(0,Math.min(state.scene.width - view.w,drag.view.x - (event.clientX - drag.x) / drag.scale));
				view.y = Math.max(0,Math.min(state.scene.height - view.h,drag.view.y - (event.clientY - drag.y) / drag.scale));
				applyView();
			}
		});
		function endPointer(event) {
			pointers.delete(event.pointerId);
			pinchDistance = 0;
			const ended = drag;
			drag = null;
			if (!ended || !state.scene) return;
			if (event.type === 'pointercancel') {render(state).catch(function (error) {feedback.textContent = error.message || labels.error;});return;}
			const p = point(event);
			if (p.x < 0 || p.y < 0 || p.x > state.scene.width || p.y > state.scene.height) {render(state).catch(function (error) {feedback.textContent = error.message || labels.error;});return;}
			const position = {x:p.x / state.scene.width * 10000,y:p.y / state.scene.height * 10000};
			if (placement && !ended.moved && !ended.marker && !ended.token) {
				action('figure_add', position, undefined, {entity_id:placement,visible:figureVisible.checked});return;
			}
			if (ended.marker && ended.moved) {action('marker_move',position,undefined,{marker_id:ended.marker});return;}
			if (markerMode && !ended.moved && !ended.marker && !ended.token) {
				const label = markerLabel.value.trim();
				if (!label) {feedback.textContent = labels.marker_prompt;markerLabel.focus();return;}
				markerMode = false;markerButton.setAttribute('aria-pressed','false');markerLabel.hidden = true;
				markerLabel.value = '';
				action('marker_add',position,undefined,{label:label});return;
			}
			if (ended.marker) return;
			if (pingMode && !ended.moved) {pingMode = false;pingButton.setAttribute('aria-pressed','false');action('ping',position);}
			else if (ended.token && ended.moved) action('move',position,ended.token);
			else if (!ended.token && !ended.moved && selected && !preview &&
				state.scene.tokens.some(function (token) { return token.id === selected && token.can_move; })) action('move',position,selected);
		}
		svg.addEventListener('pointerup',endPointer);
		svg.addEventListener('pointercancel',endPointer);
		fit();
		render(state).catch(reportError);
		if (!preview) {timer = window.setInterval(refresh,5000);refresh();}
	});
}());
