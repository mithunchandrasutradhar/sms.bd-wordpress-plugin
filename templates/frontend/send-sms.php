<?php
/**
 * Front-end partial: authenticated "send SMS" form ([smsbd_send_sms]).
 *
 * @package SmsBd
 * @var array $atts     Shortcode attributes (unused, reserved for future options).
 * @var bool  $can_send Whether the current user holds the smsbd_send_sms capability.
 */

namespace SmsBd\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $can_send ) ) {
	?>
	<div class="smssbd-otp-state smssbd-otp-state-static" data-state="error">
		<?php esc_html_e( 'You do not have permission to send SMS messages.', 'smsbd' ); ?>
	</div>
	<?php
	return;
}

$widget_id = 'smssbd-send-sms-' . wp_unique_id();
?>
<form id="<?php echo esc_attr( $widget_id ); ?>" class="smssbd-otp-form smssbd-send-sms-form">
	<div class="smssbd-field">
		<label for="<?php echo esc_attr( $widget_id ); ?>-to"><?php esc_html_e( 'Recipient Number', 'smsbd' ); ?></label>
		<input
			type="tel"
			id="<?php echo esc_attr( $widget_id ); ?>-to"
			name="to"
			class="smssbd-input"
			autocomplete="tel"
			placeholder="01XXXXXXXXX"
			required
		>
	</div>
	<div class="smssbd-field">
		<label for="<?php echo esc_attr( $widget_id ); ?>-message"><?php esc_html_e( 'Message', 'smsbd' ); ?></label>
		<textarea
			id="<?php echo esc_attr( $widget_id ); ?>-message"
			name="message"
			class="smssbd-input smssbd-textarea"
			rows="4"
			required
		></textarea>
	</div>
	<button type="submit" class="smssbd-button smssbd-button-primary" data-action="send-sms">
		<?php esc_html_e( 'Send SMS', 'smsbd' ); ?>
	</button>

	<div class="smssbd-otp-state" data-state="loading" hidden>
		<span class="smssbd-spinner" aria-hidden="true"></span>
		<span class="smssbd-otp-state-text"><?php esc_html_e( 'Sending…', 'smsbd' ); ?></span>
	</div>
	<div class="smssbd-otp-state" data-state="error" role="alert" hidden></div>
	<div class="smssbd-otp-state" data-state="success" role="status" hidden></div>
</form>
