<?php
namespace SmsBd\API;

use SmsBd\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTTP client for the sms.bd API, using WordPress HTTP APIs (§6/§67).
 *
 * NOTE on response parsing: §2/§89 direct that field names must ultimately
 * track the live sms.bd API documentation. Parsing here is deliberately
 * tolerant of a few common field-name variants (error/error_code,
 * msg/message, request_id nested under `data`, etc.) so that a live account
 * can be validated and this mapping adjusted without touching call sites —
 * everything downstream only ever sees the normalized ApiResponse.
 */
class SmsBdApiClient {

	private const BASE_URL = 'https://api.sms.net.bd';

	private string $api_key;
	private int $timeout;

	public function __construct( string $api_key, int $timeout = 15 ) {
		$this->api_key = $api_key;
		$this->timeout = max( 5, $timeout );
	}

	/**
	 * @param array{to:string,message:string,sender_id?:string,content_id?:string,schedule?:string} $args
	 */
	public function sendSms( array $args ): ApiResponse {
		if ( '' === trim( $this->api_key ) ) {
			return ApiResponse::error( 405, __( 'No sms.bd API key is configured.', 'smsbd' ) );
		}

		$body = array(
			'api_key' => $this->api_key,
			'msg'     => $args['message'],
			'to'      => $args['to'],
		);

		foreach ( array( 'sender_id', 'content_id', 'schedule' ) as $optional ) {
			if ( ! empty( $args[ $optional ] ) ) {
				$body[ $optional ] = $args[ $optional ];
			}
		}

		/**
		 * Filter the sendsms endpoint URL before the request is made.
		 *
		 * @param string $endpoint
		 */
		$endpoint = apply_filters( 'smsbd_api_endpoint', self::BASE_URL . '/sendsms', 'sendsms' );

		$response = $this->request( 'POST', $endpoint, $body );

		return $this->parse_send_response( $response );
	}

	public function getReport( string $request_id ): ApiResponse {
		if ( '' === trim( $this->api_key ) ) {
			return ApiResponse::error( 405, __( 'No sms.bd API key is configured.', 'smsbd' ) );
		}

		$endpoint = apply_filters( 'smsbd_api_endpoint', self::BASE_URL . '/report/request/' . rawurlencode( $request_id ) . '/', 'report' );
		$endpoint = add_query_arg( 'api_key', rawurlencode( $this->api_key ), $endpoint );

		$response = $this->request( 'GET', $endpoint, array() );

		return $this->parse_report_response( $response );
	}

	/**
	 * @return ApiResponse Uses $charge to carry the balance value on success.
	 */
	public function getBalance(): ApiResponse {
		if ( '' === trim( $this->api_key ) ) {
			return ApiResponse::error( 405, __( 'No sms.bd API key is configured.', 'smsbd' ) );
		}

		$endpoint = apply_filters( 'smsbd_api_endpoint', self::BASE_URL . '/user/balance/', 'balance' );
		$endpoint = add_query_arg( 'api_key', rawurlencode( $this->api_key ), $endpoint );

		$response = $this->request( 'GET', $endpoint, array() );

		return $this->parse_balance_response( $response );
	}

