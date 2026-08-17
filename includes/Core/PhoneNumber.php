<?php
namespace SmsBd\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bangladesh-first phone number normalization and validation.
 *
 * Accepts: 01700000000 | 8801700000000 | +8801700000000
 * Normalizes to: 8801700000000 (no plus, country code prefixed)
 */
class PhoneNumber {

	/**
	 * @return string Default country dialing code. Filterable for future multi-country support.
	 */
	public static function default_country_code(): string {
		/** This filter is documented in includes/Core/SmsService.php */
		return apply_filters( 'smsbd_default_country_code', get_option( 'smsbd_default_country_code', '880' ) );
	}

	/**
	 * Normalize a raw phone number to the API-ready format.
	 *
	 * Returns null (never a guessed/mutated wrong number) if the input cannot
	 * be confidently normalized, rather than silently altering it.
	 */
	public static function normalize( string $raw ): ?string {
		$raw = trim( $raw );

		if ( '' === $raw ) {
			return null;
		}

		// Strip everything except digits and a leading plus.
		$has_plus = ( 0 === strpos( $raw, '+' ) );
		$digits   = preg_replace( '/[^0-9]/', '', $raw );

		if ( '' === $digits ) {
			return null;
		}

		$cc = self::default_country_code();

		if ( $has_plus ) {
			// +8801700000000
			$candidate = $digits;
		} elseif ( 0 === strpos( $digits, $cc ) ) {
			// 8801700000000
			$candidate = $digits;
		} elseif ( '0' === substr( $digits, 0, 1 ) ) {
			// 01700000000 -> local trunk prefix, replace leading 0 with country code
			$candidate = $cc . substr( $digits, 1 );
		} else {
			// Ambiguous input we cannot confidently normalize.
			return null;
		}

		return self::is_valid( $candidate ) ? $candidate : null;
	}

	/**
	 * Validate an already-normalized (country-code-prefixed, digits-only) number.
	 *
	 * Bangladeshi mobile numbers: 880 + 1[3-9] + 8 digits = 13 digits total.
	 */
	public static function is_valid( string $normalized ): bool {
		$cc = self::default_country_code();

		if ( '880' === $cc ) {
			return (bool) preg_match( '/^8801[3-9][0-9]{8}$/', $normalized );
		}

		// Generic fallback for a future non-BD default: country code + 6-14 digits.
		return (bool) preg_match( '/^' . preg_quote( $cc, '/' ) . '[0-9]{6,14}$/', $normalized );
	}

	/**
	 * Mask a normalized number for display, e.g. 8801700000000 -> 88017******00
	 */
	public static function mask( string $normalized ): string {
		$len = strlen( $normalized );

		if ( $len <= 6 ) {
			return str_repeat( '*', $len );
		}

		$visible_start = 5;
		$visible_end   = 2;
		$masked_len    = $len - $visible_start - $visible_end;

		return substr( $normalized, 0, $visible_start ) . str_repeat( '*', max( 0, $masked_len ) ) . substr( $normalized, -$visible_end );
	}

	/**
	 * Deduplicate a list of raw recipients, normalizing and dropping invalid entries.
	 *
	 * @param string[] $raw_numbers
	 * @return string[] Normalized, unique, valid numbers.
	 */
	public static function normalize_list( array $raw_numbers ): array {
		$normalized = array();

		foreach ( $raw_numbers as $raw ) {
			$n = self::normalize( (string) $raw );

			if ( null !== $n ) {
				$normalized[ $n ] = true;
			}
		}

		return array_keys( $normalized );
	}
}
