<?php
/**
 * The feed of what happens during a match: the live score and the timeline are drawn from it.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches;
use WP_Error;

/**
 * Stores match events from people (the live scorer), reporting servers (the webhook) and code, and works out the score.
 *
 * Every event is normalised here ({@see Match_Events::normalize()}): only known fields are kept, numbers are bounded, and a team
 * or player must be one that is in the match. No source can bypass this.
 *
 * Each event has an authority, which decides what it may change:
 * - `official`: a referee, an administrator on neither team, or a trusted server. Public; updates the match and can finish it.
 * - `shared`: a team admin using the scorer, when the site allows it. Public and marked unofficial; changes nothing.
 * - `private`: an untrusted or team-owned server. Seen by referees (and the owning team); changes nothing.
 *
 * @since 1.13.0
 */
final class Match_Events {

	public const AUTHORITY_OFFICIAL = 'official';
	public const AUTHORITY_SHARED   = 'shared';
	public const AUTHORITY_PRIVATE  = 'private';

	private const MAX_PER_MATCH = 2000;
	private const MAX_SCORE     = 100000;

	/**
	 * Table name with the site's prefix.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_match_events';
	}

	/**
	 * Create or update the table. Runs once per site from {@see \Kernowdev\Clanbite\Maintenance} and the Matches installer.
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
			match_id bigint(20) unsigned NOT NULL,
			type varchar(32) NOT NULL,
			side varchar(4) NOT NULL DEFAULT '',
			team_id bigint(20) unsigned NOT NULL DEFAULT 0,
			player_id bigint(20) unsigned NOT NULL DEFAULT 0,
			actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_id bigint(20) unsigned NOT NULL DEFAULT 0,
			external_id varchar(90) DEFAULT NULL,
			authority varchar(8) NOT NULL,
			points int(11) NOT NULL DEFAULT 0,
			home_score int(11) NOT NULL DEFAULT 0,
			away_score int(11) NOT NULL DEFAULT 0,
			period smallint(5) unsigned NOT NULL DEFAULT 0,
			clock int(10) unsigned NOT NULL DEFAULT 0,
			label varchar(120) NOT NULL DEFAULT '',
			voided tinyint(1) NOT NULL DEFAULT 0,
			voided_by bigint(20) unsigned NOT NULL DEFAULT 0,
			voided_gmt datetime DEFAULT NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_event (source_id,external_id),
			KEY match_id (match_id),
			KEY player_id (player_id)
		) {$charset};"
		);
	}

	/**
	 * The kinds of event.
	 *
	 * `kind` says what an event does: `score` adds points to a side, `set` gives the whole score, `start`, `pause`, `resume` and
	 * `end` move the match along, and `info` only appears on the timeline. `side` says whether a team must be named.
	 *
	 * @return array<string, array{label: string, kind: string, side: bool}>
	 */
	public static function types(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$types = array(
			'match_start'  => array(
				'label' => __( 'Match started', 'clanbite' ),
				'kind'  => 'start',
				'side'  => false,
			),
			'score'        => array(
				'label' => __( 'Score', 'clanbite' ),
				'kind'  => 'score',
				'side'  => true,
			),
			'score_set'    => array(
				'label' => __( 'Score update', 'clanbite' ),
				'kind'  => 'set',
				'side'  => false,
			),
			'kill'         => array(
				'label' => __( 'Kill', 'clanbite' ),
				'kind'  => 'info',
				'side'  => true,
			),
			'objective'    => array(
				'label' => __( 'Objective', 'clanbite' ),
				'kind'  => 'info',
				'side'  => true,
			),
			'penalty'      => array(
				'label' => __( 'Penalty', 'clanbite' ),
				'kind'  => 'info',
				'side'  => true,
			),
			'period_start' => array(
				'label' => __( 'Round or period started', 'clanbite' ),
				'kind'  => 'info',
				'side'  => false,
			),
			'period_end'   => array(
				'label' => __( 'Round or period ended', 'clanbite' ),
				'kind'  => 'info',
				'side'  => false,
			),
			'pause'        => array(
				'label' => __( 'Paused', 'clanbite' ),
				'kind'  => 'pause',
				'side'  => false,
			),
			'resume'       => array(
				'label' => __( 'Resumed', 'clanbite' ),
				'kind'  => 'resume',
				'side'  => false,
			),
			'note'         => array(
				'label' => __( 'Note', 'clanbite' ),
				'kind'  => 'info',
				'side'  => false,
			),
			'match_end'    => array(
				'label' => __( 'Full time', 'clanbite' ),
				'kind'  => 'end',
				'side'  => false,
			),
		);

		// Every sport profile's scorer buttons are event types too, so what one sport recorded stays readable after the site changes sport.
		if ( function_exists( 'clanbite_get_sports' ) ) {
			foreach ( clanbite_get_sports() as $sport ) {
				foreach ( $sport['actions'] as $action ) {
					if ( ! isset( $types[ $action['type'] ] ) ) {
						$types[ $action['type'] ] = array(
							'label' => $action['label'],
							'kind'  => $action['kind'],
							'side'  => $action['side'],
						) + ( isset( $action['points'] ) ? array( 'points' => $action['points'] ) : array() );
					}
				}
			}
		}

		/**
		 * Filters the kinds of match event, so an add-on can add its own (a goal, a bomb plant, a lap).
		 *
		 * @since 1.13.0
		 *
		 * @param array<string, array{label: string, kind: string, side: bool}> $types Keyed by type slug (max 32 characters).
		 */
		$types = (array) apply_filters( 'clanbite_match_event_types', $types );

		// Worked out once a request: it is asked for on every event. Add your kinds before the first event is read (`init`).
		$cache = array_filter(
			$types,
			static fn( $type, $slug ): bool => is_array( $type ) && isset( $type['label'], $type['kind'] ) && 1 === preg_match( '/^[a-z0-9_]{1,32}$/', (string) $slug ),
			ARRAY_FILTER_USE_BOTH
		);

		return $cache;
	}

