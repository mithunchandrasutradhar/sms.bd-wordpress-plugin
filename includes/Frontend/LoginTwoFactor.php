<?php
namespace SmsBd\Frontend;

use SmsBd\Core\PhoneNumber;
use SmsBd\OTP\OtpService;
use WP_Error;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OTP two-factor step on WooCommerce's native My Account login form (§27),
 * AND on WordPress's own wp-login.php (used by admins/staff) — by explicit
 * request: when OTP Login is enabled, every password login site-wide should
 * be gated by a second factor, not just customer logins. This is true
 * password-then-2FA on both surfaces, distinct from the separate, optional
 * "Log in with OTP" popup (MyAccountOtpPanel/[smsbd_login]) that logs
 * someone in directly via phone with no password at all.
 *
 * How it works: WordPress runs every registered 'authenticate' filter in
 * priority order and uses whichever one runs last, regardless of what an
 * earlier one decided — so hooking in at a late priority (30, after core's
 * own username/password check at 20) lets us intercept a successful
 * password check and hold it open pending a second factor, without
 * touching core's own credential validation at all. That gate is pure
 * WordPress/WooCommerce core and works identically regardless of theme.
 *
 * The UI is injected via action hooks, never a wc_get_template() template
 * override or an override of wp-login.php's own rendering:
 *  - WooCommerce's login form: 'woocommerce_login_form_start' /
 *    'woocommerce_login_form'. A theme that builds its own completely
 *    custom login form still has to fire these two hooks and use the same
 *    `username`/`password`/`login` field names for WooCommerce's own login
 *    processing to work on it at all — so finding fields by name/id rather
 *    than assuming any particular surrounding markup works on the stock
 *    template and a from-scratch custom one alike.
 *  - wp-login.php's native form: WordPress core's own 'login_form' action
 *    (fires once, between the password field and the submit row — unlike
 *    WooCommerce there's no separate "_start" hook here, so the message,
 *    hide-fields script, and phone/code fields are all rendered together
 *    from render_wp_login_form()). Its field names are `log`/`pwd` (NOT
 *    `username`/`password` — that's WooCommerce-form-specific), and its
 *    submit button is `#wp-submit`, an <input>, not a <button>, so its
 *    value (not textContent) is what gets relabeled.
 *
 * State is carried across the (at most) two extra page submissions via a
 * short-lived server-side transient keyed by a random token — never via a
 * hidden form field, so neither the account password nor the OTP secret
 * ever round-trips through the browser more than once each.
 *
 * Real-world caution worth surfacing to whoever enables this: because this
 * now also gates wp-login.php, an administrator's very first login after
 * turning OTP Login on will itself be stopped at the "add and verify a
 * mobile number" step (see start_two_factor()) before they can reach
 * wp-admin — same bootstrap flow WooCommerce customers already go through.
 * If that phone number can't actually receive the SMS (bad number, SMS
 * account issue), that login cannot complete. Nothing here special-cases
 * administrators to avoid that, since the whole point of this change is
 * that OTP Login, once enabled, applies uniformly to every account.
 */
class LoginTwoFactor {

	private const TRANSIENT_PREFIX = 'smsbd_login_2fa_';
	private const TRANSIENT_TTL    = 10 * MINUTE_IN_SECONDS;

	private OtpService $otp;

	/**
	 * Set during the 'authenticate' pass and read moments later, in the same
	 * request, when the login form actually renders — render_form_start()/
	 * render_fields() check this to decide what (if anything) to inject.
	 *
	 * @var array{step:string,token:string}|null
	 */
	private ?array $pending = null;

	public function __construct( OtpService $otp ) {
		$this->otp = $otp;
	}

	public function register(): void {
		if ( '1' !== get_option( 'smsbd_otp_login_enabled', '0' ) ) {
			return;
		}

		add_filter( 'authenticate', array( $this, 'intercept' ), 30, 3 );
		add_action( 'woocommerce_login_form_start', array( $this, 'render_form_start' ) );
		add_action( 'woocommerce_login_form', array( $this, 'render_fields' ) );
		add_action( 'login_form', array( $this, 'render_wp_login_form' ) );
	}

