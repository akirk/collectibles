/* Load private series membership without delaying the book detail page. */
( function () {
	'use strict';
	if ( ! window.fetch ) return;
	document.querySelectorAll( '[data-coll-book-series]' ).forEach( function ( panel ) {
		var results = panel.querySelector( '[data-series-results]' );
		var message = panel.querySelector( '[data-series-message]' );
		var retry = panel.querySelector( '[data-series-retry]' );
		var pending = false;
		var loadingMessage = message.textContent;
		async function load() {
			if ( pending ) return;
			pending = true;
			retry.hidden = true;
			message.textContent = loadingMessage;
			message.hidden = false;
			results.hidden = true;
			var serverMessage = '';
			panel.setAttribute( 'aria-busy', 'true' );
			var language = panel.querySelector( '[data-series-language]' );
			if ( language ) language.disabled = true;
			try {
				var url = new URL( panel.dataset.url, window.location.href );
				if ( language ) url.searchParams.set( 'language', language.value );
				var response = await fetch( url.href, { credentials: 'same-origin', headers: { Accept: 'application/json' } } );
				var data = await response.json();
				if ( ! response.ok || ! data.success || ! data.data || typeof data.data.html !== 'string' ) {
					serverMessage = data.data && typeof data.data.message === 'string' ? data.data.message : '';
					throw new Error( serverMessage || panel.dataset.error );
				}
				// HTML comes from our authenticated endpoint; remote text is escaped in PHP.
				results.innerHTML = data.data.html;
				results.hidden = false;
				message.hidden = true;
			} catch ( error ) {
				message.textContent = serverMessage || panel.dataset.error;
				message.hidden = false;
				retry.hidden = false;
			} finally {
				pending = false;
				if ( language ) language.disabled = false;
				panel.removeAttribute( 'aria-busy' );
			}
		}
		retry.addEventListener( 'click', load );
		panel.addEventListener( 'change', function ( event ) {
			if ( event.target.matches( '[data-series-language]' ) ) load();
		} );
		if ( panel.dataset.loaded !== 'true' ) load();
	} );
} )();
