<?php
/**
 * Moving the reports Forums collected into core's table.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Before reports lived in core, Forums kept its own (`clanbite_forum_reports`). This copies them across once, keeping their status,
 * who handled them and the moderator's answer. It is safe to run again: a report already copied is skipped (`legacy_source` and
 * `legacy_id` are unique), and the Forums table is only read, never changed.
 *
 * @since 1.15.0
 */
final class Migration {

	/**
	 * Copy Forums' reports.
	 *
	 * @since 1.15.0
	 *
	 * @param bool $keep_ids Keep Forums' own report numbers (for the first copy, into an empty table, so anything that refers to a
	 *                       report, such as a Support Desk ticket or a notification, still points at it). Later copies, of reports
	 *                       an older Forums made after core was updated, get new numbers.
	 * @return int How many reports were copied this time.
	 */
	public static function run( bool $keep_ids = false ): int {
		global $wpdb;
		Schema::maybe_upgrade();
		$old = $wpdb->prefix . 'clanbite_forum_reports';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Looking for Forums' table.
		if ( $old !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) ) {
			return 0;
		}
		$new = esc_sql( Schema::table() );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own tables, names from the prefix; one set-based copy.
		$id_column = esc_sql( $keep_ids ? 'id, ' : '' );
		$id_source = esc_sql( $keep_ids ? 'id, ' : '' );
		$copied    = $wpdb->query(
			"INSERT IGNORE INTO {$new}
				({$id_column}target_type, target_id, context_id, parent_id, reporter_id, reason, status, moderator_response, handled_by, handled_at, created_at, updated_at, legacy_source, legacy_id)
			SELECT {$id_source}CONCAT('forum_', target_type), target_id, forum_id, topic_id, reporter_id, reason, status, moderator_response, handled_by_user_id, handled_at, created_at, updated_at, 'forums', id
			FROM {$old}
			WHERE target_type IN ('topic', 'reply')"
		);
		// phpcs:enable

		return is_int( $copied ) ? $copied : 0;
	}

	/**
	 * Copy reports an older Forums makes after core was updated (it writes its own table until Forums is updated too).
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'clanbite_forums_report_created', array( self::class, 'copy_new' ), 5 );
	}

	/**
	 * Copy what is new. Adds nothing once Forums writes to core's table itself: every report is then already here.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function copy_new(): void {
		self::run();
	}
}
