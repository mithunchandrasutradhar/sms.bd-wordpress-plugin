<?php
namespace SmsBd\Frontend;

use SmsBd\Core\PhoneNumber;
use SmsBd\OTP\OtpService;
use WP_Error;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OTP two-factor step on WooCommerce's native My Account login form (§27,
 * extended per explicit request: OTP must work on the store's real
 * login/registration, not only the [smsbd_login] shortcode — that shortcode
 * still exists as a standalone alternative, this is additive).
 *
 * How it works: WordPress runs every registered 'authenticate' filter in
 * priority order and uses whichever one runs last, regardless of what an
 * earlier one decided — so hooking in at a late priority (30, after core's
 * own username/password check at 20) lets us intercept a successful
 * password check and hold it open pending a second factor, without
 * touching core's own credential validation at all.
 *
 * State is carried across the (at most) two extra page submissions via a
 * short-lived server-side transient keyed by a random token — never via a
 * hidden form field, so neither the account password nor the OTP secret
 * ever round-trips through the browser more than once each.
 *
 * Admin/staff login at wp-login.php is deliberately left untouched — this
 * only intercepts logins that reach WooCommerce's own login form template,
 * i.e. customer-facing login.
 */
class LoginTwoFactor {

	private const TRANSIENT_PREFIX = 'smsbd_login_2fa_';
	private const TRANSIENT_TTL    = 10 * MINUTE_IN_SECONDS;

	private OtpService $otp;

	/**
	 * Set during the 'authenticate' pass and read moments later, in the same
	 * request, when the My Account page template renders — this is what the
	 * wc_get_template() override checks to decide whether to swap in the 2FA
	 * form instead of the normal login form.
	 *
	 * @var array{step:string,token:string}|null
	 */
	private ?array $pending = null;

	public function __construct( OtpService $otp ) {
		$this->otp = $otp;
	}

	public function register(): void {
		if ( '1' !== get_option( 'smsbd_otp_login_enabled', '0' ) ) {
			return;
		}

		add_filter( 'authenticate', array( $this, 'intercept' ), 30, 3 );
		add_filter( 'wc_get_template', array( $this, 'maybe_override_template' ), 10, 2 );
	}

