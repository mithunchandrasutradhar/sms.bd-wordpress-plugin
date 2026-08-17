<?php
namespace SmsBd\Templates;

use SmsBd\Core\EventRegistry;
use SmsBd\Core\TemplateEngine;
use SmsBd\Database\TemplatesRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD + validation glue between the admin Template editor and the DB layer.
 */
class TemplateManager {

	private TemplatesRepository $repository;
	private EventRegistry $events;

	public function __construct( TemplatesRepository $repository, EventRegistry $events ) {
		$this->repository = $repository;
		$this->events     = $events;
	}

	/**
	 * @param array{name:string,event:string,message:string,recipient_type:string,sender_id?:string,content_id?:string,enabled?:bool} $data
	 * @return array{id:int,warnings:string[]}
	 */
	public function save( array $data, ?int $id = null ): array {
		$sanitized = array(
			'name'           => sanitize_text_field( $data['name'] ?? '' ),
			'event'          => sanitize_text_field( $data['event'] ?? '' ),
			'message'        => sanitize_textarea_field( $data['message'] ?? '' ),
			'recipient_type' => sanitize_text_field( $data['recipient_type'] ?? 'customer' ),
			'sender_id'      => isset( $data['sender_id'] ) ? sanitize_text_field( $data['sender_id'] ) : null,
			'content_id'     => isset( $data['content_id'] ) ? sanitize_text_field( $data['content_id'] ) : null,
			'enabled'        => empty( $data['enabled'] ) ? 0 : 1,
		);

		$warnings = $this->validate( $sanitized['message'], $sanitized['event'] );

		if ( $id ) {
			$this->repository->update( $id, $sanitized );
		} else {
			$id = $this->repository->insert( $sanitized );
		}

		return array(
			'id'       => $id,
			'warnings' => $warnings,
		);
	}

	/**
	 * @return string[] Human-readable warnings (unknown variables, invalid syntax).
	 */
	public function validate( string $message, string $event ): array {
		$warnings = array();

		if ( ! preg_match_all( '/\{([a-z0-9_]*)\}/i', $message, $malformed_check ) && false !== strpos( $message, '{' ) ) {
			$warnings[] = __( 'The template contains an unclosed or invalid {variable} tag.', 'smsbd' );
		}

		$allowed = $this->events->variables_for( $event );
		$unknown = TemplateEngine::unknown_variables( $message, $allowed );

		if ( ! empty( $unknown ) ) {
			$warnings[] = sprintf(
				/* translators: %s: comma separated list of variable names */
				__( 'Unknown or unavailable variables for this event: %s', 'smsbd' ),
				implode( ', ', array_map( static fn( $v ) => '{' . $v . '}', $unknown ) )
			);
		}

		return $warnings;
	}

	public function duplicate( int $id ): ?int {
		$template = $this->repository->find( $id );

		if ( ! $template ) {
			return null;
		}

		return $this->repository->insert(
			array(
				/* translators: %s: original template name */
				'name'           => sprintf( __( '%s (Copy)', 'smsbd' ), $template->name ),
				'event'          => $template->event,
				'message'        => $template->message,
				'recipient_type' => $template->recipient_type,
				'sender_id'      => $template->sender_id,
				'content_id'     => $template->content_id,
				'enabled'        => 0,
			)
		);
	}

	public function restore_defaults(): void {
		foreach ( TemplatesRepository::default_templates() as $default ) {
			// Existence, not "enabled" — several defaults (the admin alert
			// templates) are intentionally seeded disabled, and using
			// find_enabled_for_event() here would treat "seeded but
			// disabled" the same as "never seeded", inserting a duplicate
			// on every click.
			$existing = $this->repository->find_by_event( $default['event'] );

			if ( $existing ) {
				continue;
			}

			$this->repository->insert( $default );
		}
	}

	public function repository(): TemplatesRepository {
		return $this->repository;
	}
}
