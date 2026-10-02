/* global FCRAdmin */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		initRepeater();
		initPagePicker();
		initSourceType();
		initDatabase();
	} );

	/**
	 * Rule source: show the content selector or the path field for the chosen type. The
	 * market lock row is hidden (and its fields disabled, so they are not sent) for path rules.
	 */
	function initSourceType() {
		var cell = document.querySelector( '.fcr-source' );
		if ( ! cell ) {
			return;
		}
		var lockRow = document.querySelector( '.fcr-lock-row' );
		function sync() {
			var checked = cell.querySelector( 'input[name="source_type"]:checked' );
			var byPath = checked && 'path' === checked.value;
			cell.querySelector( '.fcr-source-id' ).hidden = byPath;
			cell.querySelector( '.fcr-source-path' ).hidden = ! byPath;
			if ( lockRow ) {
				lockRow.hidden = byPath;
				lockRow.querySelectorAll( 'input, select' ).forEach( function ( field ) {
					field.disabled = byPath;
				} );
			}
		}
		cell.addEventListener( 'change', function ( e ) {
			if ( 'source_type' === e.target.name ) {
				sync();
			}
		} );
		sync();
	}

	var pickerUid = 0;

	/**
	 * Elements and state of a page selector, assigning the listbox id (and the
	 * combobox's aria-controls) the first time. Works for rows cloned from the template.
	 *
	 * @param {Element} el Any element inside the selector.
	 * @return {Object|null} Parts, or null when el is not inside a selector.
	 */
	function pickerParts( el ) {
		var picker = el.closest ? el.closest( '.fcr-page-picker' ) : null;
		if ( ! picker ) {
			return null;
		}
		var p = {
			picker: picker,
			id: picker.querySelector( '.fcr-page-id' ),
			input: picker.querySelector( '.fcr-page-search' ),
			list: picker.querySelector( '.fcr-page-results' ),
			clear: picker.querySelector( '.fcr-page-clear' ),
			status: picker.querySelector( '.fcr-page-status' ),
		};
		if ( ! p.list.id ) {
			pickerUid++;
			p.list.id = 'fcr-page-results-' + pickerUid;
			p.input.setAttribute( 'aria-controls', p.list.id );
		}
		if ( ! picker.fcrState ) {
			picker.fcrState = { timer: null, seq: 0, active: -1 };
		}
		p.state = picker.fcrState;
		return p;
	}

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
			var pickers = clone.querySelectorAll( '.fcr-page-search' );
			rows.appendChild( clone );
			pickers.forEach( pickerParts );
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
				row.querySelectorAll( '.fcr-page-search' ).forEach( function ( i ) {
					i.setAttribute( 'data-label', '' );
					i.setAttribute( 'aria-expanded', 'false' );
				} );
				row.querySelectorAll( '.fcr-page-clear, .fcr-page-results' ).forEach( function ( el ) {
					el.hidden = true;
				} );
			}
		} );
	}

	/**
	 * Searchable page selector (ARIA 1.2 combobox with a listbox popup) on the rules
	 * page. Searches by title or ID through admin-ajax (debounced); the hidden input
	 * keeps the page ID under the original field name. Event delegation on the form,
	 * so rows added from the template work too.
	 */
	function initPagePicker() {
		var form = document.querySelector( '.fcr-rule-form' );
		if ( ! form || typeof FCRAdmin === 'undefined' ) {
			return;
		}
		var DEBOUNCE = 250;

		form.querySelectorAll( '.fcr-page-search' ).forEach( pickerParts );

		function announce( p, text ) {
			if ( p.status ) {
				p.status.textContent = text;
			}
		}

		function options( p ) {
			return p.list.querySelectorAll( '[role="option"]' );
		}

		function open( p ) {
			p.list.hidden = false;
			p.input.setAttribute( 'aria-expanded', 'true' );
		}

		function close( p ) {
			p.list.hidden = true;
			p.input.setAttribute( 'aria-expanded', 'false' );
			p.input.removeAttribute( 'aria-activedescendant' );
			p.state.active = -1;
		}

		function setActive( p, index ) {
			var opts = options( p );
			if ( ! opts.length ) {
				return;
			}
			index = Math.max( 0, Math.min( index, opts.length - 1 ) );
			opts.forEach( function ( li, i ) {
				var on = i === index;
				li.classList.toggle( 'is-active', on );
				li.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			} );
			p.state.active = index;
			p.input.setAttribute( 'aria-activedescendant', opts[ index ].id );
			if ( opts[ index ].scrollIntoView ) {
				opts[ index ].scrollIntoView( { block: 'nearest' } );
			}
		}

		function message( p, text ) {
			p.list.textContent = '';
			var li = document.createElement( 'li' );
			li.className = 'fcr-page-empty';
			li.setAttribute( 'role', 'presentation' );
			li.textContent = text;
			p.list.appendChild( li );
			open( p );
			p.input.removeAttribute( 'aria-activedescendant' );
			p.state.active = -1;
			announce( p, text );
		}

		function pathOf( url ) {
			try {
				var u = new URL( url, window.location.href );
				return u.pathname + u.search;
			} catch ( e ) {
				return url;
			}
		}

		function render( p, items ) {
			if ( ! items.length ) {
				message( p, FCRAdmin.i18n.noResults );
				return;
			}
			p.list.textContent = '';
			items.forEach( function ( item, i ) {
				var li = document.createElement( 'li' );
				li.id = p.list.id + '-' + i;
				li.setAttribute( 'role', 'option' );
				li.setAttribute( 'aria-selected', 'false' );
				li.setAttribute( 'data-id', String( item.id ) );
				li.setAttribute( 'data-label', item.title + ' (#' + item.id + ')' );

				var title = document.createElement( 'span' );
				title.className = 'fcr-page-title';
				title.textContent = item.title;
				li.appendChild( title );
				if ( 'publish' !== item.status ) {
					var state = document.createElement( 'span' );
					state.className = 'fcr-page-state';
					state.textContent = item.status_label;
					li.appendChild( state );
				}
				var meta = document.createElement( 'span' );
				meta.className = 'fcr-page-meta';
				meta.textContent = ( 'any' === p.picker.getAttribute( 'data-post-type' ) && item.type_label ? item.type_label + ' · ' : '' ) +
					'#' + item.id + ' · ' + pathOf( item.permalink );
				li.appendChild( meta );
				p.list.appendChild( li );
			} );
			p.state.active = -1;
			p.input.removeAttribute( 'aria-activedescendant' );
			open( p );
			announce( p, FCRAdmin.i18n.results.replace( '%d', items.length ) );
		}

		function search( p ) {
			var seq = ++p.state.seq;
			announce( p, FCRAdmin.i18n.searching );
			var url = FCRAdmin.ajaxUrl +
				( FCRAdmin.ajaxUrl.indexOf( '?' ) === -1 ? '?' : '&' ) +
				'action=fcr_search_pages&nonce=' + encodeURIComponent( FCRAdmin.pagesNonce ) +
				'&post_type=' + encodeURIComponent( p.picker.getAttribute( 'data-post-type' ) || 'page' ) +
				'&context=' + encodeURIComponent( p.picker.getAttribute( 'data-context' ) || 'source' ) +
				'&q=' + encodeURIComponent( p.input.value.trim() );
			fetch( url, { credentials: 'same-origin' } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( seq !== p.state.seq ) {
						return; // A newer search is running.
					}
					if ( ! res || ! res.success || ! Array.isArray( res.data ) ) {
						message( p, res && res.data && res.data.message ? res.data.message : FCRAdmin.i18n.error );
						return;
					}
					render( p, res.data );
				} )
				.catch( function () {
					if ( seq === p.state.seq ) {
						message( p, FCRAdmin.i18n.error );
					}
				} );
		}

		function choose( p, li ) {
			var label = li.getAttribute( 'data-label' );
			p.id.value = li.getAttribute( 'data-id' );
			p.input.value = label;
			p.input.setAttribute( 'data-label', label );
			p.clear.hidden = false;
			close( p );
		}

		// Leaving without choosing restores the current selection's label.
		function revert( p ) {
			window.clearTimeout( p.state.timer );
			p.state.seq++;
			p.input.value = p.id.value ? ( p.input.getAttribute( 'data-label' ) || '' ) : '';
			close( p );
		}

		form.addEventListener( 'input', function ( e ) {
			if ( ! e.target.classList.contains( 'fcr-page-search' ) ) {
				return;
			}
			var p = pickerParts( e.target );
			if ( '' === p.input.value.trim() ) {
				// Emptying the field removes the selection.
				p.id.value = '';
				p.input.setAttribute( 'data-label', '' );
				p.clear.hidden = true;
			}
			window.clearTimeout( p.state.timer );
			p.state.timer = window.setTimeout( function () {
				search( p );
			}, DEBOUNCE );
		} );

		form.addEventListener( 'keydown', function ( e ) {
			if ( ! e.target.classList.contains( 'fcr-page-search' ) ) {
				return;
			}
			var p = pickerParts( e.target );
			var isOpen = ! p.list.hidden;
			var count = options( p ).length;

			switch ( e.key ) {
				case 'ArrowDown':
					e.preventDefault();
					if ( ! isOpen || ! count ) {
						if ( count ) {
							open( p );
							setActive( p, 0 );
						} else {
							search( p );
						}
					} else {
						setActive( p, p.state.active + 1 );
					}
					break;
				case 'ArrowUp':
					if ( isOpen && count ) {
						e.preventDefault();
						setActive( p, p.state.active <= 0 ? 0 : p.state.active - 1 );
					}
					break;
				case 'Enter':
					if ( isOpen ) {
						e.preventDefault(); // Never submit the form while the list is open.
						var opts = options( p );
						if ( p.state.active >= 0 ) {
							choose( p, opts[ p.state.active ] );
						} else if ( 1 === opts.length ) {
							choose( p, opts[ 0 ] );
						}
					}
					break;
				case 'Escape':
					if ( isOpen ) {
						e.preventDefault();
						close( p );
					} else {
						revert( p );
					}
					break;
				case 'Tab':
					if ( isOpen ) {
						close( p );
					}
					break;
			}
		} );

		// Pick with the mouse without losing the input focus first.
		form.addEventListener( 'mousedown', function ( e ) {
			var li = e.target.closest ? e.target.closest( '.fcr-page-results [role="option"]' ) : null;
			if ( ! li ) {
				return;
			}
			e.preventDefault();
			choose( pickerParts( li ), li );
		} );

		form.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest ? e.target.closest( '.fcr-page-clear' ) : null;
			if ( ! btn ) {
				return;
			}
			var p = pickerParts( btn );
			p.id.value = '';
			p.input.value = '';
			p.input.setAttribute( 'data-label', '' );
			btn.hidden = true;
			close( p );
			p.input.focus();
		} );

		// Focus leaving the selector (from the input or the clear button) cancels typing.
		form.addEventListener( 'focusout', function ( e ) {
			var p = pickerParts( e.target );
			if ( ! p || ( e.relatedTarget && p.picker.contains( e.relatedTarget ) ) ) {
				return;
			}
			revert( p );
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
