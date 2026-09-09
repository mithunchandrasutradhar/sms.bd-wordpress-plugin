<?php
namespace SmsBd\Frontend;

use SmsBd\Core\PhoneNumber;
use SmsBd\OTP\OtpService;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a "Reset Password with OTP" option to WooCommerce's native Lost
 * Password form — off by default via `smsbd_otp_password_reset_enabled`.
 * Purely additive: the native email-link reset flow (form-lost-password.php,
 * WC_Form_Handler::process_lost_password()) is entirely untouched — this is
 * a second, independent path for a customer whose account has a verified
 * mobile number on file.
 *
 * Rendered via `woocommerce_after_lost_password_form`, which fires only once
 * the native `<form>` has already closed — sidesteps the invalid-nested-form
 * problem hit elsewhere in this plugin, since our own widget renders its own
 * `<form>` elements.
 *
 * Flow: request code -> verify code (issues a short-lived, single-use
 * token bound to that phone number) -> set new password (consumes the
 * token). The token is what actually authorizes the final step — knowing a
 * phone number alone can never reset a password without a fresh, real OTP
 * verification moments earlier.
 */
class PasswordResetOtp {

	private const TOKEN_TRANSIENT_PREFIX = 'smsbd_password_reset_verified_';
	private const TOKEN_TTL              = 15 * MINUTE_IN_SECONDS;
	private const MIN_PASSWORD_LENGTH    = 8;

	private OtpService $otp;

	public function __construct( OtpService $otp ) {
		$this->otp = $otp;
	}

