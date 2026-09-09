<?php
namespace SmsBd\OTP;

use SmsBd\Core\Logger;
use SmsBd\Core\PhoneNumber;
use SmsBd\Core\SmsService;
use SmsBd\Core\TemplateEngine;
use SmsBd\Database\OtpRepository;
use SmsBd\Database\TemplatesRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OTP lifecycle: request (generate + send) and verify. Purely about the OTP
 * itself — login/registration side effects live in Frontend\LoginOtp and
 * Frontend\RegisterPhoneVerification, which call into this service and act
 * on the result.
 */
class OtpService {

	/** @var string[] Allowed OTP purposes. */
	private const PURPOSES = array( 'login', 'register', 'verify', 'checkout', 'reset_password' );

	private OtpRepository $repository;
	private SmsService $sms_service;
	private TemplatesRepository $templates;

	public function __construct( OtpRepository $repository, SmsService $sms_service, TemplatesRepository $templates ) {
		$this->repository  = $repository;
		$this->sms_service = $sms_service;
		$this->templates   = $templates;
	}

	/**
	 * Generate and send a fresh OTP for the given phone + purpose.
	 *
	 * @return array{success:bool,message:string,cooldown_seconds?:int,dev_otp_code?:string}
	 */
	public function request( string $raw_phone, string $purpose, ?int $user_id = null ): array {
		if ( ! in_array( $purpose, self::PURPOSES, true ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid request.', 'smsbd' ),
			);
		}

		$normalized = PhoneNumber::normalize( $raw_phone );

		if ( null === $normalized ) {
			return array(
				'success' => false,
				'message' => __( 'Please enter a valid mobile number.', 'smsbd' ),
			);
		}

		$phone_hash = $this->hash_phone( $normalized );
		$ip_hash    = $this->hash_value( $this->client_ip() );

		$rate_window_minutes = (int) get_option( 'smsbd_otp_rate_window_minutes', 30 );
		$since                = gmdate( 'Y-m-d H:i:s', time() - ( $rate_window_minutes * MINUTE_IN_SECONDS ) );

		$max_per_phone = (int) get_option( 'smsbd_otp_max_requests_per_phone', 5 );
		$max_per_ip    = (int) get_option( 'smsbd_otp_max_requests_per_ip', 10 );

		if ( $this->repository->count_recent( $phone_hash, $purpose, $since ) >= $max_per_phone
			|| $this->repository->count_recent_by_ip( $ip_hash, $since ) >= $max_per_ip
		) {
			return array(
				'success' => false,
				'message' => __( 'Too many requests. Please try again later.', 'smsbd' ),
			);
		}

		$cooldown_seconds = (int) get_option( 'smsbd_otp_resend_cooldown_seconds', 60 );
		$existing          = $this->repository->find_latest_active( $phone_hash, $purpose );

		if ( null !== $existing ) {
			$elapsed = time() - $this->to_timestamp( $existing->created_at );

			if ( $elapsed < $cooldown_seconds ) {
				return array(
					'success'          => false,
					'message'          => __( 'Please wait before requesting another code.', 'smsbd' ),
					'cooldown_seconds' => $cooldown_seconds - $elapsed,
				);
			}
		}

		$expiry_minutes = (int) get_option( 'smsbd_otp_expiry_minutes', 5 );
		$length         = (int) get_option( 'smsbd_otp_length', 6 );
		$length         = in_array( $length, array( 4, 5, 6 ), true ) ? $length : 6;

		$code = $this->generate_code( $length );

		$this->repository->insert(
			array(
				'user_id'    => $user_id,
				'phone_hash' => $phone_hash,
				'otp_hash'   => $this->hash_value( $code ),
				'purpose'    => $purpose,
				'attempts'   => 0,
				'expires_at' => gmdate( 'Y-m-d H:i:s', time() + ( $expiry_minutes * MINUTE_IN_SECONDS ) ),
				'ip_hash'    => $ip_hash,
			)
		);

		/**
		 * Fires after a new OTP has been generated and stored (not the code itself).
		 *
		 * @param int|null $user_id
		 * @param string   $purpose
		 */
		do_action( 'smsbd_otp_created', $user_id, $purpose );

		/**
		 * Developer Mode: skip the real SMS send entirely (no API call, no
		 * cost) and hand the plaintext code back in the response instead, so
		 * the frontend can display it on-screen for testing. Everything else
		 * — hashing at rest, expiry, attempt limits, rate limits — behaves
		 * exactly as it would in production; only the delivery leg and the
		 * response shape differ. Never enable this on a live site.
		 */
		if ( $this->is_dev_mode() ) {
			return array(
				'success'          => true,
				'message'          => __( 'Developer mode is on — no SMS was sent. Use the code shown below.', 'smsbd' ),
				'cooldown_seconds' => $cooldown_seconds,
				'dev_otp_code'     => $code,
			);
		}

		$event    = "otp_{$purpose}";
		$template = $this->templates->find_enabled_for_event( $event );

		$message_template = $template->message ?? $this->default_template_message( $purpose );

		$rendered = TemplateEngine::render(
			$message_template,
			array(
				'otp_code'           => $code,
				'otp_expiry_minutes' => (string) $expiry_minutes,
				'site_name'          => get_bloginfo( 'name' ),
				'site_url'           => home_url(),
			)
		);

		$response = $this->sms_service->send(
			array(
				'to'          => $normalized,
				'message'     => $rendered,
				'sender_id'   => $template->sender_id ?? '',
				'content_id'  => $template->content_id ?? '',
				'event_type'  => $event,
				'source'      => 'otp',
				'user_id'     => $user_id,
				'template_id' => $template->id ?? null,
				'dedupe'      => false,
			)
		);

		if ( ! $response->success ) {
			Logger::error(
				'OTP send failed',
				array(
					'purpose'    => $purpose,
					'error_code' => $response->error_code,
				)
			);

			return array(
				'success' => false,
				'message' => __( 'We could not send the verification code. Please try again shortly.', 'smsbd' ),
			);
		}

		return array(
			'success'          => true,
			'message'          => __( 'A verification code has been sent to your mobile number.', 'smsbd' ),
			'cooldown_seconds' => $cooldown_seconds,
		);
	}