	/**
	 * The two sides of a match: team ID per side, 0 for an outside opponent.
	 *
	 * @param int $match_id Match post ID.
	 * @return array{home: int, away: int}
	 */
	public static function sides( int $match_id ): array {
		return array(
			'home' => (int) get_post_meta( $match_id, 'clanbite_match_home_team_id', true ),
			'away' => (int) get_post_meta( $match_id, 'clanbite_match_away_team_id', true ),
		);
	}

	/**
	 * Whether a match is still open to events: published, not finished or cancelled, and its result not yet confirmed or decided.
	 *
	 * @param int $match_id Match post ID.
	 * @return bool
	 */
	public static function is_open( int $match_id ): bool {
		if ( 'clanbite_match' !== get_post_type( $match_id ) || 'publish' !== get_post_status( $match_id ) ) {
			return false;
		}
		$status = (string) get_post_meta( $match_id, 'clanbite_match_status', true );
		$state  = Result_Disputes::state( $match_id );

		return ! in_array( $status, array( Matches::STATUS_FINISHED, Matches::STATUS_CANCELLED ), true )
			&& in_array( $state, array( '', Result_Disputes::STATE_AWAITING, Result_Disputes::STATE_DISPUTED ), true );
	}

	/**
	 * Turn untrusted input into an event, or say why not. Unknown fields are dropped.
	 *
	 * Accepted fields: `type`; `team` (`home`, `away`, a team ID or a team's slug); `player` (a user ID or profile slug of someone
	 * on that team); `points`; `home` and `away` (for `score_set`, optional on `match_end`); `period`; `clock` (seconds);
	 * `label` (only from people, never from servers).
	 *
	 * A player that cannot be matched to the roster is left off and reported in `warnings`; a team that cannot be matched refuses
	 * the event.
	 *
	 * @param int                  $match_id    Match post ID.
	 * @param array<string, mixed> $raw         Input.
	 * @param bool                 $allow_label Whether free text may be kept.
	 * @param int                  $source_id   Reporting server, or 0.
	 * @return array<string, mixed>|WP_Error Event fields ready to store.
	 */
	public static function normalize( int $match_id, array $raw, bool $allow_label = false, int $source_id = 0 ) {
		$types = self::types();
		$type  = isset( $raw['type'] ) && is_string( $raw['type'] ) ? $raw['type'] : '';
		if ( ! isset( $types[ $type ] ) ) {
			return self::error( 'unknown_type', __( 'Unknown kind of event.', 'clanbite' ) );
		}
		$kind  = (string) $types[ $type ]['kind'];
		$sides = self::sides( $match_id );

		$side = '';
		if ( isset( $raw['team'] ) && '' !== $raw['team'] ) {
			$side = self::resolve_side( $match_id, $raw['team'], $source_id );
			if ( '' === $side ) {
				return self::error( 'unknown_team', __( 'That team is not in this match.', 'clanbite' ) );
			}
		}

		$warnings  = array();
		$player_id = 0;
		if ( isset( $raw['player'] ) && '' !== $raw['player'] && 0 !== $raw['player'] ) {
			$player_id = self::resolve_player( $match_id, $raw['player'], $side, $source_id );
			if ( $player_id > 0 && '' === $side ) {
				$side = self::side_of_player( $match_id, $player_id );
			}
			if ( $player_id < 1 ) {
				$warnings[] = 'unmatched_player';
			}
		}

		if ( ! empty( $types[ $type ]['side'] ) && '' === $side ) {
			return self::error( 'team_required', __( 'This kind of event needs a team.', 'clanbite' ) );
		}

		$number = static function ( string $key, int $min, int $max ) use ( $raw ) {
			if ( ! isset( $raw[ $key ] ) || '' === $raw[ $key ] ) {
				return null;
			}
			$value = $raw[ $key ];
			if ( ! is_int( $value ) && ! ( is_string( $value ) && 1 === preg_match( '/^-?\d{1,9}$/', $value ) ) ) {
				return false;
			}

			return (int) $value >= $min && (int) $value <= $max ? (int) $value : false;
		};

		$points = $number( 'points', -1000, 1000 );
		$home   = $number( 'home', 0, self::MAX_SCORE );
		$away   = $number( 'away', 0, self::MAX_SCORE );
		$period = $number( 'period', 0, 999 );
		$clock  = $number( 'clock', 0, 172800 );
		if ( in_array( false, array( $points, $home, $away, $period, $clock ), true ) ) {
			return self::error( 'bad_number', __( 'A number is missing or out of range.', 'clanbite' ) );
		}
		if ( 'set' === $kind && ( null === $home || null === $away ) ) {
			return self::error( 'score_required', __( 'A score update needs both scores.', 'clanbite' ) );
		}
		$whole = ( 'set' === $kind || 'end' === $kind ) && null !== $home && null !== $away;
		if ( 'end' === $kind && function_exists( 'clanbite_sport_allows_draws' ) && ! clanbite_sport_allows_draws( $match_id ) ) {
			$now   = $whole ? array(
				'home' => $home,
				'away' => $away,
			) : self::score( self::entries( $match_id, array( self::AUTHORITY_OFFICIAL, self::AUTHORITY_SHARED ) ) );
			$level = $now['home'] === $now['away'];
			if ( $level ) {
				return self::error( 'tie_not_allowed', __( 'This sport has no draws. Play on before full time.', 'clanbite' ) );
			}
		}

		$label = '';
		if ( $allow_label && isset( $raw['label'] ) && is_string( $raw['label'] ) ) {
			$label = mb_substr( sanitize_text_field( $raw['label'] ), 0, 120 );
		}

		return array(
			'type'       => $type,
			'side'       => $side,
			'team_id'    => '' === $side ? 0 : $sides[ $side ],
			'player_id'  => $player_id,
			'points'     => 'score' === $kind ? ( $points ?? (int) ( $types[ $type ]['points'] ?? 1 ) ) : 0,
			'home_score' => $whole ? $home : 0,
			'away_score' => $whole ? $away : 0,
			'whole'      => $whole,
			'period'     => $period ?? 0,
			'clock'      => $clock ?? 0,
			'label'      => $label,
			'warnings'   => $warnings,
		);
	}

