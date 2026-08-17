<?php
namespace SmsBd\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders {variable} templates and estimates SMS segment/encoding usage.
 */
class TemplateEngine {

	/**
	 * Render a template string against a flat map of variable => value.
	 *
	 * Unknown {variables} are left untouched rather than silently emptied,
	 * so a misconfigured template is visibly broken instead of quietly wrong.
	 *
	 * @param string               $template
	 * @param array<string,string> $variables
	 */
	public static function render( string $template, array $variables ): string {
		$replacements = array();

		foreach ( $variables as $key => $value ) {
			$replacements[ '{' . $key . '}' ] = (string) $value;
		}

		return strtr( $template, $replacements );
	}

	/**
	 * Extract {variable} tokens referenced in a template.
	 *
	 * @return string[]
	 */
	public static function extract_variables( string $template ): array {
		preg_match_all( '/\{([a-z0-9_]+)\}/i', $template, $matches );

		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * Compare template variables against a set of variables allowed for the event.
	 *
	 * @param string   $template
	 * @param string[] $allowed_variables
	 * @return string[] Variables used in the template that are not in the allowed set.
	 */
	public static function unknown_variables( string $template, array $allowed_variables ): array {
		$used = self::extract_variables( $template );

		return array_values( array_diff( $used, $allowed_variables ) );
	}

	/**
	 * Estimate SMS encoding + segment count.
	 *
	 * GSM-7 (160/153 per segment) vs Unicode/UCS-2 (70/67 per segment) — a
	 * clearly labeled estimate since exact gateway billing can vary.
	 *
	 * @return array{encoding:string,length:int,segments:int}
	 */
	public static function estimate_segments( string $message ): array {
		$length      = function_exists( 'mb_strlen' ) ? mb_strlen( $message, 'UTF-8' ) : strlen( $message );
		$is_gsm_only = self::is_gsm_7( $message );

		if ( $is_gsm_only ) {
			$single_limit   = 160;
			$multipart_limit = 153;
			$encoding        = 'GSM-7';
		} else {
			$single_limit    = 70;
			$multipart_limit = 67;
			$encoding        = 'Unicode';
		}

		if ( 0 === $length ) {
			$segments = 0;
		} elseif ( $length <= $single_limit ) {
			$segments = 1;
		} else {
			$segments = (int) ceil( $length / $multipart_limit );
		}

		return array(
			'encoding' => $encoding,
			'length'   => $length,
			'segments' => $segments,
		);
	}

	/**
	 * Whether a string fits entirely within the GSM 03.38 basic + extension charset.
	 */
	private static function is_gsm_7( string $message ): bool {
		// Basic GSM 7-bit default alphabet + extension table characters.
		$gsm_pattern = '/^[@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞ\x1BÆæßÉ !"#¤%&\'()*+,\-.\/0-9:;<=>?¡A-ZÄÖÑÜ§¿a-zäöñüà\^{}\\\[~\]|€]*$/u';

		return 1 === preg_match( $gsm_pattern, $message );
	}
}