	/**
	 * @param WP_User|WP_Error|null $user
	 */
	public function intercept( $user, string $username, string $password ) {
		// The 'authenticate' filter fires for EVERY password login site-wide
		// — including wp-login.php (admin/staff) — not just WooCommerce's
		// My Account form. This must only ever gate the latter (see this
		// class's docblock: admin/staff login is deliberately left alone),
		// so it has to positively confirm the submission came from
		// WooCommerce's own login form (its nonce field is unique to it and
		// never present on wp-login.php's native form) or is a continuation
		// of a 2FA flow this class itself already started. Anything else —
		// including a plain wp-login.php submission — passes straight
		// through untouched.
		$is_woocommerce_login_form = ! empty( $_POST['woocommerce-login-nonce'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$is_continuing_2fa         = ! empty( $_POST['smsbd_2fa_token'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ! $is_woocommerce_login_form && ! $is_continuing_2fa ) {
			return $user;
		}

		// A pending token means this submission is one of our own follow-up
		// steps (phone entry or code entry) — it takes priority over
		// whatever core's own username/password check just decided, since a
		// fresh login attempt started this token in the first place.
		if ( $is_continuing_2fa ) {
			return $this->continue_two_factor( sanitize_text_field( wp_unslash( $_POST['smsbd_2fa_token'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		// No token, and password didn't check out — nothing for us to do,
		// let core's own error flow through untouched.
		if ( ! ( $user instanceof WP_User ) ) {
			return $user;
		}

		return $this->start_two_factor( $user );
	}

	private function start_two_factor( WP_User $user ) {
		$token = $this->generate_token();
		$phone = (string) get_user_meta( $user->ID, 'smsbd_phone', true );
		$phone_verified = (bool) get_user_meta( $user->ID, 'smsbd_phone_verified', true );

		if ( '' !== $phone && $phone_verified ) {
			set_transient(
				self::TRANSIENT_PREFIX . $token,
				array(
					'user_id' => $user->ID,
					'phone'   => $phone,
				),
				self::TRANSIENT_TTL
			);

			$this->otp->request( $phone, 'login', $user->ID );

			$this->pending = array(
				'step'  => 'code',
				'token' => $token,
			);

			return new WP_Error(
				'smsbd_2fa_code_required',
				__( 'We sent a verification code to your mobile number. Please enter it below to complete login.', 'smsbd' )
			);
		}

		// No verified phone on file yet — the account can't complete login
		// until one is added (per store policy: every login requires 2FA).
		set_transient(
			self::TRANSIENT_PREFIX . $token,
			array(
				'user_id' => $user->ID,
				'phone'   => '',
			),
			self::TRANSIENT_TTL
		);

		$this->pending = array(
			'step'  => 'phone',
			'token' => $token,
		);

		return new WP_Error(
			'smsbd_2fa_phone_required',
			__( 'For your security, please add and verify a mobile number to continue logging in.', 'smsbd' )
		);
	}

	private function continue_two_factor( string $token ) {
		$data = get_transient( self::TRANSIENT_PREFIX . $token );

		if ( ! is_array( $data ) || empty( $data['user_id'] ) ) {
			return new WP_Error( 'smsbd_2fa_expired', __( 'Your verification session expired. Please log in again.', 'smsbd' ) );
		}

		// Phone-entry step: no code yet, just collecting the number to send to.
		if ( '' === $data['phone'] && empty( $_POST['smsbd_2fa_code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $this->handle_phone_submission( $token, $data );
		}

		return $this->handle_code_submission( $token, $data );
	}

	/**
	 * @param array{user_id:int,phone:string} $data
	 */
	private function handle_phone_submission( string $token, array $data ) {
		$raw = isset( $_POST['smsbd_2fa_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_2fa_phone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$normalized = PhoneNumber::normalize( $raw );

		if ( null === $normalized ) {
			$this->pending = array(
				'step'  => 'phone',
				'token' => $token,
			);

			return new WP_Error( 'smsbd_invalid_phone', __( 'Please enter a valid mobile number.', 'smsbd' ) );
		}

		// Refuse to attach a phone number that already belongs to a
		// different account — this endpoint must never become a way to
		// silently reassign or probe someone else's registered number.
		$existing = get_users(
			array(
				'meta_key'   => 'smsbd_phone',
				'meta_value' => $normalized,
				'number'     => 1,
				'fields'     => 'ID',
			)
		);

		if ( ! empty( $existing ) && (int) $existing[0] !== (int) $data['user_id'] ) {
			$this->pending = array(
				'step'  => 'phone',
				'token' => $token,
			);

			return new WP_Error( 'smsbd_phone_taken', __( 'This mobile number is already associated with a different account.', 'smsbd' ) );
		}

		set_transient(
			self::TRANSIENT_PREFIX . $token,
			array(
				'user_id' => $data['user_id'],
				'phone'   => $normalized,
			),
			self::TRANSIENT_TTL
		);

		$this->otp->request( $normalized, 'login', $data['user_id'] );

		$this->pending = array(
			'step'  => 'code',
			'token' => $token,
		);

		return new WP_Error(
			'smsbd_2fa_code_required',
			__( 'We sent a verification code to your mobile number. Please enter it below to complete login.', 'smsbd' )
		);
	}

	/**
	 * @param array{user_id:int,phone:string} $data
	 */
	private function handle_code_submission( string $token, array $data ) {
		$code   = isset( $_POST['smsbd_2fa_code'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_2fa_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$result = $this->otp->verify( $data['phone'], $code, 'login' );

		if ( empty( $result['success'] ) ) {
			$this->pending = array(
				'step'  => 'code',
				'token' => $token,
			);

			return new WP_Error( 'smsbd_2fa_invalid_code', $result['message'] ?? __( 'Invalid or expired code.', 'smsbd' ) );
		}

		$user = get_user_by( 'id', $data['user_id'] );

		if ( ! $user ) {
			return new WP_Error( 'smsbd_2fa_expired', __( 'Your verification session expired. Please log in again.', 'smsbd' ) );
		}

		// First time this account completes 2FA with a freshly-entered
		// number — remember it so future logins can skip straight to the
		// code step.
		if ( '' === (string) get_user_meta( $user->ID, 'smsbd_phone', true ) ) {
			update_user_meta( $user->ID, 'smsbd_phone', $data['phone'] );
			update_user_meta( $user->ID, 'smsbd_phone_verified', true );

			if ( class_exists( 'WooCommerce' ) ) {
				update_user_meta( $user->ID, 'billing_phone', $data['phone'] );
			}
		}

		delete_transient( self::TRANSIENT_PREFIX . $token );

		return $user;
	}

	/**
	 * Swaps WooCommerce's stock myaccount/form-login.php for our own 2FA
	 * step template whenever a login (or registration — see
	 * RegisterTwoFactor) is mid-flow; otherwise returns $template
	 * untouched, so a normal login/registration page load is completely
	 * unaffected regardless of which theme provides the template.
	 */
	public function maybe_override_template( string $template, string $template_name ) {
		if ( 'myaccount/form-login.php' !== $template_name || null === $this->pending ) {
			return $template;
		}

		$path = SMSBD_PATH . 'templates/frontend/login-2fa-form.php';

		if ( ! file_exists( $path ) ) {
			return $template;
		}

		// wc_get_template() is called here with no $args, so the template
		// can't receive $step/$token as normal extracted variables — a
		// global is the simplest hand-off for a value computed moments
		// earlier in the same request.
		$GLOBALS['smsbd_login_2fa'] = $this->pending;

		return $path;
	}

	private function generate_token(): string {
		return bin2hex( random_bytes( 24 ) );
	}
}
