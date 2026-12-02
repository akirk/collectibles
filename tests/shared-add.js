/* Run with node tests/shared-add.js. No network or WordPress required. */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('assets/shared-add.js', 'utf8');
const item = { kind: 'lego', title: '<script>Set</script>', fields: [{ key: 'set_number', raw: '123' }], status: 'wanted' };
const run = (payload, owner = true) => {
	let submitted = false;
	const form = { elements: { coll_shared_item: {}, coll_shared_status: {} }, requestSubmit() { submitted = true; } };
	const login = { href: 'https://mine.example/wp-login.php' };
	const section = { hidden: true, querySelector: selector => selector === 'form' ? (owner ? form : null) : login };
	const href = 'https://mine.example/collectibles/lego/#coll-add=' + encodeURIComponent(JSON.stringify(payload));
	vm.runInNewContext(source, {
		document: { getElementById: id => id === 'coll-shared-add' ? section : { textContent: JSON.stringify({ kind: 'lego' }) } },
		window: { location: new URL(href) }, URL
	});
	return { submitted, form, section, login, href };
};
const owner = run(item);
assert.equal(owner.submitted, true);
assert.equal(owner.form.elements.coll_shared_status.value, 'wanted');
assert.deepEqual(JSON.parse(owner.form.elements.coll_shared_item.value), { title: item.title, fields: item.fields });
assert.equal(run({ ...item, status: 'owned' }).form.elements.coll_shared_status.value, 'owned');
assert.equal(run({ ...item, kind: 'coins' }).submitted, false);
assert.equal(run({ ...item, status: 'sold' }).submitted, false);
const guest = run(item, false);
assert.equal(guest.submitted, false);
assert.equal(new URL(guest.login.href).searchParams.get('redirect_to'), guest.href);
console.log('Shared addition handoff checks passed.');
