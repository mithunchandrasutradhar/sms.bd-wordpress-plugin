/**
 * sms.bd SMS Integration — inline/popup mobile-number OTP verification for
 * WooCommerce's native My Account registration form (RegisterPhoneVerification).
 * Plain vanilla JS, no build step.
 */
( function () {
	'use strict';

	/**
	 * Some themes / page builders render the registration form lazily — into
	 * a modal opened on click, via an AJAX-loaded tab, etc. — rather than
	 * having it present in the initial HTML. A one-shot DOMContentLoaded
	 * lookup would silently find nothing and never wire up at all in that
	 * case (the phone field simply doesn't exist yet), so a MutationObserver
	 * re-attempts initialization on every DOM change instead of assuming the
	 * form is there from the start (the same pattern checkout-otp.js already
	 * uses for the same reason). The dataset flag makes repeat calls a cheap
	 * no-op once a given phone field is already wired up.
	 */
	function initRegisterPhoneVerify() {
		var config = window.smsbdRegisterPhoneVerify;

		if ( ! config ) {
			return;
		}

		var phoneField = document.getElementById( 'smsbd_register_phone' );

		if ( ! phoneField || phoneField.dataset.smssbdInitialized ) {
			return;
		}

		phoneField.dataset.smssbdInitialized = '1';

		var tokenField    = document.getElementById( 'smsbd_register_phone_token' );
		var statusEl      = document.querySelector( '.smssbd-register-phone-status' );
		var restUrl       = ( config.restUrl || '' ).replace( /\/$/, '' );
		var nonce         = config.nonce || '';
		// wp_localize_script() casts every scalar value to a string, so
		// config.codeLength arrives as e.g. "6", not the number 6 — parsed
		// here once so the strict-equality length check below actually works.
		var codeLength = parseInt( config.codeLength, 10 ) || 6;
		var isPopup       = 'popup' === config.uiStyle;
		var i18n          = config.i18n || {};

		var lastSentFor    = null;
		var verifiedPhone  = null;

		var inlineRow        = document.getElementById( 'smsbd_register_phone_code_row' );
		var inlineCodeInput  = document.getElementById( 'smsbd_register_phone_code_inline' );
		var inlineResendBtn  = inlineRow ? inlineRow.querySelector( '[data-action="resend"]' ) : null;

		var popupTrigger    = document.getElementById( 'smsbd_register_phone_verify_trigger' );
		var popupModal      = document.getElementById( 'smsbd-register-phone-modal' );
		var popupCodeInput  = document.getElementById( 'smsbd_register_phone_code_popup' );
		var popupVerifyBtn  = popupModal ? popupModal.querySelector( '[data-action="verify"]' ) : null;
		var popupResendBtn  = popupModal ? popupModal.querySelector( '[data-action="resend"]' ) : null;
		var popupMessage    = popupModal ? popupModal.querySelector( '.smssbd-register-phone-modal-message' ) : null;

		var inlineCountdownEl = inlineResendBtn ? inlineResendBtn.querySelector( '.smssbd-resend-countdown' ) : null;
		var popupCountdownEl  = popupResendBtn ? popupResendBtn.querySelector( '.smssbd-resend-countdown' ) : null;
		var countdownTimer    = null;

		if ( popupCodeInput ) {
			popupCodeInput.setAttribute( 'maxlength', String( codeLength ) );
		}

		if ( inlineCodeInput ) {
			inlineCodeInput.setAttribute( 'maxlength', String( codeLength ) );
		}

		// A theme's own tab-switch animation (transform/filter on an ancestor)
		// silently turns `position: fixed` into "fixed relative to that
		// ancestor" instead of the viewport, which is exactly what makes a
		// modal render pinned inside the login/register card instead of
		// centered on the whole page. Moving it to be a direct child of
		// <body> sidesteps that regardless of which theme is active.
		if ( popupModal && popupModal.parentElement !== document.body ) {
			document.body.appendChild( popupModal );
		}

		// A required Mobile Number makes Email optional — a customer without
		// one still gets a valid account via a phone-derived placeholder
		// address (RegisterPhoneVerification::maybe_fill_placeholder_email());
		// this just brings the form's own required-ness/labeling in line with
		// that, matching how the Mobile Number field itself shows "(optional)"
		// when it isn't the required one.
		if ( config.required ) {
			var emailField = document.getElementById( 'reg_email' );

			if ( emailField ) {
				emailField.removeAttribute( 'required' );

				var emailLabel = document.querySelector( 'label[for="reg_email"]' );

				if ( emailLabel ) {
					// The visible "*" and the screen-reader-only "Required"
					// text are two separate spans in WooCommerce's own markup
					// — removing only one leaves the other contradicting the
					// "(optional)" text being added below (a screen reader
					// would announce "Email address, Required, optional").
					var emailRequiredMark = emailLabel.querySelector( '.required' );

					if ( emailRequiredMark ) {
						emailRequiredMark.remove();
					}

					var emailRequiredSrText = emailLabel.querySelector( '.screen-reader-text' );

					if ( emailRequiredSrText ) {
						emailRequiredSrText.remove();
					}

					var emailOptionalMark = document.createElement( 'span' );
					emailOptionalMark.className = 'smssbd-optional-label';
					emailOptionalMark.textContent = ' (' + ( i18n.optional || 'optional' ) + ')';
					emailLabel.appendChild( emailOptionalMark );
				}
			}
		}

		/**
		 * Some themes' own button/row CSS sets `display` on these elements
		 * with enough specificity to beat the browser's default `[hidden] {
		 * display: none }` rule (author styles always win over the user-agent
		 * stylesheet, regardless of the `hidden` attribute) — the same class
		 * of bug already hit elsewhere in this plugin with `required` +
		 * `display:none`. Setting `style.display` explicitly alongside the
		 * `hidden` property/attribute makes hiding actually stick.
		 */
		function setHidden( el, isHidden ) {
			if ( ! el ) {
				return;
			}

			el.hidden = isHidden;
			el.style.display = isHidden ? 'none' : '';
		}

		function setStatus( text, isError ) {
			if ( ! statusEl ) {
				return;
			}

			statusEl.textContent = text || '';
			statusEl.classList.toggle( 'smssbd-is-error', !! isError );
		}

		function stopCountdown() {
			if ( countdownTimer ) {
				window.clearInterval( countdownTimer );
				countdownTimer = null;
			}

			[ inlineResendBtn, popupResendBtn ].forEach( function ( btn ) {
				if ( btn ) {
					btn.disabled = false;
				}
			} );

			[ inlineCountdownEl, popupCountdownEl ].forEach( function ( el ) {
				if ( el ) {
					el.textContent = '';
				}
			} );
		}

		function startCountdown( seconds ) {
			stopCountdown();

			var remaining = parseInt( seconds, 10 );

			if ( ! remaining || remaining <= 0 ) {
				return;
			}

			[ inlineResendBtn, popupResendBtn ].forEach( function ( btn ) {
				if ( btn ) {
					btn.disabled = true;
				}
			} );

			function render() {
				[ inlineCountdownEl, popupCountdownEl ].forEach( function ( el ) {
					if ( el ) {
						el.textContent = ' (' + remaining + 's)';
					}
				} );
			}

			render();

			countdownTimer = window.setInterval( function () {
				remaining--;

				if ( remaining <= 0 ) {
					stopCountdown();
					return;
				}

				render();
			}, 1000 );
		}

		/**
		 * A verification failure earlier in the same page load (e.g. the
		 * customer clicked Register before verifying) leaves a WooCommerce
		 * error notice — "<strong>Error:</strong> Please verify your mobile
		 * number…" — sitting statically at the top of the form. WooCommerce
		 * has no JS API to dismiss it, and leaving it up after a since-
		 * successful verification reads as if verification is still failing,
		 * so remove just the phone-related line(s) once it actually succeeds.
		 */
		function clearStalePhoneNotices() {
			var knownMessages = [ i18n.phoneRequired, i18n.verifyFirst ].filter( Boolean );

			if ( ! knownMessages.length ) {
				return;
			}

			document.querySelectorAll( '.woocommerce-error li' ).forEach( function ( item ) {
				var text = item.textContent || '';
				var matches = knownMessages.some( function ( known ) {
					return text.indexOf( known ) !== -1;
				} );

				if ( ! matches ) {
					return;
				}

				var list = item.parentElement;
				item.remove();

				if ( list && ! list.children.length ) {
					list.remove();
				}
			} );
		}

		function postJson( endpoint, body ) {
			return window.fetch( restUrl + '/' + endpoint, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( body ),
				credentials: 'same-origin',
			} ).then( function ( response ) {
				return response.json().then( function ( data ) {
					return { ok: response.ok, data: data };
				} );
			} );
		}

		function resetVerification() {
			verifiedPhone = null;
			lastSentFor = null;
			stopCountdown();

			if ( tokenField ) {
				tokenField.value = '';
			}
		}

		/**
		 * Developer Mode (Settings → OTP): the REST response carries the
		 * plaintext code directly instead of it going out by SMS. Surfacing
		 * it here is purely a testing convenience — it never appears unless
		 * an admin has explicitly turned that setting on.
		 */
		function appendDevOtpCode( message, data ) {
			if ( ! data || ! data.dev_otp_code ) {
				return message;
			}

			return message + ' [DEV] Code: ' + data.dev_otp_code;
		}

		function requestCode( phone ) {
			if ( ! phone ) {
				return;
			}

			setStatus( i18n.sending || 'Sending code…', false );

			postJson( 'register-phone/request', { phone: phone } ).then( function ( result ) {
				var data = result.data || {};

				if ( data.success || data.cooldown_seconds ) {
					lastSentFor = phone;

					if ( isPopup ) {
						if ( popupMessage ) {
							popupMessage.textContent = data.message || '';
						}

						setHidden( popupModal, false );

						if ( popupCodeInput ) {
							popupCodeInput.value = data.dev_otp_code || '';
							popupCodeInput.focus();
						}
					} else if ( inlineRow ) {
						setHidden( inlineRow, false );

						if ( inlineCodeInput ) {
							if ( data.dev_otp_code ) {
								// Prefill and let the existing 'input' listener
								// below auto-verify it, same as a customer
								// finishing typing a real code.
								inlineCodeInput.value = data.dev_otp_code;
								inlineCodeInput.dispatchEvent( new Event( 'input', { bubbles: true } ) );
							} else {
								inlineCodeInput.value = '';
							}

							inlineCodeInput.focus();
						}
					}

					setStatus( appendDevOtpCode( data.message || '', data ), false );
					startCountdown( data.cooldown_seconds );
				} else {
					setStatus( data.message || i18n.genericError || 'Something went wrong.', true );
				}
			} ).catch( function () {
				setStatus( i18n.genericError || 'Something went wrong.', true );
			} );
		}

		function verifyCode( code ) {
			var phone = lastSentFor || phoneField.value.trim();

			if ( ! code || ! phone ) {
				return;
			}

			postJson( 'register-phone/verify', { phone: phone, code: code } ).then( function ( result ) {
				var data = result.data || {};

				if ( data.success && data.token ) {
					if ( tokenField ) {
						tokenField.value = data.token;
					}

					verifiedPhone = phone;
					stopCountdown();
					setStatus( i18n.verified || 'Mobile number verified.', false );
					clearStalePhoneNotices();

					setHidden( popupModal, true );
					setHidden( popupTrigger, true );
					setHidden( inlineRow, true );
				} else {
					setStatus( data.message || i18n.genericError || 'Invalid code.', true );
				}
			} ).catch( function () {
				setStatus( i18n.genericError || 'Something went wrong.', true );
			} );
		}

		if ( isPopup ) {
			if ( popupTrigger ) {
				popupTrigger.addEventListener( 'click', function () {
					requestCode( phoneField.value.trim() );
				} );

				phoneField.addEventListener( 'input', function () {
					setHidden( popupTrigger, '' === phoneField.value.trim() );
				} );
			}

			if ( popupVerifyBtn ) {
				popupVerifyBtn.addEventListener( 'click', function () {
					verifyCode( popupCodeInput ? popupCodeInput.value.trim() : '' );
				} );
			}

			if ( popupResendBtn ) {
				popupResendBtn.addEventListener( 'click', function () {
					requestCode( phoneField.value.trim() );
				} );
			}
		} else {
			// Inline mode: sending happens automatically once the customer
			// moves on from the phone field, mirroring Checkout OTP's own
			// pattern rather than requiring a separate "Send Code" click.
			phoneField.addEventListener( 'blur', function () {
				var phone = phoneField.value.trim();

				if ( phone && phone !== lastSentFor ) {
					requestCode( phone );
				}
			} );

			if ( inlineCodeInput ) {
				inlineCodeInput.addEventListener( 'input', function () {
					var value = inlineCodeInput.value.trim();

					if ( value.length === codeLength ) {
						verifyCode( value );
					}
				} );
			}

			if ( inlineResendBtn ) {
				inlineResendBtn.addEventListener( 'click', function () {
					requestCode( phoneField.value.trim() );
				} );
			}
		}

		// Editing the phone number after it was verified invalidates that
		// verification — the token is bound to the exact number it was
		// issued for (gate_registration() checks this server-side too).
		phoneField.addEventListener( 'input', function () {
			if ( verifiedPhone && phoneField.value.trim() !== verifiedPhone ) {
				resetVerification();
				setStatus( '', false );
			}
		} );

		var form = phoneField.closest( 'form' );

		if ( form ) {
			form.addEventListener( 'submit', function ( e ) {
				var phone = phoneField.value.trim();

				if ( ! phone ) {
					if ( config.required ) {
						e.preventDefault();
						setStatus( i18n.phoneRequired || 'Please enter and verify your mobile number.', true );
					}

					return;
				}

				if ( ! tokenField || ! tokenField.value ) {
					e.preventDefault();
					setStatus( i18n.verifyFirst || 'Please verify your mobile number before submitting.', true );

					if ( isPopup && popupTrigger && popupTrigger.hidden === false ) {
						popupTrigger.click();
					}
				}
			} );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', initRegisterPhoneVerify );
	} else {
		initRegisterPhoneVerify();
	}

	if ( 'undefined' !== typeof MutationObserver ) {
		var smsbdRegisterObserver = new MutationObserver( initRegisterPhoneVerify );

		smsbdRegisterObserver.observe( document.body, { childList: true, subtree: true } );
	}
} )();
