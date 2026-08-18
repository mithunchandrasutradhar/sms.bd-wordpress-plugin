<?php
namespace SmsBd\Frontend;

use SmsBd\Core\PhoneNumber;
use SmsBd\OTP\OtpService;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a required, OTP-verified Mobile Number field to WooCommerce's native
 * My Account registration form (§27, extended per explicit request — see
 * LoginTwoFactor.php's class docblock for the matching login-side rationale,
 * including why the UI is injected via 'woocommerce_register_form_start' /
 * 'woocommerce_register_form' rather than a wc_get_template() override: a
 * theme's completely custom registration form still has to fire these
 * hooks and use the same `email`/`password`/`register` field names for
 * WooCommerce's own registration processing to work on it at all, so
 * targeting fields by name rather than assuming any particular surrounding
 * markup works on the stock template and a from-scratch custom one alike).
 * [smsbd_register] still exists as a standalone alternative; this is additive.
 *
 * The account is never created on the first submission — `wc_create_new_customer()`
 * only runs once the phone is verified, using the fields stashed server-side
 * from that first submission (see start_verification()), the same
 * hold-open-via-transient pattern LoginTwoFactor uses and for the same
 * reason: the plaintext password should round-trip through the browser
 * exactly once, not be re-embedded in a hidden field for the second step.
 */
class RegisterTwoFactor {

	private const TRANSIENT_PREFIX = 'smsbd_register_2fa_';
	private const TRANSIENT_TTL    = 15 * MINUTE_IN_SECONDS;

	private OtpService $otp;

	/**
	 * Set when the code-entry step should render instead of the normal
	 * registration form — see LoginTwoFactor::$pending for why this is a
	 * property rather than a return value.
	 *
	 * @var string|null
	 */
	private ?string $pending_token = null;

	public function __construct( OtpService $otp ) {
		$this->otp = $otp;
	}

	public function register(): void {
		if ( '1' !== get_option( 'smsbd_otp_register_enabled', '0' ) ) {
			return;
		}

		add_action( 'woocommerce_register_form_start', array( $this, 'render_form_start' ) );
		add_action( 'woocommerce_register_form', array( $this, 'render_fields' ) );
		add_filter( 'woocommerce_process_registration_errors', array( $this, 'gate_registration' ), 10, 4 );
	}

	/**
	 * Fires at the very top of the registration form, stock template or
	 * custom — once the phone is verified and only the code remains, hides
	 * the now-premature email/password fields (found by their
	 * functionally-required `name` attribute) and explains what's
	 * happening. A no-op on a normal (non-mid-flow) registration form load.
	 */
	public function render_form_start(): void {
		$this->render_optional_email_script();

		if ( null === $this->pending_token ) {
			return;
		}
		?>
		<p class="smssbd-2fa-message"><?php esc_html_e( 'Enter the verification code we sent to your mobile number to complete registration.', 'smsbd' ); ?></p>
		<script>
		( function () {
			function smsbdHideFields() {
				[ 'email', 'password' ].forEach( function ( name ) {
					var field = document.querySelector( 'input[name="' + name + '"]' );

					if ( ! field ) {
						return;
					}

					var wrapper = field.closest( 'p, div.form-row, div' ) || field;

					wrapper.style.display = 'none';
				} );

				var submitBtn = document.querySelector( '[name="register"]' );

				if ( submitBtn ) {
					submitBtn.textContent = <?php echo wp_json_encode( __( 'Verify', 'smsbd' ) ); ?>;
					submitBtn.value = <?php echo wp_json_encode( __( 'Verify', 'smsbd' ) ); ?>;
				}
			}

			// Same reasoning as LoginTwoFactor::render_form_start() — this
			// script tag sits above the fields it targets in the HTML
			// source, so it must wait for the rest of the form to exist.
			if ( 'loading' === document.readyState ) {
				document.addEventListener( 'DOMContentLoaded', smsbdHideFields );
			} else {
				smsbdHideFields();
			}
		} )();
		</script>
		<?php
	}

