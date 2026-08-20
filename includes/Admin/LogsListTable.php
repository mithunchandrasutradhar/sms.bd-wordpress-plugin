<?php
namespace SmsBd\Admin;

use SmsBd\Core\Capabilities;
use SmsBd\Core\PhoneNumber;
use SmsBd\Database\MessagesRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Renders the SMS Logs table (§15) with filtering + pagination delegated to
 * MessagesRepository::query().
 */
class LogsListTable extends \WP_List_Table {

	private const PER_PAGE = 20;

	/** Recognized delivery statuses (§15 "Log statuses"), used for badge modifiers. */
	private const KNOWN_STATUSES = array( 'queued', 'sending', 'submitted', 'delivered', 'failed', 'rejected' );

	private MessagesRepository $repository;

	public function __construct( MessagesRepository $repository ) {
		parent::__construct(
			array(
				'singular' => 'log',
				'plural'   => 'logs',
				'ajax'     => false,
			)
		);

		$this->repository = $repository;
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns(): array {
		return array(
			'id'              => __( 'ID', 'smsbd' ),
			'created_at'      => __( 'Date', 'smsbd' ),
			'event_type'      => __( 'Event', 'smsbd' ),
			'order_id'        => __( 'Order', 'smsbd' ),
			'recipient'       => __( 'Recipient', 'smsbd' ),
			'message'         => __( 'Message', 'smsbd' ),
			'delivery_status' => __( 'Status', 'smsbd' ),
			'request_id'      => __( 'Request ID', 'smsbd' ),
			'api_response'    => __( 'API Response', 'smsbd' ),
			'charge'          => __( 'Charge', 'smsbd' ),
			'source'          => __( 'Source', 'smsbd' ),
			'actions'         => __( 'Actions', 'smsbd' ),
		);
	}

	public function no_items(): void {
		esc_html_e( 'No SMS logs yet. Once messages are sent, their delivery history will show up here.', 'smsbd' );
	}

	/**
	 * @param object $item
	 */
	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'id':
				return esc_html( (string) $item->id );

			case 'created_at':
				$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

				return esc_html( mysql2date( $format, $item->created_at ) );

			case 'event_type':
				return esc_html( $item->event_type );

			case 'request_id':
				return $item->request_id ? esc_html( $item->request_id ) : '&#8212;';

			case 'charge':
				return ( null !== $item->charge && '' !== $item->charge ) ? esc_html( (string) $item->charge ) : '&#8212;';

			case 'source':
				return esc_html( $item->source );

			case 'order_id':
				if ( empty( $item->order_id ) ) {
					return '&#8212;';
				}

				if ( function_exists( 'wc_get_order' ) && function_exists( 'get_edit_post_link' ) ) {
					$edit_link = get_edit_post_link( (int) $item->order_id );

					if ( $edit_link ) {
						return sprintf( '<a href="%s">#%d</a>', esc_url( $edit_link ), (int) $item->order_id );
					}
				}

				return '#' . (int) $item->order_id;

			default:
				return '';
		}
	}

	/**
	 * Phone numbers are masked by default (§15 privacy). Users holding
	 * MANAGE_SETTINGS get an inline reveal toggle handled by assets/js/admin.js.
	 *
	 * @param object $item
	 */
	public function column_recipient( $item ): string {
		$masked = PhoneNumber::mask( (string) $item->recipient );

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return esc_html( $masked );
		}

		$id = 'smssbd-recipient-' . (int) $item->id;

		return sprintf(
			'<span id="%1$s-masked">%2$s</span><span id="%1$s-full" class="smssbd-reveal" hidden>%3$s</span> <button type="button" class="smssbd-reveal-toggle" data-target="%1$s" data-label-reveal="%4$s" data-label-hide="%5$s">%4$s</button>',
			esc_attr( $id ),
			esc_html( $masked ),
			esc_html( (string) $item->recipient ),
			esc_attr__( 'Reveal', 'smsbd' ),
			esc_attr__( 'Hide', 'smsbd' )
		);
	}

	/**
	 * The exact text this plugin sent to the API's message parameter — shown
	 * verbatim (not masked, unlike the recipient) since seeing precisely
	 * what left this site, character for character, is the point: it's the
	 * only way to tell "our template produced this" apart from "the gateway
	 * altered/appended something after we sent it."
	 *
	 * @param object $item
	 */
	public function column_message( $item ): string {
		$text = (string) $item->message;

		if ( '' === $text ) {
			return '&#8212;';
		}

		// Clamped to 3 lines by CSS (-webkit-line-clamp adds the trailing
		// "…" itself); the title attribute surfaces the full text as a
		// native hover tooltip rather than needing a click-to-expand control.
		return sprintf(
			'<span class="smssbd-log-message" title="%1$s">%2$s</span>',
			esc_attr( $text ),
			esc_html( $text )
		);
	}

	/**
	 * Status badge: the text label is always shown alongside color, never
	 * color alone (§40 accessibility). Unrecognized statuses fall back to
	 * the "unknown" modifier rather than being hidden or guessed at.
	 *
	 * @param object $item
	 */
	public function column_delivery_status( $item ): string {
		$status   = strtolower( (string) $item->delivery_status );
		$modifier = in_array( $status, self::KNOWN_STATUSES, true ) ? $status : 'unknown';
		$label    = $this->status_label( $modifier, $status );

		$refresh = '';

		if ( ! empty( $item->request_id ) && ! in_array( $status, array( 'delivered', 'failed', 'rejected' ), true ) ) {
			$refresh = sprintf(
				' <button type="button" class="smssbd-refresh-delivery button-link" data-message-id="%d">%s</button>',
				(int) $item->id,
				esc_html__( 'Refresh', 'smsbd' )
			);
		}

		return sprintf(
			'<span class="smssbd-badge smssbd-badge--%1$s">%2$s</span>%3$s',
			esc_attr( $modifier ),
			esc_html( $label ),
			$refresh
		);
	}

	/**
	 * Manual resend (§32/§66) — re-sends the exact stored message to the
	 * same recipient as a brand new send attempt. Gated on SEND_SMS (not
	 * just VIEW_LOGS) since it consumes SMS balance like any other send.
	 *
	 * @param object $item
	 */
	public function column_actions( $item ): string {
		if ( ! current_user_can( Capabilities::SEND_SMS ) ) {
			return '&#8212;';
		}

		return sprintf(
			'<button type="button" class="smssbd-resend-message button-link" data-message-id="%d" data-confirm="%s">%s</button>',
			(int) $item->id,
			esc_attr__( 'Resend this message now? This will consume SMS balance.', 'smsbd' ),
			esc_html__( 'Resend', 'smsbd' )
		);
	}

	private function status_label( string $modifier, string $raw_status ): string {
		$labels = array(
			'queued'    => __( 'Queued', 'smsbd' ),
			'sending'   => __( 'Sending', 'smsbd' ),
			'submitted' => __( 'Submitted', 'smsbd' ),
			'delivered' => __( 'Delivered', 'smsbd' ),
			'failed'    => __( 'Failed', 'smsbd' ),
			'rejected'  => __( 'Rejected', 'smsbd' ),
			'unknown'   => __( 'Unknown', 'smsbd' ),
		);

		if ( isset( $labels[ $modifier ] ) ) {
			return $labels[ $modifier ];
		}

		return '' !== $raw_status ? ucfirst( $raw_status ) : $labels['unknown'];
	}

	/**
	 * The raw-ish API response for this send — request status on success
	 * (e.g. "submitted"), or the human-readable "Label (API Error N)" form
	 * ErrorMapper already produced on failure (never a bare code, §42).
	 * Deliberately never includes the API key or any other credential: only
	 * api_status/api_message ever land here, and neither field is ever
	 * populated with the key (see SmsBdApiClient — the key is a request
	 * parameter, never part of the response it parses).
	 *
	 * @param object $item
	 */
	public function column_api_response( $item ): string {
		$has_error = ! empty( $item->api_error ) && '0' !== (string) $item->api_error;

		if ( $has_error ) {
			return esc_html( (string) $item->api_message );
		}

		if ( ! empty( $item->api_status ) ) {
			return esc_html( ucfirst( (string) $item->api_status ) );
		}

		return '&#8212;';
	}

	public function prepare_items(): void {
		$filters = array(
			'status'     => sanitize_text_field( wp_unslash( $_GET['status'] ?? '' ) ),
			'event'      => sanitize_text_field( wp_unslash( $_GET['event'] ?? '' ) ),
			'recipient'  => sanitize_text_field( wp_unslash( $_GET['recipient'] ?? '' ) ),
			'order_id'   => isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0,
			'user_id'    => isset( $_GET['user_id'] ) ? absint( wp_unslash( $_GET['user_id'] ) ) : 0,
			'request_id' => sanitize_text_field( wp_unslash( $_GET['request_id'] ?? '' ) ),
			'error_code' => sanitize_text_field( wp_unslash( $_GET['error_code'] ?? '' ) ),
			'date_from'  => sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) ),
			'date_to'    => sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) ),
		);

		$filters = array_filter(
			$filters,
			static function ( $value ) {
				return '' !== $value && 0 !== $value;
			}
		);

		$page   = $this->get_pagenum();
		$result = $this->repository->query( $filters, self::PER_PAGE, $page );

		$this->items = $result['rows'];

		$this->_column_headers = array( $this->get_columns(), array(), array() );

		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => self::PER_PAGE,
				'total_pages' => (int) ceil( $result['total'] / self::PER_PAGE ),
			)
		);
	}
}
