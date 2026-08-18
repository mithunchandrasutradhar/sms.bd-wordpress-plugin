<?php
namespace SmsBd\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a "Log in with OTP" / "Register with OTP" button right after
 * WooCommerce's native My Account login/register submit buttons — clicking
 * either opens a popup containing the exact same [smsbd_login]/
 * [smsbd_register] widget and REST endpoints the shortcodes use elsewhere,
 * so there is exactly one implementation of the phone-login/registration
 * UI and behavior no matter where it's shown.
 *
 * Three separate, purely additive hook points, chosen so nothing here can
 * ever break WooCommerce's own forms:
 *  - woocommerce_login_form_end / woocommerce_register_form_end fire right
 *    before each form's closing </form> tag — a plain <button type="button">
 *    there sits right after that form's own submit button, inside the form,
 *    same as any other field this plugin adds elsewhere; it isn't itself a
 *    <form>, so it can safely live inside one.
 *  - The two popups themselves DO each contain their own <form> (the
 *    widget's own phone/code steps), so they're rendered via
 *    woocommerce_after_customer_login_form instead — which fires only once
 *    both native forms have already closed. A <form> nested inside another
 *    isn't valid HTML; the browser silently closes the outer one early when
 *    it hits the inner one, which is exactly what broke normal login the
 *    first time a widget was rendered inside login_form/register_form here.
 */
class MyAccountOtpPanel {

	private Shortcodes $shortcodes;

	public function __construct( Shortcodes $shortcodes ) {
		$this->shortcodes = $shortcodes;
	}

	public function register(): void {
		$login_enabled    = '1' === get_option( 'smsbd_otp_login_enabled', '0' );
		$register_enabled = '1' === get_option( 'smsbd_otp_register_enabled', '0' );

		if ( ! $login_enabled && ! $register_enabled ) {
			return;
		}

		if ( $login_enabled ) {
			add_action( 'woocommerce_login_form_end', array( $this, 'render_login_trigger' ) );
		}

		if ( $register_enabled ) {
			add_action( 'woocommerce_register_form_end', array( $this, 'render_register_trigger' ) );
		}

		add_action( 'woocommerce_after_customer_login_form', array( $this, 'render_modals' ) );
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

	public function render_register_trigger(): void {
		?>
		<p class="smssbd-otp-modal-trigger-row">
			<button type="button" class="<?php echo esc_attr( $this->theme_button_class() ); ?> smssbd-otp-modal-trigger" data-smssbd-modal-open="smssbd-register-otp-modal">
				<?php esc_html_e( 'Register with OTP', 'smsbd' ); ?>
			</button>
		</p>
		<?php
	}

	/**
	 * Same class list WooCommerce's own login/register submit buttons build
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

	public function render_modals(): void {
		// Already logged in — nothing to show (My Account replaces this
		// whole section with account content for logged-in visitors).
		if ( is_user_logged_in() ) {
			return;
		}

		if ( '1' === get_option( 'smsbd_otp_login_enabled', '0' ) ) {
			$this->render_modal( 'smssbd-login-otp-modal', __( 'Log in with OTP', 'smsbd' ), $this->shortcodes->render_login( array() ) );
		}

		if ( '1' === get_option( 'smsbd_otp_register_enabled', '0' ) ) {
			$this->render_modal( 'smssbd-register-otp-modal', __( 'Register with OTP', 'smsbd' ), $this->shortcodes->render_register( array() ) );
		}
	}

	private function render_modal( string $id, string $title, string $widget_html ): void {
		if ( '' === $widget_html ) {
			return;
		}
		?>
		<div id="<?php echo esc_attr( $id ); ?>" class="smssbd-otp-modal" hidden>
			<div class="smssbd-otp-modal-backdrop" data-smssbd-modal-close></div>
			<div class="smssbd-otp-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $id ); ?>-title">
				<button type="button" class="smssbd-otp-modal-close" data-smssbd-modal-close aria-label="<?php esc_attr_e( 'Close', 'smsbd' ); ?>">&times;</button>
				<h2 id="<?php echo esc_attr( $id ); ?>-title"><?php echo esc_html( $title ); ?></h2>
				<?php
				// Already-escaped widget markup from Shortcodes/the template
				// partials (same output the [smsbd_login]/[smsbd_register]
				// shortcodes produce).
				echo $widget_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
		</div>
		<?php
	}
}