	/**
	 * @param WP_User|WP_Error|null $user
	 */
	public function intercept( $user, string $username, string $password ) {
		// The 'authenticate' filter fires for EVERY password login site-wide.
		// By design this now gates both WooCommerce's My Account login form
		// AND wp-login.php's native form (see this class's docblock) — but
		// still nothing else, so it has to positively confirm the
		// submission actually came from one of those two, or is a
		// continuation of a 2FA flow this class itself already started.
		// WooCommerce's form is identified by its nonce field (unique to
		// it); wp-login.php's native form by its `log` field (that exact
		// name is wp-login.php's own, not WooCommerce's `username`) combined
		// with actually being wp-login.php, so no other custom form that
		// happens to also use a field named "log" can trigger this.
		$is_woocommerce_login_form = ! empty( $_POST['woocommerce-login-nonce'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$is_wp_login_form          = isset( $_POST['log'] ) && isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow']; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$is_continuing_2fa         = ! empty( $_POST['smsbd_2fa_token'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ! $is_woocommerce_login_form && ! $is_wp_login_form && ! $is_continuing_2fa ) {
			return $user;
		}

		// A pending token means this submission is one of our own follow-up
		// steps (phone entry or code entry) — it takes priority over
		// whatever core's own username/password check just decided, since a
		// fresh login attempt started this token in the first place.
		if ( $is_continuing_2fa ) {
			return $this->continue_two_factor( sanitize_text_field( wp_unslash( $_POST['smsbd_2fa_token'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		// No token, and password didn't check out — nothing for us to do,
		// let core's own error flow through untouched.
		if ( ! ( $user instanceof WP_User ) ) {
			return $user;
		}

		return $this->start_two_factor( $user );
	}

	private function start_two_factor( WP_User $user ) {
		$token = $this->generate_token();
		$phone = (string) get_user_meta( $user->ID, 'smsbd_phone', true );
		$phone_verified = (bool) get_user_meta( $user->ID, 'smsbd_phone_verified', true );

		if ( '' !== $phone && $phone_verified ) {
			set_transient(
				self::TRANSIENT_PREFIX . $token,
				array(
					'user_id' => $user->ID,
					'phone'   => $phone,
				),
				self::TRANSIENT_TTL
			);

			$this->otp->request( $phone, 'login', $user->ID );

			$this->pending = array(
				'step'  => 'code',
				'token' => $token,
			);

			return new WP_Error(
				'smsbd_2fa_code_required',
				__( 'We sent a verification code to your mobile number. Please enter it below to complete login.', 'smsbd' )
			);
		}

		// No verified phone on file yet — the account can't complete login
		// until one is added (per store policy: every login requires 2FA).
		set_transient(
			self::TRANSIENT_PREFIX . $token,
			array(
				'user_id' => $user->ID,
				'phone'   => '',
			),
			self::TRANSIENT_TTL
		);

		$this->pending = array(
			'step'  => 'phone',
			'token' => $token,
		);

		return new WP_Error(
			'smsbd_2fa_phone_required',
			__( 'For your security, please add and verify a mobile number to continue logging in.', 'smsbd' )
		);
	}

	private function continue_two_factor( string $token ) {
		$data = get_transient( self::TRANSIENT_PREFIX . $token );

		if ( ! is_array( $data ) || empty( $data['user_id'] ) ) {
			return new WP_Error( 'smsbd_2fa_expired', __( 'Your verification session expired. Please log in again.', 'smsbd' ) );
		}

		// Phone-entry step: no code yet, just collecting the number to send to.
		if ( '' === $data['phone'] && empty( $_POST['smsbd_2fa_code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $this->handle_phone_submission( $token, $data );
		}

		return $this->handle_code_submission( $token, $data );
	}

	/**
	 * @param array{user_id:int,phone:string} $data
	 */
	private function handle_phone_submission( string $token, array $data ) {
		$raw = isset( $_POST['smsbd_2fa_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_2fa_phone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$normalized = PhoneNumber::normalize( $raw );

		if ( null === $normalized ) {
			$this->pending = array(
				'step'  => 'phone',
				'token' => $token,
			);

			return new WP_Error( 'smsbd_invalid_phone', __( 'Please enter a valid mobile number.', 'smsbd' ) );
		}

		// Refuse to attach a phone number that already belongs to a
		// different account — this endpoint must never become a way to
		// silently reassign or probe someone else's registered number.
		$existing = get_users(
			array(
				'meta_key'   => 'smsbd_phone',
				'meta_value' => $normalized,
				'number'     => 1,
				'fields'     => 'ID',
			)
		);

		if ( ! empty( $existing ) && (int) $existing[0] !== (int) $data['user_id'] ) {
			$this->pending = array(
				'step'  => 'phone',
				'token' => $token,
			);

			return new WP_Error( 'smsbd_phone_taken', __( 'This mobile number is already associated with a different account.', 'smsbd' ) );
		}

		set_transient(
			self::TRANSIENT_PREFIX . $token,
			array(
				'user_id' => $data['user_id'],
				'phone'   => $normalized,
			),
			self::TRANSIENT_TTL
		);

		$this->otp->request( $normalized, 'login', $data['user_id'] );

		$this->pending = array(
			'step'  => 'code',
			'token' => $token,
		);

		return new WP_Error(
			'smsbd_2fa_code_required',
			__( 'We sent a verification code to your mobile number. Please enter it below to complete login.', 'smsbd' )
		);
	}

	/**
	 * @param array{user_id:int,phone:string} $data
	 */
	private function handle_code_submission( string $token, array $data ) {
		$code   = isset( $_POST['smsbd_2fa_code'] ) ? sanitize_text_field( wp_unslash( $_POST['smsbd_2fa_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$result = $this->otp->verify( $data['phone'], $code, 'login' );

		if ( empty( $result['success'] ) ) {
			$this->pending = array(
				'step'  => 'code',
				'token' => $token,
			);

			return new WP_Error( 'smsbd_2fa_invalid_code', $result['message'] ?? __( 'Invalid or expired code.', 'smsbd' ) );
		}

		$user = get_user_by( 'id', $data['user_id'] );

		if ( ! $user ) {
			return new WP_Error( 'smsbd_2fa_expired', __( 'Your verification session expired. Please log in again.', 'smsbd' ) );
		}

		// First time this account completes 2FA with a freshly-entered
		// number — remember it so future logins can skip straight to the
		// code step.
		if ( '' === (string) get_user_meta( $user->ID, 'smsbd_phone', true ) ) {
			update_user_meta( $user->ID, 'smsbd_phone', $data['phone'] );
			update_user_meta( $user->ID, 'smsbd_phone_verified', true );

			if ( class_exists( 'WooCommerce' ) ) {
				update_user_meta( $user->ID, 'billing_phone', $data['phone'] );
			}
		}

		delete_transient( self::TRANSIENT_PREFIX . $token );

		return $user;
	}

	/**
	 * Fires at the very top of the login form, stock template or custom —
	 * hides the now-irrelevant username/password fields (found by their
	 * functionally-required `name` attribute, not any assumed markup) and
	 * explains what's happening. A no-op entirely when no login is mid-2FA,
	 * so a normal page load renders nothing extra at all.
	 */
	public function render_form_start(): void {
		if ( null === $this->pending ) {
			return;
		}

		$message = 'phone' === $this->pending['step']
			? __( 'For your security, please add and verify a mobile number to continue logging in.', 'smsbd' )
			: __( 'Enter the verification code we sent to your mobile number to complete login.', 'smsbd' );
		?>
		<p class="smssbd-2fa-message"><?php echo esc_html( $message ); ?></p>
		<script>
		( function () {
			function smsbdHideFields() {
				[ 'username', 'password' ].forEach( function ( name ) {
					var field = document.querySelector( 'input[name="' + name + '"]' );

					if ( ! field ) {
						return;
					}

					// Hiding the wrapper alone isn't enough: a required field
					// with display:none can still block native form submission
					// in some browsers, since going by the HTML spec that
					// exemption is tied to the hidden *attribute*, not the
					// display:none *style* an ancestor happens to have — so the
					// attribute itself has to come off too.
					field.removeAttribute( 'required' );

					var wrapper = field.closest( 'p, div.form-row, div' ) || field;

					wrapper.style.display = 'none';
				} );

				var rememberMe = document.querySelector( 'input[name="rememberme"]' );

				if ( rememberMe ) {
					var rememberWrapper = rememberMe.closest( 'p, label, div' );

					if ( rememberWrapper ) {
						rememberWrapper.style.display = 'none';
					}
				}

				var submitBtn = document.querySelector( '[name="login"]' );

				if ( submitBtn ) {
					submitBtn.textContent = <?php echo wp_json_encode( __( 'Continue', 'smsbd' ) ); ?>;
					submitBtn.value = <?php echo wp_json_encode( __( 'Continue', 'smsbd' ) ); ?>;
				}
			}

			// This script tag is placed at the very top of the form (it fires
			// on 'woocommerce_login_form_start'), before the fields it needs
			// to find even exist in the HTML that follows — running
			// immediately would find nothing. Deferring to DOMContentLoaded
			// (or running right away if the document has, in fact, already
			// finished parsing by the time this executes) guarantees the
			// rest of the form exists first.
			if ( 'loading' === document.readyState ) {
				document.addEventListener( 'DOMContentLoaded', smsbdHideFields );
			} else {
				smsbdHideFields();
			}
		} )();
		</script>
		<?php
	}

	/**
	 * Fires between the password field and the submit button on any
	 * compliant login form — renders the actual phone/code field for
	 * whichever step is pending. A no-op when nothing is pending.
	 */
	public function render_fields(): void {
		if ( null === $this->pending ) {
			return;
		}
		?>
		<input type="hidden" name="smsbd_2fa_token" value="<?php echo esc_attr( $this->pending['token'] ); ?>" />

		<?php if ( 'phone' === $this->pending['step'] ) : ?>
			<p class="form-row form-row-wide">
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
			<p class="form-row form-row-wide">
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
		<?php endif;
	}

	/**
	 * wp-login.php's native form only fires one hook inside itself
	 * ('login_form', between the password field and the submit row) — no
	 * separate "_start" hook the way WooCommerce's form has — so the
	 * message, hide-fields script, and phone/code fields this class splits
	 * across render_form_start()/render_fields() for WooCommerce are all
	 * rendered together here instead. A no-op entirely when no login on
	 * this page is mid-2FA.
	 */
	public function render_wp_login_form(): void {
		if ( null === $this->pending ) {
			return;
		}

		$message = 'phone' === $this->pending['step']
			? __( 'For your security, please add and verify a mobile number to continue logging in.', 'smsbd' )
			: __( 'Enter the verification code we sent to your mobile number to complete login.', 'smsbd' );
		?>
		<p class="smssbd-2fa-message"><?php echo esc_html( $message ); ?></p>
		<script>
		( function () {
			function smsbdHideFields() {
				[ 'log', 'pwd' ].forEach( function ( name ) {
					var field = document.querySelector( 'input[name="' + name + '"]' );

					if ( ! field ) {
						return;
					}

					// wp-login.php's own log/pwd fields carry required="required"
					// — hiding the wrapper alone can still leave them blocking
					// native form submission (that exemption is tied to the
					// hidden *attribute*, not a display:none *style* an
					// ancestor happens to have), so the attribute itself has to
					// come off too. This is what silently broke the very next
					// step of this exact flow the first time it was built.
					field.removeAttribute( 'required' );

					// The password field's own immediate ancestor is the inner
					// div.wp-pwd (input + show/hide toggle only) — its label
					// lives one level up, in div.user-pass-wrap, so that one has
					// to be matched explicitly first or closest() latches onto
					// div.wp-pwd instead and leaves the "Password" label orphaned.
					var wrapper = field.closest( 'div.user-pass-wrap' ) || field.closest( 'p, div' ) || field;

					wrapper.style.display = 'none';
				} );

				var rememberMe = document.querySelector( 'input[name="rememberme"]' );

				if ( rememberMe ) {
					var rememberWrapper = rememberMe.closest( 'p, label, div' );

					if ( rememberWrapper ) {
						rememberWrapper.style.display = 'none';
					}
				}

				// wp-login.php's submit is an <input type="submit">, not a
				// <button> — its label is the value attribute, not text content.
				var submitBtn = document.querySelector( '#wp-submit' );

				if ( submitBtn ) {
					submitBtn.value = <?php echo wp_json_encode( __( 'Continue', 'smsbd' ) ); ?>;
				}
			}

			if ( 'loading' === document.readyState ) {
				document.addEventListener( 'DOMContentLoaded', smsbdHideFields );
			} else {
				smsbdHideFields();
			}
		} )();
		</script>

		<input type="hidden" name="smsbd_2fa_token" value="<?php echo esc_attr( $this->pending['token'] ); ?>" />

		<?php if ( 'phone' === $this->pending['step'] ) : ?>
			<p>
				<label for="smsbd_2fa_phone"><?php esc_html_e( 'Mobile Number', 'smsbd' ); ?></label>
				<input
					type="tel"
					class="input"
					name="smsbd_2fa_phone"
					id="smsbd_2fa_phone"
					autocomplete="tel"
					placeholder="01XXXXXXXXX"
					required
				/>
			</p>
		<?php else : ?>
			<p>
				<label for="smsbd_2fa_code"><?php esc_html_e( 'Verification Code', 'smsbd' ); ?></label>
				<input
					type="text"
					inputmode="numeric"
					pattern="[0-9]*"
					maxlength="6"
					autocomplete="one-time-code"
					class="input"
					name="smsbd_2fa_code"
					id="smsbd_2fa_code"
					required
				/>
			</p>
		<?php endif;
	}

	private function generate_token(): string {
		return bin2hex( random_bytes( 24 ) );
	}
}
