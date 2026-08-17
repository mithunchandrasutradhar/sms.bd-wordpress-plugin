<?php
namespace SmsBd\Core;

use SmsBd\API\ApiResponse;
use SmsBd\API\SmsBdApiClient;
use SmsBd\Database\MessagesRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The single centralized SMS send path (§6). Every caller — WooCommerce
 * integration, OTP, test SMS, third-party code via smsbd()->send() — goes
 * through here so validation, logging, hooks and duplicate prevention are
 * applied uniformly exactly once.
 */
class SmsService {

	private MessagesRepository $messages;

	public function __construct( MessagesRepository $messages ) {
		$this->messages = $messages;
	}

	/**
	 * @param array{
	 *   to:string,
	 *   message:string,
	 *   sender_id?:string,
	 *   content_id?:string,
	 *   event_type?:string,
	 *   source?:string,
	 *   user_id?:int,
	 *   order_id?:int,
	 *   template_id?:int,
	 *   dedupe?:bool
	 * } $args
	 */
	public function send( array $args ): ApiResponse {
		$args = wp_parse_args(
			$args,
			array(
				'sender_id'   => get_option( 'smsbd_default_sender_id', '' ),
				'content_id'  => '',
				'event_type'  => 'custom',
				'source'      => 'core',
				'user_id'     => null,
				'order_id'    => null,
				'template_id' => null,
				'dedupe'      => true,
			)
		);

		/**
		 * Fires before any validation/sending happens.
		 *
		 * @param array $args
		 */
		do_action( 'smsbd_before_send', $args );

		/**
		 * Filter whether this send should proceed at all.
		 *
		 * @param bool  $should_send
		 * @param array $args
		 */
		if ( ! apply_filters( 'smsbd_should_send', true, $args ) ) {
			Logger::debug( 'Send suppressed by smsbd_should_send filter', array( 'event_type' => $args['event_type'] ) );

			return ApiResponse::error( 400, __( 'Sending was suppressed by a filter.', 'smsbd' ) );
		}

		$recipient = PhoneNumber::normalize( (string) $args['to'] );

		/**
		 * Filter the normalized recipient right before sending.
		 *
		 * @param string|null $recipient
		 * @param array       $args
		 */
		$recipient = apply_filters( 'smsbd_recipient_before_send', $recipient, $args );

		if ( empty( $recipient ) ) {
			return $this->fail_without_row( 416, $args );
		}

		/**
		 * Filter the final message body before sending.
		 *
		 * @param string $message
		 * @param array  $args
		 */
		$message = apply_filters( 'smsbd_message_before_send', (string) $args['message'], $args );

		if ( '' === trim( $message ) ) {
			return $this->fail_without_row( 414, $args );
		}

		/**
		 * Filter the sender ID used for this send.
		 *
		 * @param string $sender_id
		 * @param array  $args
		 */
		$sender_id = apply_filters( 'smsbd_sender_id', (string) $args['sender_id'], $args );

		if ( $args['dedupe'] && 'custom' !== $args['event_type'] ) {
			if ( $this->messages->has_recent_duplicate( $args['event_type'], $args['order_id'] ? (int) $args['order_id'] : null, $recipient ) ) {
				Logger::debug( 'Duplicate send prevented', array( 'event_type' => $args['event_type'], 'order_id' => $args['order_id'] ) );

				return ApiResponse::error( 400, __( 'This notification was already sent for this event.', 'smsbd' ) );
			}
		}

		$message_id = $this->messages->insert(
			array(
				'user_id'     => $args['user_id'] ? (int) $args['user_id'] : null,
				'order_id'    => $args['order_id'] ? (int) $args['order_id'] : null,
				'event_type'  => (string) $args['event_type'],
				'template_id' => $args['template_id'] ? (int) $args['template_id'] : null,
				'recipient'   => $recipient,
				'message'     => $message,
				'sender_id'   => $sender_id ?: null,
				'content_id'  => $args['content_id'] ?: null,
				'source'      => (string) $args['source'],
				'ip_address'  => $this->client_ip(),
			)
		);

		/**
		 * Fires once the message row has been queued for sending.
		 *
		 * @param int   $message_id
		 * @param array $args
		 */
		do_action( 'smsbd_message_queued', $message_id, $args );

		$response = $this->dispatch(
			array(
				'to'         => $recipient,
				'message'    => $message,
				'sender_id'  => $sender_id,
				'content_id' => $args['content_id'],
			)
		);

		$this->store_result( $message_id, $response );

		/**
		 * Filter the data about to be recorded to the log, e.g. to redact/augment.
		 *
		 * @param array       $log_data
		 * @param ApiResponse $response
		 */
		apply_filters( 'smsbd_log_data', array( 'message_id' => $message_id, 'response' => $response->to_array() ), $response );

		if ( $response->success ) {
			/**
			 * Fires after a successful send.
			 *
			 * @param ApiResponse $response
			 * @param array       $args
			 */
			do_action( 'smsbd_after_send', $response, $args );
		} else {
			/**
			 * Fires after a failed send.
			 *
			 * @param ApiResponse $response
			 * @param array       $args
			 */
			do_action( 'smsbd_send_failed', $response, $args );
		}

		return $response;
	}

