<?php
/**
 * Front-end partial: My Account mobile verification widget ([smsbd_phone_verify]).
 *
 * Logged-in users only. Shows current verification status and, if the
 * account's mobile number isn't verified yet, the OTP widget wired to the
 * authenticated /account/mark-phone-verified route.
 *
 * @package SmsBd
 * @var array $atts Shortcode attributes (unused, reserved for future options).
 */

namespace SmsBd\Frontend;

use SmsBd\Core\PhoneNumber;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! is_user_logged_in() ) {
	?>
	<div class="smssbd-otp-state smssbd-otp-state-static" data-state="error">
		<?php esc_html_e( 'Please log in to verify your mobile number.', 'smsbd' ); ?>
	</div>
	<?php
	return;
}

$user_id      = get_current_user_id();
$phone        = (string) get_user_meta( $user_id, 'smsbd_phone', true );
$is_verified  = (bool) get_user_meta( $user_id, 'smsbd_phone_verified', true );
$widget_id    = 'smssbd-phone-verify-' . wp_unique_id();

if ( $is_verified && '' !== $phone ) {
	?>
	<div class="smssbd-otp-state smssbd-otp-state-static" data-state="success">
		<?php
		printf(
			/* translators: %s: masked mobile number */
			esc_html__( 'Your mobile number %s is verified.', 'smsbd' ),
			esc_html( PhoneNumber::mask( $phone ) )
		);
		?>
	</div>
	<?php
	return;
}
?>
<div
	id="<?php echo esc_attr( $widget_id ); ?>"
	class="smssbd-otp-widget"
	data-mode="verify"
	data-purpose="verify"
	data-request-endpoint="otp/request"
	data-verify-endpoint="account/mark-phone-verified"
>
	<form class="smssbd-otp-form" data-step="phone">
		<div class="smssbd-field">
			<label for="<?php echo esc_attr( $widget_id ); ?>-phone"><?php esc_html_e( 'Mobile Number', 'smsbd' ); ?></label>
			<input
				type="tel"
				id="<?php echo esc_attr( $widget_id ); ?>-phone"
				name="phone"
				class="smssbd-input"
				autocomplete="tel"
				placeholder="01XXXXXXXXX"
				value="<?php echo esc_attr( $phone ); ?>"
				required
			>
		</div>
		<button type="submit" class="smssbd-button smssbd-button-primary" data-action="send-code">
			<?php esc_html_e( 'Send Code', 'smsbd' ); ?>
		</button>
	</form>

	<form class="smssbd-otp-form" data-step="code" hidden>
		<p class="smssbd-otp-phone-display"></p>
		<div class="smssbd-field">
			<label for="<?php echo esc_attr( $widget_id ); ?>-code"><?php esc_html_e( 'Verification Code', 'smsbd' ); ?></label>
			<input
				type="text"
				id="<?php echo esc_attr( $widget_id ); ?>-code"
				name="code"
				class="smssbd-input smssbd-otp-code-input"
				inputmode="numeric"
				pattern="[0-9]*"
				maxlength="6"
				autocomplete="one-time-code"
				required
			>
		</div>
		<button type="submit" class="smssbd-button smssbd-button-primary" data-action="verify">
			<?php esc_html_e( 'Verify', 'smsbd' ); ?>
		</button>
		<div class="smssbd-otp-actions">
			<button type="button" class="smssbd-button smssbd-button-link" data-action="edit-number">
				<?php esc_html_e( 'Edit number', 'smsbd' ); ?>
			</button>
			<button type="button" class="smssbd-button smssbd-button-link" data-action="resend" disabled>
				<?php esc_html_e( 'Resend code', 'smsbd' ); ?>
				<span class="smssbd-resend-countdown"></span>
			</button>
		</div>
	</form>

	<div class="smssbd-otp-state" data-state="loading" hidden>
		<span class="smssbd-spinner" aria-hidden="true"></span>
		<span class="smssbd-otp-state-text"><?php esc_html_e( 'Please wait…', 'smsbd' ); ?></span>
	</div>
	<div class="smssbd-otp-state" data-state="error" role="alert" hidden></div>
	<div class="smssbd-otp-state" data-state="success" role="status" hidden></div>
</div>
