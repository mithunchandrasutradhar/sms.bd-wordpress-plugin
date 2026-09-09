<?php
namespace SmsBd\Rest;

use SmsBd\Core\Capabilities;
use SmsBd\Core\PhoneNumber;
use SmsBd\Core\SmsService;
use SmsBd\OTP\OtpService;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST transport for the developer API (§28) and the public OTP endpoints
 * consumed by the front-end shortcodes/widgets.
 */
class RestController {

	private const NAMESPACE = 'smsbd/v1';

	/** @var string[] Allowed OTP purposes for the generic /otp/* routes. */
	private const PURPOSES = array( 'login', 'register', 'verify', 'checkout', 'reset_password' );

	private OtpService $otp;
	private SmsService $sms;

	public function __construct( OtpService $otp, SmsService $sms ) {
		$this->otp = $otp;
		$this->sms = $sms;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'status' ),
				'permission_callback' => static function () {
					return current_user_can( Capabilities::VIEW_LOGS );
				},
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/send',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'send' ),
				'permission_callback' => static function () {
					return current_user_can( Capabilities::SEND_SMS );
				},
				'args'                => array(
					'to'         => array( 'required' => true ),
					'message'    => array( 'required' => true ),
					'sender_id'  => array( 'required' => false ),
					'content_id' => array( 'required' => false ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/otp/request',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'otp_request' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'phone'   => array( 'required' => true ),
					'purpose' => array( 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/otp/verify',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'otp_verify' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'phone'   => array( 'required' => true ),
					'code'    => array( 'required' => true ),
					'purpose' => array( 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/account/mark-phone-verified',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'mark_phone_verified' ),
				'permission_callback' => static function () {
					return is_user_logged_in();
				},
				'args'                => array(
					'phone' => array( 'required' => true ),
					'code'  => array( 'required' => true ),
				),
			)
		);
	}

	public function status( WP_REST_Request $request ) {
		return rest_ensure_response(
			array(
				'plugin_version'             => defined( 'SMSBD_VERSION' ) ? SMSBD_VERSION : '',
				'woocommerce_active'         => \SmsBd\Core\Plugin::instance()->is_woocommerce_active(),
				'otp_login_enabled'          => '1' === get_option( 'smsbd_otp_login_enabled', '0' ),
				'register_phone_requirement' => (string) get_option( 'smsbd_register_phone_requirement', 'off' ),
				'otp_verify_enabled'         => '1' === get_option( 'smsbd_otp_verify_enabled', '0' ),
			)
		);
	}

	public function send( WP_REST_Request $request ) {
		try {
			$to         = sanitize_text_field( (string) $request->get_param( 'to' ) );
			$message    = sanitize_textarea_field( (string) $request->get_param( 'message' ) );
			$sender_id  = sanitize_text_field( (string) $request->get_param( 'sender_id' ) );
			$content_id = sanitize_text_field( (string) $request->get_param( 'content_id' ) );

			if ( '' === $to || '' === $message ) {
				return new WP_Error( 'smsbd_invalid_request', __( 'Both "to" and "message" are required.', 'smsbd' ), array( 'status' => 400 ) );
			}

			$response = $this->sms->send(
				array(
					'to'         => $to,
					'message'    => $message,
					'sender_id'  => $sender_id,
					'content_id' => $content_id,
					'event_type' => 'rest_api',
					'source'     => 'rest',
					'dedupe'     => false,
				)
			);

			return rest_ensure_response( $response->to_array() );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'smsbd_error', __( 'Something went wrong.', 'smsbd' ), array( 'status' => 500 ) );
		}
	}

