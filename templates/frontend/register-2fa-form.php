<?php
/**
 * Replaces WooCommerce's stock myaccount/form-login.php while a
 * registration is waiting on its phone verification code (see
 * SmsBd\Frontend\RegisterTwoFactor). Reads $GLOBALS['smsbd_register_2fa_token']
 * — set by RegisterTwoFactor::maybe_override_template() right before this
 * file is included, since wc_get_template() is called with no $args here.
 *
 * The account itself isn't created until the code verifies — the email,
 * password, and username from the first submission are held server-side
 * (a transient keyed by this token), not re-collected here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smsbd_token = $GLOBALS['smsbd_register_2fa_token'] ?? '';

do_action( 'woocommerce_before_customer_login_form' );
?>
<div class="smssbd-login-2fa" id="customer_login">
	<h2><?php esc_html_e( 'Verify Your Mobile Number', 'smsbd' ); ?></h2>

	<form method="post" class="woocommerce-form woocommerce-form-register register">
		<?php do_action( 'woocommerce_register_form_start' ); ?>

		<?php
		// WooCommerce's own process_registration() only runs at all when
		// $_POST['email'] isset (checked before any filter fires) — it's
		// never actually used to create the account on this step, since
		// verify_and_create() pulls the real email from the transient
		// stashed on the first submission, but the field still has to be
		// present (even empty) or this whole submission is silently
		// ignored — no error, no callback firing, nothing.
		?>
		<input type="hidden" name="email" value="" />
		<input type="hidden" name="smsbd_2fa_token" value="<?php echo esc_attr( $smsbd_token ); ?>" />

		<p><?php esc_html_e( 'Enter the verification code we sent to your mobile number to complete registration.', 'smsbd' ); ?></p>
		<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
			<label for="smsbd_2fa_code"><?php esc_html_e( 'Verification Code', 'smsbd' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
			<input
				type="text"
				inputmode="numeric"
				pattern="[0-9]*"
				maxlength="6"
				autocomplete="one-time-code"
				class="woocommerce-Input woocommerce-Input--text input-text"
				name="smsbd_2fa_code"
				id="smsbd_2fa_code"
				required
			/>
		</p>

		<?php do_action( 'woocommerce_register_form' ); ?>

		<p class="woocommerce-form-row form-row">
			<?php wp_nonce_field( 'woocommerce-register', 'woocommerce-register-nonce' ); ?>
			<button type="submit" class="woocommerce-Button woocommerce-button button woocommerce-form-register__submit" name="register" value="<?php esc_attr_e( 'Verify', 'smsbd' ); ?>">
				<?php esc_html_e( 'Verify', 'smsbd' ); ?>
			</button>
		</p>

		<?php do_action( 'woocommerce_register_form_end' ); ?>
	</form>
</div>
<?php
do_action( 'woocommerce_after_customer_login_form' );
