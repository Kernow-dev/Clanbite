<?php
/**
 * Teams and sites a team has blocked from challenging it or writing to it.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Teams;

defined( 'ABSPATH' ) || exit;

/**
 * A block stops a team, or a whole site, from challenging a team or sending it messages.
 *
 * - A **team block** is made by a manager of a team (`team_id` is that team) against one team on another site or this one (`peer_site`
 *   empty for this site, `peer_team_id` the team), or against every team of a site (`peer_team_id` 0).
 * - A **site block** (`team_id` 0) is made by a site administrator and applies to every team on this site.
 *
 * What a blocked sender sends is dropped without telling them: they get the same answer as anyone else, so a block never shows
 * them anything to work around.
 *
 * @since 1.13.1
 */
final class Challenge_Blocks {

	/**
	 * The blocks table.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_challenge_blocks';
	}

	/**
	 * Create the table.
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
			team_id bigint(20) unsigned NOT NULL DEFAULT 0,
			peer_site varchar(190) NOT NULL DEFAULT '',
			peer_team_id bigint(20) unsigned NOT NULL DEFAULT 0,
			peer_name varchar(190) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY block (team_id,peer_site,peer_team_id)
		) {$charset};"
		);
	}

	/**
	 * Normalise a site address for comparing.
	 *
	 * @param string $site Address, or empty for this site.
	 * @return string Scheme-less lower-case host and path with a trailing slash, or empty.
	 */
	public static function site_key( string $site ): string {
		$site = trim( $site );
		if ( '' === $site ) {
			return '';
		}
		$parts = wp_parse_url( $site );
		$host  = is_array( $parts ) ? strtolower( (string) ( $parts['host'] ?? '' ) ) : '';
		if ( '' === $host ) {
			return '';
		}
		$port = ! empty( $parts['port'] ) ? ':' . (int) $parts['port'] : '';

		return $host . $port . trailingslashit( (string) ( $parts['path'] ?? '' ) );
	}

	/**
	 * Whether a sender is blocked from a team of this site.
	 *
	 * @param int    $team_id      The team on this site that would receive it.
	 * @param string $peer_site    The sender's site, or empty for a team on this site.
	 * @param int    $peer_team_id The sender's team.
	 * @return bool
	 */
	public static function is_blocked( int $team_id, string $peer_site, int $peer_team_id ): bool {
		global $wpdb;

		$key = self::site_key( $peer_site );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		$hit     = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE team_id IN (0, %d) AND peer_site = %s AND peer_team_id IN (0, %d) LIMIT 1',
				self::table(),
				$team_id,
				$key,
				$peer_team_id
			)
		);
		$blocked = null !== $hit;

		/**
		 * Filters whether a sender is blocked from a team.
		 *
		 * @since 1.13.1
		 *
		 * @param bool   $blocked      Whether the sender is blocked.
		 * @param int    $team_id      The receiving team on this site.
		 * @param string $peer_site    The sender's site (empty for this site).
		 * @param int    $peer_team_id The sender's team.
		 */
		return (bool) apply_filters( 'clanbite_challenge_sender_blocked', $blocked, $team_id, $peer_site, $peer_team_id );
	}

	/**
	 * Add a block.
	 *
	 * @param int    $team_id      The blocking team, or 0 for the whole site.
	 * @param string $peer_site    Blocked site (empty for a team on this site).
	 * @param int    $peer_team_id Blocked team, or 0 for every team of that site.
	 * @param string $name         A name to show in the list.
	 * @param int    $user_id      Who blocked.
	 * @return bool
	 */
	public static function add( int $team_id, string $peer_site, int $peer_team_id, string $name, int $user_id ): bool {
		global $wpdb;

		$key = self::site_key( $peer_site );
		if ( '' === $key && $peer_team_id < 1 ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (team_id, peer_site, peer_team_id, peer_name, user_id, created_gmt) VALUES (%d, %s, %d, %s, %d, %s)',
				self::table(),
				$team_id,
				$key,
				$peer_team_id,
				mb_substr( $name, 0, 190 ),
				$user_id,
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		/**
		 * Fires after a team or site was blocked.
		 *
		 * @since 1.13.1
		 *
		 * @param int    $team_id      The blocking team (0 for the whole site).
		 * @param string $peer_site    Blocked site key (empty for this site).
		 * @param int    $peer_team_id Blocked team (0 for every team of the site).
		 * @param int    $user_id      Who blocked.
		 */
		do_action( 'clanbite_challenge_blocked', $team_id, $key, $peer_team_id, $user_id );

		return true;
	}

	/**
	 * Remove a block.
	 *
	 * @param int $id      Block ID.
	 * @param int $team_id The team that owns it (0 for a site block).
	 * @return bool
	 */
	public static function remove( int $id, int $team_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		return (bool) $wpdb->delete(
			self::table(),
			array(
				'id'      => $id,
				'team_id' => $team_id,
			),
			array( '%d', '%d' )
		);
	}

	/**
	 * The blocks a team (or the whole site) has made.
	 *
	 * @param int $team_id Team ID, or 0 for site blocks.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_team( int $team_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE team_id = %d ORDER BY id DESC LIMIT 200', self::table(), $team_id ), ARRAY_A );
	}

	/**
	 * Drop a deleted team's blocks.
	 *
	 * @param int $team_id Team ID.
	 * @return void
	 */
	public static function delete_for_team( int $team_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		$wpdb->delete( self::table(), array( 'team_id' => $team_id ), array( '%d' ) );
	}
}
