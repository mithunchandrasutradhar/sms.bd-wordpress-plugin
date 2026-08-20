<?php
namespace SmsBd\Admin;

use SmsBd\Core\Capabilities;
use SmsBd\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers every wp-admin menu/submenu page the plugin exposes.
 *
 * Ownership of what actually renders on each slug is split across a few
 * classes (this one, Dashboard, and — for Templates/Logs — a concurrently
 * developed admin module) so registration is deliberately decoupled from
 * rendering via do_action() hand-off points for the pages this class does
 * not own.
 */
class Menu {

	private Plugin $plugin;
	private Settings $settings;

	public function __construct( Plugin $plugin ) {
		$this->plugin   = $plugin;
		$this->settings = $plugin->settings();
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_pages' ) );
	}

	public function add_menu_pages(): void {
		add_menu_page(
			__( 'sms.bd', 'smsbd' ),
			__( 'sms.bd', 'smsbd' ),
			Capabilities::VIEW_LOGS,
			'smsbd-dashboard',
			array( $this, 'render_dashboard' ),
			'dashicons-email-alt',
			58
		);

		add_submenu_page(
			'smsbd-dashboard',
			__( 'Dashboard', 'smsbd' ),
			__( 'Dashboard', 'smsbd' ),
			Capabilities::VIEW_LOGS,
			'smsbd-dashboard',
			array( $this, 'render_dashboard' )
		);

		add_submenu_page(
			'smsbd-dashboard',
			__( 'Send Test SMS', 'smsbd' ),
			__( 'Send SMS', 'smsbd' ),
			Capabilities::SEND_SMS,
			'smsbd-send-sms',
			array( $this, 'render_send_sms' )
		);

		add_submenu_page(
			'smsbd-dashboard',
			__( 'Templates', 'smsbd' ),
			__( 'Templates', 'smsbd' ),
			Capabilities::MANAGE_TEMPLATES,
			'smsbd-templates',
			array( $this, 'render_templates_placeholder' )
		);

		add_submenu_page(
			'smsbd-dashboard',
			__( 'OTP Settings', 'smsbd' ),
			__( 'OTP', 'smsbd' ),
			Capabilities::MANAGE_OTP,
			'smsbd-otp',
			array( $this, 'render_otp' )
		);

		if ( $this->plugin->is_woocommerce_active() ) {
			add_submenu_page(
				'smsbd-dashboard',
				__( 'WooCommerce Settings', 'smsbd' ),
				__( 'WooCommerce', 'smsbd' ),
				Capabilities::MANAGE_SETTINGS,
				'smsbd-woocommerce',
				array( $this, 'render_woocommerce' )
			);
		}

		add_submenu_page(
			'smsbd-dashboard',
			__( 'Logs', 'smsbd' ),
			__( 'Logs', 'smsbd' ),
			Capabilities::VIEW_LOGS,
			'smsbd-logs',
			array( $this, 'render_logs' )
		);

		add_submenu_page(
			'smsbd-dashboard',
			__( 'Settings', 'smsbd' ),
			__( 'Settings', 'smsbd' ),
			Capabilities::MANAGE_SETTINGS,
			'smsbd-settings',
			array( $this, 'render_settings' )
		);
	}

	public function render_dashboard(): void {
		( new Dashboard( $this->plugin ) )->render();
	}

