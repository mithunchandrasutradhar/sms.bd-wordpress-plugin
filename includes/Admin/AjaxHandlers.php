<?php
namespace SmsBd\Admin;

use SmsBd\Core\Capabilities;
use SmsBd\Core\Plugin;
use SmsBd\Templates\TemplateManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers wp_ajax_smsbd_* handlers and enqueues the shared admin
 * assets (assets/css/admin.css, assets/js/admin.js).
 *
 * Plugin.php (final/owned) unconditionally instantiates this class whenever
 * is_admin() via `( new AjaxHandlers( $this ) )->register();`. Since Menu.php
 * (owned by another agent) only registers menu slots and fires
 * `smsbd_render_logs_page` / `smsbd_render_templates_page` without rendering
 * anything itself, this is also the one guaranteed instantiation point left
 * to wire LogsPage and TemplatesPage onto those hooks without touching any
 * of the other agent's files.
 */
class AjaxHandlers {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'wp_ajax_smsbd_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_smsbd_send_test_sms', array( $this, 'ajax_send_test_sms' ) );
		add_action( 'wp_ajax_smsbd_refresh_delivery', array( $this, 'ajax_refresh_delivery' ) );
		add_action( 'wp_ajax_smsbd_duplicate_template', array( $this, 'ajax_duplicate_template' ) );
		add_action( 'wp_ajax_smsbd_resend_message', array( $this, 'ajax_resend_message' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		( new LogsPage( $this->plugin->messages_repository() ) )->register();
		( new TemplatesPage( $this->template_manager(), $this->plugin->event_registry() ) )->register();
	}

	private function template_manager(): TemplateManager {
		return new TemplateManager( $this->plugin->templates_repository(), $this->plugin->event_registry() );
	}

	/**
	 * Load admin.css/admin.js only on this plugin's own admin pages (§44).
	 */
	public function enqueue_assets(): void {
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

		if ( '' === $page || 0 !== strpos( $page, 'smsbd' ) ) {
			return;
		}

		wp_enqueue_style( 'smssbd-admin', SMSBD_URL . 'assets/css/admin.css', array(), SMSBD_VERSION );
		wp_enqueue_script( 'smssbd-admin', SMSBD_URL . 'assets/js/admin.js', array( 'jquery' ), SMSBD_VERSION, true );

		wp_localize_script(
			'smssbd-admin',
			'smsbdAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonces'  => array(
					'testConnection'    => wp_create_nonce( 'smsbd_test_connection' ),
					'sendTestSms'       => wp_create_nonce( 'smsbd_send_test_sms' ),
					'refreshDelivery'   => wp_create_nonce( 'smsbd_refresh_delivery' ),
					'duplicateTemplate' => wp_create_nonce( 'smsbd_duplicate_template' ),
					'resendMessage'     => wp_create_nonce( 'smsbd_resend_message' ),
				),
			)
		);
	}

	public function ajax_test_connection(): void {
		if ( ! check_ajax_referer( 'smsbd_test_connection', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh and try again.', 'smsbd' ) ) );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'smsbd' ) ) );
			return;
		}

		$response = $this->plugin->sms_service()->get_balance();

		if ( ! $response->success ) {
			wp_send_json_error( array( 'message' => $response->message ) );
			return;
		}

		wp_send_json_success(
			array(
				'message'          => __( 'Connected', 'smsbd' ),
				'balance'          => $response->charge,
				'response_time_ms' => get_option( 'smsbd_last_response_time_ms' ),
			)
		);
	}

	public function ajax_send_test_sms(): void {
		if ( ! check_ajax_referer( 'smsbd_send_test_sms', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh and try again.', 'smsbd' ) ) );
			return;
		}

		if ( ! current_user_can( Capabilities::SEND_SMS ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'smsbd' ) ) );
			return;
		}

		$to         = sanitize_text_field( wp_unslash( $_POST['to'] ?? '' ) );
		$message    = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
		$sender_id  = sanitize_text_field( wp_unslash( $_POST['sender_id'] ?? '' ) );
		$content_id = sanitize_text_field( wp_unslash( $_POST['content_id'] ?? '' ) );

		if ( '' === $to || '' === $message ) {
			wp_send_json_error( array( 'message' => __( 'Recipient and message are required.', 'smsbd' ) ) );
			return;
		}

		$response = $this->plugin->sms_service()->send(
			array(
				'to'         => $to,
				'message'    => $message,
				'sender_id'  => $sender_id,
				'content_id' => $content_id,
				'event_type' => 'test',
				'source'     => 'test_sms',
				// Every test send is intentional — never treated as a duplicate.
				'dedupe'     => false,
			)
		);

		if ( ! $response->success ) {
			wp_send_json_error( $response->to_array() );
			return;
		}

		wp_send_json_success( $response->to_array() );
	}

	public function ajax_refresh_delivery(): void {
		if ( ! check_ajax_referer( 'smsbd_refresh_delivery', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh and try again.', 'smsbd' ) ) );
			return;
		}

		if ( ! current_user_can( Capabilities::VIEW_LOGS ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'smsbd' ) ) );
			return;
		}

		$id  = isset( $_POST['message_id'] ) ? absint( wp_unslash( $_POST['message_id'] ) ) : 0;
		$row = $id ? $this->plugin->messages_repository()->find( $id ) : null;

		if ( ! $row || empty( $row->request_id ) ) {
			wp_send_json_error( array( 'message' => __( 'This message has no request ID to refresh.', 'smsbd' ) ) );
			return;
		}

		$response = $this->plugin->sms_service()->get_report( $row->request_id );

		if ( ! $response->success ) {
			wp_send_json_error( array( 'message' => $response->message ) );
			return;
		}

		$delivery_status = $response->status ?: $row->delivery_status;
		$charge          = $response->charge ?: $row->charge;

		$this->plugin->messages_repository()->update(
			$id,
			array(
				'delivery_status' => $delivery_status,
				'charge'          => $charge,
			)
		);

		wp_send_json_success(
			array(
				'delivery_status' => $delivery_status,
				'charge'          => $charge,
			)
		);
	}

	/**
	 * Manual "Resend" from the Logs page (§32/§66) — re-sends the exact
	 * stored recipient/message/sender/content of a past log row as a brand
	 * new send attempt. Always bypasses the normal event+order+recipient
	 * dedupe window: an explicit admin click is, by definition, an
	 * intentional resend, not an accidental duplicate.
	 */
	public function ajax_resend_message(): void {
		if ( ! check_ajax_referer( 'smsbd_resend_message', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh and try again.', 'smsbd' ) ) );
			return;
		}

		if ( ! current_user_can( Capabilities::SEND_SMS ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'smsbd' ) ) );
			return;
		}

		$id  = isset( $_POST['message_id'] ) ? absint( wp_unslash( $_POST['message_id'] ) ) : 0;
		$row = $id ? $this->plugin->messages_repository()->find( $id ) : null;

		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'Message not found.', 'smsbd' ) ) );
			return;
		}

		$response = $this->plugin->sms_service()->send(
			array(
				'to'          => $row->recipient,
				'message'     => (string) $row->message,
				'sender_id'   => (string) ( $row->sender_id ?? '' ),
				'content_id'  => (string) ( $row->content_id ?? '' ),
				'event_type'  => $row->event_type,
				'source'      => 'resend',
				'user_id'     => $row->user_id ? (int) $row->user_id : null,
				'order_id'    => $row->order_id ? (int) $row->order_id : null,
				'template_id' => $row->template_id ? (int) $row->template_id : null,
				'dedupe'      => false,
			)
		);

		if ( ! $response->success ) {
			wp_send_json_error( $response->to_array() );
			return;
		}

		wp_send_json_success( $response->to_array() );
	}

	public function ajax_duplicate_template(): void {
		if ( ! check_ajax_referer( 'smsbd_duplicate_template', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh and try again.', 'smsbd' ) ) );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_TEMPLATES ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'smsbd' ) ) );
			return;
		}

		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;

		$new_id = $id ? $this->template_manager()->duplicate( $id ) : null;

		if ( null === $new_id ) {
			wp_send_json_error( array( 'message' => __( 'Template not found.', 'smsbd' ) ) );
			return;
		}

		wp_send_json_success( array( 'id' => $new_id ) );
	}
}
