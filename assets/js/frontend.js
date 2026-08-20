/**
 * sms.bd SMS Integration — front-end OTP widgets + authenticated send form.
 * Plain vanilla JS, no build step, enqueued as-is.
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var config = window.smsbdFrontend || {};
		var restUrl = ( config.restUrl || '' ).replace( /\/$/, '' );

		var widgets = document.querySelectorAll( '.smssbd-otp-widget' );

		for ( var i = 0; i < widgets.length; i++ ) {
			initOtpWidget( widgets[ i ], restUrl, config.nonce || '', config );
		}

		var sendForms = document.querySelectorAll( '.smssbd-send-sms-form' );

		for ( var j = 0; j < sendForms.length; j++ ) {
			initSendSmsForm( sendForms[ j ], restUrl, config.nonce || '' );
		}

		initOtpModals();
	} );

	/**
	 * "Log in with OTP" / "Register with OTP" trigger buttons open the
	 * matching #id popup (MyAccountOtpPanel); backdrop click, the close
	 * button, or Escape all close whichever popup is currently open.
	 */
	function initOtpModals() {
		var triggers = document.querySelectorAll( '[data-smssbd-modal-open]' );

		if ( ! triggers.length ) {
			return;
		}

		function closeModal( modal ) {
			modal.setAttribute( 'hidden', '' );
		}

		// A theme's own tab-switch animation (transform/filter on an
		// ancestor) silently turns `position: fixed` into "fixed relative to
		// that ancestor" instead of the viewport — which is exactly what
		// makes a modal render pinned inside the login/register card instead
		// of centered on the whole page. Moving it to be a direct child of
		// <body> sidesteps that regardless of which theme is active.
		document.querySelectorAll( '.smssbd-otp-modal' ).forEach( function ( modal ) {
			if ( modal.parentElement !== document.body ) {
				document.body.appendChild( modal );
			}
		} );

		triggers.forEach( function ( trigger ) {
			trigger.addEventListener( 'click', function () {
				var modal = document.getElementById( trigger.getAttribute( 'data-smssbd-modal-open' ) );

				if ( ! modal ) {
					return;
				}

				modal.removeAttribute( 'hidden' );

				var firstInput = modal.querySelector( 'input' );

				if ( firstInput ) {
					firstInput.focus();
				}
			} );
		} );

		document.querySelectorAll( '.smssbd-otp-modal' ).forEach( function ( modal ) {
			modal.querySelectorAll( '[data-smssbd-modal-close]' ).forEach( function ( closer ) {
				closer.addEventListener( 'click', function () {
					closeModal( modal );
				} );
			} );
		} );

		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' !== e.key ) {
				return;
			}

			document.querySelectorAll( '.smssbd-otp-modal:not([hidden])' ).forEach( closeModal );
		} );
	}

	/**
	 * Wire up a single [data-mode] OTP widget: request code, enter code,
	 * verify, resend cooldown, edit-number.
	 */
	function initOtpWidget( widget, restUrl, nonce, config ) {
		config = config || {};
		var requestEndpoint = widget.getAttribute( 'data-request-endpoint' );
		var verifyEndpoint  = widget.getAttribute( 'data-verify-endpoint' );
		var purpose         = widget.getAttribute( 'data-purpose' );

		var phoneStep = widget.querySelector( '[data-step="phone"]' );
		var codeStep  = widget.querySelector( '[data-step="code"]' );

		if ( ! phoneStep || ! codeStep ) {
			return;
		}

		var phoneInput    = phoneStep.querySelector( '[name="phone"]' );
		var phoneDisplay  = codeStep.querySelector( '.smssbd-otp-phone-display' );
		var resendButton  = codeStep.querySelector( '[data-action="resend"]' );
		var countdownSpan = resendButton ? resendButton.querySelector( '.smssbd-resend-countdown' ) : null;
		var editButton    = codeStep.querySelector( '[data-action="edit-number"]' );

		var countdownTimer = null;

		function setState( name, message ) {
			var states = widget.querySelectorAll( '.smssbd-otp-state' );

			for ( var k = 0; k < states.length; k++ ) {
				states[ k ].hidden = true;
			}

			if ( ! name ) {
				return;
			}

			var target = widget.querySelector( '.smssbd-otp-state[data-state="' + name + '"]' );

			if ( ! target ) {
				return;
			}

			target.hidden = false;

			if ( undefined !== message ) {
				var textEl = target.querySelector( '.smssbd-otp-state-text' ) || target;
				textEl.textContent = message;
			}
		}

		function stopCountdown() {
			if ( countdownTimer ) {
				window.clearInterval( countdownTimer );
				countdownTimer = null;
			}

			if ( resendButton ) {
				resendButton.disabled = false;
			}

			if ( countdownSpan ) {
				countdownSpan.textContent = '';
			}
		}

		function startCountdown( seconds ) {
			stopCountdown();

			var remaining = parseInt( seconds, 10 );

			if ( ! remaining || remaining <= 0 ) {
				return;
			}

			if ( resendButton ) {
				resendButton.disabled = true;
			}

			if ( countdownSpan ) {
				countdownSpan.textContent = '(' + remaining + 's)';
			}

			countdownTimer = window.setInterval( function () {
				remaining--;

				if ( remaining <= 0 ) {
					stopCountdown();
					return;
				}

				if ( countdownSpan ) {
					countdownSpan.textContent = '(' + remaining + 's)';
				}
			}, 1000 );
		}

		function showCodeStep( phone ) {
			phoneStep.hidden = true;
			codeStep.hidden  = false;

			if ( phoneDisplay ) {
				phoneDisplay.textContent = phone;
			}
		}

		function showPhoneStep() {
			codeStep.hidden  = true;
			phoneStep.hidden = false;
			stopCountdown();
			setState( null );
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

		function genericErrorMessage() {
			return ( widget.getAttribute( 'data-generic-error' ) || 'Something went wrong. Please try again.' );
		}

		/**
		 * When an OTP send genuinely fails (SMS provider/balance/network
		 * issue — not just "code already pending"), a customer on the
		 * password-free "Log in with OTP" widget would otherwise be stuck
		 * with no way in at all. If the site also allows logging in with a
		 * phone number + password (config.phonePasswordLoginEnabled), point
		 * them at that fallback instead of leaving them at a dead end.
		 */
		function appendPasswordFallbackHint( message ) {
			if ( 'login' !== widget.getAttribute( 'data-mode' ) || ! config.phonePasswordLoginEnabled ) {
				return message;
			}

			var hint = config.i18n && config.i18n.passwordFallbackHint
				? config.i18n.passwordFallbackHint
				: 'You can also log in with your mobile number and your account password instead.';

			return message + ' ' + hint;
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

		function prefillDevOtpCode( data ) {
			if ( ! data || ! data.dev_otp_code ) {
				return;
			}

			var codeInput = codeStep.querySelector( '[name="code"]' );

			if ( codeInput ) {
				codeInput.value = data.dev_otp_code;
			}
		}

		function requestCode( phone ) {
			setState( 'loading' );

			var body = { phone: phone };

			if ( purpose ) {
				body.purpose = purpose;
			}

			postJson( requestEndpoint, body ).then( function ( result ) {
				var data = result.data || {};

				if ( data.success ) {
					showCodeStep( phone );
					setState( 'success', appendDevOtpCode( data.message, data ) );
					startCountdown( data.cooldown_seconds );
					prefillDevOtpCode( data );
				} else if ( data.cooldown_seconds ) {
					// A code is already pending for this number — let the
					// visitor enter it instead of getting stuck on an error.
					showCodeStep( phone );
					setState( 'error', data.message );
					startCountdown( data.cooldown_seconds );
				} else {
					setState( 'error', appendPasswordFallbackHint( data.message || genericErrorMessage() ) );
				}
			} ).catch( function () {
				setState( 'error', appendPasswordFallbackHint( genericErrorMessage() ) );
			} );
		}

		function verifyCode() {
			setState( 'loading' );

			var body = { phone: phoneInput ? phoneInput.value.trim() : '' };

			if ( purpose ) {
				body.purpose = purpose;
			}

			var fields = codeStep.querySelectorAll( '[name]' );

			for ( var f = 0; f < fields.length; f++ ) {
				body[ fields[ f ].name ] = fields[ f ].value;
			}

			postJson( verifyEndpoint, body ).then( function ( result ) {
				var data = result.data || {};

				if ( data.success ) {
					stopCountdown();
					setState( 'success', data.message );

					if ( data.redirect ) {
						window.location.href = data.redirect;
					} else if ( 'login' === widget.getAttribute( 'data-mode' ) || 'register' === widget.getAttribute( 'data-mode' ) ) {
						window.setTimeout( function () {
							window.location.reload();
						}, 1200 );
					}
				} else {
					setState( 'error', data.message || genericErrorMessage() );
				}
			} ).catch( function () {
				setState( 'error', genericErrorMessage() );
			} );
		}

		phoneStep.addEventListener( 'submit', function ( e ) {
			e.preventDefault();

			var phone = phoneInput ? phoneInput.value.trim() : '';

			if ( ! phone ) {
				return;
			}

			requestCode( phone );
		} );

		codeStep.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			verifyCode();
		} );

		if ( resendButton ) {
			resendButton.addEventListener( 'click', function () {
				if ( resendButton.disabled ) {
					return;
				}

				var phone = phoneInput ? phoneInput.value.trim() : '';

				if ( phone ) {
					requestCode( phone );
				}
			} );
		}

		if ( editButton ) {
			editButton.addEventListener( 'click', function () {
				showPhoneStep();
			} );
		}
	}

	/**
	 * Wire up the authenticated "send SMS" form to POST /smsbd/v1/send.
	 */
	function initSendSmsForm( form, restUrl, nonce ) {
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();

			var states = form.querySelectorAll( '.smssbd-otp-state' );

			function setState( name, message ) {
				for ( var k = 0; k < states.length; k++ ) {
					states[ k ].hidden = true;
				}

				if ( ! name ) {
					return;
				}

				var target = form.querySelector( '.smssbd-otp-state[data-state="' + name + '"]' );

				if ( ! target ) {
					return;
				}

				target.hidden = false;

				if ( undefined !== message ) {
					var textEl = target.querySelector( '.smssbd-otp-state-text' ) || target;
					textEl.textContent = message;
				}
			}

			var to      = form.querySelector( '[name="to"]' );
			var message = form.querySelector( '[name="message"]' );

			setState( 'loading' );

			window.fetch( restUrl + '/send', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( {
					to: to ? to.value.trim() : '',
					message: message ? message.value : '',
				} ),
				credentials: 'same-origin',
			} ).then( function ( response ) {
				return response.json();
			} ).then( function ( data ) {
				if ( data.success ) {
					setState( 'success', data.message );
					form.reset();
				} else {
					setState( 'error', data.message || 'Something went wrong. Please try again.' );
				}
			} ).catch( function () {
				setState( 'error', 'Something went wrong. Please try again.' );
			} );
		} );
	}
} )();
