<?php
namespace SmsBd\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a "Log in with OTP" button right after WooCommerce's native My
 * Account login submit button — clicking it opens a popup containing the
 * exact same [smsbd_login] widget and REST endpoints the shortcode uses
 * elsewhere, so there is exactly one implementation of the phone-login UI
 * and behavior no matter where it's shown.
 *
 * The equivalent "Register with OTP" button/popup was removed by request —
 * phone verification during registration is now handled entirely by
 * RegisterPhoneVerification, directly on the native registration form
 * (configurable off/optional/required), rather than as a separate
 * phone-only alternative path. [smsbd_register] itself still exists as a
 * standalone shortcode for anyone who wants to place it manually; this
 * class just no longer auto-adds a button/popup for it.
 *
 * Two separate, purely additive hook points, chosen so nothing here can
 * ever break WooCommerce's own form:
 *  - woocommerce_login_form_end fires right before the form's closing
 *    </form> tag — a plain <button type="button"> there sits right after
 *    the form's own submit button, inside the form, same as any other field
 *    this plugin adds elsewhere; it isn't itself a <form>, so it can safely
 *    live inside one.
 *  - The popup itself DOES contain its own <form> (the widget's own
 *    phone/code steps), so it's rendered via
 *    woocommerce_after_customer_login_form instead — which fires only once
 *    the native form has already closed. A <form> nested inside another
 *    isn't valid HTML; the browser silently closes the outer one early when
 *    it hits the inner one, which is exactly what broke normal login the
 *    first time a widget was rendered inside login_form here.
 */
class MyAccountOtpPanel {

	private Shortcodes $shortcodes;

	public function __construct( Shortcodes $shortcodes ) {
		$this->shortcodes = $shortcodes;
	}

	public function register(): void {
		if ( '1' !== get_option( 'smsbd_otp_login_enabled', '0' ) ) {
			return;
		}

		add_action( 'woocommerce_login_form_end', array( $this, 'render_login_trigger' ) );
		add_action( 'woocommerce_after_customer_login_form', array( $this, 'render_modal' ) );
	}

	public function render_login_trigger(): void {
		?>
		<p class="smssbd-otp-modal-trigger-row">
			<button type="button" class="<?php echo esc_attr( $this->theme_button_class() ); ?> smssbd-otp-modal-trigger" data-smssbd-modal-open="smssbd-login-otp-modal">
				<?php esc_html_e( 'Log in with OTP', 'smsbd' ); ?>
			</button>
		</p>
		<?php
	}

	/**
	 * Same class list WooCommerce's own login submit button builds
	 * (woocommerce-button button + whatever the active theme registers via
	 * the wc_wp_theme_get_element_class_name filter) so this button picks up
	 * the theme's real button design instead of a generic default.
	 */
	private function theme_button_class(): string {
		$class = 'woocommerce-button button';

		if ( function_exists( 'wc_wp_theme_get_element_class_name' ) ) {
			$theme_class = wc_wp_theme_get_element_class_name( 'button' );

			if ( $theme_class ) {
				$class .= ' ' . $theme_class;
			}
		}

		return $class;
	}

	public function render_modal(): void {
		// Already logged in — nothing to show (My Account replaces this
		// whole section with account content for logged-in visitors).
		if ( is_user_logged_in() ) {
			return;
		}

		$widget_html = $this->shortcodes->render_login( array() );

		if ( '' === $widget_html ) {
			return;
		}
		?>
		<div id="smssbd-login-otp-modal" class="smssbd-otp-modal" hidden>
			<div class="smssbd-otp-modal-backdrop" data-smssbd-modal-close></div>
			<div class="smssbd-otp-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="smssbd-login-otp-modal-title">
				<button type="button" class="smssbd-otp-modal-close" data-smssbd-modal-close aria-label="<?php esc_attr_e( 'Close', 'smsbd' ); ?>">&times;</button>
				<h2 id="smssbd-login-otp-modal-title"><?php esc_html_e( 'Log in with OTP', 'smsbd' ); ?></h2>
				<p class="smssbd-otp-modal-subtitle"><?php esc_html_e( "We'll text you a one-time code to log in — no password needed.", 'smsbd' ); ?></p>
				<?php
				// Already-escaped widget markup from Shortcodes/the template
				// partials (same output the [smsbd_login] shortcode produces).
				echo $widget_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
		</div>
		<?php
	}
}
