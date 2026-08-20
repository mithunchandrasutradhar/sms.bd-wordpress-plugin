<?php
namespace SmsBd\Frontend;

use SmsBd\Core\PhoneNumber;
use WP_Error;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Method C of the "three login methods" request: log in with a registered
 * mobile number + the account's normal WordPress password — no separate
 * password is ever stored for this. Reuses the exact same username field
 * WooCommerce's login form already has; the customer just types a phone
 * number into it instead of a username/email. Method A (phone + OTP, no
 * password) is LoginOtp/MyAccountOtpPanel; Method B (username/email +
 * password) is native WordPress, completely untouched by this class.
 *
 * Hooked at priority 25 — after core's own wp_authenticate_username_password
 * (20), which will have already failed for a phone-shaped "username" (no
 * account's login/email is ever a phone number), and before
 * LoginTwoFactor's 2FA gate (30), so a phone+password login that succeeds
 * here is still subject to 2FA exactly like a normal password login is.
 *
 * Scoped to WooCommerce's own login form only (its nonce field is unique to
 * it), the same boundary LoginTwoFactor draws and for the same reason:
 * wp-login.php is shared with site admins/staff and is deliberately left
 * untouched by every OTP-related feature in this plugin.
 */
class PhoneNumberLogin {

	public function register(): void {
		if ( '1' !== get_option( 'smsbd_phone_password_login_enabled', '0' ) ) {
			return;
		}

		add_filter( 'authenticate', array( $this, 'intercept' ), 25, 3 );
		add_action( 'woocommerce_login_form_start', array( $this, 'render_label_hint' ) );
	}

	/**
	 * Purely cosmetic: relabels the existing "Username or email address"
	 * field so customers who registered with a phone number (and so may
	 * never have set a username/email at all) know it doubles as a mobile
	 * number field — the underlying intercept() logic already accepts a
	 * phone number here regardless of this label. Deferred to
	 * DOMContentLoaded for the same reason every other script in this
	 * plugin is: this hook fires before the field exists in the HTML that
	 * follows it.
	 */
	public function render_label_hint(): void {
		?>
		<script>
		( function () {
			function smsbdUpdateLabel() {
				var label = document.querySelector( 'label[for="username"]' );

				if ( ! label ) {
					return;
				}

				var requiredMark = label.querySelector( '.required' );
				var hint         = document.createTextNode( <?php echo wp_json_encode( ' ' . __( 'or Mobile Number', 'smsbd' ) ); ?> );

				if ( requiredMark ) {
					label.insertBefore( hint, requiredMark );
				} else {
					label.appendChild( hint );
				}

				var field = document.querySelector( 'input[name="username"]' );

				if ( field && ! field.placeholder ) {
					field.placeholder = <?php echo wp_json_encode( __( 'Username, email, or mobile number', 'smsbd' ) ); ?>;
				}
			}

			if ( 'loading' === document.readyState ) {
				document.addEventListener( 'DOMContentLoaded', smsbdUpdateLabel );
			} else {
				smsbdUpdateLabel();
			}
		} )();
		</script>
		<?php
	}

	/**
	 * @param WP_User|WP_Error|null $user
	 */
	public function intercept( $user, string $username, string $password ) {
		// Already resolved by an earlier, higher-priority filter (e.g. core's
		// own username/email match) — nothing for this method to add.
		if ( $user instanceof WP_User ) {
			return $user;
		}

		if ( ! ( ! empty( $_POST['woocommerce-login-nonce'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $user;
		}

		if ( '' === trim( $username ) || '' === trim( $password ) ) {
			return $user;
		}

		$normalized = PhoneNumber::normalize( $username );

		// Not phone-shaped input at all — leave whatever core already
		// decided (an "unknown username" error, most likely) untouched.
		if ( null === $normalized ) {
			return $user;
		}

		$matches = get_users(
			array(
				'meta_key'   => 'smsbd_phone',
				'meta_value' => $normalized,
				'number'     => 1,
				'fields'     => 'all',
			)
		);

		if ( empty( $matches ) ) {
			// No account for this number — still run a password check
			// against a dummy hash so the response time doesn't differ
			// measurably from the "number exists, wrong password" case
			// below, which would otherwise let phone numbers be enumerated
			// by timing alone.
			wp_check_password( $password, '$P$Bxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx0' );

			return $user;
		}

		$candidate = $matches[0];

		if ( ! wp_check_password( $password, $candidate->user_pass, $candidate->ID ) ) {
			return $user;
		}

		return $candidate;
	}
}
