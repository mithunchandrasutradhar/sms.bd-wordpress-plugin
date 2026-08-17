<?php
/**
 * Dashboard view partial.
 *
 * Expects local variables set by SmsBd\Admin\Dashboard::render():
 * $period, $counts, $balance, $api_status_connected, $system_health,
 * $low_balance_threshold, $api_key_configured, $show_low_balance_notice,
 * $show_missing_key_notice, $is_empty_period.
 */

use SmsBd\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$base_url = admin_url( 'admin.php?page=smsbd-dashboard' );
?>
<div class="wrap smssbd-dashboard">
	<h1><?php esc_html_e( 'Dashboard', 'smsbd' ); ?></h1>

	<?php if ( $show_missing_key_notice ) : ?>
		<div class="notice notice-warning smssbd-notice">
			<p>
				<?php esc_html_e( 'No sms.bd API key is configured yet.', 'smsbd' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-settings&tab=api' ) ); ?>"><?php esc_html_e( 'Add your API key', 'smsbd' ); ?></a>
			</p>
		</div>
	<?php elseif ( $show_low_balance_notice ) : ?>
		<div class="notice notice-warning smssbd-notice">
			<p>
				<?php
				printf(
					/* translators: 1: current balance, 2: configured threshold */
					esc_html__( 'Your sms.bd balance (%1$s) is below your low-balance threshold (%2$s).', 'smsbd' ),
					esc_html( (string) $balance->charge ),
					esc_html( (string) $low_balance_threshold )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<h2 class="nav-tab-wrapper smssbd-period-tabs">
		<a class="nav-tab <?php echo 'today' === $period ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'period', 'today', $base_url ) ); ?>"><?php esc_html_e( 'Today', 'smsbd' ); ?></a>
		<a class="nav-tab <?php echo '7days' === $period ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'period', '7days', $base_url ) ); ?>"><?php esc_html_e( '7 Days', 'smsbd' ); ?></a>
		<a class="nav-tab <?php echo '30days' === $period ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'period', '30days', $base_url ) ); ?>"><?php esc_html_e( '30 Days', 'smsbd' ); ?></a>
	</h2>

	<?php if ( $is_empty_period ) : ?>
		<div class="smssbd-empty-state">
			<p><?php esc_html_e( 'No SMS activity yet. Send a test message to get started.', 'smsbd' ); ?></p>
			<?php if ( current_user_can( Capabilities::SEND_SMS ) ) : ?>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-send-sms' ) ); ?>"><?php esc_html_e( 'Send Test SMS', 'smsbd' ); ?></a>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<div class="smssbd-stat-cards">
		<div class="smssbd-stat-card">
			<span class="smssbd-stat-card-label"><?php esc_html_e( 'SMS Balance', 'smsbd' ); ?></span>
			<span class="smssbd-stat-card-value">
				<?php echo $balance->success ? esc_html( (string) $balance->charge ) : esc_html__( 'Unavailable', 'smsbd' ); ?>
			</span>
			<?php if ( ! $balance->success ) : ?>
				<span class="smssbd-stat-card-note"><?php echo esc_html( $balance->message ); ?></span>
			<?php endif; ?>
			<a class="smssbd-refresh-link" href="<?php echo esc_url( add_query_arg( 'refresh_balance', '1', $base_url . '&period=' . $period ) ); ?>"><?php esc_html_e( 'Refresh', 'smsbd' ); ?></a>
		</div>

		<div class="smssbd-stat-card">
			<span class="smssbd-stat-card-label"><?php esc_html_e( 'Messages Sent', 'smsbd' ); ?></span>
			<span class="smssbd-stat-card-value"><?php echo esc_html( number_format_i18n( $counts['total_sent'] ) ); ?></span>
		</div>

		<div class="smssbd-stat-card">
			<span class="smssbd-stat-card-label"><?php esc_html_e( 'Messages Delivered', 'smsbd' ); ?></span>
			<span class="smssbd-stat-card-value"><?php echo esc_html( number_format_i18n( $counts['delivered'] ) ); ?></span>
		</div>

		<div class="smssbd-stat-card">
			<span class="smssbd-stat-card-label"><?php esc_html_e( 'Messages Failed', 'smsbd' ); ?></span>
			<span class="smssbd-stat-card-value"><?php echo esc_html( number_format_i18n( $counts['failed'] ) ); ?></span>
		</div>

		<div class="smssbd-stat-card">
			<span class="smssbd-stat-card-label"><?php esc_html_e( 'OTP Sent', 'smsbd' ); ?></span>
			<span class="smssbd-stat-card-value"><?php echo esc_html( number_format_i18n( $counts['otp_sent'] ) ); ?></span>
		</div>

		<div class="smssbd-stat-card">
			<span class="smssbd-stat-card-label"><?php esc_html_e( 'WooCommerce Notifications', 'smsbd' ); ?></span>
			<span class="smssbd-stat-card-value"><?php echo esc_html( number_format_i18n( $counts['woocommerce'] ) ); ?></span>
		</div>

	</div>

	<div class="smssbd-dashboard-columns">
		<div class="smssbd-quick-actions">
			<h2><?php esc_html_e( 'Quick Actions', 'smsbd' ); ?></h2>
			<ul>
				<?php if ( current_user_can( Capabilities::SEND_SMS ) ) : ?>
					<li><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-send-sms' ) ); ?>"><?php esc_html_e( 'Send Test SMS', 'smsbd' ); ?></a></li>
				<?php endif; ?>
				<?php if ( current_user_can( Capabilities::MANAGE_OTP ) ) : ?>
					<li><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-otp' ) ); ?>"><?php esc_html_e( 'Configure OTP', 'smsbd' ); ?></a></li>
				<?php endif; ?>
				<?php if ( current_user_can( Capabilities::MANAGE_SETTINGS ) && $woocommerce_active ) : ?>
					<li><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-woocommerce' ) ); ?>"><?php esc_html_e( 'Configure WooCommerce', 'smsbd' ); ?></a></li>
				<?php endif; ?>
				<?php if ( current_user_can( Capabilities::MANAGE_TEMPLATES ) ) : ?>
					<li><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-templates' ) ); ?>"><?php esc_html_e( 'Manage Templates', 'smsbd' ); ?></a></li>
				<?php endif; ?>
				<li><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-logs' ) ); ?>"><?php esc_html_e( 'View Logs', 'smsbd' ); ?></a></li>
				<li><a class="button" href="<?php echo esc_url( add_query_arg( 'refresh_balance', '1', $base_url . '&period=' . $period ) ); ?>"><?php esc_html_e( 'Check Balance', 'smsbd' ); ?></a></li>
				<li><a class="button" href="https://sms.bd/api" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'smsbd' ); ?></a></li>
			</ul>
		</div>

		<div class="smssbd-system-health">
			<h2><?php esc_html_e( 'System Health', 'smsbd' ); ?></h2>
			<table class="widefat striped">
				<tbody>
					<tr><td><?php esc_html_e( 'API Connection', 'smsbd' ); ?></td><td><?php echo esc_html( $system_health['api_connection'] ); ?></td></tr>
					<tr><td><?php esc_html_e( 'WordPress Version', 'smsbd' ); ?></td><td><?php echo esc_html( $system_health['wp_version'] ); ?></td></tr>
					<tr><td><?php esc_html_e( 'PHP Version', 'smsbd' ); ?></td><td><?php echo esc_html( $system_health['php_version'] ); ?></td></tr>
					<tr><td><?php esc_html_e( 'WooCommerce', 'smsbd' ); ?></td><td><?php echo esc_html( $system_health['woocommerce'] ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Cron Status', 'smsbd' ); ?></td><td><?php echo esc_html( $system_health['cron'] ); ?></td></tr>
					<tr><td><?php esc_html_e( 'REST API', 'smsbd' ); ?></td><td><?php echo esc_html( $system_health['rest_api'] ); ?></td></tr>
					<tr><td><?php esc_html_e( 'SSL / HTTPS', 'smsbd' ); ?></td><td><?php echo esc_html( $system_health['ssl'] ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Background Queue', 'smsbd' ); ?></td><td><?php echo esc_html( $system_health['queue'] ); ?></td></tr>
				</tbody>
			</table>
		</div>
	</div>
</div>
