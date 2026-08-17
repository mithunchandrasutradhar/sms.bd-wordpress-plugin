<?php
/**
 * Step 4 — WooCommerce.
 *
 * Only ever reached when WooCommerce is active — SmsBd\Admin\SetupWizard
 * auto-redirects past this step otherwise.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h2><?php esc_html_e( 'WooCommerce Integration', 'smsbd' ); ?></h2>
<p><?php esc_html_e( 'WooCommerce was detected on this site. You can send SMS notifications for order events like new orders, processing, completed, and more.', 'smsbd' ); ?></p>

<form method="post">
	<?php wp_nonce_field( 'smsbd_setup_step_4' ); ?>
	<input type="hidden" name="smsbd_setup_step" value="4" />

	<table class="form-table smssbd-form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Enable WooCommerce Notifications', 'smsbd' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="smsbd_woocommerce_enabled" value="1" <?php checked( '1', get_option( 'smsbd_woocommerce_enabled', '1' ) ); ?> />
					<?php esc_html_e( 'Send SMS notifications for WooCommerce order events.', 'smsbd' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'Which specific events are enabled, and their message text, can be fine-tuned afterward on the Templates page.', 'smsbd' ); ?></p>
			</td>
		</tr>
	</table>

	<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Next', 'smsbd' ); ?></button></p>
</form>
