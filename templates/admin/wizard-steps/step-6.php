<?php
/**
 * Step 6 — Test SMS. Sending is optional; the wizard never blocks on it.
 */

use SmsBd\Core\TemplateEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$default_message = TemplateEngine::render(
	__( 'This is a test message from {site_name}.', 'smsbd' ),
	array( 'site_name' => get_bloginfo( 'name' ) )
);

$send_test_sms_nonce = wp_create_nonce( 'smsbd_send_test_sms' );
$default_sender_id   = get_option( 'smsbd_default_sender_id', '' );
?>
<h2><?php esc_html_e( 'Send a Test SMS', 'smsbd' ); ?></h2>

<div class="notice notice-warning inline smssbd-test-sms-warning">
	<p><strong><?php esc_html_e( 'Test SMS will consume SMS balance.', 'smsbd' ); ?></strong></p>
</div>

<p><?php esc_html_e( 'This step is optional — you can skip it and send a test later from the Send SMS page.', 'smsbd' ); ?></p>

<table class="form-table smssbd-form-table" role="presentation">
	<tr>
		<th scope="row"><label for="smssbd-wizard-test-recipient"><?php esc_html_e( 'Recipient', 'smsbd' ); ?></label></th>
		<td><input type="text" id="smssbd-wizard-test-recipient" class="regular-text" placeholder="8801XXXXXXXXX" /></td>
	</tr>
	<tr>
		<th scope="row"><label for="smssbd-wizard-test-message"><?php esc_html_e( 'Message', 'smsbd' ); ?></label></th>
		<td><textarea id="smssbd-wizard-test-message" rows="3" class="large-text"><?php echo esc_textarea( $default_message ); ?></textarea></td>
	</tr>
</table>

<p>
	<button type="button" id="smssbd-wizard-send-test-sms" class="button"><?php esc_html_e( 'Send Test SMS', 'smsbd' ); ?></button>
	<span id="smssbd-wizard-send-test-sms-spinner" class="spinner" style="float:none;"></span>
</p>

<div id="smssbd-wizard-send-test-sms-result" aria-live="polite"></div>

<noscript>
	<p><em><?php esc_html_e( 'Enable JavaScript to send a test SMS from this page. You can skip this step and continue.', 'smsbd' ); ?></em></p>
</noscript>

<form method="post">
	<?php wp_nonce_field( 'smsbd_setup_step_6' ); ?>
	<input type="hidden" name="smsbd_setup_step" value="6" />
	<p>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Next', 'smsbd' ); ?></button>
		<button type="submit" class="button smssbd-wizard-skip"><?php esc_html_e( 'Skip', 'smsbd' ); ?></button>
	</p>
</form>

<script type="text/javascript">
( function ( $ ) {
	'use strict';

	$( function () {
		$( '#smssbd-wizard-send-test-sms' ).on( 'click', function () {
			var $button    = $( this );
			var $spinner   = $( '#smssbd-wizard-send-test-sms-spinner' );
			var $result    = $( '#smssbd-wizard-send-test-sms-result' );
			var recipient  = $.trim( $( '#smssbd-wizard-test-recipient' ).val() );
			var message    = $.trim( $( '#smssbd-wizard-test-message' ).val() );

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
					action:    'smsbd_send_test_sms',
					nonce:     '<?php echo esc_js( $send_test_sms_nonce ); ?>',
					to:        recipient,
					message:   message,
					sender_id: '<?php echo esc_js( $default_sender_id ); ?>'
				}
			).done( function ( response ) {
				var data        = ( response && response.data ) ? response.data : {};
				var text        = data.message || '';
				var noticeClass = ( response && response.success ) ? 'notice-success' : 'notice-error';

				if ( data.request_id ) {
					text += ' (<?php echo esc_js( __( 'Request ID:', 'smsbd' ) ); ?> ' + data.request_id + ')';
				}

				$result.html( '<div class="notice ' + noticeClass + ' inline"><p>' + text + '</p></div>' );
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
