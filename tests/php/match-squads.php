<?php
/**
 * Squads: shirt numbers and positions per team, the squad picked for a match, who may pick it, who may see it, and the notification.
 * Rolled back.
 *
 * Run: php tests/php/match-squads.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Extensions\Matches\Match_Squad;
use Kernowdev\Clanbite\Extensions\Matches\Squad;

global $wpdb;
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
do_action( 'rest_api_init' );
update_option( 'clanbite_matches_settings', array( 'sport' => 'rugby-union' ) );

$u    = static fn( string $n ): int => (int) wp_insert_user( array( 'user_login' => 'zzsq' . $n . wp_rand( 100, 999 ), 'user_pass' => 'x', 'user_email' => 'zzsq' . $n . wp_rand( 100, 999 ) . '@e.invalid' ) );
$capA = $u( 'capa' );
$capB = $u( 'capb' );
$a1   = $u( 'a1' );
$a2   = $u( 'a2' );
$a3   = $u( 'a3' );
$b1   = $u( 'b1' );
$out  = $u( 'out' );
$team = static function ( string $name, array $roles, int $owner ): int {
	$id = (int) wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => $name, 'post_status' => 'publish', 'post_author' => $owner ) );
	update_post_meta( $id, 'clanbite_team_member_roles', $roles );
	wp_cache_flush();

	return $id;
};
$A = $team( 'zzsq Alpha', array( $capA => 'admin', $a1 => 'member', $a2 => 'member', $a3 => 'member' ), $capA );
$B = $team( 'zzsq Bravo', array( $capB => 'admin', $b1 => 'member' ), $capB );
$m = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zzsq match', 'post_status' => 'publish', 'post_author' => $capA ) );
foreach ( array( 'home_team_id' => $A, 'away_team_id' => $B, 'status' => 'scheduled', 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + 86400 ) ) as $k => $v ) {
	update_post_meta( $m, "clanbite_match_$k", $v );
}

// Positions in the sports.
$positions = clanbite_get_positions();
$total     = 0;
foreach ( clanbite_get_sports() as $sport ) {
	$total += count( $sport['positions'] );
}
$ok( 'a position key belongs to one sport only (no two sports share one)', count( $positions ) === $total, "$total registered, " . count( $positions ) . ' distinct' );
$union = clanbite_get_sports()['rugby-union'];
$ok( 'rugby union has its fifteen shirts, with the numbers they carry', 15 === count( $union['positions'] ) && 1 === $union['positions'][0]['number'] && 15 === $union['positions'][14]['number'] && 15 === $union['squad']['starters'] && 8 === $union['squad']['bench'] );
$ok( 'esports has none, and a normal squad size', array() === clanbite_get_sports()['esports']['positions'] && 11 === clanbite_get_sports()['esports']['squad']['starters'] );
$bad = clanbite_normalize_sport( 'zzp', array( 'label' => 'P', 'positions' => array( array( 'key' => 'BAD KEY', 'label' => 'x' ), array( 'key' => 'zz_ok', 'label' => 'Fine', 'short' => 'TOOLONG', 'number' => 500 ), array( 'key' => 'zz_nolabel' ) ) ) );
$ok( 'a position with a bad key or no label is dropped, a short name is cut to four, a number to 99', 1 === count( $bad['positions'] ) && 'TOOL' === $bad['positions'][0]['short'] && 99 === $bad['positions'][0]['number'] );

// A team's numbers and positions.
wp_set_current_user( $capA );
$ok( 'a team starts with nobody numbered', array_unique( array_column( Squad::roster( $A ), 'number' ) ) === array( null ) && 4 === count( Squad::roster( $A ) ) );
$ok( 'numbers and positions are saved', true === Squad::save( $A, array( $a1 => array( 'number' => 9, 'position' => 'rugby_scrum_half' ), $a2 => array( 'number' => '10', 'position' => 'rugby_fly_half' ), $a3 => array( 'number' => '', 'position' => '' ) ) ) );
$roster = array_column( Squad::roster( $A ), null, 'user_id' );
$ok( 'and read back, numbered players first, in number order', 9 === $roster[ $a1 ]['number'] && 'rugby_fly_half' === $roster[ $a2 ]['position'] && null === $roster[ $a3 ]['number'] && array( $a1, $a2 ) === array_slice( array_column( Squad::roster( $A ), 'user_id' ), 0, 2 ) );
$err = Squad::save( $A, array( $a3 => array( 'number' => 9 ) ) );
$ok( 'a number cannot go to two players', is_wp_error( $err ) && 'clanbite_squad_duplicate_number' === $err->get_error_code() );
$ok( 'and nothing was saved by the failed attempt', null === array_column( Squad::roster( $A ), null, 'user_id' )[ $a3 ]['number'] );
$err = Squad::save( $A, array( $b1 => array( 'number' => 3 ) ) );
$ok( 'only a member of the team has an entry', is_wp_error( $err ) && 'clanbite_squad_not_a_member' === $err->get_error_code() );
foreach ( array( 100, -1, 'abc' ) as $bad_number ) {
	$err = Squad::save( $A, array( $a3 => array( 'number' => $bad_number ) ) );
	$ok( "a number of $bad_number is refused", is_wp_error( $err ) && 'clanbite_squad_bad_number' === $err->get_error_code() );
}
$err = Squad::save( $A, array( $a3 => array( 'number' => 4, 'position' => 'no_such_position' ) ) );
$ok( 'a position that does not exist is refused', is_wp_error( $err ) && 'clanbite_squad_bad_position' === $err->get_error_code() );
Squad::save( $A, array( $a1 => array( 'number' => 9 ) ) );
$ok( 'a position that was not sent is left as it was (the site\'s sport may have none to offer)', 'rugby_scrum_half' === array_column( Squad::roster( $A ), null, 'user_id' )[ $a1 ]['position'] );
do_action( 'clanbite_team_roster_updated', $A, array( $capA => 'admin', $a2 => 'member', $a3 => 'member' ) );
$ok( 'a player who leaves the team loses their entry', ! isset( Squad::stored( $A )[ $a1 ] ) && isset( Squad::stored( $A )[ $a2 ] ) );
Squad::save( $A, array( $a1 => array( 'number' => 9, 'position' => 'rugby_scrum_half' ) ) ) ;

// Who may pick.
$pick = array( 'starters' => array( array( 'user' => $a1, 'number' => 9, 'position' => 'rugby_scrum_half' ), array( 'user' => $a2, 'number' => 10, 'position' => 'rugby_fly_half' ) ), 'bench' => array( array( 'user' => $a3, 'number' => 16 ) ), 'published' => false );
$ok( 'the team\'s captain may pick its squad', Match_Squad::can_manage( $m, 'home', $capA ) );
$ok( 'the other team\'s captain may not', ! Match_Squad::can_manage( $m, 'home', $capB ) && Match_Squad::can_manage( $m, 'away', $capB ) );
$ok( 'nor a player, an outsider or a visitor', ! Match_Squad::can_manage( $m, 'home', $a1 ) && ! Match_Squad::can_manage( $m, 'home', $out ) && ! Match_Squad::can_manage( $m, 'home', 0 ) );
$err = Match_Squad::save( $m, 'home', $pick, $capB );
$ok( 'a save by the wrong captain is refused', is_wp_error( $err ) && 'clanbite_squad_forbidden' === $err->get_error_code() && array() === Match_Squad::raw( $m, 'home' )['starters'] );

// Mistakes in the picks.
$try = static fn( array $p ) => Match_Squad::save( $m, 'home', $p, $capA );
$err = $try( array( 'starters' => array( array( 'user' => $b1 ) ) ) );
$ok( 'someone from the other team cannot be picked', is_wp_error( $err ) && 'clanbite_squad_not_on_roster' === $err->get_error_code() );
$err = $try( array( 'starters' => array( array( 'user' => $out ) ) ) );
$ok( 'nor a person on no team', is_wp_error( $err ) && 'clanbite_squad_not_on_roster' === $err->get_error_code() );
$err = $try( array( 'starters' => array( array( 'user' => $a1 ) ), 'bench' => array( array( 'user' => $a1 ) ) ) );
$ok( 'a player is picked once, not as starter and substitute', is_wp_error( $err ) && 'clanbite_squad_twice' === $err->get_error_code() );
$err = $try( array( 'starters' => array( array( 'user' => $a1, 'number' => 7 ), array( 'user' => $a2, 'number' => 7 ) ) ) );
$ok( 'a number is used once in a squad', is_wp_error( $err ) && 'clanbite_squad_duplicate_number' === $err->get_error_code() );
$err = $try( array( 'starters' => array( array( 'user' => $a1, 'position' => 'football_goalkeeper' ) ) ) );
$ok( 'a position of another sport is refused', is_wp_error( $err ) && 'clanbite_squad_bad_position' === $err->get_error_code() );
$err = $try( array( 'starters' => array( array( 'user' => $a1, 'number' => 150 ) ) ) );
$ok( 'a number above 99 is refused', is_wp_error( $err ) && 'clanbite_squad_bad_number' === $err->get_error_code() );
add_filter( 'clanbite_match_squad_limits', static fn( array $l ): array => array( 'starters' => 1, 'bench' => 0 ) );
$err = $try( array( 'starters' => array( array( 'user' => $a1 ), array( 'user' => $a2 ) ) ) );
$ok( 'a squad over the limit is refused (the limit can be filtered)', is_wp_error( $err ) && 'clanbite_squad_too_big' === $err->get_error_code() );
remove_all_filters( 'clanbite_match_squad_limits' );
$ok( 'none of those left anything behind', array() === Match_Squad::raw( $m, 'home' )['starters'] );

// Picking and the notification.
$told = array();
add_action(
	'clanbite_notification_inserted',
	static function ( $id, $data ) use ( &$told ): void {
		if ( 'match_squad_selected' === ( $data['type'] ?? '' ) ) {
			$told[] = (int) $data['user_id'];
		}
	},
	10,
	2
);
$ok( 'a saved squad is stored', true === $try( $pick ) );
$raw = Match_Squad::raw( $m, 'home' );
$ok( 'with each player\'s number and position at the time', 2 === count( $raw['starters'] ) && 9 === $raw['starters'][0]['number'] && 'rugby_fly_half' === $raw['starters'][1]['position'] && 16 === $raw['bench'][0]['number'] && false === $raw['published'] );
$ok( 'saving without publishing tells nobody', array() === $told );

// Privacy: private until published.
$sees = static function ( int $viewer ) use ( $m ): array {
	return Match_Squad::view( $m, $viewer );
};
$count = static fn( array $side ): int => count( $side['starters'] ) + count( $side['bench'] );
$ok( 'a visitor sees nothing of an unpublished squad, not even that there are picks', 0 === $count( $sees( 0 )['home'] ) && false === $sees( 0 )['home']['published'] );
$ok( 'nor a player who is in it, or one from the other team', 0 === $count( $sees( $a1 )['home'] ) && 0 === $count( $sees( $b1 )['home'] ) && 0 === $count( $sees( $capB )['home'] ) );
$ok( 'its own captain sees it, and may edit', 3 === $count( $sees( $capA )['home'] ) && true === $sees( $capA )['home']['can_manage'] && false === $sees( $capB )['home']['can_manage'] );
$json = wp_json_encode( $sees( 0 ) );
$ok( 'and an unpublished squad\'s player names are not in what a visitor is sent', false === strpos( $json, 'zzsqa1' ) && false === strpos( $json, 'zzsqa2' ) );

// REST, as real requests.
wp_set_current_user( 0 );
$get = rest_do_request( new WP_REST_Request( 'GET', "/clanbite/v1/matches/$m/squad" ) );
$ok( 'a visitor can read the match\'s squads, and they are empty while unpublished', 200 === $get->get_status() && 0 === $count( $get->get_data()['home'] ) && false === strpos( wp_json_encode( $get->get_data() ), 'zzsqa1' ) );
$post_as = static function ( int $viewer, string $side, array $body, ?int $match = null ) use ( $m ) {
	wp_set_current_user( $viewer );
	$req = new WP_REST_Request( 'POST', '/clanbite/v1/matches/' . ( $match ?? $m ) . '/squad/' . $side );
	$req->set_header( 'content-type', 'application/json' );
	$req->set_body( wp_json_encode( $body ) );

	return rest_do_request( $req );
};
$ok( 'a visitor cannot save a squad (401)', 401 === $post_as( 0, 'home', $pick )->get_status() );
$ok( 'a player cannot (403)', 403 === $post_as( $a1, 'home', $pick )->get_status() );
$ok( 'the other team\'s captain cannot (403)', 403 === $post_as( $capB, 'home', $pick )->get_status() );
$other = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zzsq other', 'post_status' => 'publish', 'post_author' => $capA ) );
foreach ( array( 'home_team_id' => $B, 'away_team_id' => $A, 'status' => 'scheduled', 'visibility' => 'public' ) as $k => $v ) {
	update_post_meta( $other, "clanbite_match_$k", $v );
}
$res = $post_as( $capA, 'home', $pick + array( 'id' => $other, 'match_id' => $other, 'side' => 'away' ) );
$ok( 'ids in the body are ignored: the address decides, so the other match is untouched and this one is saved', 200 === $res->get_status() && array() === Match_Squad::raw( $other, 'home' )['starters'] && array() === Match_Squad::raw( $other, 'away' )['starters'] && 2 === count( Match_Squad::raw( $m, 'home' )['starters'] ), wp_json_encode( $res->get_data() ) );
$res = $post_as( $capA, 'home', array_merge( $pick, array( 'published' => true ) ) );
$ok( 'the captain publishes over REST, and the answer is what they now see', 200 === $res->get_status() && true === $res->get_data()['home']['published'] && 3 === $count( $res->get_data()['home'] ), wp_json_encode( $res->get_data() ) );
$ok( 'each picked player is told once, and the captain who did it is not', array( $a1, $a2, $a3 ) === $told, wp_json_encode( $told ) );
wp_set_current_user( 0 );
$get = rest_do_request( new WP_REST_Request( 'GET', "/clanbite/v1/matches/$m/squad" ) )->get_data();
$ok( 'once published, a visitor sees the home squad: three players', 3 === $count( $get['home'] ) && true === $get['home']['published'] );
$ok( 'with names and numbers and positions', 'Fly-half' === $get['home']['starters'][1]['label'] && 10 === $get['home']['starters'][1]['number'] );
$ok( 'and the other side, not yet picked, is empty', 0 === $count( $get['away'] ) );
$ok( 'there are no photos or emails in it', false === strpos( wp_json_encode( $get ), 'avatar' ) && false === strpos( wp_json_encode( $get ), '@' ) );

// Changing the roster later does not rewrite the match.
Squad::save( $A, array( $a1 => array( 'number' => 22, 'position' => 'rugby_hooker' ) ) );
$now = Match_Squad::view( $m, 0 )['home']['starters'][0];
$ok( 'a number changed on the team later leaves the squad of a match as it was picked', 9 === $now['number'] && 'rugby_scrum_half' === $now['position'] );

// Adding someone to a published squad tells only them.
$without = $pick;
$without['bench']     = array();
$without['published'] = true;
$told_before          = count( $told );
$ok( 'a published squad can be cut', true === $try( $without ) && count( $told ) === $told_before );
$ok( 'and adding a player back to it tells only that player, once', true === $try( array_merge( $pick, array( 'published' => true ) ) ) && array( $a3 ) === array_slice( $told, $told_before ), wp_json_encode( array_slice( $told, $told_before ) ) );
$ok( 'saving it again unchanged tells nobody', true === $try( array_merge( $pick, array( 'published' => true ) ) ) && count( $told ) === $told_before + 1 );

// Taking it back.
$less = $pick;
$less['published'] = false;
$try( $less );
$ok( 'an unpublished squad is hidden again from a visitor', 0 === $count( Match_Squad::view( $m, 0 )['home'] ) && 3 === $count( Match_Squad::view( $m, $capA )['home'] ) );

// A match the visitor cannot see.
$try( array_merge( $pick, array( 'published' => true ) ) );
update_post_meta( $m, 'clanbite_match_visibility', 'team_admins' );
$ok( 'a published squad of a match restricted to team admins is not shown to a visitor, a player or the other team', array() === Match_Squad::view( $m, 0 ) && array() === Match_Squad::view( $m, $a1 ) && array() === Match_Squad::view( $m, $b1 ) );
$ok( 'but is to those who may see the match', 3 === $count( Match_Squad::view( $m, $capA )['home'] ) );
wp_set_current_user( 0 );
$ok( 'REST gives the same plain answer for a match that cannot be seen', 404 === rest_do_request( new WP_REST_Request( 'GET', "/clanbite/v1/matches/$m/squad" ) )->get_status() );
update_post_meta( $m, 'clanbite_match_visibility', 'public' );

// A site can hide a player.
add_filter( 'clanbite_match_squad_player_visible', static fn( bool $v, int $user ): bool => $a2 === $user ? false : $v, 10, 2 );
$names = array_column( Match_Squad::view( $m, 0 )['home']['starters'], 'user' );
$ok( 'a filter can hide a player from a squad', ! in_array( $a2, $names, true ) && in_array( $a1, $names, true ) );
remove_all_filters( 'clanbite_match_squad_player_visible' );

// The blocks.
$render = static function ( string $block, array $attrs = array(), array $context = array() ) use ( $m ): string {
	return ( new WP_Block( parse_blocks( '<!-- wp:clanbite/' . $block . ' ' . wp_json_encode( (object) $attrs ) . ' /-->' )[0], $context + array( 'postId' => $m, 'postType' => 'clanbite_match' ) ) )->render();
};
Match_Squad::save( $m, 'home', array_merge( $pick, array( 'published' => true ) ), $capA );
wp_set_current_user( 0 );
$html = $render( 'match-squad' );
$ok( 'the squad block shows a published squad to a visitor: numbers, names, positions and the Alpha heading', false !== strpos( $html, 'zzsq Alpha' ) && false !== strpos( $html, 'Scrum-half' ) && false !== strpos( $html, '>9<' ) && false !== strpos( $html, 'Substitutes' ), wp_strip_all_tags( $html ) );
$ok( 'with no photos', false === strpos( $html, '<img' ) );
Match_Squad::save( $m, 'home', $pick, $capA );
$ok( 'and prints nothing at all once the squad is taken back', '' === trim( $render( 'match-squad' ) ) );
wp_set_current_user( $capA );
$mine = $render( 'match-squad' );
$ok( 'its own captain still sees it, told that only they can', false !== strpos( $mine, 'Scrum-half' ) && false !== strpos( $mine, 'Only you can see this squad' ), wp_strip_all_tags( $mine ) );
wp_set_current_user( $capB );
$ok( 'the other team\'s captain sees nothing of it', '' === trim( $render( 'match-squad' ) ) );
Match_Squad::save( $m, 'home', array_merge( $pick, array( 'published' => true ) ), $capA );

// The picker.
$form = static function ( int $viewer ) use ( $render ): string {
	wp_set_current_user( $viewer );

	return $render( 'match-squad-editor' );
};
$ok( 'the picker is printed for the captain, with every player on the team and the squad filled in', false !== strpos( $form( $capA ), 'data-side="home"' ) && false === strpos( $form( $capA ), 'data-side="away"' ) && 4 === substr_count( $form( $capA ), '<tr data-user=' ) );
$ok( 'with the shirt numbers picked, and the sport\'s positions to choose from', false !== strpos( $form( $capA ), 'value="9"' ) && false !== strpos( $form( $capA ), 'Loosehead prop' ) );
$ok( 'it has the sport\'s limits (15 starters, 8 substitutes)', false !== strpos( $form( $capA ), 'data-max-starters="15"' ) && false !== strpos( $form( $capA ), 'data-max-bench="8"' ) );
$ok( 'and prints nothing for a visitor, a player or an outsider', '' === trim( $form( 0 ) ) && '' === trim( $form( $a1 ) ) && '' === trim( $form( $out ) ) );
$ok( 'the other team\'s captain gets only their own side', false !== strpos( $form( $capB ), 'data-side="away"' ) && false === strpos( $form( $capB ), 'data-side="home"' ) && false === strpos( $form( $capB ), 'zzsqa1' ) );
$ok( 'a captain sees what each player said about the match', false !== strpos( $form( $capA ), 'No reply' ) );
Kernowdev\Clanbite\Events\Event_Rsvp_Data_Access::set_user_rsvp( 'match', $m, $a1, 'accepted' );
Kernowdev\Clanbite\Events\Event_Rsvp_Data_Access::set_user_rsvp( 'match', $m, $out, 'accepted' );
$f = $form( $capA );
$ok( 'now one is Available (a stranger\'s reply is not on the list at all)', false !== strpos( $f, 'Available' ) && false === strpos( $f, 'zzsqout' ) );

// The team's squad.
wp_set_current_user( 0 );
Squad::save( $A, array( $a1 => array( 'number' => 9, 'position' => 'rugby_scrum_half' ), $a2 => array( 'number' => 10, 'position' => 'rugby_fly_half' ) ) );
$squad_html = $render( 'team-squad', array(), array( 'postId' => $A, 'postType' => 'clanbite_team' ) );
$ok( 'the team squad block lists numbered players under their position', false !== strpos( $squad_html, 'Scrum-half' ) && false !== strpos( $squad_html, 'Fly-half' ) && false !== strpos( $squad_html, '>9<' ), wp_strip_all_tags( $squad_html ) );
$ok( 'a player with neither a number nor a position is not in it', false === strpos( $squad_html, 'zzsqa3' ) && false === strpos( $squad_html, 'zzsqcapa' ) );
$ok( 'and it has no photos unless asked', false === strpos( $squad_html, '<img' ) );
$empty_team = (int) wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => 'zzsq empty', 'post_status' => 'publish' ) );
$ok( 'a team with nobody numbered shows nothing', '' === trim( $render( 'team-squad', array(), array( 'postId' => $empty_team, 'postType' => 'clanbite_team' ) ) ) );

// The match page asks only the teams' players whether they are playing.
wp_set_current_user( $a1 );
$rsvp = static fn( int $viewer ): string => ( function () use ( $viewer, $render ) {
	wp_set_current_user( $viewer );

	return $render( 'event-rsvp', array( 'onlyTeams' => true, 'showAttendees' => false ) );
} )();
$ok( 'the availability question is asked of a player on one of the teams', '' !== trim( $rsvp( $a1 ) ) && '' !== trim( $rsvp( $b1 ) ) );
$ok( 'and not of an outsider or a visitor', '' === trim( $rsvp( $out ) ) && '' === trim( $rsvp( 0 ) ) );
wp_set_current_user( $out );
$ok( 'without the option the block is as it always was, for anyone who can see the match', '' !== trim( $render( 'event-rsvp', array( 'showAttendees' => false ) ) ) );

// One save at a time: the squad is saved under a lock that is taken for the save and not left held.
$lock = 'cb_squad_' . $m . '_home';
$ok( 'a save leaves the match\'s squad lock free for the next one', true === $try( array_merge( $pick, array( 'published' => true ) ) ) && true === clanbite_lock_acquire( $lock ) );
clanbite_lock_release( $lock );

// A stale position (sport changed) still shows.
update_option( 'clanbite_matches_settings', array( 'sport' => 'football' ) );
$stale = Match_Squad::view( $m, 0 )['home']['starters'][1];
$ok( 'a position picked under one sport still has its name after the site changes sport', 'Fly-half' === $stale['label'] );

// Sports without squads do not offer the picker.
$ok( 'a sport with a squad size offers the picker', Match_Squad::enabled( $m ) );
update_option( 'clanbite_matches_settings', array( 'sport' => 'tennis' ) );
$ok( 'tennis, which has no squads, does not', ! Match_Squad::enabled( $m ) );
update_option( 'clanbite_matches_settings', array( 'sport' => 'esports' ) );
$ok( 'and neither does esports', ! Match_Squad::enabled( $m ) );
add_filter( 'clanbite_match_squad_enabled', '__return_true' );
$ok( 'unless a site turns it on', Match_Squad::enabled( $m ) );
remove_filter( 'clanbite_match_squad_enabled', '__return_true' );

exit( $t->finish() );
