<?php
/**
 * The invite tables.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Invites;

defined( 'ABSPATH' ) || exit;

/**
 * Two tables: the links, and who joined through which one (the record of who invited whom).
 *
 * @since 1.15.0
 */
final class Schema {

	/**
	 * Current schema version.
	 */
	public const VERSION = '1';

	private const OPTION = 'clanbite_invites_schema_version';

	/**
	 * The links table.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function links(): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_invite_links';
	}

	/**
	 * The joins table.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function joins(): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_invite_joins';
	}

	/**
	 * Create or upgrade the tables when the stored version is behind.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::OPTION ) !== self::VERSION ) {
			self::create_tables();
		}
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
		$links   = self::links();
		$joins   = self::joins();

		dbDelta(
			"CREATE TABLE {$links} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				code varchar(32) NOT NULL,
				target_type varchar(40) NOT NULL,
				object_id bigint(20) unsigned NOT NULL,
				creator_id bigint(20) unsigned NOT NULL,
				note varchar(120) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				expires_at datetime NULL,
				max_uses int(10) unsigned NULL,
				uses int(10) unsigned NOT NULL DEFAULT 0,
				revoked_at datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY code (code),
				KEY target (target_type,object_id),
				KEY creator (creator_id)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$joins} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				link_id bigint(20) unsigned NOT NULL,
				target_type varchar(40) NOT NULL,
				object_id bigint(20) unsigned NOT NULL,
				invitee_id bigint(20) unsigned NOT NULL,
				inviter_id bigint(20) unsigned NOT NULL,
				joined_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY invitee_target (target_type,object_id,invitee_id),
				KEY link (link_id),
				KEY inviter (inviter_id,target_type)
			) {$charset};"
		);
		update_option( self::OPTION, self::VERSION, false );
	}
}
