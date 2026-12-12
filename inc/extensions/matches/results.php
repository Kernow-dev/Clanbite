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
 *     @type int        $limit       How many (1–500, default 10).
 * }
 * @return array<int, array{id: int, url: string, time: int, home_id: int, away_id: int, home: string, away: string, home_score: int, away_score: int, side: string, outcome: string}>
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
	$limit     = max( 1, min( 500, (int) ( $args['limit'] ?? 10 ) ) );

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
		// phpcs:disable WordPress.DB.SlowDBQuery -- Matches are filtered by status and team, ordered by their scheduled time.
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
			$side       = '';
			$outcome    = '';
			if ( null !== $team_ids ) {
				$side = in_array( $home, $team_ids, true ) && $home !== $opponent ? 'home' : 'away';
				$diff = 'home' === $side ? $home_score - $away_score : $away_score - $home_score;
				if ( 0 === $diff ) {
					$outcome = 'draw';
				} else {
					$outcome = $diff > 0 ? 'win' : 'loss';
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
 * }
 * @return array<int, array{team_id: int, name: string, url: string, played: int, wins: int, draws: int, losses: int, points: int, winrate: int, position: int}>
 */
function clanbite_matches_get_standings( array $args = array() ): array {
	if ( ! post_type_exists( 'clanbite_team' ) ) {
		return array();
	}
	$from_matches = 'matches' === ( $args['source'] ?? 'record' ) && null !== clanbite_matches() && clanbite_matches_scores_visible();
	$rank_by      = in_array( $args['rank_by'] ?? '', array( 'winrate', 'wins' ), true ) ? $args['rank_by'] : 'points';
	// A value below zero (the block's default) means "use the sport's points".
	$sport       = function_exists( 'clanbite_get_active_sport' ) ? clanbite_get_active_sport()['standings'] : array(
		'win'  => 3,
		'draw' => 1,
		'loss' => 0,
	);
	$win_points  = isset( $args['win_points'] ) && (int) $args['win_points'] >= 0 ? (int) $args['win_points'] : (int) $sport['win'];
	$draw_points = isset( $args['draw_points'] ) && (int) $args['draw_points'] >= 0 ? (int) $args['draw_points'] : (int) $sport['draw'];
	$loss_points = isset( $args['loss_points'] ) && (int) $args['loss_points'] >= 0 ? (int) $args['loss_points'] : (int) $sport['loss'];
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
	if ( $from_matches ) {
		$results = clanbite_matches_get_results(
			array(
				'limit'     => 500,
				'viewer_id' => isset( $args['viewer_id'] ) ? absint( $args['viewer_id'] ) : get_current_user_id(),
			)
		);
		foreach ( $results as $result ) {
			foreach ( array(
				'home' => $result['home_score'] - $result['away_score'],
				'away' => $result['away_score'] - $result['home_score'],
			) as $side => $diff ) {
				$team_id = $result[ $side . '_id' ];
				if ( 0 === $diff ) {
					$column = 'draws';
				} else {
					$column = $diff > 0 ? 'wins' : 'losses';
				}
				$records[ $team_id ][ $column ] = ( $records[ $team_id ][ $column ] ?? 0 ) + 1;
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
		$row['points']  = $row['wins'] * $win_points + $row['draws'] * $draw_points + $row['losses'] * $loss_points;
		$row['winrate'] = $row['played'] > 0 ? (int) round( $row['wins'] / $row['played'] * 100 ) : 0;
		$rows[]         = $row;
	}

	$order = array(
		'points'  => array( 'points', 'winrate', 'wins' ),
		'winrate' => array( 'winrate', 'wins', 'points' ),
		'wins'    => array( 'wins', 'winrate', 'points' ),
	)[ $rank_by ];
	usort(
		$rows,
		static function ( array $a, array $b ) use ( $order ): int {
			foreach ( $order as $column ) {
				if ( $a[ $column ] !== $b[ $column ] ) {
					return $b[ $column ] <=> $a[ $column ];
				}
			}

			return strcasecmp( $a['name'], $b['name'] );
		}
	);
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
