<?php
namespace SmsBd\Frontend;

use SmsBd\Core\Capabilities;
use SmsBd\Core\SmsService;
use SmsBd\OTP\OtpService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end shortcodes: OTP login/register widgets, standalone phone
 * verification, and an authenticated "send SMS" form (§27).
 */
class Shortcodes {

	private SmsService $sms;
	private OtpService $otp;

	public function __construct( SmsService $sms, OtpService $otp ) {
		$this->sms = $sms;
		$this->otp = $otp;
	}

	public function register(): void {
		add_shortcode( 'smsbd_login', array( $this, 'render_login' ) );
		add_shortcode( 'smsbd_otp_verify', array( $this, 'render_otp_verify' ) );
		add_shortcode( 'smsbd_phone_verify', array( $this, 'render_phone_verify' ) );
		add_shortcode( 'smsbd_send_sms', array( $this, 'render_send_sms' ) );
	}

	public function render_login( $atts ): string {
		if ( '1' !== get_option( 'smsbd_otp_login_enabled', '0' ) ) {
			return '<!-- smsbd: OTP login disabled -->';
		}

		$atts = shortcode_atts( array(), (array) $atts, 'smsbd_login' );

		$this->enqueue_assets();

		return $this->render_partial( 'login-otp.php', array( 'atts' => $atts ) );
	}

	public function render_otp_verify( $atts ): string {
		if ( '1' !== get_option( 'smsbd_otp_verify_enabled', '0' ) ) {
			return '<!-- smsbd: Mobile verification disabled -->';
		}

		$atts = shortcode_atts( array(), (array) $atts, 'smsbd_otp_verify' );

		$this->enqueue_assets();

		return $this->render_partial( 'otp-verify.php', array( 'atts' => $atts ) );
	}

	public function render_phone_verify( $atts ): string {
		if ( '1' !== get_option( 'smsbd_otp_verify_enabled', '0' ) ) {
			return '<!-- smsbd: Mobile verification disabled -->';
		}

		$atts = shortcode_atts( array(), (array) $atts, 'smsbd_phone_verify' );

		$this->enqueue_assets();

		return $this->render_partial( 'phone-verify.php', array( 'atts' => $atts ) );
	}

	public function render_send_sms( $atts ): string {
		$atts = shortcode_atts( array(), (array) $atts, 'smsbd_send_sms' );

		$this->enqueue_assets();

		return $this->render_partial(
			'send-sms.php',
			array(
				'atts'        => $atts,
				'can_send'    => current_user_can( Capabilities::SEND_SMS ),
			)
		);
	}

	private function enqueue_assets(): void {
		wp_enqueue_style( 'smssbd-frontend', SMSBD_URL . 'assets/css/frontend.css', array(), SMSBD_VERSION );
		wp_enqueue_script( 'smssbd-frontend', SMSBD_URL . 'assets/js/frontend.js', array(), SMSBD_VERSION, true );

		wp_localize_script(
			'smssbd-frontend',
			'smsbdFrontend',
			array(
				'restUrl'                    => esc_url_raw( rest_url( 'smsbd/v1' ) ),
				'nonce'                       => wp_create_nonce( 'wp_rest' ),
				// Lets the "Log in with OTP" widget point a customer at the
				// phone+password fallback if sending genuinely fails, instead
				// of leaving them stuck with no way to sign in at all.
				'phonePasswordLoginEnabled'   => '1' === get_option( 'smsbd_phone_password_login_enabled', '0' ),
				'i18n'                        => array(
					'passwordFallbackHint' => __( 'You can also log in with your mobile number and your account password instead.', 'smsbd' ),
				),
			)
		);
	}

	private function render_partial( string $name, array $data ): string {
		$path = SMSBD_PATH . 'templates/frontend/' . $name;

		if ( ! file_exists( $path ) ) {
			return '';
		}

		ob_start();
		extract( $data, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		require $path;

		return (string) ob_get_clean();
	}
}
