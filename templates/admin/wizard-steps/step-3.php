<?php
/**
 * Step 3 — Sender ID.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h2><?php esc_html_e( 'Choose a Default Sender ID', 'smsbd' ); ?></h2>
<p><?php esc_html_e( 'This is used whenever a template or send call does not specify its own Sender ID.', 'smsbd' ); ?></p>

<form method="post">
	<?php wp_nonce_field( 'smsbd_setup_step_3' ); ?>
	<input type="hidden" name="smsbd_setup_step" value="3" />

	<table class="form-table smssbd-form-table" role="presentation">
		<tr>
			<th scope="row"><label for="smsbd_default_sender_id"><?php esc_html_e( 'Default Sender ID', 'smsbd' ); ?></label></th>
			<td><input type="text" id="smsbd_default_sender_id" name="smsbd_default_sender_id" class="regular-text" value="<?php echo esc_attr( get_option( 'smsbd_default_sender_id', '' ) ); ?>" /></td>
		</tr>
	</table>

	<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Next', 'smsbd' ); ?></button></p>
</form>