	/**
	 * Add a normalised event, and apply it to the match when it is official.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param array<string, mixed> $event    From {@see Match_Events::normalize()}.
	 * @param array<string, mixed> $context  `authority`, `actor_id`, `source_id`, `external_id` (unique per source).
	 * @return int|WP_Error Event ID.
	 */
	public static function add( int $match_id, array $event, array $context ) {
		$authority = (string) ( $context['authority'] ?? self::AUTHORITY_PRIVATE );
		$source    = (int) ( $context['source_id'] ?? 0 );
		$external  = isset( $context['external_id'] ) ? (string) $context['external_id'] : null;

		return self::locked(
			$match_id,
			static function () use ( $match_id, $event, $context, $authority, $source, $external ) {
				global $wpdb;

				$table = esc_sql( self::table() );
				if ( null !== $external ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table.
					if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE source_id = %d AND external_id = %s", $source, $external ) ) ) {
						return self::error( 'duplicate', __( 'This event was already received.', 'clanbite' ), 409 );
					}
				}
				if ( ! self::is_open( $match_id ) ) {
					return self::error( 'match_closed', __( 'This match is not taking events.', 'clanbite' ), 409 );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table.
				if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE match_id = %d", $match_id ) ) >= self::MAX_PER_MATCH ) {
					return self::error( 'too_many', __( 'This match has as many events as it can hold.', 'clanbite' ), 409 );
				}

				// Full time with a score of its own states the result.
				$row = array(
					'match_id'    => $match_id,
					'type'        => (string) $event['type'],
					'side'        => (string) $event['side'],
					'team_id'     => (int) $event['team_id'],
					'player_id'   => (int) $event['player_id'],
					'actor_id'    => (int) ( $context['actor_id'] ?? 0 ),
					'source_id'   => $source,
					'external_id' => $external,
					'authority'   => $authority,
					'points'      => (int) $event['points'],
					'home_score'  => (int) $event['home_score'],
					'away_score'  => (int) $event['away_score'],
					'period'      => (int) $event['period'],
					'clock'       => (int) $event['clock'],
					'label'       => (string) $event['label'],
					'created_gmt' => current_time( 'mysql', true ),
				);
				if ( 'end' === self::kind_of( $row['type'] ) && empty( $event['whole'] ) ) {
					$so_far            = self::score( self::entries( $match_id, array( $authority ), $source ) );
					$row['home_score'] = $so_far['home'];
					$row['away_score'] = $so_far['away'];
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
				if ( ! $wpdb->insert( $table, $row ) ) {
					return self::error( 'not_stored', __( 'The event could not be stored.', 'clanbite' ), 500 );
				}
				$id = (int) $wpdb->insert_id;

				if ( self::AUTHORITY_OFFICIAL === $authority ) {
					self::apply( $match_id, $row );
				}

				/**
				 * Fires after a match event was stored.
				 *
				 * @since 1.13.0
				 *
				 * @param int                  $match_id Match post ID.
				 * @param int                  $event_id Event ID.
				 * @param array<string, mixed> $row      Stored fields, including `authority` and `source_id`.
				 */
				do_action( 'clanbite_match_event_recorded', $match_id, $id, $row );

				return $id;
			}
		);
	}

