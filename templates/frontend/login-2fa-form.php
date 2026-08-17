<?php
/**
 * Replaces WooCommerce's stock myaccount/form-login.php while a login is
 * mid two-factor-verification (see SmsBd\Frontend\LoginTwoFactor). Reads
 * $GLOBALS['smsbd_login_2fa'] = ['step' => 'phone'|'code', 'token' => string]
 * — set by LoginTwoFactor::maybe_override_template() right before this file
 * is included, since wc_get_template() is called with no $args here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smsbd_state = $GLOBALS['smsbd_login_2fa'] ?? array(
	'step'  => 'code',
	'token' => '',
);
$smsbd_step  = $smsbd_state['step'];
$smsbd_token = $smsbd_state['token'];

do_action( 'woocommerce_before_customer_login_form' );
?>
<div class="smssbd-login-2fa" id="customer_login">
	<h2><?php esc_html_e( 'Verify Your Identity', 'smsbd' ); ?></h2>

	<form class="woocommerce-form woocommerce-form-login login" method="post" novalidate>
		<?php do_action( 'woocommerce_login_form_start' ); ?>

		<?php
		/**
		 * WooCommerce's own process_login() throws "Username is required."
		 * before wp_signon() is even called if $_POST['username'] is empty
		 * — it never reaches our 'authenticate' filter at all in that case.
		 * The actual identity for this step comes entirely from the token
		 * (which already maps to a specific user server-side), so this
		 * value is a placeholder purely to satisfy that check — it is never
		 * read as a real username.
		 */
		?>
		<input type="hidden" name="username" value="smsbd-2fa-pending" />
		<input type="hidden" name="password" value="" />
		<input type="hidden" name="smsbd_2fa_token" value="<?php echo esc_attr( $smsbd_token ); ?>" />

		<?php if ( 'phone' === $smsbd_step ) : ?>
			<p><?php esc_html_e( 'For your security, please add and verify a mobile number to continue logging in.', 'smsbd' ); ?></p>
			<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
				<label for="smsbd_2fa_phone"><?php esc_html_e( 'Mobile Number', 'smsbd' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input
					type="tel"
					class="woocommerce-Input woocommerce-Input--text input-text"
					name="smsbd_2fa_phone"
					id="smsbd_2fa_phone"
					autocomplete="tel"
					placeholder="01XXXXXXXXX"
					required
				/>
			</p>
		<?php else : ?>
			<p><?php esc_html_e( 'Enter the verification code we sent to your mobile number to complete login.', 'smsbd' ); ?></p>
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
		<?php endif; ?>

		<?php do_action( 'woocommerce_login_form' ); ?>

		<p class="form-row">
			<?php wp_nonce_field( 'woocommerce-login', 'woocommerce-login-nonce' ); ?>
			<button type="submit" class="woocommerce-button button woocommerce-form-login__submit" name="login" value="<?php esc_attr_e( 'Continue', 'smsbd' ); ?>">
				<?php esc_html_e( 'Continue', 'smsbd' ); ?>
			</button>
		</p>

		<?php do_action( 'woocommerce_login_form_end' ); ?>
	</form>
</div>
<?php
do_action( 'woocommerce_after_customer_login_form' );
