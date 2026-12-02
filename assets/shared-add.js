/* Add links carry only public item data in a fragment, read on the owner's site. */
(function () {
	'use strict';
	const section = document.getElementById('coll-shared-add');
	if (!section || !window.location.hash.startsWith('#coll-add=')) return;
	try {
		const item = JSON.parse(decodeURIComponent(window.location.hash.slice(10)));
		const collection = JSON.parse(document.getElementById('coll-compare-data').textContent);
		if (!item || item.kind !== collection.kind || typeof item.title !== 'string' || !Array.isArray(item.fields) || !['wanted', 'owned'].includes(item.status)) return;
		section.hidden = false;
		const form = section.querySelector('form');
		if (form) {
			form.elements.coll_shared_item.value = JSON.stringify({ title: item.title, fields: item.fields });
			form.elements.coll_shared_status.value = item.status;
			form.requestSubmit();
		} else {
			const login = section.querySelector('[data-coll-add-login]');
			if (login) {
				const url = new URL(login.href);
				url.searchParams.set('redirect_to', window.location.href);
				login.href = url.href;
			}
		}
	} catch (error) { /* Invalid fragments do not change the public page. */ }
}());
