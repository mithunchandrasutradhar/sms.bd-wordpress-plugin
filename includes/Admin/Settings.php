<?php
namespace SmsBd\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers every plugin option with the WordPress Settings API and renders
 * the labeled `<table class="form-table">` fields for each settings tab.
 *
 * Rendering methods are intentionally standalone (not tied to
 * add_settings_section()/do_settings_sections()) so both the tabbed Settings
 * page and the standalone OTP/WooCommerce pages can reuse them directly.
 */
class Settings {

	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'wp_head', array( $this, 'print_custom_css_frontend' ) );
		add_action( 'admin_head', array( $this, 'print_custom_css_admin' ) );
	}

	public function register_settings(): void {
		$this->register_general_settings();
		$this->register_api_settings();
		$this->register_otp_settings();
		$this->register_woocommerce_settings();
		$this->register_security_settings();
		$this->register_advanced_settings();
	}

	/* -------------------------------------------------------------------
	 * Registration
	 * ---------------------------------------------------------------- */

	private function register_general_settings(): void {
		$group = 'smsbd_settings_general';

		register_setting(
			$group,
			'smsbd_enabled',
			array(
				'type'              => 'string',
				'default'           => '1',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
			)
		);

		register_setting(
			$group,
			'smsbd_default_country_code',
			array(
				'type'              => 'string',
				'default'           => '880',
				'sanitize_callback' => array( $this, 'sanitize_country_code' ),
			)
		);

		register_setting(
			$group,
			'smsbd_default_sender_id',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);

		register_setting(
			$group,
			'smsbd_logging_level',
			array(
				'type'              => 'string',
				'default'           => 'errors',
				'sanitize_callback' => array( $this, 'sanitize_logging_level' ),
			)
		);
	}

	private function register_api_settings(): void {
		$group = 'smsbd_settings_api';

		register_setting(
			$group,
			'smsbd_api_key',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( $this, 'sanitize_api_key' ),
			)
		);

		register_setting(
			$group,
			'smsbd_api_timeout',
			array(
				'type'              => 'integer',
				'default'           => 15,
				'sanitize_callback' => $this->clamped_int_sanitizer( 5, 60 ),
			)
		);

		register_setting(
			$group,
			'smsbd_api_retry_count',
			array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => $this->clamped_int_sanitizer( 0, 5 ),
			)
		);
	}

	private function register_otp_settings(): void {
		$group = 'smsbd_settings_otp';

		register_setting( $group, 'smsbd_otp_login_enabled', array( 'type' => 'string', 'default' => '0', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ) ) );
		register_setting( $group, 'smsbd_otp_verify_enabled', array( 'type' => 'string', 'default' => '0', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ) ) );
		register_setting( $group, 'smsbd_otp_password_reset_enabled', array( 'type' => 'string', 'default' => '0', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ) ) );
		register_setting( $group, 'smsbd_register_phone_requirement', array( 'type' => 'string', 'default' => 'off', 'sanitize_callback' => array( $this, 'sanitize_register_phone_requirement' ) ) );
		register_setting( $group, 'smsbd_register_otp_ui_style', array( 'type' => 'string', 'default' => 'inline', 'sanitize_callback' => array( $this, 'sanitize_register_otp_ui_style' ) ) );
		register_setting( $group, 'smsbd_otp_length', array( 'type' => 'string', 'default' => '6', 'sanitize_callback' => array( $this, 'sanitize_otp_length' ) ) );
		register_setting( $group, 'smsbd_otp_expiry_minutes', array( 'type' => 'integer', 'default' => 5, 'sanitize_callback' => $this->clamped_int_sanitizer( 1, 30 ) ) );
		register_setting( $group, 'smsbd_otp_resend_cooldown_seconds', array( 'type' => 'integer', 'default' => 60, 'sanitize_callback' => $this->clamped_int_sanitizer( 15, 600 ) ) );
		register_setting( $group, 'smsbd_otp_max_attempts', array( 'type' => 'integer', 'default' => 5, 'sanitize_callback' => $this->clamped_int_sanitizer( 1, 10 ) ) );
		register_setting( $group, 'smsbd_otp_max_requests_per_phone', array( 'type' => 'integer', 'default' => 5, 'sanitize_callback' => 'absint' ) );
		register_setting( $group, 'smsbd_otp_max_requests_per_ip', array( 'type' => 'integer', 'default' => 10, 'sanitize_callback' => 'absint' ) );
		register_setting( $group, 'smsbd_otp_rate_window_minutes', array( 'type' => 'integer', 'default' => 30, 'sanitize_callback' => 'absint' ) );
		register_setting( $group, 'smsbd_otp_auto_login', array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ) ) );
		register_setting( $group, 'smsbd_phone_password_login_enabled', array( 'type' => 'string', 'default' => '0', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ) ) );
		register_setting( $group, 'smsbd_dev_mode', array( 'type' => 'string', 'default' => '0', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ) ) );
	}

	private function register_woocommerce_settings(): void {
		$group = 'smsbd_settings_woocommerce';

		register_setting( $group, 'smsbd_woocommerce_enabled', array( 'type' => 'string', 'default' => '1', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ) ) );
		register_setting( $group, 'smsbd_admin_phone_numbers', array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' ) );
		register_setting( $group, 'smsbd_low_balance_threshold', array( 'type' => 'integer', 'default' => 100, 'sanitize_callback' => 'absint' ) );
		register_setting( $group, 'smsbd_checkout_otp_enabled', array( 'type' => 'string', 'default' => '0', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ) ) );

		// Default '0' (disabled) preserves the existing lenient behavior: a
		// phone already verified on a past order (recorded on the customer's
		// account) is not asked to verify again. Enabling this makes every
		// checkout require a fresh code regardless of history.
		register_setting( $group, 'smsbd_checkout_require_reverify', array( 'type' => 'string', 'default' => '0', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ) ) );
	}

	private function register_security_settings(): void {
		$group = 'smsbd_settings_security';

		// Default MUST remain disabled (§61) — data is preserved on uninstall unless explicitly opted in.
		register_setting( $group, 'smsbd_delete_data_on_uninstall', array( 'type' => 'string', 'default' => '0', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ) ) );
	}

	private function register_advanced_settings(): void {
		$group = 'smsbd_settings_advanced';

		register_setting( $group, 'smsbd_log_retention_days', array( 'type' => 'string', 'default' => '90', 'sanitize_callback' => array( $this, 'sanitize_log_retention' ) ) );
		register_setting( $group, 'smsbd_custom_css', array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( $this, 'sanitize_custom_css' ) ) );
	}

	/* -------------------------------------------------------------------
	 * Sanitizers
	 * ---------------------------------------------------------------- */

	public function sanitize_checkbox( $value ): string {
		return $value ? '1' : '0';
	}

	public function sanitize_country_code( $value ): string {
		return preg_replace( '/[^0-9]/', '', sanitize_text_field( (string) $value ) );
	}

	public function sanitize_logging_level( $value ): string {
		$value = is_string( $value ) ? $value : '';

		return in_array( $value, array( 'off', 'errors', 'debug' ), true ) ? $value : 'errors';
	}

	public function sanitize_register_phone_requirement( $value ): string {
		$value = (string) $value;

		return in_array( $value, array( 'off', 'optional', 'required' ), true ) ? $value : 'off';
	}

	public function sanitize_register_otp_ui_style( $value ): string {
		$value = (string) $value;

		return in_array( $value, array( 'inline', 'popup' ), true ) ? $value : 'inline';
	}

	public function sanitize_otp_length( $value ): string {
		$value = (string) $value;

		return in_array( $value, array( '4', '5', '6' ), true ) ? $value : '6';
	}

	public function sanitize_log_retention( $value ): string {
		$value = (string) $value;

		return in_array( $value, array( '7', '30', '90', '180', '365', 'never' ), true ) ? $value : '90';
	}

	/**
	 * Deliberately light-touch, matching how WordPress core treats its own
	 * Customizer "Additional CSS": this option is only reachable by users
	 * with manage_options, so it's trusted the same way — stripping tags or
	 * angle brackets outright would mangle legitimate CSS (e.g. `a > b`
	 * child-combinator selectors, or `content: "<"`). The one thing actually
	 * neutralized is a literal closing `</style` sequence, since that's the
	 * one input that could break out of the wrapping <style> tag this is
	 * printed inside (see print_custom_css()).
	 */
	public function sanitize_custom_css( $value ): string {
		$value = is_string( $value ) ? $value : '';

		return str_ireplace( '</style', '<\\/style', $value );
	}

	/**
	 * "Leave blank to keep the current key" — never overwrite a stored API
	 * key with an empty submission, and never echo the real value back into
	 * markup (see render_api_fields()).
	 */
	public function sanitize_api_key( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';

		if ( '' === $value ) {
			return (string) get_option( 'smsbd_api_key', '' );
		}

		return sanitize_text_field( $value );
	}

	/**
	 * @return callable(mixed):int
	 */
	private function clamped_int_sanitizer( int $min, int $max ): callable {
		return static function ( $value ) use ( $min, $max ): int {
			return max( $min, min( $max, absint( $value ) ) );
		};
	}

	/* -------------------------------------------------------------------
	 * Field rendering
	 * ---------------------------------------------------------------- */

	public function render_general_fields(): void {
		?>
		<table class="form-table smssbd-form-table" role="presentation">
			<tr>
				<th scope="row"><label for="smsbd_enabled"><?php esc_html_e( 'Enable SMS Sending', 'smsbd' ); ?></label></th>
				<td>
					<label>
						<input type="checkbox" id="smsbd_enabled" name="smsbd_enabled" value="1" <?php checked( '1', get_option( 'smsbd_enabled', '1' ) ); ?> />
						<?php esc_html_e( 'Allow the plugin to send SMS messages.', 'smsbd' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Turn this off to pause all outgoing SMS (e.g. during maintenance) without changing any other configuration.', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_default_country_code"><?php esc_html_e( 'Default Country Code', 'smsbd' ); ?></label></th>
				<td>
					<input type="text" id="smsbd_default_country_code" name="smsbd_default_country_code" class="small-text" value="<?php echo esc_attr( get_option( 'smsbd_default_country_code', '880' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Used to normalize local numbers that are entered without a country code.', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_default_sender_id"><?php esc_html_e( 'Default Sender ID', 'smsbd' ); ?></label></th>
				<td>
					<input type="text" id="smsbd_default_sender_id" name="smsbd_default_sender_id" class="regular-text" value="<?php echo esc_attr( get_option( 'smsbd_default_sender_id', '' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Used when a Sender ID is not explicitly set on a template or send call.', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_logging_level"><?php esc_html_e( 'Logging Level', 'smsbd' ); ?></label></th>
				<td>
					<?php $level = get_option( 'smsbd_logging_level', 'errors' ); ?>
					<select id="smsbd_logging_level" name="smsbd_logging_level">
						<option value="off" <?php selected( 'off', $level ); ?>><?php esc_html_e( 'Off', 'smsbd' ); ?></option>
						<option value="errors" <?php selected( 'errors', $level ); ?>><?php esc_html_e( 'Errors only', 'smsbd' ); ?></option>
						<option value="debug" <?php selected( 'debug', $level ); ?>><?php esc_html_e( 'Debug (verbose)', 'smsbd' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Debug mode never logs API keys, OTP codes, or auth tokens.', 'smsbd' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	public function render_api_fields(): void {
		$has_key = '' !== (string) get_option( 'smsbd_api_key', '' );
		?>
		<table class="form-table smssbd-form-table" role="presentation">
			<tr>
				<th scope="row"><label for="smsbd_api_key"><?php esc_html_e( 'API Key', 'smsbd' ); ?></label></th>
				<td>
					<input type="password" id="smsbd_api_key" name="smsbd_api_key" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo esc_attr__( '•••••••• (leave blank to keep current key)', 'smsbd' ); ?>" />
					<p class="description">
						<?php
						if ( $has_key ) {
							esc_html_e( 'An API key is currently saved. Leave this field blank to keep it unchanged.', 'smsbd' );
						} else {
							esc_html_e( 'No API key saved yet. Enter your sms.bd API key to connect your account.', 'smsbd' );
						}
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_api_timeout"><?php esc_html_e( 'API Timeout (seconds)', 'smsbd' ); ?></label></th>
				<td>
					<input type="number" min="5" max="60" id="smsbd_api_timeout" name="smsbd_api_timeout" class="small-text" value="<?php echo esc_attr( get_option( 'smsbd_api_timeout', 15 ) ); ?>" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_api_retry_count"><?php esc_html_e( 'Retry Count', 'smsbd' ); ?></label></th>
				<td>
					<input type="number" min="0" max="5" id="smsbd_api_retry_count" name="smsbd_api_retry_count" class="small-text" value="<?php echo esc_attr( get_option( 'smsbd_api_retry_count', 0 ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Additional automatic attempts for retryable (network/temporary) failures only.', 'smsbd' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	public function render_otp_fields(): void {
		?>
		<table class="form-table smssbd-form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Login with OTP', 'smsbd' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="smsbd_otp_login_enabled" value="1" <?php checked( '1', get_option( 'smsbd_otp_login_enabled', '0' ) ); ?> />
						<?php esc_html_e( 'Allow users to log in using a one-time SMS code.', 'smsbd' ); ?>
					</label>
					<p class="description">
						<?php
						printf(
							/* translators: %s: shortcode tag */
							esc_html__( 'Enabling this does not add anything to your site by itself — place the %s shortcode on any page to show the login form there.', 'smsbd' ),
							'<code>[smsbd_login]</code>'
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_register_phone_requirement"><?php esc_html_e( 'Mobile Number on Registration Form', 'smsbd' ); ?></label></th>
				<td>
					<?php $requirement = get_option( 'smsbd_register_phone_requirement', 'off' ); ?>
					<select id="smsbd_register_phone_requirement" name="smsbd_register_phone_requirement">
						<option value="off" <?php selected( 'off', $requirement ); ?>><?php esc_html_e( 'Off — do not add a mobile number field to the registration form', 'smsbd' ); ?></option>
						<option value="optional" <?php selected( 'optional', $requirement ); ?>><?php esc_html_e( 'Optional — customer may add and verify a mobile number', 'smsbd' ); ?></option>
						<option value="required" <?php selected( 'required', $requirement ); ?>><?php esc_html_e( 'Required — customer must add and verify a mobile number', 'smsbd' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Adds a Mobile Number field, positioned after Email, to WooCommerce\'s native My Account registration form. Whenever a number is entered — because it\'s required, or optional and the customer chose to add one — it must be OTP-verified before the account is created.', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_register_otp_ui_style"><?php esc_html_e( 'Mobile Number Verification Style', 'smsbd' ); ?></label></th>
				<td>
					<?php $ui_style = get_option( 'smsbd_register_otp_ui_style', 'inline' ); ?>
					<select id="smsbd_register_otp_ui_style" name="smsbd_register_otp_ui_style">
						<option value="inline" <?php selected( 'inline', $ui_style ); ?>><?php esc_html_e( 'Inline — the verification code field appears directly under Mobile Number', 'smsbd' ); ?></option>
						<option value="popup" <?php selected( 'popup', $ui_style ); ?>><?php esc_html_e( 'Popup — a "Verify Mobile Number" button opens a small window for the code', 'smsbd' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Only applies when Mobile Number above is set to Optional or Required.', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Phone Number + Password Login', 'smsbd' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="smsbd_phone_password_login_enabled" value="1" <?php checked( '1', get_option( 'smsbd_phone_password_login_enabled', '0' ) ); ?> />
						<?php esc_html_e( 'Allow customers to log in using their mobile number and their normal account password (typed into the same Username/Email field on the login form).', 'smsbd' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'No separate password is stored for this — it checks the number against the same password already set on the account. Only applies to the WooCommerce My Account login form, never wp-admin login.', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Mobile Verification', 'smsbd' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="smsbd_otp_verify_enabled" value="1" <?php checked( '1', get_option( 'smsbd_otp_verify_enabled', '0' ) ); ?> />
						<?php esc_html_e( 'Allow standalone mobile number verification (the [smsbd_otp_verify] and [smsbd_phone_verify] shortcodes, and the underlying REST endpoints).', 'smsbd' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Reset Password with OTP', 'smsbd' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="smsbd_otp_password_reset_enabled" value="1" <?php checked( '1', get_option( 'smsbd_otp_password_reset_enabled', '0' ) ); ?> />
						<?php esc_html_e( 'Add a "Reset Password with OTP" option to the Lost Password form, letting a customer reset their password using a one-time SMS code instead of the emailed reset link.', 'smsbd' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Only works for accounts that have a mobile number on file (added during registration or by logging in with OTP). The native email reset link is unaffected either way.', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_otp_length"><?php esc_html_e( 'OTP Length', 'smsbd' ); ?></label></th>
				<td>
					<?php $length = get_option( 'smsbd_otp_length', '6' ); ?>
					<select id="smsbd_otp_length" name="smsbd_otp_length">
						<?php foreach ( array( '4', '5', '6' ) as $digits ) : ?>
							<option value="<?php echo esc_attr( $digits ); ?>" <?php selected( $digits, $length ); ?>><?php echo esc_html( sprintf( /* translators: %s digit count */ __( '%s digits', 'smsbd' ), $digits ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_otp_expiry_minutes"><?php esc_html_e( 'OTP Expiry (minutes)', 'smsbd' ); ?></label></th>
				<td><input type="number" min="1" max="30" id="smsbd_otp_expiry_minutes" name="smsbd_otp_expiry_minutes" class="small-text" value="<?php echo esc_attr( get_option( 'smsbd_otp_expiry_minutes', 5 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_otp_resend_cooldown_seconds"><?php esc_html_e( 'Resend Cooldown (seconds)', 'smsbd' ); ?></label></th>
				<td><input type="number" min="15" max="600" id="smsbd_otp_resend_cooldown_seconds" name="smsbd_otp_resend_cooldown_seconds" class="small-text" value="<?php echo esc_attr( get_option( 'smsbd_otp_resend_cooldown_seconds', 60 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_otp_max_attempts"><?php esc_html_e( 'Max Verification Attempts', 'smsbd' ); ?></label></th>
				<td><input type="number" min="1" max="10" id="smsbd_otp_max_attempts" name="smsbd_otp_max_attempts" class="small-text" value="<?php echo esc_attr( get_option( 'smsbd_otp_max_attempts', 5 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_otp_max_requests_per_phone"><?php esc_html_e( 'Max Requests per Phone', 'smsbd' ); ?></label></th>
				<td><input type="number" min="1" id="smsbd_otp_max_requests_per_phone" name="smsbd_otp_max_requests_per_phone" class="small-text" value="<?php echo esc_attr( get_option( 'smsbd_otp_max_requests_per_phone', 5 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_otp_max_requests_per_ip"><?php esc_html_e( 'Max Requests per IP', 'smsbd' ); ?></label></th>
				<td><input type="number" min="1" id="smsbd_otp_max_requests_per_ip" name="smsbd_otp_max_requests_per_ip" class="small-text" value="<?php echo esc_attr( get_option( 'smsbd_otp_max_requests_per_ip', 10 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_otp_rate_window_minutes"><?php esc_html_e( 'Rate-Limit Window (minutes)', 'smsbd' ); ?></label></th>
				<td><input type="number" min="1" id="smsbd_otp_rate_window_minutes" name="smsbd_otp_rate_window_minutes" class="small-text" value="<?php echo esc_attr( get_option( 'smsbd_otp_rate_window_minutes', 30 ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Auto-Login After Verification', 'smsbd' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="smsbd_otp_auto_login" value="1" <?php checked( '1', get_option( 'smsbd_otp_auto_login', '1' ) ); ?> />
						<?php esc_html_e( 'Automatically log the user in once their OTP is verified.', 'smsbd' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Developer Mode', 'smsbd' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="smsbd_dev_mode" value="1" <?php checked( '1', get_option( 'smsbd_dev_mode', '0' ) ); ?> />
						<?php esc_html_e( 'Show the OTP code on-screen instead of sending it by SMS.', 'smsbd' ); ?>
					</label>
					<p class="description smssbd-dev-mode-warning">
						<?php esc_html_e( 'For testing only. While this is on, no SMS is actually sent for any OTP (login, registration, checkout, or verification) — the code is returned directly to the page so you can test without spending SMS credit. Turn this off before going live.', 'smsbd' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
		if ( '1' === get_option( 'smsbd_dev_mode', '0' ) ) :
			?>
			<div class="notice notice-warning inline smssbd-dev-mode-notice">
				<p>
					<strong><?php esc_html_e( 'Developer Mode is currently ON.', 'smsbd' ); ?></strong>
					<?php esc_html_e( 'No OTP SMS is being sent anywhere on this site right now — codes are shown on-screen instead. Remember to turn this off before going live.', 'smsbd' ); ?>
				</p>
			</div>
			<?php
		endif;
	}

	public function render_woocommerce_fields(): void {
		?>
		<table class="form-table smssbd-form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'WooCommerce Integration', 'smsbd' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="smsbd_woocommerce_enabled" value="1" <?php checked( '1', get_option( 'smsbd_woocommerce_enabled', '1' ) ); ?> />
						<?php esc_html_e( 'Send SMS notifications for WooCommerce order events.', 'smsbd' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_admin_phone_numbers"><?php esc_html_e( 'Admin Phone Numbers', 'smsbd' ); ?></label></th>
				<td>
					<textarea id="smsbd_admin_phone_numbers" name="smsbd_admin_phone_numbers" rows="3" class="large-text" placeholder="8801700000000, 8801800000000"><?php echo esc_textarea( get_option( 'smsbd_admin_phone_numbers', '' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Comma or newline separated. Used for admin alert notifications (e.g. new order, payment failed).', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_low_balance_threshold"><?php esc_html_e( 'Low Balance Threshold', 'smsbd' ); ?></label></th>
				<td>
					<input type="number" min="0" id="smsbd_low_balance_threshold" name="smsbd_low_balance_threshold" class="small-text" value="<?php echo esc_attr( get_option( 'smsbd_low_balance_threshold', 100 ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Show a low-balance notice on the dashboard when your sms.bd balance drops below this amount.', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Checkout OTP', 'smsbd' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="smsbd_checkout_otp_enabled" value="1" <?php checked( '1', get_option( 'smsbd_checkout_otp_enabled', '0' ) ); ?> />
						<?php esc_html_e( 'Require mobile OTP verification before an order can be placed (classic checkout only).', 'smsbd' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Off by default — this adds a verification step to every checkout, so enable it only if the added friction is worth it for your store.', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Require OTP Verification Again for Previously Verified Numbers', 'smsbd' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="smsbd_checkout_require_reverify" value="1" <?php checked( '1', get_option( 'smsbd_checkout_require_reverify', '0' ) ); ?> />
						<?php esc_html_e( 'Enabled — a logged-in customer must verify their mobile number by OTP on every new order, even if it was verified on a past order.', 'smsbd' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Disabled (default): once a logged-in customer\'s mobile number has been verified on any past order, Checkout OTP is skipped for that same number on future orders. Only applies to logged-in customers — a guest checkout is always verified fresh within its own session regardless of this setting.', 'smsbd' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	public function render_security_fields(): void {
		?>
		<table class="form-table smssbd-form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Delete Data on Uninstall', 'smsbd' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="smsbd_delete_data_on_uninstall" value="1" <?php checked( '1', get_option( 'smsbd_delete_data_on_uninstall', '0' ) ); ?> />
						<?php esc_html_e( 'Permanently delete all plugin settings, logs, templates and OTP data when the plugin is uninstalled.', 'smsbd' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Disabled by default. Enable only if you are sure — this cannot be undone.', 'smsbd' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	public function render_advanced_fields(): void {
		?>
		<table class="form-table smssbd-form-table" role="presentation">
			<tr>
				<th scope="row"><label for="smsbd_log_retention_days"><?php esc_html_e( 'Log Retention', 'smsbd' ); ?></label></th>
				<td>
					<?php $retention = get_option( 'smsbd_log_retention_days', '90' ); ?>
					<select id="smsbd_log_retention_days" name="smsbd_log_retention_days">
						<?php foreach ( array( '7', '30', '90', '180', '365', 'never' ) as $option ) : ?>
							<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $option, $retention ); ?>>
								<?php echo 'never' === $option ? esc_html__( 'Never delete', 'smsbd' ) : esc_html( sprintf( /* translators: %s number of days */ __( '%s days', 'smsbd' ), $option ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'SMS logs older than this are removed automatically by the daily cleanup task.', 'smsbd' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="smsbd_custom_css"><?php esc_html_e( 'Custom CSS', 'smsbd' ); ?></label></th>
				<td>
					<textarea id="smsbd_custom_css" name="smsbd_custom_css" rows="10" class="large-text code" placeholder="<?php echo esc_attr( ".smssbd-checkout-otp {\n  border-left-color: #444;\n}" ); ?>"><?php echo esc_textarea( get_option( 'smsbd_custom_css', '' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Applied on both the front-end widgets (checkout, OTP login/register/verify) and this plugin\'s own admin pages. Use it to override colors, spacing, or any other styling without editing plugin files.', 'smsbd' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/* -------------------------------------------------------------------
	 * Custom CSS output
	 * ---------------------------------------------------------------- */

	/**
	 * Frontend: printed on every page load, same as WordPress core's own
	 * Customizer "Additional CSS" — harmless on pages without any smsbd
	 * widget, and simplest to reason about (no need to detect which
	 * shortcode/hook is present on a given page before deciding to print it).
	 */
	public function print_custom_css_frontend(): void {
		$css = trim( (string) get_option( 'smsbd_custom_css', '' ) );

		if ( '' === $css ) {
			return;
		}

		echo '<style id="smsbd-custom-css">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Admin: scoped to this plugin's own pages only (checked via ?page=smsbd*)
	 * so it never bleeds into unrelated wp-admin screens.
	 */
	public function print_custom_css_admin(): void {
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' === $page || 0 !== strpos( $page, 'smsbd' ) ) {
			return;
		}

		$this->print_custom_css_frontend();
	}
}
