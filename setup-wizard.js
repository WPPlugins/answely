/**
 * Answely setup assistant (Settings → Answely → Setup assistant).
 *
 * Shows one step at a time, saves each step through admin-ajax.php (helpers
 * from admin.js: window.answelyUi) and moves focus to the heading of the
 * new step. Texts: window.answelyAdmin and window.answelyWizard.
 */
( function ( d, w, ui, c, t ) {
	'use strict';
	var root = d.querySelector( '[data-answely-wizard]' );
	if ( ! root || ! ui || ! c || ! t ) {
		return;
	}
	root.hidden = false;

	var steps = [].slice.call( root.querySelectorAll( '[data-answely-step]' ) );
	var navs = [].slice.call( root.querySelectorAll( '[data-answely-nav]' ) );
	var calm = !! ( w.matchMedia && w.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
	var current = 1;
	var reached = 1;
	var connected = [ 'ok', 'inactive' ].indexOf( root.getAttribute( 'data-state' ) ) >= 0;

	function $( sel ) {
		return root.querySelector( sel );
	}

	function nextButton( n ) {
		var s = steps[ n - 1 ];
		return s ? s.querySelector( '.answely-wz__foot .button-primary' ) : null;
	}

	function go( n, focus ) {
		n = Math.max( 1, Math.min( steps.length, n ) );
		current = n;
		reached = Math.max( reached, n );
		steps.forEach( function ( s, i ) {
			s.hidden = i + 1 !== n;
		} );
		navs.forEach( function ( li, i ) {
			var k = i + 1;
			var b = li.querySelector( 'button' );
			li.classList.toggle( 'is-current', k === n );
			li.classList.toggle( 'is-done', k < n || ( k < reached && k !== n ) );
			b.disabled = k > reached;
			if ( k === n ) {
				b.setAttribute( 'aria-current', 'step' );
			} else {
				b.removeAttribute( 'aria-current' );
			}
		} );
		root.setAttribute( 'data-step', String( n ) );
		if ( n === 2 ) {
			var nb = nextButton( 2 );
			if ( nb ) {
				nb.disabled = ! connected;
			}
		}
		if ( history.replaceState ) {
			history.replaceState( null, '', '#step-' + n );
		}
		if ( focus ) {
			var h = steps[ n - 1 ].querySelector( 'h2' );
			w.scrollTo( { top: 0, behavior: calm ? 'auto' : 'smooth' } );
			if ( h ) {
				h.focus( { preventScroll: true } );
			}
			if ( n === 2 && ! connected ) {
				var k = $( '#answely-wz-key' );
				if ( k ) {
					k.focus( { preventScroll: true } );
				}
			}
		}
	}

	// 2. Connect.
	function connect( btn ) {
		var input = $( '#answely-wz-key' );
		var out = $( '#answely-wz-key-out' );
		var v = input.value.trim();
		var k = ui.keyFrom( v ) || v;
		if ( ! k ) {
			ui.box( out, 'is-bad', t.needKey );
			input.focus();
			return;
		}
		ui.post( 'answely_wizard_key', { key: k }, out, btn, function ( r ) {
			ui.showResult( out, r );
			if ( r.key ) {
				input.value = r.key;
			}
			connected = !! r.go;
			var nb = nextButton( 2 );
			if ( nb ) {
				nb.disabled = ! connected;
				if ( connected ) {
					nb.focus();
				}
			}
			if ( r.consent ) {
				var wait = $( '#answely-wz-wait' );
				var note = $( '.answely-wz__consent-note' );
				if ( wait ) {
					wait.checked = true;
				}
				if ( note ) {
					note.hidden = false;
				}
			}
		} );
	}

	// 3. Display & privacy.
	function saveDisplay( btn ) {
		var load = root.querySelector( 'input[name="answely-wz-load"]:checked' );
		var wpc = $( '#answely-wz-wpc' );
		var cat = $( '#answely-wz-category' );
		var data = {
			load: load ? load.value : 'everywhere',
			wait: $( '#answely-wz-wait' ).checked ? '1' : '0',
			locale: $( '#answely-wz-locale' ).value,
		};
		if ( wpc ) {
			data.wpc = wpc.checked ? '1' : '0';
		}
		if ( cat ) {
			data.category = cat.value;
		}
		var out = $( '#answely-wz-display-out' );
		ui.post( 'answely_wizard_display', data, out, btn, function ( r ) {
			if ( r.level === 'ok' ) {
				out.hidden = true;
				go( 4, true );
			} else {
				ui.showResult( out, r );
			}
		} );
	}

	var wpcBox = $( '#answely-wz-wpc' );
	var catBox = $( '#answely-wz-category' );
	if ( wpcBox && catBox ) {
		var follow = function () {
			catBox.disabled = ! wpcBox.checked;
		};
		wpcBox.addEventListener( 'change', follow );
		follow();
	}

	// 4. Content sync.
	var syncBox = $( '#answely-wz-sync' );
	var syncFields = $( '#answely-wz-sync-fields' );
	function followSync() {
		if ( syncBox && syncFields ) {
			syncFields.hidden = ! syncBox.checked;
			syncBox.setAttribute( 'aria-expanded', syncBox.checked ? 'true' : 'false' );
		}
	}
	if ( syncBox ) {
		syncBox.addEventListener( 'change', followSync );
		followSync();
	}

	function saveSync( btn ) {
		var out = $( '#answely-wz-sync-out' );
		var types = [].slice.call( root.querySelectorAll( 'input[name="answely-wz-types"]:checked' ) ).map( function ( x ) {
			return x.value;
		} );
		var token = $( '#answely-wz-token' );
		ui.post( 'answely_wizard_sync', { an: syncBox && syncBox.checked ? '1' : '0', types: types.join( ',' ), token: token ? token.value : '' }, out, btn, function ( r ) {
			ui.showResult( out, r );
			if ( token && r.level !== 'bad' ) {
				token.value = '';
			}
			if ( r.go ) {
				w.setTimeout( function () {
					out.hidden = true;
					go( 5, true );
				}, calm ? 0 : 900 );
			}
		} );
	}

	// 5. Try it: the live link follows the last question.
	var live = $( '[data-answely-live]' );
	d.addEventListener( 'answely:asked', function ( e ) {
		if ( live && e.detail && e.detail.q ) {
			var u = new URL( root.getAttribute( 'data-home' ) );
			u.searchParams.set( 's', e.detail.q );
			live.href = u.href;
		}
	} );

	function makePage( btn ) {
		var out = $( '#answely-wz-page-out' );
		ui.post( 'answely_wizard_page', {}, out, btn, function ( r ) {
			ui.showResult( out, r );
			if ( r.edit ) {
				var p = d.createElement( 'p' );
				var a = d.createElement( 'a' );
				a.href = r.edit;
				a.className = 'button button-small';
				a.textContent = t.openEdit;
				p.appendChild( a );
				out.appendChild( p );
			}
		} );
	}

	function finish( btn ) {
		var out = $( '#answely-wz-done-out' );
		ui.post( 'answely_wizard_done', {}, out, btn, function ( r ) {
			if ( r.redirect ) {
				w.location.href = r.redirect;
			} else {
				ui.showResult( out, r );
			}
		} );
	}

	root.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '[data-answely-wz]' ) : null;
		if ( ! b || b.disabled ) {
			return;
		}
		var a = b.getAttribute( 'data-answely-wz' );
		if ( a === 'next' ) {
			go( current + 1, true );
		} else if ( a === 'back' ) {
			go( current - 1, true );
		} else if ( a === 'skip' ) {
			go( current + 1, true );
		} else if ( a === 'go' ) {
			go( parseInt( b.getAttribute( 'data-step' ), 10 ) || 1, true );
		} else if ( a === 'key' ) {
			connect( b );
		} else if ( a === 'display' ) {
			saveDisplay( b );
		} else if ( a === 'sync' ) {
			saveSync( b );
		} else if ( a === 'page' ) {
			makePage( b );
		} else if ( a === 'done' ) {
			finish( b );
		}
	} );

	// Enter in the site key field connects.
	var keyField = $( '#answely-wz-key' );
	if ( keyField ) {
		keyField.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				connect( root.querySelector( '[data-answely-wz="key"]' ) );
			}
		} );
		keyField.addEventListener( 'input', function () {
			if ( connected && keyField.value.trim() !== root.getAttribute( 'data-key' ) ) {
				connected = false;
				var nb = nextButton( 2 );
				if ( nb ) {
					nb.disabled = true;
				}
			}
		} );
	}

	// With a saved key the steps up to the last one can be opened directly.
	if ( root.getAttribute( 'data-key' ) ) {
		reached = connected ? steps.length : 2;
	}
	var m = /^#step-([1-5])$/.exec( location.hash || '' );
	var start = m ? parseInt( m[ 1 ], 10 ) : 1;
	go( Math.min( start, reached ), false );
} )( document, window, window.answelyUi, window.answelyAdmin, window.answelyWizard );
