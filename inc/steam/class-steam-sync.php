<?php
/**
 * Keeping each linked member's Steam data up to date.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Never runs while a page is being built. A small tick, itself a single scheduled event that schedules the next, picks members whose data
 * is due and queues one background job per member. Members who are on the site right now get a light refresh (who is playing what)
 * every few minutes; everyone else is refreshed every few hours. Every call counts against the daily budget in {@see Api}.
 *
 * @since 1.15.0
 */
final class Sync {

	public const TICK_HOOK = 'clanbite_steam_tick';
	public const USER_HOOK = 'clanbite_steam_sync_user';

	/**
	 * Seconds between the "who is playing now" refreshes of members who are on the site.
	 */
	private const PRESENCE_SECONDS = 300;

	/**
	 * Most members queued per tick, so a big site spreads its calls out.
	 */
	private const PER_TICK = 25;

	/**
	 * Wait after a failure, by number of failures in a row.
	 *
	 * @var array<int, int>
	 */
	private const BACKOFF = array( 300, 900, 3600, 14400, 86400 );

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::TICK_HOOK, array( self::class, 'tick' ) );
		add_action( self::USER_HOOK, array( self::class, 'sync_user' ), 10, 2 );
		add_action( 'init', array( self::class, 'ensure_ticking' ), 20 );
		add_action( 'clanbite_steam_linked', array( self::class, 'queue_first_sync' ) );
	}

	/**
	 * Make sure a tick is waiting while Steam is connected.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function ensure_ticking(): void {
		if ( \clanbite_steam_connected() && ! wp_next_scheduled( self::TICK_HOOK ) ) {
			wp_schedule_single_event( time() + 120, self::TICK_HOOK );
		}
	}

	/**
	 * A newly linked member's data is fetched in the background straight away.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id Member.
	 * @return void
	 */
	public static function queue_first_sync( $user_id ): void {
		self::queue( (int) $user_id, 5, true );
	}

	/**
	 * Queue one member's job (once; a job already waiting is enough).
	 *
	 * @since 1.15.0
	 *
	 * @param int  $user_id Member.
	 * @param int  $delay   Seconds from now.
	 * @param bool $full    Whether to refresh games and achievements too, not only who is playing what.
	 * @return void
	 */
	public static function queue( int $user_id, int $delay = 0, bool $full = true ): void {
		if ( $user_id < 1 || ! \clanbite_steam_connected() || wp_next_scheduled( self::USER_HOOK, array( $user_id, $full ) ) ) {
			return;
		}
		wp_schedule_single_event( time() + max( 0, $delay ), self::USER_HOOK, array( $user_id, $full ) );
	}

	/**
	 * Queue the members whose data is due, then schedule the next tick.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function tick(): void {
		if ( ! \clanbite_steam_connected() ) {
			return;
		}
		wp_schedule_single_event( time() + 300, self::TICK_HOOK );
		if ( ! Api::available() ) {
			return;
		}

		$hours = max( 1, (int) \clanbite_steam_setting( 'sync_hours', 6 ) );
		$now   = time();
		$full  = get_users(
			array(
				'fields'     => 'ID',
				'number'     => self::PER_TICK,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Linked members that are due, a small set per tick.
					'relation' => 'AND',
					array(
						'key'     => 'clanbite_steam_id',
						'compare' => 'EXISTS',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => 'clanbite_steam_synced_at',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => 'clanbite_steam_synced_at',
							'value'   => $now - $hours * HOUR_IN_SECONDS,
							'compare' => '<',
							'type'    => 'NUMERIC',
						),
					),
				),
			)
		);
		$delay = 0;
		foreach ( array_map( 'intval', $full ) as $user_id ) {
			if ( self::backing_off( $user_id ) ) {
				continue;
			}
			self::queue( $user_id, $delay, true );
			$delay += 10;
		}

		// Members who are on the site now: who is playing what, a few minutes old at most.
		if ( defined( 'CLANBITE_LAST_ACTIVE_META' ) ) {
			$online = get_users(
				array(
					'fields'     => 'ID',
					'number'     => self::PER_TICK,
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Linked members active in the last quarter hour.
						'relation' => 'AND',
						array(
							'key'     => 'clanbite_steam_id',
							'compare' => 'EXISTS',
						),
						array(
							'key'     => CLANBITE_LAST_ACTIVE_META,
							'value'   => $now - 15 * MINUTE_IN_SECONDS,
							'compare' => '>=',
							'type'    => 'NUMERIC',
						),
					),
				)
			);
			$ids    = array_filter(
				array_map( 'intval', $online ),
				static fn( int $id ): bool => ! self::backing_off( $id ) && $now - (int) get_user_meta( $id, 'clanbite_steam_presence_at', true ) >= self::PRESENCE_SECONDS
			);
			self::refresh_presence( array_values( $ids ) );
		}
	}

	/**
	 * Refresh who is playing what for several members with one call.
	 *
	 * @since 1.15.0
	 *
	 * @param array<int, int> $user_ids Members.
	 * @return void
	 */
	public static function refresh_presence( array $user_ids ): void {
		$map = array();
		foreach ( $user_ids as $user_id ) {
			$steam_id = \clanbite_steam_get_steam_id( (int) $user_id );
			if ( '' !== $steam_id ) {
				$map[ $steam_id ] = (int) $user_id;
			}
		}
		if ( array() === $map || ! Api::available() ) {
			return;
		}
		$rows = Api::player_summaries( array_keys( $map ) );
		if ( null === $rows ) {
			return;
		}
		foreach ( $map as $steam_id => $user_id ) {
			if ( isset( $rows[ $steam_id ] ) ) {
				self::store_summary( $user_id, $rows[ $steam_id ] );
				update_user_meta( $user_id, 'clanbite_steam_presence_at', time() );
			}
		}
	}

	/**
	 * Refresh one member in the background.
	 *
	 * @since 1.15.0
	 *
	 * @param int  $user_id Member.
	 * @param bool $full    Games and achievements too.
	 * @return void
	 */
	public static function sync_user( $user_id, $full = true ): void {
		$user_id  = (int) $user_id;
		$steam_id = \clanbite_steam_get_steam_id( $user_id );
		if ( '' === $steam_id || ! Api::available() ) {
			return;
		}
		$lock = 'cb_steam_' . $user_id;
		if ( ! \clanbite_lock_acquire( $lock, 0 ) ) {
			return;
		}
		try {
			$summary = Api::player_summary( $steam_id );
			if ( null === $summary ) {
				self::failed( $user_id );
				return;
			}
			$profile = self::store_summary( $user_id, $summary );
			$level   = Api::level( $steam_id );
			$bans    = Api::bans( $steam_id );
			if ( null !== $level ) {
				$profile['level'] = $level;
			}
			if ( is_array( $bans ) ) {
				$profile['vac_banned']       = ! empty( $bans['VACBanned'] );
				$profile['game_bans']        = (int) ( $bans['NumberOfGameBans'] ?? 0 );
				$profile['community_banned'] = ! empty( $bans['CommunityBanned'] );
				$profile['days_since_ban']   = (int) ( $bans['DaysSinceLastBan'] ?? 0 );
				$had_ban                     = (bool) get_user_meta( $user_id, 'clanbite_steam_ban_seen', true );
				if ( ( $profile['vac_banned'] || $profile['game_bans'] > 0 ) && ! $had_ban ) {
					update_user_meta( $user_id, 'clanbite_steam_ban_seen', 1 );

					/**
					 * Fires the first time a member's Steam account is seen with a VAC or game ban. Staff only: never show it publicly.
					 *
					 * @since 1.15.0
					 *
					 * @param int                  $user_id Member.
					 * @param array<string, mixed> $bans    Steam's ban record.
					 */
					do_action( 'clanbite_steam_ban_detected', $user_id, $bans );
				}
			}
			if ( $full ) {
				$profile['games_state'] = self::sync_games( $user_id, $steam_id, (int) ( $summary['communityvisibilitystate'] ?? 1 ) );
				self::sync_friends( $user_id, $steam_id );
			}
			$profile['synced_at'] = time();
			update_user_meta( $user_id, 'clanbite_steam_profile', $profile );
			update_user_meta( $user_id, 'clanbite_steam_synced_at', time() );
			delete_user_meta( $user_id, 'clanbite_steam_failures' );

			/**
			 * Fires after a member's Steam data was refreshed.
			 *
			 * @since 1.15.0
			 *
			 * @param int                  $user_id Member.
			 * @param array<string, mixed> $profile What is stored about the member's Steam profile.
			 * @param bool                 $full    Whether games and achievements were refreshed.
			 */
			do_action( 'clanbite_steam_synced', $user_id, $profile, $full );
		} finally {
			\clanbite_lock_release( $lock );
		}
	}

	/**
	 * Store the profile fields from a Steam summary and return them.
	 *
	 * @param int                  $user_id Member.
	 * @param array<string, mixed> $row     Steam's summary.
	 * @return array<string, mixed>
	 */
	private static function store_summary( int $user_id, array $row ): array {
		$current = get_user_meta( $user_id, 'clanbite_steam_profile', true );
		$profile = is_array( $current ) ? $current : array();
		$profile = array_merge(
			$profile,
			array(
				'persona'    => sanitize_text_field( (string) ( $row['personaname'] ?? '' ) ),
				'url'        => esc_url_raw( (string) ( $row['profileurl'] ?? '' ) ),
				'visibility' => 3 === (int) ( $row['communityvisibilitystate'] ?? 1 ) ? 'public' : 'private',
				'online'     => (int) ( $row['personastate'] ?? 0 ) > 0,
				'playing_id' => isset( $row['gameid'] ) ? (int) $row['gameid'] : 0,
				'playing'    => isset( $row['gameextrainfo'] ) ? sanitize_text_field( (string) $row['gameextrainfo'] ) : '',
			)
		);
		update_user_meta( $user_id, 'clanbite_steam_profile', $profile );

		return $profile;
	}

	/**
	 * Replace a member's stored games (and their achievements for the games they play most).
	 *
	 * @param int    $user_id    Member.
	 * @param string $steam_id   Steam ID.
	 * @param int    $visibility Steam's community visibility state (3 is public).
	 * @return string `ok`, `empty`, `private` (their game details are hidden) or `error`.
	 */
	private static function sync_games( int $user_id, string $steam_id, int $visibility ): string {
		global $wpdb;
		$games = Api::owned_games( $steam_id );
		if ( null === $games ) {
			return 'error';
		}
		if ( array() === $games ) {
			// Steam answers with no games both for a hidden library and for an empty one: either way there is nothing to show.
			return 3 === $visibility ? 'empty' : 'private';
		}
		$now   = time();
		$table = esc_sql( Schema::games_table() );
		$seen  = array();
		foreach ( $games as $game ) {
			$appid  = (int) $game['appid'];
			$seen[] = $appid;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Our own table (name from the prefix); one upsert per game.
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (user_id, appid, name, playtime_forever, playtime_2weeks, last_played, updated_at) VALUES (%d, %d, %s, %d, %d, %d, %d)
					ON DUPLICATE KEY UPDATE name = VALUES(name), playtime_forever = VALUES(playtime_forever), playtime_2weeks = VALUES(playtime_2weeks), last_played = VALUES(last_played), updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from the prefix.
					$user_id,
					$appid,
					substr( sanitize_text_field( (string) ( $game['name'] ?? '' ) ), 0, 255 ),
					(int) ( $game['playtime_forever'] ?? 0 ),
					(int) ( $game['playtime_2weeks'] ?? 0 ),
					(int) ( $game['rtime_last_played'] ?? 0 ),
					$now
				)
			);
			// phpcs:enable
		}
		// Games the member no longer owns.
		if ( $seen ) {
			$in = implode( ',', array_map( 'intval', $seen ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE user_id = %d AND appid NOT IN ({$in})", $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Integers only, our own table.
		}

		self::sync_achievements( $user_id, $steam_id, $games );
		self::playtime_milestones( $user_id, $games );

		return 'ok';
	}

	/**
	 * Achievements for the games the member plays most (the number is a setting).
	 *
	 * @param int                              $user_id  Member.
	 * @param string                           $steam_id Steam ID.
	 * @param array<int, array<string, mixed>> $games    Their games.
	 * @return void
	 */
	private static function sync_achievements( int $user_id, string $steam_id, array $games ): void {
		global $wpdb;
		$cap = max( 0, min( 100, (int) \clanbite_steam_setting( 'games_cap', 20 ) ) );
		usort(
			$games,
			static fn( array $a, array $b ): int => array( (int) ( $b['playtime_2weeks'] ?? 0 ), (int) ( $b['playtime_forever'] ?? 0 ) ) <=> array( (int) ( $a['playtime_2weeks'] ?? 0 ), (int) ( $a['playtime_forever'] ?? 0 ) )
		);
		$table     = esc_sql( Schema::achievements_table() );
		$stats_cap = max( 0, min( 20, (int) \clanbite_steam_setting( 'stats_cap', 3 ) ) );
		foreach ( array_slice( $games, 0, $cap ) as $index => $game ) {
			if ( ! Api::available() ) {
				return;
			}
			$appid = (int) $game['appid'];
			$rows  = Api::achievements( $steam_id, $appid );
			if ( null === $rows ) {
				continue;
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Our own table.
			$known = array_flip( (array) $wpdb->get_col( $wpdb->prepare( "SELECT api_name FROM {$table} WHERE user_id = %d AND appid = %d", $user_id, $appid ) ) );
			foreach ( $rows as $row ) {
				$name = substr( sanitize_text_field( (string) $row['apiname'] ), 0, 190 );
				if ( isset( $known[ $name ] ) ) {
					continue;
				}
				$wpdb->insert(
					$table,
					array(
						'user_id'     => $user_id,
						'appid'       => $appid,
						'api_name'    => $name,
						'unlocked_at' => (int) ( $row['unlocktime'] ?? 0 ),
					),
					array( '%d', '%d', '%s', '%d' )
				);
				if ( array() !== $known ) {
					/**
					 * Fires when a member unlocks an achievement that was not there at the previous sync (not for the first sync).
					 *
					 * @since 1.15.0
					 *
					 * @param int    $user_id Member.
					 * @param int    $appid   Steam app ID.
					 * @param string $name    Steam's name for the achievement.
					 */
					do_action( 'clanbite_steam_achievement_unlocked', $user_id, $appid, $name );
				}
			}
			// phpcs:enable
			$schema = Api::schema( $appid, true );
			if ( $index < $stats_cap && null !== $schema && Api::available() ) {
				self::sync_game_stats( $user_id, $steam_id, $appid, $schema );
			}
		}
	}

	/**
	 * Keep a handful of a member's own numbers for one game (kills, wins and so on), under the names the game gives them.
	 *
	 * @param int                                                                           $user_id  Member.
	 * @param string                                                                        $steam_id Steam ID.
	 * @param int                                                                           $appid    Steam app ID.
	 * @param array{names: array<string, string>, stats: array<string, string>, total: int} $schema   The game's names.
	 * @return void
	 */
	private static function sync_game_stats( int $user_id, string $steam_id, int $appid, array $schema ): void {
		global $wpdb;
		$values = Api::user_stats( $steam_id, $appid );
		if ( null === $values || array() === $schema['stats'] ) {
			return;
		}
		$rows = array();
		foreach ( $schema['stats'] as $name => $label ) {
			if ( isset( $values[ $name ] ) && $values[ $name ] > 0 ) {
				$rows[] = array(
					'name'  => $label,
					'value' => $values[ $name ],
				);
			}
		}
		usort( $rows, static fn( array $a, array $b ): int => $b['value'] <=> $a['value'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$wpdb->update(
			Schema::games_table(),
			array( 'stats' => wp_json_encode( array_slice( $rows, 0, 6 ) ) ),
			array(
				'user_id' => $user_id,
				'appid'   => $appid,
			),
			array( '%s' ),
			array( '%d', '%d' )
		);
	}

	/**
	 * Work out which of a member's Steam friends are members here. Only the members are kept, never the friend list itself.
	 *
	 * @param int    $user_id  Member.
	 * @param string $steam_id Steam ID.
	 * @return void
	 */
	private static function sync_friends( int $user_id, string $steam_id ): void {
		$friends = Api::friends( $steam_id );
		if ( null === $friends ) {
			delete_user_meta( $user_id, 'clanbite_steam_friend_users' );
			return;
		}
		$ids = array();
		foreach ( array_chunk( $friends, 500 ) as $chunk ) {
			$found = get_users(
				array(
					'fields'     => 'ID',
					'number'     => 500,
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Linked members among one member's friends.
						array(
							'key'     => 'clanbite_steam_id',
							'value'   => $chunk,
							'compare' => 'IN',
						),
					),
				)
			);
			$ids   = array_merge( $ids, array_map( 'intval', $found ) );
		}
		update_user_meta( $user_id, 'clanbite_steam_friend_users', array_values( array_diff( array_unique( $ids ), array( $user_id ) ) ) );
	}

	/**
	 * Tell other extensions when a member's total playtime crosses a round number of hours.
	 *
	 * @param int                              $user_id Member.
	 * @param array<int, array<string, mixed>> $games   Their games.
	 * @return void
	 */
	private static function playtime_milestones( int $user_id, array $games ): void {
		$hours = (int) floor( array_sum( array_map( static fn( array $g ): int => (int) ( $g['playtime_forever'] ?? 0 ), $games ) ) / 60 );
		$last  = (int) get_user_meta( $user_id, 'clanbite_steam_hours_milestone', true );
		foreach ( array( 10, 50, 100, 250, 500, 1000, 2500, 5000, 10000 ) as $step ) {
			if ( $hours >= $step && $last < $step ) {
				update_user_meta( $user_id, 'clanbite_steam_hours_milestone', $step );
				if ( $last > 0 || 0 === (int) get_user_meta( $user_id, 'clanbite_steam_synced_at', true ) ) {
					// A first sync records where the member is without announcing every old milestone.
					continue;
				}

				/**
				 * Fires when a member's total Steam playtime passes 10, 50, 100, 250, 500, 1,000, 2,500, 5,000 or 10,000 hours.
				 *
				 * @since 1.15.0
				 *
				 * @param int $user_id Member.
				 * @param int $step    The milestone, in hours.
				 * @param int $hours   Total hours now.
				 */
				do_action( 'clanbite_steam_playtime_milestone', $user_id, $step, $hours );
			}
		}
	}

	/**
	 * Note a failure and wait longer each time.
	 *
	 * @param int $user_id Member.
	 * @return void
	 */
	private static function failed( int $user_id ): void {
		$n = (int) get_user_meta( $user_id, 'clanbite_steam_failures', true ) + 1;
		update_user_meta( $user_id, 'clanbite_steam_failures', $n );
		update_user_meta( $user_id, 'clanbite_steam_next_try', time() + self::BACKOFF[ min( $n, count( self::BACKOFF ) ) - 1 ] );
	}

	/**
	 * Whether a member is waiting out a failure.
	 *
	 * @param int $user_id Member.
	 * @return bool
	 */
	private static function backing_off( int $user_id ): bool {
		return (int) get_user_meta( $user_id, 'clanbite_steam_next_try', true ) > time();
	}
}