	public function register(): void {
		if ( '1' !== get_option( 'smsbd_otp_password_reset_enabled', '0' ) ) {
			return;
		}

		add_action( 'woocommerce_after_lost_password_form', array( $this, 'render_trigger_and_modal' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function maybe_enqueue_assets(): void {
		wp_enqueue_style( 'smssbd-frontend', SMSBD_URL . 'assets/css/frontend.css', array(), SMSBD_VERSION );

		// This modal opens/closes via the generic [data-smssbd-modal-open]
		// system in frontend.js (also what moves any .smssbd-otp-modal to be
		// a direct child of <body>, so a theme's own transformed ancestor
		// can't break its centering) — that script isn't otherwise
		// guaranteed to load on the Lost Password view, since it's a
		// different WooCommerce My Account screen than Login/Register.
		wp_enqueue_script( 'smssbd-frontend', SMSBD_URL . 'assets/js/frontend.js', array(), SMSBD_VERSION, true );
		wp_enqueue_script( 'smssbd-password-reset-otp', SMSBD_URL . 'assets/js/password-reset-otp.js', array( 'smssbd-frontend' ), SMSBD_VERSION, true );

		$otp_length = (int) get_option( 'smsbd_otp_length', 6 );

		wp_localize_script(
			'smssbd-password-reset-otp',
			'smsbdPasswordResetOtp',
			array(
				'restUrl'           => esc_url_raw( rest_url( 'smsbd/v1' ) ),
				'nonce'             => wp_create_nonce( 'wp_rest' ),
				'codeLength'        => in_array( $otp_length, array( 4, 5, 6 ), true ) ? $otp_length : 6,
				'minPasswordLength' => self::MIN_PASSWORD_LENGTH,
				'i18n'              => array(
					'sending'      => __( 'Sending code…', 'smsbd' ),
					'verified'     => __( 'Mobile number verified. Choose a new password below.', 'smsbd' ),
					'genericError' => __( 'Something went wrong. Please try again.', 'smsbd' ),
					'passwordTooShort' => sprintf(
						/* translators: %d: minimum password length */
						__( 'Password must be at least %d characters.', 'smsbd' ),
						self::MIN_PASSWORD_LENGTH
					),
				),
			)
		);
	}

	public function render_trigger_and_modal(): void {
		// Already logged in — a lost-password link/redirect wouldn't
		// normally reach here for a logged-in visitor, but skip cleanly if
		// something (a theme, a direct link) does route them here anyway.
		if ( is_user_logged_in() ) {
			return;
		}
		?>
		<p class="smssbd-otp-modal-trigger-row">
			<button type="button" class="woocommerce-button button smssbd-otp-modal-trigger" data-smssbd-modal-open="smssbd-password-reset-otp-modal">
				<?php esc_html_e( 'Reset Password with OTP', 'smsbd' ); ?>
			</button>
		</p>

		<div id="smssbd-password-reset-otp-modal" class="smssbd-otp-modal" hidden>
			<div class="smssbd-otp-modal-backdrop" data-smssbd-modal-close></div>
			<div class="smssbd-otp-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="smssbd-password-reset-otp-modal-title">
				<button type="button" class="smssbd-otp-modal-close" data-smssbd-modal-close aria-label="<?php esc_attr_e( 'Close', 'smsbd' ); ?>">&times;</button>
				<h2 id="smssbd-password-reset-otp-modal-title"><?php esc_html_e( 'Reset Password with OTP', 'smsbd' ); ?></h2>
				<p class="smssbd-otp-modal-subtitle"><?php esc_html_e( "Enter your mobile number and we'll text you a code to reset your password.", 'smsbd' ); ?></p>

				<form class="smssbd-otp-form" data-step="phone">
					<div class="smssbd-field">
						<label for="smssbd-password-reset-phone"><?php esc_html_e( 'Mobile Number', 'smsbd' ); ?></label>
						<input type="tel" id="smssbd-password-reset-phone" name="phone" class="smssbd-input" autocomplete="tel" placeholder="01XXXXXXXXX" required>
					</div>
					<button type="submit" class="smssbd-button smssbd-button-primary"><?php esc_html_e( 'Send Code', 'smsbd' ); ?></button>
				</form>

				<form class="smssbd-otp-form" data-step="code" hidden>
					<p class="smssbd-otp-phone-display"></p>
					<div class="smssbd-field">
						<label for="smssbd-password-reset-code"><?php esc_html_e( 'Verification Code', 'smsbd' ); ?></label>
						<input type="text" inputmode="numeric" pattern="[0-9]*" id="smssbd-password-reset-code" name="code" class="smssbd-input smssbd-otp-code-input" autocomplete="one-time-code" required>
					</div>
					<button type="submit" class="smssbd-button smssbd-button-primary" data-action="verify"><?php esc_html_e( 'Verify', 'smsbd' ); ?></button>
					<div class="smssbd-otp-actions">
						<button type="button" class="smssbd-button smssbd-button-link" data-action="edit-number"><?php esc_html_e( 'Edit number', 'smsbd' ); ?></button>
						<button type="button" class="smssbd-button smssbd-button-link" data-action="resend" disabled>
							<?php esc_html_e( 'Resend code', 'smsbd' ); ?>
							<span class="smssbd-resend-countdown"></span>
						</button>
					</div>
				</form>

				<form class="smssbd-otp-form" data-step="password" hidden>
					<div class="smssbd-field">
						<label for="smssbd-password-reset-new-password"><?php esc_html_e( 'New Password', 'smsbd' ); ?></label>
						<input type="password" id="smssbd-password-reset-new-password" name="password" class="smssbd-input" autocomplete="new-password" required>
					</div>
					<button type="submit" class="smssbd-button smssbd-button-primary"><?php esc_html_e( 'Set New Password', 'smsbd' ); ?></button>
				</form>

				<div class="smssbd-otp-state" data-state="loading" hidden>
					<span class="smssbd-spinner" aria-hidden="true"></span>
					<span class="smssbd-otp-state-text"><?php esc_html_e( 'Please wait…', 'smsbd' ); ?></span>
				</div>
				<div class="smssbd-otp-state" data-state="error" role="alert" hidden></div>
				<div class="smssbd-otp-state" data-state="success" role="status" hidden></div>
			</div>
		</div>
		<?php
	}

	public function register_routes(): void {
		register_rest_route(
			'smsbd/v1',
			'/password-reset/request',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_request_otp' ),
				'permission_callback' => '__return_true',
				'args'                => array( 'phone' => array( 'required' => true ) ),
			)
		);

		register_rest_route(
			'smsbd/v1',
			'/password-reset/verify',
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

		register_rest_route(
			'smsbd/v1',
			'/password-reset/set',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_set_password' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'phone'    => array( 'required' => true ),
					'token'    => array( 'required' => true ),
					'password' => array( 'required' => true ),
				),
			)
		);
	}

	/**
	 * @return \WP_User|null
	 */
	private function find_user_by_phone( string $normalized ) {
		$matches = get_users(
			array(
				'meta_key'   => 'smsbd_phone',
				'meta_value' => $normalized,
				'number'     => 1,
			)
		);

		return $matches[0] ?? null;
	}

	public function handle_request_otp( WP_REST_Request $request ) {
		$raw        = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		$normalized = PhoneNumber::normalize( $raw );

		if ( null === $normalized ) {
			return rest_ensure_response( array( 'success' => false, 'message' => __( 'Please enter a valid mobile number.', 'smsbd' ) ) );
		}

		// Looked up only to attach the OTP record to a user id — the
		// response is identical whether or not a match is found, so this
		// endpoint can never be used to probe which phone numbers have
		// accounts (the same principle LoginOtp follows, for the same
		// reason: §79).
		$user    = $this->find_user_by_phone( $normalized );
		$user_id = $user ? (int) $user->ID : null;

		return rest_ensure_response( $this->otp->request( $normalized, 'reset_password', $user_id ) );
	}

	public function handle_verify_otp( WP_REST_Request $request ) {
		$raw  = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		$code = sanitize_text_field( (string) $request->get_param( 'code' ) );

		$result = $this->otp->verify( $raw, $code, 'reset_password' );

		if ( empty( $result['success'] ) ) {
			return rest_ensure_response( $result );
		}

		$normalized = $result['phone'] ?? PhoneNumber::normalize( $raw );

		if ( null === $normalized || ! $this->find_user_by_phone( $normalized ) ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => __( 'No account found for this mobile number.', 'smsbd' ),
				)
			);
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

	public function handle_set_password( WP_REST_Request $request ) {
		$raw      = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		$token    = sanitize_text_field( (string) $request->get_param( 'token' ) );
		$password = (string) $request->get_param( 'password' );

		$normalized = PhoneNumber::normalize( $raw );

		if ( null === $normalized ) {
			return rest_ensure_response( array( 'success' => false, 'message' => __( 'Please enter a valid mobile number.', 'smsbd' ) ) );
		}

		$verified_phone = $this->verified_phone_for_token( $token );

		if ( null === $verified_phone || $verified_phone !== $normalized ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => __( 'Your verification has expired. Please request a new code.', 'smsbd' ),
				)
			);
		}

		if ( strlen( $password ) < self::MIN_PASSWORD_LENGTH ) {
			return rest_ensure_response(
				array(
					'success' => false,
					/* translators: %d: minimum password length */
					'message' => sprintf( __( 'Password must be at least %d characters.', 'smsbd' ), self::MIN_PASSWORD_LENGTH ),
				)
			);
		}

		$user = $this->find_user_by_phone( $normalized );

		if ( ! $user ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => __( 'No account found for this mobile number.', 'smsbd' ),
				)
			);
		}

		// Single-use — the token must not still work for a second reset.
		delete_transient( self::TOKEN_TRANSIENT_PREFIX . $token );

		// Reuses WooCommerce's own reset-password routine so this behaves
		// identically to the native email-link flow: the same
		// `password_reset`/`after_password_reset` hooks fire, the same
		// change-notification email goes out, and the customer is
		// auto-logged-in via the same auth-cookie helper WooCommerce itself
		// uses after a successful reset.
		\WC_Shortcode_My_Account::reset_password( $user, $password );

		$redirect = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url();

		return rest_ensure_response(
			array(
				'success'  => true,
				'message'  => __( 'Your password has been reset. You are now logged in.', 'smsbd' ),
				'redirect' => $redirect ?: home_url(),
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
}
