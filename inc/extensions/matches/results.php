<?php
/**
 * Match results and league standings.
 *
 * Matches record the two teams and the score, not who played, so a player's history is the history of the teams they are in.
 * Every function leaves out matches the viewer may not see.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the Matches settings let scores (and so results) be shown.
 *
 * @since 1.10.0
 *
 * @return bool
 */
function clanbite_matches_scores_visible(): bool {
	$settings = get_option( 'clanbite_matches_settings', array() );

	return ! is_array( $settings ) || ! array_key_exists( 'show_scores', $settings ) || ! empty( $settings['show_scores'] );
}

/**
 * Whether a person is on the roster of either team of a match.
 *
 * @since 1.16.0
 *
 * @param int $match_id Match post ID.
 * @param int $user_id  User ID.
 * @return bool
 */
function clanbite_matches_user_is_on_a_team_of( int $match_id, int $user_id ): bool {
	if ( $user_id < 1 || ! function_exists( 'clanbite_teams_get_member_role' ) ) {
		return false;
	}
	foreach ( \Kernowdev\Clanbite\Extensions\Matches\Match_Events::sides( $match_id ) as $team ) {
		if ( (int) $team > 0 && null !== clanbite_teams_get_member_role( (int) $team, $user_id ) && '' !== (string) clanbite_teams_get_member_role( (int) $team, $user_id ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Finished matches, newest first.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $args {
 *     Optional.
 *
 *     @type int[]|null $team_ids    Only matches these teams played; null for every match. An empty array matches nothing.
 *     @type int        $opponent_id Only matches against this team (use with `team_ids`).
 *     @type int        $viewer_id   Person looking. Default: the current user.
 *     @type int        $limit       How many (1–500, default 10; up to the `clanbite_standings_matches_limit` filter when `for_standings` is set).
 *     @type bool       $for_standings A league table is being built: it needs every finished match of its scope, so the larger limit applies.
 *     @type int        $competition A competition or season term (see {@see \Kernowdev\Clanbite\Extensions\Matches\Competitions::resolve()}); only its matches. Default 0: every match.
 * }
 * @return array<int, array{id: int, url: string, time: int, home_id: int, away_id: int, home: string, away: string, home_score: int, away_score: int, sets: array, decided: string, shootout: array{home: int, away: int}, winner: string, side: string, outcome: string}>
 *         `side` is the side the wanted team was on (`home` or `away`); `outcome` is `win`, `loss` or `draw` for that side,
 *         and empty when no team was asked for.
 */
function clanbite_matches_get_results( array $args = array() ): array {
	$extension = clanbite_matches();
	$team_ids  = array_key_exists( 'team_ids', $args ) && null !== $args['team_ids'] ? array_values( array_filter( array_map( 'absint', (array) $args['team_ids'] ) ) ) : null;
	if ( ! $extension || array() === $team_ids ) {
		return array();
	}
	$opponent  = absint( $args['opponent_id'] ?? 0 );
	$viewer_id = isset( $args['viewer_id'] ) ? absint( $args['viewer_id'] ) : get_current_user_id();
	$max       = 500;
	if ( ! empty( $args['for_standings'] ) ) {
		/**
		 * Filters how many finished matches a league table reads.
		 *
		 * A table is built from every finished match of its scope, newest first, so a table over more than this many would leave out the
		 * oldest and show wrong totals. They are read a hundred at a time, so a high value costs time, not memory. Scope a table to a
		 * season (Competitions) to keep it short.
		 *
		 * @since 1.16.0
		 *
		 * @param int $limit Matches read. Default 2500.
		 */
		$max = max( 500, (int) apply_filters( 'clanbite_standings_matches_limit', 2500 ) );
	}
	$limit     = max( 1, min( $max, (int) ( $args['limit'] ?? 10 ) ) );
	$tax_query = \Kernowdev\Clanbite\Extensions\Matches\Competitions::tax_query( absint( $args['competition'] ?? 0 ) );

	$meta_query = array(
		array(
			'key'   => 'clanbite_match_status',
			'value' => 'finished',
		),
	);
	if ( null !== $team_ids ) {
		$meta_query[] = array(
			'relation' => 'OR',
			array(
				'key'     => 'clanbite_match_home_team_id',
				'value'   => $team_ids,
				'compare' => 'IN',
			),
			array(
				'key'     => 'clanbite_match_away_team_id',
				'value'   => $team_ids,
				'compare' => 'IN',
			),
		);
	}
	if ( $opponent > 0 ) {
		$meta_query[] = array(
			'relation' => 'OR',
			array(
				'key'   => 'clanbite_match_home_team_id',
				'value' => $opponent,
			),
			array(
				'key'   => 'clanbite_match_away_team_id',
				'value' => $opponent,
			),
		);
	}

	$results = array();
	$offset  = 0;
	// Read in batches, because matches the viewer may not see are dropped after the query.
	do {
		// phpcs:disable WordPress.DB.SlowDBQuery -- Matches are filtered by status, team and competition, ordered by their scheduled time.
		$posts = get_posts(
			array(
				'post_type'      => 'clanbite_match',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'offset'         => $offset,
				'meta_key'       => 'clanbite_match_scheduled_at',
				'meta_type'      => 'DATETIME',
				'orderby'        => 'meta_value',
				'order'          => 'DESC',
				'meta_query'     => $meta_query,
				'tax_query'      => $tax_query,
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery
		foreach ( $posts as $post ) {
			if ( ! $extension->viewer_can_see_match( $post, $viewer_id ) ) {
				continue;
			}
			$home = (int) get_post_meta( $post->ID, 'clanbite_match_home_team_id', true );
			$away = (int) get_post_meta( $post->ID, 'clanbite_match_away_team_id', true );
			if ( $opponent > 0 && null !== $team_ids ) {
				// The wanted team and the opponent must be on different sides.
				$pairs = ( $opponent === $away && in_array( $home, $team_ids, true ) ) || ( $opponent === $home && in_array( $away, $team_ids, true ) );
				if ( ! $pairs ) {
					continue;
				}
			}

			$home_score = (int) get_post_meta( $post->ID, 'clanbite_match_home_score', true );
			$away_score = (int) get_post_meta( $post->ID, 'clanbite_match_away_score', true );
			// The winner is the higher score, or the shootout's winner when level: one rule for every place that needs one.
			$winner_side = clanbite_match_winner_side( (int) $post->ID, $home_score, $away_score );
			$decided_in  = clanbite_match_decided_in( (int) $post->ID );
			$side        = '';
			$outcome     = '';
			if ( null !== $team_ids ) {
				$side = in_array( $home, $team_ids, true ) && $home !== $opponent ? 'home' : 'away';
				if ( '' === $winner_side ) {
					$outcome = 'draw';
				} else {
					$outcome = $winner_side === $side ? 'win' : 'loss';
				}
			}

			$results[] = array(
				'id'         => (int) $post->ID,
				'url'        => (string) get_permalink( $post ),
				'time'       => (int) strtotime( (string) get_post_meta( $post->ID, 'clanbite_match_scheduled_at', true ) . ' UTC' ),
				'home_id'    => $home,
				'away_id'    => $away,
				'home'       => (string) clanbite_matches_team_title( $home ),
				'away'       => (string) clanbite_matches_resolve_away_team_title( $post->ID ),
				'home_score' => $home_score,
				'away_score' => $away_score,
				// The points of each set for a sport played as sets (the scores above are then sets won); empty otherwise.
				'sets'       => clanbite_match_set_scores( (int) $post->ID ),
				// `regulation`, `overtime` or `shootout`, and the shootout goals (0 and 0 unless there was one).
				'decided'    => $decided_in['decided'],
				'shootout'   => array(
					'home' => $decided_in['home'],
					'away' => $decided_in['away'],
				),
				'winner'     => $winner_side,
				'side'       => $side,
				'outcome'    => $outcome,
			);
			if ( count( $results ) >= $limit ) {
				break 2;
			}
		}
		$offset += 100;
	} while ( 100 === count( $posts ) && $offset < 2000 );

	/**
	 * Filters finished match results. They are already limited to what the viewer may see.
	 *
	 * @since 1.10.0
	 *
	 * @param array<int, array<string, mixed>> $results Results, newest first.
	 * @param array<string, mixed>             $args    Query arguments.
	 */
	return (array) apply_filters( 'clanbite_matches_results', $results, $args );
}

/**
 * Put league rows in order: by each tiebreaker in turn, then by name.
 *
 * Each key splits the rows into groups that are level on it (best first), and the next key breaks each group up, which is how a table
 * is read. `head_to_head` is a **mini league among the teams still level**: each is ranked by the points it won in matches against the
 * others (never by comparing two teams at a time, which is not a consistent order when three are level).
 *
 * @since 1.16.0
 *
 * @param array<int, array<string, mixed>> $rows  League rows, each with `team_id` and `name`.
 * @param string[]                         $keys  Row columns to rank by, best first (`points`, `difference`...) or `head_to_head`.
 * @param array<int, array<int, int>>      $pairs Points each team won against each opponent: team ID => opponent ID => points.
 * @return array<int, array<string, mixed>> The rows, best first.
 */
function clanbite_matches_order_rows( array $rows, array $keys, array $pairs ): array {
	if ( count( $rows ) < 2 ) {
		return array_values( $rows );
	}
	if ( array() === $keys ) {
		usort( $rows, static fn( array $a, array $b ): int => strcasecmp( (string) $a['name'], (string) $b['name'] ) );

		return array_values( $rows );
	}
	$key    = array_shift( $keys );
	$groups = array();
	foreach ( $rows as $row ) {
		if ( 'head_to_head' === $key ) {
			$others = array_column( $rows, 'team_id' );
			$value  = 0;
			foreach ( $others as $other ) {
				if ( (int) $other !== (int) $row['team_id'] ) {
					$value += (int) ( $pairs[ $row['team_id'] ][ $other ] ?? 0 );
				}
			}
		} else {
			$value = $row[ $key ] ?? 0;
		}
		$groups[ (string) $value ][] = $row;
	}
	uksort( $groups, static fn( string $a, string $b ): int => (float) $b <=> (float) $a );
	$ordered = array();
	foreach ( $groups as $group ) {
		$ordered = array_merge( $ordered, clanbite_matches_order_rows( $group, $keys, $pairs ) );
	}

	return $ordered;
}

/**
 * How many scoring events of some types each side recorded in each of several matches.
 *
 * One query for all of them: it is what lets a league table award a "four tries" bonus without reading every match's timeline. Only
 * official events that were not voided count.
 *
 * @since 1.16.0
 *
 * @param int[]    $match_ids Match post IDs.
 * @param string[] $types     Event type slugs.
 * @return array<int, array<string, array<string, int>>> Match ID => side (`home` or `away`) => type => count.
 */
function clanbite_matches_event_counts( array $match_ids, array $types ): array {
	global $wpdb;

	$match_ids = array_values( array_unique( array_filter( array_map( 'absint', $match_ids ) ) ) );
	$types     = array_values( array_unique( array_filter( array_map( 'sanitize_key', $types ) ) ) );
	if ( array() === $match_ids || array() === $types || ! class_exists( '\\Kernowdev\\Clanbite\\Extensions\\Matches\\Match_Events' ) ) {
		return array();
	}
	$out = array();
	foreach ( array_chunk( $match_ids, 200 ) as $chunk ) {
		$ids  = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
		$kind = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed fragments and placeholder lists only; a live read of the match events table, which stays uncached on purpose so a table never lags the timeline.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT match_id, side, type, COUNT(*) AS n FROM %i WHERE voided = 0 AND authority = 'official' AND match_id IN ( {$ids} ) AND type IN ( {$kind} ) GROUP BY match_id, side, type",
				\Kernowdev\Clanbite\Extensions\Matches\Match_Events::table(),
				...array_merge( $chunk, $types )
			)
		);
		// phpcs:enable
		foreach ( $rows as $row ) {
			if ( in_array( $row->side, array( 'home', 'away' ), true ) ) {
				$out[ (int) $row->match_id ][ $row->side ][ $row->type ] = (int) $row->n;
			}
		}
	}

	return $out;
}

/**
 * Teams ranked by their record.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $args {
 *     Optional.
 *
 *     @type string $source      `record` (default; the wins, losses and draws on each team profile) or `matches` (worked out
 *                               from finished matches the viewer may see).
 *     @type string $rank_by     `points` (default), `winrate` or `wins`.
 *     @type int    $win_points  Points for a win (default 3).
 *     @type int    $draw_points Points for a draw (default 1).
 *     @type int    $loss_points Points for a loss (default 0). For these three, below zero means the sport's own points.
 *     @type int    $min_played  Leave out teams that have played fewer matches (default 1).
 *     @type int    $viewer_id   Person looking. Default: the current user.
 *     @type int    $competition A competition or season term: the table counts only its matches (and is built from finished matches, since the stored record cannot be limited to one).
 * }
 * @return array<int, array{team_id: int, name: string, url: string, played: int, wins: int, draws: int, losses: int, points: int, winrate: int, for: int, against: int, difference: int, bonus: int, detail: bool, position: int}> `for`, `against`, `difference` and `bonus` are filled in only when `detail` is true (the table was built from finished matches).
 */
function clanbite_matches_get_standings( array $args = array() ): array {
	if ( ! post_type_exists( 'clanbite_team' ) ) {
		return array();
	}
	$rank_by = in_array( $args['rank_by'] ?? '', array( 'winrate', 'wins' ), true ) ? $args['rank_by'] : 'points';
	// A value below zero (the block's default) means "use the sport's points".
	$sport = function_exists( 'clanbite_get_active_sport' ) ? clanbite_get_active_sport()['standings'] : array(
		'win'  => 3,
		'draw' => 1,
		'loss' => 0,
	);
	// Bonus points, score tables and tiebreakers need what happened in each match, which the record kept on a team profile cannot give.
	$sport        += array(
		'bonus'           => array(),
		'points_by_score' => array(),
		'tiebreakers'     => array(),
		'columns'         => array(),
	);
	$needs_matches = array() !== $sport['bonus'] || array() !== $sport['points_by_score'] || array() !== $sport['tiebreakers'];
	$use_matches   = 'matches' === ( $args['source'] ?? 'record' ) || $needs_matches || absint( $args['competition'] ?? 0 ) > 0;

	/**
	 * Filters whether the league table is built from finished matches instead of the record kept on each team.
	 *
	 * A sport that uses bonus points, a score table or tiebreakers always asks for it, because those need each match. Return false to keep
	 * the stored record, at the cost of those features.
	 *
	 * @since 1.16.0
	 *
	 * @param bool                 $use_matches Whether to build the table from finished matches.
	 * @param array<string, mixed> $sport       The active sport's standings settings.
	 * @param array<string, mixed> $args        Arguments of the table.
	 */
	$use_matches  = (bool) apply_filters( 'clanbite_matches_standings_use_matches', $use_matches, $sport, $args );
	$from_matches = $use_matches && null !== clanbite_matches() && clanbite_matches_scores_visible();
	// Points the block itself sets (below zero means "use the sport's"); null leaves each match to its own sport.
	$arg_win     = isset( $args['win_points'] ) && (int) $args['win_points'] >= 0 ? (int) $args['win_points'] : null;
	$arg_draw    = isset( $args['draw_points'] ) && (int) $args['draw_points'] >= 0 ? (int) $args['draw_points'] : null;
	$arg_loss    = isset( $args['loss_points'] ) && (int) $args['loss_points'] >= 0 ? (int) $args['loss_points'] : null;
	$win_points  = $arg_win ?? (int) $sport['win'];
	$draw_points = $arg_draw ?? (int) $sport['draw'];
	$loss_points = $arg_loss ?? (int) $sport['loss'];
	$min_played  = isset( $args['min_played'] ) ? max( 0, (int) $args['min_played'] ) : 1;

	$teams = get_posts(
		array(
			'post_type'      => 'clanbite_team',
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => 500,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);

	$records = array();
	$pairs   = array();
	if ( $from_matches ) {
		$results = clanbite_matches_get_results(
			array(
				'limit'         => 2500,
				'for_standings' => true,
				'viewer_id'     => isset( $args['viewer_id'] ) ? absint( $args['viewer_id'] ) : get_current_user_id(),
				'competition'   => absint( $args['competition'] ?? 0 ),
			)
		);
		// Each match is scored by the sport it was played under (it is pinned to it from its first event), not by the sport the site plays
		// now: a club that changes sport keeps last season's table as it was. A match with none follows the site. Points set on the block
		// itself still win, for every match.
		$all_sports = function_exists( 'clanbite_get_sports' ) ? clanbite_get_sports() : array();
		$of_match   = array();
		$rules_for  = static function ( int $match_id ) use ( &$of_match, $all_sports, $sport ): array {
			if ( ! isset( $of_match[ $match_id ] ) ) {
				$slug                  = sanitize_key( (string) get_post_meta( $match_id, 'clanbite_match_sport', true ) );
				$rules                 = isset( $all_sports[ $slug ] ) ? (array) $all_sports[ $slug ]['standings'] : $sport;
				$of_match[ $match_id ] = $rules + array(
					'bonus'           => array(),
					'points_by_score' => array(),
				);
			}

			return $of_match[ $match_id ];
		};
		$events     = array();
		$wanted     = array();
		foreach ( $results as $result ) {
			foreach ( $rules_for( (int) $result['id'] )['bonus'] as $rule ) {
				if ( 'event_count' === $rule['type'] ) {
					$wanted[] = $rule['event'];
				}
			}
		}
		if ( array() !== $wanted ) {
			$events = clanbite_matches_event_counts( array_column( $results, 'id' ), array_values( array_unique( $wanted ) ) );
		}
		foreach ( $results as $result ) {
			$rules = $rules_for( (int) $result['id'] );
			foreach ( array(
				'home' => array( $result['home_score'], $result['away_score'] ),
				'away' => array( $result['away_score'], $result['home_score'] ),
			) as $side => $line ) {
				list( $scored, $conceded ) = $line;
				$diff                      = $scored - $conceded;
				$team_id                   = $result[ $side . '_id' ];
				// How it was decided picks the league points where the sport sets them (win_overtime, loss_shootout...).
				$how = 'regulation' === $result['decided'] ? '' : '_' . $result['decided'];
				if ( '' === $result['winner'] ) {
					$column = 'draws';
					$base   = $arg_draw ?? (int) ( $rules['draw'] ?? 0 );
				} elseif ( $result['winner'] === $side ) {
					$column = 'wins';
					$base   = $arg_win ?? (int) ( $rules[ 'win' . $how ] ?? $rules['win'] ?? 0 );
				} else {
					$column = 'losses';
					$base   = $arg_loss ?? (int) ( $rules[ 'loss' . $how ] ?? $rules['loss'] ?? 0 );
				}
				$earned = $rules['points_by_score'][ $scored . '-' . $conceded ] ?? $base;
				$bonus  = 0;
				foreach ( $rules['bonus'] as $rule ) {
					if ( 'event_count' === $rule['type'] && ( $events[ $result['id'] ][ $side ][ $rule['event'] ] ?? 0 ) >= $rule['min'] ) {
						$bonus += $rule['points'];
					} elseif ( 'loss_margin' === $rule['type'] && $diff < 0 && -$diff <= $rule['max'] ) {
						$bonus += $rule['points'];
					}
				}
				$records[ $team_id ][ $column ] = ( $records[ $team_id ][ $column ] ?? 0 ) + 1;
				$records[ $team_id ]['for']     = ( $records[ $team_id ]['for'] ?? 0 ) + $scored;
				$records[ $team_id ]['against'] = ( $records[ $team_id ]['against'] ?? 0 ) + $conceded;
				$records[ $team_id ]['bonus']   = ( $records[ $team_id ]['bonus'] ?? 0 ) + $bonus;
				$records[ $team_id ]['points']  = ( $records[ $team_id ]['points'] ?? 0 ) + $earned + $bonus;
				// Points won against each opponent, for the head-to-head tiebreaker.
				$opponent_id                       = (int) $result[ ( 'home' === $side ? 'away' : 'home' ) . '_id' ];
				$pairs[ $team_id ][ $opponent_id ] = ( $pairs[ $team_id ][ $opponent_id ] ?? 0 ) + $earned + $bonus;
			}
		}
	}

	$rows = array();
	foreach ( $teams as $team ) {
		$row = array(
			'team_id' => (int) $team->ID,
			'name'    => clanbite_get_team_name( $team, array( 'context' => 'match' ) ),
			'url'     => clanbite_get_team_url( $team, array( 'context' => 'match' ) ),
		);
		foreach ( array( 'wins', 'draws', 'losses' ) as $column ) {
			$row[ $column ] = $from_matches ? (int) ( $records[ $team->ID ][ $column ] ?? 0 ) : max( 0, (int) get_post_meta( $team->ID, 'clanbite_team_' . $column, true ) );
		}
		$row['played'] = $row['wins'] + $row['draws'] + $row['losses'];
		if ( $row['played'] < $min_played ) {
			continue;
		}
		$row['points']  = $from_matches ? (int) ( $records[ $team->ID ]['points'] ?? 0 ) : $row['wins'] * $win_points + $row['draws'] * $draw_points + $row['losses'] * $loss_points;
		$row['winrate'] = $row['played'] > 0 ? (int) round( $row['wins'] / $row['played'] * 100 ) : 0;
		// What each match gave, known only when the table is built from matches (the stored record has no scores).
		$row['for']        = $from_matches ? (int) ( $records[ $team->ID ]['for'] ?? 0 ) : 0;
		$row['against']    = $from_matches ? (int) ( $records[ $team->ID ]['against'] ?? 0 ) : 0;
		$row['difference'] = $row['for'] - $row['against'];
		$row['bonus']      = $from_matches ? (int) ( $records[ $team->ID ]['bonus'] ?? 0 ) : 0;
		$row['detail']     = $from_matches;
		$rows[]            = $row;
	}

	$order = array(
		// Level on points, the sport's own tiebreakers decide before the win rate.
		'points'  => array_values( array_unique( array_merge( array( 'points' ), $from_matches ? $sport['tiebreakers'] : array(), array( 'winrate', 'wins' ) ) ) ),
		'winrate' => array( 'winrate', 'wins', 'points' ),
		'wins'    => array( 'wins', 'winrate', 'points' ),
	)[ $rank_by ];
	$rows  = clanbite_matches_order_rows( $rows, $order, $pairs );
	foreach ( $rows as $index => $row ) {
		$rows[ $index ]['position'] = $index + 1;
	}

	/**
	 * Filters the league standings.
	 *
	 * @since 1.10.0
	 *
	 * @param array<int, array<string, mixed>> $rows Standings, best first.
	 * @param array<string, mixed>             $args Arguments.
	 */
	return (array) apply_filters( 'clanbite_matches_standings', $rows, $args );
}
