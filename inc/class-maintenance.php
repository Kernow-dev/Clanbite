<?php
/**
 * Maintenance class for handling database updates and other maintenance tasks.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;


/**
 * Runs one-shot maintenance steps keyed by {@see Main::MAINTENANCE_VERSION}.
 *
 * Add a step as `run_N()` and raise {@see Main::MAINTENANCE_VERSION} to N; each step runs once per site, in order, on the first request after the update (and on a fresh install, where it finds nothing to change). Steps must be safe to run twice.
 */
class Maintenance {

	/**
	 * Delete every post of a type in small batches, stopping when a time budget is used up.
	 *
	 * An uninstaller that loads every post at once runs out of memory or time on a large site. This takes a hundred at a time, so memory
	 * stays flat, and returns false when it ran out of time: the caller then calls {@see self::continue_uninstall_later()} and returns.
	 *
	 * @since 1.15.1
	 *
	 * @param string        $post_type Post type.
	 * @param callable|null $each      Called with each post ID after it was deleted (extra clean-up of its own data).
	 * @param int           $seconds   Time budget in seconds (default 15).
	 * @return bool True when no post of the type is left.
	 */
	public static function delete_posts_in_batches( string $post_type, ?callable $each = null, int $seconds = 15 ): bool {
		$deadline = microtime( true ) + max( 0, $seconds );
		$batch    = max( 1, min( 500, $batch ) );
		do {
			// Always the first hundred left: deleted posts are gone, so the next read starts where this stopped.
			$ids = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'any',
					'posts_per_page' => 100,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $post_id ) {
				wp_delete_post( (int) $post_id, true );
				if ( null !== $each ) {
					$each( (int) $post_id );
				}
			}
			if ( array() === $ids ) {
				return true;
			}
		} while ( microtime( true ) < $deadline );

