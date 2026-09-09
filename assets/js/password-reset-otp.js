/**
 * sms.bd SMS Integration — "Reset Password with OTP" modal on WooCommerce's
 * native Lost Password form (PasswordResetOtp). Plain vanilla JS, no build
 * step.
 *
 * The modal's own open/close/backdrop/Escape wiring, and moving it to be a
 * direct child of <body> (so a theme's own transformed ancestor can't break
 * its centering), are both handled generically by frontend.js's
 * initOtpModals() — this file only owns the three-step request/verify/set-
 * password business logic inside it.
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var config = window.smsbdPasswordResetOtp;

		if ( ! config ) {
			return;
		}

		var modal = document.getElementById( 'smssbd-password-reset-otp-modal' );

		if ( ! modal ) {
			return;
		}

		var restUrl = ( config.restUrl || '' ).replace( /\/$/, '' );
		var nonce   = config.nonce || '';
		var i18n    = config.i18n || {};
		// wp_localize_script() casts every scalar to a string, so
		// config.codeLength arrives as e.g. "6", not the number 6.
		var codeLength = parseInt( config.codeLength, 10 ) || 6;

		var phoneStep    = modal.querySelector( '[data-step="phone"]' );
		var codeStep     = modal.querySelector( '[data-step="code"]' );
		var passwordStep = modal.querySelector( '[data-step="password"]' );

		if ( ! phoneStep || ! codeStep || ! passwordStep ) {
			return;
		}

		var phoneInput    = phoneStep.querySelector( '[name="phone"]' );
		var codeInput     = codeStep.querySelector( '[name="code"]' );
		var passwordInput = passwordStep.querySelector( '[name="password"]' );
		var phoneDisplay  = codeStep.querySelector( '.smssbd-otp-phone-display' );
		var resendButton  = codeStep.querySelector( '[data-action="resend"]' );
		var editButton    = codeStep.querySelector( '[data-action="edit-number"]' );
		var countdownSpan = resendButton ? resendButton.querySelector( '.smssbd-resend-countdown' ) : null;

		codeInput.setAttribute( 'maxlength', String( codeLength ) );

		var verifiedPhone = null;
		var resetToken    = null;
		var countdownTimer = null;

		function setState( name, message ) {
			modal.querySelectorAll( '.smssbd-otp-state' ).forEach( function ( el ) {
				el.hidden = true;
			} );

			if ( ! name ) {
				return;
			}

			var target = modal.querySelector( '.smssbd-otp-state[data-state="' + name + '"]' );

			if ( ! target ) {
				return;
			}

			target.hidden = false;

			if ( undefined !== message ) {
				var textEl = target.querySelector( '.smssbd-otp-state-text' ) || target;
				textEl.textContent = message;
			}
		}

		function showStep( step ) {
			[ phoneStep, codeStep, passwordStep ].forEach( function ( form ) {
				form.hidden = form !== step;
			} );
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

			function render() {
				if ( countdownSpan ) {
					countdownSpan.textContent = ' (' + remaining + 's)';
				}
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

		function genericError() {
			return i18n.genericError || 'Something went wrong. Please try again.';
		}

		/**
		 * Developer Mode (Settings → OTP): the REST response carries the
		 * plaintext code directly instead of it going out by SMS. Never
		 * present unless an admin has explicitly turned that setting on.
		 */
		function appendDevOtpCode( message, data ) {
			if ( ! data || ! data.dev_otp_code ) {
				return message;
			}

			return message + ' [DEV] Code: ' + data.dev_otp_code;
		}

		function requestCode( phone ) {
			setState( 'loading' );

			postJson( 'password-reset/request', { phone: phone } ).then( function ( result ) {
				var data = result.data || {};

				if ( data.success || data.cooldown_seconds ) {
					if ( phoneDisplay ) {
						phoneDisplay.textContent = phone;
					}

					showStep( codeStep );
					codeInput.value = data.dev_otp_code || '';

					if ( data.dev_otp_code ) {
						codeInput.focus();
					}

					setState( 'success', appendDevOtpCode( data.message || '', data ) );
					startCountdown( data.cooldown_seconds );
				} else {
					setState( 'error', data.message || genericError() );
				}
			} ).catch( function () {
				setState( 'error', genericError() );
			} );
		}

		function verifyCode( phone, code ) {
			setState( 'loading' );

			postJson( 'password-reset/verify', { phone: phone, code: code } ).then( function ( result ) {
				var data = result.data || {};

				if ( data.success && data.token ) {
					verifiedPhone = phone;
					resetToken    = data.token;
					stopCountdown();
					showStep( passwordStep );
					setState( 'success', i18n.verified || 'Mobile number verified. Choose a new password below.' );
					passwordInput.focus();
				} else {
					setState( 'error', data.message || genericError() );
				}
			} ).catch( function () {
				setState( 'error', genericError() );
			} );
		}

		function setPassword( password ) {
			if ( password.length < ( parseInt( config.minPasswordLength, 10 ) || 8 ) ) {
				setState(
					'error',
					i18n.passwordTooShort || 'Password must be at least ' + ( config.minPasswordLength || 8 ) + ' characters.'
				);
				return;
			}

			setState( 'loading' );

			postJson( 'password-reset/set', { phone: verifiedPhone, token: resetToken, password: password } ).then( function ( result ) {
				var data = result.data || {};

				if ( data.success ) {
					setState( 'success', data.message || 'Your password has been reset.' );

					if ( data.redirect ) {
						window.setTimeout( function () {
							window.location.href = data.redirect;
						}, 1200 );
					}
				} else {
					setState( 'error', data.message || genericError() );
				}
			} ).catch( function () {
				setState( 'error', genericError() );
			} );
		}

		phoneStep.addEventListener( 'submit', function ( e ) {
			e.preventDefault();

			var phone = phoneInput.value.trim();

			if ( phone ) {
				requestCode( phone );
			}
		} );

		codeStep.addEventListener( 'submit', function ( e ) {
			e.preventDefault();

			var code = codeInput.value.trim();

			if ( code ) {
				verifyCode( phoneInput.value.trim(), code );
			}
		} );

		passwordStep.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			setPassword( passwordInput.value );
		} );

		if ( resendButton ) {
			resendButton.addEventListener( 'click', function () {
				if ( ! resendButton.disabled ) {
					requestCode( phoneInput.value.trim() );
				}
			} );
		}

		if ( editButton ) {
			editButton.addEventListener( 'click', function () {
				stopCountdown();
				showStep( phoneStep );
				setState( null );
			} );
		}
	} );
} )();
