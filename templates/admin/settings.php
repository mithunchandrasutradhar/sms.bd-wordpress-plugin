<?php
/**
 * Tabbed Settings page (General / API / Security / Advanced).
 *
 * Expects a local $settings (SmsBd\Admin\Settings) variable set by
 * Menu::render_settings(). Each tab is its own registered settings group
 * (see Settings::register_settings()) rather than one shared group, so the
 * form on each tab only ever submits that tab's own fields.
 */

use SmsBd\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
}

$tabs = array(
	'general'  => array(
		'label'  => __( 'General', 'smsbd' ),
		'group'  => 'smsbd_settings_general',
		'render' => 'render_general_fields',
	),
	'api'      => array(
		'label'  => __( 'API', 'smsbd' ),
		'group'  => 'smsbd_settings_api',
		'render' => 'render_api_fields',
	),
	'security' => array(
		'label'  => __( 'Security', 'smsbd' ),
		'group'  => 'smsbd_settings_security',
		'render' => 'render_security_fields',
	),
	'advanced' => array(
		'label'  => __( 'Advanced', 'smsbd' ),
		'group'  => 'smsbd_settings_advanced',
		'render' => 'render_advanced_fields',
	),
);

$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

if ( ! isset( $tabs[ $active_tab ] ) ) {
	$active_tab = 'general';
}
?>
<div class="wrap smssbd-settings">
	<h1><?php esc_html_e( 'sms.bd Settings', 'smsbd' ); ?></h1>

	<?php if ( isset( $_GET['settings-updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'smsbd' ); ?></p></div>
	<?php endif; ?>

	<h2 class="nav-tab-wrapper">
		<?php foreach ( $tabs as $tab_key => $tab ) : ?>
			<a
				href="<?php echo esc_url( add_query_arg( array( 'page' => 'smsbd-settings', 'tab' => $tab_key ), admin_url( 'admin.php' ) ) ); ?>"
				class="nav-tab <?php echo $tab_key === $active_tab ? 'nav-tab-active' : ''; ?>"
			>
				<?php echo esc_html( $tab['label'] ); ?>
			</a>
		<?php endforeach; ?>
	</h2>

	<form method="post" action="options.php">
		<?php
		settings_fields( $tabs[ $active_tab ]['group'] );
		call_user_func( array( $settings, $tabs[ $active_tab ]['render'] ) );
		submit_button();
		?>
	</form>
</div>
