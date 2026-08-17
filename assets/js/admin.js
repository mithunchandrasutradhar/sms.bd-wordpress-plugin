/**
 * sms.bd SMS Integration — shared admin UI behavior.
 *
 * Plain vanilla JS (jQuery is loaded as a dependency but intentionally not
 * used here). Relies on `smsbdAdmin` localized by
 * SmsBd\Admin\AjaxHandlers::enqueue_assets(): { ajaxUrl, nonces: {...} }.
 *
 * Integration contract for the "Send Test SMS" behavior, shared with any
 * other admin page (e.g. the standalone Test SMS screen, built separately):
 * wrap the form/markup in an element with class `smssbd-test-sms-form`
 * containing inputs named `to`, `message`, `sender_id`, `content_id`, plus
 * a trigger element carrying `data-smssbd-send-test` (or a `type="submit"`
 * button), and — optionally — a `[data-smssbd-test-result]` (or
 * `.smssbd-test-sms-result`) element to receive the response. If the
 * container has `data-message-source="<id>"` / `data-sender-source="<id>"` /
 * `data-content-source="<id>"` attributes, those element's live values are
 * copied in immediately before sending (used by the Template editor to send
 * the current, possibly-unsaved, textarea contents).
 */
( function () {
	'use strict';

	function ready( fn ) {
		if ( 'loading' !== document.readyState ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	function setBusy( el, busy ) {
		if ( ! el ) {
			return;
		}

		el.disabled = !! busy;
		el.classList.toggle( 'smssbd-is-busy', !! busy );
	}

	function postAjax( action, data ) {
		var params = new URLSearchParams();
		params.set( 'action', action );

		Object.keys( data || {} ).forEach( function ( key ) {
			params.set( key, null === data[ key ] || undefined === data[ key ] ? '' : data[ key ] );
		} );

		return fetch( window.smsbdAdmin.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: params.toString(),
		} ).then( function ( res ) {
			return res.json();
		} );
	}

	/**
	 * @param {Element}  el
	 * @param {Object}   response
	 * @param {boolean}  [detailed] Show request_id/error_code/charge, not just the message.
	 */
	function renderAjaxResult( el, response, detailed ) {
		if ( ! el ) {
			return;
		}

		var data = ( response && response.data ) || {};
		var ok   = !! ( response && response.success );

		el.hidden = false;
		el.classList.remove( 'smssbd-notice--success', 'smssbd-notice--error' );
		el.classList.add( 'smssbd-notice', ok ? 'smssbd-notice--success' : 'smssbd-notice--error' );

		if ( ! detailed ) {
			el.textContent = data.message || ( ok ? 'OK' : 'Error' );
			return;
		}

		var lines = [];
		lines.push( data.message || ( ok ? 'Sent' : 'Failed' ) );

		if ( data.request_id ) {
			lines.push( 'Request ID: ' + data.request_id );
		}

		if ( data.error_code ) {
			lines.push( 'Error code: ' + data.error_code );
		}

		if ( data.charge ) {
			lines.push( 'Charge: ' + data.charge );
		}

		el.innerHTML = '';

		lines.forEach( function ( line ) {
			var p = document.createElement( 'p' );
			p.textContent = line;
			el.appendChild( p );
		} );
	}

	/**
	 * Phone-number reveal toggle for the Logs table (§15 privacy).
	 */
	function initRevealToggles() {
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '.smssbd-reveal-toggle' );

			if ( ! btn ) {
				return;
			}

			var targetId = btn.getAttribute( 'data-target' );
			var masked   = targetId && document.getElementById( targetId + '-masked' );
			var full     = targetId && document.getElementById( targetId + '-full' );

			if ( ! masked || ! full ) {
				return;
			}

			var revealing = full.hasAttribute( 'hidden' );

			if ( revealing ) {
				full.removeAttribute( 'hidden' );
				masked.setAttribute( 'hidden', '' );
				btn.textContent = btn.getAttribute( 'data-label-hide' ) || 'Hide';
			} else {
				full.setAttribute( 'hidden', '' );
				masked.removeAttribute( 'hidden' );
				btn.textContent = btn.getAttribute( 'data-label-reveal' ) || 'Reveal';
			}
		} );
	}

	/**
	 * Test Connection button. Convention: a trigger element carrying
	 * `[data-smssbd-test-connection]`, with an adjacent
	 * `[data-smssbd-test-connection-result]` element to display the result
	 * (searched first within the trigger's parent, then the whole document).
	 */
	function initTestConnection() {
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '[data-smssbd-test-connection]' );

			if ( ! btn ) {
				return;
			}

			e.preventDefault();

			var resultEl = ( btn.parentElement && btn.parentElement.querySelector( '[data-smssbd-test-connection-result]' ) )
				|| document.querySelector( '[data-smssbd-test-connection-result]' );

			setBusy( btn, true );

			postAjax( 'smsbd_test_connection', { nonce: window.smsbdAdmin.nonces.testConnection } )
				.then( function ( response ) {
					renderAjaxResult( resultEl, response );
				} )
				.catch( function () {
					renderAjaxResult( resultEl, { success: false, data: { message: 'Request failed.' } } );
				} )
				.then( function () {
					setBusy( btn, false );
				} );
		} );
	}

	/**
	 * Send Test SMS — shared between the standalone Test SMS screen and the
	 * Template editor's "Send Test SMS" button. See file header for the
	 * markup contract.
	 */
	function initSendTestSms() {
		document.addEventListener( 'click', function ( e ) {
			var trigger = e.target.closest(
				'.smssbd-test-sms-form [data-smssbd-send-test], .smssbd-test-sms-form [type="submit"]'
			);

			if ( ! trigger ) {
				return;
			}

			e.preventDefault();

			var container = trigger.closest( '.smssbd-test-sms-form' );

			if ( ! container ) {
				return;
			}

			var toField      = container.querySelector( '[name="to"]' );
			var messageField = container.querySelector( '[name="message"]' );
			var senderField  = container.querySelector( '[name="sender_id"]' );
			var contentField = container.querySelector( '[name="content_id"]' );
			var resultEl      = container.querySelector( '[data-smssbd-test-result], .smssbd-test-sms-result' );

			[ [ 'data-message-source', messageField ], [ 'data-sender-source', senderField ], [ 'data-content-source', contentField ] ]
				.forEach( function ( pair ) {
					var sourceId = container.getAttribute( pair[ 0 ] );
					var source   = sourceId && document.getElementById( sourceId );

					if ( source && pair[ 1 ] ) {
						pair[ 1 ].value = source.value;
					}
				} );

			var to = toField ? toField.value.trim() : '';
			var message = messageField ? messageField.value.trim() : '';

			if ( ! to || ! message ) {
				renderAjaxResult( resultEl, { success: false, data: { message: 'Recipient and message are required.' } }, true );
				return;
			}

			setBusy( trigger, true );

			postAjax( 'smsbd_send_test_sms', {
				nonce: window.smsbdAdmin.nonces.sendTestSms,
				to: to,
				message: message,
				sender_id: senderField ? senderField.value : '',
				content_id: contentField ? contentField.value : '',
			} )
				.then( function ( response ) {
					renderAjaxResult( resultEl, response, true );
				} )
				.catch( function () {
					renderAjaxResult( resultEl, { success: false, data: { message: 'Request failed.' } }, true );
				} )
				.then( function () {
					setBusy( trigger, false );
				} );
		} );
	}

	/**
	 * Manual delivery-status refresh button rendered per-row by
	 * LogsListTable::column_delivery_status().
	 */
	function initRefreshDelivery() {
		var knownStatuses = [ 'delivered', 'failed', 'submitted', 'queued', 'rejected', 'sending', 'unknown' ];

		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '.smssbd-refresh-delivery' );

			if ( ! btn ) {
				return;
			}

			e.preventDefault();

			var messageId = btn.getAttribute( 'data-message-id' );

			if ( ! messageId ) {
				return;
			}

			setBusy( btn, true );

			postAjax( 'smsbd_refresh_delivery', {
				nonce: window.smsbdAdmin.nonces.refreshDelivery,
				message_id: messageId,
			} )
				.then( function ( response ) {
					if ( ! response || ! response.success ) {
						return;
					}

					var data   = response.data || {};
					var cell   = btn.closest( 'td' );
					var badge  = cell && cell.querySelector( '.smssbd-badge' );
					var status = String( data.delivery_status || '' ).toLowerCase();

					if ( badge && status ) {
						var modifier = knownStatuses.indexOf( status ) !== -1 ? status : 'unknown';
						badge.className  = 'smssbd-badge smssbd-badge--' + modifier;
						badge.textContent = status.charAt( 0 ).toUpperCase() + status.slice( 1 );
					}

					if ( [ 'delivered', 'failed', 'rejected' ].indexOf( status ) !== -1 ) {
						btn.remove();
					}
				} )
				.then( function () {
					setBusy( btn, false );
				} );
		} );
	}

	/**
	 * Manual "Resend" from the Logs page (§32/§66) — re-sends the exact
	 * stored message as a new send attempt via wp_ajax_smsbd_resend_message.
	 */
	function initResendMessage() {
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '.smssbd-resend-message' );

			if ( ! btn ) {
				return;
			}

			e.preventDefault();

			var messageId = btn.getAttribute( 'data-message-id' );
			var confirmText = btn.getAttribute( 'data-confirm' );

			if ( ! messageId || ( confirmText && ! window.confirm( confirmText ) ) ) {
				return;
			}

			setBusy( btn, true );

			postAjax( 'smsbd_resend_message', {
				nonce: window.smsbdAdmin.nonces.resendMessage,
				message_id: messageId,
			} )
				.then( function ( response ) {
					var data = ( response && response.data ) || {};
					var label = data.message ? data.message : ( response && response.success ? 'Sent' : 'Failed' );

					btn.insertAdjacentHTML(
						'afterend',
						'<span class="smssbd-resend-result">' + label.replace( /[<>&]/g, function ( c ) {
							return { '<': '&lt;', '>': '&gt;', '&': '&amp;' }[ c ];
						} ) + '</span>'
					);
				} )
				.then( function () {
					setBusy( btn, false );
				} );
		} );
	}

	/**
	 * Live raw character count on the Template editor's message textarea.
	 * The authoritative encoding/segment estimate is server-computed at
	 * save time (TemplateEngine::estimate_segments()) — this is just a
	 * live `.length` counter, not a GSM-7 re-implementation.
	 */
	function initCharCounter() {
		var textarea = document.getElementById( 'smssbd-message' );
		var counter  = document.getElementById( 'smssbd-char-count' );

		if ( ! textarea || ! counter ) {
			return;
		}

		var update = function () {
			counter.textContent = String( textarea.value.length );
		};

		textarea.addEventListener( 'input', update );
		update();
	}

	/**
	 * Keeps the variable picker's option list in sync with the selected
	 * event (each <option> in #smssbd-event carries its allowed variables
	 * as a JSON `data-variables` attribute, rendered server-side).
	 */
	function initEventVariableSync() {
		var eventSelect    = document.getElementById( 'smssbd-event' );
		var variableSelect = document.getElementById( 'smssbd-variable-select' );

		if ( ! eventSelect || ! variableSelect ) {
			return;
		}

		eventSelect.addEventListener( 'change', function () {
			var option    = eventSelect.options[ eventSelect.selectedIndex ];
			var variables = [];

			try {
				variables = JSON.parse( option.getAttribute( 'data-variables' ) || '[]' );
			} catch ( err ) {
				variables = [];
			}

			variableSelect.innerHTML = '';

			variables.forEach( function ( name ) {
				var opt = document.createElement( 'option' );
				opt.value = name;
				opt.textContent = '{' + name + '}';
				variableSelect.appendChild( opt );
			} );
		} );
	}

	/**
	 * Insert-at-cursor helper for the variable picker. Convention: a button
	 * with `[data-smssbd-insert-variable]`, `data-target` (textarea id) and
	 * `data-source` (select id holding the variable name to insert).
	 */
	function initVariableInsert() {
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '[data-smssbd-insert-variable]' );

			if ( ! btn ) {
				return;
			}

			var targetId = btn.getAttribute( 'data-target' );
			var sourceId = btn.getAttribute( 'data-source' );
			var textarea = targetId && document.getElementById( targetId );
			var select   = sourceId && document.getElementById( sourceId );

			if ( ! textarea || ! select || ! select.value ) {
				return;
			}

			var variable = '{' + select.value + '}';
			var start    = textarea.selectionStart || 0;
			var end      = textarea.selectionEnd || 0;
			var value    = textarea.value;

			textarea.value = value.slice( 0, start ) + variable + value.slice( end );

			var cursor = start + variable.length;
			textarea.focus();
			textarea.setSelectionRange( cursor, cursor );
			textarea.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
	}

	/**
	 * Dark mode is opt-in only, via this explicit toggle — never inferred
	 * from the OS/browser color scheme (see assets/css/admin.css). The
	 * choice is scoped to the `.smssbd-shell` wrapper and persisted per
	 * browser in localStorage.
	 */
	function initThemeToggle() {
		var STORAGE_KEY = 'smsbd_theme';
		var shell = document.querySelector( '.smssbd-shell' );
		var toggle = document.getElementById( 'smssbd-theme-toggle' );

		if ( ! shell || ! toggle ) {
			return;
		}

		function apply( isDark ) {
			if ( isDark ) {
				shell.setAttribute( 'data-smssbd-theme', 'dark' );
			} else {
				shell.removeAttribute( 'data-smssbd-theme' );
			}
			toggle.setAttribute( 'aria-pressed', isDark ? 'true' : 'false' );
		}

		var saved = null;
		try {
			saved = window.localStorage.getItem( STORAGE_KEY );
		} catch ( e ) {
			saved = null;
		}

		apply( 'dark' === saved );

		toggle.addEventListener( 'click', function () {
			var isDark = 'dark' === shell.getAttribute( 'data-smssbd-theme' );
			apply( ! isDark );

			try {
				window.localStorage.setItem( STORAGE_KEY, isDark ? 'light' : 'dark' );
			} catch ( e ) {
				// Storage unavailable (private browsing etc) — the toggle still
				// works for the current page view, it just won't persist.
			}
		} );
	}

	ready( function () {
		initThemeToggle();

		if ( ! window.smsbdAdmin ) {
			return;
		}

		initRevealToggles();
		initTestConnection();
		initSendTestSms();
		initRefreshDelivery();
		initResendMessage();
		initCharCounter();
		initEventVariableSync();
		initVariableInsert();
	} );
} )();
