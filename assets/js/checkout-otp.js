/**
 * Checkout OTP widget behavior (§8.5). Vanilla JS, event-delegated on
 * `document` rather than bound to specific elements — partly because
 * WooCommerce's AJAX order-review refresh can still touch surrounding
 * markup, and partly so rebinding is never a concern.
 *
 * Relies on `smsbdCheckoutOtp` localized by
 * SmsBd\Integrations\WooCommerce\CheckoutOtp::maybe_enqueue_assets():
 * { restUrl, nonce, verified }.
 */
( function () {
	'use strict';

	// PHP renders the widget via whichever of 'woocommerce_checkout_billing'
	// / 'woocommerce_after_checkout_billing_form' the active theme actually
	// fires (see CheckoutOtp::register() — this varies across themes and
	// page-builder-driven checkout layouts), so its exact position in the
	// billing column isn't guaranteed. Some themes also insert the actual
	// field markup into the DOM slightly after our script runs (client-side
	// hydration rather than being present in the initial HTML), so a single
	// one-shot move can run before the phone field exists yet. A
	// MutationObserver re-attempts the move on every DOM change instead of
	// guessing a fixed delay; the position check inside moveAfterPhoneField()
	// makes repeat calls a cheap no-op once correct — this is what actually
	// guarantees "right after the phone field" on any theme, regardless of
	// where PHP happened to render it.
	function moveAfterPhoneField() {
		var widgetEl = document.querySelector( '.smssbd-checkout-otp' );
		var phoneField = document.getElementById( 'billing_phone_field' );

		if ( ! widgetEl || ! phoneField ) {
			return;
		}

		if ( widgetEl.previousElementSibling !== phoneField ) {
			phoneField.insertAdjacentElement( 'afterend', widgetEl );
		}
	}

	moveAfterPhoneField();
	document.body.addEventListener( 'updated_checkout', moveAfterPhoneField );

	if ( 'undefined' !== typeof MutationObserver ) {
		var smsbdMoveObserver = new MutationObserver( moveAfterPhoneField );

		smsbdMoveObserver.observe( document.body, { childList: true, subtree: true } );
	}

	var STATE_ICONS = {
		success: '&#10003;',
		error: '&#10007;',
		prompt: '&#128274;',
		loading: '',
	};

	function billingPhoneField() {
		return document.getElementById( 'billing_phone' );
	}

	function billingPhone() {
		var field = billingPhoneField();

		return field ? field.value.trim() : '';
	}

	function widget( el ) {
		return el.closest( '.smssbd-checkout-otp' );
	}

	function escapeHtml( text ) {
		return String( text ).replace( /[<>&]/g, function ( c ) {
			return { '<': '&lt;', '>': '&gt;', '&': '&amp;' }[ c ];
		} );
	}

	/**
	 * @param {Element} root
	 * @param {string}  message
	 * @param {string}  state   One of: prompt, success, error, loading.
	 */
	function setStatus( root, message, state ) {
		var status = root.querySelector( '[data-smssbd-checkout-status]' );

		if ( status ) {
			status.innerHTML = '<p class="smssbd-otp-state smssbd-otp-state-static" data-state="' + state + '">' +
				( STATE_ICONS[ state ] ? '<span class="smssbd-otp-state-icon" aria-hidden="true">' + STATE_ICONS[ state ] + '</span>' : '' ) +
				escapeHtml( message ) + '</p>';
		}

		root.setAttribute( 'data-verified', 'success' === state ? '1' : '0' );
	}

	function showToast( root, message ) {
		var toast = root.querySelector( '[data-smssbd-checkout-toast]' );

		if ( ! toast ) {
			return;
		}

		var textEl = toast.querySelector( '[data-smssbd-checkout-toast-text]' );

		if ( textEl ) {
			textEl.textContent = message;
		}

		toast.hidden = false;
		toast.classList.remove( 'smssbd-is-visible' );

		// Force a reflow, then add the visible class on the next frame —
		// toggling `hidden` and the transition-triggering class in the same
		// tick would skip the animation (no rendered box existed a moment
		// earlier for the browser to transition from).
		// eslint-disable-next-line no-unused-expressions
		toast.offsetHeight;
		requestAnimationFrame( function () {
			toast.classList.add( 'smssbd-is-visible' );
		} );

		clearTimeout( toast._smsbdHideTimer );
		toast._smsbdHideTimer = setTimeout( function () {
			toast.classList.remove( 'smssbd-is-visible' );
			toast.hidden = true;
		}, 5000 );
	}

	/**
	 * A phone number the customer already verified is only valid for that
	 * exact number — if they edit the field afterward, the "verified" state
	 * must not keep showing (§46: changing the phone invalidates it).
	 */
	function resetToUnverified( root ) {
		if ( '1' !== root.getAttribute( 'data-verified' ) ) {
			return;
		}

		setStatus( root, window.smsbdCheckoutOtp.i18n.promptText, 'prompt' );

		var actions = root.querySelector( '[data-smssbd-checkout-actions]' );
		if ( actions ) {
			actions.hidden = false;
		}

		var codeRow = root.querySelector( '[data-smssbd-checkout-code-row]' );
		if ( codeRow ) {
			codeRow.hidden = true;
		}

		var codeInput = root.querySelector( '[data-smssbd-checkout-code]' );
		if ( codeInput ) {
			codeInput.value = '';
		}

		delete root.dataset.verifiedRawPhone;
	}

	( function watchPhoneField() {
		var field = billingPhoneField();

		if ( ! field ) {
			return;
		}

		field.addEventListener( 'input', function () {
			var root = document.querySelector( '.smssbd-checkout-otp' );

			if ( ! root || root.dataset.verifiedRawPhone === undefined ) {
				return;
			}

			if ( field.value.trim() !== root.dataset.verifiedRawPhone ) {
				resetToUnverified( root );
			}
		} );
	} )();

	function postJson( path, body ) {
		return fetch( window.smsbdCheckoutOtp.restUrl + path, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': window.smsbdCheckoutOtp.nonce,
			},
			body: JSON.stringify( body ),
		} ).then( function ( res ) {
			return res.json();
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		var sendBtn = e.target.closest( '[data-smssbd-checkout-send]' );
		var verifyBtn = e.target.closest( '[data-smssbd-checkout-verify]' );

		if ( sendBtn ) {
			e.preventDefault();

			var root = widget( sendBtn );
			var phone = billingPhone();

			if ( ! phone ) {
				setStatus( root, window.smsbdCheckoutOtp.i18n.enterPhoneFirst, 'error' );
				return;
			}

			sendBtn.disabled = true;
			setStatus( root, window.smsbdCheckoutOtp.i18n.sending, 'loading' );

			postJson( '/otp/request', { phone: phone, purpose: 'checkout' } )
				.then( function ( response ) {
					var message = response && response.message ? response.message : window.smsbdCheckoutOtp.i18n.genericError;

					// Developer Mode (Settings → OTP): the code comes back in
					// the response instead of going out by SMS. Never present
					// unless an admin explicitly turned that setting on.
					if ( response && response.dev_otp_code ) {
						message += ' [DEV] Code: ' + response.dev_otp_code;
					}

					setStatus( root, message, response && response.success ? 'prompt' : 'error' );

					if ( response && response.success ) {
						var codeRow = root.querySelector( '[data-smssbd-checkout-code-row]' );
						if ( codeRow ) {
							codeRow.hidden = false;
						}

						if ( response.dev_otp_code ) {
							var codeInput = root.querySelector( '[data-smssbd-checkout-code]' );
							if ( codeInput ) {
								codeInput.value = response.dev_otp_code;
							}
						}
					}
				} )
				.then( function () {
					sendBtn.disabled = false;
				} );

			return;
		}

		if ( verifyBtn ) {
			e.preventDefault();

			var vRoot = widget( verifyBtn );
			var vPhone = billingPhone();
			var codeInput = vRoot ? vRoot.querySelector( '[data-smssbd-checkout-code]' ) : null;
			var code = codeInput ? codeInput.value.trim() : '';

			if ( ! code ) {
				return;
			}

			verifyBtn.disabled = true;

			postJson( '/checkout/verify-phone', { phone: vPhone, code: code } )
				.then( function ( response ) {
					var message = response && response.message ? response.message : window.smsbdCheckoutOtp.i18n.genericError;
					var success = !! ( response && response.success );

					setStatus( vRoot, message, success ? 'success' : 'error' );

					if ( success ) {
						vRoot.dataset.verifiedRawPhone = vPhone;

						var actions = vRoot.querySelector( '[data-smssbd-checkout-actions]' );
						if ( actions ) {
							actions.hidden = true;
						}

						showToast( vRoot, window.smsbdCheckoutOtp.i18n.verifiedToast );
					}
				} )
				.then( function () {
					verifyBtn.disabled = false;
				} );
		}
	} );
} )();
