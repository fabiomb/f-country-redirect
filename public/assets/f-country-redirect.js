/* global FCountryRedirect */
( function () {
	'use strict';

	if ( typeof FCountryRedirect === 'undefined' || ! FCountryRedirect.endpoint ) {
		return;
	}

	var url = FCountryRedirect.endpoint +
		( FCountryRedirect.endpoint.indexOf( '?' ) === -1 ? '?' : '&' ) +
		'page_id=' + encodeURIComponent( FCountryRedirect.pageId );

	// Forward the simulated country from the current URL (not from the cacheable HTML),
	// so client mode behaves like server mode while testing. The server validates it.
	var testCountry = new URLSearchParams( window.location.search ).get( 'fcr_country' );
	if ( testCountry ) {
		url += '&fcr_country=' + encodeURIComponent( testCountry );
	}

	fetch( url, { credentials: 'same-origin' } )
		.then( function ( response ) {
			return response.json();
		} )
		.then( function ( data ) {
			if ( data && data.redirect ) {
				window.location.replace( FCountryRedirect.preserveQuery ? withQuery( data.redirect ) : data.redirect );
			}
		} )
		.catch( function () {
			// Fail silently: keep the visitor on the current page.
		} );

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
