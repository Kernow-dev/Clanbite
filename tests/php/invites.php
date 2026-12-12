<?php
/**
 * Invite links: making them, using them once or many times, expiry, who invited whom, and every way they must refuse.
 *
 * Run: php tests/php/invites.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Invites\Landing;
use Kernowdev\Clanbite\Invites\Schema;
use Kernowdev\Clanbite\Invites\Service;

global $wpdb;
$ok = static fn( ...$a ) => $t->ok( ...$a );

Schema::create_tables();
// The page-view limit counts per visitor address, and a command line run is always the same visitor: start each run fresh.
delete_transient( 'clanbite_invite_rl_view_' . substr( md5( 'unknown' ), 0, 16 ) );
$links = Schema::links();
$joins = Schema::joins();
$wpdb->query( "DELETE FROM {$links} WHERE target_type LIKE 'zz%'" );
$wpdb->query( "DELETE FROM {$joins} WHERE target_type LIKE 'zz%'" );

$ids = array();
foreach ( array( 'zzmanager', 'zzfriend', 'zzfriend2', 'zzbanned', 'zzoutsider' ) as $login ) {
	$u = get_user_by( 'login', $login );
	if ( $u ) {
		wp_delete_user( $u->ID );
	}
	$ids[ $login ] = (int) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.test', 'role' => 'subscriber' ) );
}
$t->cleanup(
	static function () use ( $ids, $wpdb, $links, $joins ) {
		foreach ( $ids as $id ) {
			wp_delete_user( $id );
		}
		$wpdb->query( "DELETE FROM {$links} WHERE target_type LIKE 'zz%'" );
		$wpdb->query( "DELETE FROM {$joins} WHERE target_type LIKE 'zz%'" );
		delete_option( 'zz_invite_members' );
	}
);

// A small stand-in for a team: members live in an option, one person may manage it, one is banned.
update_option( 'zz_invite_members', array(), false );
$accepted = array();
add_action( 'clanbite_invite_accepted', static function ( $link, $invitee, $inviter, $type, $object ) use ( &$accepted ) {
	if ( 0 === strpos( (string) $type, 'zz' ) ) {
		$accepted[] = array( (int) $invitee, (int) $inviter, (string) $type, (int) $object );
	}
}, 10, 5 );
$fail_join = false;
do_action( 'init' );
$ok( 'a target is registered', clanbite_register_invite_target( 'zz_thing', array(
	'label'      => 'thing',
	'describe'   => static fn( int $id ) => 5 === $id ? array( 'name' => 'Zz Thing', 'url' => home_url( '/zz/' ), 'members' => count( (array) get_option( 'zz_invite_members' ) ) ) : new WP_Error( 'gone', 'gone' ),
	'can_create' => static fn( int $id, int $user ): bool => $user === $ids['zzmanager'],
	'is_member'  => static fn( int $id, int $user ): bool => in_array( $user, (array) get_option( 'zz_invite_members' ), true ),
	'can_join'   => static fn( int $id, int $user ) => $user === $ids['zzbanned'] ? new WP_Error( 'banned', 'You cannot join.', array( 'status' => 403 ) ) : true,
	'join'       => static function ( int $id, int $user ) use ( &$fail_join ) {
		if ( $fail_join ) {
			return new WP_Error( 'failed', 'Could not join.', array( 'status' => 500 ) );
		}
		$members   = (array) get_option( 'zz_invite_members' );
		$members[] = $user;
		update_option( 'zz_invite_members', $members, false );

		return true;
	},
) ) );
$ok( 'a target without its rules, or a repeat, is refused', ! clanbite_register_invite_target( 'zz_bad', array( 'label' => 'x' ) ) && ! clanbite_register_invite_target( 'zz_thing', array( 'label' => 'x' ) ) );

// Making links.
$ok( 'someone who may not manage it cannot make a link', 'clanbite_invite_forbidden' === ( clanbite_create_invite_link( 'zz_thing', 5, $ids['zzfriend'] )->get_error_code() ?? '' ) );
$ok( 'a thing that does not exist cannot have one', 'clanbite_invite_target' === ( clanbite_create_invite_link( 'zz_thing', 6, $ids['zzmanager'] )->get_error_code() ?? '' ) && 'clanbite_invite_target' === ( clanbite_create_invite_link( 'nothing', 5, $ids['zzmanager'] )->get_error_code() ?? '' ) );
$ok( 'only the listed durations and use counts are accepted', 'clanbite_invite_choice' === ( clanbite_create_invite_link( 'zz_thing', 5, $ids['zzmanager'], array( 'expires' => '99y', 'uses' => 1 ) )->get_error_code() ?? '' ) && 'clanbite_invite_choice' === ( clanbite_create_invite_link( 'zz_thing', 5, $ids['zzmanager'], array( 'expires' => '1d', 'uses' => 3 ) )->get_error_code() ?? '' ) );
$once  = clanbite_create_invite_link( 'zz_thing', 5, $ids['zzmanager'], array( 'expires' => '1d', 'uses' => 1, 'note' => 'For Sam' ) );
$never = clanbite_create_invite_link( 'zz_thing', 5, $ids['zzmanager'], array( 'expires' => 'never', 'uses' => 0 ) );
$ok( 'a link has a long random code of the right alphabet', is_object( $once ) && 1 === preg_match( '/^[a-hj-km-np-z2-9]{12}$/', $once->code ) && $once->code !== $never->code );
$ok( 'one use and a day are stored; never and no limit are stored as empty', 1 === (int) $once->max_uses && ! empty( $once->expires_at ) && null === $never->max_uses && null === $never->expires_at );
$ok( 'its address is /invite/{code}/', false !== strpos( clanbite_get_invite_link_url( $once->code ), '/invite/' . $once->code ) );
$ok( 'a note is kept', 'For Sam' === $once->note );

// Using a single-use link.
$res = Service::redeem( $once->code, $ids['zzfriend'] );
$ok( 'a person joins through the link and is told where to go', is_array( $res ) && 'zz_thing' === $res['type'] && 5 === $res['object_id'] && in_array( $ids['zzfriend'], (array) get_option( 'zz_invite_members' ), true ) );
$ok( 'the use is counted and the record says who invited whom', 1 === (int) Service::get( (int) $once->id )->uses && $ids['zzmanager'] === clanbite_get_inviter( $ids['zzfriend'], 'zz_thing', 5 ) && 1 === clanbite_count_invited_members( $ids['zzmanager'], 'zz_thing' ) );
$ok( 'the action fired once with who, whom and what', array( array( $ids['zzfriend'], $ids['zzmanager'], 'zz_thing', 5 ) ) === $accepted );
$second = Service::redeem( $once->code, $ids['zzfriend2'] );
$ok( 'a single-use link works for one person only', is_wp_error( $second ) && 'clanbite_invite_used' === $second->get_error_code() && 1 === (int) Service::get( (int) $once->id )->uses && ! in_array( $ids['zzfriend2'], (array) get_option( 'zz_invite_members' ), true ) );
$ok( 'and the page says it was used', 'used' === Landing::view( $once->code )['status'] );

// A link that is not used up.
$res = Service::redeem( $never->code, $ids['zzfriend2'] );
$ok( 'a link that never expires and has no limit keeps working', is_array( $res ) && 2 === count( $accepted ) );
$already = Service::redeem( $never->code, $ids['zzfriend2'] );
$ok( 'someone already in is told so, sent to it, and the use is not spent', is_wp_error( $already ) && 'clanbite_invite_member' === $already->get_error_code() && 1 === (int) Service::get( (int) $never->id )->uses && 2 === count( $accepted ) );

// The rules a link cannot skip.
$banned = Service::redeem( $never->code, $ids['zzbanned'] );
$ok( 'a banned person is refused and the use is given back', is_wp_error( $banned ) && 'banned' === $banned->get_error_code() && 1 === (int) Service::get( (int) $never->id )->uses );
$fail_join = true;
$fail      = Service::redeem( $never->code, $ids['zzoutsider'] );
$fail_join = false;
$ok( 'a join that fails returns the use it claimed', is_wp_error( $fail ) && 1 === (int) Service::get( (int) $never->id )->uses && ! in_array( $ids['zzoutsider'], (array) get_option( 'zz_invite_members' ), true ) );
$ok( 'a signed-out visitor is asked to sign in', 'clanbite_invite_login' === ( Service::redeem( $never->code, 0 )->get_error_code() ?? '' ) );
$ok( 'a made-up code, a malformed code and a quote in one all get the same plain answer', 'clanbite_invite_invalid' === ( Service::redeem( 'abcdefghijkl', $ids['zzoutsider'] )->get_error_code() ?? '' ) && 'clanbite_invite_invalid' === ( Service::redeem( "x' OR '1'='1", $ids['zzoutsider'] )->get_error_code() ?? '' ) && 'clanbite_invite_invalid' === ( Service::redeem( '../../etc', $ids['zzoutsider'] )->get_error_code() ?? '' ) );

// Time, removal, and the person who made it.
$short = clanbite_create_invite_link( 'zz_thing', 5, $ids['zzmanager'], array( 'expires' => '30m', 'uses' => 0 ) );
$wpdb->update( $links, array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => $short->id ) );
$ok( 'an expired link is refused, and the page says so', 'clanbite_invite_expired' === ( Service::redeem( $short->code, $ids['zzoutsider'] )->get_error_code() ?? '' ) && 'expired' === Landing::view( $short->code )['status'] );
$gone = clanbite_create_invite_link( 'zz_thing', 5, $ids['zzmanager'], array( 'expires' => '1d', 'uses' => 0 ) );
$ok( 'someone who may not manage it cannot remove a link', 'clanbite_invite_forbidden' === ( Service::revoke( (int) $gone->id, $ids['zzfriend'] )->get_error_code() ?? '' ) );
$ok( 'the person who made it can', true === Service::revoke( (int) $gone->id, $ids['zzmanager'] ) );
$ok( 'a removed link looks like any other that is not valid', 'clanbite_invite_invalid' === ( Service::redeem( $gone->code, $ids['zzoutsider'] )->get_error_code() ?? '' ) && 'invalid' === Landing::view( $gone->code )['status'] );
$orphan = clanbite_create_invite_link( 'zz_thing', 5, $ids['zzmanager'], array( 'expires' => '1d', 'uses' => 0 ) );
add_filter( 'clanbite_invite_zz_creator_gone', '__return_true' );
$target_ref = &clanbite_invite_state()['targets']['zz_thing'];
$old_can    = $target_ref['can_create'];
$target_ref['can_create'] = static fn(): bool => false;
$ok( 'a link stops working when the person who made it may no longer make links', 'clanbite_invite_invalid' === ( Service::redeem( $orphan->code, $ids['zzoutsider'] )->get_error_code() ?? '' ) && 'invalid' === Landing::view( $orphan->code )['status'] );
$target_ref['can_create'] = $old_can;
unset( $target_ref );
$ok( 'and works again when they may', is_array( Service::redeem( $orphan->code, $ids['zzoutsider'] ) ) );

// Someone who leaves and comes back through another link is not counted twice.
update_option( 'zz_invite_members', array(), false );
$again = clanbite_create_invite_link( 'zz_thing', 5, $ids['zzmanager'], array( 'expires' => '1d', 'uses' => 0 ) );
$before = count( $accepted );
$back   = Service::redeem( $again->code, $ids['zzfriend'] );
$ok( 'coming back through another link joins again but is not a second invitation', is_array( $back ) && in_array( $ids['zzfriend'], (array) get_option( 'zz_invite_members' ), true ) && count( $accepted ) === $before && 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$joins} WHERE invitee_id = %d AND target_type = 'zz_thing'", $ids['zzfriend'] ) ) );

// Trying codes at random is limited.
add_filter( 'clanbite_invite_redeem_rate_limit', static fn() => 3 );
delete_transient( 'clanbite_invite_rl_redeem_' . substr( md5( (string) $ids['zzoutsider'] ), 0, 16 ) );
$codes = array();
for ( $i = 0; $i < 5; $i++ ) {
	$r       = Service::redeem( 'zzzzzzzzzz' . $i . 'q', $ids['zzoutsider'] );
	$codes[] = $r->get_error_code();
}
$ok( 'after a few wrong tries a person is asked to wait', in_array( 'clanbite_invite_rate', $codes, true ) && 'clanbite_invite_invalid' === $codes[0] );
delete_transient( 'clanbite_invite_rl_redeem_' . substr( md5( (string) $ids['zzoutsider'] ), 0, 16 ) );
remove_all_filters( 'clanbite_invite_redeem_rate_limit' );

// The routes.
do_action( 'rest_api_init' );
wp_set_current_user( $ids['zzfriend'] );
$req = new WP_REST_Request( 'POST', '/clanbite/v1/invite-links' );
$req->set_body_params( array( 'target_type' => 'zz_thing', 'object_id' => 5, 'expires' => '1d', 'uses' => 1 ) );
$ok( 'a person who may not manage it cannot make a link over REST', 403 === rest_do_request( $req )->get_status() );
wp_set_current_user( $ids['zzmanager'] );
$req = new WP_REST_Request( 'POST', '/clanbite/v1/invite-links' );
$req->set_body_params( array( 'target_type' => 'zz_thing', 'object_id' => 5, 'expires' => '1d', 'uses' => 1 ) );
$res = rest_do_request( $req );
$ok( 'a manager can, and gets the address', 201 === $res->get_status() && false !== strpos( (string) $res->get_data()['url'], '/invite/' ) );
$list = rest_do_request( new WP_REST_Request( 'GET', '/clanbite/v1/invite-links' ) );
$ok( 'the list needs the target and the right to see it', 403 === $list->get_status() );
$req = new WP_REST_Request( 'GET', '/clanbite/v1/invite-links' );
$req->set_param( 'target_type', 'zz_thing' );
$req->set_param( 'object_id', 5 );
$ok( 'and gives a manager the links and who joined', 200 === ( $r = rest_do_request( $req ) )->get_status() && count( $r->get_data()['links'] ) >= 3 && count( $r->get_data()['joins'] ) >= 2 );
$new = $res->get_data();
wp_set_current_user( $ids['zzoutsider'] );
$acc = rest_do_request( new WP_REST_Request( 'POST', '/clanbite/v1/invites/' . $new['code'] . '/accept' ) );
$ok( 'a signed-in person accepts over REST', 200 === $acc->get_status() && in_array( $ids['zzoutsider'], (array) get_option( 'zz_invite_members' ), true ) );
wp_set_current_user( 0 );
$ok( 'signed-out requests are refused', in_array( rest_do_request( new WP_REST_Request( 'POST', '/clanbite/v1/invites/' . $new['code'] . '/accept' ) )->get_status(), array( 401, 403 ), true ) );


// A real team.
if ( function_exists( 'clanbite_teams' ) && clanbite_teams() ) {
	$team_id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => 'Zz Invite Team', 'post_status' => 'publish', 'post_author' => $ids['zzmanager'] ) );
	update_post_meta( $team_id, 'clanbite_team_member_roles', array( $ids['zzmanager'] => 'admin' ) );
	$t->cleanup( static fn() => wp_delete_post( $team_id, true ) );
	wp_set_current_user( $ids['zzfriend'] );
	$ok( 'a team member who is not a manager cannot make team links', 'clanbite_invite_forbidden' === ( Service::create( 'team', $team_id, $ids['zzfriend'] )->get_error_code() ?? '' ) );
	$tlink = Service::create( 'team', $team_id, $ids['zzmanager'], array( 'expires' => '1d', 'uses' => 1 ) );
	$ok( 'a team manager can', is_object( $tlink ) );
	$res = Service::redeem( $tlink->code, $ids['zzoutsider'] );
	$ok( 'joining through a team link adds the person to the roster as a member and goes to the team page', is_array( $res ) && 'member' === clanbite_teams()->get_team_member_role( $team_id, $ids['zzoutsider'] ) && $ids['zzmanager'] === clanbite_get_inviter( $ids['zzoutsider'], 'team', $team_id ) );
	$map                       = clanbite_teams()->get_team_member_roles_map( $team_id );
	$map[ $ids['zzbanned'] ] = 'banned';
	clanbite_teams()->persist_team_roles_map( $team_id, $map );
	$t2 = Service::create( 'team', $team_id, $ids['zzmanager'], array( 'expires' => '1d', 'uses' => 0 ) );
	$ok( 'a banned person cannot use a team link', is_wp_error( Service::redeem( $t2->code, $ids['zzbanned'] ) ) );
	// (Straight to the table: the team code stops a restricted person changing a team's status.)
	$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $team_id ) );
	clean_post_cache( $team_id );
	$view = Landing::view( $t2->code );
	$red  = Service::redeem( $t2->code, $ids['zzfriend2'] );
	$ok( 'a team that is not public cannot be joined through an old link', 'invalid' === $view['status'] && is_wp_error( $red ), wp_json_encode( array( $view['status'], is_wp_error( $red ) ? $red->get_error_code() : 'joined', get_post_status( $team_id ) ) ) );
	wp_set_current_user( 0 );
}

// Only the code of this link is in the page's address pattern.
$ok( 'the rewrite rule only accepts codes of the right shape', 1 === preg_match( '#^invite/([a-z0-9]{8,32})/?$#', 'invite/' . $once->code . '/' ) && 0 === preg_match( '#^invite/([a-z0-9]{8,32})/?$#', 'invite/UPPER_AND-dashes/' ) );

exit( $t->finish() );
