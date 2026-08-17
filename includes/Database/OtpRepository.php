<?php
namespace SmsBd\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD over {prefix}smsbd_otp. Never stores a plaintext OTP.
 */
class OtpRepository {

	public function insert( array $data ): int {
		global $wpdb;

		$row = wp_parse_args(
			$data,
			array(
				'user_id'     => null,
				'phone_hash'  => '',
				'otp_hash'    => '',
				'purpose'     => 'login',
				'attempts'    => 0,
				'expires_at'  => '',
				'verified_at' => null,
				'ip_hash'     => null,
			)
		);

		$row['created_at'] = current_time( 'mysql', true );

		$wpdb->insert(
			Installer::otp_table(),
			$row,
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	public function find_latest_active( string $phone_hash, string $purpose ): ?object {
		global $wpdb;

		$table = Installer::otp_table();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE phone_hash = %s AND purpose = %s AND verified_at IS NULL ORDER BY id DESC LIMIT 1",
				$phone_hash,
				$purpose
			)
		);

		return $row ?: null;
	}

	public function increment_attempts( int $id ): void {
		global $wpdb;

		$table = Installer::otp_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET attempts = attempts + 1 WHERE id = %d", $id ) );
	}

	public function mark_verified( int $id ): void {
		global $wpdb;

		$wpdb->update(
			Installer::otp_table(),
			array( 'verified_at' => current_time( 'mysql', true ) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	public function count_recent( string $phone_hash, string $purpose, string $since_mysql ): int {
		global $wpdb;

		$table = Installer::otp_table();

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE phone_hash = %s AND purpose = %s AND created_at >= %s",
				$phone_hash,
				$purpose,
				$since_mysql
			)
		);
	}

	public function count_recent_by_ip( string $ip_hash, string $since_mysql ): int {
		global $wpdb;

		$table = Installer::otp_table();

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE ip_hash = %s AND created_at >= %s",
				$ip_hash,
				$since_mysql
			)
		);
	}

	public function delete_older_than( string $before_mysql ): int {
		global $wpdb;

		$table = Installer::otp_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $before_mysql ) );
	}
}