	/**
	 * Send with an inline retry loop for retryable (transport/5xx) failures.
	 * Background/queued retry is a Phase-2 concern (§31); this covers §6's
	 * "retry temporary failures where configured" for the synchronous path.
	 */
	private function dispatch( array $request_args ): ApiResponse {
		/**
		 * Filter how many *additional* attempts to make after the first, for
		 * retryable errors only. Defaults to 0 (no automatic retry) since
		 * this happens synchronously within the current request.
		 *
		 * @param int $retry_count
		 */
		$retry_count = max( 0, (int) apply_filters( 'smsbd_retry_count', 0 ) );

		$client   = $this->api_client();
		$response = $client->sendSms( $request_args );

		$attempts = 0;

		while ( ! $response->success && $response->retryable && $attempts < $retry_count ) {
			++$attempts;
			$response = $client->sendSms( $request_args );
		}

		return $response;
	}

	private function api_client(): SmsBdApiClient {
		$api_key = (string) get_option( 'smsbd_api_key', '' );
		$timeout = (int) get_option( 'smsbd_api_timeout', 15 );

		return new SmsBdApiClient( $api_key, $timeout );
	}

	private function store_result( int $message_id, ApiResponse $response ): void {
		if ( $response->success ) {
			$this->messages->update(
				$message_id,
				array(
					'request_id'      => $response->request_id,
					'api_status'      => $response->status,
					'delivery_status' => 'submitted',
					'charge'          => $response->charge,
					'api_error'       => '0',
					'api_message'     => $response->message,
				)
			);
		} else {
			$this->messages->update(
				$message_id,
				array(
					'delivery_status' => 'failed',
					'api_error'       => (string) $response->error_code,
					'api_message'     => $response->message,
				)
			);
		}
	}

	private function fail_without_row( int $error_code, array $args ): ApiResponse {
		$response = ApiResponse::error( $error_code );

		Logger::error(
			'SMS rejected before queueing',
			array(
				'event_type' => $args['event_type'] ?? 'custom',
				'error_code' => $error_code,
			)
		);

		/** @see SmsService::send() for the fully-fired variant */
		do_action( 'smsbd_send_failed', $response, $args );

		return $response;
	}

	public function get_report( string $request_id ): ApiResponse {
		return $this->api_client()->getReport( $request_id );
	}

	public function get_balance(): ApiResponse {
		return $this->api_client()->getBalance();
	}

	private function client_ip(): ?string {
		$ip = $_SERVER['REMOTE_ADDR'] ?? null;

		return $ip ? sanitize_text_field( wp_unslash( $ip ) ) : null;
	}
}
