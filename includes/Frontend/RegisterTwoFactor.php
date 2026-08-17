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
 * LoginTwoFactor.php's class docblock for the matching login-side rationale).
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

		add_action( 'woocommerce_register_form', array( $this, 'render_phone_field' ) );
		add_filter( 'woocommerce_process_registration_errors', array( $this, 'gate_registration' ), 10, 4 );
		add_filter( 'wc_get_template', array( $this, 'maybe_override_template' ), 10, 2 );
	}

	public function render_phone_field(): void {
		// register-2fa-form.php (the code-entry replacement) also fires
		// 'woocommerce_register_form' for compatibility with other plugins'
		// own fields — without this guard the phone field would render a
		// second time on that step too.
		if ( null !== $this->pending_token ) {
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

		$token = bin2hex( random_bytes( 24 ) );

		set_transient(
			self::TRANSIENT_PREFIX . $token,
			array(
				'phone'    => $normalized,
				'email'    => sanitize_email( $email ),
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

	public function maybe_override_template( string $template, string $template_name ) {
		if ( 'myaccount/form-login.php' !== $template_name || null === $this->pending_token ) {
			return $template;
		}

		$path = SMSBD_PATH . 'templates/frontend/register-2fa-form.php';

		if ( ! file_exists( $path ) ) {
			return $template;
		}

		$GLOBALS['smsbd_register_2fa_token'] = $this->pending_token;

		return $path;
	}
}
