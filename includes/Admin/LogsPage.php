<?php
namespace SmsBd\Admin;

use SmsBd\Core\Capabilities;
use SmsBd\Core\Plugin;
use SmsBd\Database\MessagesRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Controller for the SMS Logs admin page (§15).
 *
 * Menu.php (owned by another agent) registers the "SMS Logs" menu slot and
 * simply does `do_action( 'smsbd_render_logs_page' )` — this class is what
 * actually renders behind that hook, keeping the two files decoupled.
 */
class LogsPage {

	private MessagesRepository $repository;

	public function __construct( MessagesRepository $repository ) {
		$this->repository = $repository;
	}

	public function register(): void {
		add_action( 'smsbd_render_logs_page', array( $this, 'render' ) );
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::VIEW_LOGS ) ) {
			wp_die( esc_html__( 'You do not have permission to view SMS logs.', 'smsbd' ) );
		}

		$table = new LogsListTable( $this->repository );
		$table->prepare_items();

		$events = Plugin::instance()->event_registry()->all();

		Shell::start( 'logs' );
		require SMSBD_PATH . 'templates/admin/logs.php';
		Shell::end();
	}
}