	/**
	 * Take an event back. It stays stored, marked as removed.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $event_id Event ID.
	 * @param int $user_id  Who removed it.
	 * @return true|WP_Error
	 */
	public static function void( int $match_id, int $event_id, int $user_id ) {
		return self::locked(
			$match_id,
			static function () use ( $match_id, $event_id, $user_id ) {
				global $wpdb;

				$event = self::get( $event_id );
				if ( ! $event || $event['match_id'] !== $match_id || $event['voided'] ) {
					return self::error( 'not_found', __( 'That event is not on this match.', 'clanbite' ), 404 );
				}
				if ( ! self::is_open( $match_id ) ) {
					return self::error( 'match_closed', __( 'This match is not taking events.', 'clanbite' ), 409 );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
				$wpdb->update(
					self::table(),
					array(
						'voided'     => 1,
						'voided_by'  => $user_id,
						'voided_gmt' => current_time( 'mysql', true ),
					),
					array( 'id' => $event_id )
				);
				if ( self::AUTHORITY_OFFICIAL === $event['authority'] && in_array( self::kind_of( $event['type'] ), array( 'score', 'set' ), true ) ) {
					self::write_score( $match_id );
				}

				/**
				 * Fires after a match event was taken back.
				 *
				 * @since 1.13.0
				 *
				 * @param int $match_id Match post ID.
				 * @param int $event_id Event ID.
				 * @param int $user_id  Who removed it.
				 */
				do_action( 'clanbite_match_event_removed', $match_id, $event_id, $user_id );

				return true;
			}
		);
	}

	/**
	 * One stored event.
	 *
	 * @param int $event_id Event ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $event_id ): ?array {
		global $wpdb;

		$table = esc_sql( self::table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $event_id ), ARRAY_A );

		return $row ? self::cast( $row ) : null;
	}

	/**
	 * A database row as an event.
	 *
	 * @param array<string, mixed> $row Row from the events table.
	 * @return array<string, mixed>
	 */
	public static function from_row( array $row ): array {
		return self::cast( $row );
	}

	/**
	 * Several events by ID, in one query.
	 *
	 * @param int[] $ids Event IDs.
	 * @return array<int, array<string, mixed>> Keyed by event ID.
	 */
	public static function get_many( array $ids ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$table = esc_sql( self::table() );
		$in    = implode( ',', array_map( 'intval', $ids ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the list is integers.
		$rows = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE id IN ({$in})", ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			$row                     = self::cast( $row );
			$out[ (int) $row['id'] ] = $row;
		}

		return $out;
	}

	/**
	 * A match's events that still stand, oldest first.
	 *
	 * @param int      $match_id    Match post ID.
	 * @param string[] $authorities Authorities to include; empty for all.
	 * @param int|null $source_id   Only this source (0 for people), or null for any. Official events always count together.
	 * @return array<int, array<string, mixed>>
	 */
	public static function entries( int $match_id, array $authorities = array(), ?int $source_id = null ): array {
		global $wpdb;

		$table = esc_sql( self::table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE match_id = %d AND voided = 0 ORDER BY id ASC", $match_id ), ARRAY_A );
		$rows = array_map( array( self::class, 'cast' ), $rows );

		return array_values(
			array_filter(
				$rows,
				static fn( array $row ): bool => ( array() === $authorities || in_array( $row['authority'], $authorities, true ) )
					&& ( null === $source_id || self::AUTHORITY_OFFICIAL === $row['authority'] || $row['source_id'] === $source_id )
			)
		);
	}

	/**
	 * Add up a list of events.
	 *
	 * @param array<int, array<string, mixed>> $events Events, oldest first.
	 * @return array{home: int, away: int, phase: string} Phase is `''`, `live`, `paused` or `ended`.
	 */
	public static function score( array $events ): array {
		$score = array(
			'home'  => 0,
			'away'  => 0,
			'phase' => '',
		);
		foreach ( $events as $event ) {
			$kind = self::kind_of( (string) $event['type'] );
			if ( 'score' === $kind && in_array( $event['side'], array( 'home', 'away' ), true ) ) {
				$score[ $event['side'] ] = max( 0, min( self::MAX_SCORE, $score[ $event['side'] ] + (int) $event['points'] ) );
			} elseif ( 'set' === $kind || 'end' === $kind ) {
				$score['home'] = (int) $event['home_score'];
				$score['away'] = (int) $event['away_score'];
			}
			if ( 'end' === $kind ) {
				$score['phase'] = 'ended';
			} elseif ( 'pause' === $kind ) {
				$score['phase'] = 'paused';
			} elseif ( '' === $score['phase'] || 'resume' === $kind || 'start' === $kind ) {
				$score['phase'] = 'live';
			}
		}

		return $score;
	}

	/**
	 * What a type of event does.
	 *
	 * @param string $type Type slug.
	 * @return string Kind, or `info` for a type no longer registered.
	 */
	public static function kind_of( string $type ): string {
		return (string) ( self::types()[ $type ]['kind'] ?? 'info' );
	}

	/**
	 * Note a result in the feed when it was settled some other way (the editor, both teams confirming, a referee), so the timeline
	 * and team feeds show it.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param array<string, mixed> $result   From `clanbite_match_result_recorded`.
	 * @return void
	 */
	public static function record_result( $match_id, $result ): void {
		global $wpdb;

		$match_id = (int) $match_id;
		foreach ( self::entries( $match_id, array( self::AUTHORITY_OFFICIAL ) ) as $event ) {
			if ( 'end' === self::kind_of( $event['type'] ) ) {
				return;
			}
		}
		// Unique per match, so a result announced twice is noted once.
		$quiet = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		$wpdb->insert(
			self::table(),
			array(
				'match_id'    => $match_id,
				'type'        => 'match_end',
				'external_id' => 'result:' . $match_id,
				'authority'   => self::AUTHORITY_OFFICIAL,
				'home_score'  => (int) ( $result['home_score'] ?? 0 ),
				'away_score'  => (int) ( $result['away_score'] ?? 0 ),
				'created_gmt' => current_time( 'mysql', true ),
			)
		);
		$wpdb->suppress_errors( $quiet );
	}

	/**
	 * Delete a match's events, when the match itself is deleted.
	 *
	 * @param int $match_id Match post ID.
	 * @return void
	 */
	public static function delete_match( int $match_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		$wpdb->delete( self::table(), array( 'match_id' => $match_id ) );
	}

	/**
	 * Remove a person from every event. The events and scores stay.
	 *
	 * @param int $user_id User ID.
	 * @return int Events changed.
	 */
	public static function erase_user( int $user_id ): int {
		global $wpdb;

		if ( $user_id < 1 ) {
			return 0;
		}
		$table = esc_sql( self::table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table.
		$changed  = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET label = '', actor_id = 0 WHERE actor_id = %d", $user_id ) );
		$changed += (int) $wpdb->update( $table, array( 'player_id' => 0 ), array( 'player_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		$wpdb->update( $table, array( 'voided_by' => 0 ), array( 'voided_by' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.

		return $changed;
	}

	/**
	 * Events a person took part in or recorded, for a data export.
	 *
	 * @param int $user_id User ID.
	 * @param int $page    Page of 100.
	 * @return array<int, array<string, mixed>>
	 */
	public static function by_user( int $user_id, int $page ): array {
		global $wpdb;

		$table = esc_sql( self::table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE actor_id = %d OR player_id = %d ORDER BY id ASC LIMIT 100 OFFSET %d", $user_id, $user_id, 100 * max( 0, $page - 1 ) ), ARRAY_A );

		return array_map( array( self::class, 'cast' ), $rows );
	}

	/**
	 * Which side a team reference names.
	 *
	 * @param int   $match_id  Match post ID.
	 * @param mixed $reference `home`, `away`, a team ID or slug.
	 * @param int   $source_id Reporting server, or 0.
	 * @return string `home`, `away` or empty.
	 */
	public static function resolve_side( int $match_id, $reference, int $source_id = 0 ): string {
		if ( 'home' === $reference || 'away' === $reference ) {
			return $reference;
		}
		$team = self::resolve_team( $reference, $source_id );
		if ( $team < 1 ) {
			return '';
		}
		$side = array_search( $team, self::sides( $match_id ), true );

		return false === $side ? '' : (string) $side;
	}

	/**
	 * The team a reference names.
	 *
	 * @param mixed $reference Team ID or slug.
	 * @param int   $source_id Reporting server, or 0.
	 * @return int Published team ID, or 0.
	 */
	public static function resolve_team( $reference, int $source_id = 0 ): int {
		$team = 0;
		if ( is_int( $reference ) || ( is_string( $reference ) && ctype_digit( $reference ) ) ) {
			$team = (int) $reference;
		} elseif ( is_string( $reference ) && strlen( $reference ) <= 200 && '' !== sanitize_title( $reference ) ) {
			$found = get_posts(
				array(
					'post_type'   => 'clanbite_team',
					'name'        => sanitize_title( $reference ),
					'post_status' => 'publish',
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
			$team  = $found ? (int) $found[0] : 0;
		}

		/**
		 * Filters which team a reference names, for example to map a server's own team names. The result must still be a published
		 * team, and one that is in the match.
		 *
		 * @since 1.13.0
		 *
		 * @param int   $team      Team ID matched by ID or slug, or 0.
		 * @param mixed $reference What was sent (an integer or string).
		 * @param int   $source_id Reporting server, or 0 for a person.
		 */
		$team = (int) apply_filters( 'clanbite_match_event_resolve_team', $team, is_scalar( $reference ) ? $reference : '', $source_id );

		return $team > 0 && 'clanbite_team' === get_post_type( $team ) && 'publish' === get_post_status( $team ) ? $team : 0;
	}

	/**
	 * The player a reference names, if they are on a roster in the match.
	 *
	 * @param int    $match_id  Match post ID.
	 * @param mixed  $reference User ID or profile slug.
	 * @param string $side      Side they must be on, or empty for either.
	 * @param int    $source_id Reporting server, or 0.
	 * @return int User ID, or 0.
	 */
	public static function resolve_player( int $match_id, $reference, string $side, int $source_id = 0 ): int {
		$player = 0;
		if ( is_int( $reference ) || ( is_string( $reference ) && ctype_digit( $reference ) ) ) {
			$player = (int) $reference;
		} elseif ( is_string( $reference ) && strlen( $reference ) <= 100 ) {
			// Profile slugs only: never logins or email addresses, which are not public.
			$user   = get_user_by( 'slug', sanitize_title( $reference ) );
			$player = $user ? (int) $user->ID : 0;
		}

		/**
		 * Filters which player a reference names, for example to map game account IDs to members. The result must still be on a
		 * roster in the match.
		 *
		 * @since 1.13.0
		 *
		 * @param int   $player    User ID matched by ID or profile slug, or 0.
		 * @param mixed $reference What was sent (an integer or string).
		 * @param int   $match_id  Match post ID.
		 * @param int   $source_id Reporting server, or 0 for a person.
		 */
		$player = (int) apply_filters( 'clanbite_match_event_resolve_player', $player, is_scalar( $reference ) ? $reference : '', $match_id, $source_id );
		$found  = $player > 0 ? self::side_of_player( $match_id, $player ) : '';

		return '' !== $found && ( '' === $side || $found === $side ) ? $player : 0;
	}

	/**
	 * The side a player is rostered on.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $user_id  User ID.
	 * @return string `home`, `away` or empty.
	 */
	public static function side_of_player( int $match_id, int $user_id ): string {
		if ( ! function_exists( 'clanbite_teams_get_member_role' ) ) {
			return '';
		}
		foreach ( self::sides( $match_id ) as $side => $team ) {
			if ( $team > 0 && null !== clanbite_teams_get_member_role( $team, $user_id ) ) {
				return $side;
			}
		}

		return '';
	}

	/**
	 * Move the match along after an official event.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param array<string, mixed> $row      Stored event.
	 * @return void
	 */
	private static function apply( int $match_id, array $row ): void {
		$kind   = self::kind_of( (string) $row['type'] );
		$status = (string) get_post_meta( $match_id, 'clanbite_match_status', true );
		if ( 'end' !== $kind && Matches::STATUS_LIVE !== $status && in_array( $kind, array( 'start', 'score', 'set' ), true ) ) {
			update_post_meta( $match_id, 'clanbite_match_status', Matches::STATUS_LIVE );
		}
		if ( 'score' === $kind || 'set' === $kind ) {
			self::write_score( $match_id );
		}
		if ( 'end' !== $kind ) {
			return;
		}

		$home = (int) $row['home_score'];
		$away = (int) $row['away_score'];
		if ( Result_Disputes::enabled() && array() !== Result_Disputes::teams_of( $match_id ) ) {
			Result_Disputes::settle_from_official_source( $match_id, $home, $away, (int) $row['source_id'] );
			return;
		}
		update_post_meta( $match_id, 'clanbite_match_home_score', $home );
		update_post_meta( $match_id, 'clanbite_match_away_score', $away );
		update_post_meta( $match_id, 'clanbite_match_status', Matches::STATUS_FINISHED );
		$matches = clanbite_matches();
		if ( $matches ) {
			$matches->record_result_if_finished( $match_id );
		}
	}

	/**
	 * Put the official score on the match.
	 *
	 * @param int $match_id Match post ID.
	 * @return void
	 */
	private static function write_score( int $match_id ): void {
		$score = self::score( self::entries( $match_id, array( self::AUTHORITY_OFFICIAL ) ) );
		update_post_meta( $match_id, 'clanbite_match_home_score', $score['home'] );
		update_post_meta( $match_id, 'clanbite_match_away_score', $score['away'] );
	}

	/**
	 * Type the columns of a row.
	 *
	 * @param array<string, mixed> $row Database row.
	 * @return array<string, mixed>
	 */
	private static function cast( array $row ): array {
		foreach ( array( 'id', 'match_id', 'team_id', 'player_id', 'actor_id', 'source_id', 'points', 'home_score', 'away_score', 'period', 'clock', 'voided_by' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$row['voided'] = (bool) (int) $row['voided'];

		return $row;
	}

	/**
	 * Run one change to a match's feed at a time.
	 *
	 * @param int      $match_id Match post ID.
	 * @param callable $work     Work.
	 * @return mixed
	 */
	private static function locked( int $match_id, callable $work ) {
		global $wpdb;

		$lock = 'cb_events_' . substr( md5( $wpdb->prefix ), 0, 8 ) . '_' . $match_id;
		if ( ! clanbite_lock_acquire( $lock, 5 ) ) {
			return self::error( 'busy', __( 'This match is being updated. Try again in a moment.', 'clanbite' ), 409 );
		}
		try {
			wp_cache_delete( $match_id, 'post_meta' );

			return $work();
		} finally {
			clanbite_lock_release( $lock );
		}
	}

	/**
	 * An error with an HTTP status.
	 *
	 * @param string $code    Short reason, also given to reporting servers.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, int $status = 400 ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
