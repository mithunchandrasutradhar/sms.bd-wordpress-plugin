<?php
namespace SmsBd\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD over {prefix}smsbd_templates, plus default-template seeding (§73/§74).
 */
class TemplatesRepository {

	public function insert( array $data ): int {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$row = wp_parse_args(
			$data,
			array(
				'name'           => '',
				'event'          => '',
				'message'        => '',
				'recipient_type' => 'customer',
				'sender_id'      => null,
				'content_id'     => null,
				'enabled'        => 1,
			)
		);

		$row['created_at'] = $now;
		$row['updated_at'] = $now;

		$wpdb->insert(
			Installer::templates_table(),
			$row,
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	public function update( int $id, array $data ): void {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql', true );

		$wpdb->update( Installer::templates_table(), $data, array( 'id' => $id ), null, array( '%d' ) );
	}

	public function delete( int $id ): void {
		global $wpdb;

		$wpdb->delete( Installer::templates_table(), array( 'id' => $id ), array( '%d' ) );
	}

	public function find( int $id ): ?object {
		global $wpdb;

		$table = Installer::templates_table();

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );

		return $row ?: null;
	}

	public function find_enabled_for_event( string $event ): ?object {
		global $wpdb;

		$table = Installer::templates_table();

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE event = %s AND enabled = 1 ORDER BY id ASC LIMIT 1", $event )
		);

		return $row ?: null;
	}

	/**
	 * Any template for this event, enabled or not. Used to check whether a
	 * default has already been seeded at all (e.g. by
	 * TemplateManager::restore_defaults()) — several defaults, notably the
	 * admin alert templates, are intentionally seeded disabled, so
	 * find_enabled_for_event() alone can't tell "already seeded but
	 * disabled" apart from "never seeded", and would otherwise re-insert a
	 * duplicate every time restore-defaults runs.
	 */
	public function find_by_event( string $event ): ?object {
		global $wpdb;

		$table = Installer::templates_table();

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE event = %s ORDER BY id ASC LIMIT 1", $event )
		);

