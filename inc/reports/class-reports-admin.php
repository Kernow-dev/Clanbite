<?php
/**
 * The reports queue screen and the notice moderators get when something is reported.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * One **Reports** screen for every kind of report (a team, a feed post, a forum reply, a product review, whatever an add-on registers).
 * Site managers find it under Clanbite → Reports; a group manager, team captain or forum moderator who is not a site manager gets a
 * top-level **Reports** entry that lists only the reports they may handle. The screen reads and changes reports only through
 * {@see Service} (the same code as the `clanbite/v1/reports` routes), so every rule about who sees and handles what stays in one place.
 *
 * When something is reported, the people who can handle it are told through Clanbite Notifications (see {@see self::notify_moderators()}).
 * A target adds its own moderators with the `notify` callback of {@see clanbite_register_report_target()}.
 *
 * Extension authors do not call this class: register a report target, and its reports show up here.
 */
final class Admin {

	/**
	 * Menu slug of the screen (`admin.php?page=clanbite-reports`).
	 */
	public const SLUG = 'clanbite-reports';

	/**
	 * Option holding the ID of the page that shows the **Reports queue** block.
	 */
	private const PAGE_OPTION = 'clanbite_reports_queue_page';

	/**
	 * Most people one new report tells (site managers only: a target's own moderators are not counted against it).
	 */
	private const MAX_SITE_MANAGERS = 25;

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ), 20 );
		add_action( 'admin_post_clanbite_handle_report', array( self::class, 'handle_post' ) );
		add_action( 'clanbite_report_created', array( self::class, 'notify_moderators' ), 20, 4 );
		add_action( 'init', array( self::class, 'register_messages' ), 5 );
		add_action( 'save_post_page', array( self::class, 'remember_queue_page' ), 10, 2 );
	}

	/**
	 * Address of the screen.
	 *
	 * @param array<string, string|int> $args Extra query arguments (`status`, `type`, `paged`).
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Wording of the "someone reported something" notification.
	 *
	 * @return void
	 */
	public static function register_messages(): void {
		if ( ! function_exists( 'clanbite_register_message' ) ) {
			return;
		}
		clanbite_register_message(
			'reports.new_report',
			array(
				'group'        => 'general',
				'label'        => __( 'Moderators: something was reported', 'clanbite' ),
				'default'      => __( '{reporter} reported {what}: {title}', 'clanbite' ),
				'placeholders' => array(
					'reporter' => __( 'name of the person who reported it', 'clanbite' ),
					'what'     => __( 'kind of content (for example "Feed post")', 'clanbite' ),
					'title'    => __( 'title or start of the content', 'clanbite' ),
				),
			)
		);
	}

	/**
	 * Add the menu entry for whoever may open the queue.
	 *
	 * @return void
	 */
	public static function add_menu(): void {
		$user_id = get_current_user_id();
		if ( ! Service::can_access_queue( $user_id ) ) {
			return;
		}
		$pending = Service::list_for_viewer(
			$user_id,
			array(
				'status'   => Service::PENDING,
				'per_page' => 1,
			)
		)['total'];
		$label   = __( 'Reports', 'clanbite' ) . ( $pending > 0 ? ' <span class="awaiting-mod">' . (int) $pending . '</span>' : '' );
		$title   = __( 'Reports', 'clanbite' );
		if ( current_user_can( 'manage_options' ) ) {
			add_submenu_page( 'clanbite', $title, $label, 'read', self::SLUG, array( self::class, 'render' ) );

			return;
		}
		add_menu_page( $title, $label, 'read', self::SLUG, array( self::class, 'render' ), 'dashicons-flag', 58 );
	}

	/**
	 * Print the screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		$user_id = get_current_user_id();
		if ( ! Service::can_access_queue( $user_id ) ) {
			wp_die( esc_html__( 'You do not have access to reports.', 'clanbite' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap clanbite-reports"><h1 class="wp-heading-inline">' . esc_html__( 'Reports', 'clanbite' ) . '</h1><hr class="wp-header-end" />';
		Queue_View::render( $user_id, self::url(), 'admin' );
		echo '</div>';
	}

	/**
	 * Where a moderator is sent to read reports: the page that shows the **Reports queue** block when the site has one, else the admin screen.
	 *
	 * @return string
	 */
	public static function moderator_url(): string {
		$page = self::queue_page_url();

		return '' !== $page ? $page : self::url();
	}

	/**
	 * Address of the published page that holds the **Reports queue** block ('' when there is none).
	 *
	 * @return string
	 */
	public static function queue_page_url(): string {
		$id   = (int) get_option( self::PAGE_OPTION, 0 );
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || ! has_block( 'clanbite/reports-queue', $post ) ) {
			return '';
		}

		return (string) get_permalink( $post );
	}

	/**
	 * Remember the page that holds the **Reports queue** block, so notifications can link to it. Runs when a page is saved.
	 *
	 * @param int      $post_id Page ID.
	 * @param \WP_Post $post    The page.
	 * @return void
	 */
	public static function remember_queue_page( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || wp_is_post_revision( (int) $post_id ) || wp_is_post_autosave( (int) $post_id ) ) {
			return;
		}
		$has = 'publish' === $post->post_status && has_block( 'clanbite/reports-queue', $post );
		if ( $has ) {
			update_option( self::PAGE_OPTION, (int) $post_id, false );
		} elseif ( (int) get_option( self::PAGE_OPTION, 0 ) === (int) $post_id ) {
			delete_option( self::PAGE_OPTION );
		}
	}

	/**
	 * Handle the form: check the person, the nonce and the report, then let {@see Service::handle()} apply every rule.
	 *
	 * @return void
	 */
	public static function handle_post(): void {
		$id = isset( $_POST['report_id'] ) ? absint( $_POST['report_id'] ) : 0;
		check_admin_referer( 'clanbite_handle_report_' . $id );

		$ignore = isset( $_POST['decision'] ) && 'ignore' === sanitize_key( wp_unslash( (string) $_POST['decision'] ) );
		$wanted = isset( $_POST['report_actions'] ) ? array_map( 'sanitize_key', array_map( 'strval', (array) wp_unslash( $_POST['report_actions'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised by the map.
		$result = Service::handle(
			$id,
			get_current_user_id(),
			array(
				'ignore'               => $ignore,
				'actions'              => $ignore ? array() : $wanted,
				'response_to_reporter' => isset( $_POST['response_to_reporter'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['response_to_reporter'] ) ) : '',
			)
		);
		$code   = is_wp_error( $result ) ? $result->get_error_code() : 'ok';
		$return = isset( $_POST['return_url'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( (string) $_POST['return_url'] ) ), '' ) : '';
		wp_safe_redirect( add_query_arg( Queue_View::ARG_NOTICE, (string) $code, '' !== $return ? $return : self::moderator_url() ) );
		exit;
	}

	/**
	 * Tell the people who can handle a new report.
	 *
	 * Site managers always (the first {@see self::MAX_SITE_MANAGERS}), plus whoever the target's `notify` callback returns (a group's
	 * managers, a forum's moderators) and whoever the `clanbite_report_moderators` filter adds. Each person is checked with
	 * {@see Service::can_handle()}, so nobody is told about a report they could not open. Needs Clanbite Notifications.
	 *
	 * @param int    $report_id   The new report.
	 * @param int    $reporter_id Who reported it.
	 * @param string $type        Target type.
	 * @param int    $target_id   What was reported.
	 * @return void
	 */
	public static function notify_moderators( $report_id, $reporter_id, $type, $target_id ): void {
		if ( ! function_exists( 'clanbite_notify' ) || ! function_exists( 'clanbite_notifications_extension_active' ) || ! clanbite_notifications_extension_active() ) {
			return;
		}
		$report = Service::get( (int) $report_id );
		$target = clanbite_get_report_target( (string) $type );
		if ( ! $report || ! $target ) {
			return;
		}
		$content = call_user_func( $target['resolve'], (int) $target_id );
		$content = is_array( $content ) ? $content : array();

		$ids = array_map(
			'intval',
			get_users(
				array(
					'capability' => 'manage_options',
					'fields'     => 'ID',
					'number'     => self::MAX_SITE_MANAGERS,
				)
			)
		);
		if ( isset( $target['notify'] ) && is_callable( $target['notify'] ) ) {
			$ids = array_merge( $ids, array_map( 'intval', (array) call_user_func( $target['notify'], $report, $content ) ) );
		}

		/**
		 * Filters who is told that something was reported.
		 *
		 * Each person is still checked with the target's own rule for who handles a report, so adding someone here never shows them a
		 * report they could not open.
		 *
		 * @param int[]                $ids     User IDs to tell (site managers and the target's own moderators).
		 * @param object               $report  The report row.
		 * @param array<string, mixed> $content What was reported (`title`, `excerpt`, `url`, `author_id`, `context_id`, `parent_id`).
		 */
		$ids = (array) apply_filters( 'clanbite_report_moderators', $ids, $report, $content );

		$text = clanbite_get_message(
			'reports.new_report',
			array(
				'reporter' => clanbite_get_player_name( (int) $reporter_id, array( 'context' => 'report' ) ),
				'what'     => (string) $target['label'],
				'title'    => '' !== (string) ( $content['title'] ?? '' ) ? (string) $content['title'] : (string) $target['label'],
			)
		);
		foreach ( array_unique( array_filter( array_map( 'intval', $ids ) ) ) as $user_id ) {
			if ( $user_id === (int) $reporter_id || ! Service::can_handle( $user_id, $report ) ) {
				continue;
			}
			clanbite_notify(
				$user_id,
				'report_created',
				$text,
				array(
					'actor_id'    => (int) $reporter_id,
					'object_type' => 'report',
					'object_id'   => (int) $report_id,
					'url'         => self::moderator_url(),
					'dedupe'      => false,
				)
			);
		}
	}
}
