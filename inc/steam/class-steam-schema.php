<?php
/**
 * Database tables of the Steam extension.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Owned games and achievements, kept in their own tables because a member can have hundreds of rows. Created on install and upgraded by
 * a stored version, never by checking on a normal request.
 *
 * @since 1.15.0
 */
final class Schema {

	/**
	 * Current schema version.
	 */
	public const VERSION = '1';

	/**
	 * Option holding the installed schema version.
	 */
	private const OPTION = 'clanbite_steam_schema_version';

	/**
	 * Table of a member's games.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function games_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_steam_games';
	}

	/**
	 * Table of a member's unlocked achievements.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function achievements_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_steam_achievements';
	}

	/**
	 * Create or upgrade the tables when the stored version is behind.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::OPTION ) === self::VERSION ) {
			return;
		}
		self::create_tables();
	}

	/**
	 * Create the tables.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$games   = self::games_table();
		$ach     = self::achievements_table();

		dbDelta(
			"CREATE TABLE {$games} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				appid bigint(20) unsigned NOT NULL,
				name varchar(255) NOT NULL DEFAULT '',
				playtime_forever int(10) unsigned NOT NULL DEFAULT 0,
				playtime_2weeks int(10) unsigned NOT NULL DEFAULT 0,
				last_played bigint(20) unsigned NOT NULL DEFAULT 0,
				stats longtext NULL,
				updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY user_app (user_id,appid),
				KEY appid (appid)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$ach} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				appid bigint(20) unsigned NOT NULL,
				api_name varchar(190) NOT NULL,
				unlocked_at bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY user_app_ach (user_id,appid,api_name),
				KEY appid (appid)
			) {$charset};"
		);

		update_option( self::OPTION, self::VERSION, false );
	}

	/**
	 * Remove everything stored about one member.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function forget_user( int $user_id ): void {
		global $wpdb;
		if ( $user_id < 1 ) {
			return;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own tables; names come from the prefix.
		$wpdb->delete( self::games_table(), array( 'user_id' => $user_id ), array( '%d' ) );
		$wpdb->delete( self::achievements_table(), array( 'user_id' => $user_id ), array( '%d' ) );
		// phpcs:enable
	}

	/**
	 * Drop the tables (the extension was uninstalled).
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function drop_tables(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Our own tables; names come from the prefix.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( self::games_table() ) );
		$wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( self::achievements_table() ) );
		// phpcs:enable
		delete_option( self::OPTION );
	}
}
