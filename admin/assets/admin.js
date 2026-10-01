/* global FCRAdmin */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		initRepeater();
		initDatabase();
	} );

	/**
	 * Country group repeater on the rules page.
	 */
	function initRepeater() {
		var addBtn = document.getElementById( 'fcr-add-row' );
		var rows = document.getElementById( 'fcr-country-rows' );
		var tpl = document.getElementById( 'fcr-row-template' );
		if ( ! addBtn || ! rows || ! tpl ) {
			return;
		}

		addBtn.addEventListener( 'click', function () {
			var clone = tpl.content.cloneNode( true );
			rows.appendChild( clone );
		} );

		rows.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '.fcr-remove-row' );
			if ( ! btn ) {
				return;
			}
			var all = rows.querySelectorAll( '.fcr-country-row' );
			if ( all.length > 1 ) {
				btn.closest( '.fcr-country-row' ).remove();
			} else {
				var row = btn.closest( '.fcr-country-row' );
				row.querySelectorAll( 'input' ).forEach( function ( i ) {
					i.value = '';
				} );
				row.querySelectorAll( 'select' ).forEach( function ( s ) {
					s.selectedIndex = 0;
				} );
			}
		} );
	}

	/**
	 * Database download / update on the database page.
	 */
	function initDatabase() {
		var startBtn = document.getElementById( 'fcr-db-start' );
		var clearBtn = document.getElementById( 'fcr-db-clear' );
		if ( ! startBtn && ! clearBtn ) {
			return;
		}

		var box = document.getElementById( 'fcr-db-progress' );
		var text = box ? box.querySelector( '.fcr-progress-text' ) : null;

		/**
		 * Show the status box. The download gives no real progress, so the bar is
		 * indeterminate while working and solid when done.
		 *
		 * @param {string} state   'working' | 'done' | 'error'.
		 * @param {string} message Text announced through aria-live.
		 */
		function setStatus( state, message ) {
			if ( box ) {
				box.style.display = 'block';
				box.classList.toggle( 'is-working', 'working' === state );
				box.classList.toggle( 'is-done', 'done' === state );
				box.classList.toggle( 'is-error', 'error' === state );
				box.setAttribute( 'aria-busy', 'working' === state ? 'true' : 'false' );
			}
			if ( text ) {
				text.textContent = message;
			}
		}

		function errorMessage( res ) {
			return res && res.data && res.data.message ? res.data.message : FCRAdmin.i18n.error;
		}

		function post( action ) {
			var body = new FormData();
			body.append( 'action', action );
			body.append( 'nonce', FCRAdmin.nonce );
			return fetch( FCRAdmin.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body,
			} ).then( function ( r ) {
				return r.json();
			} );
		}

		if ( startBtn ) {
			startBtn.addEventListener( 'click', function () {
				startBtn.disabled = true;
				setStatus( 'working', FCRAdmin.i18n.working );
				post( 'fcr_db_update' ).then( function ( res ) {
					if ( ! res || ! res.success ) {
						setStatus( 'error', errorMessage( res ) );
						startBtn.disabled = false;
						return;
					}
					setStatus( 'done', res.data && res.data.message ? res.data.message : FCRAdmin.i18n.done );
					// Leave time to read the SSL warning before reloading.
					window.setTimeout( function () {
						window.location.reload();
					}, res.data && res.data.insecure ? 5000 : 900 );
				} ).catch( function () {
					setStatus( 'error', FCRAdmin.i18n.error );
					startBtn.disabled = false;
				} );
			} );
		}

		if ( clearBtn ) {
			clearBtn.addEventListener( 'click', function () {
				if ( ! window.confirm( FCRAdmin.i18n.confirm ) ) {
					return;
				}
				clearBtn.disabled = true;
				post( 'fcr_db_clear' ).then( function ( res ) {
					if ( ! res || ! res.success ) {
						setStatus( 'error', errorMessage( res ) );
						clearBtn.disabled = false;
						return;
					}
					window.location.reload();
				} ).catch( function () {
					setStatus( 'error', FCRAdmin.i18n.error );
					clearBtn.disabled = false;
				} );
			} );
		}
	}
} )();
