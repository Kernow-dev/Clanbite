<?php
/**
 * Who was active recently, kept in a table that can be read by index.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

/**
 * Answers "who has been here in the last N minutes" without scanning every player.
 *
 * The player's own `clanbite_last_active` meta stays the record other code reads for one person. This table holds the same moment in
 * a form MySQL can search by index (user meta values cannot be indexed), so the list of people online costs a read of those people,
 * not of every account. The table is written whenever the meta is (at most every five minutes per player) and old rows are removed
 * in small batches. A window that starts before the table existed is answered by the old meta query ({@see self::recent_ids()} returns
 * null), so results are exact from the first minute after an upgrade.
 *
 * Extension authors do not call this class: use {@see clanbite_players_get_online_ids()}.
 *
 * @since 1.15.1
 */
final class Presence {

	/**
	 * Option holding the time the table was created (and is complete from).
	 */
	private const READY_OPTION = 'clanbite_presence_ready_since';

	/**
	 * Rows older than this many seconds are removed (a little over the longest window, 24 hours).
	 */
	private const KEEP_SECONDS = 2 * DAY_IN_SECONDS;

	/**
	 * Table name.
	 *
	 * @since 1.15.1
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_presence';
	}

	/**
	 * Create the table and remember when it started to be filled. Safe to run again (the start time is kept).
	 *
	 * @since 1.15.1
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
				user_id bigint(20) unsigned NOT NULL,
				seen int(10) unsigned NOT NULL,
				PRIMARY KEY  (user_id),
				KEY seen (seen)
			) {$wpdb->get_charset_collate()};"
		);
		if ( ! get_option( self::READY_OPTION ) ) {
			update_option( self::READY_OPTION, time(), false );
		}
	}

	/**
	 * Record that a player was here.
	 *
	 * @since 1.15.1
	 *
	 * @param int $user_id Player.
	 * @param int $when    Unix time.
	 * @return void
	 */
	public static function touch( int $user_id, int $when ): void {
		global $wpdb;
		if ( $user_id < 1 || ! get_option( self::READY_OPTION ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, written on purpose.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (user_id, seen) VALUES (%d, %d) ON DUPLICATE KEY UPDATE seen = %d', self::table(), $user_id, $when, $when ) );
		self::purge_sometimes();
	}

	/**
	 * Forget a player (signed out).
	 *
	 * @since 1.15.1
	 *
	 * @param int $user_id Player.
	 * @return void
	 */
	public static function forget( int $user_id ): void {
		global $wpdb;
		if ( $user_id < 1 || ! get_option( self::READY_OPTION ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->delete( self::table(), array( 'user_id' => $user_id ), array( '%d' ) );
	}

	/**
	 * Players seen since a moment, most recent first, straight from the index.
	 *
	 * @since 1.15.1
	 *
	 * @param int        $since Unix time.
	 * @param int        $limit Most rows (1 to 5000).
	 * @param int[]|null $among Only these players; null for everyone.
	 * @return int[]|null User IDs, or null when the table cannot answer this window (use the meta query).
	 */
	public static function recent_ids( int $since, int $limit, ?array $among = null ): ?array {
		global $wpdb;
		$ready = (int) get_option( self::READY_OPTION, 0 );
		if ( $ready < 1 || $since < $ready ) {
			return null;
		}
		$limit  = max( 1, min( 5000, $limit ) );
		$in     = '';
		$params = array( self::table(), $since );
		if ( null !== $among ) {
			$among = array_values( array_filter( array_map( 'absint', $among ) ) );
			if ( array() === $among ) {
				return array();
			}
			$in     = ' AND user_id IN (' . implode( ',', array_fill( 0, count( $among ), '%d' ) ) . ')';
			$params = array_merge( $params, $among );
		}
		$params[] = $limit;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; `$in` holds only generated %d placeholders, one per player.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM %i WHERE seen >= %d{$in} ORDER BY seen DESC LIMIT %d", $params ) );

		return is_array( $ids ) ? array_map( 'intval', $ids ) : null;
	}

	/**
	 * Remove old rows, a small batch at most once an hour (no cron needed, and never a long delete).
	 *
	 * @return void
	 */
	private static function purge_sometimes(): void {
		global $wpdb;
		if ( false !== get_transient( 'clanbite_presence_purged' ) ) {
			return;
		}
		set_transient( 'clanbite_presence_purged', 1, HOUR_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; a bounded batch.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE seen < %d LIMIT 2000', self::table(), time() - self::KEEP_SECONDS ) );
	}
}
