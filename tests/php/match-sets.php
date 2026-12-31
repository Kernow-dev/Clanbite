<?php
/**
 * Sports played as sets (volleyball, badminton, tennis...): how points make a set, a set makes a match, what is stored and shown, and
 * that a running-score sport adds up exactly as before. Rolled back.
 *
 * Run: php tests/php/match-sets.php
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

// What a profile may say about sets.
clanbite_register_sport( 'zzodd', array( 'label' => 'Odd', 'scoring' => array( 'type' => 'sets', 'best_of' => 4, 'points' => 10, 'cap' => 5, 'win_by' => 9 ), 'draws' => true ) );
$odd = clanbite_normalize_sport( 'zzodd', array( 'label' => 'Odd', 'scoring' => array( 'type' => 'sets', 'best_of' => 4, 'points' => 10, 'cap' => 5, 'win_by' => 9 ), 'draws' => true ) );
$ok( 'a best of four becomes a best of five, so there is always a winner', 5 === $odd['scoring']['best_of'] );
$ok( 'a cap below the points to win is ignored, and win-by is limited', 0 === $odd['scoring']['cap'] && 5 === $odd['scoring']['win_by'] );
$ok( 'a sport played as sets never allows a draw, whatever it says', false === $odd['draws'] );
$ok( 'no scoring means one running score', 'running' === $sports['football']['scoring']['type'] && 'running' === $sports['esports']['scoring']['type'] );
foreach ( array( 'volleyball', 'beach-volleyball', 'badminton', 'table-tennis', 'squash', 'pickleball', 'tennis', 'padel' ) as $slug ) {
	$ok( "$slug is played as sets", isset( $sports[ $slug ] ) && 'sets' === $sports[ $slug ]['scoring']['type'] && false === $sports[ $slug ]['draws'] );
}

// The fold, from a list of events. Points are played one at a time, alternating, as in a real rally: giving one side all of its points
// first would simply close the set at 25-0.
$tap   = static function ( string $type, string $side, int $times = 1, int $points = 1 ): array {
	return array_fill( 0, $times, array( 'type' => $type, 'side' => $side, 'points' => $points, 'home_score' => 0, 'away_score' => 0 ) );
};
$rally = static function ( string $type, int $home, int $away ) use ( $tap ): array {
	$events = array();
	for ( $i = 0; $i < min( $home, $away ); $i++ ) {
		$events = array_merge( $events, $tap( $type, 'home' ), $tap( $type, 'away' ) );
	}

	return array_merge( $events, $tap( $type, $home > $away ? 'home' : 'away', abs( $home - $away ) ) );
};
$play  = static function ( array $profile, array ...$groups ) {
	return Match_Events::score( array_merge( ...$groups ), $profile );
};
$vb    = $sports['volleyball'];
$none  = array( 'home' => 0, 'away' => 0 );

$r = $play( $vb, $rally( 'point', 24, 23 ) );
$ok( 'a set is not won until the points are in', 0 === $r['home'] && array() === $r['sets'] && array( 'home' => 24, 'away' => 23 ) === $r['current'] );
$r = $play( $vb, $rally( 'point', 25, 23 ) );
$ok( '25-23 wins a set', 1 === $r['home'] && array( array( 25, 23 ) ) === $r['sets'] && $none === $r['current'] );
$r = $play( $vb, $rally( 'point', 25, 24 ) );
$ok( '25-24 does not: a set must be won by two', 0 === $r['home'] && array() === $r['sets'] && array( 'home' => 25, 'away' => 24 ) === $r['current'] );
$r = $play( $vb, $rally( 'point', 26, 24 ) );
$ok( 'and 26-24 does', 1 === $r['home'] && array( array( 26, 24 ) ) === $r['sets'] );
$r = $play( $vb, $rally( 'point', 25, 20 ), $rally( 'point', 25, 22 ), $rally( 'point', 25, 18 ) );
$ok( 'three sets to nil wins a best of five, and the match is decided', 3 === $r['home'] && 0 === $r['away'] && true === $r['won'] && 'home' === $r['winner'] && 3 === count( $r['sets'] ) );
$r = $play( $vb, $rally( 'point', 25, 20 ), $rally( 'point', 20, 25 ), $rally( 'point', 25, 20 ), $rally( 'point', 20, 25 ), $rally( 'point', 15, 13 ) );
$ok( 'the deciding set is played to 15, not 25', 3 === $r['home'] && 2 === $r['away'] && array( 15, 13 ) === $r['sets'][4] && true === $r['won'], wp_json_encode( $r['sets'] ) );
$r = $play( $vb, $rally( 'point', 25, 20 ), $rally( 'point', 20, 25 ), $rally( 'point', 25, 20 ), $rally( 'point', 20, 25 ), $rally( 'point', 14, 13 ) );
$ok( 'and 14-13 in it is not yet a win', false === $r['won'] && 4 === count( $r['sets'] ) && array( 'home' => 14, 'away' => 13 ) === $r['current'] );
$r = $play( $vb, $rally( 'point', 25, 10 ), $rally( 'point', 25, 10 ), $rally( 'point', 25, 10 ), $tap( 'point', 'away', 5 ) );
$ok( 'points after the match is won change nothing', 3 === $r['home'] && 0 === $r['away'] && $none === $r['current'] && 3 === count( $r['sets'] ) );
$r = $play( $vb, $tap( 'point', 'home', 3 ), $tap( 'point', 'home', 1, -1 ), $tap( 'point', 'away', 1, -1 ) );
$ok( 'a correction (-1) lowers the set in play, and never below zero', array( 'home' => 2, 'away' => 0 ) === $r['current'] && array() === $r['sets'] );

$bad = $sports['badminton'];
$r   = $play( $bad, $rally( 'point', 29, 29 ) );
$ok( 'badminton: 29-29 is still level', array() === $r['sets'] && array( 'home' => 29, 'away' => 29 ) === $r['current'] );
$r = $play( $bad, $rally( 'point', 30, 29 ) );
$ok( 'badminton: at 29-29 the next point wins the game, 30-29', array( array( 30, 29 ) ) === $r['sets'] && 1 === $r['home'] && $none === $r['current'] );
$r = $play( $bad, $rally( 'point', 21, 19 ) );
$ok( 'badminton: 21-19 is a game, won by two', array( array( 21, 19 ) ) === $r['sets'] && 1 === $r['home'] );
$r = $play( $bad, $rally( 'point', 21, 20 ) );
$ok( 'badminton: 21-20 is not', array() === $r['sets'] );

$ten = $sports['tennis'];
$r   = $play( $ten, $rally( 'game', 6, 5 ) );
$ok( 'tennis: 6-5 is not a set', 0 === $r['home'] && array() === $r['sets'] );
$r = $play( $ten, $rally( 'game', 7, 5 ) );
$ok( 'tennis: 7-5 is', array( array( 7, 5 ) ) === $r['sets'] );
$r = $play( $ten, $rally( 'game', 7, 6 ) );
$ok( 'tennis: a tiebreak set is won 7-6', array( array( 7, 6 ) ) === $r['sets'] && 1 === $r['home'] );
$r = $play( $ten, $rally( 'game', 6, 4 ), $rally( 'game', 6, 3 ) );
$ok( 'tennis: the best of three is over after two sets', true === $r['won'] && 2 === $r['home'] );
$r = $play( $ten, $rally( 'game', 6, 4 ), $rally( 'game', 3, 6 ) );
$ok( 'tennis: one set each, so play on', false === $r['won'] && 1 === $r['home'] && 1 === $r['away'] );

// Tennis and padel by the point: points make a game, games make a set.
$ten  = $sports['tennis'];
$pad  = $sports['padel'];
$call = static fn( array $r, array $profile ): string => implode( '-', Match_Events::game_text( $r, $profile['scoring'] ) );
$pts  = static function ( string $side, int $n ) use ( $tap ): array {
	return $tap( 'point', $side, $n );
};
$r = $play( $ten, $pts( 'home', 1 ) );
$ok( 'a tennis point is called 15-0', '15-0' === $call( $r, $ten ) && array( 'home' => 0, 'away' => 0 ) === $r['current'] );
$r = $play( $ten, $pts( 'home', 2 ), $pts( 'away', 1 ) );
$ok( '30-15', '30-15' === $call( $r, $ten ) );
$r = $play( $ten, $pts( 'home', 3 ), $pts( 'away', 2 ) );
$ok( '40-30', '40-30' === $call( $r, $ten ) );
$r = $play( $ten, $pts( 'home', 4 ) );
$ok( 'four straight points win a game, and the next game starts at love', array( 'home' => 1, 'away' => 0 ) === $r['current'] && '0-0' === $call( $r, $ten ) );
$r = $play( $ten, $pts( 'home', 3 ), $pts( 'away', 3 ) );
$ok( 'three each is deuce', 'Deuce-Deuce' === $call( $r, $ten ) );
$r = $play( $ten, $pts( 'home', 3 ), $pts( 'away', 3 ), $pts( 'home', 1 ) );
$ok( 'a point from deuce is advantage', 'Ad-40' === $call( $r, $ten ) && array( 'home' => 0, 'away' => 0 ) === $r['current'] );
$r = $play( $ten, $pts( 'home', 3 ), $pts( 'away', 3 ), $pts( 'home', 1 ), $pts( 'away', 1 ) );
$ok( 'and a point back is deuce again, not a game', 'Deuce-Deuce' === $call( $r, $ten ) );
$r = $play( $ten, $pts( 'home', 3 ), $pts( 'away', 3 ), $pts( 'home', 2 ) );
$ok( 'two clear points from deuce win the game', array( 'home' => 1, 'away' => 0 ) === $r['current'] );
$r = $play( $pad, $pts( 'home', 3 ), $pts( 'away', 3 ), $pts( 'home', 1 ) );
$ok( 'padel plays the golden point: at 40 all the next point wins the game', array( 'home' => 1, 'away' => 0 ) === $r['current'] && '0-0' === $call( $r, $pad ) );
$r = $play( $pad, $pts( 'home', 3 ), $pts( 'away', 3 ) );
$ok( 'and calls 40 all as 40-40, not deuce', '40-40' === $call( $r, $pad ) );
$set = array();
for ( $g = 0; $g < 6; $g++ ) {
	$set = array_merge( $set, $pts( 'home', 4 ) );
}
$r = $play( $ten, $set );
$ok( 'six games to love win a set, 6-0', array( array( 6, 0 ) ) === $r['sets'] && 1 === $r['home'] && array( 'home' => 0, 'away' => 0 ) === $r['current'] );
$game_to = static fn( string $side, int $games ): array => array_merge( ...array_map( static fn() => $tap( 'point', $side, 4 ), range( 1, $games ) ) );
// Five games each (alternating so nobody gets ahead), then each wins one: 6-6.
$level = array();
for ( $i = 0; $i < 6; $i++ ) {
	$level = array_merge( $level, $game_to( 'home', 1 ), $game_to( 'away', 1 ) );
}
$r = $play( $ten, $level );
$ok( 'six games all is the tiebreak: no set yet, and the points are counted as numbers', array() === $r['sets'] && array( 'home' => 6, 'away' => 6 ) === $r['current'] );
$r = $play( $ten, $level, $pts( 'home', 3 ), $pts( 'away', 2 ) );
$ok( 'tiebreak points read 3-2, not 40-30', '3-2' === $call( $r, $ten ) );
$r = $play( $ten, $level, $pts( 'home', 6 ), $pts( 'away', 6 ), $pts( 'home', 1 ) );
$ok( 'a tiebreak is not won at 7-6: it needs two clear points', array() === $r['sets'] && '7-6' === $call( $r, $ten ) );
$r = $play( $ten, $level, $pts( 'home', 6 ), $pts( 'away', 6 ), $pts( 'home', 2 ) );
$ok( 'but at 8-6 it is: the set goes 7-6 to the home side', array( array( 7, 6 ) ) === $r['sets'] && 1 === $r['home'] );
$r = $play( $ten, $level, $pts( 'home', 7 ) );
$ok( 'and 7-0 in the tiebreak wins it', array( array( 7, 6 ) ) === $r['sets'] );
$r = $play( $ten, $pts( 'home', 2 ), $tap( 'point', 'home', 1, -1 ), $tap( 'point', 'away', 1, -1 ) );
$ok( 'a correction (-1) takes a point back and never goes below love', '15-0' === $call( $r, $ten ) );
$r = $play( $ten, $pts( 'home', 2 ), $tap( 'game', 'home', 1 ) );
$ok( 'the Game button adds a game directly, and leaves the points of the game in play alone', array( 'home' => 1, 'away' => 0 ) === $r['current'] && '30-0' === $call( $r, $ten ) );
$m1 = array();
for ( $g = 0; $g < 6; $g++ ) {
	$m1 = array_merge( $m1, $game_to( 'home', 1 ) );
}
$r = $play( $ten, $m1, $m1 );
$ok( 'two sets win a best of three, all from points', true === $r['won'] && 'home' === $r['winner'] && 2 === $r['home'] && array( array( 6, 0 ), array( 6, 0 ) ) === $r['sets'] );
$r = Match_Events::score( $pts( 'home', 2 ), $sports['volleyball'] );
$ok( 'volleyball has no game layer: its points go straight to the set', ! isset( $r['game'] ) && array( 'home' => 2, 'away' => 0 ) === $r['current'] );
$norm = clanbite_normalize_sport( 'zzten', array( 'label' => 'T', 'scoring' => array( 'type' => 'sets', 'game' => array( 'type' => 'tennis', 'tiebreak_to' => 99 ) ) ) );
$ok( 'a profile\'s game layer is checked (tiebreak at most 15)', 15 === $norm['scoring']['game']['tiebreak_to'] && false === $norm['scoring']['game']['no_ad'] );

// A whole score given by hand, and the same events with no sport, add up as they always did.
$r = Match_Events::score( array( array( 'type' => 'match_end', 'side' => '', 'points' => 0, 'home_score' => 2, 'away_score' => 1 ) ), $vb );
$ok( 'a whole score from a referee or server is sets won', 2 === $r['home'] && 1 === $r['away'] && false === $r['won'] && 'ended' === $r['phase'] );
$r = Match_Events::score( array( array( 'type' => 'match_end', 'side' => '', 'points' => 0, 'home_score' => 3, 'away_score' => 0 ) ), $vb );
$ok( 'three sets is a won match', true === $r['won'] && 'home' === $r['winner'] );
$run = Match_Events::score( array_merge( $tap( 'score', 'home', 4 ), $tap( 'score', 'away', 2 ) ) );
$ok( 'with no sport the score is a plain running total, with no set keys', 4 === $run['home'] && 2 === $run['away'] && ! isset( $run['sets'] ) );
$run = Match_Events::score( array_merge( $tap( 'score', 'home', 4 ) ), $sports['football'] );
$ok( 'and so is a football score', 4 === $run['home'] && ! isset( $run['sets'] ) );

// Through the real event code: a volleyball match.
$user = (int) wp_insert_user( array( 'user_login' => 'zzms' . wp_rand( 100, 999 ), 'user_pass' => 'x', 'user_email' => 'zzms' . wp_rand( 100, 999 ) . '@e.invalid' ) );
$mk   = static fn( string $n ): int => (int) wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => $n, 'post_status' => 'publish', 'post_author' => $user ) );
$A    = $mk( 'zz Spikers' );
$B    = $mk( 'zz Diggers' );
update_option( 'clanbite_matches_settings', array( 'sport' => 'volleyball' ) );
$m = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz volley', 'post_status' => 'publish', 'post_author' => $user ) );
foreach ( array( 'home_team_id' => $A, 'away_team_id' => $B, 'status' => 'live', 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ) ) as $k => $v ) {
	update_post_meta( $m, "clanbite_match_$k", $v );
}
$seq = 0;
// Points are added one at a time and alternately, as in a real rally.
$real = static function ( int $home, int $away ) use ( $m, &$seq ): void {
	$send = static function ( string $side ) use ( $m, &$seq ): void {
		clanbite_matches_add_event( $m, array( 'type' => 'point', 'team' => $side ), 'official', 'v' . ( ++$seq ) );
	};
	for ( $i = 0; $i < min( $home, $away ); $i++ ) {
		$send( 'home' );
		$send( 'away' );
	}
	for ( $i = 0; $i < abs( $home - $away ); $i++ ) {
		$send( $home > $away ? 'home' : 'away' );
	}
};
$meta = static fn( string $k ) => (string) get_post_meta( $m, "clanbite_match_$k", true );
$real( 25, 20 );
$ok( 'a set won on the scorer puts a set on the match score', '1' === $meta( 'home_score' ) && '0' === $meta( 'away_score' ), $meta( 'home_score' ) . '-' . $meta( 'away_score' ) );
$ok( 'and the points of that set are stored', array( array( 25, 20 ) ) === json_decode( $meta( 'sets' ), true ), $meta( 'sets' ) );
$real( 20, 25 );
$ok( 'the second set goes to the other side: one set each', '1' === $meta( 'home_score' ) && '1' === $meta( 'away_score' ) );
$ok( 'and the sets read back, in order, while they agree with the score', array( array( 25, 20 ), array( 20, 25 ) ) === clanbite_match_set_scores( $m ) );
$view = Match_Events_View::view( $m, 0 );
$ok( 'the public view shows sets won as the score, and the sets behind it', 1 === $view['score']['home'] && 1 === $view['score']['away'] && array( array( 25, 20 ), array( 20, 25 ) ) === $view['sets'] && $none === $view['current'] && '' === $view['winner'] );
$full = Match_Events::normalize( $m, array( 'type' => 'match_end' ), true );
$ok( 'a match level on sets cannot end: play on', is_wp_error( $full ) && 'tie_not_allowed' === $full->get_error_code() );

// Taking back the point that won the second set reopens it.
$entries = Match_Events::entries( $m, array( Match_Events::AUTHORITY_OFFICIAL ) );
$last    = (int) end( $entries )['id'];
$ok( 'a point can be taken back', true === Match_Events::void( $m, $last, $user ) );
$ok( 'and the set it won is open again, 24-20 up', '1' === $meta( 'home_score' ) && '0' === $meta( 'away_score' ) && array( array( 25, 20 ) ) === clanbite_match_set_scores( $m ) && array( 'home' => 20, 'away' => 24 ) === Match_Events_View::view( $m, 0 )['current'], $meta( 'sets' ) );
$real( 0, 1 );
$ok( 'the same point wins it again', '1' === $meta( 'away_score' ) && array( array( 25, 20 ), array( 20, 25 ) ) === clanbite_match_set_scores( $m ) );

// Two more sets, and the match is decided.
$real( 25, 15 );
$real( 25, 18 );
$ok( 'three sets to one wins it', '3' === $meta( 'home_score' ) && '1' === $meta( 'away_score' ) && 'home' === Match_Events_View::view( $m, 0 )['winner'] );
$ok( 'and full time is now allowed', ! is_wp_error( Match_Events::normalize( $m, array( 'type' => 'match_end' ), true ) ) );
$ok( 'with four sets of points to show for it', 4 === count( clanbite_match_set_scores( $m ) ) );

// The screens.
$timeline = Match_Events_View::html( Match_Events_View::view( $m, 0 ) );
$ok( 'but not a line for every point of every set', false === strpos( $timeline, 'Point +1' ) && 173 === count( array_filter( Match_Events_View::view( $m, 0 )['events'], static fn( array $e ): bool => 'score' === $e['kind'] ) ), (string) count( Match_Events_View::view( $m, 0 )['events'] ) );
$ok( 'the timeline lists every set with its points', false !== strpos( $timeline, '25–20, 20–25, 25–15, 25–18' ), substr( wp_strip_all_tags( $timeline ), 0, 200 ) );
wp_set_current_user( 1 );
$scorer = ( new WP_Block( parse_blocks( '<!-- wp:clanbite/match-scorer /-->' )[0], array( 'postId' => $m, 'postType' => 'clanbite_match' ) ) )->render();
$ok( 'the scorer shows sets won, the set in play and the sets played', false !== strpos( $scorer, 'Sets won' ) && false !== strpos( $scorer, 'data-current="home"' ) && false !== strpos( $scorer, 'data-sets' ) && false !== strpos( $scorer, '25–20, 20–25, 25–15, 25–18' ), substr( wp_strip_all_tags( $scorer ), 0, 300 ) );
$ok( 'with a Point button, and no End set button, because a set ends by itself', false !== strpos( $scorer, 'data-type="point"' ) && false === stripos( $scorer, 'End set' ) && false !== strpos( $scorer, 'Set (optional)' ) );
update_post_meta( $m, 'clanbite_match_status', 'finished' );
$list = ( new WP_Block( parse_blocks( '<!-- wp:clanbite/match-results {"showScore":true} /-->' )[0] ) )->render();
$ok( 'the results list prints 3 – 1 with the sets under it', false !== strpos( $list, '3 – 1' ) && false !== strpos( $list, 'clanbite-match-results__sets' ) && false !== strpos( $list, '25–20, 20–25, 25–15, 25–18' ), substr( wp_strip_all_tags( $list ), 0, 200 ) );
update_option( 'clanbite_matches_settings', array( 'sport' => 'volleyball', 'show_scores' => 0 ) );
$hidden = ( new WP_Block( parse_blocks( '<!-- wp:clanbite/match-results {"showScore":true} /-->' )[0] ) )->render();
$ok( 'and with scores hidden, no set scores appear either', false === strpos( $hidden, '25–20' ) && false === strpos( $hidden, 'clanbite-match-results__sets' ) );
update_option( 'clanbite_matches_settings', array( 'sport' => 'volleyball' ) );
wp_set_current_user( 0 );

// What is stored is checked.
update_post_meta( $m, 'clanbite_match_home_score', 9 );
$ok( 'sets that contradict a score edited by hand are not shown', array() === clanbite_match_set_scores( $m ) );
update_post_meta( $m, 'clanbite_match_home_score', 3 );
$ok( 'and are shown again once it agrees', 4 === count( clanbite_match_set_scores( $m ) ) );
update_post_meta( $m, 'clanbite_match_sets', 'not json' );
$ok( 'the stored sets only accept a clean list', '' === $meta( 'sets' ) );
update_post_meta( $m, 'clanbite_match_sets', wp_json_encode( array( array( 25, 'x' ) ) ) );
$ok( 'with no words in it', '' === $meta( 'sets' ) );
update_post_meta( $m, 'clanbite_match_sets', wp_json_encode( array( array( 25, 20 ), array( -4, 2000 ) ) ) );
$ok( 'and numbers kept in range', array( array( 25, 20 ), array( 0, 1000 ) ) === json_decode( $meta( 'sets' ), true ) );
update_post_meta( $m, 'clanbite_match_sets', wp_json_encode( array_fill( 0, 10, array( 1, 2 ) ) ) );
$ok( 'and no more than nine sets', '' === $meta( 'sets' ) );

// A football match leaves the sets alone.
update_option( 'clanbite_matches_settings', array( 'sport' => 'football' ) );
$f = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz foot', 'post_status' => 'publish', 'post_author' => $user ) );
foreach ( array( 'home_team_id' => $A, 'away_team_id' => $B, 'status' => 'live', 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ) ) as $k => $v ) {
	update_post_meta( $f, "clanbite_match_$k", $v );
}
clanbite_matches_add_event( $f, array( 'type' => 'goal', 'team' => 'home' ), 'official', 'fb1' );
$fv = Match_Events_View::view( $f, 0 );
$ok( 'a football match stores no sets and its view has none', '' === (string) get_post_meta( $f, 'clanbite_match_sets', true ) && ! isset( $fv['sets'] ) && 1 === $fv['score']['home'] );
$ok( 'the sport helper says a football match is not played as sets', ! clanbite_sport_uses_sets( $f ) );
$ok( 'and the volleyball match keeps its sport when the site later plays football', clanbite_sport_uses_sets( $m ) && 'volleyball' === get_post_meta( $m, 'clanbite_match_sport', true ) && 'volleyball' === clanbite_get_active_sport( $m )['slug'] );
update_option( 'clanbite_matches_settings', array() );

exit( $t->finish() );
