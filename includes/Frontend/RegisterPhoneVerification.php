<?php
namespace SmsBd\Frontend;

use SmsBd\Core\PhoneNumber;
use SmsBd\OTP\OtpService;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a configurable "Mobile Number" requirement to WooCommerce's native My
 * Account registration form — off by default, or "optional"/"required" via
 * the `smsbd_register_phone_requirement` setting. Whenever a phone number IS
 * present, it must be OTP-verified before the account is created.
 *
 * Verification itself happens over AJAX, in one of two UI styles the admin
 * picks via `smsbd_register_otp_ui_style`:
 *  - "inline": a code entry field appears directly under the Mobile Number
 *    field (register-phone-verify.js), matching the same pattern Checkout
 *    OTP already uses.
 *  - "popup": a "Verify Mobile Number" button opens a small modal with the
 *    code entry (reuses the same .smssbd-otp-modal markup/CSS the "Log in
 *    with OTP" popup uses).
 * Either way, a successful verify stores a short-lived, single-use token
 * (phone → token, in a transient) and the token in a hidden field. The
 * native "Register" button then submits the form exactly once, normally —
 * no second page load, no need to hold the plaintext password in a
 * transient the way an earlier page-reload version of this feature did.
 *
 * Server-side enforcement (gate_registration()) is what actually matters
 * for security: it refuses to let WooCommerce create the account unless the
 * submitted phone number matches a token that this class's own OTP verify
 * endpoint actually issued moments earlier — hiding/removing/disabling the
 * UI client-side changes nothing, since there is no other way to produce a
 * valid token.
 */
class RegisterPhoneVerification {

	private const TOKEN_TRANSIENT_PREFIX = 'smsbd_register_phone_verified_';
	private const TOKEN_TTL              = 15 * MINUTE_IN_SECONDS;
	private const MIN_PASSWORD_LENGTH    = 8;

	private OtpService $otp;

	/**
	 * Set by maybe_fill_placeholder_email() when it actually had to invent an
	 * address (i.e. the customer genuinely left Email blank), and read back
	 * by attach_phone_meta() — both hooks run on this same instance within
	 * one request, so an instance property is enough to carry that fact
	 * across them without needing to re-derive it from $_POST, which by that
	 * point already holds the placeholder and can no longer tell "blank" and
	 * "customer literally typed the placeholder" apart.
	 */
	private bool $used_placeholder_email = false;

	public function __construct( OtpService $otp ) {
		$this->otp = $otp;
	}

	private function requirement(): string {
		$value = (string) get_option( 'smsbd_register_phone_requirement', 'off' );

		return in_array( $value, array( 'optional', 'required' ), true ) ? $value : 'off';
	}

	private function ui_style(): string {
		$value = (string) get_option( 'smsbd_register_otp_ui_style', 'inline' );

		return in_array( $value, array( 'inline', 'popup' ), true ) ? $value : 'inline';
	}

	public function register(): void {
		if ( 'off' === $this->requirement() ) {
			return;
		}

		add_action( 'woocommerce_register_form', array( $this, 'render_fields' ) );
		add_filter( 'woocommerce_process_registration_errors', array( $this, 'gate_registration' ), 20, 4 );
		add_action( 'woocommerce_created_customer', array( $this, 'attach_phone_meta' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		if ( 'required' === $this->requirement() ) {
			// Must run strictly before WC_Form_Handler::process_registration()
			// (hooked on 'wp_loaded' at priority 20) — that function reads
			// $_POST['email'] into a local variable near the very top and
			// never re-reads it afterward, so a fallback can only take effect
			// by being written into $_POST before that point. Acting on the
			// filter's own $email argument later would be too late: filters
			// only feed a new value back for their first parameter
			// ($validation_error here), never for trailing context arguments.
			add_action( 'wp_loaded', array( $this, 'maybe_fill_placeholder_email' ), 5 );
		}
	}

	/**
	 * When a mobile number is required, email becomes optional — a customer
	 * without one still needs *some* unique, is_email()-valid address for
	 * wp_insert_user(), so this derives one from their (not yet verified)
	 * phone number. Safe to do before verification/uniqueness are checked:
	 * gate_registration() independently rejects the submission afterward if
	 * the phone turns out to be missing, invalid, already registered, or
	 * unverified, so a placeholder here never lets a bad submission through.
	 */
	public function maybe_fill_placeholder_email(): void {
		if ( empty( $_POST['woocommerce-register-nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$email = isset( $_POST['email'] ) ? trim( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		if ( '' !== $email ) {
			return;
		}

		$raw = isset( $_POST['smsbd_register_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_register_phone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $raw ) {
			return;
		}

		$normalized = PhoneNumber::normalize( $raw );

		if ( null === $normalized ) {
			return;
		}

		$_POST['email']               = $normalized . '@' . $this->placeholder_email_host();
		$this->used_placeholder_email = true;
	}

	/**
	 * is_email() requires the domain to contain a dot, which a bare host
	 * (e.g. a local dev site's "localhost") does not — falling back to the
	 * RFC 2606 reserved ".invalid" TLD keeps the placeholder address
	 * is_email()-valid on any site while being honest it isn't deliverable.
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

	/**
	 * Always enqueued when this feature is on rather than gated behind an
	 * is_account_page()-style check — My Account's registration form can be
	 * embedded in more places than just its own default page (widgets,
	 * page builders), and an unused enqueued script/style is harmless.
	 */
	public function maybe_enqueue_assets(): void {
		wp_enqueue_style( 'smssbd-frontend', SMSBD_URL . 'assets/css/frontend.css', array(), SMSBD_VERSION );
		wp_enqueue_script( 'smssbd-register-phone-verify', SMSBD_URL . 'assets/js/register-phone-verify.js', array(), SMSBD_VERSION, true );

		$otp_length = (int) get_option( 'smsbd_otp_length', 6 );

		wp_localize_script(
			'smssbd-register-phone-verify',
			'smsbdRegisterPhoneVerify',
			array(
				'restUrl'  => esc_url_raw( rest_url( 'smsbd/v1' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'uiStyle'  => $this->ui_style(),
				'required' => 'required' === $this->requirement(),
				'codeLength' => in_array( $otp_length, array( 4, 5, 6 ), true ) ? $otp_length : 6,
				'i18n'     => array(
					'sending'       => __( 'Sending code…', 'smsbd' ),
					'verified'      => __( 'Mobile number verified.', 'smsbd' ),
					'genericError'  => __( 'Something went wrong. Please try again.', 'smsbd' ),
					'phoneRequired' => __( 'Please enter and verify your mobile number.', 'smsbd' ),
					'verifyFirst'   => __( 'Please verify your mobile number before submitting.', 'smsbd' ),
					'optional'      => __( 'optional', 'smsbd' ),
				),
			)
		);
	}

	public function register_routes(): void {
		register_rest_route(
			'smsbd/v1',
			'/register-phone/request',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_request_otp' ),
				'permission_callback' => '__return_true',
				'args'                => array( 'phone' => array( 'required' => true ) ),
			)
		);

		register_rest_route(
			'smsbd/v1',
			'/register-phone/verify',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_verify_otp' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'phone' => array( 'required' => true ),
					'code'  => array( 'required' => true ),
				),
			)
		);
	}

	public function handle_request_otp( WP_REST_Request $request ) {
		if ( 'off' === $this->requirement() ) {
			return rest_ensure_response( array( 'success' => false, 'message' => __( 'This feature is not currently available.', 'smsbd' ) ) );
		}

		$raw        = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		$normalized = PhoneNumber::normalize( $raw );

		if ( null === $normalized ) {
			return rest_ensure_response( array( 'success' => false, 'message' => __( 'Please enter a valid mobile number.', 'smsbd' ) ) );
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
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => __( 'An account with this mobile number already exists. Please log in instead.', 'smsbd' ),
				)
			);
		}

		return rest_ensure_response( $this->otp->request( $normalized, 'register' ) );
	}

	public function handle_verify_otp( WP_REST_Request $request ) {
		$raw  = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		$code = sanitize_text_field( (string) $request->get_param( 'code' ) );

		$result = $this->otp->verify( $raw, $code, 'register' );

		if ( empty( $result['success'] ) ) {
			return rest_ensure_response( $result );
		}

		$normalized = $result['phone'] ?? PhoneNumber::normalize( $raw );

		if ( null === $normalized ) {
			return rest_ensure_response( array( 'success' => false, 'message' => __( 'Invalid or expired code.', 'smsbd' ) ) );
		}

		$token = bin2hex( random_bytes( 24 ) );

		set_transient( self::TOKEN_TRANSIENT_PREFIX . $token, $normalized, self::TOKEN_TTL );

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Mobile number verified.', 'smsbd' ),
				'token'   => $token,
			)
		);
	}

	private function verified_phone_for_token( string $token ): ?string {
		if ( '' === $token ) {
			return null;
		}

		$phone = get_transient( self::TOKEN_TRANSIENT_PREFIX . $token );

		return $phone ? (string) $phone : null;
	}

	public function render_fields(): void {
		$required = 'required' === $this->requirement();
		$popup    = 'popup' === $this->ui_style();
		?>
		<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
			<label for="smsbd_register_phone">
				<?php esc_html_e( 'Mobile Number', 'smsbd' ); ?>
				<?php if ( $required ) : ?>
					&nbsp;<span class="required" aria-hidden="true">*</span>
				<?php else : ?>
					&nbsp;<span class="smssbd-optional-label">(<?php esc_html_e( 'optional', 'smsbd' ); ?>)</span>
				<?php endif; ?>
			</label>
			<input
				type="tel"
				class="woocommerce-Input woocommerce-Input--text input-text"
				name="smsbd_register_phone"
				id="smsbd_register_phone"
				autocomplete="tel"
				placeholder="01XXXXXXXXX"
				<?php echo $required ? 'required' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			/>
			<span class="smssbd-register-phone-status" aria-live="polite"></span>
			<?php if ( $popup ) : ?>
				<button type="button" id="smsbd_register_phone_verify_trigger" class="button" hidden><?php esc_html_e( 'Verify Mobile Number', 'smsbd' ); ?></button>
			<?php endif; ?>
		</p>
		<input type="hidden" name="smsbd_register_phone_token" id="smsbd_register_phone_token" value="" />

		<?php if ( $popup ) : ?>
			<div id="smsbd-register-phone-modal" class="smssbd-otp-modal" hidden>
				<div class="smssbd-otp-modal-backdrop" data-smssbd-modal-close></div>
				<div class="smssbd-otp-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="smsbd-register-phone-modal-title">
					<button type="button" class="smssbd-otp-modal-close" data-smssbd-modal-close aria-label="<?php esc_attr_e( 'Close', 'smsbd' ); ?>">&times;</button>
					<h2 id="smsbd-register-phone-modal-title"><?php esc_html_e( 'Verify Mobile Number', 'smsbd' ); ?></h2>
					<p class="smssbd-register-phone-modal-message"></p>
					<p class="smssbd-field">
						<label for="smsbd_register_phone_code_popup"><?php esc_html_e( 'Verification Code', 'smsbd' ); ?></label>
						<input type="text" inputmode="numeric" pattern="[0-9]*" class="smssbd-input" id="smsbd_register_phone_code_popup" autocomplete="one-time-code" />
					</p>
					<button type="button" class="button button-primary" data-action="verify"><?php esc_html_e( 'Verify', 'smsbd' ); ?></button>
					<button type="button" class="button-link" data-action="resend"><?php esc_html_e( 'Resend Code', 'smsbd' ); ?></button>
				</div>
			</div>
		<?php else : ?>
			<div class="smssbd-inline-otp-box" id="smsbd_register_phone_code_row" hidden>
				<p class="smssbd-inline-otp-title"><?php esc_html_e( 'Enter Verification Code', 'smsbd' ); ?></p>
				<p class="smssbd-inline-otp-hint"><?php esc_html_e( 'We sent a code to the mobile number above.', 'smsbd' ); ?></p>
				<div class="smssbd-inline-otp-row">
					<label for="smsbd_register_phone_code_inline" class="screen-reader-text"><?php esc_html_e( 'Verification Code', 'smsbd' ); ?></label>
					<input
						type="text"
						inputmode="numeric"
						pattern="[0-9]*"
						maxlength="6"
						class="woocommerce-Input woocommerce-Input--text input-text smssbd-inline-otp-input"
						id="smsbd_register_phone_code_inline"
						autocomplete="one-time-code"
						placeholder="&bull;&bull;&bull;&bull;&bull;&bull;"
					/>
					<button type="button" class="button-link" data-action="resend">
						<?php esc_html_e( 'Resend Code', 'smsbd' ); ?>
						<span class="smssbd-resend-countdown"></span>
					</button>
				</div>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param WP_Error $validation_error
	 */
	public function gate_registration( $validation_error, string $username, string $password, string $email ) {
		// Some other validation already failed (e.g. email already
		// registered) — surface that as-is rather than also demanding phone
		// verification for a signup that can't complete anyway.
		if ( $validation_error->get_error_code() ) {
			return $validation_error;
		}

		// WooCommerce's own register-form template only shows a Password
		// field, marks it required, at all when the site is configured to
		// let customers choose one (as opposed to auto-generating and
		// emailing one) — and even then, that "required" is purely an HTML
		// attribute the browser enforces, not something the server itself
		// checks. wc_create_new_customer() will happily invent a random
		// password for an empty one, silently defeating the site's own
		// choice to let customers set their own if that attribute is ever
		// bypassed (a raw POST, a theme that omits it, JS disabled). This
		// closes that gap the same way phone verification is enforced below:
		// server-side, regardless of what the client sent or omitted.
		if ( 'no' === get_option( 'woocommerce_registration_generate_password', 'yes' ) ) {
			if ( '' === $password ) {
				$validation_error->add( 'smsbd_password_required', __( 'Please enter a password.', 'smsbd' ) );
			} elseif ( strlen( $password ) < self::MIN_PASSWORD_LENGTH ) {
				$validation_error->add(
					'smsbd_password_too_short',
					sprintf(
						/* translators: %d: minimum password length */
						__( 'Password must be at least %d characters.', 'smsbd' ),
						self::MIN_PASSWORD_LENGTH
					)
				);
			}
		}

		$raw = isset( $_POST['smsbd_register_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_register_phone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $raw ) {
			if ( 'required' === $this->requirement() ) {
				$validation_error->add( 'smsbd_phone_required', __( 'Please enter and verify your mobile number.', 'smsbd' ) );
			}

			// Optional and left blank — nothing to verify, registration
			// proceeds exactly as WooCommerce would without this feature.
			return $validation_error;
		}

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

		// The only way this can ever match is a token this same class's own
		// /register-phone/verify endpoint issued for this exact number
		// moments earlier — no client-side manipulation (removing
		// `required`, deleting the hidden field, replaying an old request)
		// can produce a valid one, since the transient it reads from is
		// never exposed to the browser.
		$token          = isset( $_POST['smsbd_register_phone_token'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_register_phone_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$verified_phone = $this->verified_phone_for_token( $token );

		if ( null === $verified_phone || $verified_phone !== $normalized ) {
			$validation_error->add( 'smsbd_phone_not_verified', __( 'Please verify your mobile number before submitting.', 'smsbd' ) );

			return $validation_error;
		}

		return $validation_error;
	}

	/**
	 * Fires immediately after wc_create_new_customer() succeeds, within the
	 * same request that received the registration POST — $_POST is still
	 * the same submission gate_registration() already validated, so this
	 * only needs to re-derive the same token/phone pair and attach it,
	 * rather than re-doing any of the validation itself.
	 */
	public function attach_phone_meta( int $customer_id ): void {
		$raw = isset( $_POST['smsbd_register_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_register_phone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $raw ) {
			return;
		}

		$normalized = PhoneNumber::normalize( $raw );
		$token      = isset( $_POST['smsbd_register_phone_token'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_register_phone_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$verified   = $this->verified_phone_for_token( $token );

		if ( null === $normalized || $verified !== $normalized ) {
			return;
		}

		update_user_meta( $customer_id, 'smsbd_phone', $normalized );
		update_user_meta( $customer_id, 'smsbd_phone_verified', true );

		// The placeholder address only ever existed to satisfy
		// wc_create_new_customer()'s own is_email() requirement and to give
		// wc_create_new_customer_username() something to derive a username
		// from — a customer who genuinely left Email blank should see it
		// stay blank, not end up with a fake @…invalid address on their
		// account. user_email has no unique index at the database level (WP
		// only enforces uniqueness at the application layer via
		// email_exists(), which this never calls for an empty value), so
		// clearing it back to '' here is safe even across many phone-only
		// accounts.
		if ( $this->used_placeholder_email ) {
			wp_update_user(
				array(
					'ID'         => $customer_id,
					'user_email' => '',
				)
			);
		}

		if ( class_exists( 'WooCommerce' ) ) {
			update_user_meta( $customer_id, 'billing_phone', $normalized );
		}

		delete_transient( self::TOKEN_TRANSIENT_PREFIX . $token );
	}
}
