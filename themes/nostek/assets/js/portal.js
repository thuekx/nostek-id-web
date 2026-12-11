/**
 * Hand-off to the Nostek portal (SITE-SPLIT-1, CL-NOSTEK-20261122-01).
 *
 * Links marked data-nk-portal stay plain links: without JavaScript, on
 * middle-click, Ctrl/Cmd-click or "open in new tab" they simply open. On a
 * normal click the link shows three short steps, checks that the portal
 * answers (no-cors fetch, no cookies, no data sent, 2.5 s timeout) and then
 * navigates; the whole hand-off takes at most 1.5 s after the check. When the
 * portal does not answer, it says so with "Coba lagi" and "Hubungi kami"
 * instead of a dead click. Reduced motion = text only.
 */
( function () {
	'use strict';

	var T = {
		check: 'Memeriksa portal…',
		prep: 'Menyiapkan akun…',
		open: 'Membuka portal aman…',
		down: 'Portal sedang tidak bisa dihubungi.',
		retry: 'Coba lagi',
		contact: 'Hubungi kami'
	};
	var CONTACT = '/support/request/';
	var reduce = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function reachable( url ) {
		if ( ! window.fetch ) {
			return Promise.resolve( true );
		}
		var origin = url.replace( /^(https:\/\/[^\/]+).*$/, '$1/' );
		var timer;
		return Promise.race( [
			window.fetch( origin, { mode: 'no-cors', cache: 'no-store', credentials: 'omit' } ).then( function () {
				return true;
			} ),
			new Promise( function ( resolve ) {
				timer = window.setTimeout( function () {
					resolve( false );
				}, 2500 );
			} )
		] ).catch( function () {
			return false;
		} ).then( function ( ok ) {
			window.clearTimeout( timer );
			return ok;
		} );
	}

	/* Consent-gated: gtag exists only after the visitor allowed analytics. */
	function track( result ) {
		if ( typeof window.gtag === 'function' ) {
			window.gtag( 'event', 'portal_handoff', { product: 'portal', plan: '', result: result } );
		}
	}

	function status( link ) {
		var box = link.nextElementSibling;
		if ( ! box || ! box.classList.contains( 'nk-portal-status' ) ) {
			box = document.createElement( 'span' );
			box.className = 'nk-portal-status';
			box.setAttribute( 'role', 'status' );
			box.setAttribute( 'aria-live', 'polite' );
			link.parentNode.insertBefore( box, link.nextSibling );
		}
		return box;
	}

	function go( link ) {
		var box = status( link );
		var url = link.href;
		var delay = reduce ? 0 : 350;
		link.setAttribute( 'aria-busy', 'true' );
		link.classList.add( 'is-busy' );
		box.className = 'nk-portal-status is-open';
		box.textContent = T.check;
		reachable( url ).then( function ( ok ) {
			track( ok ? 'ok' : 'unreachable' );
			if ( ! ok ) {
				link.removeAttribute( 'aria-busy' );
				link.classList.remove( 'is-busy' );
				box.className = 'nk-portal-status is-open is-down';
				box.textContent = T.down + ' ';
				var retry = document.createElement( 'button' );
				retry.type = 'button';
				retry.textContent = T.retry;
				retry.addEventListener( 'click', function () {
					go( link );
				} );
				var contact = document.createElement( 'a' );
				contact.href = CONTACT;
				contact.textContent = T.contact;
				box.appendChild( retry );
				box.appendChild( document.createTextNode( ' · ' ) );
				box.appendChild( contact );
				return;
			}
			box.textContent = T.prep;
			window.setTimeout( function () {
				box.textContent = T.open;
				window.setTimeout( function () {
					window.location.assign( url );
				}, delay );
			}, delay );
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest ? e.target.closest( 'a[data-nk-portal]' ) : null;
		if ( ! link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey ) {
			return;
		}
		e.preventDefault();
		if ( link.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}
		go( link );
	} );
}() );
