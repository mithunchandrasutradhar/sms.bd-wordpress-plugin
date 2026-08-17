<?php
/**
 * Step 2 — API Connection.
 *
 * "Test Connection" runs inline via AJAX against wp_ajax_smsbd_test_connection
 * (owned by a concurrently developed AjaxHandlers class). A failed test does
 * not block the admin from proceeding — they can fix it later from Settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$has_key           = '' !== (string) get_option( 'smsbd_api_key', '' );
$test_connection_nonce = wp_create_nonce( 'smsbd_test_connection' );
?>
<h2><?php esc_html_e( 'Connect Your sms.bd Account', 'smsbd' ); ?></h2>
<p><?php esc_html_e( 'Enter your sms.bd API key. You can find this in your sms.bd account dashboard.', 'smsbd' ); ?></p>

<form method="post">
	<?php wp_nonce_field( 'smsbd_setup_step_2' ); ?>
	<input type="hidden" name="smsbd_setup_step" value="2" />

	<table class="form-table smssbd-form-table" role="presentation">
		<tr>
			<th scope="row"><label for="smsbd_api_key"><?php esc_html_e( 'API Key', 'smsbd' ); ?></label></th>
			<td>
				<input type="password" id="smsbd_api_key" name="smsbd_api_key" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr__( '•••••••• (leave blank to keep current key)', 'smsbd' ); ?>" />
				<p class="description">
					<?php
					if ( $has_key ) {
						esc_html_e( 'An API key is currently saved. Leave this field blank to keep it unchanged.', 'smsbd' );
					} else {
						esc_html_e( 'No API key saved yet.', 'smsbd' );
					}
					?>
				</p>
			</td>
		</tr>
	</table>

	<p>
		<button type="button" id="smssbd-wizard-test-connection" class="button"><?php esc_html_e( 'Test Connection', 'smsbd' ); ?></button>
		<span id="smssbd-wizard-test-connection-spinner" class="spinner" style="float:none;"></span>
	</p>

	<div id="smssbd-wizard-test-connection-result" aria-live="polite"></div>

	<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Next', 'smsbd' ); ?></button></p>
</form>

<noscript>
	<p><em><?php esc_html_e( 'Enable JavaScript to test the connection inline. You can still save your API key and proceed with Next.', 'smsbd' ); ?></em></p>
</noscript>

<script type="text/javascript">
( function ( $ ) {
	'use strict';

	$( function () {
		$( '#smssbd-wizard-test-connection' ).on( 'click', function () {
			var $button  = $( this );
			var $spinner = $( '#smssbd-wizard-test-connection-spinner' );
			var $result  = $( '#smssbd-wizard-test-connection-result' );

			$button.prop( 'disabled', true );
			$spinner.addClass( 'is-active' );
			$result.empty();

			$.post(
				ajaxurl,
				{
					action: 'smsbd_test_connection',
					nonce:  '<?php echo esc_js( $test_connection_nonce ); ?>'
				}
			).done( function ( response ) {
				var data = ( response && response.data ) ? response.data : {};
				var text = data.message || '';

				if ( data.balance ) {
					text += ' (<?php echo esc_js( __( 'Balance:', 'smsbd' ) ); ?> ' + data.balance + ')';
				}

				var noticeClass = ( response && response.success ) ? 'notice-success' : 'notice-error';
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
