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
		// An add-on replaces a built-in sport by registering the same slug.
		clanbite_register_sport( 'futsal', array( 'label' => 'Futsal (club rules)', 'group' => 'team', 'family' => 'football', 'family_label' => 'Football', 'variation' => 'Futsal', 'actions' => array( array( 'type' => 'goal', 'label' => 'Goal', 'kind' => 'score', 'points' => 1, 'primary' => true ) ) ) );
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

// The sports that ship with core.
$builtin = clanbite_builtin_sports();
foreach ( array( 'football', 'rugby-union', 'rugby-league', 'basketball', 'ice-hockey', 'handball', 'american-football', 'australian-rules', 'gaelic-games', 'baseball' ) as $slug ) {
	$ok( "core ships $slug", isset( $builtin[ $slug ], $sports[ $slug ] ) );
}
$bad = array();
foreach ( $builtin as $slug => $profile ) {
	if ( 'futsal' === $slug ) {
		continue; // This test replaces it with an add-on's profile, below.
	}
	$p = $sports[ $slug ] ?? null;
	if ( ! $p || '' === $p['label'] || $p['label'] === $slug || array() === $p['actions'] || 'team' !== $p['group'] && 'racket' !== $p['group'] || '' === $p['rules'] ) {
		$bad[] = $slug . ' (incomplete)';
		continue;
	}
	$scores = array_filter( $p['actions'], static fn( array $x ): bool => 'score' === $x['kind'] && isset( $x['points'] ) && $x['points'] > 0 );
	if ( array() === $scores ) {
		$bad[] = $slug . ' (no scoring button)';
	}
	if ( count( $p['actions'] ) !== count( $builtin[ $slug ]['actions'] ) ) {
		$bad[] = $slug . ' (a button was dropped as invalid)';
	}
}
$ok( 'every built-in sport is complete, scores something and keeps all its buttons', array() === $bad, implode( '; ', $bad ) );

// A scorer button's type is an event type for the whole site: a shared slug must mean the same everywhere.
$seen  = array();
$clash = array();
foreach ( clanbite_get_sports() as $slug => $p ) {
	if ( 0 === strpos( $slug, 'zz' ) ) {
		continue;
	}
	foreach ( $p['actions'] as $x ) {
		$sig = wp_json_encode( array( $x['label'], $x['kind'], $x['points'] ?? null, $x['side'] ) );
		if ( isset( $seen[ $x['type'] ] ) && $seen[ $x['type'] ][1] !== $sig ) {
			$clash[] = $x['type'] . ' in ' . $seen[ $x['type'] ][0] . ' and ' . $slug;
		}
		$seen[ $x['type'] ] = $seen[ $x['type'] ] ?? array( $slug, $sig );
	}
}
$ok( 'no two sports use one button slug for different things', array() === $clash, implode( '; ', $clash ) );
$long = array_filter( array_keys( $seen ), static fn( string $t ): bool => 1 !== preg_match( '/^[a-z0-9_]{1,32}$/', $t ) );
$ok( 'every button slug is valid', array() === $long );
$ok( 'sports are listed esports first, then team sports by name, then ungrouped', 'esports' === array_key_first( $sports ) && 'Baseball and softball' === $sports[ array_keys( $sports )[1] ]['family_label'] );
$families = array_values( array_unique( array_column( array_filter( $sports, static fn( array $x ): bool => 'team' === $x['group'] ), 'family_label' ) ) );
$sorted   = $families;
natcasesort( $sorted );
$ok( 'team sports are listed by the name of the sport', array_values( $sorted ) === $families, implode( ', ', $families ) );
$ok( 'ungrouped sports from add-ons come last', in_array( array_key_last( $sports ), array( 'zzbasket', 'zzfoot' ), true ) );
$ok( 'an add-on can replace a built-in sport', 'Futsal (club rules)' === $sports['futsal']['label'] );
$ok( 'but never the default', 'Esports and games' === $sports['esports']['label'] );
$ok( 'rugby union scores 5, 2, 3 and 3', array( 5, 2, 3, 3 ) === array_values( array_map( static fn( array $x ) => $x['points'], array_filter( $sports['rugby-union']['actions'], static fn( array $x ): bool => 'score' === $x['kind'] ) ) ) );
$pts = static function ( string $sport, string $type ) use ( $sports ) {
	foreach ( $sports[ $sport ]['actions'] as $x ) {
		if ( $type === $x['type'] ) {
			return $x['points'] ?? null;
		}
	}

	return null;
};
$ok( 'a goal is worth 1, 3 or 6 in football, Gaelic games and Australian rules', 1 === $pts( 'football', 'goal' ) && 3 === $pts( 'gaelic-games', 'gaelic_goal' ) && 6 === $pts( 'australian-rules', 'afl_goal' ) );

