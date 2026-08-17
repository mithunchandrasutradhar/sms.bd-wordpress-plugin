<?php
namespace SmsBd\Frontend;

use SmsBd\Core\PhoneNumber;
use SmsBd\OTP\OtpService;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OTP-based login flow: its own dedicated REST routes on top of OtpService,
 * so a successful "login" purpose verification can additionally authenticate
 * the matching WordPress user. No-ops entirely when the feature is disabled.
 */
class LoginOtp {

	private const NAMESPACE = 'smsbd/v1';

	private OtpService $otp;

	public function __construct( OtpService $otp ) {
		$this->otp = $otp;
	}

	public function register(): void {
		if ( '1' !== get_option( 'smsbd_otp_login_enabled', '0' ) ) {
			return;
		}

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/login-otp/request',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'request_otp' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'phone' => array( 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/login-otp/verify',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'verify_otp' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'phone' => array( 'required' => true ),
					'code'  => array( 'required' => true ),
				),
			)
		);
	}

	public function request_otp( WP_REST_Request $request ) {
		$phone      = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		$normalized = PhoneNumber::normalize( $phone );
		$user_id    = null;

		// Look up a matching user only to attach it to the OTP record; the
		// response is identical either way so this can never be used to
		// probe whether a phone number is registered (§79).
		if ( null !== $normalized ) {
			$matches = get_users(
				array(
					'meta_key'   => 'smsbd_phone',
					'meta_value' => $normalized,
					'number'     => 1,
					'fields'     => 'ID',
				)
			);

			if ( ! empty( $matches ) ) {
				$user_id = (int) $matches[0];
			}
		}

		return rest_ensure_response( $this->otp->request( $phone, 'login', $user_id ) );
	}

	public function verify_otp( WP_REST_Request $request ) {
		$phone = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		$code  = sanitize_text_field( (string) $request->get_param( 'code' ) );

		$result = $this->otp->verify( $phone, $code, 'login' );

		if ( empty( $result['success'] ) ) {
			return rest_ensure_response( $result );
		}

		$normalized = $result['phone'] ?? PhoneNumber::normalize( $phone );
		$user       = null;

		if ( $normalized ) {
			$matches = get_users(
				array(
					'meta_key'   => 'smsbd_phone',
					'meta_value' => $normalized,
					'number'     => 1,
				)
			);

			$user = $matches[0] ?? null;
		}

		if ( ! $user ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => __( 'No account found for this mobile number.', 'smsbd' ),
				)
			);
		}

		if ( '1' === get_option( 'smsbd_otp_auto_login', '1' ) ) {
			wp_set_current_user( $user->ID );
			wp_set_auth_cookie( $user->ID );
			do_action( 'wp_login', $user->user_login, $user );
		}

		$redirect = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url();

		return rest_ensure_response(
			array(
				'success'  => true,
				'message'  => __( 'Mobile number verified.', 'smsbd' ),
				'redirect' => $redirect ?: home_url(),
			)
		);
	}
}
