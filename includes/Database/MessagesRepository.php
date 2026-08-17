<?php
namespace SmsBd\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD + queries over {prefix}smsbd_messages.
 */
class MessagesRepository {

	/** Delivery statuses that count as "already handled" for duplicate prevention. */
	private const NON_RESENDABLE_STATUSES = array( 'queued', 'sending', 'submitted', 'delivered' );

	public function insert( array $data ): int {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$row = wp_parse_args(
			$data,
			array(
				'user_id'         => null,
				'order_id'        => null,
				'event_type'      => '',
				'template_id'     => null,
				'recipient'       => '',
				'message'         => '',
				'sender_id'       => null,
				'content_id'      => null,
				'request_id'      => null,
				'api_error'       => null,
				'api_message'     => null,
				'api_status'      => null,
				'delivery_status' => 'queued',
				'charge'          => null,
				'source'          => 'core',
				'ip_address'      => null,
			)
		);

		$row['created_at'] = $now;
		$row['updated_at'] = $now;

		$formats = array(
			'%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s',
		);

		$wpdb->insert( Installer::messages_table(), $row, $formats );

		return (int) $wpdb->insert_id;
	}

	public function update( int $id, array $data ): void {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql', true );

		$wpdb->update( Installer::messages_table(), $data, array( 'id' => $id ), null, array( '%d' ) );
	}

	public function find( int $id ): ?object {
		global $wpdb;

		$table = Installer::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );

		return $row ?: null;
	}

	/**
	 * Whether an equivalent notification has already been sent/queued for this
	 * event + object (order) + recipient. Simplified duplicate-prevention key
	 * for MVP (see §32 for the full event+object+recipient+template+version key).
	 */
	public function has_recent_duplicate( string $event_type, ?int $order_id, string $recipient ): bool {
		global $wpdb;

		$table = Installer::messages_table();

		$placeholders = implode( ',', array_fill( 0, count( self::NON_RESENDABLE_STATUSES ), '%s' ) );

		$params = array_merge( array( $event_type, $recipient ), self::NON_RESENDABLE_STATUSES );

		$sql = "SELECT COUNT(*) FROM {$table} WHERE event_type = %s AND recipient = %s AND delivery_status IN ({$placeholders})";

		if ( null !== $order_id ) {
			$sql     .= ' AND order_id = %d';
			$params[] = $order_id;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$count = (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );

		return $count > 0;
	}

	/**
	 * @return array{total_sent:int,delivered:int,failed:int,otp_sent:int,woocommerce:int}
	 */
	public function dashboard_counts( string $since_mysql ): array {
		global $wpdb;

		$table = Installer::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$sent = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_at >= %s", $since_mysql ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$delivered = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_at >= %s AND delivery_status = 'delivered'", $since_mysql ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$failed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_at >= %s AND delivery_status IN ('failed','rejected')", $since_mysql ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$otp = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_at >= %s AND event_type LIKE %s", $since_mysql, 'otp_%' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$woo = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_at >= %s AND event_type LIKE %s", $since_mysql, 'woocommerce_%' ) );

		return array(
			'total_sent'  => $sent,
			'delivered'   => $delivered,
			'failed'      => $failed,
			'otp_sent'    => $otp,
			'woocommerce' => $woo,
		);
	}

	/**
	 * Paged + filtered log listing for the admin Logs screen.
	 *
	 * @param array{status?:string,event?:string,recipient?:string,order_id?:int,user_id?:int,request_id?:string,error_code?:string,date_from?:string,date_to?:string} $filters
	 * @return array{rows:object[],total:int}
	 */
	public function query( array $filters, int $per_page, int $page ): array {
		global $wpdb;

		$table  = Installer::messages_table();
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['status'] ) ) {
			$where[]  = 'delivery_status = %s';
			$params[] = $filters['status'];
		}

		if ( ! empty( $filters['event'] ) ) {
			$where[]  = 'event_type = %s';
			$params[] = $filters['event'];
		}

		if ( ! empty( $filters['recipient'] ) ) {
			$where[]  = 'recipient LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $filters['recipient'] ) . '%';
		}

		if ( ! empty( $filters['order_id'] ) ) {
			$where[]  = 'order_id = %d';
			$params[] = (int) $filters['order_id'];
		}

		if ( ! empty( $filters['user_id'] ) ) {
			$where[]  = 'user_id = %d';
			$params[] = (int) $filters['user_id'];
		}

		if ( ! empty( $filters['request_id'] ) ) {
			$where[]  = 'request_id = %s';
			$params[] = $filters['request_id'];
		}

		if ( ! empty( $filters['error_code'] ) ) {
			$where[]  = 'api_error = %s';
			$params[] = $filters['error_code'];
		}

		if ( ! empty( $filters['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = $filters['date_from'] . ' 00:00:00';
		}

		if ( ! empty( $filters['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = $filters['date_to'] . ' 23:59:59';
		}

		$where_sql = implode( ' AND ', $where );
		$offset    = max( 0, ( $page - 1 ) * $per_page );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$data_sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";

		if ( empty( $params ) ) {
			$total = (int) $wpdb->get_var( $count_sql );
			$rows  = $wpdb->get_results( $wpdb->prepare( $data_sql, $per_page, $offset ) );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( $data_sql, array_merge( $params, array( $per_page, $offset ) ) ) );
		}

		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	public function delete_older_than( string $before_mysql ): int {
		global $wpdb;

		$table = Installer::messages_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $before_mysql ) );
	}
}
