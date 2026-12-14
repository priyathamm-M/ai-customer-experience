/**
 * Content Scanner screen behaviour (vanilla JS, no build step).
 *
 * While a scan is running, or content updates are waiting, this page drives
 * short batches through the REST "tick" endpoint, so indexing progresses even
 * when WP-Cron is unreliable. Background processing continues without it.
 */
( function () {
	'use strict';

	var cfg = window.aicxaScanner;
	var root = document.getElementById( 'aicxa-scanner' );
	if ( ! cfg || ! root ) {
		return;
	}
	var t = cfg.i18n || {};
	var status = cfg.status;
	var ticking = false;
	var lastTableRefresh = 0;
	var wasActive = false;

	/* ------------------------------------------------------------------ */

	function q( sel, scope ) {
		return ( scope || root ).querySelector( sel );
	}

	function qa( sel, scope ) {
		return Array.prototype.slice.call( ( scope || root ).querySelectorAll( sel ) );
	}

	function api( path, method, body ) {
		return window.fetch( cfg.root + path, {
			method: method || 'GET',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: body ? JSON.stringify( body ) : undefined
		} ).then( function ( res ) {
			return res.json().then( function ( data ) {
				if ( ! res.ok ) {
					var err = new Error( ( data && data.message ) || t.error );
					err.data = data;
					throw err;
				}
				return data;
			} );
		} );
	}

	function announce( message, type ) {
		var live = q( '[data-aicxa-live]' );
		live.innerHTML = '';
		if ( ! message ) {
			return;
		}
		var box = document.createElement( 'div' );
		box.className = 'aicxa-notice aicxa-notice--' + ( type || 'info' );
		var p = document.createElement( 'p' );
		p.textContent = message;
		box.appendChild( p );
		live.appendChild( box );
	}

	function fmt( n ) {
		return Number( n || 0 ).toLocaleString();
	}

	/* ------------------------------------------------------------------ */

	function isActive( s ) {
		return !! ( s && ( s.running || s.background > 0 ) );
	}

	function render( s ) {
		status = s;
		var state = s.state || {};
		var running = !! s.running;

		var pill = q( '[data-aicxa-state]' );
		pill.textContent = t[ state.status ] || state.status;
		pill.className = 'aicxa-pill ' + ( running ? 'aicxa-pill--processing' : ( 'completed' === state.status ? 'aicxa-pill--indexed' : 'aicxa-pill--neutral' ) );

		var phase = '';
		if ( running ) {
			phase = t[ state.phase ] || '';
			if ( 'discover' === state.phase ) {
				phase += ' — ' + fmt( state.discovered );
			}
		} else if ( s.background > 0 ) {
			phase = t.background + ' (' + fmt( s.background ) + ')';
		}
		q( '[data-aicxa-phase]' ).textContent = phase || ' ';

		var bar = q( '[data-aicxa-progress]' );
		bar.setAttribute( 'aria-valuenow', s.progress );
		bar.querySelector( 'span' ).style.width = s.progress + '%';
		q( '[data-aicxa-progress-text]' ).textContent = s.progress + '%';

		var c = s.counts || {};
		q( '[data-aicxa-count="total"]' ).textContent = fmt( c.total );
		q( '[data-aicxa-count="indexed"]' ).textContent = fmt( c.indexed );
		q( '[data-aicxa-count="queued"]' ).textContent = fmt( s.queued );
		var failed = q( '[data-aicxa-count="failed"]' );
		failed.textContent = fmt( c.failed );
		failed.classList.toggle( 'is-bad', c.failed > 0 );
		q( '[data-aicxa-count="excluded"]' ).textContent = fmt( c.excluded );
		if ( s.last_scan_h ) {
			q( '[data-aicxa-last-scan]' ).textContent = s.last_scan_h;
		}

		qa( '[data-aicxa-start], [data-aicxa-open-select]' ).forEach( function ( btn ) {
			btn.disabled = running;
		} );
		q( '[data-aicxa-start="failed"]' ).hidden = ! ( c.failed > 0 ) || running;
		q( '[data-aicxa-stop]' ).hidden = ! running;
		root.setAttribute( 'data-running', running ? '1' : '0' );

		var notice = q( '[data-aicxa-settings-notice]' );
		if ( notice && ! s.settings_changed ) {
			notice.hidden = true;
		}

		var active = isActive( s );
		if ( active ) {
			startTicking();
			if ( Date.now() - lastTableRefresh > 4000 ) {
				refreshTable();
			}
		} else if ( wasActive ) {
			refreshTable(); // Final refresh when work finishes.
		}
		wasActive = active;
	}

	/* ------------------------------------------------------------------ */

	function startTicking() {
		if ( ticking ) {
			return;
		}
		ticking = true;
		tick();
	}

	function tick() {
		if ( document.hidden ) {
			// Background processing continues; resume driving batches when visible again.
			window.setTimeout( tick, 3000 );
			return;
		}
		api( 'tick', 'POST' ).then( function ( s ) {
			render( s );
			if ( isActive( s ) ) {
				window.setTimeout( tick, s.tick && s.tick.ran ? 400 : 1500 );
			} else {
				ticking = false;
			}
		} ).catch( function ( err ) {
			announce( err.message, 'error' );
			window.setTimeout( tick, 5000 );
		} );
	}

	function refreshTable() {
		lastTableRefresh = Date.now();
		window.fetch( window.location.href, { credentials: 'same-origin' } )
			.then( function ( res ) {
				return res.text();
			} )
			.then( function ( html ) {
				var doc = new window.DOMParser().parseFromString( html, 'text/html' );
				var fresh = doc.querySelector( '[data-aicxa-items]' );
				var current = q( '[data-aicxa-items]' );
				if ( fresh && current ) {
					var checked = qa( '[data-aicxa-check]:checked' ).map( function ( el ) {
						return el.value;
					} );
					current.innerHTML = fresh.innerHTML;
					checked.forEach( function ( id ) {
						var box = q( '[data-aicxa-check][value="' + id + '"]' );
						if ( box ) {
							box.checked = true;
						}
					} );
				}
				var count = doc.querySelector( '.aicxa-scanner__items .aicxa-card__head .aicxa-muted' );
				var currentCount = q( '.aicxa-scanner__items .aicxa-card__head .aicxa-muted' );
				if ( count && currentCount ) {
					currentCount.textContent = count.textContent;
				}
			} )
			.catch( function () {} );
	}

	/* ------------------------------------------------------------------ */

	function confirmDialog( message ) {
		var dialog = q( '[data-aicxa-confirm-dialog]' );
		if ( ! dialog || typeof dialog.showModal !== 'function' ) {
			return Promise.resolve( window.confirm( message ) );
		}
		q( '[data-aicxa-confirm-text]', dialog ).textContent = message;
		return new Promise( function ( resolve ) {
			var onClose = function () {
				dialog.removeEventListener( 'close', onClose );
				resolve( 'ok' === dialog.returnValue );
			};
			dialog.returnValue = '';
			dialog.addEventListener( 'close', onClose );
			dialog.showModal();
			q( '[data-aicxa-confirm-ok]', dialog ).focus();
		} );
	}

	function start( mode, extra ) {
		var body = Object.assign( { mode: mode }, extra || {} );
		announce( '' );
		qa( '[data-aicxa-start], [data-aicxa-open-select]' ).forEach( function ( b ) {
			b.disabled = true;
		} );
		return api( 'start', 'POST', body ).then( function ( s ) {
			render( s );
			refreshTable();
		} ).catch( function ( err ) {
			announce( err.message, 'error' );
			render( status );
			throw err;
		} );
	}

	function itemAction( action, ids ) {
		return api( 'items', 'POST', { action: action, ids: ids } ).then( function ( s ) {
			announce( ( t.queuedCount || '%d' ).replace( '%d', s.changed ), 'success' );
			render( s );
			refreshTable();
		} ).catch( function ( err ) {
			announce( err.message, 'error' );
		} );
	}

	/* ------------------------------------------------------------------ */

	function el( tag, text, cls ) {
		var node = document.createElement( tag );
		if ( text !== undefined && text !== null ) {
			node.textContent = text;
		}
		if ( cls ) {
			node.className = cls;
		}
		return node;
	}

	function showItem( id ) {
		var dialog = q( '[data-aicxa-view-dialog]' );
		var body = q( '[data-aicxa-view-body]', dialog );
		body.textContent = t.loading;
		if ( typeof dialog.showModal === 'function' ) {
			dialog.showModal();
		}
		api( 'items/' + id ).then( function ( d ) {
			q( '[data-aicxa-view-title]', dialog ).textContent = d.title;
			body.innerHTML = '';

			var meta = el( 'p', [ d.post_type, d.role, d.extractor, d.word_count + ' words', d.last_indexed ].filter( Boolean ).join( ' · ' ), 'aicxa-muted' );
			body.appendChild( meta );

			var links = el( 'p' );
			if ( d.url ) {
				var a = el( 'a', d.url );
				a.href = d.url;
				a.target = '_blank';
				a.rel = 'noopener noreferrer';
				links.appendChild( a );
			}
			if ( d.edit_url ) {
				links.appendChild( document.createTextNode( ' · ' ) );
				var e = el( 'a', 'Edit' );
				e.href = d.edit_url;
				links.appendChild( e );
			}
			body.appendChild( links );

			if ( d.message ) {
				body.appendChild( el( 'p', d.message, 'aicxa-item-message ' + ( 'failed' === d.status ? 'is-error' : 'is-warning' ) ) );
			}

			if ( d.product ) {
				var facts = el( 'ul', null, 'aicxa-facts' );
				[ [ 'Price', d.product.price_text ], [ 'SKU', d.product.sku ], [ 'Stock', d.product.stock_status ], [ 'Categories', ( d.product.categories || [] ).join( ', ' ) ] ].forEach( function ( f ) {
					if ( f[ 1 ] ) {
						facts.appendChild( el( 'li', f[ 0 ] + ': ' + f[ 1 ] ) );
					}
				} );
				body.appendChild( facts );
			}

			if ( d.faq && d.faq.length ) {
				body.appendChild( el( 'h4', 'FAQ (' + d.faq.length + ')' ) );
				var dl = el( 'dl', null, 'aicxa-faq' );
				d.faq.forEach( function ( pair ) {
					dl.appendChild( el( 'dt', pair.q ) );
					dl.appendChild( el( 'dd', pair.a ) );
				} );
				body.appendChild( dl );
			}

			body.appendChild( el( 'h4', 'Extracted text' ) );
			body.appendChild( el( 'pre', d.content || t.noContent, 'aicxa-extracted' ) );

			body.appendChild( el( 'h4', 'Chunks (' + d.chunks.length + ')' ) );
			if ( ! d.chunks.length ) {
				body.appendChild( el( 'p', t.noChunks, 'aicxa-muted' ) );
			}
			d.chunks.forEach( function ( c ) {
				var box = el( 'div', null, 'aicxa-chunk' );
				box.appendChild( el( 'div', '#' + ( Number( c.chunk_index ) + 1 ) + ( c.heading_path ? ' · ' + c.heading_path : '' ) + ' · ' + c.char_count + ' chars', 'aicxa-chunk__head' ) );
				box.appendChild( el( 'div', c.content, 'aicxa-chunk__body' ) );
				body.appendChild( box );
			} );
		} ).catch( function ( err ) {
			body.textContent = err.message;
		} );
	}

	/* ------------------------------------------------------------------ */

	root.addEventListener( 'click', function ( event ) {
		var target = event.target;
		var btn;

		if ( ( btn = target.closest( '[data-aicxa-start]' ) ) ) {
			var mode = btn.getAttribute( 'data-aicxa-start' );
			var go = 'reindex' === mode ? confirmDialog( t.confirmReindex ) : Promise.resolve( true );
			go.then( function ( ok ) {
				if ( ok ) {
					start( mode ).catch( function () {} );
				}
			} );
			return;
		}

		if ( target.closest( '[data-aicxa-stop]' ) ) {
			confirmDialog( t.confirmStop ).then( function ( ok ) {
				if ( ok ) {
					api( 'stop', 'POST' ).then( function ( s ) {
						render( s );
						refreshTable();
					} ).catch( function ( err ) {
						announce( err.message, 'error' );
					} );
				}
			} );
			return;
		}

		if ( target.closest( '[data-aicxa-open-select]' ) ) {
			var sel = q( '[data-aicxa-select-dialog]' );
			q( '[data-aicxa-select-error]', sel ).hidden = true;
			if ( typeof sel.showModal === 'function' ) {
				sel.showModal();
			}
			return;
		}

		if ( target.closest( '[data-aicxa-dialog-close]' ) ) {
			target.closest( 'dialog' ).close();
			return;
		}

		if ( ( btn = target.closest( '[data-aicxa-view]' ) ) ) {
			showItem( btn.getAttribute( 'data-aicxa-view' ) );
			return;
		}

		if ( ( btn = target.closest( '[data-aicxa-item-action]' ) ) ) {
			var action = btn.getAttribute( 'data-aicxa-item-action' );
			var id = parseInt( btn.getAttribute( 'data-id' ), 10 );
			var ask = 'exclude' === action ? confirmDialog( t.confirmExclude ) : Promise.resolve( true );
			ask.then( function ( ok ) {
				if ( ok ) {
					itemAction( action, [ id ] );
				}
			} );
			return;
		}

		if ( target.closest( '[data-aicxa-bulk-apply]' ) ) {
			var bulk = q( '[data-aicxa-bulk-action]' ).value;
			var ids = qa( '[data-aicxa-check]:checked' ).map( function ( box ) {
				return parseInt( box.value, 10 );
			} );
			if ( ! bulk ) {
				return;
			}
			if ( ! ids.length ) {
				announce( t.selectItems, 'warning' );
				return;
			}
			( 'exclude' === bulk ? confirmDialog( t.confirmExclude ) : Promise.resolve( true ) ).then( function ( ok ) {
				if ( ok ) {
					itemAction( bulk, ids );
				}
			} );
		}
	} );

	root.addEventListener( 'change', function ( event ) {
		if ( event.target.matches( '[data-aicxa-check-all]' ) ) {
			qa( '[data-aicxa-check]' ).forEach( function ( box ) {
				box.checked = event.target.checked;
			} );
		}
	} );

	var selectForm = q( '[data-aicxa-select-form]' );
	selectForm.addEventListener( 'submit', function ( event ) {
		var submitter = event.submitter;
		if ( submitter && 'scan' !== submitter.value ) {
			return;
		}
		event.preventDefault();
		var types = qa( 'input[name="post_types"]:checked', selectForm ).map( function ( b ) {
			return b.value;
		} );
		var ids = ( selectForm.querySelector( 'input[name="ids"]' ).value || '' ).split( /[\s,]+/ ).map( function ( v ) {
			return parseInt( v, 10 );
		} ).filter( function ( n ) {
			return n > 0;
		} );
		start( 'selected', { post_types: types, ids: ids } ).then( function () {
			selectForm.closest( 'dialog' ).close();
		} ).catch( function ( err ) {
			var box = q( '[data-aicxa-select-error]', selectForm );
			box.textContent = err.message;
			box.hidden = false;
		} );
	} );

	render( status );
}() );
