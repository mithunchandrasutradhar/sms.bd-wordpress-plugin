<?php
namespace SmsBd\Admin;

use SmsBd\API\ApiResponse;
use SmsBd\Core\Capabilities;
use SmsBd\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard screen: stat cards, quick actions, system health.
 *
 * Per §44, the sms.bd balance is never fetched live on every page load — it
 * is cached in a transient and only refreshed on demand.
 */
class Dashboard {

	private const BALANCE_TRANSIENT = 'smsbd_balance_cache';
	private const BALANCE_TTL       = 5 * MINUTE_IN_SECONDS;

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::VIEW_LOGS ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
		}

		$period      = $this->current_period();
		$since_mysql = $this->since_for_period( $period );
		$counts      = $this->plugin->messages_repository()->dashboard_counts( $since_mysql );
		$balance     = $this->balance_response();

		$api_status_connected = $balance->success;
		$woocommerce_active   = $this->plugin->is_woocommerce_active();

		$system_health = array(
			'api_connection'  => $api_status_connected ? __( 'Connected', 'smsbd' ) : __( 'Disconnected', 'smsbd' ),
			'wp_version'      => get_bloginfo( 'version' ),
			'php_version'     => PHP_VERSION,
			'woocommerce'     => $this->plugin->is_woocommerce_active() ? __( 'Active', 'smsbd' ) : __( 'Not installed', 'smsbd' ),
			'cron'            => wp_next_scheduled( 'smsbd_daily_cleanup' ) ? __( 'Scheduled', 'smsbd' ) : __( 'Not scheduled', 'smsbd' ),
			'rest_api'        => __( 'Available', 'smsbd' ),
			'ssl'             => is_ssl() ? __( 'Enabled', 'smsbd' ) : __( 'Not enabled', 'smsbd' ),
			'queue'           => __( 'Immediate (synchronous)', 'smsbd' ),
		);

		$low_balance_threshold = (int) get_option( 'smsbd_low_balance_threshold', 100 );
		$api_key_configured    = '' !== (string) get_option( 'smsbd_api_key', '' );

		$show_low_balance_notice = $balance->success && null !== $balance->charge && is_numeric( $balance->charge ) && (float) $balance->charge < $low_balance_threshold;
		$show_missing_key_notice = ! $api_key_configured;

		$is_empty_period = 0 === (int) $counts['total_sent'];

		Shell::start( 'dashboard' );
		require SMSBD_PATH . 'templates/admin/dashboard.php';
		Shell::end();
	}

	private function current_period(): string {
		$period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : 'today';

		return in_array( $period, array( 'today', '7days', '30days' ), true ) ? $period : 'today';
	}

	private function since_for_period( string $period ): string {
		switch ( $period ) {
			case 'today':
				return gmdate( 'Y-m-d 00:00:00' );
			case '30days':
				return gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
			case '7days':
			default:
				return gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) );
		}
	}

	/**
	 * Hooked to 'smsbd_after_send' (Plugin::init_hooks()) so the cached
	 * balance is dropped the moment it's actually known to be stale — right
	 * after a send that would have charged it — rather than only on its own
	 * blind 5-minute TTL or a manually-clicked Refresh link. Without this, a
	 * store owner sending a test message and immediately checking the
	 * Dashboard would see their pre-send balance for up to 5 more minutes.
	 */
	public static function invalidate_balance_cache(): void {
		delete_transient( self::BALANCE_TRANSIENT );
	}

	private function balance_response(): ApiResponse {
		$force_refresh = isset( $_GET['refresh_balance'] );

		if ( ! $force_refresh ) {
			$cached = get_transient( self::BALANCE_TRANSIENT );

			if ( $cached instanceof ApiResponse ) {
				return $cached;
			}
		}

		$response = $this->plugin->sms_service()->get_balance();

		set_transient( self::BALANCE_TRANSIENT, $response, self::BALANCE_TTL );

		return $response;
	}
}
