<?php
/**
 * Admin: SMS Templates list view (§12).
 *
 * @package SmsBd
 * @var \SmsBd\Templates\TemplateManager $manager
 * @var \SmsBd\Core\EventRegistry        $events
 * @var object[]                        $rows
 * @var array{warnings:string[],success:string} $notice
 * @var int                             $total_items
 * @var int                             $total_pages
 * @var int                             $current_page
 */

namespace SmsBd\Admin;

use SmsBd\Core\TemplateEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$new_url = add_query_arg(
	array(
		'page'   => 'smsbd-templates',
		'action' => 'new',
	),
	admin_url( 'admin.php' )
);
?>
<div class="wrap smssbd-admin-wrap">
	<h1 class="smssbd-page-title">
		<?php esc_html_e( 'SMS Templates', 'smsbd' ); ?>
		<a href="<?php echo esc_url( $new_url ); ?>" class="smssbd-btn smssbd-btn--primary">
			<?php esc_html_e( 'Add New Template', 'smsbd' ); ?>
		</a>
	</h1>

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

	<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-templates' ) ); ?>" class="smssbd-inline-form">
		<?php wp_nonce_field( 'smsbd_restore_default_templates', '_wpnonce' ); ?>
		<input type="hidden" name="smsbd_template_action" value="restore_defaults">
		<button
			type="submit"
			class="smssbd-btn"
			onclick="return confirm('<?php echo esc_js( __( 'Restore any missing default templates?', 'smsbd' ) ); ?>');"
		>
			<?php esc_html_e( 'Restore Default Templates', 'smsbd' ); ?>
		</button>
	</form>

	<?php if ( empty( $rows ) ) : ?>
		<div class="smssbd-empty-state">
			<h2><?php esc_html_e( 'No SMS templates yet', 'smsbd' ); ?></h2>
			<p><?php esc_html_e( 'Create your first template to start sending automated customer notifications.', 'smsbd' ); ?></p>
			<a href="<?php echo esc_url( $new_url ); ?>" class="smssbd-btn smssbd-btn--primary">
				<?php esc_html_e( 'Create Template', 'smsbd' ); ?>
			</a>
		</div>
	<?php else : ?>
		<div class="smssbd-card">
			<table class="widefat smssbd-form-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Name', 'smsbd' ); ?></th>
						<th><?php esc_html_e( 'Event', 'smsbd' ); ?></th>
						<th><?php esc_html_e( 'Recipient Type', 'smsbd' ); ?></th>
						<th><?php esc_html_e( 'Length / Segments', 'smsbd' ); ?></th>
						<th><?php esc_html_e( 'Status', 'smsbd' ); ?></th>
						<th><?php esc_html_e( 'Updated', 'smsbd' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'smsbd' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$segments = TemplateEngine::estimate_segments( $row->message );
						$edit_url = add_query_arg(
							array(
								'page'   => 'smsbd-templates',
								'action' => 'edit',
								'id'     => $row->id,
							),
							admin_url( 'admin.php' )
						);
						?>
						<tr>
							<td><strong><?php echo esc_html( $row->name ); ?></strong></td>
							<td><?php echo esc_html( $events->label_for( $row->event ) ); ?></td>
							<td><?php echo esc_html( ucfirst( $row->recipient_type ) ); ?></td>
							<td>
								<?php
								printf(
									/* translators: 1: character length, 2: encoding, 3: segment count */
									esc_html__( '%1$d chars (%2$s) · %3$d segment(s)', 'smsbd' ),
									(int) $segments['length'],
									esc_html( $segments['encoding'] ),
									(int) $segments['segments']
								);
								?>
							</td>
							<td>
								<?php if ( $row->enabled ) : ?>
									<span class="smssbd-badge smssbd-badge--delivered"><?php esc_html_e( 'Enabled', 'smsbd' ); ?></span>
								<?php else : ?>
									<span class="smssbd-badge smssbd-badge--unknown"><?php esc_html_e( 'Disabled', 'smsbd' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $row->updated_at ) ); ?></td>
							<td class="smssbd-row-actions">
								<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'smsbd' ); ?></a>

								<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-templates' ) ); ?>" class="smssbd-inline-form">
									<?php wp_nonce_field( 'smsbd_duplicate_template_' . $row->id, '_wpnonce' ); ?>
									<input type="hidden" name="smsbd_template_action" value="duplicate">
									<input type="hidden" name="id" value="<?php echo esc_attr( $row->id ); ?>">
									<button type="submit" class="button-link"><?php esc_html_e( 'Duplicate', 'smsbd' ); ?></button>
								</form>

								<form
									method="post"
									action="<?php echo esc_url( admin_url( 'admin.php?page=smsbd-templates' ) ); ?>"
									class="smssbd-inline-form"
									onsubmit="return confirm('<?php echo esc_js( __( 'Delete this template? This cannot be undone.', 'smsbd' ) ); ?>');"
								>
									<?php wp_nonce_field( 'smsbd_delete_template_' . $row->id, '_wpnonce' ); ?>
									<input type="hidden" name="smsbd_template_action" value="delete">
									<input type="hidden" name="id" value="<?php echo esc_attr( $row->id ); ?>">
									<button type="submit" class="button-link smssbd-text-danger"><?php esc_html_e( 'Delete', 'smsbd' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<?php if ( $total_pages > 1 ) : ?>
			<?php
			$first_row = ( ( $current_page - 1 ) * count( $rows ) ) + 1;
			$prev_url  = add_query_arg(
				array(
					'page'  => 'smsbd-templates',
					'paged' => max( 1, $current_page - 1 ),
				),
				admin_url( 'admin.php' )
			);
			$next_url  = add_query_arg(
				array(
					'page'  => 'smsbd-templates',
					'paged' => min( $total_pages, $current_page + 1 ),
				),
				admin_url( 'admin.php' )
			);
			?>
			<div class="smssbd-pagination">
				<span class="smssbd-pagination-summary">
					<?php
					printf(
						/* translators: 1: total number of templates */
						esc_html__( '%1$d templates total', 'smsbd' ),
						(int) $total_items
					);
					?>
				</span>
				<div class="smssbd-pagination-links">
					<?php if ( $current_page > 1 ) : ?>
						<a href="<?php echo esc_url( $prev_url ); ?>" class="smssbd-btn smssbd-btn--sm"><?php esc_html_e( 'Previous', 'smsbd' ); ?></a>
					<?php else : ?>
						<span class="smssbd-btn smssbd-btn--sm" aria-disabled="true"><?php esc_html_e( 'Previous', 'smsbd' ); ?></span>
					<?php endif; ?>

					<span class="smssbd-pagination-page">
						<?php
						printf(
							/* translators: 1: current page, 2: total pages */
							esc_html__( 'Page %1$d of %2$d', 'smsbd' ),
							(int) $current_page,
							(int) $total_pages
						);
						?>
					</span>

					<?php if ( $current_page < $total_pages ) : ?>
						<a href="<?php echo esc_url( $next_url ); ?>" class="smssbd-btn smssbd-btn--sm"><?php esc_html_e( 'Next', 'smsbd' ); ?></a>
					<?php else : ?>
						<span class="smssbd-btn smssbd-btn--sm" aria-disabled="true"><?php esc_html_e( 'Next', 'smsbd' ); ?></span>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</div>
