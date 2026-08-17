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

		$settings = $this->settings;
		$plugin   = $this->plugin;

		Shell::start( 'woocommerce' );
		require SMSBD_PATH . 'templates/admin/woocommerce-settings.php';
		Shell::end();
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
