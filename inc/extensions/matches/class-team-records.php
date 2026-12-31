<?php
/**
 * A team's wins, losses and draws, kept in step with its finished matches.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The record stored on a team (`clanbite_team_wins`, `_losses`, `_draws`) follows what its matches did.
 *
 * Each match remembers what it added, as `clanbite_match_record_counted`: a JSON map of team ID to `win`, `loss` or `draw`. That makes
 * every change a difference: announcing a result twice adds nothing, correcting a score moves one count from one column to another,
 * and a match that is reopened or deleted takes its count back. Numbers a site owner typed in by hand are never overwritten by these
 * adjustments; they grow and shrink from where they are. {@see Team_Records::recalculate()} is the one place that starts over.
 *
 * Only published matches count. A side that is an outside opponent (not a team on this site) has no record here.
 *
 * @since 1.16.0
 */
final class Team_Records {

	/**
	 * Match meta holding what the match added to each team's record.
	 */
	public const COUNTED = 'clanbite_match_record_counted';

	/**
	 * Record columns, by outcome.
	 *
	 * @var array<string, string>
	 */
	private const COLUMNS = array(
		'win'  => 'clanbite_team_wins',
		'loss' => 'clanbite_team_losses',
		'draw' => 'clanbite_team_draws',
	);

	/**
	 * Matches extension.
	 *
	 * @var Matches
	 */
	private Matches $matches;

	/**
	 * Constructor.
	 *
	 * @param Matches $matches Matches extension.
	 */
	public function __construct( Matches $matches ) {
		$this->matches = $matches;
	}

	/**
	 * Hook the updates and the recalculate route.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'clanbite_match_result_recorded', array( $this, 'on_result_recorded' ), 3, 2 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		// A match that is published, unpublished or trashed, and one that is deleted. Score and status edits are followed by
		// Matches::run_result_checks(). Only published matches count, as everywhere else a match is shown.
		add_action( 'transition_post_status', array( $this, 'on_status' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'on_removed' ) );
	}

	/**
	 * What a finished result means for each team on this site.
	 *
	 * @param array<string, mixed> $result Keys `home_team_id`, `away_team_id`, `home_score`, `away_score`, `winner_team_id`, `loser_team_id`.
	 * @return array<int, string> Team ID => `win`, `loss` or `draw`.
	 */
	public static function outcomes( array $result ): array {
		$winner = (int) ( $result['winner_team_id'] ?? 0 );
		$loser  = (int) ( $result['loser_team_id'] ?? 0 );
		$level  = (int) ( $result['home_score'] ?? 0 ) === (int) ( $result['away_score'] ?? 0 );
		$out    = array();
		foreach ( array_unique( array( (int) ( $result['home_team_id'] ?? 0 ), (int) ( $result['away_team_id'] ?? 0 ) ) ) as $team_id ) {
			if ( $team_id < 1 || 'clanbite_team' !== get_post_type( $team_id ) ) {
				continue;
			}
			if ( $team_id === $winner ) {
				$out[ $team_id ] = 'win';
			} elseif ( $team_id === $loser ) {
				$out[ $team_id ] = 'loss';
			} elseif ( 0 === $winner && 0 === $loser && $level ) {
				$out[ $team_id ] = 'draw';
			}
		}

		return $out;
	}

	/**
	 * `clanbite_match_result_recorded`: add the match to the records.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param array<string, mixed> $result   The result.
	 * @return void
	 */
	public function on_result_recorded( $match_id, $result ): void {
		if ( is_array( $result ) ) {
			$this->apply( (int) $match_id, $this->outcomes_of( (int) $match_id, $result ), $result );
		}
	}

	/**
	 * What a result means for the teams, when the match is published (a draft or trashed match counts for nothing).
	 *
	 * @param int                  $match_id Match post ID.
	 * @param array<string, mixed> $result   The result.
	 * @return array<int, string> Team ID => outcome.
	 */
	private function outcomes_of( int $match_id, array $result ): array {
		return 'publish' === get_post_status( $match_id ) ? self::outcomes( $result ) : array();
	}

	/**
	 * `transition_post_status`: a match published, or taken off the site.
	 *
	 * @param string   $now_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 * @return void
	 */
	public function on_status( $now_status, $old_status, $post ): void {
		if ( $now_status === $old_status || ! $post instanceof \WP_Post || 'clanbite_match' !== $post->post_type ) {
			return;
		}
		if ( 'publish' === $now_status ) {
			// A match saved as a draft and finished there is announced now that it is public.
			$this->matches->record_result_if_finished( (int) $post->ID );
		}
		$this->sync( (int) $post->ID );
	}

