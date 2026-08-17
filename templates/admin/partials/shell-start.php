<?php
/**
 * Shared admin app-shell: custom branded header + in-app sidebar nav.
 *
 * Wraps every plugin admin screen except the Setup Wizard (which stays a
 * full-page, distraction-free flow). Included via SmsBd\Admin\Shell::start(),
 * which sets $active to one of: dashboard, send-sms, templates, otp,
 * woocommerce, logs, settings.
 *
 * @var string $active
 */

use SmsBd\API\ApiResponse;
use SmsBd\Core\Capabilities;
use SmsBd\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smssbd_plugin              = Plugin::instance();
$smssbd_woocommerce_active  = $smssbd_plugin->is_woocommerce_active();
$smssbd_api_key_configured  = '' !== (string) get_option( 'smsbd_api_key', '' );

/**
 * Sidebar connection status. Reads the same balance transient the Dashboard
 * already maintains (SmsBd\Admin\Dashboard::balance_response()) — this never
 * triggers a live API call itself, only reflects whatever was last cached,
 * per §44 (no external request on every admin page load).
 */
$smssbd_status_class = 'smssbd-shell-status--warn';
$smssbd_status_text  = __( 'API Key Missing', 'smsbd' );

if ( $smssbd_api_key_configured ) {
	$smssbd_status_text  = __( 'API Key Configured', 'smsbd' );
	$smssbd_status_class = 'smssbd-shell-status--ok';

	$smssbd_cached_balance = get_transient( 'smsbd_balance_cache' );

	if ( $smssbd_cached_balance instanceof ApiResponse ) {
		if ( $smssbd_cached_balance->success ) {
			$smssbd_status_text = __( 'API Connected', 'smsbd' );
		} else {
			$smssbd_status_text  = __( 'API Disconnected', 'smsbd' );
			$smssbd_status_class = 'smssbd-shell-status--danger';
		}
	}
}

$smssbd_nav_items = array(
	'dashboard'   => array(
		'label' => __( 'Dashboard', 'smsbd' ),
		'icon'  => 'dashboard',
		'page'  => 'smsbd-dashboard',
		'cap'   => Capabilities::VIEW_LOGS,
	),
	'send-sms'    => array(
		'label' => __( 'Send SMS', 'smsbd' ),
		'icon'  => 'email-alt',
		'page'  => 'smsbd-send-sms',
		'cap'   => Capabilities::SEND_SMS,
	),
	'templates'   => array(
		'label' => __( 'Templates', 'smsbd' ),
		'icon'  => 'media-text',
		'page'  => 'smsbd-templates',
		'cap'   => Capabilities::MANAGE_TEMPLATES,
	),
	'otp'         => array(
		'label' => __( 'OTP', 'smsbd' ),
		'icon'  => 'shield',
		'page'  => 'smsbd-otp',
		'cap'   => Capabilities::MANAGE_OTP,
	),
	'woocommerce' => array(
		'label'        => __( 'WooCommerce', 'smsbd' ),
		'icon'         => 'cart',
		'page'         => 'smsbd-woocommerce',
		'cap'          => Capabilities::MANAGE_SETTINGS,
		'requires_wc'  => true,
	),
	'logs'        => array(
		'label' => __( 'Logs', 'smsbd' ),
		'icon'  => 'list-view',
		'page'  => 'smsbd-logs',
		'cap'   => Capabilities::VIEW_LOGS,
	),
	'settings'    => array(
		'label' => __( 'Settings', 'smsbd' ),
		'icon'  => 'admin-generic',
		'page'  => 'smsbd-settings',
		'cap'   => Capabilities::MANAGE_SETTINGS,
	),
);
?>
<div class="smssbd-shell">
	<header class="smssbd-shell-header">
		<a class="smssbd-shell-brand" href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-dashboard' ) ); ?>">
			<img
				class="smssbd-shell-logo smssbd-shell-logo--light"
				src="<?php echo esc_url( SMSBD_URL . 'assets/images/logo-full.png' ); ?>"
				alt="<?php esc_attr_e( 'sms.bd', 'smsbd' ); ?>"
				height="36"
			/>
			<img
				class="smssbd-shell-logo smssbd-shell-logo--dark"
				src="<?php echo esc_url( SMSBD_URL . 'assets/images/logo-full-dark.png' ); ?>"
				alt="<?php esc_attr_e( 'sms.bd', 'smsbd' ); ?>"
				height="36"
			/>
		</a>

		<div class="smssbd-shell-header-actions">
			<a class="smssbd-shell-icon-btn" href="https://sms.bd/api" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e( 'Documentation', 'smsbd' ); ?>">
				<span class="dashicons dashicons-book-alt" aria-hidden="true"></span>
				<span class="screen-reader-text"><?php esc_html_e( 'Documentation', 'smsbd' ); ?></span>
			</a>
			<a class="smssbd-shell-icon-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-logs' ) ); ?>" title="<?php esc_attr_e( 'Recent activity', 'smsbd' ); ?>">
				<span class="dashicons dashicons-bell" aria-hidden="true"></span>
				<span class="screen-reader-text"><?php esc_html_e( 'Recent activity', 'smsbd' ); ?></span>
			</a>
			<button type="button" class="smssbd-shell-icon-btn" id="smssbd-theme-toggle" aria-pressed="false" title="<?php esc_attr_e( 'Toggle dark mode', 'smsbd' ); ?>">
				<svg class="smssbd-icon-moon" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20.5 14.5A8.5 8.5 0 1 1 9.5 3.5a7 7 0 0 0 11 11Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
				<span class="screen-reader-text"><?php esc_html_e( 'Toggle dark mode', 'smsbd' ); ?></span>
			</button>
		</div>
	</header>

	<div class="smssbd-shell-body">
		<nav class="smssbd-shell-sidebar" aria-label="<?php esc_attr_e( 'sms.bd navigation', 'smsbd' ); ?>">
			<ul>
				<?php foreach ( $smssbd_nav_items as $smssbd_key => $smssbd_item ) : ?>
					<?php
					if ( ! empty( $smssbd_item['requires_wc'] ) && ! $smssbd_woocommerce_active ) {
						continue;
					}

					if ( ! current_user_can( $smssbd_item['cap'] ) ) {
						continue;
					}
					?>
					<li>
						<a
							href="<?php echo esc_url( admin_url( 'admin.php?page=' . $smssbd_item['page'] ) ); ?>"
							class="<?php echo $smssbd_key === $active ? 'smssbd-shell-nav-active' : ''; ?>"
							<?php echo $smssbd_key === $active ? 'aria-current="page"' : ''; ?>
						>
							<span class="dashicons dashicons-<?php echo esc_attr( $smssbd_item['icon'] ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( $smssbd_item['label'] ); ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>

			<div class="smssbd-shell-sidebar-footer">
				<a href="https://sms.bd/api" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'smsbd' ); ?></a>
				<span class="smssbd-shell-status <?php echo esc_attr( $smssbd_status_class ); ?>">
					<?php echo esc_html( $smssbd_status_text ); ?>
				</span>
			</div>
		</nav>

		<main class="smssbd-shell-main">