	public function render_send_sms(): void {
		if ( ! current_user_can( Capabilities::SEND_SMS ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
		}

		Shell::start( 'send-sms' );
		require SMSBD_PATH . 'templates/admin/send-sms.php';
		Shell::end();
	}

	/**
	 * Menu registration for Templates lives here so the nav structure is in
	 * one place, but rendering is owned by the concurrently developed
	 * Templates admin module, which hooks this action.
	 */
	public function render_templates_placeholder(): void {
		if ( ! current_user_can( Capabilities::MANAGE_TEMPLATES ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
		}

		/**
		 * Fires to render the Templates admin page body.
		 */
		do_action( 'smsbd_render_templates_page' );
	}

	public function render_otp(): void {
		if ( ! current_user_can( Capabilities::MANAGE_OTP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
		}

		$settings = $this->settings;

		Shell::start( 'otp' );
		require SMSBD_PATH . 'templates/admin/otp-settings.php';
		Shell::end();
	}

	public function render_woocommerce(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
		}

		$this->maybe_handle_order_notifications_post();

		$settings = $this->settings;
		$plugin   = $this->plugin;

		Shell::start( 'woocommerce' );
		require SMSBD_PATH . 'templates/admin/woocommerce-settings.php';
		Shell::end();
	}

	/**
	 * Quick enable/disable toggles for order-status (and admin alert)
	 * notifications, direct on the WooCommerce settings screen (§3 of the
	 * "review and improve" request) — rather than needing to open each
	 * template's own editor on the Templates page just to flip one checkbox.
	 * This is a thin UI over the exact same `enabled` column the Templates
	 * page already reads/writes (SmsBd\Database\TemplatesRepository) — no
	 * parallel enable/disable system, just a faster way to reach the
	 * existing one for this specific, common task.
	 *
	 * A checkbox left unchecked for an event with NO existing template row
	 * is a no-op (nothing to disable); a custom-status checkbox that gets
	 * checked for the first time auto-creates a minimal default template
	 * (disabled-by-default admin alerts stay off unless explicitly checked
	 * here, same as the seeded defaults).
	 */
	private function maybe_handle_order_notifications_post(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['smsbd_order_notifications_nonce'] ) ) {
			return;
		}

		check_admin_referer( 'smsbd_save_order_notifications', 'smsbd_order_notifications_nonce' );

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'Permission denied.', 'smsbd' ) );
		}

		$templates = $this->plugin->templates_repository();
		$checked   = isset( $_POST['smsbd_notify'] ) && is_array( $_POST['smsbd_notify'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['smsbd_notify'] ) )
			: array();

		$all_events = \SmsBd\Integrations\WooCommerce\WooCommerceIntegration::customer_status_events()
			+ \SmsBd\Integrations\WooCommerce\WooCommerceIntegration::admin_alert_events()
			+ \SmsBd\Integrations\WooCommerce\WooCommerceIntegration::custom_status_events();

		foreach ( array_keys( $all_events ) as $event_key ) {
			$should_enable = in_array( $event_key, $checked, true );
			$template      = $templates->find_by_event( $event_key );

			if ( $template ) {
				$templates->update( (int) $template->id, array( 'enabled' => $should_enable ? 1 : 0 ) );

				continue;
			}

			// No template row exists yet for this event (typically a custom
			// order status the admin has never touched before) — only
			// create one if the admin is actively turning it on; leaving a
			// box unchecked for a nonexistent template stays a no-op.
			if ( $should_enable ) {
				$is_admin_event = 0 === strpos( $event_key, 'admin_' );

				$templates->insert(
					array(
						'name'           => $all_events[ $event_key ],
						'event'          => $event_key,
						'message'        => $is_admin_event
							? sprintf(
								/* translators: 1: event label, 2: site name */
								__( '%1$s on %2$s. Order #{order_number}.', 'smsbd' ),
								$all_events[ $event_key ],
								get_bloginfo( 'name' )
							)
							: sprintf(
								/* translators: %s: event label */
								__( 'Hi {first_name}, your order #{order_number} status: %s.', 'smsbd' ),
								$all_events[ $event_key ]
							),
						'recipient_type' => $is_admin_event ? 'admin' : 'customer',
						'enabled'        => 1,
					)
				);
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                   => 'smsbd-woocommerce',
					'notifications-updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Menu registration for Logs lives here; rendering (the WP_List_Table)
	 * is owned by the concurrently developed Logs admin module, which hooks
	 * this action.
	 */
	public function render_logs(): void {
		if ( ! current_user_can( Capabilities::VIEW_LOGS ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
		}

		/**
		 * Fires to render the Logs admin page body (list table etc).
		 */
		do_action( 'smsbd_render_logs_page' );
	}

	public function render_settings(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
		}

		$settings = $this->settings;

		Shell::start( 'settings' );
		require SMSBD_PATH . 'templates/admin/settings.php';
		Shell::end();
	}
}