// A sport, then its variation.
$groups = clanbite_get_sport_groups();
$flat   = array();
foreach ( $groups as $family => $group ) {
	foreach ( $group['options'] as $slug => $label ) {
		$flat[] = $slug;
	}
}
$ok( 'every sport is offered exactly once, in a sport and its variation', count( $flat ) === count( array_unique( $flat ) ) && array() === array_diff( array_keys( $sports ), $flat ) && array() === array_diff( $flat, array_keys( $sports ) ) );
$ok( 'esports comes first, and stands alone', 'esports' === array_key_first( $groups ) && array( 'esports' ) === array_keys( $groups['esports']['options'] ) );
$ok( 'rugby has union, sevens and league, in that order', 'Rugby' === $groups['rugby']['label'] && array( 'rugby-union' => 'Union', 'rugby-sevens' => 'Sevens', 'rugby-league' => 'League' ) === $groups['rugby']['options'], wp_json_encode( $groups['rugby'] ?? null ) );
$ok( 'volleyball is indoor then beach, hockey field and ice, football and futsal, basketball 5v5 and 3x3', array( 'volleyball', 'beach-volleyball' ) === array_keys( $groups['volleyball']['options'] ) && 2 === count( $groups['hockey']['options'] ) && isset( $groups['football']['options']['futsal'] ) && isset( $groups['basketball']['options']['basketball-3x3'] ) );
$ok( 'every football code is one sport, Football: soccer, futsal, American, Canadian, Australian rules and Gaelic', array( 'football', 'futsal', 'american-football', 'canadian-football', 'australian-rules', 'gaelic-games' ) === array_keys( $groups['football']['options'] ) && 'Association football (soccer)' === $groups['football']['options']['football'], wp_json_encode( $groups['football'] ?? null ) );
$ok( 'and they are no longer listed on their own', ! isset( $groups['american-football'] ) && ! isset( $groups['australian-rules'] ) && ! isset( $groups['gaelic-games'] ) );
$ok( 'a sport with one variation is a group of one', array( 'handball' ) === array_keys( $groups['handball']['options'] ) && 'Handball' === $groups['handball']['label'] );
$ok( 'an add-on sport with no family is a group of its own', isset( $groups['zzbasket'] ) && array( 'zzbasket' => 'Basketball' ) === $groups['zzbasket']['options'] );
// The Matches setting reaches the admin screen as a two-step picker, and still saves one slug.
$admin  = new \Kernowdev\Clanbite\Extensions\Matches\Admin();
$schema = $admin->export_rest_schema();
$field  = null;
foreach ( $schema as $section ) {
	foreach ( (array) ( $section['fields'] ?? array() ) as $candidate ) {
		if ( 'sport' === ( $candidate['id'] ?? '' ) ) {
			$field = $candidate;
		}
	}
}
$ok( 'the sport setting is a grouped select with the sports and their variations', is_array( $field ) && 'grouped_select' === $field['type'] && 'esports' === $field['groups'][0]['value'], wp_json_encode( $field ) );
$rugby = array_values( array_filter( (array) ( $field['groups'] ?? array() ), static fn( array $g ): bool => 'rugby' === $g['value'] ) )[0] ?? null;
$ok( 'with rugby offering union, sevens and league by name', $rugby && array( 'Union', 'Sevens', 'League' ) === array_column( $rugby['options'], 'label' ) && 'rugby-union' === $rugby['options'][0]['value'] );

// A sport named by another site's match message is taken only when this site has it.
$ok( 'a peer\'s sport this site has is used', 'rugby-union' === \Kernowdev\Clanbite\Cross_Site_Match_Sync::sport_from_body( array( 'sport' => 'rugby-union' ) ) && 'esports' === \Kernowdev\Clanbite\Cross_Site_Match_Sync::sport_from_body( array( 'sport' => 'ESPORTS' ) ) );
$ok( 'one it has not is ignored, and so is anything that is not a slug', '' === \Kernowdev\Clanbite\Cross_Site_Match_Sync::sport_from_body( array( 'sport' => 'curling-on-mars' ) ) && '' === \Kernowdev\Clanbite\Cross_Site_Match_Sync::sport_from_body( array( 'sport' => array( 'x' ) ) ) && '' === \Kernowdev\Clanbite\Cross_Site_Match_Sync::sport_from_body( array() ) );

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

// Rugby through the real scorer code: a try is 5, a conversion 2, and the match uses the points the sport gives.
update_option( 'clanbite_matches_settings', array( 'sport' => 'rugby-union' ) );
do_action( 'init' );
$rugby = $match();
$ok( 'a match played under rugby union uses its sport', 'rugby-union' === clanbite_get_active_sport( $rugby )['slug'] );
foreach ( array( array( 'try', 'home' ), array( 'conversion', 'home' ), array( 'penalty_goal', 'away' ), array( 'try', 'away' ) ) as $i => $tap ) {
	clanbite_matches_add_event( $rugby, array( 'type' => $tap[0], 'team' => $tap[1] ), 'official', 'r' . $i );
}
$ok( 'the score adds up from the sport\'s own points (7 to 8)', '7' === (string) get_post_meta( $rugby, 'clanbite_match_home_score', true ) && '8' === (string) get_post_meta( $rugby, 'clanbite_match_away_score', true ), get_post_meta( $rugby, 'clanbite_match_home_score', true ) . '-' . get_post_meta( $rugby, 'clanbite_match_away_score', true ) );
$ok( 'rugby allows a draw, and its league points are 4, 2 and 0', clanbite_sport_allows_draws( $rugby ) && 4 === $sports['rugby-union']['standings']['win'] && 2 === $sports['rugby-union']['standings']['draw'] && 0 === $sports['rugby-union']['standings']['loss'] );
update_option( 'clanbite_matches_settings', array() );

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
