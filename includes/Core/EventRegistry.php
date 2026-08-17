<?php
namespace SmsBd\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of SMS-triggering events, built-in and custom.
 *
 * Built-in events are registered by their owning integration (WooCommerce,
 * OTP, etc). Third-party code registers custom events via the global
 * smsbd_register_event() function declared in smsbd.php's companion
 * functions file, which proxies here.
 */
class EventRegistry {

	/** @var array<string,array{label:string,variables:string[]}> */
	private array $events = array();

	public function register( string $event_key, array $args ): void {
		$this->events[ $event_key ] = array(
			'label'     => $args['label'] ?? $event_key,
			'variables' => array_values( array_unique( array_map( 'strval', $args['variables'] ?? array() ) ) ),
		);
	}

	public function is_registered( string $event_key ): bool {
		return isset( $this->events[ $event_key ] );
	}

	/**
	 * @return string[] Allowed variable names for an event, or the global variable set if unregistered.
	 */
	public function variables_for( string $event_key ): array {
		if ( isset( $this->events[ $event_key ] ) ) {
			return $this->events[ $event_key ]['variables'];
		}

		return array( 'site_name', 'site_url' );
	}

	/**
	 * @return array<string,array{label:string,variables:string[]}>
	 */
	public function all(): array {
		return $this->events;
	}

	public function label_for( string $event_key ): string {
		return $this->events[ $event_key ]['label'] ?? $event_key;
	}
}
