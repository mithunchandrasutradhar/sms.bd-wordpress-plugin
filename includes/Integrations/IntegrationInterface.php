<?php
namespace SmsBd\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contract every third-party plugin adapter implements (§25/§47).
 *
 * Core never depends on a specific integration directly — integrations are
 * only loaded when their dependency is detected available.
 */
interface IntegrationInterface {

	/**
	 * Hook the integration into WordPress/the host plugin's actions/filters.
	 */
	public function register(): void;

	/**
	 * Whether the integration's dependency (plugin/class) is present.
	 */
	public function is_available(): bool;

	/**
	 * @return array<string,array{label:string,variables:string[]}> Events this integration exposes.
	 */
	public function get_events(): array;
}
