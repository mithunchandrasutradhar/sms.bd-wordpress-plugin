<?php
/**
 * Checkout OTP widget — injected via 'woocommerce_checkout_billing' /
 * 'woocommerce_after_checkout_billing_form' (classic checkout only, any
 * theme — see CheckoutOtp::register()). Deliberately does not touch/duplicate
 * the existing billing phone field (§46) — it reads that field's live value
 * via JS instead, and checkout-otp.js repositions this whole block to sit
 * directly after that field regardless of where the theme renders it.
 *
 * @var string|null $verified_phone Normalized phone already verified this
 *                                  session AND matching the current billing
 *                                  phone draft, if any
 *                                  (SmsBd\Integrations\WooCommerce\CheckoutOtp::matching_verified_phone()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="smssbd-checkout-otp" data-verified="<?php echo $verified_phone ? '1' : '0'; ?>">
	<div class="smssbd-checkout-otp-actions" data-smssbd-checkout-actions <?php echo $verified_phone ? 'hidden' : ''; ?>>
		<button type="button" class="smssbd-button" data-smssbd-checkout-send>
			<?php esc_html_e( 'Send Verification Code', 'smsbd' ); ?>
		</button>

		<div class="smssbd-checkout-otp-code" data-smssbd-checkout-code-row hidden>
			<input
				type="text"
				inputmode="numeric"
				autocomplete="one-time-code"
				maxlength="6"
				class="smssbd-input smssbd-otp-code-input"
				placeholder="<?php esc_attr_e( 'Enter code', 'smsbd' ); ?>"
				data-smssbd-checkout-code
			/>
			<button type="button" class="smssbd-button smssbd-button-primary" data-smssbd-checkout-verify>
				<?php esc_html_e( 'Verify', 'smsbd' ); ?>
			</button>
		</div>
	</div>

	<div class="smssbd-checkout-otp-status" data-smssbd-checkout-status>
		<?php if ( $verified_phone ) : ?>
			<p class="smssbd-otp-state smssbd-otp-state-static" data-state="success">
				<span class="smssbd-otp-state-icon" aria-hidden="true">&#10003;</span>
				<?php esc_html_e( 'Mobile number verified.', 'smsbd' ); ?>
			</p>
		<?php else : ?>
			<p class="smssbd-otp-state smssbd-otp-state-static" data-state="prompt">
				<span class="smssbd-otp-state-icon" aria-hidden="true">&#128274;</span>
				<?php esc_html_e( 'Please verify your mobile number by SMS before placing your order.', 'smsbd' ); ?>
			</p>
		<?php endif; ?>
	</div>

	<div class="smssbd-checkout-otp-toast" data-smssbd-checkout-toast hidden role="status" aria-live="polite">
		<span class="smssbd-otp-state-icon" aria-hidden="true">&#10003;</span>
		<span data-smssbd-checkout-toast-text></span>
	</div>
</div>