	/**
	 * Once phone-based verification is the account's real identifier, forcing
	 * the stock email field to stay required is unnecessary friction — but
	 * WordPress core still requires every user row to have *some* email
	 * address, so it can't be dropped outright (see the fallback generated
	 * in start_verification()). This only relaxes what the browser enforces;
	 * targets the field by its functionally-required `name` attribute, same
	 * as every other script in this class.
	 */
	private function render_optional_email_script(): void {
		?>
		<script>
		( function () {
			function smsbdMakeEmailOptional() {
				var field = document.querySelector( 'input[name="email"]' );

				if ( ! field ) {
					return;
				}

				field.removeAttribute( 'required' );
				field.setAttribute( 'aria-required', 'false' );

				var wrapper = field.closest( 'p, div.form-row, div' ) || field.parentElement;
				var label   = wrapper ? wrapper.querySelector( 'label' ) : null;

				if ( label ) {
					[ '.required', '.screen-reader-text' ].forEach( function ( selector ) {
						var mark = label.querySelector( selector );

						if ( mark ) {
							mark.remove();
						}
					} );

					label.appendChild( document.createTextNode( ' (' + <?php echo wp_json_encode( __( 'optional', 'smsbd' ) ); ?> + ')' ) );
				}
			}

			if ( 'loading' === document.readyState ) {
				document.addEventListener( 'DOMContentLoaded', smsbdMakeEmailOptional );
			} else {
				smsbdMakeEmailOptional();
			}
		} )();
		</script>
		<?php
	}

