<?php
namespace SmsBd\API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalized API response shape (§68) so UI/consuming code never touches raw
 * sms.bd JSON directly. Future API changes are absorbed inside SmsBdApiClient.
 */
class ApiResponse {

	public bool $success;
	public ?string $request_id;
	public ?string $status;
	public string $message;
	public int $error_code;
	public ?string $charge;
	public bool $retryable;
	public array $raw;

	public function __construct(
		bool $success,
		?string $request_id,
		?string $status,
		string $message,
		int $error_code,
		?string $charge = null,
		bool $retryable = false,
		array $raw = array()
	) {
		$this->success     = $success;
		$this->request_id  = $request_id;
		$this->status      = $status;
		$this->message     = $message;
		$this->error_code  = $error_code;
		$this->charge      = $charge;
		$this->retryable   = $retryable;
		$this->raw         = $raw;
	}

	public static function success( string $request_id, string $status = 'submitted', ?string $charge = null, array $raw = array() ): self {
		return new self( true, $request_id, $status, ErrorMapper::map( 0 )['message'], 0, $charge, false, $raw );
	}

	public static function error( int $error_code, ?string $override_message = null, array $raw = array() ): self {
		$mapped = ErrorMapper::map( $error_code );

		return new self(
			false,
			null,
			'failed',
			$override_message ?? ErrorMapper::display( $error_code ),
			$error_code,
			null,
			$mapped['retryable'],
			$raw
		);
	}

	/**
	 * A transport-level failure (network/timeout) with no API error code —
	 * treated as retryable per §66.
	 */
	public static function transport_error( string $message, array $raw = array() ): self {
		return new self( false, null, 'failed', $message, -1, null, true, $raw );
	}

	public function to_array(): array {
		return array(
			'success'    => $this->success,
			'request_id' => $this->request_id,
			'status'     => $this->status,
			'message'    => $this->message,
			'error_code' => $this->error_code,
			'charge'     => $this->charge,
			'retryable'  => $this->retryable,
		);
	}
}
