<?php
namespace SmsBd\Integrations\WooCommerce;

use SmsBd\Core\PhoneNumber;
use SmsBd\OTP\OtpService;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optional "require mobile OTP before order placement" gate (§8.5/§46).
 *
 * Off by default (checkout friction is a real cost — the admin opts in via
 * Settings → WooCommerce). Classic checkout only; WooCommerce Blocks
 * checkout is an explicitly separate, harder follow-up (§48) not attempted
 * here, so a store using Blocks checkout will not see this widget or gate —
 * documented limitation, not a silent gap.
 *
 * Verification state is stored in WC()->session (works for guest and
 * registered customers alike) rather than user meta, since a guest has no
 * persistent account to attach it to. Changing the phone number after
 * verifying invalidates it automatically, since validation simply compares
 * the currently-submitted phone against whatever phone the session says was
 * verified.
 */
class CheckoutOtp {

	private OtpService $otp;

	/**
	 * Guards against rendering twice in one request — see register()'s
	 * comment on why the widget is hooked onto more than one action.
	 */
	private bool $rendered = false;

	public function __construct( OtpService $otp ) {
		$this->otp = $otp;
	}

	public function register(): void {
		if ( '1' !== get_option( 'smsbd_checkout_otp_enabled', '0' ) ) {
			return;
		}

		// Themes/page-builders vary in how they render the billing column:
		// WooCommerce's own stock `checkout/form-billing.php` template fires
		// 'woocommerce_after_checkout_billing_form' right after the fields —
		// but themes with their own checkout layout builder (e.g. WoodMart's
		// "Layouts" system) often call `WC()->checkout()->checkout_form_billing()`
		// or output the 'woocommerce_checkout_billing' action directly instead,
		// which never fires that sub-hook. 'woocommerce_checkout_billing'
		// itself (priority 20, after the default field renderer's 10) is the
		// one hook confirmed to fire either way, so both are registered here
		// — $rendered guards against a stock theme firing both and rendering
		// the widget twice. checkout-otp.js then repositions the rendered
		// widget to be the immediate next sibling of the phone field, so the
		// exact spot PHP renders into doesn't need to match every theme's
		// field order.
		add_action( 'woocommerce_checkout_billing', array( $this, 'render_widget' ), 20 );
		add_action( 'woocommerce_after_checkout_billing_form', array( $this, 'render_widget' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_checkout' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function maybe_enqueue_assets(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		wp_enqueue_style( 'smssbd-frontend', SMSBD_URL . 'assets/css/frontend.css', array(), SMSBD_VERSION );
		wp_enqueue_script( 'smssbd-checkout-otp', SMSBD_URL . 'assets/js/checkout-otp.js', array(), SMSBD_VERSION, true );

		wp_localize_script(
			'smssbd-checkout-otp',
			'smsbdCheckoutOtp',
			array(
				'restUrl'  => esc_url_raw( rest_url( 'smsbd/v1' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'verified' => $this->matching_verified_phone() ? true : false,
				'i18n'     => array(
					'promptText'      => __( 'Please verify your mobile number by SMS before placing your order.', 'smsbd' ),
					'enterPhoneFirst' => __( 'Please enter your phone number first.', 'smsbd' ),
					'sending'         => __( 'Sending verification code…', 'smsbd' ),
					'genericError'    => __( 'Something went wrong. Please try again.', 'smsbd' ),
					'verifiedToast'   => __( 'Your mobile number has been verified successfully!', 'smsbd' ),
				),
			)
		);
	}

	public function render_widget(): void {
		if ( $this->rendered ) {
			return;
		}

		$path = SMSBD_PATH . 'templates/frontend/checkout-otp-widget.php';

		if ( ! file_exists( $path ) ) {
			return;
		}

		$this->rendered = true;
		$verified_phone = $this->matching_verified_phone();

		require $path;
	}

	/**
	 * @param array    $data
	 * @param WP_Error $errors
	 */
	public function validate_checkout( $data, $errors ): void {
		$phone = PhoneNumber::normalize( (string) ( $data['billing_phone'] ?? '' ) );

		// An empty/unnormalizable phone is WooCommerce's own required-field
		// validation's problem to report — don't pile on a second, confusing
		// error message for the same underlying issue.
		if ( null === $phone ) {
			return;
		}

		if ( $phone !== $this->verified_phone() ) {
			$errors->add(
				'smsbd_checkout_otp',
				__( 'Please verify your mobile number (via the code sent by SMS) before placing the order.', 'smsbd' )
			);
		}
	}

	public function register_routes(): void {
		register_rest_route(
			'smsbd/v1',
			'/checkout/verify-phone',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_verify_phone' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'phone' => array( 'required' => true ),
					'code'  => array( 'required' => true ),
				),
			)
		);
	}

	public function handle_verify_phone( WP_REST_Request $request ) {
		if ( '1' !== get_option( 'smsbd_checkout_otp_enabled', '0' ) ) {
			return new WP_Error( 'smsbd_feature_disabled', __( 'This feature is not currently available.', 'smsbd' ), array( 'status' => 403 ) );
		}

		try {
			$phone = sanitize_text_field( (string) $request->get_param( 'phone' ) );
			$code  = sanitize_text_field( (string) $request->get_param( 'code' ) );

			$result = $this->otp->verify( $phone, $code, 'checkout' );

			if ( ! empty( $result['success'] ) ) {
				$normalized = PhoneNumber::normalize( $phone );

				$this->ensure_session();

				if ( null !== $normalized && function_exists( 'WC' ) && WC()->session ) {
					WC()->session->set( 'smsbd_checkout_verified_phone', $normalized );
				}

				// Persist verification against the account too (not just this
				// session) so a returning, logged-in customer isn't asked to
				// re-verify a number they already confirmed on a past order —
				// see verified_phone()'s use of this, and the
				// "Require OTP verification again for previously verified
				// phone numbers" setting that controls whether this bypass is
				// honored at all.
				if ( null !== $normalized && is_user_logged_in() ) {
					update_user_meta( get_current_user_id(), 'smsbd_phone', $normalized );
					update_user_meta( get_current_user_id(), 'smsbd_phone_verified', true );
				}
			}

			return rest_ensure_response( $result );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'smsbd_error', __( 'Something went wrong.', 'smsbd' ), array( 'status' => 500 ) );
		}
	}

	private function verified_phone(): ?string {
		$session_phone = $this->session_verified_phone();

		if ( null !== $session_phone ) {
			return $session_phone;
		}

		return $this->account_verified_phone();
	}

	private function session_verified_phone(): ?string {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$this->ensure_session();

		if ( ! WC()->session ) {
			return null;
		}

		$phone = WC()->session->get( 'smsbd_checkout_verified_phone' );

		return $phone ? (string) $phone : null;
	}

	/**
	 * A logged-in customer's own already-verified number (from a past order,
	 * or from any other OTP flow that verifies smsbd_phone/smsbd_phone_verified)
	 * — only consulted when the admin hasn't turned on
	 * smsbd_checkout_require_reverify, and only ever for the currently
	 * logged-in account, never inferred from a guest's submitted phone alone.
	 */
	private function account_verified_phone(): ?string {
		if ( '1' === get_option( 'smsbd_checkout_require_reverify', '0' ) ) {
			return null;
		}

		if ( ! is_user_logged_in() ) {
			return null;
		}

		$user_id = get_current_user_id();

		if ( ! (bool) get_user_meta( $user_id, 'smsbd_phone_verified', true ) ) {
			return null;
		}

		$phone = (string) get_user_meta( $user_id, 'smsbd_phone', true );

		return '' !== $phone ? $phone : null;
	}

	/**
	 * The session only ever remembers ONE verified phone number — if the
	 * customer verifies, then edits the phone field to a different number
	 * (without reloading the page, or across a later visit that reuses the
	 * same session), `verified_phone()` would still return the OLD number.
	 * The widget must never show "verified" for a phone the customer isn't
	 * currently looking at, so this only reports a verified phone when it
	 * matches whatever WooCommerce currently has on file as the billing
	 * phone draft for this checkout. (checkout-otp.js additionally reverts
	 * the display immediately if the customer edits the field client-side,
	 * without waiting for a fresh page load.)
	 */
	private function matching_verified_phone(): ?string {
		$verified = $this->verified_phone();

		if ( null === $verified ) {
			return null;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->checkout() ) {
			return null;
		}

		$current = PhoneNumber::normalize( (string) WC()->checkout()->get_value( 'billing_phone' ) );

		return ( null !== $current && $current === $verified ) ? $verified : null;
	}

	/**
	 * WooCommerce deliberately skips its own session bootstrap for plain
	 * `wp-json` REST requests (only its own Store API triggers it — see
	 * `WooCommerce::init()`'s `is_rest_api_request()` guard), so our custom
	 * `/checkout/verify-phone` route never gets a `WC()->session` unless we
	 * boot it ourselves here, the same way WooCommerce's own
	 * `initialize_session()` does.
	 */
	private function ensure_session(): void {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		if ( WC()->session ) {
			return;
		}

		if ( method_exists( WC(), 'initialize_session' ) ) {
			WC()->initialize_session();
		}
	}
}
