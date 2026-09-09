<?php
/**
 * Uninstall handler.
 *
 * Only runs on genuine "Delete" from the Plugins screen, never on
 * deactivation. Only removes data if the admin explicitly opted in via
 * Settings → Security → "Delete plugin data on uninstall" (default: off).
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$delete_data = get_option( 'smsbd_delete_data_on_uninstall', '0' );

if ( '1' !== $delete_data ) {
	return;
}

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}smsbd_messages" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}smsbd_otp" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}smsbd_templates" );

$options = array(
	'smsbd_db_version',
	'smsbd_api_key',
	'smsbd_api_timeout',
	'smsbd_api_retry_count',
	'smsbd_default_sender_id',
	'smsbd_default_country_code',
	'smsbd_enabled',
	'smsbd_logging_level',
	'smsbd_log_retention_days',
	'smsbd_delete_data_on_uninstall',
	'smsbd_otp_login_enabled',
	'smsbd_register_phone_requirement',
	'smsbd_register_otp_ui_style',
	'smsbd_phone_password_login_enabled',
	'smsbd_otp_length',
	'smsbd_otp_expiry_minutes',
	'smsbd_otp_resend_cooldown_seconds',
	'smsbd_otp_max_attempts',
	'smsbd_otp_max_requests_per_phone',
	'smsbd_otp_max_requests_per_ip',
	'smsbd_otp_rate_window_minutes',
	'smsbd_otp_auto_login',
	'smsbd_dev_mode',
	'smsbd_woocommerce_enabled',
	'smsbd_admin_phone_numbers',
	'smsbd_low_balance_threshold',
	'smsbd_setup_wizard_redirect',
	'smsbd_setup_wizard_completed',
	'smsbd_last_response_time_ms',
	'smsbd_last_response_at',
	'smsbd_otp_verify_enabled',
	'smsbd_otp_password_reset_enabled',
	'smsbd_checkout_otp_enabled',
	'smsbd_checkout_require_reverify',
	'smsbd_custom_css',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

// Per-user data set by OTP login/registration (LoginTwoFactor,
// RegisterPhoneVerification) — not stored as plugin options, so the loop
// above never touches it.
// $delete_all=true removes the key for every user in one call rather than
// looping user IDs ourselves.
delete_metadata( 'user', 0, 'smsbd_phone', '', true );
delete_metadata( 'user', 0, 'smsbd_phone_verified', '', true );

wp_clear_scheduled_hook( 'smsbd_daily_cleanup' );

$admin = get_role( 'administrator' );

if ( $admin ) {
	foreach ( array( 'smsbd_manage_settings', 'smsbd_view_logs', 'smsbd_send_sms', 'smsbd_manage_templates', 'smsbd_manage_otp' ) as $cap ) {
		$admin->remove_cap( $cap );
	}
}

$shop_manager = get_role( 'shop_manager' );

if ( $shop_manager ) {
	foreach ( array( 'smsbd_view_logs', 'smsbd_send_sms', 'smsbd_manage_templates' ) as $cap ) {
		$shop_manager->remove_cap( $cap );
	}
}
