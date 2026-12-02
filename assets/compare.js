/* Public collection data is fetched directly by the browser, without credentials. */
(function () {
	'use strict';
	const form = document.getElementById('coll-compare-form');
	if (!form) return;
	if (typeof window !== 'undefined' && window.location.hash.startsWith('#coll-add=')) return;
	const local = JSON.parse(document.getElementById('coll-compare-data').textContent);
	const labels = JSON.parse(document.getElementById('coll-compare-labels').textContent);
	const message = document.getElementById('coll-compare-message');
	const grid = document.getElementById('coll-public-items');
	const originalCards = Array.from(grid.children);
	const viewLabels = Array.from(document.querySelectorAll('.coll-public-view'));
	const privateComparison = form.dataset && form.dataset.private === '1';
	if (privateComparison) {
		const trigger = document.getElementById('coll-compare-prompt');
		trigger.addEventListener('click', event => {
			event.preventDefault();
			const input = document.getElementById('coll-compare-url');
			const url = window.prompt(trigger.dataset.prompt, input.value);
			if (url === null || !url.trim()) return;
			input.value = url.trim();
			form.requestSubmit();
		});
	}
	const element = (tag, className, text) => {
		const node = document.createElement(tag);
		if (className) node.className = className;
		if (text !== undefined) node.textContent = text;
		return node;
	};
	const safeUrl = value => {
		try {
			const url = new URL(value);
			return ['https:', 'http:'].includes(url.protocol) && !url.username && !url.password ? url.href : '';
		} catch (error) { return ''; }
	};
	const addIcon = (tag, status) => {
		const label = status === 'wanted' ? labels.wishlist : labels.owned;
		const control = element(tag, 'coll-comparison-add-icon');
		control.title = label;
		control.setAttribute('aria-label', label);
		const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		Object.entries({ width: '18', height: '18', viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '1.7', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true', focusable: 'false' }).forEach(([name, value]) => svg.setAttribute(name, value));
		const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
		path.setAttribute('d', status === 'wanted' ? 'm12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3l-5.6 2.9 1.1-6.2L3 9.6l6.2-.9Z' : 'M5 12l4 4L19 6');
		svg.appendChild(path);
		control.appendChild(svg);
		return control;
	};
	const remoteCard = (item, canAdd = false) => {
		const wrapper = element('div', 'coll-public-card');
		const card = element('article', 'item-card');
		const imageBox = element('div', 'item-card-image');
		const thumb = element('a', 'item-card-thumb');
		const url = safeUrl(item.url);
		if (url) thumb.href = url;
		thumb.referrerPolicy = 'no-referrer';
		const photo = (Array.isArray(item.photos) ? item.photos : []).find(photo => photo && safeUrl(photo.thumbnail || photo.image));
		if (photo) {
			const image = element('img');
			image.src = safeUrl(photo.thumbnail || photo.image);
			image.alt = '';
			image.loading = 'lazy';
			image.referrerPolicy = 'no-referrer';
			thumb.appendChild(image);
		} else {
			thumb.className += ' is-empty';
			thumb.appendChild(element('span', 'kind-icon', local.icon || ''));
		}
		imageBox.appendChild(thumb);
		card.appendChild(imageBox);
		const body = element('div', 'item-card-body');
		const heading = element('div', 'item-card-heading');
		const title = element('h3');
		const link = element('a', '', item.title);
		if (url) link.href = url;
		link.referrerPolicy = 'no-referrer';
		title.appendChild(link);
		heading.appendChild(title);
		body.appendChild(heading);
		const facts = ['origin_code'].map(key => item.fields.find(field => field.key === key))
			.filter(Boolean).map(field => typeof field.value === 'string' ? field.value : field.raw);
		const year = item.fields.find(field => field.key === 'year');
		if (year) heading.appendChild(element('span', 'item-card-year', typeof year.value === 'string' ? year.value : year.raw));
		if (facts.length) body.appendChild(element('p', 'item-card-facts', facts.join(' · ')));
		const expanded = element('div', 'coll-public-expanded');
		const fields = element('dl', 'coll-public-fields');
		item.fields.forEach(field => {
			const row = element('div');
			row.appendChild(element('dt', '', typeof field.label === 'string' ? field.label : field.key));
			row.appendChild(element('dd', '', typeof field.value === 'string' ? field.value : field.raw));
			fields.appendChild(row);
		});
		expanded.appendChild(fields);
		if (photo) {
			const figure = element('figure', 'coll-public-photo');
			const image = element('img');
			image.src = safeUrl(photo.image || photo.thumbnail);
			image.alt = item.title;
			image.loading = 'lazy';
			image.referrerPolicy = 'no-referrer';
			figure.appendChild(image);
			expanded.appendChild(figure);
		}
		if (!privateComparison) body.appendChild(expanded);
		if (privateComparison && canAdd && labels.addUrl) {
			const actions = element('form', 'coll-comparison-add-actions');
			actions.method = 'post';
			actions.action = labels.addUrl;
			const hidden = (name, value) => {
				const input = element('input');
				input.type = 'hidden';
				input.name = name;
				input.value = value;
				actions.appendChild(input);
			};
			hidden('coll_action', 'shared_prefill');
			hidden('coll_nonce', labels.addNonce);
			hidden('coll_shared_item', JSON.stringify({ title: item.title, fields: item.fields }));
			['wanted', 'owned'].forEach(status => {
				const button = addIcon('button', status);
				button.type = 'submit';
				button.name = 'coll_shared_status';
				button.value = status;
				actions.appendChild(button);
			});
			heading.appendChild(actions);
		}
		card.appendChild(body);
		wrapper.appendChild(card);
		return wrapper;
	};
	const addLinks = (card, item, destination) => {
		const actions = element('div', 'coll-comparison-add-actions');
		['wanted', 'owned'].forEach(status => {
			const link = addIcon('a', status);
			const url = new URL(destination);
			url.hash = 'coll-add=' + encodeURIComponent(JSON.stringify({ kind: local.kind, title: item.title, fields: item.fields, status }));
			link.href = url.href;
			link.referrerPolicy = 'no-referrer';
			actions.appendChild(link);
		});
		(card.querySelector('.item-card-heading') || card.querySelector('.item-card-body')).appendChild(actions);
	};
	const normalize = value => String(value || '').normalize('NFKC').trim().replace(/\s+/g, ' ').toLowerCase();
	if (privateComparison) local.items.forEach(item => originalCards.push(remoteCard(item)));
	const key = item => {
		const fields = Object.fromEntries(item.fields.map(field => [field.key, normalize(field.raw)]));
		return fields.catalog_number
			? JSON.stringify(['catalog', fields.catalog_number, fields.origin_code || '', fields.year || ''])
			: JSON.stringify(['title', normalize(item.title)]);
	};
	const valid = data => data && data.version === 1 && typeof data.kind === 'string' && Array.isArray(data.items) && data.items.every(item => item && typeof item.title === 'string' && Array.isArray(item.fields) && item.fields.every(field => field && typeof field.key === 'string' && typeof field.raw === 'string'));
	form.addEventListener('submit', async event => {
		event.preventDefault();
		message.textContent = labels.loading;
		const button = form.querySelector('button');
		button.disabled = true;
		const controller = new AbortController();
		const timeout = setTimeout(() => controller.abort(), 20000);
		try {
			const url = new URL(document.getElementById('coll-compare-url').value);
			if (!['https:', 'http:'].includes(url.protocol) || url.username || url.password) throw new Error('url');
			url.hash = '';
			url.searchParams.set('format', 'json');
			const response = await fetch(url.href, { credentials: 'omit', referrerPolicy: 'no-referrer', cache: 'no-store', signal: controller.signal });
			if (!response.ok) throw new Error('http');
			const remote = await response.json();
			if (!valid(remote)) throw new Error('format');
			if (remote.kind !== local.kind) {
				message.textContent = labels.kind;
				return;
			}
			const localKeys = new Set(local.items.map(key));
			const remoteKeys = new Set(remote.items.map(key));
			const groups = {
				both: local.items.filter(item => remoteKeys.has(key(item))),
				local: local.items.filter(item => !remoteKeys.has(key(item))),
				remote: remote.items.filter(item => !localKeys.has(key(item)))
			};
			// Remove old actions when the user compares with a different collection.
			originalCards.forEach(card => {
				if (card.querySelectorAll) card.querySelectorAll('.coll-comparison-add-actions').forEach(actions => actions.remove());
			});
			grid.replaceChildren();
			grid.hidden = false;
			if (privateComparison) {
				const privateGrid = document.getElementById('coll-private-items');
				if (privateGrid) privateGrid.hidden = true;
			}
			const contents = element('nav', 'coll-comparison-toc');
			const contentsTitle = element('span', 'screen-reader-text', labels.contents);
			contentsTitle.id = 'coll-comparison-toc-title';
			contents.setAttribute('aria-labelledby', contentsTitle.id);
			contents.appendChild(contentsTitle);
			const legend = element('p', 'coll-comparison-legend');
			['wanted', 'owned'].forEach(status => {
				const key = element('span', 'coll-comparison-legend-key');
				key.appendChild(addIcon('span', status));
				key.appendChild(element('span', '', status === 'wanted' ? labels.wishlist : labels.owned));
				legend.appendChild(key);
			});
			legend.appendChild(element('span', 'coll-comparison-legend-description', labels.legend));
			const legendSlot = document.getElementById('coll-comparison-legend');
			if (legendSlot) {
				legendSlot.replaceChildren(legend);
				legendSlot.hidden = false;
			} else {
				contents.appendChild(legend);
			}
			grid.appendChild(contents);
			const groupLabel = name => {
				const collection = name === 'local' ? local : remote;
				const hasOwner = typeof collection.owner === 'string' && collection.owner.trim();
				const hasTitle = typeof collection.title === 'string' && collection.title.trim();
				const label = hasOwner && hasTitle && labels.collectionOn
					? labels.collectionOn.replace('%1$s', () => collection.title).replace('%2$s', () => collection.owner)
					: (hasTitle ? collection.title : collection.owner);
				return name !== 'both' && typeof label === 'string' && label.trim() && labels.onlyIn
					? labels.onlyIn.replace('%s', () => label)
					: labels[name];
			};
			Object.entries(groups).forEach(([name, items]) => {
				const heading = element('h2', 'coll-comparison-heading', groupLabel(name) + ' (' + items.length + ')');
				heading.id = 'coll-comparison-' + name;
				const jump = element('a', 'coll-comparison-jump');
				jump.appendChild(element('span', '', groupLabel(name)));
				jump.appendChild(element('span', 'coll-comparison-count', String(items.length)));
				jump.href = '#' + heading.id;
				contents.appendChild(jump);
				grid.appendChild(heading);
				items.forEach(item => {
					const card = name === 'remote' ? remoteCard(item, true) : originalCards[local.items.indexOf(item)];
					if (!privateComparison && name === 'local') {
						const destination = new URL(url.href);
						destination.searchParams.delete('format');
						addLinks(card, item, destination.href);
					}
					grid.appendChild(card);
				});
			});
			const viewControls = element('span', 'coll-comparison-views');
			viewLabels.forEach(label => viewControls.appendChild(label));
			if (viewControls.children.length) contents.appendChild(viewControls);
			message.textContent = '';
			// Keep the remote URL in this tab, including when returning from an item.
			if (typeof window !== 'undefined') {
				try { window.sessionStorage.setItem('coll-compare:' + window.location.pathname, url.href); } catch (error) { /* Storage may be disabled. */ }
			}
		} catch (error) {
			message.textContent = labels.error;
		} finally {
			clearTimeout(timeout);
			button.disabled = false;
		}
	});
	if (typeof window !== 'undefined') {
		let comparisonUrl = '';
		try {
			comparisonUrl = window.location.hash.startsWith('#compare=')
				? decodeURIComponent(window.location.hash.slice(9))
				: window.sessionStorage.getItem('coll-compare:' + window.location.pathname);
		} catch (error) { /* Malformed fragments or disabled storage leave the form usable. */ }
		if (comparisonUrl && safeUrl(comparisonUrl)) {
			document.getElementById('coll-compare-url').value = comparisonUrl;
			form.requestSubmit();
		}
	}
}());
