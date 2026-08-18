<?php
namespace SmsBd\Frontend;

use SmsBd\Core\PhoneNumber;
use SmsBd\OTP\OtpService;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OTP-based registration flow: verifies phone ownership then creates the
 * WordPress account. No-ops entirely when the feature is disabled.
 */
class RegisterOtp {

	private const NAMESPACE = 'smsbd/v1';

	private OtpService $otp;

	public function __construct( OtpService $otp ) {
		$this->otp = $otp;
	}

	public function register(): void {
		if ( '1' !== get_option( 'smsbd_otp_register_enabled', '0' ) ) {
			return;
		}

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/register-otp/request',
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
			'/register-otp/verify',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'verify_otp' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'phone'      => array( 'required' => true ),
					'code'       => array( 'required' => true ),
					'first_name' => array( 'required' => false ),
					'last_name'  => array( 'required' => false ),
					'email'      => array( 'required' => false ),
					'password'   => array( 'required' => false ),
				),
			)
		);
	}

	public function request_otp( WP_REST_Request $request ) {
		$phone = sanitize_text_field( (string) $request->get_param( 'phone' ) );

		return rest_ensure_response( $this->otp->request( $phone, 'register' ) );
	}

	public function verify_otp( WP_REST_Request $request ) {
		$phone = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		$code  = sanitize_text_field( (string) $request->get_param( 'code' ) );

		$result = $this->otp->verify( $phone, $code, 'register' );

		if ( empty( $result['success'] ) ) {
			return rest_ensure_response( $result );
		}

		$normalized = $result['phone'] ?? PhoneNumber::normalize( $phone );

		if ( null === $normalized ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => __( 'Please enter a valid mobile number.', 'smsbd' ),
				)
			);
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

		$first_name = sanitize_text_field( (string) $request->get_param( 'first_name' ) );
		$last_name  = sanitize_text_field( (string) $request->get_param( 'last_name' ) );
		$email      = sanitize_email( (string) $request->get_param( 'email' ) );
		$password   = (string) $request->get_param( 'password' );

		$username = $this->generate_username( $email, $normalized );

		if ( '' === $email || ! is_email( $email ) ) {
			$email = $username . '@' . $this->placeholder_email_host();
		}

		if ( '' === $password || strlen( $password ) < 8 ) {
			$password = wp_generate_password( 20, true );
		}

		$user_id = wp_insert_user(
			array(
				'user_login' => $username,
				'user_pass'  => $password,
				'user_email' => $email,
				'first_name' => $first_name,
				'last_name'  => $last_name,
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'message' => __( 'We could not create your account. Please try again.', 'smsbd' ),
				)
			);
		}

		update_user_meta( $user_id, 'smsbd_phone', $normalized );
		update_user_meta( $user_id, 'smsbd_phone_verified', true );

		if ( class_exists( 'WooCommerce' ) ) {
			update_user_meta( $user_id, 'billing_phone', $normalized );
		}

		if ( '1' === get_option( 'smsbd_otp_auto_login', '1' ) ) {
			$user = get_user_by( 'id', $user_id );

			if ( $user ) {
				wp_set_current_user( $user_id );
				wp_set_auth_cookie( $user_id );
				do_action( 'wp_login', $user->user_login, $user );
			}
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Account created successfully.', 'smsbd' ),
				'user_id' => $user_id,
			)
		);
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

	private function generate_username( string $email, string $normalized ): string {
		if ( '' !== $email && is_email( $email ) ) {
			$base = sanitize_user( current( explode( '@', $email ) ), true );
		} else {
			$base = 'user_' . $normalized;
		}

		if ( '' === $base ) {
			$base = 'user_' . $normalized;
		}

		$username = $base;
		$suffix   = 1;

		while ( username_exists( $username ) ) {
			++$suffix;
			$username = $base . $suffix;
		}

		return $username;
	}
}