	/**
	 * Verify a code for the given phone + purpose.
	 *
	 * @return array{success:bool,message:string,phone?:string}
	 */
	public function verify( string $raw_phone, string $code, string $purpose ): array {
		$generic_failure = array(
			'success' => false,
			'message' => __( 'Invalid or expired code.', 'smsbd' ),
		);

		if ( ! in_array( $purpose, self::PURPOSES, true ) ) {
			return $generic_failure;
		}

		$normalized = PhoneNumber::normalize( $raw_phone );

		if ( null === $normalized ) {
			return $generic_failure;
		}

		$phone_hash = $this->hash_phone( $normalized );
		$record     = $this->repository->find_latest_active( $phone_hash, $purpose );

		$max_attempts = (int) get_option( 'smsbd_otp_max_attempts', 5 );

		if ( null === $record
			|| $this->to_timestamp( $record->expires_at ) < time()
			|| (int) $record->attempts >= $max_attempts
		) {
			do_action( 'smsbd_otp_failed', $purpose );

			return $generic_failure;
		}

		if ( ! hash_equals( $record->otp_hash, $this->hash_value( $code ) ) ) {
			$this->repository->increment_attempts( $record->id );

			do_action( 'smsbd_otp_failed', $purpose );

			return $generic_failure;
		}

		$this->repository->mark_verified( $record->id );

		/**
		 * Fires once an OTP has been successfully verified.
		 *
		 * @param int|null $user_id
		 * @param string   $purpose
		 */
		do_action( 'smsbd_otp_verified', $record->user_id, $purpose );

		return array(
			'success' => true,
			'message' => __( 'Mobile number verified.', 'smsbd' ),
			'phone'   => $normalized,
		);
	}

	private function default_template_message( string $purpose ): string {
		$defaults = array(
			'login'          => __( 'Your {site_name} login code is {otp_code}. It expires in {otp_expiry_minutes} minutes. Do not share this code.', 'smsbd' ),
			'register'       => __( 'Your {site_name} verification code is {otp_code}. It expires in {otp_expiry_minutes} minutes.', 'smsbd' ),
			'verify'         => __( 'Your {site_name} mobile verification code is {otp_code}. It expires in {otp_expiry_minutes} minutes.', 'smsbd' ),
			'checkout'       => __( 'Your {site_name} checkout verification code is {otp_code}. It expires in {otp_expiry_minutes} minutes.', 'smsbd' ),
			'reset_password' => __( 'Your {site_name} password reset code is {otp_code}. It expires in {otp_expiry_minutes} minutes. Do not share this code.', 'smsbd' ),
		);

		return $defaults[ $purpose ] ?? $defaults['verify'];
	}

	private function generate_code( int $length ): string {
		$max = (int) str_repeat( '9', $length );

		return str_pad( (string) random_int( 0, $max ), $length, '0', STR_PAD_LEFT );
	}

	private function is_dev_mode(): bool {
		return '1' === get_option( 'smsbd_dev_mode', '0' );
	}

	private function hash_phone( string $normalized ): string {
		return $this->hash_value( $normalized );
	}

	private function hash_value( string $value ): string {
		return hash( 'sha256', $value . wp_salt( 'auth' ) );
	}

	/**
	 * Parse a UTC MySQL datetime (as produced by current_time('mysql', true) /
	 * gmdate()) into a Unix timestamp regardless of the server's default
	 * timezone setting.
	 */
	private function to_timestamp( string $mysql_datetime ): int {
		return (int) strtotime( $mysql_datetime . ' UTC' );
	}

	private function client_ip(): string {
		$ip = $_SERVER['REMOTE_ADDR'] ?? '';

		return sanitize_text_field( wp_unslash( $ip ) );
	}
}
