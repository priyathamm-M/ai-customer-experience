/**
 * AI Customer Experience Assistant — chat widget.
 *
 * - Renders inside a Shadow DOM so theme and page-builder styles cannot affect it.
 * - Makes no network request until the visitor opens the chat. Visitors who have
 *   used the chat before send one page-view ping per page so their history shows
 *   which pages they visited.
 * - All text is inserted with textContent; links are limited to http(s) URLs.
 * - No microphone access, audio recording or external services.
 */
( function () {
	'use strict';

	if ( window.aicxaWidgetLoaded ) {
		return;
	}
	window.aicxaWidgetLoaded = true;

	var ICONS = {
		chat: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
		message: '<rect x="3" y="5" width="18" height="14" rx="2"/><polyline points="3 7 12 13 21 7"/>',
		help: '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
		headset: '<path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>',
		close: '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
		send: '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
		mic: '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M19 10v1a7 7 0 0 1-14 0v-1"/><line x1="12" y1="18" x2="12" y2="22"/>',
		plus: '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
		bot: '<rect x="4" y="8" width="16" height="12" rx="3"/><line x1="12" y1="4" x2="12" y2="8"/><circle cx="9" cy="14" r="1.2"/><circle cx="15" cy="14" r="1.2"/>',
		user: '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>'
	};

	function icon( name ) {
		var span = document.createElement( 'span' );
		span.className = 'icon';
		span.setAttribute( 'aria-hidden', 'true' );
		// Static markup from the ICONS table above only.
		span.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">' + ( ICONS[ name ] || ICONS.chat ) + '</svg>';
		return span;
	}

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		var key;
		attrs = attrs || {};
		for ( key in attrs ) {
			if ( ! Object.prototype.hasOwnProperty.call( attrs, key ) || attrs[ key ] === null || attrs[ key ] === undefined || attrs[ key ] === false ) {
				continue;
			}
			if ( key === 'text' ) {
				node.textContent = attrs[ key ];
			} else if ( key === 'className' ) {
				node.className = attrs[ key ];
			} else if ( key.indexOf( 'on' ) === 0 ) {
				node.addEventListener( key.substring( 2 ), attrs[ key ] );
			} else {
				node.setAttribute( key, attrs[ key ] === true ? '' : attrs[ key ] );
			}
		}
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
			}
		} );
		return node;
	}

	function safeUrl( url ) {
		try {
			var parsed = new URL( url, window.location.href );
			return ( parsed.protocol === 'http:' || parsed.protocol === 'https:' ) ? parsed.href : '';
		} catch ( e ) {
			return '';
		}
	}

	// Text with line breaks, as text nodes.
	function lines( parent, list ) {
		list.forEach( function ( line, index ) {
			if ( index ) {
				parent.appendChild( document.createElement( 'br' ) );
			}
			parent.appendChild( document.createTextNode( line ) );
		} );
	}

	// Automated replies use a small text format: "## " heading, "### " sub-heading,
	// "- " list item, blank line between paragraphs. Rendered with textContent
	// only, so no HTML from a reply (or the website) is ever interpreted.
	function renderRich( parent, text ) {
		var para = [];
		var list = null;
		var flush = function () {
			if ( para.length ) {
				var p = el( 'p', { className: 'rt-p' } );
				lines( p, para );
				parent.appendChild( p );
				para = [];
			}
			list = null;
		};
		text.split( /\r\n|\r|\n/ ).forEach( function ( raw ) {
			var line = raw.trim();
			var match;
			if ( ! line ) {
				flush();
				return;
			}
			match = /^(#{2,3})\s+(.+)$/.exec( line );
			if ( match ) {
				flush();
				parent.appendChild( el( 'p', {
					className: match[ 1 ].length === 2 ? 'rt-h2' : 'rt-h3',
					role: 'heading',
					'aria-level': match[ 1 ].length === 2 ? '3' : '4',
					text: match[ 2 ]
				} ) );
				return;
			}
			match = /^[-\u2022]\s+(.+)$/.exec( line );
			if ( match ) {
				if ( para.length ) {
					flush();
				}
				if ( ! list ) {
					list = el( 'ul', { className: 'rt-ul' } );
					parent.appendChild( list );
				}
				list.appendChild( el( 'li', { text: match[ 1 ] } ) );
				return;
			}
			if ( list ) {
				list = null;
			}
			para.push( line );
		} );
		flush();
	}

	function endpoint( url ) {
		// Avoid mixed content if the site URL is configured as http but served over https.
		if ( window.location.protocol === 'https:' && url.indexOf( 'http:' ) === 0 ) {
			return 'https:' + url.substring( 5 );
		}
		return url;
	}

	/* ------------------------------------------------------------------ */

	function Store( key ) {
		this.key = key;
		this.memory = {};
	}
	Store.prototype.get = function () {
		try {
			var raw = window.localStorage.getItem( this.key );
			return raw ? JSON.parse( raw ) : {};
		} catch ( e ) {
			return this.memory;
		}
	};
	Store.prototype.set = function ( data ) {
		this.memory = data;
		try {
			window.localStorage.setItem( this.key, JSON.stringify( data ) );
		} catch ( e ) {}
	};
	Store.prototype.flag = function ( name, value ) {
		try {
			if ( value === undefined ) {
				return window.sessionStorage.getItem( this.key + '_' + name ) === '1';
			}
			if ( value ) {
				window.sessionStorage.setItem( this.key + '_' + name, '1' );
			} else {
				window.sessionStorage.removeItem( this.key + '_' + name );
			}
		} catch ( e ) {}
		return false;
	};

	/* ------------------------------------------------------------------ */

	function Widget( host, config ) {
		this.host = host;
		this.config = config;
		this.t = config.i18n || {};
		this.store = new Store( config.storageKey || 'aicxa' );
		this.state = this.store.get();
		this.loaded = false;
		this.busy = false;
		this.isLead = false;
		this.detailsRequired = false;
		this.detailsForm = null;
		this.lastFocus = null;
	}

	Widget.prototype.request = function ( name, body ) {
		var self = this;
		var headers = { 'Content-Type': 'application/json' };
		if ( this.config.nonce ) {
			headers[ 'X-WP-Nonce' ] = this.config.nonce;
		}
		body = body || {};
		body.visitor = this.state.visitor || '';
		body.token = this.state.token || '';
		return window.fetch( endpoint( this.config.endpoints[ name ] ), {
			method: 'POST',
			headers: headers,
			body: JSON.stringify( body ),
			credentials: 'same-origin',
			cache: 'no-store',
			keepalive: name === 'ping'
		} ).then( function ( response ) {
			return response.json().catch( function () {
				return {};
			} ).then( function ( data ) {
				if ( ! response.ok ) {
					var error = new Error( ( data && data.message ) || self.t.error );
					error.status = response.status;
					error.code = data && data.code;
					error.fields = data && data.data && data.data.fields;
					throw error;
				}
				return data;
			} );
		} );
	};

	Widget.prototype.page = function () {
		return { page_url: window.location.href.split( '#' )[ 0 ], page_title: document.title || '' };
	};

	Widget.prototype.mount = function () {
		var self = this;
		var c = this.config;
		var root = this.host.attachShadow ? this.host.attachShadow( { mode: 'open' } ) : this.host;
		this.root = root;

		var colors = c.colors || {};
		var style = [
			'--aicxa-primary:' + ( colors.primary || '#2563eb' ),
			'--aicxa-on-primary:' + ( colors.onPrimary || '#ffffff' ),
			'--aicxa-secondary:' + ( colors.secondary || '#f1f5f9' ),
			'--aicxa-on-secondary:' + ( colors.onSecondary || '#111827' ),
			'--aicxa-voice:' + ( colors.voice || '#7c3aed' ),
			'--aicxa-on-voice:' + ( colors.onVoice || '#ffffff' )
		].join( ';' );

		var link = el( 'link', { rel: 'stylesheet', href: c.css } );
		this.app = el( 'div', {
			className: 'app',
			'data-position': c.position === 'left' ? 'left' : 'right',
			'data-desktop': c.desktop ? 'yes' : 'no',
			'data-mobile': c.mobile ? 'yes' : 'no',
			style: style,
			hidden: true
		} );
		link.addEventListener( 'load', function () {
			self.app.hidden = false;
		} );
		link.addEventListener( 'error', function () {
			self.app.hidden = false;
		} );
		root.appendChild( link );
		root.appendChild( this.app );

		this.launcher = el( 'button', {
			type: 'button',
			className: 'launcher',
			'aria-label': this.t.open,
			'aria-expanded': 'false',
			'aria-controls': 'aicxa-panel',
			onclick: function () {
				self.toggle();
			}
		}, [ icon( c.icon ), icon( 'close' ) ] );

		if ( c.voice && c.voice.placement === 'launcher' ) {
			this.app.appendChild( el( 'button', {
				type: 'button',
				className: 'voice-launcher',
				'aria-label': this.t.voice,
				title: this.t.voice,
				onclick: function () {
					self.open( function () {
						self.showVoice();
					} );
				}
			}, [ icon( 'mic' ) ] ) );
		}

		this.buildPanel();
		this.app.appendChild( this.panel );
		this.app.appendChild( this.launcher );

		this.panel.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				self.close();
			} else if ( event.key === 'Tab' ) {
				self.trapFocus( event );
			}
		} );

		if ( this.store.flag( 'open' ) ) {
			this.open();
		}
		if ( this.state.visitor && this.state.token ) {
			this.request( 'ping', this.page() ).catch( function ( error ) {
				if ( error.status === 401 ) {
					self.forget();
				}
			} );
		}
	};

	Widget.prototype.buildPanel = function () {
		var self = this;
		var c = this.config;
		var t = this.t;

		var avatar = c.avatar
			? el( 'img', { className: 'avatar', src: safeUrl( c.avatar ), alt: '', width: '40', height: '40' } )
			: el( 'span', { className: 'avatar avatar--icon' }, [ icon( 'bot' ) ] );

		this.newButton = el( 'button', {
			type: 'button',
			className: 'icon-button',
			'aria-label': t.newChat,
			title: t.newChat,
			onclick: function () {
				self.newConversation();
			}
		}, [ icon( 'plus' ) ] );

		var header = el( 'header', { className: 'header' }, [
			avatar,
			el( 'div', { className: 'header__text' }, [
				el( 'h2', { className: 'header__title', id: 'aicxa-title', text: c.name } ),
				el( 'p', { className: 'header__status', text: t.status } )
			] ),
			this.newButton,
			el( 'button', {
				type: 'button',
				className: 'icon-button',
				'aria-label': t.close,
				title: t.close,
				onclick: function () {
					self.close();
				}
			}, [ icon( 'close' ) ] )
		] );

		this.log = el( 'div', { className: 'messages', role: 'log', 'aria-live': 'polite', 'aria-relevant': 'additions text', 'aria-label': t.dialog, tabindex: '0' } );
		this.errorBox = el( 'div', { className: 'error', role: 'alert', hidden: true } );

		this.input = el( 'textarea', {
			className: 'input',
			rows: '1',
			maxlength: '1000',
			placeholder: t.placeholder,
			'aria-label': t.inputLabel,
			onkeydown: function ( event ) {
				if ( event.key === 'Enter' && ! event.shiftKey && ! event.isComposing ) {
					event.preventDefault();
					self.send();
				}
			},
			oninput: function () {
				self.resizeInput();
			}
		} );
		this.sendButton = el( 'button', { type: 'submit', className: 'send', 'aria-label': t.send, title: t.send }, [ icon( 'send' ) ] );

		var composerChildren = [ this.input ];
		if ( c.voice && c.voice.placement !== 'launcher' ) {
			composerChildren.push( el( 'button', {
				type: 'button',
				className: 'icon-button icon-button--voice',
				'aria-label': t.voice,
				title: t.voice,
				onclick: function () {
					self.showVoice();
				}
			}, [ icon( 'mic' ) ] ) );
		}
		composerChildren.push( this.sendButton );

		this.composer = el( 'form', {
			className: 'composer',
			onsubmit: function ( event ) {
				event.preventDefault();
				self.send();
			}
		}, composerChildren );

		this.contactLink = null;
		var footerChildren = [];
		if ( c.contact ) {
			this.contactLink = el( 'button', {
				type: 'button',
				className: 'link-button',
				text: t.leaveDetails,
				onclick: function () {
					self.showContact();
				}
			} );
			footerChildren.push( this.contactLink );
		}

		this.panel = el( 'section', {
			className: 'panel',
			id: 'aicxa-panel',
			role: 'dialog',
			'aria-labelledby': 'aicxa-title',
			hidden: true
		}, [
			header,
			c.notice ? el( 'p', { className: 'notice', text: t.notice } ) : null,
			this.log,
			this.errorBox,
			this.composer,
			this.footer = footerChildren.length ? el( 'div', { className: 'footer' }, footerChildren ) : null
		] );
	};

	Widget.prototype.resizeInput = function () {
		this.input.style.height = 'auto';
		this.input.style.height = Math.min( this.input.scrollHeight, 120 ) + 'px';
	};

	Widget.prototype.isMobile = function () {
		return window.matchMedia && window.matchMedia( '(max-width: 480px)' ).matches;
	};

	Widget.prototype.trapFocus = function ( event ) {
		if ( ! this.isMobile() ) {
			return; // On larger screens the chat is a non-modal window.
		}
		var focusable = Array.prototype.filter.call(
			this.panel.querySelectorAll( 'button, a[href], input, textarea, select, [tabindex]:not([tabindex="-1"])' ),
			function ( node ) {
				return ! node.disabled && ! node.closest( '[hidden]' ) && node.offsetParent !== null;
			}
		);
		if ( ! focusable.length ) {
			return;
		}
		var first = focusable[ 0 ];
		var last = focusable[ focusable.length - 1 ];
		var active = this.root.activeElement;
		if ( event.shiftKey && active === first ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && active === last ) {
			event.preventDefault();
			first.focus();
		}
	};

	/* ------------------------------------------------------------------ */

	Widget.prototype.toggle = function () {
		if ( this.panel.hidden ) {
			this.open();
		} else {
			this.close();
		}
	};

	Widget.prototype.open = function ( after ) {
		var self = this;
		this.lastFocus = document.activeElement;
		this.panel.hidden = false;
		this.app.classList.add( 'is-open' );
		this.launcher.setAttribute( 'aria-expanded', 'true' );
		this.launcher.setAttribute( 'aria-label', this.t.close );
		this.store.flag( 'open', true );
		this.lockScroll( this.isMobile() );
		var focusInput = function () {
			if ( self.detailsRequired ) {
				self.focusDetails();
			} else if ( after ) {
				after();
			} else if ( ! self.input.disabled ) {
				self.input.focus();
			}
		};
		if ( ! this.loaded ) {
			this.loadSession().then( focusInput, focusInput );
		} else {
			focusInput();
		}
	};

	Widget.prototype.close = function () {
		this.panel.hidden = true;
		this.app.classList.remove( 'is-open' );
		this.launcher.setAttribute( 'aria-expanded', 'false' );
		this.launcher.setAttribute( 'aria-label', this.t.open );
		this.store.flag( 'open', false );
		this.lockScroll( false );
		this.launcher.focus();
	};

	// The full-screen mobile chat stops the page behind it from scrolling.
	Widget.prototype.lockScroll = function ( lock ) {
		var html = document.documentElement;
		if ( lock && this.savedOverflow === undefined ) {
			this.savedOverflow = html.style.overflow;
			html.style.overflow = 'hidden';
		} else if ( ! lock && this.savedOverflow !== undefined ) {
			html.style.overflow = this.savedOverflow;
			this.savedOverflow = undefined;
		}
	};

	Widget.prototype.forget = function () {
		this.state = {};
		this.store.set( this.state );
	};

	Widget.prototype.loadSession = function () {
		var self = this;
		this.setBusy( true );
		this.clearError();
		var status = el( 'p', { className: 'status-line', text: this.t.loading } );
		this.log.appendChild( status );
		var body = this.page();
		body.device = this.isMobile() || ( window.matchMedia && window.matchMedia( '(max-width: 767px)' ).matches ) ? 'mobile' : 'desktop';
		return this.request( 'session', body ).then( function ( data ) {
			status.remove();
			self.state.visitor = data.visitor;
			if ( data.token ) {
				self.state.token = data.token;
			}
			self.state.conversation = data.conversation || '';
			self.store.set( self.state );
			self.isLead = !! data.is_lead;
			self.loaded = true;
			self.setBusy( false );
			if ( data.details_required ) {
				self.showDetails();
			} else {
				self.lockChat( false );
				self.renderHistory( data.messages || [] );
			}
			self.updateContactLink();
		}, function ( error ) {
			status.remove();
			self.setBusy( false );
			self.input.disabled = true;
			self.sendButton.disabled = true;
			self.showError( error, function () {
				self.input.disabled = false;
				self.sendButton.disabled = false;
				self.loadSession();
			} );
			throw error;
		} );
	};

	Widget.prototype.renderHistory = function ( messages ) {
		this.log.textContent = '';
		this.addWelcome();
		var self = this;
		messages.forEach( function ( message ) {
			self.addMessage( message );
		} );
		this.scroll();
	};

	Widget.prototype.addWelcome = function () {
		if ( this.config.welcome ) {
			this.addMessage( { sender: 'bot', type: 'welcome', text: this.config.welcome, links: [] } );
		} else {
			this.log.appendChild( el( 'p', { className: 'status-line', text: this.t.empty } ) );
		}
	};

	Widget.prototype.addMessage = function ( message, options ) {
		var self = this;
		options = options || {};
		var mine = message.sender === 'visitor';
		var bubble = el( 'div', { className: 'bubble' } );
		if ( mine ) {
			lines( bubble, String( message.text || '' ).split( /\n/ ) );
		} else {
			renderRich( bubble, String( message.text || '' ) );
		}

		var meta = el( 'div', { className: 'meta' } );
		if ( ! mine && message.type !== 'welcome' ) {
			meta.appendChild( el( 'span', { className: 'badge', text: this.t.automated } ) );
		}
		if ( message.time ) {
			var date = new Date( message.time );
			if ( ! isNaN( date.getTime() ) ) {
				meta.appendChild( el( 'time', { datetime: message.time, text: date.toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } ) } ) );
			}
		}

		var children = [
			el( 'span', { className: 'screen-reader-text', text: ( mine ? this.t.you : this.config.name ) + ': ' } ),
			bubble
		];
		var links = ( message.links || [] ).map( function ( link ) {
			var url = safeUrl( link.url );
			return url ? el( 'li', null, [ el( 'a', { href: url, text: link.title || url } ) ] ) : null;
		} ).filter( Boolean );
		if ( links.length ) {
			children.push( el( 'div', { className: 'links' }, [
				el( 'p', { className: 'links__title', text: message.sources ? ( this.t.sources || this.t.related ) : this.t.related } ),
				el( 'ul', null, links )
			] ) );
		}
		if ( options.showContact && this.config.contact && ! this.isLead ) {
			children.push( el( 'button', {
				type: 'button',
				className: 'chip',
				text: this.t.leaveDetails,
				onclick: function () {
					self.showContact();
				}
			} ) );
		}
		children.push( meta );

		var row = el( 'div', { className: 'message message--' + ( mine ? 'visitor' : 'bot' ) + ( message.type === 'notice' ? ' message--notice' : '' ) }, children );
		this.log.appendChild( row );
		if ( options.reveal ) {
			this.reveal( row );
		} else {
			this.scroll();
		}
		return row;
	};

	// Shows the start of a new reply; long replies are read from the top.
	Widget.prototype.reveal = function ( row ) {
		var log = this.log;
		var offset = row.getBoundingClientRect().top - log.getBoundingClientRect().top;
		if ( row.offsetHeight > log.clientHeight - 24 ) {
			log.scrollTop += offset - 12;
		} else {
			this.scroll();
		}
	};

	Widget.prototype.scroll = function () {
		this.log.scrollTop = this.log.scrollHeight;
	};

	Widget.prototype.setBusy = function ( busy ) {
		this.busy = busy;
		this.sendButton.disabled = busy;
		this.panel.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
	};

	Widget.prototype.clearError = function () {
		this.errorBox.hidden = true;
		this.errorBox.textContent = '';
	};

	Widget.prototype.showError = function ( error, retry ) {
		var text = ( error && error.message ) || this.t.error;
		if ( error && ! error.status && window.navigator && window.navigator.onLine === false ) {
			text = this.t.offline;
		} else if ( error && ! error.status ) {
			text = this.t.error;
		}
		this.errorBox.textContent = '';
		this.errorBox.appendChild( el( 'span', { text: text } ) );
		if ( retry ) {
			var self = this;
			this.errorBox.appendChild( el( 'button', {
				type: 'button',
				className: 'link-button',
				text: this.t.retry,
				onclick: function () {
					self.clearError();
					retry();
				}
			} ) );
		}
		this.errorBox.hidden = false;
	};

	Widget.prototype.send = function ( retryText ) {
		var self = this;
		var text = typeof retryText === 'string' ? retryText : this.input.value.trim();
		if ( ! text || this.busy || ! this.loaded || this.detailsRequired ) {
			return;
		}
		this.clearError();
		this.hidePanels();
		if ( typeof retryText !== 'string' ) {
			this.input.value = '';
			this.resizeInput();
		}
		var pending = this.addMessage( { sender: 'visitor', text: text } );
		pending.classList.add( 'is-pending' );
		var typing = el( 'div', { className: 'typing', role: 'status' }, [
			el( 'span', { className: 'dots', 'aria-hidden': 'true' }, [ el( 'i' ), el( 'i' ), el( 'i' ) ] ),
			el( 'span', { className: 'screen-reader-text', text: this.t.typing } )
		] );
		this.log.appendChild( typing );
		this.scroll();
		this.setBusy( true );

		var attempt = function ( retried ) {
			var body = self.page();
			body.message = text;
			body.conversation = self.state.conversation || '';
			return self.request( 'message', body ).catch( function ( error ) {
				if ( retried ) {
					throw error;
				}
				if ( error.status === 404 ) {
					self.state.conversation = '';
					return attempt( true );
				}
				if ( error.status === 401 ) {
					self.forget();
					return self.request( 'session', self.page() ).then( function ( data ) {
						self.state = { visitor: data.visitor, token: data.token, conversation: '' };
						self.store.set( self.state );
						return attempt( true );
					} );
				}
				throw error;
			} );
		};

		attempt( false ).then( function ( data ) {
			typing.remove();
			pending.remove();
			self.state.conversation = data.conversation;
			self.store.set( self.state );
			( data.messages || [] ).forEach( function ( message, index ) {
				var last = index === data.messages.length - 1;
				self.addMessage( message, { showContact: last && data.show_contact, reveal: last && message.sender === 'bot' } );
			} );
			self.setBusy( false );
			self.input.focus();
		}, function ( error ) {
			typing.remove();
			if ( error && error.code === 'aicxa_details_required' ) {
				// The site now asks for details first (setting changed, or details erased).
				pending.remove();
				self.setBusy( false );
				self.input.value = text;
				self.showDetails();
				return;
			}
			pending.classList.remove( 'is-pending' );
			pending.classList.add( 'is-failed' );
			var meta = pending.querySelector( '.meta' );
			if ( meta ) {
				meta.textContent = self.t.notSent;
			}
			self.setBusy( false );
			self.showError( error, function () {
				pending.remove();
				self.send( text );
			} );
		} );
	};

	Widget.prototype.newConversation = function () {
		var self = this;
		if ( this.busy ) {
			return;
		}
		var previous = this.state.conversation;
		this.state.conversation = '';
		this.store.set( this.state );
		this.hidePanels();
		this.clearError();
		this.renderHistory( [] );
		this.log.appendChild( el( 'p', { className: 'status-line', text: this.t.newChatDone } ) );
		if ( previous ) {
			this.request( 'close', { conversation: previous } ).catch( function () {} );
		}
		self.input.focus();
	};

	Widget.prototype.updateContactLink = function () {
		if ( this.contactLink ) {
			this.contactLink.hidden = this.isLead;
		}
	};

	Widget.prototype.hidePanels = function () {
		if ( this.contactPanel ) {
			this.contactPanel.remove();
			this.contactPanel = null;
		}
		if ( this.voicePanel ) {
			this.voicePanel.remove();
			this.voicePanel = null;
		}
	};

	/* ------------------------------------------------------------------ */

	// Hides the message box, "new conversation" and the footer links until the
	// visitor has entered their details. The server enforces the same rule.
	Widget.prototype.lockChat = function ( lock ) {
		this.detailsRequired = lock;
		this.composer.hidden = lock;
		this.input.disabled = lock;
		this.sendButton.disabled = lock || this.busy;
		this.newButton.hidden = lock;
		if ( this.footer ) {
			this.footer.hidden = lock;
		}
		this.panel.classList.toggle( 'is-gated', lock );
	};

	Widget.prototype.focusDetails = function () {
		if ( this.detailsForm && this.detailsFields ) {
			this.detailsFields.name.focus();
		}
	};

	Widget.prototype.showDetails = function () {
		var self = this;
		var d = this.config.details || {};
		var t = this.t;
		this.hidePanels();
		this.clearError();
		this.lockChat( true );
		this.log.textContent = '';
		this.addMessage( { sender: 'bot', type: 'welcome', text: d.intro || t.detailsLocked, links: [] } );

		var fields = {};
		var errors = {};
		var hint = el( 'p', { className: 'field__hint', id: 'aicxa-d-hint', text: t.contactHint } );

		function field( name, label, type, required, attrs ) {
			var id = 'aicxa-d-' + name;
			var input = el( 'input', Object.assign( {
				id: id,
				name: name,
				type: type,
				required: required ? true : null,
				'aria-required': required ? 'true' : null,
				'aria-describedby': required ? null : 'aicxa-d-hint'
			}, attrs || {} ) );
			var error = el( 'p', { className: 'field__error', id: id + '-error', hidden: true } );
			fields[ name ] = input;
			errors[ name ] = error;
			return el( 'div', { className: 'field' }, [
				el( 'label', { for: id }, [ label, required ? el( 'span', { className: 'optional', text: ' ' + t.requiredMark } ) : null ] ),
				input,
				error
			] );
		}

		var children = [
			el( 'h3', { className: 'contact__title', id: 'aicxa-details-title', text: t.detailsTitle } ),
			field( 'name', t.fullName, 'text', true, { autocomplete: 'name', maxlength: '100' } ),
			el( 'div', { className: 'field-group', role: 'group', 'aria-labelledby': 'aicxa-d-hint' }, [
				hint,
				field( 'email', t.emailAddress, 'email', false, { autocomplete: 'email', maxlength: '100', inputmode: 'email' } ),
				field( 'phone', t.phoneNumber, 'tel', false, { autocomplete: 'tel', maxlength: '30', inputmode: 'tel' } )
			] )
		];

		var honeypot = el( 'input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off', 'aria-hidden': 'true' } );
		children.push( el( 'div', { className: 'hp', 'aria-hidden': 'true' }, [ honeypot ] ) );

		var consent = null;
		if ( d.consent ) {
			consent = el( 'input', { type: 'checkbox', id: 'aicxa-d-consent', name: 'consent', required: true, 'aria-required': 'true' } );
			errors.consent = el( 'p', { className: 'field__error', id: 'aicxa-d-consent-error', hidden: true } );
			fields.consent = consent;
			children.push( el( 'div', { className: 'field field--check' }, [
				consent,
				el( 'label', { for: 'aicxa-d-consent' }, [
					d.consent,
					d.privacy ? ' ' : null,
					d.privacy ? el( 'a', { href: safeUrl( d.privacy ), target: '_blank', rel: 'noopener', text: t.privacy } ) : null
				] ),
				errors.consent
			] ) );
		}

		var formError = el( 'p', { className: 'form-error', role: 'alert', hidden: true } );
		var submit = el( 'button', { type: 'submit', className: 'button button--primary button--block', text: t.continueChat } );
		children.push( formError );
		children.push( el( 'div', { className: 'contact__actions' }, [ submit ] ) );

		function setError( name, message ) {
			if ( ! errors[ name ] ) {
				return;
			}
			errors[ name ].textContent = message || '';
			errors[ name ].hidden = ! message;
			var described = [];
			if ( message ) {
				described.push( errors[ name ].id );
				fields[ name ].setAttribute( 'aria-invalid', 'true' );
			} else {
				fields[ name ].removeAttribute( 'aria-invalid' );
			}
			if ( name === 'email' || name === 'phone' ) {
				described.push( 'aicxa-d-hint' );
			}
			if ( described.length ) {
				fields[ name ].setAttribute( 'aria-describedby', described.join( ' ' ) );
			} else {
				fields[ name ].removeAttribute( 'aria-describedby' );
			}
		}

		var namePattern;
		try {
			namePattern = new RegExp( '^[\\p{L}\\p{M}][\\p{L}\\p{M} .\'\u2019,-]*$', 'u' );
		} catch ( e ) {
			namePattern = /^[^0-9<>@{}[\]\\/|=_*#$%^&~`!?;:"]+$/; // Older browsers; the server checks precisely.
		}

		var submitting = false;
		var form = el( 'form', {
			className: 'contact details',
			'aria-labelledby': 'aicxa-details-title',
			novalidate: true,
			onsubmit: function ( event ) {
				event.preventDefault();
				if ( submitting ) {
					return; // No duplicate submissions.
				}
				var first = null;
				var check = function ( name, message ) {
					setError( name, message );
					if ( message && ! first ) {
						first = fields[ name ];
					}
				};
				var name = fields.name.value.replace( /\s+/g, ' ' ).trim();
				var email = fields.email.value.trim();
				var phone = fields.phone.value.replace( /\s+/g, ' ' ).trim();
				var digits = phone.replace( /\D/g, '' ).length;
				check( 'name', name === '' ? t.needName : ( name.length < 2 || name.length > 100 || ! namePattern.test( name ) ? t.badName : '' ) );
				if ( email === '' && phone === '' ) {
					check( 'email', t.needContact );
					check( 'phone', t.needContact );
				} else {
					check( 'email', email !== '' && ( email.length > 100 || ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( email ) ) ? t.badEmail : '' );
					check( 'phone', phone !== '' && ( phone.length > 30 || ! /^\+?[0-9][0-9 ().-]*$/.test( phone ) || digits < 7 || digits > 15 ) ? t.badPhone : '' );
				}
				if ( consent ) {
					check( 'consent', consent.checked ? '' : t.consentNeeded );
				}
				if ( first ) {
					formError.textContent = t.fixFields;
					formError.hidden = false;
					first.focus();
					return;
				}
				formError.hidden = true;
				submitting = true;
				submit.disabled = true;
				submit.textContent = t.continuing;
				form.setAttribute( 'aria-busy', 'true' );

				var body = self.page();
				body.conversation = self.state.conversation || '';
				body.name = name;
				body.email = email;
				body.phone = phone;
				body.consent = consent ? consent.checked : false;
				body.website = honeypot.value;

				var done = function () {
					submitting = false;
					submit.disabled = false;
					submit.textContent = t.continueChat;
					form.removeAttribute( 'aria-busy' );
				};
				var attempt = function ( retried ) {
					return self.request( 'details', body ).catch( function ( error ) {
						if ( error.status === 404 && ! retried ) {
							// The stored conversation no longer exists: continue in a new one.
							self.state.conversation = '';
							body.conversation = '';
							return attempt( true );
						}
						throw error;
					} );
				};
				attempt( false ).then( function ( data ) {
					done();
					if ( data.conversation ) {
						self.state.conversation = data.conversation;
						self.store.set( self.state );
					}
					self.isLead = true;
					self.unlockAfterDetails();
				}, function ( error ) {
					done();
					if ( error.status === 401 ) {
						// The visitor record no longer exists (for example erased): start over.
						self.forget();
						self.loaded = false;
						self.loadSession();
						return;
					}
					if ( error.fields ) {
						Object.keys( error.fields ).forEach( function ( key ) {
							setError( key, error.fields[ key ] );
						} );
					}
					var text = error.message || t.error;
					if ( ! error.status ) {
						text = window.navigator && window.navigator.onLine === false ? t.offline : t.error;
					}
					formError.textContent = text;
					formError.hidden = false;
					var invalid = form.querySelector( '[aria-invalid="true"]' );
					( invalid || submit ).focus();
				} );
			}
		}, children );

		this.detailsForm = form;
		this.detailsFields = fields;
		this.panel.insertBefore( form, this.composer );
		if ( ! this.panel.hidden ) {
			this.focusDetails();
		}
	};

	Widget.prototype.unlockAfterDetails = function () {
		if ( this.detailsForm ) {
			this.detailsForm.remove();
			this.detailsForm = null;
			this.detailsFields = null;
		}
		this.lockChat( false );
		this.clearError();
		this.renderHistory( [] );
		this.updateContactLink();
		this.resizeInput();
		this.input.focus();
		if ( this.input.value.trim() ) {
			this.send(); // A message typed before the form appeared is sent now.
		}
	};

	Widget.prototype.showContact = function () {
		var self = this;
		var c = this.config.contact;
		var t = this.t;
		if ( ! c || this.detailsRequired ) {
			return;
		}
		this.hidePanels();
		var fields = {};
		var errors = {};

		function field( name, label, type, required, attrs ) {
			var id = 'aicxa-f-' + name;
			var errorId = id + '-error';
			var input = type === 'textarea'
				? el( 'textarea', Object.assign( { id: id, name: name, rows: '3', maxlength: '1000' }, attrs || {} ) )
				: el( 'input', Object.assign( { id: id, name: name, type: type, required: required ? true : null, 'aria-required': required ? 'true' : null }, attrs || {} ) );
			var error = el( 'p', { className: 'field__error', id: errorId, hidden: true } );
			fields[ name ] = input;
			errors[ name ] = error;
			return el( 'div', { className: 'field' }, [
				el( 'label', { for: id }, [ label, required ? null : el( 'span', { className: 'optional', text: ' ' + t.optional } ) ] ),
				input,
				error
			] );
		}

		var children = [
			el( 'h3', { className: 'contact__title', id: 'aicxa-contact-title', text: t.contactTitle } ),
			c.prompt ? el( 'p', { className: 'contact__prompt', text: c.prompt } ) : null,
			field( 'name', t.name, 'text', true, { autocomplete: 'name', maxlength: '100' } ),
			field( 'email', t.email, 'email', true, { autocomplete: 'email', maxlength: '191' } )
		];
		if ( c.phone !== 'hidden' ) {
			children.push( field( 'phone', t.phone, 'tel', c.phone === 'required', { autocomplete: 'tel', maxlength: '50' } ) );
		}
		children.push( field( 'message', t.message, 'textarea', false ) );

		// Honeypot for bots; hidden from people and assistive technology.
		var honeypot = el( 'input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off', 'aria-hidden': 'true' } );
		children.push( el( 'div', { className: 'hp', 'aria-hidden': 'true' }, [ honeypot ] ) );

		var consent = null;
		if ( c.consent ) {
			consent = el( 'input', { type: 'checkbox', id: 'aicxa-f-consent', name: 'consent', required: true, 'aria-required': 'true' } );
			errors.consent = el( 'p', { className: 'field__error', id: 'aicxa-f-consent-error', hidden: true } );
			fields.consent = consent;
			children.push( el( 'div', { className: 'field field--check' }, [
				consent,
				el( 'label', { for: 'aicxa-f-consent' }, [
					c.consent,
					c.privacy ? ' ' : null,
					c.privacy ? el( 'a', { href: safeUrl( c.privacy ), target: '_blank', rel: 'noopener', text: t.privacy } ) : null
				] ),
				errors.consent
			] ) );
		}

		var formError = el( 'p', { className: 'form-error', role: 'alert', hidden: true } );
		var submit = el( 'button', { type: 'submit', className: 'button button--primary', text: t.submit } );
		children.push( formError );
		children.push( el( 'div', { className: 'contact__actions' }, [
			submit,
			el( 'button', {
				type: 'button',
				className: 'button',
				text: t.cancel,
				onclick: function () {
					self.hidePanels();
					self.input.focus();
				}
			} )
		] ) );

		function setError( name, message ) {
			if ( ! errors[ name ] ) {
				return;
			}
			errors[ name ].textContent = message || '';
			errors[ name ].hidden = ! message;
			if ( message ) {
				fields[ name ].setAttribute( 'aria-invalid', 'true' );
				fields[ name ].setAttribute( 'aria-describedby', errors[ name ].id );
			} else {
				fields[ name ].removeAttribute( 'aria-invalid' );
				fields[ name ].removeAttribute( 'aria-describedby' );
			}
		}

		var form = el( 'form', {
			className: 'contact',
			'aria-labelledby': 'aicxa-contact-title',
			novalidate: true,
			onsubmit: function ( event ) {
				event.preventDefault();
				var first = null;
				var valid = true;
				Object.keys( errors ).forEach( function ( name ) {
					setError( name, '' );
				} );
				var check = function ( name, ok, message ) {
					if ( ! ok ) {
						setError( name, message );
						valid = false;
						first = first || fields[ name ];
					}
				};
				check( 'name', fields.name.value.trim() !== '', t.required );
				check( 'email', /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( fields.email.value.trim() ), t.invalidEmail );
				if ( fields.phone && c.phone === 'required' ) {
					check( 'phone', fields.phone.value.trim() !== '', t.required );
				}
				if ( consent ) {
					check( 'consent', consent.checked, t.consentNeeded );
				}
				if ( ! valid ) {
					first.focus();
					return;
				}
				submit.disabled = true;
				formError.hidden = true;
				var body = self.page();
				body.conversation = self.state.conversation || '';
				body.name = fields.name.value.trim();
				body.email = fields.email.value.trim();
				body.phone = fields.phone ? fields.phone.value.trim() : '';
				body.message = fields.message.value.trim();
				body.consent = consent ? consent.checked : false;
				body.website = honeypot.value;
				self.request( 'contact', body ).then( function ( data ) {
					if ( data.conversation ) {
						self.state.conversation = data.conversation;
						self.store.set( self.state );
					}
					self.isLead = true;
					self.updateContactLink();
					self.hidePanels();
					if ( body.message ) {
						self.addMessage( { sender: 'visitor', type: 'contact', text: body.message } );
					}
					( data.messages || [] ).forEach( function ( message ) {
						self.addMessage( message );
					} );
					self.input.focus();
				}, function ( error ) {
					submit.disabled = false;
					if ( error.fields ) {
						Object.keys( error.fields ).forEach( function ( name ) {
							setError( name, error.fields[ name ] );
						} );
					}
					formError.textContent = error.message || t.error;
					formError.hidden = false;
				} );
			}
		}, children );

		this.contactPanel = form;
		this.panel.insertBefore( form, this.composer );
		fields.name.focus();
		if ( this.state.visitor ) {
			form.scrollIntoView( { block: 'nearest' } );
		}
	};

	Widget.prototype.showVoice = function () {
		var self = this;
		var v = this.config.voice;
		if ( ! v ) {
			return;
		}
		if ( this.detailsRequired ) {
			if ( this.panel.hidden ) {
				this.open();
			}
			this.focusDetails();
			return;
		}
		this.hidePanels();
		var back = el( 'button', {
			type: 'button',
			className: 'button button--primary',
			text: this.t.voiceBack,
			onclick: function () {
				self.hidePanels();
				self.input.focus();
			}
		} );
		this.voicePanel = el( 'div', { className: 'voice', role: 'region', 'aria-labelledby': 'aicxa-voice-title' }, [
			el( 'span', { className: 'voice__icon' }, [ icon( 'mic' ) ] ),
			el( 'h3', { className: 'voice__title', id: 'aicxa-voice-title', text: this.t.voiceTitle } ),
			el( 'p', { className: 'voice__text', text: v.text } ),
			back
		] );
		this.panel.insertBefore( this.voicePanel, this.composer );
		back.focus();
	};

	/* ------------------------------------------------------------------ */

	function start() {
		var host = document.getElementById( 'aicxa-chat-root' );
		if ( ! host || host.getAttribute( 'data-aicxa-mounted' ) ) {
			return;
		}
		var config;
		try {
			config = JSON.parse( host.getAttribute( 'data-aicxa-config' ) || '{}' );
		} catch ( e ) {
			return;
		}
		if ( ! config.endpoints || ! window.fetch ) {
			return;
		}
		host.setAttribute( 'data-aicxa-mounted', '1' );
		// Keep the widget outside page-builder wrappers that may clip or transform it.
		if ( host.parentNode !== document.body ) {
			document.body.appendChild( host );
		}
		new Widget( host, config ).mount();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
