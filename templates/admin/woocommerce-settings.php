<?php
/**
 * Standalone WooCommerce settings page.
 *
 * Expects local variables $settings (SmsBd\Admin\Settings) and $plugin
 * (SmsBd\Core\Plugin) set by Menu::render_woocommerce().
 */

use SmsBd\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
}

$events = array();

foreach ( $plugin->event_registry()->all() as $event_key => $event ) {
	if ( 0 === strpos( $event_key, 'woocommerce_' ) || 0 === strpos( $event_key, 'admin_' ) ) {
		$events[ $event_key ] = $event['label'];
	}
}
?>
<div class="wrap smssbd-woocommerce-settings">
	<h1><?php esc_html_e( 'WooCommerce Settings', 'smsbd' ); ?></h1>

	<?php if ( isset( $_GET['settings-updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'smsbd' ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="options.php">
		<?php
		settings_fields( 'smsbd_settings_woocommerce' );
		$settings->render_woocommerce_fields();
		submit_button();
		?>
	</form>

	<h2><?php esc_html_e( 'Registered Order Events', 'smsbd' ); ?></h2>
	<p class="description">
		<?php
		printf(
			/* translators: %s: "Templates" link */
			esc_html__( 'Enabling/disabling individual notifications and editing their message text happens on the %s page.', 'smsbd' ),
			'<a href="' . esc_url( admin_url( 'admin.php?page=smsbd-templates' ) ) . '">' . esc_html__( 'Templates', 'smsbd' ) . '</a>'
		);
		?>
	</p>

	<?php if ( empty( $events ) ) : ?>
		<p><?php esc_html_e( 'No WooCommerce order events are registered.', 'smsbd' ); ?></p>
	<?php else : ?>
		<table class="widefat striped smssbd-events-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Event', 'smsbd' ); ?></th>
					<th><?php esc_html_e( 'Key', 'smsbd' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $events as $event_key => $label ) : ?>
					<tr>
						<td><?php echo esc_html( $label ); ?></td>
						<td><code><?php echo esc_html( $event_key ); ?></code></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
