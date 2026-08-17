<?php
namespace SmsBd\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom capabilities so plugin access isn't gated solely on manage_options.
 */
class Capabilities {

	const MANAGE_SETTINGS  = 'smsbd_manage_settings';
	const VIEW_LOGS        = 'smsbd_view_logs';
	const SEND_SMS         = 'smsbd_send_sms';
	const MANAGE_TEMPLATES = 'smsbd_manage_templates';
	const MANAGE_OTP       = 'smsbd_manage_otp';

	public static function all(): array {
		return array( self::MANAGE_SETTINGS, self::VIEW_LOGS, self::SEND_SMS, self::MANAGE_TEMPLATES, self::MANAGE_OTP );
	}

	/**
	 * Grant all plugin capabilities to Administrator on activation.
	 * Shop Manager receives the day-to-day operational subset.
	 */
	public static function install(): void {
		$admin = get_role( 'administrator' );

		if ( $admin ) {
			foreach ( self::all() as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		$shop_manager = get_role( 'shop_manager' );

		if ( $shop_manager ) {
			foreach ( array( self::VIEW_LOGS, self::SEND_SMS, self::MANAGE_TEMPLATES ) as $cap ) {
				$shop_manager->add_cap( $cap );
			}
		}
	}
}
