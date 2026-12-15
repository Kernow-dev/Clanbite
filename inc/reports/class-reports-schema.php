<?php
/**
 * The reports table.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * One table holds every report, whatever it is about (a forum post, a team, a player, a feed post). Created by a maintenance step and
 * brought up to date by its stored version, never by checking on a normal request.
 *
 * @since 1.15.0
 */
final class Schema {

	/**
	 * Current schema version.
	 */
	public const VERSION = '3';

	private const OPTION = 'clanbite_reports_schema_version';

	/**
	 * The table.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_reports';
	}

	/**
	 * Create or upgrade the table when the stored version is behind.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::OPTION ) !== self::VERSION ) {
			self::create_table();
		}
	}

	/**
	 * Create the table.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				target_type varchar(40) NOT NULL,
				target_id bigint(20) unsigned NOT NULL,
				context_id bigint(20) unsigned NOT NULL DEFAULT 0,
				parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				reporter_id bigint(20) unsigned NOT NULL,
				author_id bigint(20) unsigned NOT NULL DEFAULT 0,
				escalated tinyint(1) unsigned NOT NULL DEFAULT 0,
				reason longtext NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'pending',
				moderator_response longtext NULL,
				handled_by bigint(20) unsigned NOT NULL DEFAULT 0,
				handled_at datetime NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				legacy_source varchar(30) NULL DEFAULT NULL,
				legacy_id bigint(20) unsigned NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY reporter_target (reporter_id,target_type,target_id),
				UNIQUE KEY legacy (legacy_source,legacy_id),
				KEY target (target_type,target_id),
				KEY context (context_id),
				KEY status_created (status,created_at)
			) {$charset};"
		);
		update_option( self::OPTION, self::VERSION, false );
	}
}
