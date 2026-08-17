<?php
namespace SmsBd\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates/upgrades plugin database tables via dbDelta.
 */
class Installer {

	public static function messages_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'smsbd_messages';
	}

	public static function otp_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'smsbd_otp';
	}

	public static function templates_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'smsbd_templates';
	}

	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		$messages = self::messages_table();
		$otp      = self::otp_table();
		$templates = self::templates_table();

		$sql = "CREATE TABLE {$messages} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NULL,
			order_id BIGINT UNSIGNED NULL,
			event_type VARCHAR(100) NOT NULL DEFAULT '',
			template_id BIGINT UNSIGNED NULL,
			recipient VARCHAR(32) NOT NULL DEFAULT '',
			message TEXT NULL,
			sender_id VARCHAR(50) NULL,
			content_id VARCHAR(50) NULL,
			request_id VARCHAR(100) NULL,
			api_error VARCHAR(10) NULL,
			api_message VARCHAR(255) NULL,
			api_status VARCHAR(30) NULL,
			delivery_status VARCHAR(30) NOT NULL DEFAULT 'queued',
			charge VARCHAR(20) NULL,
			source VARCHAR(50) NOT NULL DEFAULT '',
			ip_address VARCHAR(45) NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY event_type (event_type),
			KEY order_id (order_id),
			KEY user_id (user_id),
			KEY request_id (request_id),
			KEY delivery_status (delivery_status),
			KEY created_at (created_at)
		) {$charset_collate};";

		$sql .= "CREATE TABLE {$otp} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NULL,
			phone_hash CHAR(64) NOT NULL,
			otp_hash CHAR(64) NOT NULL,
			purpose VARCHAR(50) NOT NULL DEFAULT 'login',
			attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			expires_at DATETIME NOT NULL,
			verified_at DATETIME NULL,
			ip_hash CHAR(64) NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY phone_hash (phone_hash),
			KEY purpose (purpose),
			KEY expires_at (expires_at)
		) {$charset_collate};";

		$sql .= "CREATE TABLE {$templates} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(150) NOT NULL DEFAULT '',
			event VARCHAR(100) NOT NULL DEFAULT '',
			message TEXT NULL,
			recipient_type VARCHAR(50) NOT NULL DEFAULT 'customer',
			sender_id VARCHAR(50) NULL,
			content_id VARCHAR(50) NULL,
			enabled TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY event (event),
			KEY enabled (enabled)
		) {$charset_collate};";

		dbDelta( $sql );

		update_option( 'smsbd_db_version', SMSBD_DB_VERSION );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'smsbd_db_version' ) !== SMSBD_DB_VERSION ) {
			self::install();
		}
	}
}
