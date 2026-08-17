<?php
/**
 * Settings page: General / API / Security / Advanced tabs.
 *
 * OTP and WooCommerce have their own standalone pages (see
 * templates/admin/otp-settings.php and woocommerce-settings.php) rather than
 * being tabs here, per the navigation structure in the spec.
 *
 * Expects local variable $settings (SmsBd\Admin\Settings) set by
 * Menu::render_settings().
 */

use SmsBd\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
}

$tabs = array(
	'general'  => __( 'General', 'smsbd' ),
	'api'      => __( 'API', 'smsbd' ),
	'security' => __( 'Security', 'smsbd' ),
	'advanced' => __( 'Advanced', 'smsbd' ),
);

$current_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';

if ( ! array_key_exists( $current_tab, $tabs ) ) {
	$current_tab = 'general';
}

$groups = array(
	'general'  => 'smsbd_settings_general',
	'api'      => 'smsbd_settings_api',
	'security' => 'smsbd_settings_security',
	'advanced' => 'smsbd_settings_advanced',
);

$render_methods = array(
	'general'  => 'render_general_fields',
	'api'      => 'render_api_fields',
	'security' => 'render_security_fields',
	'advanced' => 'render_advanced_fields',
);
?>
<div class="wrap smssbd-settings">
	<h1><?php esc_html_e( 'sms.bd Settings', 'smsbd' ); ?></h1>

	<?php if ( isset( $_GET['settings-updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'smsbd' ); ?></p></div>
	<?php endif; ?>

	<h2 class="nav-tab-wrapper">
		<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
			<a class="nav-tab <?php echo $current_tab === $tab_key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'smsbd-settings', 'tab' => $tab_key ), admin_url( 'admin.php' ) ) ); ?>">
				<?php echo esc_html( $tab_label ); ?>
			</a>
		<?php endforeach; ?>
	</h2>

	<form method="post" action="options.php" class="smssbd-settings-form">
		<?php
		settings_fields( $groups[ $current_tab ] );
		call_user_func( array( $settings, $render_methods[ $current_tab ] ) );
		submit_button();
		?>
	</form>
</div>
