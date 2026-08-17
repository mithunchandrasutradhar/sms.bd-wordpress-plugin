<?php
namespace SmsBd\Admin;

use SmsBd\Core\Capabilities;
use SmsBd\Core\EventRegistry;
use SmsBd\Core\TemplateEngine;
use SmsBd\Templates\TemplateManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Controller for the SMS Templates admin page (§12).
 *
 * Menu.php (owned by another agent) registers the "SMS Templates" menu slot
 * and simply does `do_action( 'smsbd_render_templates_page' )` — this class
 * is what actually renders behind that hook, keeping the two files decoupled.
 *
 * Design choice: Duplicate/Delete/Save/Restore Defaults on this page are all
 * plain POST forms with nonce + capability checks, kept consistent with one
 * another (the task brief left duplicate/delete as either AJAX or POST — POST
 * was chosen so every mutating action on this page behaves the same way). A
 * `wp_ajax_smsbd_duplicate_template` handler still exists on AjaxHandlers per
 * spec, for programmatic/future use, but this page's own UI does not call it.
 */
class TemplatesPage {

	private const PER_PAGE = 20;

	private TemplateManager $manager;
	private EventRegistry $events;

	public function __construct( TemplateManager $manager, EventRegistry $events ) {
		$this->manager = $manager;
		$this->events  = $events;
	}

