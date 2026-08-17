<?php
/**
 * Admin: SMS Logs page view (§15).
 *
 * @package SmsBd
 * @var \SmsBd\Admin\LogsListTable $table  Prepared list table (prepare_items() already called).
 * @var array                      $events Event registry map, event_key => ['label' => ..., 'variables' => [...]].
 */

namespace SmsBd\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$status_filter     = sanitize_text_field( wp_unslash( $_GET['status'] ?? '' ) );
$event_filter      = sanitize_text_field( wp_unslash( $_GET['event'] ?? '' ) );
$recipient_filter  = sanitize_text_field( wp_unslash( $_GET['recipient'] ?? '' ) );
$order_id_filter   = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : '';
$user_id_filter    = isset( $_GET['user_id'] ) ? absint( wp_unslash( $_GET['user_id'] ) ) : '';
$request_id_filter = sanitize_text_field( wp_unslash( $_GET['request_id'] ?? '' ) );
$error_code_filter = sanitize_text_field( wp_unslash( $_GET['error_code'] ?? '' ) );
$date_from_filter  = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) );
$date_to_filter    = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) );

$statuses = array(
	''          => __( 'All statuses', 'smsbd' ),
	'queued'    => __( 'Queued', 'smsbd' ),
	'sending'   => __( 'Sending', 'smsbd' ),
	'submitted' => __( 'Submitted', 'smsbd' ),
	'delivered' => __( 'Delivered', 'smsbd' ),
	'failed'    => __( 'Failed', 'smsbd' ),
	'rejected'  => __( 'Rejected', 'smsbd' ),
	'unknown'   => __( 'Unknown', 'smsbd' ),
);
?>
<div class="wrap smssbd-admin-wrap">
	<h1><?php esc_html_e( 'SMS Logs', 'smsbd' ); ?></h1>

	<form method="get" class="smssbd-filter-bar">
		<input type="hidden" name="page" value="smsbd-logs">

		<div class="smssbd-field smssbd-field--inline">
			<label for="smssbd-filter-status"><?php esc_html_e( 'Status', 'smsbd' ); ?></label>
			<select name="status" id="smssbd-filter-status">
				<?php foreach ( $statuses as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status_filter, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="smssbd-field smssbd-field--inline">
			<label for="smssbd-filter-event"><?php esc_html_e( 'Event', 'smsbd' ); ?></label>
			<select name="event" id="smssbd-filter-event">
				<option value=""><?php esc_html_e( 'All events', 'smsbd' ); ?></option>
				<?php foreach ( $events as $key => $event ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $event_filter, $key ); ?>><?php echo esc_html( $event['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="smssbd-field smssbd-field--inline">
			<label for="smssbd-filter-recipient"><?php esc_html_e( 'Recipient', 'smsbd' ); ?></label>
			<input type="search" name="recipient" id="smssbd-filter-recipient" value="<?php echo esc_attr( $recipient_filter ); ?>" placeholder="<?php esc_attr_e( 'Number', 'smsbd' ); ?>">
		</div>

		<div class="smssbd-field smssbd-field--inline">
			<label for="smssbd-filter-order"><?php esc_html_e( 'Order ID', 'smsbd' ); ?></label>
			<input type="number" min="1" name="order_id" id="smssbd-filter-order" value="<?php echo esc_attr( $order_id_filter ); ?>">
		</div>

		<div class="smssbd-field smssbd-field--inline">
			<label for="smssbd-filter-user"><?php esc_html_e( 'User ID', 'smsbd' ); ?></label>
			<input type="number" min="1" name="user_id" id="smssbd-filter-user" value="<?php echo esc_attr( $user_id_filter ); ?>">
		</div>

		<div class="smssbd-field smssbd-field--inline">
			<label for="smssbd-filter-request"><?php esc_html_e( 'Request ID', 'smsbd' ); ?></label>
			<input type="text" name="request_id" id="smssbd-filter-request" value="<?php echo esc_attr( $request_id_filter ); ?>">
		</div>

		<div class="smssbd-field smssbd-field--inline">
			<label for="smssbd-filter-error"><?php esc_html_e( 'Error Code', 'smsbd' ); ?></label>
			<input type="text" name="error_code" id="smssbd-filter-error" value="<?php echo esc_attr( $error_code_filter ); ?>">
		</div>

		<div class="smssbd-field smssbd-field--inline">
			<label for="smssbd-filter-date-from"><?php esc_html_e( 'From', 'smsbd' ); ?></label>
			<input type="date" name="date_from" id="smssbd-filter-date-from" value="<?php echo esc_attr( $date_from_filter ); ?>">
		</div>

		<div class="smssbd-field smssbd-field--inline">
			<label for="smssbd-filter-date-to"><?php esc_html_e( 'To', 'smsbd' ); ?></label>
			<input type="date" name="date_to" id="smssbd-filter-date-to" value="<?php echo esc_attr( $date_to_filter ); ?>">
		</div>

		<div class="smssbd-field smssbd-field--inline smssbd-field--actions">
			<button type="submit" class="smssbd-btn smssbd-btn--primary"><?php esc_html_e( 'Filter', 'smsbd' ); ?></button>
			<a class="smssbd-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-logs' ) ); ?>"><?php esc_html_e( 'Reset', 'smsbd' ); ?></a>
		</div>
	</form>

	<div class="smssbd-card">
		<?php $table->display(); ?>
	</div>
</div>
