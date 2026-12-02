/* Run with node tests/comparison.js. No network or browser required. */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const item = (title, catalog, year = '2000') => ({ title, fields: [
	{ key: 'catalog_number', raw: catalog }, { key: 'origin_code', raw: 'at' }, { key: 'year', raw: year }
] });
const createElement = () => ({ setAttribute(name, value) { this[name] = value; }, textContent: '', children: [], appendChild(child) { this.children.push(child); } });
const nodes = new Map();
const node = id => {
	if (!nodes.has(id)) nodes.set(id, { textContent: '', children: [], appendChild(child) { this.children.push(child); }, replaceChildren() { this.children = []; } });
	return nodes.get(id);
};
const local = { version: 1, kind: 'coins', items: [item('Local title', 'KM 1'), item('Local only', 'KM 2'), item('Title match', '')] };
node('coll-compare-data').textContent = JSON.stringify(local);
node('coll-public-items').children = local.items.map((item, index) => ({ original: index, children: [], appendChild(child) { child.remove = () => { this.children = this.children.filter(value => value !== child); }; this.children.push(child); }, querySelectorAll() { return this.children; }, querySelector() { return this; } }));
node('coll-compare-labels').textContent = JSON.stringify({ legend: 'Use these buttons below to return to your collection to review and save the item.', both: 'Both', local: 'Local', remote: 'Remote', loading: 'loading', done: 'done', wishlist: 'Add to wishlist', owned: 'I own this, too', error: 'error', kind: 'kind' });
node('coll-compare-url').value = 'https://other.example/collectibles/test/';
let submit;
node('coll-compare-form').addEventListener = (name, callback) => { submit = callback; };
node('coll-compare-form').querySelector = () => node('button');
let remote = { version: 1, kind: 'coins', items: [item('Different title', 'km 1'), item('<script>remote only</script>', 'KM 3'), item(' title MATCH ', '')] };
remote.url = 'https://other.example/collectibles/mine/';
remote.items[1].url = 'javascript:alert(1)';
remote.items[1].photos = [{ thumbnail: 'javascript:alert(1)' }];
let requested;
vm.runInNewContext(fs.readFileSync('assets/compare.js', 'utf8'), {
	document: { querySelectorAll: () => [], getElementById: id => id === 'coll-comparison-legend' ? null : node(id), createElement, createElementNS: createElement },
	URL, AbortController, setTimeout, clearTimeout,
	fetch: async (url, options) => { requested = { url, options }; return { ok: true, json: async () => remote }; }
});
(async () => {
	const comparison = submit({ preventDefault() {} });
	assert.equal(node('coll-compare-message').textContent, 'loading');
	assert.equal(node('button').disabled, true);
	await comparison;
	assert.equal(node('coll-compare-message').textContent, '');
	assert.equal(node('button').disabled, false);
	assert.equal(requested.url, 'https://other.example/collectibles/test/?format=json');
	assert.equal(requested.options.credentials, 'omit');
	assert.equal(requested.options.referrerPolicy, 'no-referrer');
	const grouped = node('coll-public-items').children;
	assert.equal(grouped[0].className, 'coll-comparison-toc');
	assert.equal(grouped[0].children[1].className, 'coll-comparison-legend');
	assert.equal(grouped[0].children[1].children[2].textContent, 'Use these buttons below to return to your collection to review and save the item.');
	assert.deepEqual(grouped[0].children.slice(2).map(link => link.href), ['#coll-comparison-both', '#coll-comparison-local', '#coll-comparison-remote']);
	assert.equal(grouped[1].id, 'coll-comparison-both');
	assert.deepEqual(grouped.filter(child => child.className === 'coll-comparison-heading').map(child => child.textContent), ['Both (2)', 'Local (1)', 'Remote (1)']);
	assert.equal(grouped[2].original, 0);
	assert.equal(grouped[3].original, 2);
	assert.equal(grouped[5].original, 1);
	const publicActions = grouped[5].children.find(child => child.className === 'coll-comparison-add-actions');
	assert.equal(publicActions.children.length, 2);
	assert.equal(publicActions.children[0]['aria-label'], 'Add to wishlist');
	assert.equal(publicActions.children[0].children[0]['aria-hidden'], 'true');
	assert.equal(publicActions.children[1]['aria-label'], 'I own this, too');
	const wishlistUrl = new URL(publicActions.children[0].href);
	assert.equal(wishlistUrl.origin + wishlistUrl.pathname, 'https://other.example/collectibles/test/');
	assert.equal(wishlistUrl.searchParams.has('format'), false);
	const addition = JSON.parse(decodeURIComponent(wishlistUrl.hash.slice(10)));
	assert.equal(addition.title, 'Local only');
	assert.equal(addition.status, 'wanted');
	assert.equal(addition.kind, local.kind);
	assert.equal(publicActions.children[0].referrerPolicy, 'no-referrer');

	const remoteCard = grouped[7];
	assert.equal(remoteCard.className, 'coll-public-card');
	assert.equal(remoteCard.children[0].children[0].children[0].href, undefined);
	assert.equal(remoteCard.children[0].children[0].children[0].children[0].className, 'kind-icon');
	assert.equal(remoteCard.children[0].children[1].children[0].children[0].children[0].textContent, '<script>remote only</script>');
	// Collection names identify both sides, rendered as text even if they contain markup.
	local.title = 'Hogwarts LEGO';
	local.owner = 'Alex Kirk';
	remote.title = '<b>My LEGO</b>';
	const namedLabels = JSON.parse(node('coll-compare-labels').textContent);
	namedLabels.onlyIn = 'Only in %s';
	namedLabels.collectionOn = '%1$s by %2$s';
	node('coll-compare-labels').textContent = JSON.stringify(namedLabels);
	// A repeated comparison must reuse the original cards, without duplicating headings.
	await submit({ preventDefault() {} });
	assert.equal(node('coll-public-items').children.length, 8);
	remote.kind = 'banknotes';
	await submit({ preventDefault() {} });
	assert.equal(node('coll-compare-message').textContent, 'kind');
	assert.equal(node('coll-public-items').children.length, 8);
	remote = { items: [{ title: 'broken' }] };
	await submit({ preventDefault() {} });
	assert.equal(node('coll-compare-message').textContent, 'error');
	assert.equal(node('button').disabled, false);
	// Private comparison cards must not expose the expanded public detail/photo block.
	const stored = new Map();
	let restored = false;
	node('coll-compare-form').requestSubmit = () => { restored = true; };
	const privateLabels = JSON.parse(node('coll-compare-labels').textContent);
	Object.assign(privateLabels, { addUrl: 'https://local.example/collectibles/1/item/new', addNonce: 'test-nonce', wishlist: 'Add to wishlist', owned: 'I own this, too' });
	node('coll-compare-labels').textContent = JSON.stringify(privateLabels);
	node('coll-compare-data').textContent = JSON.stringify(local);
	node('coll-compare-form').dataset = { private: '1' };
	node('coll-compare-prompt').addEventListener = () => {};
	node('coll-public-items').replaceChildren();
	remote = { version: 1, kind: 'coins', title: 'My LEGO', owner: '<b>Oskar</b>', items: [item('Remote', 'KM 3')] };
	remote.items[0].photos = [{ thumbnail: 'https://example.org/photo.jpg' }];
	vm.runInNewContext(fs.readFileSync('assets/compare.js', 'utf8'), {
		document: { querySelectorAll: () => [], getElementById: id => id === 'coll-comparison-legend' ? null : node(id), createElement, createElementNS: createElement },
		window: { location: { pathname: '/collectibles/1/', hash: '#compare=' + encodeURIComponent('https://other.example/shared/') }, sessionStorage: { getItem: key => stored.get(key), setItem: (key, value) => stored.set(key, value) } },
		URL, AbortController, setTimeout, clearTimeout,
		fetch: async () => ({ ok: true, json: async () => remote })
	});
	assert.equal(restored, true, 'Comparison shortcut starts the comparison');
	assert.equal(node('coll-compare-url').value, 'https://other.example/shared/');
	await submit({ preventDefault() {} });
	assert.equal(stored.get('coll-compare:/collectibles/1/'), 'https://other.example/shared/?format=json');
	assert.deepEqual(node('coll-public-items').children.filter(child => child.className === 'coll-comparison-heading').map(child => child.textContent), ['Both (0)', 'Only in Hogwarts LEGO by Alex Kirk (3)', 'Only in My LEGO by <b>Oskar</b> (1)']);
	const privateCards = node('coll-public-items').children.filter(child => child.className === 'coll-public-card');
	assert.equal(privateCards.length, 4);
	privateCards.forEach(wrapper => {
		const body = wrapper.children[0].children[1];
		assert.equal(body.children.some(child => child.className === 'coll-public-expanded'), false);
	});
	const forms = privateCards.map(wrapper => wrapper.children[0].children[1].children[0].children.find(child => child.className === 'coll-comparison-add-actions')).filter(Boolean);
	assert.equal(forms.length, 1, 'Only remote-only cards offer creation');
	assert.equal(forms[0].method, 'post');
	assert.equal(forms[0].action, privateLabels.addUrl);
	assert.deepEqual(forms[0].children.filter(child => child.type === 'submit').map(child => child.value), ['wanted', 'owned']);
	assert.equal(forms[0].children.find(child => child.name === 'coll_nonce').value, 'test-nonce');
	const payload = JSON.parse(forms[0].children.find(child => child.name === 'coll_shared_item').value);
	assert.equal(payload.title, 'Remote');
	assert.equal(payload.photos, undefined, 'Photos must not be copied');
	console.log('Client comparison checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
