<?php
namespace SmsBd\Admin;

use SmsBd\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * First-activation onboarding wizard (§22): Welcome, API Connection, Sender
 * ID, WooCommerce (auto-skipped when WooCommerce is absent), OTP, Test SMS,
 * Complete.
 *
 * The page is registered as a hidden submenu (null parent, empty menu title)
 * so it's reachable by URL but doesn't clutter the visible nav.
 */
class SetupWizard {

	private const TOTAL_STEPS = 7;

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'admin_menu', array( $this, 'add_hidden_page' ) );
	}

	public function maybe_redirect(): void {
		if ( ! get_option( 'smsbd_setup_wizard_redirect' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['page'] ) && 'smsbd-setup' === $_GET['page'] ) {
			return;
		}

		if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		delete_option( 'smsbd_setup_wizard_redirect' );
		wp_safe_redirect( admin_url( 'admin.php?page=smsbd-setup' ) );
		exit;
	}

	public function add_hidden_page(): void {
		// Parented to 'options.php' (never rendered as a visible menu) rather than
		// null: null-parented pages aren't registered in $submenu at all, which
		// makes core's get_admin_page_title() return null and trip a
		// strip_tags(null) deprecation notice in wp-admin/admin-header.php.
		$hook = add_submenu_page( 'options.php', __( 'Setup Wizard', 'smsbd' ), __( 'Setup Wizard', 'smsbd' ), 'manage_options', 'smsbd-setup', array( $this, 'render' ) );

		if ( $hook ) {
			// Runs before any page chrome is output, so redirects here are safe.
			add_action( "load-{$hook}", array( $this, 'handle_request' ) );
		}
	}

	public function handle_request(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['smsbd_setup_step'] ) ) {
			$step = $this->clamp_step( (int) $_POST['smsbd_setup_step'] );

			check_admin_referer( 'smsbd_setup_step_' . $step );

			$this->save_step( $step );

			$next = $this->next_step( $step );

			wp_safe_redirect( add_query_arg( array( 'page' => 'smsbd-setup', 'step' => $next ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// Direct-navigation guard: never render a form for an unavailable feature.
		$step = $this->current_step();

		if ( 4 === $step && ! $this->plugin->is_woocommerce_active() ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'smsbd-setup', 'step' => 5 ), admin_url( 'admin.php' ) ) );
			exit;
		}
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
		}

		$step        = $this->current_step();
		$total_steps = self::TOTAL_STEPS;
		$plugin      = $this->plugin;

		if ( self::TOTAL_STEPS === $step ) {
			update_option( 'smsbd_setup_wizard_completed', 1 );
		}

		require SMSBD_PATH . 'templates/admin/setup-wizard.php';
	}

	private function current_step(): int {
		$step = isset( $_GET['step'] ) ? (int) $_GET['step'] : 1;

		return $this->clamp_step( $step ?: 1 );
	}

	private function clamp_step( int $step ): int {
		return max( 1, min( self::TOTAL_STEPS, $step ) );
	}

	private function next_step( int $current ): int {
		$next = $current + 1;

		if ( 4 === $next && ! $this->plugin->is_woocommerce_active() ) {
			$next = 5;
		}

		return $this->clamp_step( $next );
	}

	private function save_step( int $step ): void {
		switch ( $step ) {
			case 2:
				$key = isset( $_POST['smsbd_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_api_key'] ) ) : '';

				if ( '' !== trim( $key ) ) {
					update_option( 'smsbd_api_key', $key );
				}
				break;

			case 3:
				$sender_id = isset( $_POST['smsbd_default_sender_id'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_default_sender_id'] ) ) : '';
				update_option( 'smsbd_default_sender_id', $sender_id );
				break;

			case 4:
				if ( $this->plugin->is_woocommerce_active() ) {
					update_option( 'smsbd_woocommerce_enabled', empty( $_POST['smsbd_woocommerce_enabled'] ) ? '0' : '1' );
				}
				break;

			case 5:
				update_option( 'smsbd_otp_login_enabled', empty( $_POST['smsbd_otp_login_enabled'] ) ? '0' : '1' );

				$requirement = isset( $_POST['smsbd_register_phone_requirement'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_register_phone_requirement'] ) ) : 'off';
				update_option( 'smsbd_register_phone_requirement', in_array( $requirement, array( 'optional', 'required' ), true ) ? $requirement : 'off' );
				break;

			default:
				// Steps 1 (Welcome), 6 (Test SMS — sending is a separate AJAX
				// action) and 7 (Complete) have nothing to persist here.
				break;
		}
	}
}
