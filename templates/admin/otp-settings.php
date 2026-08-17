<?php
/**
 * Standalone OTP settings page.
 *
 * Expects local variable $settings (SmsBd\Admin\Settings) set by
 * Menu::render_otp().
 */

use SmsBd\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( Capabilities::MANAGE_OTP ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
}
?>
<div class="wrap smssbd-otp-settings">
	<h1><?php esc_html_e( 'OTP Settings', 'smsbd' ); ?></h1>

	<?php if ( isset( $_GET['settings-updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'smsbd' ); ?></p></div>
	<?php endif; ?>

	<p class="description">
		<?php esc_html_e( 'Control OTP-based login and registration, code length/expiry, and abuse-protection limits.', 'smsbd' ); ?>
	</p>

	<form method="post" action="options.php">
		<?php
		settings_fields( 'smsbd_settings_otp' );
		$settings->render_otp_fields();
		submit_button();
		?>
	</form>
</div>
