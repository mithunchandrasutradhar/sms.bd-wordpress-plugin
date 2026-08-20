<?php
/**
 * Standalone WooCommerce settings page.
 *
 * Expects local variables $settings (SmsBd\Admin\Settings) and $plugin
 * (SmsBd\Core\Plugin) set by Menu::render_woocommerce().
 */

use SmsBd\Core\Capabilities;
use SmsBd\Integrations\WooCommerce\WooCommerceIntegration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
}

$templates_repo    = $plugin->templates_repository();
$customer_events   = WooCommerceIntegration::customer_status_events();
$admin_events       = WooCommerceIntegration::admin_alert_events();
$custom_events      = WooCommerceIntegration::custom_status_events();
$admin_phone_set    = '' !== trim( (string) get_option( 'smsbd_admin_phone_numbers', '' ) );

/**
 * @param string $event_key
 */
$is_enabled = static function ( string $event_key ) use ( $templates_repo ): bool {
	$template = $templates_repo->find_by_event( $event_key );

	return $template ? '1' === (string) $template->enabled : false;
};
?>
<div class="wrap smssbd-woocommerce-settings">
	<h1><?php esc_html_e( 'WooCommerce Settings', 'smsbd' ); ?></h1>

	<?php if ( isset( $_GET['settings-updated'] ) || isset( $_GET['notifications-updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'smsbd' ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="options.php">
		<?php
		settings_fields( 'smsbd_settings_woocommerce' );
		$settings->render_woocommerce_fields();
		submit_button();
		?>
	</form>

	<hr />

	<h2><?php esc_html_e( 'Order Status Notifications', 'smsbd' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Turn individual notifications on or off per order status. Editing the message text for any of these still happens on the Templates page.', 'smsbd' ); ?></p>

	<?php if ( ! $admin_phone_set ) : ?>
		<div class="notice notice-warning inline">
			<p>
				<?php
				printf(
					/* translators: %s: "Admin Phone Numbers" field label */
					esc_html__( 'No admin phone number is configured above, so none of the Admin Alerts below can be delivered yet — set at least one number in %s first.', 'smsbd' ),
					'<strong>' . esc_html__( 'Admin Phone Numbers', 'smsbd' ) . '</strong>'
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<form method="post" action="">
		<?php wp_nonce_field( 'smsbd_save_order_notifications', 'smsbd_order_notifications_nonce' ); ?>

		<h3><?php esc_html_e( 'Customer Notifications', 'smsbd' ); ?></h3>
		<table class="widefat striped smssbd-events-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Order Status', 'smsbd' ); ?></th>
					<th><?php esc_html_e( 'Send SMS', 'smsbd' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $customer_events as $event_key => $label ) : ?>
					<tr>
						<td><?php echo esc_html( $label ); ?></td>
						<td>
							<label>
								<input type="checkbox" name="smsbd_notify[]" value="<?php echo esc_attr( $event_key ); ?>" <?php checked( $is_enabled( $event_key ) ); ?> />
								<?php esc_html_e( 'Enabled', 'smsbd' ); ?>
							</label>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h3><?php esc_html_e( 'Admin Alerts', 'smsbd' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Sent to the Admin Phone Numbers configured above, not to the customer.', 'smsbd' ); ?></p>
		<table class="widefat striped smssbd-events-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Alert', 'smsbd' ); ?></th>
					<th><?php esc_html_e( 'Send SMS', 'smsbd' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $admin_events as $event_key => $label ) : ?>
					<tr>
						<td><?php echo esc_html( $label ); ?></td>
						<td>
							<label>
								<input type="checkbox" name="smsbd_notify[]" value="<?php echo esc_attr( $event_key ); ?>" <?php checked( $is_enabled( $event_key ) ); ?> />
								<?php esc_html_e( 'Enabled', 'smsbd' ); ?>
							</label>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( ! empty( $custom_events ) ) : ?>
			<h3><?php esc_html_e( 'Custom Order Statuses', 'smsbd' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Detected on this store but not built into the plugin — enabling one creates a basic default message you can refine on the Templates page.', 'smsbd' ); ?></p>
			<table class="widefat striped smssbd-events-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Order Status', 'smsbd' ); ?></th>
						<th><?php esc_html_e( 'Send SMS', 'smsbd' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $custom_events as $event_key => $label ) : ?>
						<tr>
							<td><?php echo esc_html( $label ); ?></td>
							<td>
								<label>
									<input type="checkbox" name="smsbd_notify[]" value="<?php echo esc_attr( $event_key ); ?>" <?php checked( $is_enabled( $event_key ) ); ?> />
									<?php esc_html_e( 'Enabled', 'smsbd' ); ?>
								</label>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php submit_button( __( 'Save Notification Settings', 'smsbd' ) ); ?>
	</form>

	<p class="description">
		<?php
		printf(
			/* translators: %s: "Templates" link */
			esc_html__( 'Edit message text, sender ID, or add brand-new events on the %s page.', 'smsbd' ),
			'<a href="' . esc_url( admin_url( 'admin.php?page=smsbd-templates' ) ) . '">' . esc_html__( 'Templates', 'smsbd' ) . '</a>'
		);
		?>
	</p>
</div>
