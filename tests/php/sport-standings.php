<?php
/**
 * League tables built from finished matches: bonus points, score tables, tiebreakers, points for and against, and that a table for the
 * built-in esports sport is exactly what it was. Rolled back.
 *
 * Run: php tests/php/sport-standings.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Extensions\Matches\Match_Events;

global $wpdb;
Match_Events::create_table();
$wpdb->query( 'SET autocommit=0' );
$wpdb->query( 'START TRANSACTION' );
$t->cleanup(
	static function () use ( $wpdb ): void {
		$wpdb->query( 'ROLLBACK' );
		$wpdb->query( 'SET autocommit=1' );
		wp_cache_flush();
	}
);
$ok = static fn( ...$a ) => $t->ok( ...$a );

// An add-on's sport with a score table, registered before the first read as an add-on would.
add_action(
	'clanbite_register_sports',
	static function (): void {
		clanbite_register_sport(
			'zzscore',
			array(
				'label'     => 'Score table',
				'actions'   => array( array( 'type' => 'zz_pt', 'label' => 'Point', 'kind' => 'score', 'points' => 1, 'primary' => true ) ),
				'standings' => array(
					'win'             => 2,
					'draw'            => 0,
					'loss'            => 0,
					'points_by_score' => array( '3-0' => 3, '3-1' => 3, '3-2' => 2, '2-3' => 1, 'nonsense' => 9, '1-3' => 0 ),
				),
				'draws'     => false,
			)
		);
	}
);

$user = (int) wp_insert_user( array( 'user_login' => 'zzst' . wp_rand( 100, 999 ), 'user_pass' => 'x', 'user_email' => 'zzst' . wp_rand( 100, 999 ) . '@e.invalid' ) );
$team = static fn( string $n ): int => (int) wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => $n, 'post_status' => 'publish', 'post_author' => $user ) );
$A    = $team( 'zzst Alpha' );
$B    = $team( 'zzst Bravo' );
$C    = $team( 'zzst Charlie' );
$D    = $team( 'zzst Delta' );
$E    = $team( 'zzst Echo' );
$F    = $team( 'zzst Foxtrot' );
$n    = 0;
$make = static function ( int $home, int $away, array $taps, array $scores = array(), bool $finish = true ) use ( $user, &$n ): int {
	$id = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz table', 'post_status' => 'publish', 'post_author' => $user ) );
	foreach ( array( 'home_team_id' => $home, 'away_team_id' => $away, 'status' => 'live', 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 7200 + $n ) ) as $k => $v ) {
		update_post_meta( $id, "clanbite_match_$k", $v );
	}
	++$n;
	foreach ( $taps as $i => $tap ) {
		clanbite_matches_add_event( $id, array( 'type' => $tap[0], 'team' => $tap[1] ), 'official', "st{$id}_{$i}" );
	}
	if ( array() !== $scores ) {
		update_post_meta( $id, 'clanbite_match_home_score', $scores[0] );
		update_post_meta( $id, 'clanbite_match_away_score', $scores[1] );
	}
	if ( $finish ) {
		update_post_meta( $id, 'clanbite_match_status', 'finished' );
	}

	return $id;
};
$rows_of = static function ( array $rows ): array {
	$by = array();
	foreach ( $rows as $r ) {
		$by[ $r['team_id'] ] = $r;
	}

	return $by;
};
$taps = static function ( string $type, string $side, int $times ): array {
	return array_fill( 0, $times, array( $type, $side ) );
};

// Rugby union: 4 league points for a win, 2 for a draw, a bonus for four tries and for losing by seven or less.
update_option( 'clanbite_matches_settings', array( 'sport' => 'rugby-union' ) );
do_action( 'init' );
$m1 = $make( $A, $B, array_merge( $taps( 'try', 'home', 5 ), $taps( 'conversion', 'home', 5 ), $taps( 'penalty_goal', 'away', 10 ) ) ); // 35 to 30: A five tries, B loses by five.
$m2 = $make( $B, $C, array(), array( 20, 0 ) ); // B wins with no timeline.
$m3 = $make( $A, $C, array_merge( $taps( 'penalty_goal', 'home', 3 ), array( array( 'drop_goal', 'home' ) ), $taps( 'penalty_goal', 'away', 3 ), array( array( 'drop_goal', 'away' ) ) ) ); // 12 each.
$ok( 'the scores came from the sport\'s own points', '35' === (string) get_post_meta( $m1, 'clanbite_match_home_score', true ) && '30' === (string) get_post_meta( $m1, 'clanbite_match_away_score', true ) && '12' === (string) get_post_meta( $m3, 'clanbite_match_home_score', true ) );
$rows = $rows_of( clanbite_matches_get_standings( array( 'min_played' => 1 ) ) );
$ok( 'a sport with bonus points builds its table from matches, without being asked', ! empty( $rows[ $A ]['detail'] ) && ! empty( $rows[ $B ]['detail'] ) );
$ok( 'Alpha: a win (4) with the try bonus (1) and a draw (2) is 7', 7 === $rows[ $A ]['points'] && 1 === $rows[ $A ]['bonus'], wp_json_encode( $rows[ $A ] ) );
$ok( 'Bravo: a win (4) and a losing bonus for five points (1) is 5', 5 === $rows[ $B ]['points'] && 1 === $rows[ $B ]['bonus'], wp_json_encode( $rows[ $B ] ) );
$ok( 'Charlie: a heavy loss earns nothing, a draw 2', 2 === $rows[ $C ]['points'] && 0 === $rows[ $C ]['bonus'], wp_json_encode( $rows[ $C ] ) );
$ok( 'points for, against and difference are added up', 47 === $rows[ $A ]['for'] && 42 === $rows[ $A ]['against'] && 5 === $rows[ $A ]['difference'] && 50 === $rows[ $B ]['for'] && 35 === $rows[ $B ]['against'], wp_json_encode( array( $rows[ $A ], $rows[ $B ] ) ) );
$ok( 'record columns are right', 1 === $rows[ $A ]['wins'] && 1 === $rows[ $A ]['draws'] && 0 === $rows[ $A ]['losses'] && 2 === $rows[ $A ]['played'] );
$ordered = array_column( clanbite_matches_get_standings( array( 'min_played' => 1 ) ), 'team_id' );
$at = static fn( int $id ): int => (int) array_search( $id, $ordered, true );
$ok( 'and the table is in order: Alpha, Bravo, Charlie', $at( $A ) < $at( $B ) && $at( $B ) < $at( $C ), implode( ',', $ordered ) );

// The same four tries, one voided, are only three: no bonus, and the count says so.
$m4     = $make( $E, $F, array_merge( $taps( 'try', 'home', 4 ), array( array( 'conversion', 'home' ) ) ), array(), false );
$counts = clanbite_matches_event_counts( array( $m4, $m1 ), array( 'try', 'conversion' ) );
$ok( 'tries are counted per match and side in one go', 4 === ( $counts[ $m4 ]['home']['try'] ?? 0 ) && 5 === ( $counts[ $m1 ]['home']['try'] ?? 0 ) && 1 === ( $counts[ $m4 ]['home']['conversion'] ?? 0 ) && empty( $counts[ $m4 ]['away'] ) );
$first  = Match_Events::entries( $m4, array( Match_Events::AUTHORITY_OFFICIAL ) )[0]['id'];
$voided = Match_Events::void( $m4, (int) $first, $user ); // While the match is live, as a scorer would.
$ok( 'a try can be taken back while the match is live', true === $voided, is_wp_error( $voided ) ? $voided->get_error_code() : '' );
update_post_meta( $m4, 'clanbite_match_status', 'finished' );
$counts = clanbite_matches_event_counts( array( $m4 ), array( 'try' ) );
$ok( 'a voided try is not counted', 3 === ( $counts[ $m4 ]['home']['try'] ?? 0 ) );
$ok( 'nothing is asked of the database with nothing to count', array() === clanbite_matches_event_counts( array(), array( 'try' ) ) && array() === clanbite_matches_event_counts( array( $m4 ), array() ) );
$rows = $rows_of( clanbite_matches_get_standings( array( 'min_played' => 1 ) ) );
$ok( 'so Echo, who scored three tries, gets no bonus, but still has its score', 0 === $rows[ $E ]['bonus'] && 0 === $rows[ $F ]['bonus'] );

// The block: the columns a sport has appear on their own, and only over match detail.
$render = static function ( array $attrs ): string {
	$blocks = parse_blocks( '<!-- wp:clanbite/league-table ' . wp_json_encode( $attrs + array( 'minPlayed' => 1, 'limit' => 50 ) ) . ' /-->' );

	return ( new WP_Block( $blocks[0] ) )->render();
};
$heads = static function ( string $html ): array {
	preg_match_all( '/<abbr title="([^"]+)">/', $html, $m );

	return $m[1];
};
$html = $render( array() );
$ok( 'a rugby table shows points for, against, difference and bonus by itself', array( 'Points for', 'Points against', 'Points difference', 'Bonus points' ) === array_values( array_intersect( $heads( $html ), array( 'Points for', 'Points against', 'Points difference', 'Bonus points' ) ) ), implode( ',', $heads( $html ) ) );
$ok( 'and, as a rugby table reads, the win rate is left out and the points come last', ! in_array( 'Win rate', $heads( $html ), true ) && array_search( 'Bonus points', $heads( $html ), true ) < array_search( 'Points', $heads( $html ), true ) && array_search( 'Lost', $heads( $html ), true ) < array_search( 'Points for', $heads( $html ), true ), implode( ',', $heads( $html ) ) );
$ok( 'unless the block asks for the win rate', in_array( 'Win rate', $heads( $render( array( 'winRateColumn' => 'show' ) ) ), true ) );
$ok( 'and showWinRate off still hides it whatever else is set', ! in_array( 'Win rate', $heads( $render( array( 'showWinRate' => false, 'winRateColumn' => 'show' ) ) ), true ) );
$ok( 'and a positive difference has its sign', false !== strpos( $html, '>+5<' ) );
$ok( 'a column can be hidden', ! in_array( 'Bonus points', $heads( $render( array( 'bonusColumn' => 'hide' ) ) ), true ) );
update_option( 'clanbite_matches_settings', array( 'sport' => 'football' ) );
$ok( 'football has no bonus column, but shows the goals', ! in_array( 'Bonus points', $heads( $render( array() ) ), true ) && in_array( 'Points difference', $heads( $render( array() ) ), true ) );
$ok( 'unless the block asks for it', in_array( 'Bonus points', $heads( $render( array( 'bonusColumn' => 'show' ) ) ), true ) );
update_option( 'clanbite_matches_settings', array() );
// A team with a stored record, so the esports table has a row to show: without one the table is empty and has no headings at all.
$stored = $team( 'zzst Mike' );
update_post_meta( $stored, 'clanbite_team_wins', 2 );
update_post_meta( $stored, 'clanbite_team_losses', 1 );
$ok( 'esports keeps its win rate', in_array( 'Win rate', $heads( $render( array() ) ), true ) );
$ok( 'esports shows none of them, as it always did, from a table that has rows', in_array( 'Played', $heads( $render( array() ) ), true ) && array() === array_intersect( $heads( $render( array() ) ), array( 'Points for', 'Points against', 'Points difference', 'Bonus points' ) ) );
$ok( 'and asking for them over a stored record shows none (they would all read 0)', array() === array_intersect( $heads( $render( array( 'forColumn' => 'show', 'bonusColumn' => 'show' ) ) ), array( 'Points for', 'Bonus points' ) ) );
update_option( 'clanbite_matches_settings', array( 'sport' => 'rugby-union' ) );

// The hidden-scores setting hides what the table is built from, so there is no detail to show.
update_option( 'clanbite_matches_settings', array( 'sport' => 'rugby-union', 'show_scores' => 0 ) );
$hidden = clanbite_matches_get_standings( array( 'min_played' => 0 ) );
$ok( 'with scores hidden, the table does not build from matches or leak points for and against', array() === array_filter( $hidden, static fn( array $r ): bool => ! empty( $r['detail'] ) || $r['for'] > 0 ) );
update_option( 'clanbite_matches_settings', array( 'sport' => 'rugby-union' ) );
add_filter( 'clanbite_matches_standings_use_matches', '__return_false' );
$kept = $rows_of( clanbite_matches_get_standings( array( 'min_played' => 0 ) ) );
$ok( 'and the filter can keep the stored record instead', empty( $kept[ $A ]['detail'] ) );
remove_filter( 'clanbite_matches_standings_use_matches', '__return_false' );

// Football: level on points, goal difference then goals scored decide.
update_option( 'clanbite_matches_settings', array( 'sport' => 'football' ) );
$G = $team( 'zzst Golf' );
$H = $team( 'zzst Hotel' );
$I = $team( 'zzst India' );
$J = $team( 'zzst Juliet' );
$make( $G, $H, array(), array( 2, 0 ) );
$make( $I, $J, array(), array( 1, 0 ) );
$all = clanbite_matches_get_standings( array( 'min_played' => 1 ) );
$ids = array_column( $all, 'team_id' );
$pos = static fn( int $id ): int => (int) array_search( $id, $ids, true );
$ok( 'Golf and India are level on 3 points', 3 === $rows_of( $all )[ $G ]['points'] && 3 === $rows_of( $all )[ $I ]['points'] );
$ok( 'goal difference puts Golf (+2) above India (+1), though India sorts first by name', $pos( $G ) < $pos( $I ) );

// A score table replaces win and loss points for the scores it names.
update_option( 'clanbite_matches_settings', array( 'sport' => 'zzscore' ) );
$K = $team( 'zzst Kilo' );
$L = $team( 'zzst Lima' );
$make( $K, $L, array(), array( 3, 2 ) ); // 2 to the winner, 1 to the loser.
$make( $K, $L, array(), array( 3, 0 ) ); // 3 to the winner, 0 to the loser.
$make( $L, $K, array(), array( 2, 2 ) ); // Not in the table: a draw earns the sport's draw points, 0.
$rows = $rows_of( clanbite_matches_get_standings( array( 'min_played' => 1 ) ) );
$ok( 'a score table gives 2 + 3 + 0 to Kilo and 1 + 0 + 0 to Lima', 5 === $rows[ $K ]['points'] && 1 === $rows[ $L ]['points'], wp_json_encode( array( $rows[ $K ]['points'], $rows[ $L ]['points'] ) ) );
$ok( 'and a malformed line in the table is dropped', array( '3-0', '3-1', '3-2', '2-3', '1-3' ) === array_keys( clanbite_get_sports()['zzscore']['standings']['points_by_score'] ) );

// The built-in sport: the table is exactly what it was.
update_option( 'clanbite_matches_settings', array() );
$rows = $rows_of( clanbite_matches_get_standings( array( 'min_played' => 1 ) ) );
$ok( 'esports with the stored record: 2 wins and a loss is 6 points, with no detail', 6 === $rows[ $stored ]['points'] && empty( $rows[ $stored ]['detail'] ) && 0 === $rows[ $stored ]['for'] );
$rows = $rows_of( clanbite_matches_get_standings( array( 'min_played' => 1, 'source' => 'matches' ) ) );
$ok( 'esports from matches: 3 for a win, 1 for a draw, no bonus (two wins and a draw is 7)', ! empty( $rows[ $K ]['detail'] ) && 7 === $rows[ $K ]['points'] && 0 === $rows[ $K ]['bonus'], wp_json_encode( $rows[ $K ] ) );
$old = clanbite_get_active_sport()['standings'];
$ok( 'the built-in sport has no bonus, table or tiebreakers', array() === $old['bonus'] && array() === $old['points_by_score'] && array() === $old['tiebreakers'] );

exit( $t->finish() );
