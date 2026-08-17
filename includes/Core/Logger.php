<?php
namespace SmsBd\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin wrapper around WordPress debug logging.
 *
 * Production mode only ever receives already-sanitized scalars from callers.
 * Debug mode additionally accepts a context array, which callers MUST have
 * stripped of api_key / otp / auth-token values before calling.
 */
class Logger {

	const MODE_OFF     = 'off';
	const MODE_ERRORS  = 'errors';
	const MODE_DEBUG    = 'debug';

	/** @var string[] Keys that must never reach the log, defense in depth. */
	private static array $forbidden_keys = array( 'api_key', 'apikey', 'otp', 'otp_code', 'password', 'auth_token', 'token' );

	public static function level(): string {
		$level = get_option( 'smsbd_logging_level', self::MODE_ERRORS );

		return in_array( $level, array( self::MODE_OFF, self::MODE_ERRORS, self::MODE_DEBUG ), true ) ? $level : self::MODE_ERRORS;
	}

	public static function error( string $message, array $context = array() ): void {
		if ( self::MODE_OFF === self::level() ) {
			return;
		}

		self::write( 'ERROR', $message, $context );
	}

	public static function debug( string $message, array $context = array() ): void {
		if ( self::MODE_DEBUG !== self::level() ) {
			return;
		}

		self::write( 'DEBUG', $message, $context );
	}

	private static function write( string $type, string $message, array $context ): void {
		$context = self::scrub( $context );

		$line = sprintf( '[smsbd][%s] %s', $type, $message );

		if ( ! empty( $context ) ) {
			$line .= ' ' . wp_json_encode( $context );
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( $line );
	}

	private static function scrub( array $context ): array {
		foreach ( $context as $key => $value ) {
			if ( is_array( $value ) ) {
				$context[ $key ] = self::scrub( $value );
				continue;
			}

			foreach ( self::$forbidden_keys as $forbidden ) {
				if ( false !== stripos( (string) $key, $forbidden ) ) {
					$context[ $key ] = '***redacted***';
					break;
				}
			}
		}

		return $context;
	}
}