	/**
	 * Fires between the password field and the submit button on any
	 * compliant registration form. Step 1 (normal registration): renders
	 * the required Mobile Number field. Step 2 (code pending): renders the
	 * hidden token and the code field instead.
	 */
	public function render_fields(): void {
		if ( null !== $this->pending_token ) {
			?>
			<input type="hidden" name="smsbd_2fa_token" value="<?php echo esc_attr( $this->pending_token ); ?>" />
			<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
				<label for="smsbd_2fa_code"><?php esc_html_e( 'Verification Code', 'smsbd' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input
					type="text"
					inputmode="numeric"
					pattern="[0-9]*"
					maxlength="6"
					autocomplete="one-time-code"
					class="woocommerce-Input woocommerce-Input--text input-text"
					name="smsbd_2fa_code"
					id="smsbd_2fa_code"
					required
				/>
			</p>
			<?php
			return;
		}
		?>
		<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
			<label for="smsbd_phone"><?php esc_html_e( 'Mobile Number', 'smsbd' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
			<input
				type="tel"
				class="woocommerce-Input woocommerce-Input--text input-text"
				name="smsbd_phone"
				id="smsbd_phone"
				autocomplete="tel"
				placeholder="01XXXXXXXXX"
				required
			/>
		</p>
		<?php
	}

	/**
	 * @param \WP_Error $validation_error
	 */
	public function gate_registration( $validation_error, string $username, string $password, string $email ) {
		if ( ! empty( $_POST['smsbd_2fa_token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $this->verify_and_create( $validation_error, sanitize_text_field( wp_unslash( $_POST['smsbd_2fa_token'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		// A fresh registration submission is only worth gating if it would
		// otherwise succeed — if some other validation already rejected it
		// (e.g. email already registered), let that error surface as-is
		// rather than sending an OTP for a signup that can't complete anyway.
		if ( $validation_error->get_error_code() ) {
			return $validation_error;
		}

		return $this->start_verification( $validation_error, $username, $password, $email );
	}

	private function start_verification( WP_Error $validation_error, string $username, string $password, string $email ) {
		$raw        = isset( $_POST['smsbd_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_phone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$normalized = PhoneNumber::normalize( $raw );

		if ( null === $normalized ) {
			$validation_error->add( 'smsbd_invalid_phone', __( 'Please enter a valid mobile number.', 'smsbd' ) );

			return $validation_error;
		}

		$existing = get_users(
			array(
				'meta_key'   => 'smsbd_phone',
				'meta_value' => $normalized,
				'number'     => 1,
				'fields'     => 'ID',
			)
		);

		if ( ! empty( $existing ) ) {
			$validation_error->add( 'smsbd_phone_exists', __( 'An account with this mobile number already exists. Please log in instead.', 'smsbd' ) );

			return $validation_error;
		}

		$send_result = $this->otp->request( $normalized, 'register' );

		if ( empty( $send_result['success'] ) && empty( $send_result['cooldown_seconds'] ) ) {
			$validation_error->add( 'smsbd_otp_send_failed', $send_result['message'] ?? __( 'We could not send the verification code. Please try again.', 'smsbd' ) );

			return $validation_error;
		}

		// Email is optional once the phone is the verified identifier, but
		// wc_create_new_customer() still hard-rejects an empty/invalid one —
		// fall back to a phone-derived placeholder, same pattern RegisterOtp
		// (the [smsbd_register] shortcode flow) already uses for this.
		$email = sanitize_email( $email );

		if ( '' === $email || ! is_email( $email ) ) {
			$email = $normalized . '@' . $this->placeholder_email_host();
		}

		$token = bin2hex( random_bytes( 24 ) );

		set_transient(
			self::TRANSIENT_PREFIX . $token,
			array(
				'phone'    => $normalized,
				'email'    => $email,
				'username' => wc_clean( $username ),
				'password' => $password,
			),
			self::TRANSIENT_TTL
		);

		$this->pending_token = $token;

		$validation_error->add(
			'smsbd_2fa_code_required',
			__( 'We sent a verification code to your mobile number. Please enter it below to complete registration.', 'smsbd' )
		);

		return $validation_error;
	}

	/**
	 * A domain for the phone-based placeholder email. is_email() requires
	 * the domain to contain a dot, which a bare host (e.g. a local dev
	 * site's "localhost") does not — falling back to the RFC 2606 reserved
	 * ".invalid" TLD keeps the address is_email()-valid on any site while
	 * still being honest that it isn't meant to receive mail.
	 */
	private function placeholder_email_host(): string {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			return 'placeholder.invalid';
		}

		if ( false === strpos( $host, '.' ) ) {
			return $host . '.invalid';
		}

		return $host;
	}

	private function verify_and_create( WP_Error $validation_error, string $token ) {
		$data = get_transient( self::TRANSIENT_PREFIX . $token );

		if ( ! is_array( $data ) ) {
			$validation_error->add( 'smsbd_2fa_expired', __( 'Your verification session expired. Please start registration again.', 'smsbd' ) );

			return $validation_error;
		}

		$code   = isset( $_POST['smsbd_2fa_code'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_2fa_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$result = $this->otp->verify( $data['phone'], $code, 'register' );

		if ( empty( $result['success'] ) ) {
			$this->pending_token = $token;

			$validation_error->add( 'smsbd_2fa_invalid_code', $result['message'] ?? __( 'Invalid or expired code.', 'smsbd' ) );

			return $validation_error;
		}

		$new_customer = wc_create_new_customer( $data['email'], $data['username'], $data['password'] );

		delete_transient( self::TRANSIENT_PREFIX . $token );

		if ( is_wp_error( $new_customer ) ) {
			$validation_error->add( $new_customer->get_error_code(), $new_customer->get_error_message() );

			return $validation_error;
		}

		update_user_meta( $new_customer, 'smsbd_phone', $data['phone'] );
		update_user_meta( $new_customer, 'smsbd_phone_verified', true );

		if ( class_exists( 'WooCommerce' ) ) {
			update_user_meta( $new_customer, 'billing_phone', $data['phone'] );
		}

		wc_set_customer_auth_cookie( $new_customer );

		$redirect = wc_get_page_permalink( 'myaccount' );

		wp_safe_redirect( apply_filters( 'woocommerce_registration_redirect', $redirect ) );
		exit;
	}
}