		return $row ?: null;
	}

	/**
	 * @return object[]
	 */
	public function all(): array {
		global $wpdb;

		$table = Installer::templates_table();

		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY event ASC, id ASC" );
	}

	public function count(): int {
		global $wpdb;

		$table = Installer::templates_table();

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * @return array{rows:object[],total:int}
	 */
	public function paginate( int $per_page, int $page ): array {
		global $wpdb;

		$table  = Installer::templates_table();
		$offset = max( 0, ( $page - 1 ) * $per_page );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} ORDER BY event ASC, id ASC LIMIT %d OFFSET %d",
				$per_page,
				$offset
			)
		);

		return array(
			'rows'  => $rows,
			'total' => $this->count(),
		);
	}

	/**
	 * Seed the default WooCommerce/OTP templates from §73/§74 on first install.
	 * Idempotent: does nothing if templates already exist.
	 */
	public function seed_defaults(): void {
		if ( $this->count() > 0 ) {
			return;
		}

		foreach ( self::default_templates() as $template ) {
			$this->insert( $template );
		}
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function default_templates(): array {
		return array(
			array(
				'name'           => __( 'New Order', 'smsbd' ),
				'event'          => 'woocommerce_new_order',
				'message'        => __( 'Hi {first_name}, thank you! We received your order #{order_number} for {order_total}. We will notify you when it ships.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'Order Pending Payment', 'smsbd' ),
				'event'          => 'woocommerce_order_pending',
				'message'        => __( 'Hi {first_name}, your order #{order_number} is pending payment. Complete your payment to confirm it.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'Order Processing', 'smsbd' ),
				'event'          => 'woocommerce_order_processing',
				'message'        => __( 'Hi {first_name}, your order #{order_number} is now being processed. Thank you for shopping with {site_name}.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'Order On Hold', 'smsbd' ),
				'event'          => 'woocommerce_order_on-hold',
				'message'        => __( 'Hi {first_name}, your order #{order_number} is currently on hold. We will update you shortly.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'Order Completed', 'smsbd' ),
				'event'          => 'woocommerce_order_completed',
				'message'        => __( 'Hi {first_name}, your order #{order_number} is complete. Thank you for shopping with {site_name}!', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'Order Cancelled', 'smsbd' ),
				'event'          => 'woocommerce_order_cancelled',
				'message'        => __( 'Hi {first_name}, your order #{order_number} has been cancelled. Contact us if you have questions.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'Order Failed', 'smsbd' ),
				'event'          => 'woocommerce_order_failed',
				'message'        => __( 'Hi {first_name}, payment for your order #{order_number} failed. Please try again or contact support.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'Order Refunded', 'smsbd' ),
				'event'          => 'woocommerce_order_refunded',
				'message'        => __( 'Hi {first_name}, your order #{order_number} has been refunded. The amount will reflect based on your payment method.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'OTP Login', 'smsbd' ),
				'event'          => 'otp_login',
				'message'        => __( 'Your {site_name} login code is {otp_code}. It expires in {otp_expiry_minutes} minutes. Do not share this code.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'Registration OTP', 'smsbd' ),
				'event'          => 'otp_register',
				'message'        => __( 'Your {site_name} verification code is {otp_code}. It expires in {otp_expiry_minutes} minutes.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'Mobile Verification', 'smsbd' ),
				'event'          => 'otp_verify',
				'message'        => __( 'Your {site_name} mobile verification code is {otp_code}. It expires in {otp_expiry_minutes} minutes.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'Checkout OTP', 'smsbd' ),
				'event'          => 'otp_checkout',
				'message'        => __( 'Your {site_name} checkout verification code is {otp_code}. It expires in {otp_expiry_minutes} minutes.', 'smsbd' ),
				'recipient_type' => 'customer',
				'enabled'        => 1,
			),
			array(
				'name'           => __( 'New Order Alert (Admin)', 'smsbd' ),
				'event'          => 'admin_new_order',
				'message'        => __( 'New order #{order_number} for {order_total} received on {site_name}.', 'smsbd' ),
				'recipient_type' => 'admin',
				'enabled'        => 0,
			),
			array(
				'name'           => __( 'Payment Failed Alert (Admin)', 'smsbd' ),
				'event'          => 'admin_payment_failed',
				'message'        => __( 'Payment failed for order #{order_number} on {site_name}.', 'smsbd' ),
				'recipient_type' => 'admin',
				'enabled'        => 0,
			),
			array(
				'name'           => __( 'Order Cancelled Alert (Admin)', 'smsbd' ),
				'event'          => 'admin_order_cancelled',
				'message'        => __( 'Order #{order_number} ({order_total}) was cancelled on {site_name}.', 'smsbd' ),
				'recipient_type' => 'admin',
				'enabled'        => 0,
			),
			array(
				'name'           => __( 'Refund Alert (Admin)', 'smsbd' ),
				'event'          => 'admin_refund',
				'message'        => __( 'Order #{order_number} on {site_name} was refunded.', 'smsbd' ),
				'recipient_type' => 'admin',
				'enabled'        => 0,
			),
			array(
				'name'           => __( 'Low Stock Alert (Admin)', 'smsbd' ),
				'event'          => 'admin_low_stock',
				'message'        => __( 'Low stock: {product_name} ({product_sku}) has {stock_quantity} left on {site_name}.', 'smsbd' ),
				'recipient_type' => 'admin',
				'enabled'        => 0,
			),
			array(
				'name'           => __( 'Out of Stock Alert (Admin)', 'smsbd' ),
				'event'          => 'admin_out_of_stock',
				'message'        => __( 'Out of stock: {product_name} ({product_sku}) on {site_name}.', 'smsbd' ),
				'recipient_type' => 'admin',
				'enabled'        => 0,
			),
			array(
				'name'           => __( 'New Customer Alert (Admin)', 'smsbd' ),
				'event'          => 'admin_new_customer',
				'message'        => __( 'New customer registered on {site_name}: {customer_name} ({email}).', 'smsbd' ),
				'recipient_type' => 'admin',
				'enabled'        => 0,
			),
		);
	}
}
