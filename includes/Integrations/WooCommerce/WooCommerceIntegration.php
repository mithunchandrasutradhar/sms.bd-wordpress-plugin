<?php
namespace SmsBd\Integrations\WooCommerce;

use SmsBd\Core\Logger;
use SmsBd\Core\SmsService;
use SmsBd\Core\TemplateEngine;
use SmsBd\Database\TemplatesRepository;
use SmsBd\Integrations\IntegrationInterface;
use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce order-status notifications (§9). Hooks the standard WooCommerce
 * status-transition actions so guest and registered-customer orders, and
 * every trigger (gateway callback, admin change, automation), are covered
 * uniformly (§33/§34) — the notification fires off the resulting order
 * status, not off what caused the transition.
 *
 * Only ever instantiated by Plugin::maybe_register_woocommerce() after
 * class_exists( 'WooCommerce' ) has already been confirmed.
 */
class WooCommerceIntegration implements IntegrationInterface {

	private SmsService $sms_service;
	private TemplatesRepository $templates;

	public function __construct( SmsService $sms_service, TemplatesRepository $templates ) {
		$this->sms_service = $sms_service;
		$this->templates   = $templates;
	}

	public function register(): void {
		if ( '1' !== get_option( 'smsbd_woocommerce_enabled', '1' ) ) {
			return;
		}

		add_action( 'woocommerce_order_status_pending', array( $this, 'on_status_pending' ) );
		add_action( 'woocommerce_order_status_processing', array( $this, 'on_status_processing' ) );
		add_action( 'woocommerce_order_status_on-hold', array( $this, 'on_status_on_hold' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'on_status_completed' ) );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'on_status_cancelled' ) );
		add_action( 'woocommerce_order_status_failed', array( $this, 'on_status_failed' ) );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'on_status_refunded' ) );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_partial_or_full_refund' ), 10, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_new_order' ), 10, 1 );

		// Custom (non-core) order statuses — e.g. from a shipping/fulfillment
		// plugin — don't get one of the seven specific hooks above, so this
		// generic transition hook covers them instead. Guarded to skip any
		// status already handled by a specific hook, so a core-status
		// transition never fires twice.
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_custom_status_changed' ), 10, 4 );

		// Admin-only alerts (§9.2/§74) — all seeded disabled by default until
		// admin phone numbers are configured.
		add_action( 'woocommerce_low_stock', array( $this, 'on_low_stock' ) );
		add_action( 'woocommerce_no_stock', array( $this, 'on_out_of_stock' ) );
		add_action( 'woocommerce_created_customer', array( $this, 'on_new_customer' ), 10, 1 );
	}

	public function is_available(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * @return array<string,array{label:string,variables:string[]}>
	 */
	public function get_events(): array {
		$variables = array( 'order_id', 'order_number', 'customer_name', 'first_name', 'last_name', 'phone', 'email', 'order_total', 'currency', 'payment_method', 'shipping_method', 'billing_address', 'shipping_address', 'order_status', 'order_date', 'site_name', 'site_url', 'admin_phone', 'items_count', 'coupon_code', 'customer_note' );

		$events = array();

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
			$events[ $key ] = array(
				'label'     => $label,
				'variables' => $variables,
			);
		}

		return $events;
	}

	/**
	 * Hook handlers.
	 */

	public function on_new_order( int $order_id ): void {
		$order = $this->resolve_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$this->dispatch_customer_event( $order, 'woocommerce_new_order' );
		$this->dispatch_admin_event( $order, 'admin_new_order' );
	}

	public function on_status_pending( $order_id ): void {
		$order = $this->resolve_order( $order_id );

		if ( $order ) {
			$this->dispatch_customer_event( $order, 'woocommerce_order_pending' );
		}
	}

	public function on_status_processing( $order_id ): void {
		$order = $this->resolve_order( $order_id );

		if ( $order ) {
			$this->dispatch_customer_event( $order, 'woocommerce_order_processing' );
		}
	}

	public function on_status_on_hold( $order_id ): void {
		$order = $this->resolve_order( $order_id );

		if ( $order ) {
			$this->dispatch_customer_event( $order, 'woocommerce_order_on-hold' );
		}
	}

	public function on_status_completed( $order_id ): void {
		$order = $this->resolve_order( $order_id );

		if ( $order ) {
			$this->dispatch_customer_event( $order, 'woocommerce_order_completed' );
		}
	}

	public function on_status_cancelled( $order_id ): void {
		$order = $this->resolve_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$this->dispatch_customer_event( $order, 'woocommerce_order_cancelled' );
		$this->dispatch_admin_event( $order, 'admin_order_cancelled' );
	}

	public function on_status_failed( $order_id ): void {
		$order = $this->resolve_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$this->dispatch_customer_event( $order, 'woocommerce_order_failed' );
		$this->dispatch_admin_event( $order, 'admin_payment_failed' );
	}

	public function on_status_refunded( $order_id ): void {
		$order = $this->resolve_order( $order_id );

		if ( $order ) {
			$this->dispatch_customer_event( $order, 'woocommerce_order_refunded' );
		}
	}

	/**
	 * Fires for both partial and full refunds. For a full refund this fires
	 * alongside woocommerce_order_status_refunded above; SmsService's
	 * event_type + order_id + recipient dedupe prevents a double-send, so a
	 * single shared "refunded" event covers both cases without bespoke
	 * partial-refund messaging (kept out of scope for this MVP pass). The
	 * admin refund alert is dispatched from here (not the status hook) since
	 * this is the one hook that reliably fires for every refund, partial or
	 * full, with a $refund_id available for the log message.
	 */
	public function on_partial_or_full_refund( int $order_id, int $refund_id ): void {
		$order = $this->resolve_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$this->dispatch_customer_event( $order, 'woocommerce_order_refunded' );
		$this->dispatch_admin_event( $order, 'admin_refund' );
	}

	/** Statuses already covered by their own specific hook above — never re-dispatched here. */
	private const CORE_STATUSES = array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' );

	/**
	 * @param int      $order_id
	 * @param string   $old_status
	 * @param string   $new_status
	 * @param \WC_Order $order
	 */
	public function on_custom_status_changed( $order_id, $old_status, $new_status, $order ): void {
		if ( in_array( $new_status, self::CORE_STATUSES, true ) ) {
			return;
		}

		$resolved = $this->resolve_order( $order instanceof WC_Order ? $order : $order_id );

		if ( ! $resolved ) {
			return;
		}

		$this->dispatch_customer_event( $resolved, 'woocommerce_order_' . $new_status );
	}

	/**
	 * Canonical event key => admin-facing label for every customer
	 * order-status notification this integration supports out of the box —
	 * the single source of truth the "Order Status Notifications" settings
	 * screen (Menu/woocommerce-settings.php) and this class both read from,
	 * so the two never drift out of sync.
	 *
	 * @return array<string,string>
	 */
	public static function customer_status_events(): array {
		return array(
			'woocommerce_new_order'        => __( 'New Order (confirmation)', 'smsbd' ),
			'woocommerce_order_pending'    => __( 'Pending Payment', 'smsbd' ),
			'woocommerce_order_processing' => __( 'Processing', 'smsbd' ),
			'woocommerce_order_on-hold'    => __( 'On Hold', 'smsbd' ),
			'woocommerce_order_completed'  => __( 'Completed', 'smsbd' ),
			'woocommerce_order_cancelled'  => __( 'Cancelled', 'smsbd' ),
			'woocommerce_order_refunded'   => __( 'Refunded', 'smsbd' ),
			'woocommerce_order_failed'     => __( 'Failed', 'smsbd' ),
		);
	}

	/**
	 * @return array<string,string>
	 */
	public static function admin_alert_events(): array {
		return array(
			'admin_new_order'       => __( 'New Order Alert', 'smsbd' ),
			'admin_payment_failed'  => __( 'Payment Failed Alert', 'smsbd' ),
			'admin_order_cancelled' => __( 'Order Cancelled Alert', 'smsbd' ),
			'admin_refund'          => __( 'Refund Alert', 'smsbd' ),
			'admin_low_stock'       => __( 'Low Stock Alert', 'smsbd' ),
			'admin_out_of_stock'    => __( 'Out of Stock Alert', 'smsbd' ),
			'admin_new_customer'    => __( 'New Customer Alert', 'smsbd' ),
		);
	}

	/**
	 * Any WooCommerce order status (built-in or custom) that isn't yet one
	 * of customer_status_events()'s keys — used to offer per-status toggles
	 * for custom statuses too (§ "If custom order statuses exist...").
	 *
	 * @return array<string,string> event_key => label
	 */
	public static function custom_status_events(): array {
		if ( ! function_exists( 'wc_get_order_statuses' ) ) {
			return array();
		}

		$known  = array_keys( self::customer_status_events() );
		$events = array();

		foreach ( wc_get_order_statuses() as $status_key => $label ) {
			$slug      = preg_replace( '/^wc-/', '', $status_key );
			$event_key = 'woocommerce_order_' . $slug;

			if ( in_array( $event_key, $known, true ) ) {
				continue;
			}

			$events[ $event_key ] = wp_strip_all_tags( $label );
		}

		return $events;
	}

	/**
	 * @param \WC_Product $product
	 */
	public function on_low_stock( $product ): void {
		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$this->dispatch_admin_product_event( $product, 'admin_low_stock' );
	}

	/**
	 * @param \WC_Product $product
	 */
	public function on_out_of_stock( $product ): void {
		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$this->dispatch_admin_product_event( $product, 'admin_out_of_stock' );
	}

	public function on_new_customer( int $customer_id ): void {
		$this->dispatch_admin_customer_event( $customer_id, 'admin_new_customer' );
	}

	/**
	 * Helpers.
	 */

	private function resolve_order( $order_id ): ?WC_Order {
		$order = is_a( $order_id, 'WC_Order' ) ? $order_id : wc_get_order( $order_id );

		return $order instanceof WC_Order ? $order : null;
	}

	private function dispatch_customer_event( WC_Order $order, string $event_key ): void {
		$template = $this->templates->find_enabled_for_event( $event_key );

		if ( ! $template ) {
			Logger::debug(
				'Customer notification skipped — no enabled template for this event',
				array( 'order_id' => $order->get_id(), 'event' => $event_key )
			);

			return;
		}

		$phone = $order->get_billing_phone();

		if ( empty( $phone ) ) {
			$phone = $order->get_shipping_phone();
		}

		if ( empty( $phone ) ) {
			Logger::error(
				'No phone number available for order notification',
				array(
					'order_id' => $order->get_id(),
					'event'    => $event_key,
				)
			);

			return;
		}

		$variables         = $this->build_order_variables( $order );
		$variables['phone'] = $phone;

		$message = TemplateEngine::render( $template->message, $variables );

		$this->sms_service->send(
			array(
				'to'          => $phone,
				'message'     => $message,
				'sender_id'   => $template->sender_id ?: '',
				'content_id'  => $template->content_id ?: '',
				'event_type'  => $event_key,
				'source'      => 'woocommerce',
				'user_id'     => $order->get_customer_id() ?: null,
				'order_id'    => $order->get_id(),
				'template_id' => $template->id,
			)
		);
	}

	private function dispatch_admin_event( WC_Order $order, string $event_key, array $extra_variables = array() ): void {
		$template = $this->templates->find_enabled_for_event( $event_key );

		if ( ! $template ) {
			// The most common reason an admin alert "isn't sending": admin
			// alert templates ship disabled by default (only the store owner
			// can decide they actually want them), and there's no other
			// signal this ever ran at all otherwise — see the "Order Status
			// Notifications" section on the WooCommerce settings page to
			// enable this event.
			Logger::debug(
				'Admin notification skipped — no enabled template for this event (see Settings → WooCommerce → Order Status Notifications)',
				array( 'order_id' => $order->get_id(), 'event' => $event_key )
			);

			return;
		}

		$admin_numbers = $this->admin_phone_numbers();

		if ( empty( $admin_numbers ) ) {
			Logger::error(
				'No admin phone numbers configured for admin notification',
				array(
					'order_id' => $order->get_id(),
					'event'    => $event_key,
				)
			);

			return;
		}

		$variables = array_merge( $this->build_order_variables( $order ), $extra_variables );
		$message   = TemplateEngine::render( $template->message, $variables );

		foreach ( $admin_numbers as $admin_number ) {
			$this->sms_service->send(
				array(
					'to'          => $admin_number,
					'message'     => $message,
					'sender_id'   => $template->sender_id ?: '',
					'content_id'  => $template->content_id ?: '',
					'event_type'  => $event_key,
					'source'      => 'woocommerce',
					'user_id'     => $order->get_customer_id() ?: null,
					'order_id'    => $order->get_id(),
					'template_id' => $template->id,
				)
			);
		}
	}

	/**
	 * Product-based admin alerts (low/out of stock) — not order-based, so
	 * these get their own dedupe context: event_type + product-id-as-order_id
	 * + recipient. There's no real WooCommerce order here, so the product ID
	 * is stored in the `order_id` column purely as the dedupe/reference key
	 * (consistent with how MessagesRepository::has_recent_duplicate() keys
	 * off event_type + order_id + recipient regardless of what the "object"
	 * actually is).
	 */
	private function dispatch_admin_product_event( \WC_Product $product, string $event_key ): void {
		$template = $this->templates->find_enabled_for_event( $event_key );

		if ( ! $template ) {
			Logger::debug(
				'Admin notification skipped — no enabled template for this event',
				array( 'product_id' => $product->get_id(), 'event' => $event_key )
			);

			return;
		}

		$admin_numbers = $this->admin_phone_numbers();

		if ( empty( $admin_numbers ) ) {
			Logger::error(
				'No admin phone numbers configured for admin notification',
				array(
					'product_id' => $product->get_id(),
					'event'      => $event_key,
				)
			);

			return;
		}

		$variables = $this->build_product_variables( $product );
		$message   = TemplateEngine::render( $template->message, $variables );

		foreach ( $admin_numbers as $admin_number ) {
			$this->sms_service->send(
				array(
					'to'          => $admin_number,
					'message'     => $message,
					'sender_id'   => $template->sender_id ?: '',
					'content_id'  => $template->content_id ?: '',
					'event_type'  => $event_key,
					'source'      => 'woocommerce',
					'order_id'    => $product->get_id(),
					'template_id' => $template->id,
				)
			);
		}
	}

	/**
	 * New-customer admin alert. Fires from `woocommerce_created_customer`,
	 * which only covers accounts created through WooCommerce's own
	 * registration/checkout flow (not core wp-admin user creation or our own
	 * OTP registration, which is intentional — this alert is specifically
	 * about WooCommerce customer signups per §9.2/§74).
	 */
	private function dispatch_admin_customer_event( int $customer_id, string $event_key ): void {
		$template = $this->templates->find_enabled_for_event( $event_key );

		if ( ! $template ) {
			Logger::debug(
				'Admin notification skipped — no enabled template for this event',
				array( 'customer_id' => $customer_id, 'event' => $event_key )
			);

			return;
		}

		$admin_numbers = $this->admin_phone_numbers();

		if ( empty( $admin_numbers ) ) {
			Logger::error(
				'No admin phone numbers configured for admin notification',
				array(
					'customer_id' => $customer_id,
					'event'       => $event_key,
				)
			);

			return;
		}

		$user = get_userdata( $customer_id );

		if ( ! $user ) {
			return;
		}

		$phone = (string) get_user_meta( $customer_id, 'billing_phone', true );

		if ( '' === $phone ) {
			$phone = (string) get_user_meta( $customer_id, 'smsbd_phone', true );
		}

		$variables = array(
			'customer_name' => trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name,
			'first_name'    => $user->first_name,
			'last_name'     => $user->last_name,
			'email'         => $user->user_email,
			'phone'         => $phone,
			'site_name'     => get_bloginfo( 'name' ),
			'site_url'      => home_url(),
			'admin_phone'   => $admin_numbers[0] ?? '',
		);

		$message = TemplateEngine::render( $template->message, $variables );

		foreach ( $admin_numbers as $admin_number ) {
			$this->sms_service->send(
				array(
					'to'          => $admin_number,
					'message'     => $message,
					'sender_id'   => $template->sender_id ?: '',
					'content_id'  => $template->content_id ?: '',
					'event_type'  => $event_key,
					'source'      => 'woocommerce',
					'user_id'     => $customer_id,
					'template_id' => $template->id,
				)
			);
		}
	}

	/**
	 * @return array<string,string>
	 */
	private function build_product_variables( \WC_Product $product ): array {
		$admin_numbers = $this->admin_phone_numbers();

		return array(
			'product_name'   => $product->get_name(),
			'product_sku'    => $product->get_sku(),
			'stock_quantity' => (string) ( $product->get_stock_quantity() ?? 0 ),
			'product_id'     => (string) $product->get_id(),
			'site_name'      => get_bloginfo( 'name' ),
			'site_url'       => home_url(),
			'admin_phone'    => $admin_numbers[0] ?? '',
		);
	}

	/**
	 * @return array<string,string>
	 */
	private function build_order_variables( WC_Order $order ): array {
		$phone = $order->get_billing_phone();

		if ( empty( $phone ) ) {
			$phone = $order->get_shipping_phone();
		}

		$admin_numbers = $this->admin_phone_numbers();
		$date_created  = $order->get_date_created();

		return array(
			'order_id'         => (string) $order->get_id(),
			'order_number'     => $order->get_order_number(),
			'customer_name'    => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'first_name'       => $order->get_billing_first_name(),
			'last_name'        => $order->get_billing_last_name(),
			'phone'            => (string) $phone,
			'email'            => $order->get_billing_email(),
			'order_total'      => number_format( (float) $order->get_total(), 2 ) . ' ' . $order->get_currency(),
			'currency'         => $order->get_currency(),
			'payment_method'   => $order->get_payment_method_title(),
			'shipping_method'  => $order->get_shipping_method(),
			'billing_address'  => $this->flatten_address( $order->get_formatted_billing_address() ),
			'shipping_address' => $this->flatten_address( $order->get_formatted_shipping_address() ),
			'order_status'     => wc_get_order_status_name( $order->get_status() ),
			'order_date'       => $date_created ? $date_created->date_i18n( get_option( 'date_format' ) ) : '',
			'site_name'        => get_bloginfo( 'name' ),
			'site_url'         => home_url(),
			'admin_phone'      => $admin_numbers[0] ?? '',
			'items_count'      => (string) $order->get_item_count(),
			'coupon_code'      => implode( ', ', $order->get_coupon_codes() ),
			'customer_note'    => $order->get_customer_note(),
		);
	}

	/**
	 * Collapse a formatted multi-line WooCommerce address into a single,
	 * SMS-safe comma-separated line.
	 */
	private function flatten_address( string $address ): string {
		if ( '' === $address ) {
			return '';
		}

		$address = wp_strip_all_tags( $address );
		$address = str_replace( array( "\r\n", "\n", "\r" ), ', ', $address );
		$address = preg_replace( '/\s*,\s*/', ', ', $address );
		$address = preg_replace( '/,\s*(,\s*)+/', ', ', (string) $address );

		return trim( (string) $address, " \t\n\r\0\x0B," );
	}

	/**
	 * @return string[]
	 */
	private function admin_phone_numbers(): array {
		$raw = (string) get_option( 'smsbd_admin_phone_numbers', '' );

		if ( '' === trim( $raw ) ) {
			return array();
		}

		$numbers = preg_split( '/[,\n]+/', $raw );
		$numbers = array_map( 'trim', $numbers ?: array() );
		$numbers = array_filter( $numbers, static fn( string $number ): bool => '' !== $number );

		return array_values( $numbers );
	}
}
