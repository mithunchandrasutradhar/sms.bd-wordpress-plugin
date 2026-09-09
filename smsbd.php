<?php
/**
 * Plugin Name:       sms.bd
 * Plugin URI:        https://sms.bd/
 * Description:       Connect your sms.bd account to WordPress and WooCommerce: OTP login/registration, order notifications, SMS templates, logs and a developer API.
 * Version:           1.0.3
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            sms.bd
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smsbd
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMSBD_VERSION', '1.0.3' );
define( 'SMSBD_DB_VERSION', '1.0.0' );
define( 'SMSBD_FILE', __FILE__ );
define( 'SMSBD_PATH', plugin_dir_path( __FILE__ ) );
define( 'SMSBD_URL', plugin_dir_url( __FILE__ ) );
define( 'SMSBD_BASENAME', plugin_basename( __FILE__ ) );

spl_autoload_register(
	function ( $class ) {
		$prefix = 'SmsBd\\';

		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$relative = str_replace( '\\', '/', $relative );
		$path     = SMSBD_PATH . 'includes/' . $relative . '.php';

		if ( file_exists( $path ) ) {
			require $path;
		}
	}
);

register_activation_hook( SMSBD_FILE, array( 'SmsBd\\Core\\Plugin', 'activate' ) );
register_deactivation_hook( SMSBD_FILE, array( 'SmsBd\\Core\\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'SmsBd\\Core\\Plugin', 'instance' ) );

/**
 * Access the shared SmsService instance.
 *
 * @return \SmsBd\Core\SmsService
 */
function smsbd() {
	return \SmsBd\Core\Plugin::instance()->sms_service();
}

/**
 * Register a custom SMS-triggering event so it appears in the Templates
 * editor with its own set of allowed template variables — see
 * SmsBd\Core\EventRegistry, which this proxies to.
 *
 * @param string                                  $event_key Unique event key, e.g. 'my_plugin_order_shipped'.
 * @param array{label?:string,variables?:string[]} $args      'label' (admin-facing name) and 'variables' (template placeholder names, without braces).
 */
function smsbd_register_event( string $event_key, array $args = array() ): void {
	\SmsBd\Core\Plugin::instance()->event_registry()->register( $event_key, $args );
}
