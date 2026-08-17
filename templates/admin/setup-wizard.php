<?php
/**
 * Setup wizard wrapper: step indicator + per-step partial.
 *
 * Expects local variables set by SmsBd\Admin\SetupWizard::render():
 * $step (int, 1-indexed), $total_steps (int), $plugin (SmsBd\Core\Plugin).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$step_labels = array(
	1 => __( 'Welcome', 'smsbd' ),
	2 => __( 'API Connection', 'smsbd' ),
	3 => __( 'Sender ID', 'smsbd' ),
	4 => __( 'WooCommerce', 'smsbd' ),
	5 => __( 'OTP', 'smsbd' ),
	6 => __( 'Test SMS', 'smsbd' ),
	7 => __( 'Complete', 'smsbd' ),
);
?>
<div class="wrap smssbd-setup-wizard">
	<img
		class="smssbd-wizard-logo"
		src="<?php echo esc_url( SMSBD_URL . 'assets/images/logo-full.png' ); ?>"
		alt="<?php esc_attr_e( 'sms.bd', 'smsbd' ); ?>"
		height="36"
	/>
	<h1><?php esc_html_e( 'sms.bd Setup', 'smsbd' ); ?></h1>

	<div class="smssbd-wizard-progress">
		<p>
			<?php
			printf(
				/* translators: 1: current step number, 2: total step count, 3: current step label */
				esc_html__( 'Step %1$d of %2$d — %3$s', 'smsbd' ),
				(int) $step,
				(int) $total_steps,
				esc_html( $step_labels[ $step ] ?? '' )
			);
			?>
		</p>
		<ol class="smssbd-wizard-steps">
			<?php foreach ( $step_labels as $n => $label ) : ?>
				<li class="<?php echo $n === $step ? 'smssbd-wizard-step-current' : ( $n < $step ? 'smssbd-wizard-step-done' : 'smssbd-wizard-step-pending' ); ?>">
					<?php echo esc_html( $label ); ?>
				</li>
			<?php endforeach; ?>
		</ol>
	</div>

	<div class="smssbd-wizard-step-body">
		<?php require SMSBD_PATH . 'templates/admin/wizard-steps/step-' . (int) $step . '.php'; ?>
	</div>
</div>
