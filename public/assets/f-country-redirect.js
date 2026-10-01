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
				window.location.replace( data.redirect );
			}
		} )
		.catch( function () {
			// Fail silently: keep the visitor on the current page.
		} );
} )();
