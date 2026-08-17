<?php
/**
 * Send Test SMS screen (§18).
 *
 * The actual send happens via the wp_ajax_smsbd_send_test_sms action
 * (owned by a concurrently developed AjaxHandlers class); this template
 * only builds the form and its inline JS.
 */

use SmsBd\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( Capabilities::SEND_SMS ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'smsbd' ) );
}

$nonce             = wp_create_nonce( 'smsbd_send_test_sms' );
$default_sender_id = get_option( 'smsbd_default_sender_id', '' );
?>
<div class="wrap smssbd-send-sms">
	<h1><?php esc_html_e( 'Send SMS', 'smsbd' ); ?></h1>

	<div class="notice notice-warning smssbd-notice smssbd-test-sms-warning">
		<p><strong><?php esc_html_e( 'Test SMS will consume SMS balance.', 'smsbd' ); ?></strong></p>
	</div>

	<noscript>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'JavaScript is required to send a test SMS from this page. Please enable JavaScript in your browser and reload.', 'smsbd' ); ?></p>
		</div>
	</noscript>

	<table class="form-table smssbd-form-table" role="presentation">
		<tr>
			<th scope="row"><label for="smssbd-test-recipient"><?php esc_html_e( 'Recipient', 'smsbd' ); ?></label></th>
			<td><input type="text" id="smssbd-test-recipient" class="regular-text" placeholder="8801XXXXXXXXX" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="smssbd-test-message"><?php esc_html_e( 'Message', 'smsbd' ); ?></label></th>
			<td><textarea id="smssbd-test-message" rows="4" class="large-text"><?php echo esc_textarea( __( 'This is a test message.', 'smsbd' ) ); ?></textarea></td>
		</tr>
		<tr>
			<th scope="row"><label for="smssbd-test-sender-id"><?php esc_html_e( 'Sender ID', 'smsbd' ); ?></label></th>
			<td><input type="text" id="smssbd-test-sender-id" class="regular-text" value="<?php echo esc_attr( $default_sender_id ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="smssbd-test-content-id"><?php esc_html_e( 'Content ID (optional)', 'smsbd' ); ?></label></th>
			<td><input type="text" id="smssbd-test-content-id" class="regular-text" /></td>
		</tr>
	</table>

	<p>
		<button type="button" id="smssbd-test-sms-submit" class="button button-primary"><?php esc_html_e( 'Send Test SMS', 'smsbd' ); ?></button>
		<span id="smssbd-test-sms-spinner" class="spinner" style="float:none;"></span>
	</p>

	<div id="smssbd-test-sms-result" class="smssbd-test-sms-result" aria-live="polite"></div>
</div>

<script type="text/javascript">
( function ( $ ) {
	'use strict';

	$( function () {
		var $button   = $( '#smssbd-test-sms-submit' );
		var $spinner  = $( '#smssbd-test-sms-spinner' );
		var $result   = $( '#smssbd-test-sms-result' );

		$button.on( 'click', function () {
			var recipient = $.trim( $( '#smssbd-test-recipient' ).val() );
			var message   = $.trim( $( '#smssbd-test-message' ).val() );

			if ( '' === recipient || '' === message ) {
				$result.html( '<div class="notice notice-error inline"><p><?php echo esc_js( __( 'Recipient and message are required.', 'smsbd' ) ); ?></p></div>' );
				return;
			}

			$button.prop( 'disabled', true );
			$spinner.addClass( 'is-active' );
			$result.empty();

			$.post(
				ajaxurl,
				{
					action:     'smsbd_send_test_sms',
					nonce:      '<?php echo esc_js( $nonce ); ?>',
					to:         recipient,
					message:    message,
					sender_id:  $( '#smssbd-test-sender-id' ).val(),
					content_id: $( '#smssbd-test-content-id' ).val()
				}
			).done( function ( response ) {
				var data = ( response && response.data ) ? response.data : {};
				var rows = [];

				if ( data.request_id ) {
					rows.push( '<strong><?php echo esc_js( __( 'Request ID:', 'smsbd' ) ); ?></strong> ' + data.request_id );
				}

				if ( data.message ) {
					rows.push( '<strong><?php echo esc_js( __( 'API Message:', 'smsbd' ) ); ?></strong> ' + data.message );
				}

				if ( data.error_code ) {
					rows.push( '<strong><?php echo esc_js( __( 'Error Code:', 'smsbd' ) ); ?></strong> ' + data.error_code );
				}

				if ( data.charge ) {
					rows.push( '<strong><?php echo esc_js( __( 'Charge:', 'smsbd' ) ); ?></strong> ' + data.charge );
				}

				var noticeClass = ( response && response.success ) ? 'notice-success' : 'notice-error';

				if ( ! rows.length ) {
					rows.push( <?php echo wp_json_encode( __( 'No response details were returned.', 'smsbd' ) ); ?> );
				}

				$result.html( '<div class="notice ' + noticeClass + ' inline"><p>' + rows.join( '<br />' ) + '</p></div>' );
			} ).fail( function () {
				$result.html( '<div class="notice notice-error inline"><p><?php echo esc_js( __( 'The request could not be completed. Please try again.', 'smsbd' ) ); ?></p></div>' );
			} ).always( function () {
				$button.prop( 'disabled', false );
				$spinner.removeClass( 'is-active' );
			} );
		} );
	} );
}( jQuery ) );
</script>
