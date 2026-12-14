/**
 * AI Customer Experience Assistant — admin behaviour (vanilla JS, no build step).
 */
( function () {
	'use strict';

	var i18n = ( window.aicxaAdmin && window.aicxaAdmin.i18n ) || {};

	/**
	 * Confirmation for forms and links marked with data-aicxa-confirm="message".
	 */
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		var message = form.getAttribute( 'data-aicxa-confirm' );
		if ( message && ! window.confirm( message || i18n.confirm ) ) {
			event.preventDefault();
		}
	} );

	document.addEventListener( 'click', function ( event ) {
		// Links and individual submit buttons (e.g. "Restore all") marked for confirmation.
		var el = event.target.closest( 'a[data-aicxa-confirm], button[data-aicxa-confirm], input[type="submit"][data-aicxa-confirm]' );
		if ( el && ! window.confirm( el.getAttribute( 'data-aicxa-confirm' ) || i18n.confirm ) ) {
			event.preventDefault();
			event.stopPropagation();
		}
	} );

	/**
	 * Keeps the hex label next to colour inputs in sync.
	 */
	document.addEventListener( 'input', function ( event ) {
		var input = event.target;
		if ( input.type === 'color' ) {
			var label = input.parentNode.querySelector( '.aicxa-color-value' );
			if ( label ) {
				label.textContent = input.value;
			}
		}
	} );

	/**
	 * Media-library image picker for [data-aicxa-image] fields.
	 */
	function initImageField( wrap ) {
		var input = wrap.querySelector( 'input[type="hidden"]' );
		var preview = wrap.querySelector( '.aicxa-image-field__preview' );
		var img = preview ? preview.querySelector( 'img' ) : null;
		var chooseBtn = wrap.querySelector( '[data-aicxa-image-choose]' );
		var removeBtn = wrap.querySelector( '[data-aicxa-image-remove]' );
		var frame = null;

		if ( ! input || ! chooseBtn ) {
			return;
		}

		chooseBtn.addEventListener( 'click', function () {
			if ( ! window.wp || ! window.wp.media ) {
				return;
			}
			if ( ! frame ) {
				frame = window.wp.media( {
					title: i18n.chooseImage,
					button: { text: i18n.useImage },
					library: { type: 'image' },
					multiple: false
				} );
				frame.on( 'select', function () {
					var attachment = frame.state().get( 'selection' ).first().toJSON();
					var url = ( attachment.sizes && attachment.sizes.thumbnail ) ? attachment.sizes.thumbnail.url : attachment.url;
					input.value = attachment.id;
					if ( img ) {
						img.src = url;
					}
					if ( preview ) {
						preview.hidden = false;
					}
					if ( removeBtn ) {
						removeBtn.hidden = false;
					}
				} );
			}
			frame.open();
		} );

		if ( removeBtn ) {
			removeBtn.addEventListener( 'click', function () {
				input.value = '0';
				if ( preview ) {
					preview.hidden = true;
				}
				removeBtn.hidden = true;
			} );
		}
	}

	document.querySelectorAll( '[data-aicxa-image]' ).forEach( initImageField );

	/**
	 * Knowledge Base list: select all on page, and confirmation for destructive bulk actions.
	 */
	document.addEventListener( 'change', function ( event ) {
		if ( event.target.matches( '[data-aicxa-kb-check-all]' ) ) {
			document.querySelectorAll( '[data-aicxa-kb-check]' ).forEach( function ( box ) {
				box.checked = event.target.checked;
			} );
		}
	} );

	var bulkForm = document.querySelector( '[data-aicxa-kb-bulk]' );
	if ( bulkForm ) {
		bulkForm.addEventListener( 'submit', function ( event ) {
			var action = bulkForm.querySelector( 'select[name="bulk_action"]' ).value;
			var all = bulkForm.querySelector( '[data-aicxa-select-all-matching]' ).checked;
			var picked = bulkForm.querySelectorAll( '[data-aicxa-kb-check]:checked' ).length;
			var t = i18n.kb || {};
			if ( ! action ) {
				event.preventDefault();
				window.alert( t.chooseAction || 'Choose an action.' );
				return;
			}
			if ( ! all && ! picked ) {
				event.preventDefault();
				window.alert( t.selectRecords || 'Select at least one record.' );
				return;
			}
			var message = '';
			if ( 'delete' === action ) {
				message = t.confirmDelete;
			} else if ( 'exclude' === action ) {
				message = t.confirmExclude;
			}
			if ( all ) {
				message = ( t.confirmAll || '' ) + ( message ? ' ' + message : '' );
			}
			if ( message && ! window.confirm( message ) ) {
				event.preventDefault();
			}
		} );
	}

	/**
	 * Visitors and Conversations lists: select all, and checks before bulk actions.
	 */
	document.addEventListener( 'change', function ( event ) {
		if ( event.target.matches( '[data-aicxa-check-all]' ) ) {
			var form = event.target.closest( 'form' );
			( form || document ).querySelectorAll( '[data-aicxa-check]' ).forEach( function ( box ) {
				box.checked = event.target.checked;
			} );
		}
	} );

	document.querySelectorAll( '[data-aicxa-bulk-form]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			var select = form.querySelector( 'select[name="bulk_action"]' );
			var t = i18n.kb || {};
			if ( ! select || ! select.value ) {
				event.preventDefault();
				window.alert( t.chooseAction || 'Choose an action.' );
				return;
			}
			if ( ! form.querySelectorAll( '[data-aicxa-check]:checked' ).length ) {
				event.preventDefault();
				window.alert( i18n.selectItems || 'Select at least one item.' );
				return;
			}
			var option = select.options[ select.selectedIndex ];
			var danger = option ? option.getAttribute( 'data-aicxa-danger' ) : '';
			if ( danger && ! window.confirm( danger ) ) {
				event.preventDefault();
			}
		} );
	} );

	/**
	 * Export screen: show only the options that apply to the chosen export.
	 */
	function syncExport() {
		var picked = document.querySelector( '[data-aicxa-export-type]:checked' );
		if ( ! picked ) {
			return;
		}
		var toggle = function ( selector, show ) {
			var box = document.querySelector( selector );
			if ( box ) {
				box.hidden = ! show;
				box.querySelectorAll( 'input, select' ).forEach( function ( input ) {
					input.disabled = ! show;
				} );
			}
		};
		toggle( '[data-aicxa-export-dates]', picked.getAttribute( 'data-dated' ) === '1' );
		toggle( '[data-aicxa-export-leads]', picked.getAttribute( 'data-leads' ) === '1' );
		toggle( '[data-aicxa-export-contact]', picked.getAttribute( 'data-contact' ) === '1' );
	}
	document.addEventListener( 'change', function ( event ) {
		if ( event.target.matches( '[data-aicxa-export-type]' ) ) {
			syncExport();
		}
		// Analytics: editing a date switches the period to "Custom dates".
		if ( event.target.matches( '.aicxa-range input[type="date"]' ) ) {
			var range = document.querySelector( '[data-aicxa-range]' );
			if ( range ) {
				range.value = 'custom';
			}
		}
	} );
	syncExport();
}() );
