<?php
/**
 * Sport profiles: registering one, what the scorer and standings take from it, and that the built-in one changes nothing. Rolled back.
 *
 * Run: php tests/php/sports.php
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

// Registered before the first read (init), as an add-on would.
add_action(
	'clanbite_register_sports',
	static function (): void {
		clanbite_register_sport(
			'zzbasket',
			array(
				'label'     => 'Basketball',
				'period'    => array( 'singular' => 'Quarter', 'plural' => 'Quarters', 'count' => 4, 'minutes' => 10 ),
				'actions'   => array(
					array( 'type' => 'zz_basket1', 'label' => 'Free throw', 'kind' => 'score', 'points' => 1, 'primary' => true ),
					array( 'type' => 'zz_basket2', 'label' => 'Basket', 'kind' => 'score', 'points' => 2, 'primary' => true ),
					array( 'type' => 'zz_basket3', 'label' => 'Three', 'kind' => 'score', 'points' => 3, 'primary' => true ),
					array( 'type' => 'zz_foul', 'label' => 'Foul', 'kind' => 'info' ),
					array( 'type' => 'BAD TYPE', 'label' => 'Ignored', 'kind' => 'info' ),
				),
				'standings' => array( 'win' => 2, 'draw' => 0, 'loss' => 0 ),
				'draws'     => false,
				'modes'     => array( '5v5', '3x3', '5v5' ),
				'maps'      => array( 'Main court' ),
				'rules'     => "Four ten-minute quarters.\nOvertime if level.",
			)
		);
		clanbite_register_sport( 'zzfoot', array( 'label' => 'Football', 'period' => array( 'singular' => 'Half', 'count' => 2, 'minutes' => 45 ), 'actions' => array( array( 'type' => 'zz_goal', 'label' => 'Goal', 'kind' => 'score', 'primary' => true ), array( 'type' => 'zz_yellow', 'label' => 'Yellow card', 'kind' => 'info' ) ), 'standings' => array( 'win' => 3, 'draw' => 1, 'loss' => 0 ) ) );
	}
);
$sports = clanbite_get_sports();
$ok( 'the built-in sport is always there, first', 'esports' === array_key_first( $sports ) );
$ok( 'registered sports are added', isset( $sports['zzbasket'], $sports['zzfoot'] ) );
$b = $sports['zzbasket'];
$ok( 'an action with a bad type is dropped', 4 === count( $b['actions'] ) );
$ok( 'points, periods and draws are read', 2 === $b['standings']['win'] && 'Quarter' === $b['period']['singular'] && 4 === $b['period']['count'] && false === $b['draws'] );
$ok( 'modes lose duplicates, and maps and rules are kept', array( '5v5', '3x3' ) === $b['modes'] && array( 'Main court' ) === $b['maps'] && false !== strpos( $b['rules'], 'Overtime' ) );
$ok( 'what a profile leaves out is filled in', 'Half' === $sports['zzfoot']['period']['singular'] && 'Rounds' === $sports['zzfoot']['period']['plural'] && true === $sports['zzfoot']['draws'] );

// The built-in profile is what it always was.
$default = $sports['esports'];
$ok( 'the built-in sport has the old scorer buttons', array( 'score', 'kill', 'objective', 'penalty' ) === array_column( $default['actions'], 'type' ) );
$ok( 'and the old standings points and rounds', 3 === $default['standings']['win'] && 1 === $default['standings']['draw'] && 'Round' === $default['period']['singular'] && true === $default['draws'] );
update_option( 'clanbite_matches_settings', array() );
$ok( 'with nothing chosen, the site plays the built-in sport', 'esports' === clanbite_get_active_sport()['slug'] );
update_option( 'clanbite_matches_settings', array( 'sport' => 'nonsense' ) );
$ok( 'an unknown choice falls back to it', 'esports' === clanbite_get_active_sport()['slug'] );
update_option( 'clanbite_matches_settings', array( 'sport' => 'zzbasket' ) );
$ok( 'a choice is honoured', 'zzbasket' === clanbite_get_active_sport()['slug'] );

// Event types come from every sport, and a match can use its own.
do_action( 'init' );
$types = Match_Events::types();
$ok( 'every sport\'s buttons are event types, with their points', isset( $types['zz_goal'], $types['zz_basket3'] ) && 3 === $types['zz_basket3']['points'] && 'score' === $types['zz_basket3']['kind'] && ! isset( $types['BAD TYPE'] ) );

$user = (int) wp_insert_user( array( 'user_login' => 'zzsp' . wp_rand( 100, 999 ), 'user_pass' => 'x', 'user_email' => 'zzsp' . wp_rand( 100, 999 ) . '@e.invalid' ) );
$mk   = static fn( string $n ): int => (int) wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => $n, 'post_status' => 'publish', 'post_author' => $user ) );
$a    = $mk( 'zz A' );
$bb   = $mk( 'zz B' );
$match = static function ( string $sport = '' ) use ( $a, $bb, $user ): int {
	$id = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz sport', 'post_status' => 'publish', 'post_author' => $user ) );
	foreach ( array( 'home_team_id' => $a, 'away_team_id' => $bb, 'status' => 'live', 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ) ) as $k => $v ) {
		update_post_meta( $id, "clanbite_match_$k", $v );
	}
	if ( '' !== $sport ) {
		update_post_meta( $id, 'clanbite_match_sport', $sport );
	}
	return $id;
};
$m = $match();
$e = Match_Events::normalize( $m, array( 'type' => 'zz_basket3', 'team' => 'home' ), true );
$ok( 'a button\'s own points are used when the tap names none', ! is_wp_error( $e ) && 3 === $e['points'] );
$e = Match_Events::normalize( $m, array( 'type' => 'zz_basket3', 'team' => 'home', 'points' => 2 ), true );
$ok( 'and points sent with it win', ! is_wp_error( $e ) && 2 === $e['points'] );
$e = Match_Events::normalize( $m, array( 'type' => 'score', 'team' => 'home' ), true );
$ok( 'the built-in score tap is still worth one', ! is_wp_error( $e ) && 1 === $e['points'] );

// No draws.
clanbite_matches_add_event( $m, array( 'type' => 'zz_basket2', 'team' => 'home' ), 'official', 'z1' );
clanbite_matches_add_event( $m, array( 'type' => 'zz_basket2', 'team' => 'away' ), 'official', 'z2' );
$full = Match_Events::normalize( $m, array( 'type' => 'match_end' ), true );
$ok( 'a level match cannot end in a sport without draws', is_wp_error( $full ) && 'tie_not_allowed' === $full->get_error_code() );
clanbite_matches_add_event( $m, array( 'type' => 'zz_basket1', 'team' => 'home' ), 'official', 'z3' );
$ok( 'once one side leads it can', ! is_wp_error( Match_Events::normalize( $m, array( 'type' => 'match_end' ), true ) ) );
$football = $match( 'zzfoot' );
clanbite_matches_add_event( $football, array( 'type' => 'zz_goal', 'team' => 'home' ), 'official', 'f1' );
clanbite_matches_add_event( $football, array( 'type' => 'zz_goal', 'team' => 'away' ), 'official', 'f2' );
$ok( 'a match that chose football may end level', ! is_wp_error( Match_Events::normalize( $football, array( 'type' => 'match_end' ), true ) ) );
$ok( 'and the sport follows the match, not just the site', 'zzfoot' === clanbite_get_active_sport( $football )['slug'] && 'zzbasket' === clanbite_get_active_sport( $m )['slug'] );
update_option( 'clanbite_matches_settings', array( 'sport' => 'esports' ) );
$legacy = $match();
clanbite_matches_add_event( $legacy, array( 'type' => 'score', 'team' => 'home' ), 'official', 'l1' );
clanbite_matches_add_event( $legacy, array( 'type' => 'score', 'team' => 'away' ), 'official', 'l2' );
$ok( 'the built-in sport still lets a match end level', ! is_wp_error( Match_Events::normalize( $legacy, array( 'type' => 'match_end' ), true ) ) );

// Wording.
update_option( 'clanbite_matches_settings', array( 'sport' => 'zzbasket' ) );
$ok( 'parts of a match use the sport\'s word', 'Quarter 3' === clanbite_sport_period_label( 3 ) && 'Half 2' === clanbite_sport_period_label( 2, $football ) );
update_option( 'clanbite_matches_settings', array() );
$ok( 'and the old word by default', 'Round 3' === clanbite_sport_period_label( 3 ) );

// Standings.
update_option( 'clanbite_matches_settings', array( 'sport' => 'zzbasket' ) );
$winners = clanbite_matches_get_standings( array( 'min_played' => 0, 'rank_by' => 'points', 'win_points' => -1, 'draw_points' => -1 ) );
$ok( 'the table can be built with the sport\'s points', is_array( $winners ) );
update_option( 'clanbite_matches_settings', array() );

// The scorer.
$parsed = parse_blocks( '<!-- wp:clanbite/match-scorer /-->' );
wp_set_current_user( 1 );
update_option( 'clanbite_matches_settings', array( 'sport' => 'zzbasket' ) );
$html = ( new WP_Block( $parsed[0], array( 'postId' => $m, 'postType' => 'clanbite_match' ) ) )->render();
$ok( 'the scorer shows the sport\'s buttons, with their points', false !== strpos( $html, 'Three' ) && false !== strpos( $html, 'data-points="3"' ) && false !== strpos( $html, 'Foul' ) && false === strpos( $html, 'Kill' ), substr( $html, 0, 300 ) );
$ok( 'and its wording', false !== strpos( $html, 'Quarter (optional)' ) && false !== strpos( $html, 'End quarter' ) );
$ok( 'with no tap-value box when every button has its own', false === strpos( $html, 'data-field="points"' ) );
update_option( 'clanbite_matches_settings', array() );
$html = ( new WP_Block( $parsed[0], array( 'postId' => $legacy, 'postType' => 'clanbite_match' ) ) )->render();
$ok( 'the built-in scorer is as it was', false !== strpos( $html, 'Kill' ) && false !== strpos( $html, 'data-field="points"' ) && false !== strpos( $html, 'Round (optional)' ) && false !== strpos( $html, 'End round' ), substr( $html, 0, 300 ) );

exit( $t->finish() );