	public function register(): void {
		add_action( 'smsbd_render_templates_page', array( $this, 'render' ) );
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_TEMPLATES ) ) {
			wp_die( esc_html__( 'You do not have permission to manage SMS templates.', 'smsbd' ) );
		}

		$this->maybe_handle_post();

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$notice = $this->consume_notice();

		if ( in_array( $action, array( 'new', 'edit' ), true ) ) {
			$this->render_editor( $action, $notice );
		} else {
			$this->render_list( $notice );
		}
	}

	/**
	 * @param array{warnings:string[],success:string} $notice
	 */
	private function render_list( array $notice ): void {
		$manager     = $this->manager;
		$events      = $this->events;
		$paged       = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$result      = $manager->repository()->paginate( self::PER_PAGE, $paged );
		$rows        = $result['rows'];
		$total_items = $result['total'];
		$total_pages = (int) ceil( $total_items / self::PER_PAGE );
		$current_page = min( $paged, max( 1, $total_pages ) );

		Shell::start( 'templates' );
		require SMSBD_PATH . 'templates/admin/templates-list.php';
		Shell::end();
	}

	/**
	 * @param array{warnings:string[],success:string} $notice
	 */
	private function render_editor( string $action, array $notice ): void {
		$id       = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$template = $id ? $this->manager->repository()->find( $id ) : null;

		if ( 'edit' === $action && ! $template ) {
			wp_die( esc_html__( 'Template not found.', 'smsbd' ) );
		}

		$events         = $this->events;
		$manager        = $this->manager;
		$all_events     = $events->all();
		$selected_event = $template->event ?? ( array_key_first( $all_events ) ?? '' );
		$segments       = TemplateEngine::estimate_segments( $template->message ?? '' );
		$preview        = $template ? TemplateEngine::render( $template->message, $this->sample_variables() ) : '';

		Shell::start( 'templates' );
		require SMSBD_PATH . 'templates/admin/templates-editor.php';
		Shell::end();
	}

	private function maybe_handle_post(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['smsbd_template_action'] ) ) {
			return;
		}

		switch ( sanitize_key( wp_unslash( $_POST['smsbd_template_action'] ) ) ) {
			case 'save':
				$this->handle_save();
				break;
			case 'duplicate':
				$this->handle_duplicate();
				break;
			case 'delete':
				$this->handle_delete();
				break;
			case 'restore_defaults':
				$this->handle_restore_defaults();
				break;
		}
	}

	private function handle_save(): void {
		check_admin_referer( 'smsbd_save_template', '_wpnonce' );

		if ( ! current_user_can( Capabilities::MANAGE_TEMPLATES ) ) {
			wp_die( esc_html__( 'Permission denied.', 'smsbd' ) );
		}

		$id       = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$is_draft = isset( $_POST['smsbd_save_draft'] );

		$data = array(
			'name'           => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'event'          => sanitize_text_field( wp_unslash( $_POST['event'] ?? '' ) ),
			'message'        => sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ),
			'recipient_type' => sanitize_text_field( wp_unslash( $_POST['recipient_type'] ?? 'customer' ) ),
			'sender_id'      => sanitize_text_field( wp_unslash( $_POST['sender_id'] ?? '' ) ),
			'content_id'     => sanitize_text_field( wp_unslash( $_POST['content_id'] ?? '' ) ),
			// Draft always saves disabled regardless of the checkbox state.
			'enabled'        => $is_draft ? 0 : ( isset( $_POST['enabled'] ) ? 1 : 0 ),
		);

		$result = $this->manager->save( $data, $id ?: null );

		$this->store_notice(
			$result['warnings'],
			$is_draft ? __( 'Template saved as draft.', 'smsbd' ) : __( 'Template saved.', 'smsbd' )
		);

		$this->redirect(
			array(
				'action' => 'edit',
				'id'     => $result['id'],
			)
		);
	}

	private function handle_duplicate(): void {
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;

		check_admin_referer( 'smsbd_duplicate_template_' . $id, '_wpnonce' );

		if ( ! current_user_can( Capabilities::MANAGE_TEMPLATES ) ) {
			wp_die( esc_html__( 'Permission denied.', 'smsbd' ) );
		}

		$new_id = $id ? $this->manager->duplicate( $id ) : null;

		if ( $new_id ) {
			$this->store_notice( array(), __( 'Template duplicated.', 'smsbd' ) );
		} else {
			$this->store_notice( array( __( 'Could not duplicate: template not found.', 'smsbd' ) ), '' );
		}

		$this->redirect( array() );
	}

	private function handle_delete(): void {
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;

		check_admin_referer( 'smsbd_delete_template_' . $id, '_wpnonce' );

		if ( ! current_user_can( Capabilities::MANAGE_TEMPLATES ) ) {
			wp_die( esc_html__( 'Permission denied.', 'smsbd' ) );
		}

		if ( $id ) {
			$this->manager->repository()->delete( $id );
		}

		$this->store_notice( array(), __( 'Template deleted.', 'smsbd' ) );

		$this->redirect( array() );
	}

	private function handle_restore_defaults(): void {
		check_admin_referer( 'smsbd_restore_default_templates', '_wpnonce' );

		if ( ! current_user_can( Capabilities::MANAGE_TEMPLATES ) ) {
			wp_die( esc_html__( 'Permission denied.', 'smsbd' ) );
		}

		$this->manager->restore_defaults();

		$this->store_notice( array(), __( 'Default templates restored.', 'smsbd' ) );

		$this->redirect( array() );
	}

	/**
	 * @param array<string,int|string> $extra_args
	 */
	private function redirect( array $extra_args ): void {
		$url = add_query_arg(
			array_merge( array( 'page' => 'smsbd-templates' ), $extra_args ),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * @param string[] $warnings
	 */
	private function store_notice( array $warnings, string $success_message ): void {
		set_transient(
			'smsbd_template_notice_' . get_current_user_id(),
			array(
				'warnings' => $warnings,
				'success'  => $success_message,
			),
			30
		);
	}

	/**
	 * @return array{warnings:string[],success:string}
	 */
	private function consume_notice(): array {
		$key    = 'smsbd_template_notice_' . get_current_user_id();
		$notice = get_transient( $key );

		if ( false === $notice ) {
			return array(
				'warnings' => array(),
				'success'  => '',
			);
		}

		delete_transient( $key );

		return wp_parse_args(
			$notice,
			array(
				'warnings' => array(),
				'success'  => '',
			)
		);
	}

	/**
	 * Dummy variable values used to render a server-side sample Preview
	 * (§12 "Preview") — a full live client-side preview isn't required for MVP.
	 *
	 * @return array<string,string>
	 */
	private function sample_variables(): array {
		return array(
			'order_id'           => '1234',
			'order_number'       => '1234',
			'customer_name'      => 'John Doe',
			'first_name'         => 'John',
			'last_name'          => 'Doe',
			'phone'              => '8801700000000',
			'email'              => 'john@example.com',
			'order_total'        => '1,250.00',
			'currency'           => 'BDT',
			'payment_method'     => 'Cash on Delivery',
			'shipping_method'    => 'Standard Delivery',
			'billing_address'    => 'Dhaka, Bangladesh',
			'shipping_address'   => 'Dhaka, Bangladesh',
			'order_status'       => 'processing',
			'order_date'         => gmdate( 'Y-m-d' ),
			'site_name'          => get_bloginfo( 'name' ),
			'site_url'           => home_url(),
			'admin_phone'        => '8801800000000',
			'items_count'        => '2',
			'coupon_code'        => 'SAVE10',
			'customer_note'      => '',
			'otp_code'           => '123456',
			'otp_expiry_minutes' => '5',
		);
	}
}