	/**
	 * Bring a match's share of the records in line with what the match says now.
	 *
	 * Called when a followed match is edited or brought back. A match that was finished before records were followed, or never
	 * finished, is left alone: the first announcement starts following it.
	 *
	 * @param int $match_id Match post ID.
	 * @return void
	 */
	public function sync( $match_id ): void {
		$match_id = (int) $match_id;
		if ( $match_id < 1 || 'clanbite_match' !== get_post_type( $match_id ) || '' === (string) get_post_meta( $match_id, self::COUNTED, true ) ) {
			return;
		}
		$result = $this->matches->current_result( $match_id );
		$this->apply( $match_id, null === $result ? array() : $this->outcomes_of( $match_id, $result ), $result ?? array() );
	}

	/**
	 * A match is trashed or deleted: take back what it added.
	 *
	 * @param int $match_id Post ID.
	 * @return void
	 */
	public function on_removed( $match_id ): void {
		$match_id = (int) $match_id;
		if ( $match_id > 0 && 'clanbite_match' === get_post_type( $match_id ) && '' !== (string) get_post_meta( $match_id, self::COUNTED, true ) ) {
			$this->apply( $match_id, array(), array() );
		}
	}

	/**
	 * Make the records say `$now` for this match, changing only the difference from what it added before.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param array<int, string>   $now      Team ID => outcome the match has now (empty for none).
	 * @param array<string, mixed> $result   The result, for the filter.
	 * @return void
	 */
	private function apply( int $match_id, array $now, array $result ): void {
		/**
		 * Filters whether a finished match is added to the wins, losses and draws stored on its teams.
		 *
		 * Return false when another record is kept elsewhere (a league's own table, an import). The record is what the Team wins,
		 * Team losses and Team record blocks show.
		 *
		 * @since 1.16.0
		 *
		 * @param bool                 $update   Whether to update the teams' records. Default true.
		 * @param int                  $match_id Match post ID.
		 * @param array<string, mixed> $result   Keys: `home_team_id`, `away_team_id`, `home_score`, `away_score`, `winner_team_id`, `loser_team_id`. Empty when the match no longer has a result.
		 */
		if ( ! (bool) apply_filters( 'clanbite_match_updates_team_record', true, $match_id, $result ) ) {
			return;
		}

		$locked = function_exists( 'clanbite_lock_acquire' ) && clanbite_lock_acquire( 'clanbite_team_record_' . $match_id, 5 );
		try {
			wp_cache_delete( $match_id, 'post_meta' );
			$old = $this->read_counted( $match_id );
			foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $now ) ) ) as $team_id ) {
				$before = $old[ $team_id ] ?? '';
				$after  = $now[ $team_id ] ?? '';
				if ( $before === $after ) {
					continue;
				}
				if ( '' !== $before ) {
					$this->add( (int) $team_id, $before, -1 );
				}
				if ( '' !== $after ) {
					$this->add( (int) $team_id, $after, 1 );
					/**
					 * Fires after a finished match was added to a team's record.
					 *
					 * @since 1.16.0
					 *
					 * @param int    $team_id  Team post ID.
					 * @param string $outcome  `win`, `loss` or `draw`.
					 * @param int    $match_id Match post ID.
					 */
					do_action( 'clanbite_team_record_updated', (int) $team_id, $after, $match_id );
				}
			}
			// An empty map is kept ("this match is followed, and has added nothing now"), so it counts again if it is finished again.
			update_post_meta( $match_id, self::COUNTED, array() === $now ? '{}' : wp_slash( (string) wp_json_encode( $now ) ) );
		} finally {
			if ( $locked && function_exists( 'clanbite_lock_release' ) ) {
				clanbite_lock_release( 'clanbite_team_record_' . $match_id );
			}
		}
	}

	/**
	 * What a match added to the records so far.
	 *
	 * @param int $match_id Match post ID.
	 * @return array<int, string> Team ID => outcome.
	 */
	private function read_counted( int $match_id ): array {
		$raw  = json_decode( (string) get_post_meta( $match_id, self::COUNTED, true ), true );
		$list = array();
		foreach ( is_array( $raw ) ? $raw : array() as $team_id => $outcome ) {
			if ( isset( self::COLUMNS[ $outcome ] ) && (int) $team_id > 0 ) {
				$list[ (int) $team_id ] = $outcome;
			}
		}

		return $list;
	}

	/**
	 * Add or take away one in a team's column, in the database, so two matches changing together both count.
	 *
	 * @param int    $team_id Team post ID.
	 * @param string $outcome `win`, `loss` or `draw`.
	 * @param int    $by      1 or -1. A column never goes below 0.
	 * @return void
	 */
	private function add( int $team_id, string $outcome, int $by ): void {
		global $wpdb;

		$key = self::COLUMNS[ $outcome ];
		add_post_meta( $team_id, $key, 0, true );
		if ( $by > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic increment of one meta row: reading and writing it in PHP could lose a match finishing at the same moment.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_value = meta_value + 1 WHERE post_id = %d AND meta_key = %s', $wpdb->postmeta, $team_id, $key ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The same, taking one away and stopping at 0.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_value = CASE WHEN meta_value + 0 > 0 THEN meta_value - 1 ELSE 0 END WHERE post_id = %d AND meta_key = %s', $wpdb->postmeta, $team_id, $key ) );
		}
		wp_cache_delete( $team_id, 'post_meta' );
	}

	/**
	 * Start the record of one team again from its finished matches.
	 *
	 * Replaces the numbers on the team, including any typed in by hand. It reads the team's finished matches a page at a time, so a
	 * long history costs the same memory as a short one, and notes in each match what it added to this team.
	 *
	 * @param int $team_id Team post ID.
	 * @return array{wins: int, losses: int, draws: int, matches: int}|WP_Error The new record, or an error when the team is not one.
	 */
	public function recalculate( int $team_id ) {
		if ( 'clanbite_team' !== get_post_type( $team_id ) ) {
			return new WP_Error( 'clanbite_record_no_team', __( 'That team does not exist.', 'clanbite' ), array( 'status' => 404 ) );
		}

		$count = array(
			'win'  => 0,
			'loss' => 0,
			'draw' => 0,
		);
		$seen  = 0;
		$last  = 0;
		do {
			// A forward cursor by ID: a team's meta value cannot be indexed, and each page starts where the last one ended.
			$ids = $this->finished_match_ids( $team_id, $last, 200 );
			foreach ( $ids as $match_id ) {
				$last   = max( $last, $match_id );
				$result = $this->matches->current_result( $match_id );
				if ( null === $result ) {
					continue;
				}
				$outcome = self::outcomes( $result )[ $team_id ] ?? '';
				if ( '' === $outcome ) {
					continue;
				}
				++$count[ $outcome ];
				++$seen;
				$map             = $this->read_counted( $match_id );
				$map[ $team_id ] = $outcome;
				update_post_meta( $match_id, self::COUNTED, wp_slash( (string) wp_json_encode( $map ) ) );
			}
		} while ( count( $ids ) >= 200 );

		update_post_meta( $team_id, self::COLUMNS['win'], $count['win'] );
		update_post_meta( $team_id, self::COLUMNS['loss'], $count['loss'] );
		update_post_meta( $team_id, self::COLUMNS['draw'], $count['draw'] );

		return array(
			'wins'    => $count['win'],
			'losses'  => $count['loss'],
			'draws'   => $count['draw'],
			'matches' => $seen,
		);
	}

	/**
	 * The next finished matches a team played, after a given ID.
	 *
	 * @param int $team_id Team post ID.
	 * @param int $after   Only matches with a higher ID.
	 * @param int $limit   How many.
	 * @return int[] Match IDs, lowest first.
	 */
	private function finished_match_ids( int $team_id, int $after, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-off recount started by a team manager; a forward cursor by ID reading one team's matches from the meta table.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT p.ID FROM %i p INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key IN ( %s, %s ) AND m.meta_value = %s WHERE p.post_type = %s AND p.post_status = %s AND p.ID > %d ORDER BY p.ID ASC LIMIT %d',
				$wpdb->posts,
				$wpdb->postmeta,
				'clanbite_match_home_team_id',
				'clanbite_match_away_team_id',
				(string) $team_id,
				'clanbite_match',
				'publish',
				$after,
				$limit
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Register `POST clanbite/v1/teams/{team_id}/recalculate-record`.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			'clanbite/v1',
			'/teams/(?P<team_id>\d+)/recalculate-record',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_recalculate' ),
				'permission_callback' => static function ( WP_REST_Request $request ) {
					$team_id = (int) $request['team_id'];
					if ( 'clanbite_team' === get_post_type( $team_id ) && function_exists( 'clanbite_teams_user_can_manage' ) && clanbite_teams_user_can_manage( $team_id ) ) {
						return true;
					}

					return new WP_Error( 'clanbite_record_forbidden', __( 'You cannot change this team’s record.', 'clanbite' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) );
				},
			)
		);
	}

	/**
	 * `POST clanbite/v1/teams/{team_id}/recalculate-record`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_recalculate( WP_REST_Request $request ) {
		$record = $this->recalculate( (int) $request['team_id'] );
		if ( is_wp_error( $record ) ) {
			return $record;
		}

		return new WP_REST_Response(
			$record + array(
				'message' => sprintf(
					/* translators: 1: wins, 2: losses, 3: draws. */
					__( 'Record updated from finished matches: %1$d wins, %2$d losses, %3$d draws.', 'clanbite' ),
					$record['wins'],
					$record['losses'],
					$record['draws']
				),
			)
		);
	}
}
