<?php
namespace SmsBd\Core;

use SmsBd\Admin\AjaxHandlers;
use SmsBd\Admin\Dashboard;
use SmsBd\Admin\Menu;
use SmsBd\Admin\Settings;
use SmsBd\Admin\SetupWizard;
use SmsBd\Database\Installer;
use SmsBd\Database\MessagesRepository;
use SmsBd\Database\OtpRepository;
use SmsBd\Database\TemplatesRepository;
use SmsBd\Frontend\LoginOtp;
use SmsBd\Frontend\LoginTwoFactor;
use SmsBd\Frontend\MyAccountOtpPanel;
use SmsBd\Frontend\PasswordResetOtp;
use SmsBd\Frontend\PhoneNumberLogin;
use SmsBd\Frontend\RegisterPhoneVerification;
use SmsBd\Frontend\Shortcodes;
use SmsBd\Integrations\WooCommerce\CheckoutOtp;
use SmsBd\Integrations\WooCommerce\WooCommerceIntegration;
use SmsBd\OTP\OtpService;
use SmsBd\Rest\RestController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central object graph + bootstrap. Everything else is reached from here so
 * there is exactly one instance of each service.
 */
class Plugin {

	private static ?Plugin $instance = null;

	private MessagesRepository $messages_repository;
	private OtpRepository $otp_repository;
	private TemplatesRepository $templates_repository;
	private EventRegistry $event_registry;
	private SmsService $sms_service;
	private OtpService $otp_service;
	private Settings $settings;
	private ?WooCommerceIntegration $woocommerce = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		$this->messages_repository  = new MessagesRepository();
		$this->otp_repository       = new OtpRepository();
		$this->templates_repository = new TemplatesRepository();
		$this->event_registry       = new EventRegistry();
		$this->sms_service          = new SmsService( $this->messages_repository );
		$this->otp_service          = new OtpService( $this->otp_repository, $this->sms_service, $this->templates_repository );

