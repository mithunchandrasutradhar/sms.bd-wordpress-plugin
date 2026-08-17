<?php
/**
 * Front-end partial: OTP registration widget ([smsbd_register]).
 *
 * @package SmsBd
 * @var array $atts Shortcode attributes (unused, reserved for future options).
 */

namespace SmsBd\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$widget_id = 'smssbd-register-' . wp_unique_id();
?>
<div
	id="<?php echo esc_attr( $widget_id ); ?>"
	class="smssbd-otp-widget"
	data-mode="register"
	data-request-endpoint="register-otp/request"
	data-verify-endpoint="register-otp/verify"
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

		<div class="smssbd-field-row">
			<div class="smssbd-field">
				<label for="<?php echo esc_attr( $widget_id ); ?>-first-name"><?php esc_html_e( 'First Name', 'smsbd' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $widget_id ); ?>-first-name" name="first_name" class="smssbd-input" autocomplete="given-name">
			</div>
			<div class="smssbd-field">
				<label for="<?php echo esc_attr( $widget_id ); ?>-last-name"><?php esc_html_e( 'Last Name', 'smsbd' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $widget_id ); ?>-last-name" name="last_name" class="smssbd-input" autocomplete="family-name">
			</div>
		</div>

		<div class="smssbd-field">
			<label for="<?php echo esc_attr( $widget_id ); ?>-email"><?php esc_html_e( 'Email Address', 'smsbd' ); ?></label>
			<input type="email" id="<?php echo esc_attr( $widget_id ); ?>-email" name="email" class="smssbd-input" autocomplete="email">
		</div>

		<div class="smssbd-field">
			<label for="<?php echo esc_attr( $widget_id ); ?>-password"><?php esc_html_e( 'Password', 'smsbd' ); ?></label>
			<input type="password" id="<?php echo esc_attr( $widget_id ); ?>-password" name="password" class="smssbd-input" autocomplete="new-password">
			<p class="smssbd-field-hint"><?php esc_html_e( 'Leave blank to have a password generated for you.', 'smsbd' ); ?></p>
		</div>

		<button type="submit" class="smssbd-button smssbd-button-primary" data-action="verify">
			<?php esc_html_e( 'Create Account', 'smsbd' ); ?>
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