		return false;
	}

	/**
	 * Ask for an extension's uninstaller to run again shortly, to finish what it could not in one request.
	 *
	 * @since 1.15.1
	 *
	 * @param string $slug Extension slug.
	 * @return void
	 */
	public static function continue_uninstall_later( string $slug ): void {
		if ( ! wp_next_scheduled( 'clanbite_continue_extension_uninstall', array( $slug ) ) ) {
			wp_schedule_single_event( time() + 30, 'clanbite_continue_extension_uninstall', array( $slug ) );
		}
	}

	/**
	 * Cron callback: run an extension's uninstaller again, unless the site owner has installed the extension again in the meantime.
	 *
	 * @since 1.15.1
	 *
	 * @param string $slug Extension slug.
	 * @return void
	 */
	public static function continue_uninstall( $slug ): void {
		$loader = \Kernowdev\Clanbite\Extensions\Loader::instance();
		$slug   = (string) $slug;
		if ( $loader->is_extension_installed( $slug ) ) {
			return;
		}
		$extension = $loader->get( $slug );
		if ( $extension instanceof \Kernowdev\Clanbite\Extensions\Skeleton ) {
			$extension->run_uninstaller();
		}
	}

	/**
	 * Run maintenance tasks for a specific version.
	 *
	 * @param int $version The maintenance version to run.
	 * @return void
	 */
	public static function run( int $version ): void {
		$method = 'run_' . $version;
		if ( method_exists( __CLASS__, $method ) ) {
			self::$method();
		}
	}

	/**
	 * Fix every match that has started or finished to the sport the site plays now (1.16.0), so choosing another sport later does not
	 * reinterpret them. Matches that already have a sport, or a game to take one from, are left alone, and so are those not yet played.
	 *
	 * The sport is taken now and kept for the whole sweep. The sweep itself ({@see self::pin_started_matches()}) works through the matches in
	 * batches against a time budget and carries on in the background if there are too many for one request. Safe to run again.
	 *
	 * @return void
	 */
	private static function run_13(): void {
		$settings = get_option( 'clanbite_matches_settings', array() );
		$slug     = is_array( $settings ) && isset( $settings['sport'] ) ? sanitize_key( (string) $settings['sport'] ) : '';
		update_option(
			self::PIN_SWEEP_OPTION,
			array(
				'slug'   => '' !== $slug ? $slug : 'esports',
				'cursor' => 0,
			),
			false
		);
		if ( ! self::pin_started_matches() ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'clanbite_pin_started_matches' );
		}
	}

	/**
	 * Option that remembers where the sweep that pins started matches to a sport has got to.
	 */
	public const PIN_SWEEP_OPTION = 'clanbite_pin_matches_sweep';

	/**
	 * Pin started and finished matches to a sport, a batch at a time, from where the last call stopped.
	 *
	 * Reads the matches' status rows by a forward cursor on their ID (so the work does not grow as the sweep nears its end), checks each
	 * batch of 500 against the post-ID index for a sport or a game of its own, and writes the missing pins in one statement. Stops when the
	 * time budget is spent; call it again to continue. A match is never pinned twice and one that has a sport or a game is skipped.
	 *
	 * @since 1.16.0
	 *
	 * @param int $seconds Time budget in seconds (0 does one batch).
	 * @param int $batch   Matches looked at per round, 1 to 500.
	 * @return bool True when every match has been looked at (or there is nothing to do), false when more remain.
	 */
	public static function pin_started_matches( int $seconds = 10, int $batch = 500 ): bool {
		global $wpdb;

		$state = get_option( self::PIN_SWEEP_OPTION );
		if ( ! is_array( $state ) || empty( $state['slug'] ) ) {
			return true;
		}
		$deadline = microtime( true ) + max( 0, $seconds );
		$batch    = max( 1, min( 500, $batch ) );
		$cursor   = (int) ( $state['cursor'] ?? 0 );
		$slug     = sanitize_key( (string) $state['slug'] );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A one-off sweep of core tables: no API exists for it, nothing is worth caching, and the only fragments built are placeholder lists.
		do {
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT meta_id, post_id FROM %i WHERE meta_key = 'clanbite_match_status' AND meta_value IN ( 'live', 'finished' ) AND meta_id > %d ORDER BY meta_id ASC LIMIT %d",
					$wpdb->postmeta,
					$cursor,
					$batch
				)
			);
			if ( array() === $rows ) {
				delete_option( self::PIN_SWEEP_OPTION );
				wp_cache_flush_group( 'post_meta' );

				return true;
			}
			$cursor = (int) end( $rows )->meta_id;
			$ids    = array_values( array_unique( array_map( 'intval', array_column( $rows, 'post_id' ) ) ) );
			$in     = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$owned  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM %i WHERE post_id IN ( {$in} ) AND meta_key IN ( 'clanbite_match_sport', 'clanbite_match_game' )", $wpdb->postmeta, ...$ids ) ) );
			$are    = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE ID IN ( {$in} ) AND post_type = 'clanbite_match'", $wpdb->posts, ...$ids ) ) );
			$todo   = array_values( array_diff( $are, $owned ) );
			if ( array() !== $todo ) {
				$values = implode( ',', array_fill( 0, count( $todo ), '( %d, \'clanbite_match_sport\', %s )' ) );
				$args   = array();
				foreach ( $todo as $post_id ) {
					$args[] = $post_id;
					$args[] = $slug;
				}
				$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( post_id, meta_key, meta_value ) VALUES {$values}", $wpdb->postmeta, ...$args ) );
			}
			update_option(
				self::PIN_SWEEP_OPTION,
				array(
					'slug'   => $slug,
					'cursor' => $cursor,
				),
				false
			);
		} while ( microtime( true ) < $deadline );
		// phpcs:enable

		return false;
	}

	/**
	 * Carry on pinning started matches when one request was not enough (called by a scheduled event).
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public static function continue_pinning(): void {
		if ( ! self::pin_started_matches() ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'clanbite_pin_started_matches' );
		}
	}

	/**
	 * The table that lets "who is online" be read by index (1.15.1). Safe to run again.
	 *
	 * @return void
	 */
	private static function run_12(): void {
		\Kernowdev\Clanbite\Presence::create_table();
	}

	/**
	 * The table that remembers which reward events were already paid (1.15.0). Safe to run again.
	 *
	 * @return void
	 */
	private static function run_11(): void {
		\Kernowdev\Clanbite\Rewards::create_table();
	}

	/**
	 * The invite tables (1.15.0). Safe to run again.
	 *
	 * @return void
	 */
	private static function run_10(): void {
		\Kernowdev\Clanbite\Invites\Schema::create_tables();
	}

	/**
	 * The reports table, and the reports Forums collected before reports lived in core (1.15.0). Safe to run again.
	 *
	 * @return void
	 */
	private static function run_9(): void {
		\Kernowdev\Clanbite\Reports\Schema::create_table();
		\Kernowdev\Clanbite\Reports\Migration::run( true );
	}

	/**
	 * The tables of challenge conversations and the blocks teams make (1.13.1).
	 *
	 * @return void
	 */
	private static function run_8(): void {
		\Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::create_tables();
		update_option( \Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::DB_OPTION, \Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::DB_VERSION, true );
	}

	/**
	 * The table match events are kept in, for the live scorer, the timeline and reporting servers.
	 *
	 * @return void
	 */
	private static function run_7(): void {
		\Kernowdev\Clanbite\Extensions\Matches\Match_Events::create_table();
	}

	/**
	 * The history table of match results, and the Match referee role, for confirming results with both teams (1.13.0).
	 *
	 * @return void
	 */
	private static function run_6(): void {
		\Kernowdev\Clanbite\Extensions\Matches\Result_Log::create_table();
		\Kernowdev\Clanbite\Extensions\Matches\Result_Disputes::add_role();
	}

	/**
	 * Clanbite's avatar image sizes were never registered, so saving the settings replaced the chosen sizes with
	 * WordPress's 150 pixel thumbnail and every avatar was served that small. The settings go back to Clanbite's sizes, and
	 * the missing sizes of existing avatars are made in the background.
	 *
	 * @return void
	 */
	private static function run_5(): void {
		$areas = array(
			'clanbite_players_settings' => array( 'player_avatar_image_size_', 'clanbite-avatar-' ),
			'clanbite_teams_settings'   => array( 'team_avatar_image_size_', 'clanbite-team-avatar-' ),
		);
		foreach ( $areas as $option => $names ) {
			$settings = get_option( $option, null );
			if ( ! is_array( $settings ) ) {
				continue;
			}
			foreach ( array( 'large', 'medium', 'small' ) as $preset ) {
				if ( 'thumbnail' === ( $settings[ $names[0] . $preset ] ?? '' ) ) {
					$settings[ $names[0] . $preset ] = $names[1] . $preset;
				}
			}
			update_option( $option, $settings );
		}
		if ( ! wp_next_scheduled( 'clanbite_rebuild_avatar_sizes' ) ) {
			wp_schedule_single_event( time() + 10, 'clanbite_rebuild_avatar_sizes' );
		}
	}

	/**
	 * Initial public release: flush rewrite rules so virtual routes and CPT rules resolve.
	 *
	 * @return void
	 */
	private static function run_1(): void {
		flush_rewrite_rules( false );
	}

	/**
	 * The rebrand: everything stored under an old name moves to its Clanbite name.
	 *
	 * First the post types (`cp_team` to `clanbite_team`, and so on), then every remaining `cp_` name: extension slugs, meta keys,
	 * options, saved template slugs and the add-ons' tables. See `inc/clanbite-cpt-identifier-migration.php` and
	 * `inc/clanbite-legacy-prefix-migration.php`; each keeps its own marker so it never repeats.
	 *
	 * @return void
	 */
	private static function run_2(): void {
		// Only this step needs them, so they are not parsed on every request.
		require_once dirname( __DIR__ ) . '/inc/clanbite-cpt-identifier-migration.php';
		require_once dirname( __DIR__ ) . '/inc/clanbite-legacy-prefix-migration.php';

		clanbite_maybe_migrate_cpt_identifiers();
		clanbite_maybe_migrate_legacy_prefix();
	}

	/**
	 * Add-on installing and updating moved to the Add-on Manager: forget cached plugin update data, which may still hold
	 * download addresses that only Clanbite's old updater could use. The stored licence activation is kept for the manager.
	 *
	 * @return void
	 */
	private static function run_3(): void {
		delete_site_transient( 'update_plugins' );
	}

	/**
	 * WordPress 7.2 took `/random/` for its random-post addresses, so it can no longer start player, team or group addresses.
	 * 1.9.0 allowed it: a site that chose it moves back to the default word (or, if another area has taken that, the default
	 * with `-2`). Old links are redirected. The group setting belongs to Social Kit, which follows the same address rules.
	 *
	 * @return void
	 */
	private static function run_4(): void {
		// Area => settings option, key in it. Each area's default word is its own name.
		$areas = array(
			'players' => array( 'clanbite_players_settings', 'player_url_slug' ),
			'teams'   => array( 'clanbite_teams_settings', 'team_url_slug' ),
			'groups'  => array( 'clanbite_social_kit_settings', 'group_url_slug' ),
		);
		// Read from the stored settings: extensions have not started yet when maintenance runs.
		$in_use = static function ( string $area ) use ( $areas ): string {
			$settings = get_option( $areas[ $area ][0], array() );
			$slug     = is_array( $settings ) ? (string) ( $settings[ $areas[ $area ][1] ] ?? '' ) : '';

			return '' === $slug ? $area : $slug;
		};

		foreach ( $areas as $area => list( $option, $key ) ) {
			if ( 'random' !== $in_use( $area ) ) {
				continue;
			}
			$others = array_map( $in_use, array_values( array_diff( array_keys( $areas ), array( $area ) ) ) );
			$slug   = in_array( $area, $others, true ) ? $area . '-2' : $area;

			$settings         = (array) get_option( $option, array() );
			$settings[ $key ] = $slug === $area ? '' : $slug;
			update_option( $option, $settings );
			\clanbite_url_slug_changed( $area, 'random', $slug );
		}
	}
}
