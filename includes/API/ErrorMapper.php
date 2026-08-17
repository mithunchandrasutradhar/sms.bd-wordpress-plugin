<?php
namespace SmsBd\API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps sms.bd API error codes (§2) to human-readable messages + suggested action.
 *
 * UI code should never show a bare "Error 417" — always route through here so
 * it reads "Insufficient Balance (API Error 417)" plus what to do about it.
 */
class ErrorMapper {

	/**
	 * @return array<int,array{label:string,message:string,action:string,retryable:bool}>
	 */
	private static function table(): array {
		return array(
			0   => array(
				'label'     => __( 'Success', 'smsbd' ),
				'message'   => __( 'The request was submitted successfully.', 'smsbd' ),
				'action'    => '',
				'retryable' => false,
			),
			400 => array(
				'label'     => __( 'Missing or Invalid Parameter', 'smsbd' ),
				'message'   => __( 'The sms.bd API rejected the request because a required parameter was missing or invalid.', 'smsbd' ),
				'action'    => __( 'Check the recipient number, message, and sender ID, then try again.', 'smsbd' ),
				'retryable' => false,
			),
			403 => array(
				'label'     => __( 'Permission Denied', 'smsbd' ),
				'message'   => __( 'The sms.bd API rejected the request because the API key does not have permission for this action.', 'smsbd' ),
				'action'    => __( 'Verify your API key in Settings → API and confirm your account permissions with sms.bd.', 'smsbd' ),
				'retryable' => false,
			),
			404 => array(
				'label'     => __( 'Resource Not Found', 'smsbd' ),
				'message'   => __( 'The sms.bd API could not find the requested resource.', 'smsbd' ),
				'action'    => __( 'Confirm the request ID or endpoint is correct.', 'smsbd' ),
				'retryable' => false,
			),
			405 => array(
				'label'     => __( 'Authorization Required', 'smsbd' ),
				'message'   => __( 'The sms.bd API rejected the request because authorization is required or the API key is invalid.', 'smsbd' ),
				'action'    => __( 'Check that your API key is entered correctly in Settings → API.', 'smsbd' ),
				'retryable' => false,
			),
			409 => array(
				'label'     => __( 'Server Error', 'smsbd' ),
				'message'   => __( 'The sms.bd API encountered an unknown server-side error.', 'smsbd' ),
				'action'    => __( 'Try again in a few minutes. Contact sms.bd support if this continues.', 'smsbd' ),
				'retryable' => true,
			),
			410 => array(
				'label'     => __( 'Account Expired', 'smsbd' ),
				'message'   => __( 'Your sms.bd account has expired.', 'smsbd' ),
				'action'    => __( 'Renew your sms.bd account to continue sending SMS.', 'smsbd' ),
				'retryable' => false,
			),
			411 => array(
				'label'     => __( 'Reseller Account Expired', 'smsbd' ),
				'message'   => __( 'The reseller account associated with your sms.bd account has expired or been suspended.', 'smsbd' ),
				'action'    => __( 'Contact your sms.bd reseller to resolve this.', 'smsbd' ),
				'retryable' => false,
			),
			412 => array(
				'label'     => __( 'Invalid Schedule', 'smsbd' ),
				'message'   => __( 'The scheduled send time provided is invalid.', 'smsbd' ),
				'action'    => __( 'Choose a valid future date/time and try again.', 'smsbd' ),
				'retryable' => false,
			),
			413 => array(
				'label'     => __( 'Invalid Sender ID', 'smsbd' ),
				'message'   => __( 'The sms.bd API rejected this SMS because the Sender ID is not approved for your account.', 'smsbd' ),
				'action'    => __( 'Verify your approved Sender ID in your sms.bd account and update it in Settings.', 'smsbd' ),
				'retryable' => false,
			),
			414 => array(
				'label'     => __( 'Empty Message', 'smsbd' ),
				'message'   => __( 'The SMS message body was empty.', 'smsbd' ),
				'action'    => __( 'Check the template used for this event and make sure it renders a non-empty message.', 'smsbd' ),
				'retryable' => false,
			),
			415 => array(
				'label'     => __( 'Message Too Long', 'smsbd' ),
				'message'   => __( 'The SMS message exceeds the maximum allowed length.', 'smsbd' ),
				'action'    => __( 'Shorten the message template.', 'smsbd' ),
				'retryable' => false,
			),
			416 => array(
				'label'     => __( 'No Valid Number', 'smsbd' ),
				'message'   => __( 'The recipient number is not a valid, deliverable number.', 'smsbd' ),
				'action'    => __( 'Confirm the recipient phone number is correct.', 'smsbd' ),
				'retryable' => false,
			),
			417 => array(
				'label'     => __( 'Insufficient Balance', 'smsbd' ),
				'message'   => __( 'The sms.bd API rejected this SMS because the account balance is insufficient.', 'smsbd' ),
				'action'    => __( 'Add SMS credits to your sms.bd account and try again.', 'smsbd' ),
				'retryable' => false,
			),
			420 => array(
				'label'     => __( 'Content Blocked', 'smsbd' ),
				'message'   => __( 'The sms.bd API blocked this message content.', 'smsbd' ),
				'action'    => __( 'Review the message content against sms.bd content policies, or use an approved Content ID.', 'smsbd' ),
				'retryable' => false,
			),
		);
	}

	/**
	 * @return array{label:string,message:string,action:string,retryable:bool}
	 */
	public static function map( int $code ): array {
		$table = self::table();

		if ( isset( $table[ $code ] ) ) {
			return $table[ $code ];
		}

		return array(
			'label'     => __( 'Unknown Error', 'smsbd' ),
			'message'   => __( 'The sms.bd API returned an unrecognized error code.', 'smsbd' ),
			'action'    => __( 'Check the sms.bd API documentation or contact support with this error code.', 'smsbd' ),
			'retryable' => false,
		);
	}

	/**
	 * Full "Label (API Error N)" display string, per §42.
	 */
	public static function display( int $code ): string {
		$entry = self::map( $code );

		if ( 0 === $code ) {
			return $entry['label'];
		}

		return sprintf( '%s (API Error %d)', $entry['label'], $code );
	}

	public static function is_retryable( int $code ): bool {
		return self::map( $code )['retryable'];
	}

	/**
	 * Whether this error code has a specific entry in the mapping table
	 * (as opposed to falling back to the generic "Unknown Error" catch-all).
	 */
	public static function is_known( int $code ): bool {
		return isset( self::table()[ $code ] );
	}
}
