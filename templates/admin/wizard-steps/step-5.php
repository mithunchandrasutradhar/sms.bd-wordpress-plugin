<?php
/**
 * Step 5 — OTP. Both toggles are optional.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h2><?php esc_html_e( 'OTP Login & Registration', 'smsbd' ); ?></h2>
<p><?php esc_html_e( 'Optionally let visitors log in or register using a one-time SMS code instead of, or in addition to, a password.', 'smsbd' ); ?></p>

<form method="post">
	<?php wp_nonce_field( 'smsbd_setup_step_5' ); ?>
	<input type="hidden" name="smsbd_setup_step" value="5" />

	<table class="form-table smssbd-form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Login with OTP', 'smsbd' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="smsbd_otp_login_enabled" value="1" <?php checked( '1', get_option( 'smsbd_otp_login_enabled', '0' ) ); ?> />
					<?php esc_html_e( 'Allow users to log in using a one-time SMS code.', 'smsbd' ); ?>
				</label>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Registration OTP', 'smsbd' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="smsbd_otp_register_enabled" value="1" <?php checked( '1', get_option( 'smsbd_otp_register_enabled', '0' ) ); ?> />
					<?php esc_html_e( 'Require mobile number verification during registration.', 'smsbd' ); ?>
				</label>
			</td>
		</tr>
	</table>

	<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Next', 'smsbd' ); ?></button></p>
</form>