	public function otp_request( WP_REST_Request $request ) {
		try {
			$phone   = sanitize_text_field( (string) $request->get_param( 'phone' ) );
			$purpose = sanitize_text_field( (string) $request->get_param( 'purpose' ) );

			if ( ! in_array( $purpose, self::PURPOSES, true ) ) {
				return new WP_Error( 'smsbd_invalid_purpose', __( 'Invalid purpose.', 'smsbd' ), array( 'status' => 400 ) );
			}

			if ( ! $this->is_purpose_enabled( $purpose ) ) {
				return new WP_Error( 'smsbd_feature_disabled', __( 'This feature is not currently available.', 'smsbd' ), array( 'status' => 403 ) );
			}

			$user_id = get_current_user_id();

			return rest_ensure_response( $this->otp->request( $phone, $purpose, $user_id ? $user_id : null ) );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'smsbd_error', __( 'Something went wrong.', 'smsbd' ), array( 'status' => 500 ) );
		}
	}

	public function otp_verify( WP_REST_Request $request ) {
		try {
			$phone   = sanitize_text_field( (string) $request->get_param( 'phone' ) );
			$code    = sanitize_text_field( (string) $request->get_param( 'code' ) );
			$purpose = sanitize_text_field( (string) $request->get_param( 'purpose' ) );

			if ( ! in_array( $purpose, self::PURPOSES, true ) ) {
				return new WP_Error( 'smsbd_invalid_purpose', __( 'Invalid purpose.', 'smsbd' ), array( 'status' => 400 ) );
			}

			if ( ! $this->is_purpose_enabled( $purpose ) ) {
				return new WP_Error( 'smsbd_feature_disabled', __( 'This feature is not currently available.', 'smsbd' ), array( 'status' => 403 ) );
			}

			return rest_ensure_response( $this->otp->verify( $phone, $code, $purpose ) );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'smsbd_error', __( 'Something went wrong.', 'smsbd' ), array( 'status' => 500 ) );
		}
	}

	/**
	 * Every OTP purpose has its own enable/disable setting — `login` is also
	 * separately enforced by LoginOtp::register() only registering its own
	 * dedicated routes when enabled, but this generic /otp/request +
	 * /otp/verify pair accepts any of the purposes directly, so it needs the
	 * same gate here too or a disabled feature could still be reached by
	 * calling this route directly with that purpose. `register` has no
	 * dedicated routes of its own here — RegisterPhoneVerification handles
	 * that purpose entirely through its own /register-phone/* routes — so it
	 * checks the same off/optional/required setting that gates those.
	 */
	private function is_purpose_enabled( string $purpose ): bool {
		if ( 'register' === $purpose ) {
			return 'off' !== (string) get_option( 'smsbd_register_phone_requirement', 'off' );
		}

		$option = array(
			'login'          => 'smsbd_otp_login_enabled',
			'verify'         => 'smsbd_otp_verify_enabled',
			'checkout'       => 'smsbd_checkout_otp_enabled',
			'reset_password' => 'smsbd_otp_password_reset_enabled',
		)[ $purpose ] ?? null;

		if ( null === $option ) {
			return false;
		}

		return '1' === get_option( $option, '0' );
	}

	public function mark_phone_verified( WP_REST_Request $request ) {
		try {
			if ( ! $this->is_purpose_enabled( 'verify' ) ) {
				return new WP_Error( 'smsbd_feature_disabled', __( 'This feature is not currently available.', 'smsbd' ), array( 'status' => 403 ) );
			}

			$phone = sanitize_text_field( (string) $request->get_param( 'phone' ) );
			$code  = sanitize_text_field( (string) $request->get_param( 'code' ) );

			$result = $this->otp->verify( $phone, $code, 'verify' );

			if ( ! empty( $result['success'] ) ) {
				$normalized = PhoneNumber::normalize( $phone );

				if ( null !== $normalized ) {
					update_user_meta( get_current_user_id(), 'smsbd_phone', $normalized );
					update_user_meta( get_current_user_id(), 'smsbd_phone_verified', true );
				}
			}

			return rest_ensure_response( $result );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'smsbd_error', __( 'Something went wrong.', 'smsbd' ), array( 'status' => 500 ) );
		}
	}
}
