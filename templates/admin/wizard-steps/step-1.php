<?php
/**
 * Step 1 — Welcome.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h2><?php esc_html_e( 'Welcome to sms.bd', 'smsbd' ); ?></h2>
<p>
	<?php esc_html_e( 'This quick setup connects your sms.bd account and configures the essentials: your API key, sender ID, WooCommerce order notifications, and OTP login/registration.', 'smsbd' ); ?>
</p>
<p>
	<?php esc_html_e( 'It only takes a minute, and every setting here can be changed later from the plugin\'s Settings pages.', 'smsbd' ); ?>
</p>

<form method="post">
	<?php wp_nonce_field( 'smsbd_setup_step_1' ); ?>
	<input type="hidden" name="smsbd_setup_step" value="1" />
	<p><button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Get Started', 'smsbd' ); ?></button></p>
</form>
