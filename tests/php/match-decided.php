<?php
/**
 * How a match was decided (regulation, overtime, shootout): the winner everywhere it is read, the table points, head-to-head as a
 * tiebreaker, and the match clock. Rolled back.
 *
 * Run: php tests/php/match-decided.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Extensions\Matches\Match_Events;
use Kernowdev\Clanbite\Extensions\Matches\Match_Events_View;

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

do_action( 'init' );
$sports = clanbite_get_sports();
$site   = static function ( string $sport ): void {
	update_option( 'clanbite_matches_settings', '' === $sport ? array() : array( 'sport' => $sport ) );
};

// The profiles.
$ok( 'ice hockey can play on and has a shootout, with 3-2-1-0 points', 'Overtime' === $sports['ice-hockey']['overtime']['label'] && true === $sports['ice-hockey']['shootout'] && 3 === $sports['ice-hockey']['standings']['win'] && 2 === $sports['ice-hockey']['standings']['win_overtime'] && 1 === $sports['ice-hockey']['standings']['loss_overtime'] && 1 === $sports['ice-hockey']['standings']['loss_shootout'] );
$ok( 'football has extra time and a shootout, esports neither', 'Extra time' === $sports['football']['overtime']['label'] && true === $sports['football']['shootout'] && null === $sports['esports']['overtime'] && false === $sports['esports']['shootout'] );
$ok( 'a sport that sets no extra points leaves them out', ! isset( $sports['football']['standings']['win_overtime'] ) && isset( $sports['handball']['standings']['tiebreakers'] ) && 'head_to_head' === $sports['handball']['standings']['tiebreakers'][0] );
$norm = clanbite_normalize_sport( 'zzx', array( 'label' => 'X', 'standings' => array( 'tiebreakers' => array( 'for', 'head_to_head', 'nonsense', 'for' ), 'win_overtime' => -3 ) ) );
$ok( 'tiebreakers keep the sport\'s order and drop what is not one, and extra points are never negative', array( 'for', 'head_to_head' ) === $norm['standings']['tiebreakers'] && 0 === $norm['standings']['win_overtime'] );

// The fold.
$ev = static fn( string $type, string $side = '', int $points = 0 ): array => array( 'type' => $type, 'side' => $side, 'points' => $points, 'home_score' => 0, 'away_score' => 0 );
$r  = Match_Events::score( array( $ev( 'score', 'home', 1 ), $ev( 'score', 'away', 1 ) ), $sports['ice-hockey'] );
$ok( 'a match played in regulation has neither key', ! isset( $r['decided'] ) && ! isset( $r['shootout'] ) );
$r = Match_Events::score( array( $ev( 'score', 'home', 1 ), $ev( 'score', 'away', 1 ), $ev( 'overtime_start' ), $ev( 'score', 'home', 1 ) ), $sports['ice-hockey'] );
$ok( 'overtime is recorded, and the goal in it counts: 2 to 1, decided in overtime', 'overtime' === $r['decided'] && 2 === $r['home'] && ! isset( $r['shootout'] ) );
$r = Match_Events::score( array( $ev( 'score', 'home', 1 ), $ev( 'score', 'away', 1 ), $ev( 'overtime_start' ), $ev( 'shootout_goal', 'home' ), $ev( 'shootout_miss', 'away' ), $ev( 'shootout_goal', 'away' ), $ev( 'shootout_goal', 'home' ) ), $sports['ice-hockey'] );
$ok( 'a shootout counts goals, not attempts: 2 to 1, and the scoreboard stays level', 'shootout' === $r['decided'] && array( 'home' => 2, 'away' => 1 ) === $r['shootout'] && 1 === $r['home'] && 1 === $r['away'] );

// One winner, everywhere.
$user  = (int) wp_insert_user( array( 'user_login' => 'zzmd' . wp_rand( 100, 999 ), 'user_pass' => 'x', 'user_email' => 'zzmd' . wp_rand( 100, 999 ) . '@e.invalid' ) );
$team  = static fn( string $n ): int => (int) wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => $n, 'post_status' => 'publish', 'post_author' => $user ) );
$A     = $team( 'zzmd Alpha' );
$B     = $team( 'zzmd Bravo' );
$C     = $team( 'zzmd Charlie' );
$n     = 0;
$match = static function ( int $home, int $away, string $status = 'live', array $extra = array() ) use ( $user, &$n ): int {
	$id = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz decided', 'post_status' => 'publish', 'post_author' => $user ) );
	foreach ( array( 'home_team_id' => $home, 'away_team_id' => $away, 'status' => $status, 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 7200 + ( ++$n ) ) ) + $extra as $k => $v ) {
		update_post_meta( $id, "clanbite_match_$k", $v );
	}

	return $id;
};
$hand = $match( $A, $B, 'finished', array( 'home_score' => 1, 'away_score' => 1, 'decided' => 'shootout', 'shootout_home' => 4, 'shootout_away' => 5 ) );
$ok( 'level on the scoreboard, the shootout decides: away wins 5-4', 'away' === clanbite_match_winner_side( $hand, 1, 1 ) );
$ok( 'the higher score wins whatever the shootout says', 'home' === clanbite_match_winner_side( $hand, 2, 1 ) );
$level = $match( $A, $B, 'finished', array( 'home_score' => 1, 'away_score' => 1 ) );
$ok( 'level with no shootout is a draw', '' === clanbite_match_winner_side( $level, 1, 1 ) );
$tied = $match( $A, $B, 'finished', array( 'home_score' => 1, 'away_score' => 1, 'decided' => 'shootout', 'shootout_home' => 3, 'shootout_away' => 3 ) );
$ok( 'and so is a shootout that is level', '' === clanbite_match_winner_side( $tied, 1, 1 ) );
$stale = $match( $A, $B, 'finished', array( 'home_score' => 1, 'away_score' => 1, 'decided' => 'overtime', 'shootout_home' => 9, 'shootout_away' => 0 ) );
$ok( 'shootout goals left behind on a match not decided by one are ignored', '' === clanbite_match_winner_side( $stale, 1, 1 ) );
$ok( 'decided-in reads regulation, overtime and shootout, and labels them', 'regulation' === clanbite_match_decided_in( $level )['decided'] && '' === clanbite_match_decided_label( $level ) && '4–5 on penalties' === clanbite_match_decided_label( $hand ) && 'After overtime' === clanbite_match_decided_label( $stale ) );

// A real match: ice hockey, level, overtime, then a shootout.
$site( 'ice-hockey' );
$hockey = $match( $A, $B );
$add    = static function ( int $m, string $type, string $side = '' ): void {
	static $seq = 0;
	$event = array( 'type' => $type );
	if ( '' !== $side ) {
		$event['team'] = $side;
	}
	clanbite_matches_add_event( $m, $event, 'official', 'md' . $m . '_' . ( ++$seq ) );
};
$add( $hockey, 'match_start' );
$add( $hockey, 'goal', 'home' );
$add( $hockey, 'goal', 'away' );
$refused = Match_Events::normalize( $hockey, array( 'type' => 'match_end' ), true );
$ok( 'level in a sport with no draws cannot end', is_wp_error( $refused ) && 'tie_not_allowed' === $refused->get_error_code() );
$add( $hockey, 'overtime_start' );
$ok( 'overtime is recorded on the match as it starts', 'overtime' === get_post_meta( $hockey, 'clanbite_match_decided', true ) );
$refused = Match_Events::normalize( $hockey, array( 'type' => 'match_end' ), true );
$ok( 'and level in overtime still cannot end', is_wp_error( $refused ) );
foreach ( array( array( 'shootout_goal', 'home' ), array( 'shootout_miss', 'away' ), array( 'shootout_goal', 'away' ), array( 'shootout_goal', 'home' ) ) as $shot ) {
	$add( $hockey, $shot[0], $shot[1] );
}
$ok( 'the shootout is stored: decided by shootout, 2-1', 'shootout' === get_post_meta( $hockey, 'clanbite_match_decided', true ) && '2' === (string) get_post_meta( $hockey, 'clanbite_match_shootout_home', true ) && '1' === (string) get_post_meta( $hockey, 'clanbite_match_shootout_away', true ) );
$ok( 'with the scoreboard still 1-1', '1' === (string) get_post_meta( $hockey, 'clanbite_match_home_score', true ) && '1' === (string) get_post_meta( $hockey, 'clanbite_match_away_score', true ) );
$ok( 'a shootout win lets a level match end', ! is_wp_error( Match_Events::normalize( $hockey, array( 'type' => 'match_end' ), true ) ) );
// Taking back the last shootout goal makes it level again.
$entries = Match_Events::entries( $hockey, array( Match_Events::AUTHORITY_OFFICIAL ) );
$last    = end( $entries );
Match_Events::void( $hockey, (int) $last['id'], $user );
$ok( 'taking back a shootout goal updates the tally, and level again cannot end', '1' === (string) get_post_meta( $hockey, 'clanbite_match_shootout_home', true ) && is_wp_error( Match_Events::normalize( $hockey, array( 'type' => 'match_end' ), true ) ) );
$recorded = null;
add_action(
	'clanbite_match_result_recorded',
	static function ( $id, $result ) use ( &$recorded, $hockey ): void {
		if ( (int) $id === $hockey ) {
			$recorded = $result;
		}
	},
	20,
	2
);
$add( $hockey, 'shootout_goal', 'home' );
$add( $hockey, 'match_end' );
$ok( 'full time finishes the match', 'finished' === get_post_meta( $hockey, 'clanbite_match_status', true ) );
$ok( 'and the recorded result names the shootout winner, not a draw', $recorded && $A === $recorded['winner_team_id'] && $B === $recorded['loser_team_id'], wp_json_encode( $recorded ) );

// Results rows.
$rows = array();
foreach ( clanbite_matches_get_results( array( 'limit' => 500, 'team_ids' => array( $A ) ) ) as $r ) {
	$rows[ $r['id'] ] = $r;
}
$ok( 'a results row says who won a shootout, how it was decided and the goals', isset( $rows[ $hockey ] ) && 'win' === $rows[ $hockey ]['outcome'] && 'shootout' === $rows[ $hockey ]['decided'] && 'home' === $rows[ $hockey ]['winner'] && 2 === $rows[ $hockey ]['shootout']['home'], wp_json_encode( $rows[ $hockey ] ?? null ) );
$ok( 'and a level match with no shootout is a draw for both', isset( $rows[ $level ] ) && 'draw' === $rows[ $level ]['outcome'] && 'regulation' === $rows[ $level ]['decided'] );

// League points: ice hockey 3-2-1-0. The matches above are set aside so only these three are in the table.
foreach ( array( $hand, $level, $tied, $stale, $hockey ) as $earlier ) {
	update_post_meta( $earlier, 'clanbite_match_status', 'scheduled' );
}
$site( 'ice-hockey' );
$reg  = $match( $A, $B, 'finished', array( 'home_score' => 3, 'away_score' => 1, 'sport' => 'ice-hockey' ) );
$ot   = $match( $A, $C, 'finished', array( 'home_score' => 2, 'away_score' => 1, 'decided' => 'overtime', 'sport' => 'ice-hockey' ) );
$so   = $match( $B, $C, 'finished', array( 'home_score' => 1, 'away_score' => 1, 'decided' => 'shootout', 'shootout_home' => 3, 'shootout_away' => 2, 'sport' => 'ice-hockey' ) );
$points = static function ( array $args = array() ) use ( $A, $B, $C ): array {
	$out = array();
	foreach ( clanbite_matches_get_standings( $args + array( 'min_played' => 0, 'source' => 'matches' ) ) as $row ) {
		if ( in_array( $row['team_id'], array( $A, $B, $C ), true ) ) {
			$out[ $row['team_id'] ] = $row['points'];
		}
	}

	return $out;
};
$got = $points();
$ok( 'a regulation win is 3, an overtime win 2 and loss 1, a shootout win 2 and loss 1, a regulation loss 0: Alphas 5, Bravos 2, Charlies 2', array( $A => 5, $B => 2, $C => 2 ) === $got, wp_json_encode( $got ) );
$got = $points( array( 'win_points' => 3, 'loss_points' => 0 ) );
$ok( 'points set on the block itself apply to every match whatever decided it', array( $A => 6, $B => 3, $C => 0 ) === $got, wp_json_encode( $got ) );

// Head to head. Basketball has it first (win 2, loss 1); football does not (win 3, loss 0, then goal difference).
$P = $team( 'zzmd P' );
$Q = $team( 'zzmd Q' );
$R = $team( 'zzmd R' );
$S = $team( 'zzmd S' );
$match( $Q, $P, 'finished', array( 'home_score' => 70, 'away_score' => 69 ) ); // Q beat P by one.
$match( $P, $R, 'finished', array( 'home_score' => 100, 'away_score' => 50 ) ); // P beat R by fifty.
$match( $S, $Q, 'finished', array( 'home_score' => 60, 'away_score' => 50 ) ); // S beat Q by ten.
$order = static function () use ( $P, $Q ): array {
	$ids = array_column( clanbite_matches_get_standings( array( 'min_played' => 0, 'source' => 'matches' ) ), 'team_id' );

	return array( array_search( $P, $ids, true ), array_search( $Q, $ids, true ) );
};
$site( 'football' );
list( $p_pos, $q_pos ) = $order();
$ok( 'football, level on points, goes by goal difference: P (+49) is above Q (-9)', $p_pos < $q_pos );
$site( 'basketball' );
list( $p_pos, $q_pos ) = $order();
$ok( 'basketball puts head-to-head first: Q beat P, so Q is above P despite the difference', $q_pos < $p_pos );

// A three-way tie with a cycle falls through to the next tiebreaker, and does not depend on the order teams are listed in.
$X = $team( 'zzmd X' );
$Y = $team( 'zzmd Y' );
$Z = $team( 'zzmd Z' );
$match( $X, $Y, 'finished', array( 'home_score' => 10, 'away_score' => 9 ) );
$match( $Y, $Z, 'finished', array( 'home_score' => 20, 'away_score' => 10 ) );
$match( $Z, $X, 'finished', array( 'home_score' => 40, 'away_score' => 10 ) );
$ids = array_column( clanbite_matches_get_standings( array( 'min_played' => 0, 'source' => 'matches' ) ), 'team_id' );
$ok( 'a cycle (X beat Y, Y beat Z, Z beat X) is level in the mini league and falls to the points difference: Z, then Y, then X', array_search( $Z, $ids, true ) < array_search( $Y, $ids, true ) && array_search( $Y, $ids, true ) < array_search( $X, $ids, true ), implode( ',', array_slice( $ids, 0, 12 ) ) );
$site( '' );

// The clock.
$at  = static fn( int $offset ): string => gmdate( 'Y-m-d H:i:s', 1800000000 + $offset );
$cl  = static fn( string $type, int $offset, int $period = 0 ): array => array( 'type' => $type, 'period' => $period, 'created_gmt' => $at( $offset ) );
$now = 1800000000;
$ok( 'a match not started has no time', array( 'seconds' => 0, 'running' => false, 'started' => false, 'period' => 0 ) === Match_Events::clock( array(), $now ) );
$run = Match_Events::clock( array( $cl( 'match_start', 0 ) ), $now + 754 );
$ok( 'a started match is running: 12:34 at 754 seconds', 754 === $run['seconds'] && true === $run['running'] && true === $run['started'] && '12:34' === clanbite_format_match_clock( $run['seconds'] ) );
$run = Match_Events::clock( array( $cl( 'match_start', 0 ), $cl( 'pause', 600 ), $cl( 'resume', 900 ) ), $now + 1200 );
$ok( 'a pause stops it: 600 before, 300 since resuming', 900 === $run['seconds'] && true === $run['running'] );
$run = Match_Events::clock( array( $cl( 'match_start', 0 ), $cl( 'pause', 600 ) ), $now + 5000 );
$ok( 'and while paused it does not move however long ago', 600 === $run['seconds'] && false === $run['running'] );
$run = Match_Events::clock( array( $cl( 'match_start', 0 ), $cl( 'period_end', 2700, 1 ), $cl( 'resume', 3600 ) ), $now + 3700 );
$ok( 'the end of a period stops it until play resumes (45:00 + 1:40) and names the period', 2800 === $run['seconds'] && 1 === $run['period'] );
$run = Match_Events::clock( array( $cl( 'match_start', 0 ), $cl( 'match_end', 5400 ) ), $now + 9999 );
$ok( 'full time stops it for good', 5400 === $run['seconds'] && false === $run['running'] );
$ok( 'an hour of match time reads 1:05:09', '1:05:09' === clanbite_format_match_clock( 3909 ) && '00:00' === clanbite_format_match_clock( -4 ) );
$run = Match_Events::clock( array( $cl( 'match_start', 0 ), $cl( 'match_start', 100 ) ), $now + 200 );
$ok( 'a second start while running does not restart it', 200 === $run['seconds'] );

// The view has a clock for a timed sport only.
$site( 'football' );
$f = $match( $A, $B );
$add( $f, 'match_start' );
$view = Match_Events_View::view( $f, 0 );
$ok( 'a timed sport\'s view carries the clock', isset( $view['clock'] ) && true === $view['clock']['running'] && '' !== $view['clock']['text'] );
$site( '' );
$e = $match( $A, $B );
$add( $e, 'match_start' );
$ok( 'esports has none, as before', ! isset( Match_Events_View::view( $e, 0 )['clock'] ) && ! isset( Match_Events_View::view( $e, 0 )['decided'] ) );

exit( $t->finish() );
