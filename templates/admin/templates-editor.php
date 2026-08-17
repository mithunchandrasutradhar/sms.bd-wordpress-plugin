<?php
/**
 * Admin: SMS Template editor view — new/edit (§12).
 *
 * @package SmsBd
 * @var \SmsBd\Templates\TemplateManager $manager
 * @var \SmsBd\Core\EventRegistry        $events
 * @var object|null                      $template
 * @var int                              $id
 * @var string                           $selected_event
 * @var array{encoding:string,length:int,segments:int} $segments
 * @var string                           $preview
 * @var array{warnings:string[],success:string} $notice
 * @var string                           $action
 */

namespace SmsBd\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$name           = $template->name ?? '';
$message        = $template->message ?? '';
$recipient_type = $template->recipient_type ?? 'customer';
$sender_id      = $template->sender_id ?? '';
$content_id     = $template->content_id ?? '';
$enabled        = $template ? (bool) $template->enabled : true;

$list_url = add_query_arg( array( 'page' => 'smsbd-templates' ), admin_url( 'admin.php' ) );
?>
<div class="wrap smssbd-admin-wrap">
	<h1><?php echo 'new' === $action ? esc_html__( 'Add New Template', 'smsbd' ) : esc_html__( 'Edit Template', 'smsbd' ); ?></h1>

	<?php if ( ! empty( $notice['success'] ) ) : ?>
		<div class="smssbd-notice smssbd-notice--success"><p><?php echo esc_html( $notice['success'] ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! empty( $notice['warnings'] ) ) : ?>
		<div class="smssbd-notice smssbd-notice--warning">
			<ul>
				<?php foreach ( $notice['warnings'] as $warning ) : ?>
					<li><?php echo esc_html( $warning ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<div class="smssbd-card smssbd-template-editor">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-templates' ) ); ?>">
			<?php wp_nonce_field( 'smsbd_save_template', '_wpnonce' ); ?>
			<input type="hidden" name="smsbd_template_action" value="save">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">

			<table class="form-table smssbd-form-table">
				<tr>
					<th><label for="smssbd-name"><?php esc_html_e( 'Template Name', 'smsbd' ); ?></label></th>
					<td><input type="text" id="smssbd-name" name="name" class="regular-text" value="<?php echo esc_attr( $name ); ?>" required></td>
				</tr>
				<tr>
					<th><label for="smssbd-event"><?php esc_html_e( 'Event', 'smsbd' ); ?></label></th>
					<td>
						<select id="smssbd-event" name="event">
							<?php foreach ( $events->all() as $key => $event ) : ?>
								<option
									value="<?php echo esc_attr( $key ); ?>"
									<?php selected( $selected_event, $key ); ?>
									data-variables="<?php echo esc_attr( wp_json_encode( $event['variables'] ) ); ?>"
								>
									<?php echo esc_html( $event['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th><label for="smssbd-message"><?php esc_html_e( 'Message', 'smsbd' ); ?></label></th>
					<td>
						<textarea id="smssbd-message" name="message" class="large-text smssbd-textarea" rows="5" required><?php echo esc_textarea( $message ); ?></textarea>

						<p class="description">
							<span id="smssbd-char-count">0</span> <?php esc_html_e( 'characters (live)', 'smsbd' ); ?>
							&mdash;
							<?php
							printf(
								/* translators: 1: character length, 2: encoding, 3: segment count */
								esc_html__( 'last saved estimate: %1$d chars (%2$s), %3$d segment(s)', 'smsbd' ),
								(int) $segments['length'],
								esc_html( $segments['encoding'] ),
								(int) $segments['segments']
							);
							?>
						</p>

						<div class="smssbd-variable-picker">
							<label for="smssbd-variable-select" class="screen-reader-text"><?php esc_html_e( 'Insert variable', 'smsbd' ); ?></label>
							<select id="smssbd-variable-select">
								<?php foreach ( $events->variables_for( $selected_event ) as $variable ) : ?>
									<option value="<?php echo esc_attr( $variable ); ?>">{<?php echo esc_html( $variable ); ?>}</option>
								<?php endforeach; ?>
							</select>
							<button type="button" class="smssbd-btn" data-smssbd-insert-variable data-target="smssbd-message" data-source="smssbd-variable-select">
								<?php esc_html_e( 'Insert Variable', 'smsbd' ); ?>
							</button>
						</div>
					</td>
				</tr>
				<tr>
					<th><label for="smssbd-recipient-type"><?php esc_html_e( 'Recipient Type', 'smsbd' ); ?></label></th>
					<td>
						<select id="smssbd-recipient-type" name="recipient_type">
							<option value="customer" <?php selected( $recipient_type, 'customer' ); ?>><?php esc_html_e( 'Customer', 'smsbd' ); ?></option>
							<option value="admin" <?php selected( $recipient_type, 'admin' ); ?>><?php esc_html_e( 'Admin', 'smsbd' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th><label for="smssbd-sender-id"><?php esc_html_e( 'Sender ID', 'smsbd' ); ?></label></th>
					<td>
						<input
							type="text"
							id="smssbd-sender-id"
							name="sender_id"
							class="regular-text"
							value="<?php echo esc_attr( $sender_id ); ?>"
							placeholder="<?php esc_attr_e( 'Leave blank to use the default Sender ID', 'smsbd' ); ?>"
						>
					</td>
				</tr>
				<tr>
					<th><label for="smssbd-content-id"><?php esc_html_e( 'Content ID', 'smsbd' ); ?></label></th>
					<td><input type="text" id="smssbd-content-id" name="content_id" class="regular-text" value="<?php echo esc_attr( $content_id ); ?>"></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Enabled', 'smsbd' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="enabled" value="1" <?php checked( $enabled ); ?>>
							<?php esc_html_e( 'Send this template automatically when the event above occurs', 'smsbd' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<?php if ( $template ) : ?>
				<div class="smssbd-card smssbd-template-preview">
					<h3><?php esc_html_e( 'Preview (sample data)', 'smsbd' ); ?></h3>
					<p><?php echo esc_html( $preview ); ?></p>
				</div>
			<?php endif; ?>

			<p class="smssbd-form-actions">
				<button type="submit" class="smssbd-btn smssbd-btn--primary"><?php esc_html_e( 'Save Template', 'smsbd' ); ?></button>
				<button type="submit" name="smsbd_save_draft" value="1" class="smssbd-btn"><?php esc_html_e( 'Save as Draft', 'smsbd' ); ?></button>
				<a href="<?php echo esc_url( $list_url ); ?>" class="smssbd-btn"><?php esc_html_e( 'Cancel', 'smsbd' ); ?></a>
			</p>
		</form>

		<div
			class="smssbd-card smssbd-test-sms-form"
			data-message-source="smssbd-message"
			data-sender-source="smssbd-sender-id"
			data-content-source="smssbd-content-id"
		>
			<h3><?php esc_html_e( 'Send Test SMS', 'smsbd' ); ?></h3>
			<p class="smssbd-notice smssbd-notice--warning"><?php esc_html_e( 'Test SMS will consume SMS balance.', 'smsbd' ); ?></p>

			<div class="smssbd-field">
				<label for="smssbd-test-to"><?php esc_html_e( 'Recipient Number', 'smsbd' ); ?></label>
				<input type="tel" id="smssbd-test-to" name="to" class="smssbd-input" placeholder="01XXXXXXXXX">
			</div>

			<input type="hidden" name="message">
			<input type="hidden" name="sender_id">
			<input type="hidden" name="content_id">

			<button type="button" class="smssbd-btn smssbd-btn--primary" data-smssbd-send-test>
				<?php esc_html_e( 'Send Test SMS (uses the message above, including unsaved changes)', 'smsbd' ); ?>
			</button>

			<div class="smssbd-test-sms-result" data-smssbd-test-result hidden></div>
		</div>
	</div>
</div>