		$this->init_hooks();
	}

	/**
	 * Hooked to 'init' (not called directly from the constructor) because the
	 * translated event labels below use __( ..., 'smsbd' ) — evaluating them
	 * during 'plugins_loaded' (before load_textdomain() runs on 'init') trips
	 * WordPress's "textdomain loaded too early" notice.
	 */
	public function register_built_in_events(): void {
		$woo_variables = array( 'order_id', 'order_number', 'customer_name', 'first_name', 'last_name', 'phone', 'email', 'order_total', 'currency', 'payment_method', 'shipping_method', 'billing_address', 'shipping_address', 'order_status', 'order_date', 'site_name', 'site_url', 'admin_phone', 'items_count', 'coupon_code', 'customer_note' );

		foreach ( array(
			'woocommerce_new_order'        => __( 'New Order', 'smsbd' ),
			'woocommerce_order_pending'    => __( 'Order Pending Payment', 'smsbd' ),
			'woocommerce_order_processing' => __( 'Order Processing', 'smsbd' ),
			'woocommerce_order_on-hold'    => __( 'Order On Hold', 'smsbd' ),
			'woocommerce_order_completed'  => __( 'Order Completed', 'smsbd' ),
			'woocommerce_order_cancelled'  => __( 'Order Cancelled', 'smsbd' ),
			'woocommerce_order_failed'     => __( 'Order Failed', 'smsbd' ),
			'woocommerce_order_refunded'   => __( 'Order Refunded', 'smsbd' ),
			'admin_new_order'              => __( 'New Order Alert (Admin)', 'smsbd' ),
			'admin_payment_failed'         => __( 'Payment Failed Alert (Admin)', 'smsbd' ),
			'admin_order_cancelled'        => __( 'Order Cancelled Alert (Admin)', 'smsbd' ),
			'admin_refund'                 => __( 'Refund Alert (Admin)', 'smsbd' ),
		) as $key => $label ) {
			$this->event_registry->register( $key, array( 'label' => $label, 'variables' => $woo_variables ) );
		}

		$product_variables = array( 'product_name', 'product_sku', 'stock_quantity', 'product_id', 'site_name', 'site_url', 'admin_phone' );

		foreach ( array(
			'admin_low_stock'    => __( 'Low Stock Alert (Admin)', 'smsbd' ),
			'admin_out_of_stock' => __( 'Out of Stock Alert (Admin)', 'smsbd' ),
		) as $key => $label ) {
			$this->event_registry->register( $key, array( 'label' => $label, 'variables' => $product_variables ) );
		}

		$this->event_registry->register(
			'admin_new_customer',
			array(
				'label'     => __( 'New Customer Alert (Admin)', 'smsbd' ),
				'variables' => array( 'customer_name', 'first_name', 'last_name', 'email', 'phone', 'site_name', 'site_url', 'admin_phone' ),
			)
		);

		$otp_variables = array( 'otp_code', 'otp_expiry_minutes', 'site_name', 'site_url' );

		foreach ( array(
			'otp_login'          => __( 'OTP Login', 'smsbd' ),
			'otp_register'       => __( 'Registration OTP', 'smsbd' ),
			'otp_verify'         => __( 'Mobile Verification', 'smsbd' ),
			'otp_checkout'       => __( 'Checkout OTP', 'smsbd' ),
			'otp_reset_password' => __( 'Password Reset OTP', 'smsbd' ),
		) as $key => $label ) {
			$this->event_registry->register( $key, array( 'label' => $label, 'variables' => $otp_variables ) );
		}
	}

	private function init_hooks(): void {
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'init', array( $this, 'register_built_in_events' ), 5 );
		add_action( 'init', array( $this, 'maybe_register_woocommerce' ), 20 );
		add_action( 'init', array( new Shortcodes( $this->sms_service, $this->otp_service ), 'register' ) );
		add_action( 'rest_api_init', array( new RestController( $this->otp_service, $this->sms_service ), 'register_routes' ) );

		( new LoginOtp( $this->otp_service ) )->register();

		add_action( 'smsbd_daily_cleanup', array( $this, 'run_daily_cleanup' ) );

		add_filter( 'smsbd_retry_count', static fn() => (int) get_option( 'smsbd_api_retry_count', 0 ) );
		add_filter(
			'smsbd_should_send',
			static function ( $should_send ) {
				return $should_send && '0' !== get_option( 'smsbd_enabled', '1' );
			}
		);
		// A send is the only thing that actually changes the sms.bd account
		// balance, so that's the precise moment to drop the Dashboard's
		// cached copy — not a fixed timer the store owner has to wait out.
		add_action( 'smsbd_after_send', array( Dashboard::class, 'invalidate_balance_cache' ) );

		// Registered unconditionally (not inside the is_admin() block below)
		// because Settings::register() also hooks 'wp_head' to print Custom
		// CSS on the front-end — Menu, SetupWizard, and AjaxHandlers are
		// admin-only, but Settings itself needs to exist on every request.
		$this->settings = new Settings();
		$this->settings->register();

		if ( is_admin() ) {
			( new Menu( $this ) )->register();
			( new SetupWizard( $this ) )->register();
			( new AjaxHandlers( $this ) )->register();
			add_action( 'admin_notices', array( $this, 'render_dev_mode_notice' ) );
		}
	}

	/**
	 * A site-wide reminder (every wp-admin screen, not just the plugin's own
	 * settings page) that Developer Mode is silently skipping every real OTP
	 * SMS send — easy to forget after a testing session, and the cost of
	 * forgetting is customers never receiving codes they're expecting.
	 */
	public function render_dev_mode_notice(): void {
		if ( '1' !== get_option( 'smsbd_dev_mode', '0' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html__( 'sms.bd: Developer Mode is ON.', 'smsbd' ),
			esc_html__( 'No OTP SMS is being sent anywhere on this site right now — codes are shown on-screen instead. Turn this off in Settings before going live.', 'smsbd' )
		);
	}

	public function maybe_register_woocommerce(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		$this->woocommerce = new WooCommerceIntegration( $this->sms_service, $this->templates_repository );
		$this->woocommerce->register();

		( new CheckoutOtp( $this->otp_service ) )->register();
		( new LoginTwoFactor( $this->otp_service ) )->register();
		( new PhoneNumberLogin() )->register();
		( new RegisterPhoneVerification( $this->otp_service ) )->register();
		( new MyAccountOtpPanel( new Shortcodes( $this->sms_service, $this->otp_service ) ) )->register();
		( new PasswordResetOtp( $this->otp_service ) )->register();
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'smsbd', false, dirname( SMSBD_BASENAME ) . '/languages' );
	}

	public function run_daily_cleanup(): void {
		$otp_retention_days = 7;
		$this->otp_repository->delete_older_than( gmdate( 'Y-m-d H:i:s', strtotime( "-{$otp_retention_days} days" ) ) );

		$log_retention = get_option( 'smsbd_log_retention_days', '90' );

		if ( 'never' !== $log_retention ) {
			$days = max( 1, (int) $log_retention );
			$this->messages_repository->delete_older_than( gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) ) );
		}
	}

	public function is_woocommerce_active(): bool {
		return null !== $this->woocommerce;
	}

	public function sms_service(): SmsService {
		return $this->sms_service;
	}

	public function otp_service(): OtpService {
		return $this->otp_service;
	}

	public function settings(): Settings {
		return $this->settings;
	}

	public function event_registry(): EventRegistry {
		return $this->event_registry;
	}

	public function messages_repository(): MessagesRepository {
		return $this->messages_repository;
	}

	public function otp_repository(): OtpRepository {
		return $this->otp_repository;
	}

	public function templates_repository(): TemplatesRepository {
		return $this->templates_repository;
	}

	public static function activate(): void {
		Installer::install();
		Capabilities::install();

		$templates = new TemplatesRepository();
		$templates->seed_defaults();

		add_option( 'smsbd_setup_wizard_redirect', true );
		add_option( 'smsbd_default_country_code', '880' );
		add_option( 'smsbd_logging_level', Logger::MODE_ERRORS );
		add_option( 'smsbd_log_retention_days', '90' );

		if ( ! wp_next_scheduled( 'smsbd_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'smsbd_daily_cleanup' );
		}

		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'smsbd_daily_cleanup' );
		flush_rewrite_rules();
	}
}
