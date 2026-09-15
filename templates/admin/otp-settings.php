<?php
/**
 * Standalone OTP settings page.
 *
 * Expects a local $settings (SmsBd\Admin\Settings) variable set by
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

	<form method="post" action="options.php">
		<?php
		settings_fields( 'smsbd_settings_otp' );
		$settings->render_otp_fields();
		submit_button();
		?>
	</form>
</div>
