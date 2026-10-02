/* global FCountryRedirect */
/*
 * F Country Redirect: client (cache) mode. Printed inline at the top of <head> on
 * source pages and market-locked destination pages, after the FCountryRedirect config
 * object. Asks the REST endpoint where this visitor must go and redirects; fails
 * silently otherwise.
 *
 * Anti-flicker (optional): hides <html> until the answer arrives. The page is shown
 * again on "no redirect", on any error and after the safety timeout, so it can never
 * stay hidden. Without JavaScript nothing is hidden (the style is added here).
 */
( function () {
	'use strict';

	if ( typeof FCountryRedirect === 'undefined' || ! FCountryRedirect.endpoint ) {
		return;
	}

	var root = document.documentElement;
	var timer = null;
	var hidden = false;

	/**
	 * Show the page again (idempotent).
	 */
	function reveal() {
		if ( timer ) {
			window.clearTimeout( timer );
			timer = null;
		}
		if ( hidden ) {
			hidden = false;
			root.classList.remove( 'fcr-pending' );
		}
	}

	/**
	 * (Re)start the safety timer that shows the page if nothing else does.
	 */
	function armTimer() {
		if ( timer ) {
			window.clearTimeout( timer );
		}
		timer = window.setTimeout( reveal, FCountryRedirect.timeout || 1500 );
	}

	try {
		if ( FCountryRedirect.antiFlicker ) {
			var style = document.createElement( 'style' );
			style.id = 'fcr-anti-flicker';
			style.textContent = 'html.fcr-pending{visibility:hidden!important}';
			( document.head || root ).appendChild( style );
			root.classList.add( 'fcr-pending' );
			hidden = true;
			armTimer();
			// A page restored from the back/forward cache must never come back hidden.
			window.addEventListener( 'pageshow', function ( event ) {
				if ( event.persisted ) {
					reveal();
				}
			} );
		}

		var url = FCountryRedirect.endpoint +
			( FCountryRedirect.endpoint.indexOf( '?' ) === -1 ? '?' : '&' ) +
			'page_id=' + encodeURIComponent( FCountryRedirect.pageId );

		// Path rules (#22): the server matches the path of this URL, not a page id.
		if ( FCountryRedirect.byPath ) {
			url += '&path=' + encodeURIComponent( window.location.pathname );
		}

		// Forward the simulated country from the current URL (not from the cacheable HTML),
		// so client mode behaves like server mode while testing. The server validates it.
		var testCountry = new URLSearchParams( window.location.search ).get( 'fcr_country' );
		if ( testCountry ) {
			url += '&fcr_country=' + encodeURIComponent( testCountry );
		}

		fetch( url, { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( data ) {
				if ( data && data.redirect ) {
					// Stay hidden while the browser navigates; the timer is restarted so a
					// navigation that never happens still shows the page.
					if ( hidden ) {
						armTimer();
					}
					window.location.replace( FCountryRedirect.preserveQuery ? withQuery( data.redirect ) : data.redirect );
				} else {
					reveal();
				}
			} )
			.catch( reveal ); // Fail silently: keep the visitor on the current page.
	} catch ( e ) {
		reveal();
	}

	/**
	 * Base key of a query param ('a[]' => 'a').
	 *
	 * @param {string} key Param name.
	 * @return {string} Base key.
	 */
	function baseKey( key ) {
		var bracket = key.indexOf( '[' );
		return bracket === -1 ? key : key.slice( 0, bracket );
	}

	/**
	 * Merge the current page's query args (utm_*, gclid…) and hash into the target.
	 * Skips fcr_country, WordPress routing vars and keys the target already has.
	 *
	 * @param {string} target Redirect URL.
	 * @return {string} URL with the merged query.
	 */
	function withQuery( target ) {
		try {
			var dest = new URL( target, window.location.href );
			var drop = FCountryRedirect.dropParams || [];
			var skip = Object.create( null );
			skip.fcr_country = true;
			drop.forEach( function ( key ) {
				skip[ key ] = true;
			} );
			dest.searchParams.forEach( function ( value, key ) {
				skip[ baseKey( key ) ] = true;
			} );
			new URLSearchParams( window.location.search ).forEach( function ( value, key ) {
				if ( ! skip[ baseKey( key ) ] ) {
					dest.searchParams.append( key, value );
				}
			} );
			if ( ! dest.hash && window.location.hash ) {
				dest.hash = window.location.hash;
			}
			return dest.toString();
		} catch ( e ) {
			return target;
		}
	}
} )();
