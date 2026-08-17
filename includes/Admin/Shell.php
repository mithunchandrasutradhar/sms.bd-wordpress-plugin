<?php
namespace SmsBd\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the shared app-shell (branded header + in-app sidebar nav) that
 * every plugin admin screen sits inside, except the Setup Wizard which stays
 * a full-page, distraction-free flow.
 */
class Shell {

	/**
	 * @param string $active One of: dashboard, send-sms, templates, otp, woocommerce, logs, settings.
	 */
	public static function start( string $active ): void {
		require SMSBD_PATH . 'templates/admin/partials/shell-start.php';
	}

	public static function end(): void {
		require SMSBD_PATH . 'templates/admin/partials/shell-end.php';
	}
}
