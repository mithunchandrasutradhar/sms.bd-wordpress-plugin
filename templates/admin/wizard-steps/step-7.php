<?php
/**
 * Step 7 — Complete. Configuration summary.
 *
 * SmsBd\Admin\SetupWizard::render() has already marked
 * smsbd_setup_wizard_completed = 1 by the time this partial is required.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$api_key_configured   = '' !== (string) get_option( 'smsbd_api_key', '' );
$sender_id            = (string) get_option( 'smsbd_default_sender_id', '' );
$woocommerce_enabled  = '1' === (string) get_option( 'smsbd_woocommerce_enabled', '1' );
$otp_login_enabled       = '1' === (string) get_option( 'smsbd_otp_login_enabled', '0' );
$register_phone_labels   = array(
	'off'      => __( 'Off', 'smsbd' ),
	'optional' => __( 'Optional', 'smsbd' ),
	'required' => __( 'Required', 'smsbd' ),
);
$register_phone_requirement = (string) get_option( 'smsbd_register_phone_requirement', 'off' );

$yes = __( 'Yes', 'smsbd' );
$no  = __( 'No', 'smsbd' );
?>
<h2><?php esc_html_e( "You're All Set", 'smsbd' ); ?></h2>
<p><?php esc_html_e( 'Here is a summary of your configuration. You can change any of this later from the plugin\'s Settings pages.', 'smsbd' ); ?></p>

<table class="widefat striped smssbd-wizard-summary">
	<tbody>
		<tr>
			<td><?php esc_html_e( 'API Key Configured', 'smsbd' ); ?></td>
			<td><?php echo $api_key_configured ? esc_html( $yes ) : esc_html( $no ); ?></td>
		</tr>
		<tr>
			<td><?php esc_html_e( 'Default Sender ID', 'smsbd' ); ?></td>
			<td><?php echo '' !== $sender_id ? esc_html( $sender_id ) : esc_html__( 'Not set', 'smsbd' ); ?></td>
		</tr>
		<?php if ( $plugin->is_woocommerce_active() ) : ?>
			<tr>
				<td><?php esc_html_e( 'WooCommerce Notifications Enabled', 'smsbd' ); ?></td>
				<td><?php echo $woocommerce_enabled ? esc_html( $yes ) : esc_html( $no ); ?></td>
			</tr>
		<?php endif; ?>
		<tr>
			<td><?php esc_html_e( 'OTP Login Enabled', 'smsbd' ); ?></td>
			<td><?php echo $otp_login_enabled ? esc_html( $yes ) : esc_html( $no ); ?></td>
		</tr>
		<tr>
			<td><?php esc_html_e( 'Mobile Number on Registration Form', 'smsbd' ); ?></td>
			<td><?php echo esc_html( $register_phone_labels[ $register_phone_requirement ] ?? $register_phone_labels['off'] ); ?></td>
		</tr>
	</tbody>
</table>

<p>
	<a class="button button-primary button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-dashboard' ) ); ?>"><?php esc_html_e( 'Go to Dashboard', 'smsbd' ); ?></a>
</p>