	/**
	 * @return array{ok:bool,body:array,http_code:int}|array{ok:false,error:string}
	 */
	private function request( string $method, string $url, array $body ) {
		$started_at = microtime( true );

		/**
		 * Filter the wp_remote_* args before the request is sent.
		 *
		 * @param array $args
		 */
		$args = apply_filters(
			'smsbd_api_request_args',
			array(
				'timeout' => $this->timeout,
				'headers' => array( 'Accept' => 'application/json' ),
			),
			$url
		);

		if ( 'POST' === $method ) {
			$args['body'] = $body;
			$result       = wp_remote_post( $url, $args );
		} else {
			$request_url = empty( $body ) ? $url : add_query_arg( $body, $url );
			$result      = wp_remote_get( $request_url, $args );
		}

		$duration_ms = (int) round( ( microtime( true ) - $started_at ) * 1000 );

		if ( is_wp_error( $result ) ) {
			Logger::error(
				'sms.bd API request failed (transport)',
				array(
					'url'   => $url,
					'error' => $result->get_error_message(),
				)
			);

			return array(
				'ok'    => false,
				'error' => $result->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $result );
		$raw  = wp_remote_retrieve_body( $result );
		$json = json_decode( $raw, true );

		Logger::debug(
			'sms.bd API request',
			array(
				'url'         => $url,
				'http_code'   => $code,
				'duration_ms' => $duration_ms,
				'response'    => is_array( $json ) ? $json : $raw,
			)
		);

		update_option( 'smsbd_last_response_time_ms', $duration_ms, false );
		update_option( 'smsbd_last_response_at', current_time( 'mysql', true ), false );

		return array(
			'ok'        => true,
			'http_code' => $code,
			'body'      => is_array( $json ) ? $json : array(),
			'raw'       => $raw,
		);
	}

	private function parse_send_response( array $response ): ApiResponse {
		if ( empty( $response['ok'] ) ) {
			return ApiResponse::transport_error( $response['error'] ?? __( 'Could not reach the sms.bd API.', 'smsbd' ) );
		}

		if ( $response['http_code'] >= 500 ) {
			return ApiResponse::error( 409, null, $response['body'] );
		}

		$body       = $response['body'];
		$error_code = $this->extract_error_code( $body );

		if ( $error_code > 0 ) {
			return ApiResponse::error( $error_code, $this->override_message_for( $error_code, $body ), $body );
		}

		$request_id = (string) ( $body['request_id'] ?? $body['data']['request_id'] ?? $body['id'] ?? '' );

		if ( '' === $request_id ) {
			return ApiResponse::error( 409, __( 'The sms.bd API did not return a request ID.', 'smsbd' ), $body );
		}

		$charge = isset( $body['charge'] ) ? (string) $body['charge'] : ( isset( $body['data']['charge'] ) ? (string) $body['data']['charge'] : null );

		return ApiResponse::success( $request_id, (string) ( $body['status'] ?? 'submitted' ), $charge, $body );
	}

	private function parse_report_response( array $response ): ApiResponse {
		if ( empty( $response['ok'] ) ) {
			return ApiResponse::transport_error( $response['error'] ?? __( 'Could not reach the sms.bd API.', 'smsbd' ) );
		}

		$body       = $response['body'];
		$error_code = $this->extract_error_code( $body );

		if ( $error_code > 0 ) {
			return ApiResponse::error( $error_code, $this->override_message_for( $error_code, $body ), $body );
		}

		// The live report endpoint nests everything under `data`, with its
		// own field names (request_status/request_charge at the request
		// level, a per-recipient status/charge inside `data.recipients`) —
		// none of which are the flatter `status`/`recipient_status`/
		// `recipient_charge` this originally assumed. That mismatch meant
		// every refresh silently wrote the literal string "unknown" over a
		// perfectly good "submitted" status and left charge permanently
		// empty, even for messages that had genuinely been delivered — the
		// flatter names are kept as a fallback in case a different sms.bd
		// endpoint/version ever does return them directly.
		$data       = is_array( $body['data'] ?? null ) ? $body['data'] : array();
		$recipients = is_array( $data['recipients'] ?? null ) ? $data['recipients'] : array();
		$recipient  = is_array( $recipients[0] ?? null ) ? $recipients[0] : array();

		$request_id = (string) ( $data['request_id'] ?? $body['request_id'] ?? $body['id'] ?? '' );

		$raw_status = (string) ( $recipient['status'] ?? $data['request_status'] ?? $body['status'] ?? $body['recipient_status'] ?? '' );
		$status     = $this->map_delivery_status( $raw_status );

		$raw_charge = $recipient['charge'] ?? $data['request_charge'] ?? $body['recipient_charge'] ?? $body['charge'] ?? null;
		$charge     = null !== $raw_charge ? (string) $raw_charge : null;

		return ApiResponse::success( $request_id, $status, $charge, $body );
	}

	/**
	 * sms.bd's own report vocabulary ("Sent", "Complete", …) isn't the same
	 * set of words this plugin's delivery_status column uses (queued/
	 * sending/submitted/delivered/failed/rejected) — translate the values
	 * observed in practice. An unrecognized value falls back to 'submitted'
	 * (never the literal word "unknown", which used to get written straight
	 * into the database and show as a broken-looking badge even for a
	 * message that, in fact, went through fine).
	 */
	private function map_delivery_status( string $raw ): string {
		$normalized = strtolower( trim( $raw ) );

		$map = array(
			'sent'        => 'delivered',
			'delivered'   => 'delivered',
			'complete'    => 'delivered',
			'completed'   => 'delivered',
			'success'     => 'delivered',
			'failed'      => 'failed',
			'undelivered' => 'failed',
			'rejected'    => 'rejected',
			'pending'     => 'sending',
			'processing'  => 'sending',
			'queued'      => 'queued',
			'submitted'   => 'submitted',
		);

		return $map[ $normalized ] ?? 'submitted';
	}

	private function parse_balance_response( array $response ): ApiResponse {
		if ( empty( $response['ok'] ) ) {
			return ApiResponse::transport_error( $response['error'] ?? __( 'Could not reach the sms.bd API.', 'smsbd' ) );
		}

		$body       = $response['body'];
		$error_code = $this->extract_error_code( $body );

		if ( $error_code > 0 ) {
			return ApiResponse::error( $error_code, $this->override_message_for( $error_code, $body ), $body );
		}

		$balance = $body['balance'] ?? $body['data']['balance'] ?? null;

		if ( null === $balance ) {
			return ApiResponse::error( 409, __( 'The sms.bd API did not return an account balance.', 'smsbd' ), $body );
		}

		return ApiResponse::success( '', 'ok', (string) $balance, $body );
	}

	private function extract_error_code( array $body ): int {
		if ( isset( $body['error'] ) && is_numeric( $body['error'] ) ) {
			return (int) $body['error'];
		}

		if ( isset( $body['error_code'] ) && is_numeric( $body['error_code'] ) ) {
			return (int) $body['error_code'];
		}

		return 0;
	}

	private function extract_message( array $body ): string {
		return (string) ( $body['msg'] ?? $body['message'] ?? $body['error_message'] ?? '' );
	}

	/**
	 * For a recognized error code, ErrorMapper's own "Label (API Error N)"
	 * plus its suggested action is what the UI should show (§42) — so the
	 * raw API message is deliberately NOT used as an override here, even
	 * though sms.bd's own text is often reasonable, to keep messaging
	 * consistent and to append the actionable next step every time.
	 *
	 * The raw message is only surfaced when the code isn't one we recognize,
	 * where it's better diagnostic information than our generic fallback.
	 */
	private function override_message_for( int $error_code, array $body ): ?string {
		if ( ErrorMapper::is_known( $error_code ) ) {
			return null;
		}

		$raw = $this->extract_message( $body );

		return '' !== $raw ? $raw : null;
	}
}
