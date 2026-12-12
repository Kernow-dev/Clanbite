<?php
/**
 * Conversations between team captains about a challenge: sides, messages, proposals, the outcome, blocks, pictures and the signed
 * exchange between two sites (this site plays both). Rolled back.
 *
 * Run: php tests/php/challenge-threads.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Cross_Site_Match_Sync as Sync;
use Kernowdev\Clanbite\Extensions\Teams\Challenge_Blocks as Blocks;
use Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads as T;
use Kernowdev\Clanbite\Extensions\Teams\Challenge_Thread_Peer as Peer;
use Kernowdev\Clanbite\Extensions\Teams\Team_Challenges;

global $wpdb;
T::create_tables();
\Kernowdev\Clanbite\Extensions\Matches\Match_Events::create_table();
$wpdb->query( 'SET autocommit=0' );
$wpdb->query( 'START TRANSACTION' );
$t->cleanup(
	static function () use ( $wpdb ): void {
		$wpdb->query( 'ROLLBACK' );
		$wpdb->query( 'SET autocommit=1' );
		wp_cache_flush();
	}
);
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'clanbite_site_connections_enabled', '__return_true' );
add_filter( 'clanbite_match_evidence_trust_upload', '__return_true' );
do_action( 'rest_api_init' );
$_SERVER['REMOTE_ADDR'] = '203.0.113.20';

$run  = 'zzct' . wp_rand( 1000, 9999 );
$user = static fn( string $n, string $role = 'subscriber' ): int => (int) wp_insert_user( array( 'user_login' => $run . $n, 'user_pass' => wp_generate_password( 24 ), 'user_email' => "$run$n@example.invalid", 'role' => $role ) );
$admin    = $user( 'admin', 'administrator' );
$alice    = $user( 'alice' );
$bob      = $user( 'bob' );
$mia      = $user( 'mia' );
$stranger = $user( 'stranger' );
$team     = static function ( string $n, array $roles ) use ( $run ): int {
	$id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => "$run $n", 'post_name' => "$run-$n", 'post_status' => 'publish', 'post_author' => array_key_first( $roles ) ) );
	update_post_meta( $id, 'clanbite_team_member_roles', $roles );
	return (int) $id;
};
$red  = $team( 'red', array( $alice => 'admin', $mia => 'member' ) );
$blue = $team( 'blue', array( $bob => 'admin' ) );
$ok   = static fn( ...$a ) => $t->ok( ...$a );
$api  = static function ( int $as, string $method, string $path, ?array $body = null ) {
	wp_set_current_user( $as );
	$query = array();
	if ( str_contains( $path, '?' ) ) {
		list( $path, $qs ) = explode( '?', $path, 2 );
		parse_str( $qs, $query );
	}
	$r = new WP_REST_Request( $method, "/clanbite/v1/$path" );
	foreach ( $query as $k => $v ) {
		$r->set_param( $k, $v );
	}
	if ( null !== $body ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( (string) wp_json_encode( $body ) );
	}
	return rest_do_request( $r );
};
$challenge = static function ( int $as, int $to, int $from, string $msg = 'Fancy a game?' ) use ( $run ): array {
	wp_set_current_user( $as );
	$r = new WP_REST_Request( 'POST', '/clanbite/v1/team-challenges' );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( (string) wp_json_encode( array( 'team_id' => $to, 'challenge_nonce' => wp_create_nonce( 'clanbite_team_challenge_' . $to ), 'challenger_team_id' => $from, 'message' => $msg, 'proposed_scheduled_at' => gmdate( 'Y-m-d H:i', time() + 3 * DAY_IN_SECONDS ) ) ) );
	$res = rest_do_request( $r );
	return array( $res->get_status(), (array) $res->get_data() );
};

// Guests: a site (or a spam check) can refuse them; signed-in people are never checked by that filter; IPv6 is counted per /64.
$guest = static function ( int $to ) {
	wp_set_current_user( 0 );
	$r = new WP_REST_Request( 'POST', '/clanbite/v1/team-challenges' );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( (string) wp_json_encode( array( 'team_id' => $to, 'challenge_nonce' => wp_create_nonce( 'clanbite_team_challenge_' . $to ) ) ) );
	return rest_do_request( $r );
};
$block_guests = static fn(): bool => false;
add_filter( 'clanbite_team_challenge_guest_allowed', $block_guests );
$ok( 'a site can turn guest challenges off', 403 === $guest( $red )->get_status() && 'clanbite_challenge_guests_off' === ( $guest( $red )->get_data()['code'] ?? '' ) );
$gate_method = new ReflectionMethod( \Kernowdev\Clanbite\Extensions\Teams\Team_Challenges::class, 'guest_challenge_gate' );
$gate_inst   = ( new ReflectionClass( \Kernowdev\Clanbite\Extensions\Teams\Team_Challenges::class ) )->newInstanceWithoutConstructor();
wp_set_current_user( $bob );
$ok( 'and that does not stop a signed-in captain', true === $gate_method->invoke( $gate_inst, $red, new WP_REST_Request( 'POST', '/clanbite/v1/team-challenges' ) ) );
remove_filter( 'clanbite_team_challenge_guest_allowed', $block_guests );
$ok( 'with the filter removed a guest gets past it (the rest is checked as before)', 'clanbite_challenge_guests_off' !== ( $guest( $red )->get_data()['code'] ?? '' ) );
// The per-team switch.
update_post_meta( $red, 'clanbite_team_accept_guest_challenges', false );
$team_off = $guest( $red );
$ok( 'a team can turn guest challenges off for itself', 403 === $team_off->get_status() && 'clanbite_challenge_guests_off' === ( $team_off->get_data()['code'] ?? '' ) );
$ok( 'only that team: another still takes them', 'clanbite_challenge_guests_off' !== ( $guest( $blue )->get_data()['code'] ?? '' ) && ! clanbite_team_accepts_guest_challenges( $red ) && clanbite_team_accepts_guest_challenges( $blue ) );
$ok( 'a team never saved either way means yes', ( delete_post_meta( $red, 'clanbite_team_accept_guest_challenges' ) || true ) && clanbite_team_accepts_guest_challenges( $red ) );
update_post_meta( $red, 'clanbite_team_accept_guest_challenges', false );
$ok( 'the option survives a save through the team entity', ( function () use ( $red ) { $store = clanbite_teams()->get_team_data_store(); $team = $store->read( $red ); $same = false === $team->get_accept_guest_challenges(); $team->set_accept_guest_challenges( true ); $store->update( $team ); return $same && clanbite_team_accepts_guest_challenges( $red ); } )() );
update_post_meta( $red, 'clanbite_team_accept_guest_challenges', false );
wp_set_current_user( 0 );
$render_button = static function ( int $team ): string {
	$block = new WP_Block( array( 'blockName' => 'clanbite/team-challenge-button', 'attrs' => array() ), array( 'postId' => $team, 'postType' => 'clanbite_team' ) );
	return (string) $block->render();
};
$html_off = $render_button( $red );
$ok( 'a signed-out visitor is offered sign in, not a form', false !== strpos( $html_off, 'wp-login.php' ) && false === strpos( $html_off, 'challenge_nonce' ) );
delete_post_meta( $red, 'clanbite_team_accept_guest_challenges' );
$limiter = new ReflectionMethod( \Kernowdev\Clanbite\Extensions\Teams\Team_Challenges::class, 'rate_limit_challenge_submission' );
$limit1  = static fn(): int => 2;
add_filter( 'clanbite_team_challenge_rate_limit', $limit1 );
$teams_ext = \Kernowdev\Clanbite\Extensions\Teams\Team_Challenges::class;
$inst      = ( new ReflectionClass( $teams_ext ) )->newInstanceWithoutConstructor();
$hits      = array();
foreach ( array( '2001:db8:abcd:12::1', '2001:db8:abcd:12::2', '2001:db8:abcd:12:ffff:ffff:ffff:ffff' ) as $addr ) {
	$_SERVER['REMOTE_ADDR'] = $addr;
	$hits[]                 = $limiter->invoke( $inst, 'zz_v6' );
}
$_SERVER['REMOTE_ADDR'] = '2001:db8:abcd:13::1';
$other_block            = $limiter->invoke( $inst, 'zz_v6' );
remove_filter( 'clanbite_team_challenge_rate_limit', $limit1 );
delete_transient( 'clanbite_ch_' . md5( 'zz_v6|' . bin2hex( substr( inet_pton( '2001:db8:abcd:12::1' ), 0, 8 ) ) . '::/64' ) );
delete_transient( 'clanbite_ch_' . md5( 'zz_v6|' . bin2hex( substr( inet_pton( '2001:db8:abcd:13::1' ), 0, 8 ) ) . '::/64' ) );
unset( $_SERVER['REMOTE_ADDR'] );
$ok( 'three addresses in one IPv6 /64 share one allowance, so rotating them does not reset it', array( true, true, false ) === $hits );
$ok( 'while another /64 has its own', true === $other_block );

// A challenge between two teams here opens a conversation.
list( $code, $made ) = $challenge( $bob, $red, $blue );
$cid    = (int) ( $made['challenge_id'] ?? 0 );
$thread = T::by_challenge( $cid );
$ok( 'a challenge is made', 201 === $code && $cid > 0, $made );
$ok( 'and opens a conversation between the two teams', is_array( $thread ) && $red === $thread['local_team_id'] && $blue === $thread['peer_team_id'] && 'pending' === $thread['status'] && 'host' === $thread['role'] );
$id = (int) $thread['id'];
$ok( 'whose first entry is the challenger\'s message', 'open' === T::messages( $id )[0]['kind'] && 'Fancy a game?' === T::messages( $id )[0]['body'] );
$ok( 'each captain is on their own side', 'a' === T::side_of( $thread, $alice ) && 'b' === T::side_of( $thread, $bob ) && '' === T::side_of( $thread, $stranger ) && '' === T::side_of( $thread, $mia ) );
$ok( 'a stranger and a visitor cannot open it', 404 === $api( $stranger, 'GET', "challenge-threads/$id" )->get_status() && 401 === $api( 0, 'GET', "challenge-threads/$id" )->get_status() );
$ok( 'a plain member cannot either', 404 === $api( $mia, 'GET', "challenge-threads/$id" )->get_status() );
if ( function_exists( 'clanbite_realtime_user_can_type' ) ) {
	$ok( 'only the two captains may show they are typing in it', clanbite_realtime_user_can_type( "clanbite.thread.$id", $alice ) && clanbite_realtime_user_can_type( "clanbite.thread.$id", $bob ) && ! clanbite_realtime_user_can_type( "clanbite.thread.$id", $stranger ) && ! clanbite_realtime_user_can_type( "clanbite.thread.$id", $mia ) && ! clanbite_realtime_user_can_type( "clanbite.thread.$id", 0 ) );
}
$ok( 'each team lists it', 1 === count( $api( $alice, 'GET', "teams/$red/threads" )->get_data()['threads'] ) && 1 === count( $api( $bob, 'GET', "teams/$blue/threads" )->get_data()['threads'] ) );
$ok( 'and not another team\'s list', 403 === $api( $bob, 'GET', "teams/$red/threads" )->get_status() );

// Talking.
$r = $api( $bob, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'text', 'body' => 'We can play Friday' ) );
$ok( 'a captain writes', 200 === $r->get_status() && 'We can play Friday' === ( $r->get_data()['messages'][0]['body'] ?? '' ), $r->get_data() );
$ok( 'the other team has it unread', 1 === T::unread( T::get( $id ), $alice, 'a' ) );
$seen = $api( $alice, 'GET', "challenge-threads/$id?read=1" )->get_data();
$ok( 'reading marks it read', 0 === T::unread( T::get( $id ), $alice, 'a' ) && false === $seen['messages'][1]['mine'] );
$ok( 'a stranger cannot write', 404 === $api( $stranger, 'POST', "challenge-threads/$id/messages", array( 'body' => 'hi' ) )->get_status() );
$ok( 'an empty message is refused', 400 === $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'body' => '  ' ) )->get_status() );
$html = $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'body' => '<script>alert(1)</script>Hi <b>there</b>' ) )->get_data();
$ok( 'markup is stripped', false === strpos( wp_json_encode( $html ), '<script' ) && false === strpos( wp_json_encode( $html ), '<b>' ) );
$ok( 'a person cannot post an outcome or an open message', 400 === $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'outcome', 'body' => 'x', 'data' => array( 'status' => 'accepted' ) ) )->get_status() && 400 === $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'open', 'body' => 'x' ) )->get_status() );

// Pictures.
$pic = wp_tempnam( 'zzpic' );
imagepng( imagecreatetruecolor( 30, 20 ), $pic );
$send = static function ( int $as, int $thread_id, array $paths ) {
	wp_set_current_user( $as );
	$request = new WP_REST_Request( 'POST', "/clanbite/v1/challenge-threads/$thread_id/messages" );
	$request->set_param( 'body', 'a picture' );
	$request->set_file_params( array( 'files' => array( 'name' => array_map( static fn( $i ) => "s$i.png", array_keys( $paths ) ), 'tmp_name' => array_values( $paths ), 'size' => array_map( 'filesize', $paths ), 'error' => array_fill( 0, count( $paths ), UPLOAD_ERR_OK ) ) ) );
	return rest_do_request( $request );
};
$res = $send( $alice, $id, array( $pic ) );
$ok( 'a captain can add a picture', 200 === $res->get_status() && 1 === count( $res->get_data()['messages'][0]['files'] ?? array() ), $res->get_data() );
$ok( 'at most three at once', 400 === $send( $alice, $id, array( $pic, $pic, $pic, $pic ) )->get_status() );
$php = wp_tempnam( 'zzphp' );
file_put_contents( $php, '<?php echo 1;' );
$ok( 'a script posing as a picture is refused', 415 === $send( $alice, $id, array( $php ) )->get_status() );
wp_delete_file( $php );

// Proposals.
$p = $api( $bob, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'proposal', 'body' => 'We will host', 'data' => array( 'type' => 'host', 'value' => 'proposer' ) ) );
$uid = (string) ( $p->get_data()['messages'][0]['uid'] ?? '' );
$ok( 'a captain proposes who hosts', 200 === $p->get_status() && 'open' === $p->get_data()['messages'][0]['state'], $p->get_data() );
$ok( 'a bad proposal is refused', 400 === $api( $bob, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'proposal', 'data' => array( 'type' => 'host', 'value' => 'banana' ) ) )->get_status() && 400 === $api( $bob, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'proposal', 'data' => array( 'type' => 'time', 'value' => 'whenever' ) ) )->get_status() );
$ok( 'the proposer cannot accept their own', 403 === $api( $bob, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'response', 'data' => array( 'to' => $uid, 'answer' => 'accept' ) ) )->get_status() );
$ok( 'an answer to something that does not exist is refused', 404 === $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'response', 'data' => array( 'to' => str_repeat( 'a', 24 ), 'answer' => 'accept' ) ) )->get_status() );
$ok( 'the other team accepts', 200 === $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'response', 'data' => array( 'to' => $uid, 'answer' => 'accept' ) ) )->get_status() );
$ok( 'it is recorded: blue (side b) hosts, which is the away team of red\'s copy', 'away' === ( T::get( $id )['agreed']['host'] ?? '' ) );
$ok( 'a proposal is answered once', 409 === $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'response', 'data' => array( 'to' => $uid, 'answer' => 'decline' ) ) )->get_status() );
$p2  = $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'proposal', 'data' => array( 'type' => 'custom', 'label' => 'Map', 'value' => 'Dust II' ) ) );
$uid2 = (string) $p2->get_data()['messages'][0]['uid'];
$ok( 'the proposer can withdraw', 200 === $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'response', 'data' => array( 'to' => $uid2, 'answer' => 'withdraw' ) ) )->get_status() && empty( T::get( $id )['agreed']['custom'] ) );
$p3   = $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'proposal', 'data' => array( 'type' => 'custom', 'label' => 'Map', 'value' => 'Dust II' ) ) );
$uid3 = (string) $p3->get_data()['messages'][0]['uid'];
$api( $bob, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'response', 'data' => array( 'to' => $uid3, 'answer' => 'accept' ) ) );
$ok( 'an agreed detail is kept', 'Dust II' === ( T::get( $id )['agreed']['custom']['Map'] ?? '' ) );

// The outcome.
$ok( 'a plain captain cannot answer the challenge', in_array( $api( $mia, 'POST', "challenge-threads/$id/outcome", array( 'answer' => 'accept' ) )->get_status(), array( 403, 404 ), true ) );
$ok( 'the challenger cannot accept their own challenge', 403 === $api( $bob, 'POST', "challenge-threads/$id/outcome", array( 'answer' => 'accept' ) )->get_status() );
$r = $api( $alice, 'POST', "challenge-threads/$id/outcome", array( 'answer' => 'accept', 'reason' => 'Looking forward to it' ) );
$th = T::get( $id );
$ok( 'the challenged captain accepts', 200 === $r->get_status() && 'accepted' === $th['status'] && $th['match_id'] > 0, $r->get_data() );
$ok( 'the match exists and carries what was agreed', 'away' === get_post_meta( $th['match_id'], 'clanbite_match_host_side', true ) && 'Dust II' === ( get_post_meta( $th['match_id'], 'clanbite_match_agreed_details', true )['Map'] ?? '' ) );
$kinds = array_column( T::messages( $id ), 'kind' );
$ok( 'and the conversation says so', in_array( 'outcome', $kinds, true ) );
$when = gmdate( 'Y-m-d H:i:s', time() + 5 * DAY_IN_SECONDS );
$tp   = $api( $bob, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'proposal', 'data' => array( 'type' => 'time', 'value' => $when ) ) )->get_data()['messages'][0]['uid'];
$api( $alice, 'POST', "challenge-threads/$id/messages", array( 'kind' => 'response', 'data' => array( 'to' => $tp, 'answer' => 'accept' ) ) );
$ok( 'an agreed time moves the match', $when === get_post_meta( $th['match_id'], 'clanbite_match_scheduled_at', true ) );

// What was agreed shows on the match page, with a way back to the conversation for the captains.
$render = static function ( int $as, int $match ): string {
	wp_set_current_user( $as );
	$parsed = parse_blocks( '<!-- wp:clanbite/match-arrangements /-->' );
	return ( new WP_Block( $parsed[0], array( 'postId' => $match, 'postType' => 'clanbite_match' ) ) )->render();
};
$page = $render( $alice, $th['match_id'] );
$ok( 'the match page says who hosts and shows the agreed details', false !== strpos( $page, 'Hosted by' ) && false !== strpos( $page, 'Dust II' ), $page );
$ok( 'a captain gets a link to the conversation', false !== strpos( $page, 'thread=' . $id ) );
$other = $render( $stranger, $th['match_id'] );
$ok( 'anyone else sees the arrangements but no link', false !== strpos( $other, 'Dust II' ) && false === strpos( $other, 'thread=' ) );
$ok( 'a match with nothing agreed prints nothing', '' === trim( $plain = $render( $alice, (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz plain', 'post_status' => 'publish' ) ) ) ), $plain );
$tabs = apply_filters( 'clanbite_team_subpages', array( 'messages' => array( 'label' => 'Messages' ) ) );
wp_set_current_user( $alice );
$tabs = apply_filters( 'clanbite_team_subpages', array( 'messages' => array( 'label' => 'Messages' ) ) );
$waiting = T::unread_total( $alice );
$ok( 'the Messages tab counts what is waiting', $waiting > 0 ? 'Messages (' . $waiting . ')' === $tabs['messages']['label'] : 'Messages' === $tabs['messages']['label'], $tabs );

// A declined challenge.
update_post_meta( $blue, 'clanbite_team_accept_challenges', 1 );
list( , $m2 ) = $challenge( $alice, $blue, $red, 'Rematch?' );
$t2 = T::by_challenge( (int) $m2['challenge_id'] );
$ok( 'a second challenge opens its own conversation', is_array( $t2 ) && (int) $t2['id'] !== $id );
$api( $bob, 'POST', "challenge-threads/{$t2['id']}/outcome", array( 'answer' => 'decline', 'reason' => 'Busy that week' ) );
$t2 = T::get( (int) $t2['id'] );
$ok( 'declining closes it with the reason', 'declined' === $t2['status'] && false !== strpos( end( T::messages( (int) $t2['id'] ) )['body'], 'Busy that week' ) );
$ok( 'and nobody can write in a declined conversation', 409 === $api( $alice, 'POST', "challenge-threads/{$t2['id']}/messages", array( 'body' => 'please?' ) )->get_status() );
$dbg = $api( $bob, 'GET', "challenge-threads/{$t2['id']}" )->get_data();
$ok( 'the declining captain can add one note about why', true === $api( $bob, 'GET', "challenge-threads/{$t2['id']}" )->get_data()['canReason'] && 200 === $api( $bob, 'POST', "challenge-threads/{$t2['id']}/messages", array( 'body' => 'Sorry, exams that week' ) )->get_status(), array( $dbg['status'], $dbg['me'], $dbg['canReason'] ) );
$ok( 'but only one', 409 === $api( $bob, 'POST', "challenge-threads/{$t2['id']}/messages", array( 'body' => 'And another thing' ) )->get_status() && false === $api( $bob, 'GET', "challenge-threads/{$t2['id']}" )->get_data()['canReason'] );
$ok( 'and the challenger never can', false === $api( $alice, 'GET', "challenge-threads/{$t2['id']}" )->get_data()['canReason'] );

// Blocking.
$blocked = $api( $alice, 'POST', "challenge-threads/$id/block", array() );
$ok( 'a captain blocks the other team', 200 === $blocked->get_status() && Blocks::is_blocked( $red, '', $blue ) && ! Blocks::is_blocked( $blue, '', $red ) );
$ok( 'the conversation goes quiet for both', 409 === $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'body' => 'x' ) )->get_status() && 409 === $api( $bob, 'POST', "challenge-threads/$id/messages", array( 'body' => 'x' ) )->get_status() );
list( $c3 ) = $challenge( $bob, $red, $blue, 'Pretty please' );
$ok( 'a blocked team\'s new challenge is refused like any other that is not taking challenges', 400 === $c3 );
$ok( 'the block is listed for the blocking team only', 1 === count( $api( $alice, 'GET', "teams/$red/thread-blocks" )->get_data()['blocks'] ) && 403 === $api( $bob, 'GET', "teams/$red/thread-blocks" )->get_status() );
$bid = (int) $api( $alice, 'GET', "teams/$red/thread-blocks" )->get_data()['blocks'][0]['id'];
$ok( 'the other team cannot lift it', 403 === $api( $bob, 'DELETE', "teams/$red/thread-blocks/$bid" )->get_status() );
$ok( 'the blocking team can', 200 === $api( $alice, 'DELETE', "teams/$red/thread-blocks/$bid" )->get_status() && ! Blocks::is_blocked( $red, '', $blue ) );
$ok( 'and the conversation opens again', 200 === $api( $alice, 'POST', "challenge-threads/$id/messages", array( 'body' => 'we are good' ) )->get_status() );
$ok( 'only an administrator blocks a whole site', 403 === $api( $alice, 'POST', "challenge-threads/$id/block", array( 'scope' => 'site' ) )->get_status() );

// Deleting a copy.
$api( $bob, 'DELETE', "challenge-threads/$id" );
$ok( 'one team deleting its copy hides it for them only', 404 === $api( $bob, 'GET', "challenge-threads/$id" )->get_status() && 200 === $api( $alice, 'GET', "challenge-threads/$id" )->get_status() && ! in_array( $id, array_column( $api( $bob, 'GET', "teams/$blue/threads" )->get_data()['threads'], 'id' ), true ) );
$api( $alice, 'DELETE', "challenge-threads/$id" );
$ok( 'both deleting removes it and its pictures', null === T::get( $id ) && ! is_dir( trailingslashit( wp_upload_dir()['basedir'] ) . "clanbite-threads/$id" ) );

// Between two sites. This site plays both: the other site's key is fetched from itself.
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) use ( &$sent ) {
		if ( str_contains( $url, 'site-sync-public-key' ) ) {
			return array( 'headers' => array(), 'body' => wp_json_encode( Sync::rest_site_sync_public_key( new WP_REST_Request( 'GET', '/' ) )->get_data() ), 'response' => array( 'code' => 200, 'message' => '' ), 'cookies' => array(), 'filename' => null );
		}
		if ( str_contains( $url, 'peer-thread' ) ) {
			$sent[] = array( 'url' => $url, 'args' => $args );
			return array( 'headers' => array(), 'body' => '{"ok":true}', 'response' => array( 'code' => 200, 'message' => '' ), 'cookies' => array(), 'filename' => null );
		}
		return $pre;
	},
	10,
	3
);
$sent    = array();
$here    = trailingslashit( home_url( '/' ) );
$gold    = $team( 'gold', array( $mia => 'admin' ) );
$from_peer = static function ( array $body ) use ( $here ) {
	$signed = Sync::sign_body( $body + array( 'v' => 1, 'ts' => time(), 'source_site' => $here ) );
	$r      = new WP_REST_Request( 'POST', '/clanbite/v1/peer-thread' );
	$r->set_header( 'x-clanbite-sync', $signed['header'] );
	$r->set_body( $signed['json'] );
	return rest_do_request( $r );
};
$uuid = wp_generate_uuid4();
$open = array( 'type' => 'open', 'thread' => $uuid, 'from_team' => array( 'id' => $blue, 'name' => 'Far Blue', 'url' => 'https://far.example/teams/blue/', 'logo' => '' ), 'to_team_id' => $gold, 'message' => array( 'uid' => str_repeat( 'a', 24 ), 'kind' => 'open', 'body' => 'We challenged you', 'data' => array( 'proposed_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ), 'author' => 'Captain Far' ) );
$ok( 'a signed notice that a team was challenged is taken', 200 === $from_peer( $open )->get_status() );
$g = T::by_uuid( $uuid );
$ok( 'it opens an unconfirmed guest conversation for that team', is_array( $g ) && 'guest' === $g['role'] && 0 === (int) $g['confirmed'] && $gold === $g['local_team_id'] && 'Far Blue' === $g['peer_team_name'] );
$ok( 'the same notice twice makes one', 200 === $from_peer( $open )->get_status() && 1 === count( array_filter( T::for_team( $gold ), static fn( $x ) => $x['uuid'] === $uuid ) ) );
$ok( 'until the team confirms it cannot reply', 409 === $api( $mia, 'POST', "challenge-threads/{$g['id']}/messages", array( 'body' => 'hello' ) )->get_status() );
$bad = new WP_REST_Request( 'POST', '/clanbite/v1/peer-thread' );
$bad->set_header( 'x-clanbite-sync', 'v1:' . time() . ':AAAA' );
$bad->set_body( wp_json_encode( $open + array( 'ts' => time(), 'source_site' => $here ) ) );
$ok( 'a bad signature is refused', 403 === rest_do_request( $bad )->get_status() );
$msg = static function ( string $uid, string $kind, string $body, array $data = array(), int $from = 0 ) use ( $uuid, $blue, $gold ): array {
	return array( 'type' => 'message', 'thread' => $uuid, 'from_team' => array( 'id' => $from ?: $blue ), 'to_team_id' => $gold, 'message' => array( 'uid' => $uid, 'kind' => $kind, 'body' => $body, 'data' => $data, 'author' => 'Captain Far' ) );
};
$from_peer( $msg( str_repeat( 'b', 24 ), 'text', 'Hi from far away' ) );
$ok( 'a message from the other site is stored on their side', 'Hi from far away' === ( T::messages( (int) $g['id'] )[1]['body'] ?? '' ) && 'b' === ( T::messages( (int) $g['id'] )[1]['side'] ?? '' ) );
$from_peer( $msg( str_repeat( 'b', 24 ), 'text', 'Hi from far away' ) );
$ok( 'and only once, however often it arrives', 2 === count( T::messages( (int) $g['id'] ) ) );
$from_peer( $msg( str_repeat( 'c', 24 ), 'text', 'Wrong team speaking', array(), $red ) );
$ok( 'a message claiming to be from another team of that site is ignored', 2 === count( T::messages( (int) $g['id'] ) ) );
$from_peer( array( 'thread' => wp_generate_uuid4() ) + $msg( str_repeat( 'd', 24 ), 'text', 'Unknown thread' ) );
$ok( 'a message for a conversation this site does not have is ignored', 2 === count( T::messages( (int) $g['id'] ) ) );
$from_peer( $msg( str_repeat( 'e', 24 ), 'outcome', 'Accepted', array( 'status' => 'accepted' ) ) );
$g = T::get( (int) $g['id'] );
$ok( 'the challenged side\'s outcome ends the wait', 'accepted' === $g['status'] );
$api( $mia, 'POST', "challenge-threads/{$g['id']}/confirm" );
$sent = array();
$r    = $api( $mia, 'POST', "challenge-threads/{$g['id']}/messages", array( 'body' => 'Thanks, see you Friday' ) );
$ok( 'once confirmed, a captain replies', 200 === $r->get_status() );
$mid = (int) end( T::messages( (int) $g['id'] ) )['id'];
Peer::send( $mid );
$ok( 'and it is sent to the other site, signed', 1 === count( $sent ) && 'sent' === T::message( $mid )['delivery'] );
$req = new WP_REST_Request( 'POST', '/clanbite/v1/peer-thread' );
$req->set_header( 'x-clanbite-sync', $sent[0]['args']['headers']['X-Clanbite-Sync'] );
$req->set_body( $sent[0]['args']['body'] );
$ok( 'the signature checks out for the receiver', ! is_wp_error( Sync::verify_request( $req ) ) );
$ok( 'with no redirects followed', 0 === $sent[0]['args']['redirection'] );
$sent = array();
Blocks::add( 0, $here, 0, 'this site', $admin );
$g2 = $from_peer( $msg( str_repeat( 'f', 24 ), 'text', 'After the site was blocked' ) );
$ok( 'a blocked site gets an ordinary answer and nothing is stored', 200 === $g2->get_status() && ! in_array( 'After the site was blocked', array_column( T::messages( (int) $g['id'] ), 'body' ), true ) );
$ok( 'and cannot open a new conversation', 200 === $from_peer( array( 'thread' => wp_generate_uuid4() ) + $open )->get_status() && 1 === count( array_filter( T::for_team( $gold ), static fn( $x ) => 'guest' === $x['role'] ) ) );

// Other safety.
Blocks::remove( (int) Blocks::for_team( 0 )[0]['id'], 0 );
Peer::send( 999999 );
remove_all_filters( 'pre_http_request' );
add_filter( 'pre_http_request', static fn() => array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 500, 'message' => '' ), 'cookies' => array(), 'filename' => null ) );
$api( $mia, 'POST', "challenge-threads/{$g['id']}/messages", array( 'body' => 'try later' ) );
$mid = (int) end( T::messages( (int) $g['id'] ) )['id'];
Peer::send( $mid );
$ok( 'a server error is kept for another try', 'queued' === T::message( $mid )['delivery'] && 1 === T::message( $mid )['attempts'] );
for ( $i = 0; $i < 7; $i++ ) {
	Peer::send( $mid );
}
$ok( 'after seven tries it is marked not delivered', 'failed' === T::message( $mid )['delivery'] );
$ok( 'and the author can send it again', 200 === $api( $mia, 'POST', "challenge-threads/{$g['id']}/messages/$mid/retry" )->get_status() && 'queued' === T::message( $mid )['delivery'] );

// Privacy.
$exp = \Kernowdev\Clanbite\Extensions\Teams\Challenge_Thread_Privacy::export( "{$run}mia@example.invalid" );
$ok( 'a person\'s messages can be exported', count( $exp['data'] ) >= 2 );
\Kernowdev\Clanbite\Extensions\Teams\Challenge_Thread_Privacy::erase( "{$run}mia@example.invalid" );
$ok( 'and erased, leaving blank entries for the other team\'s sake', array() === \Kernowdev\Clanbite\Extensions\Teams\Challenge_Thread_Privacy::export( "{$run}mia@example.invalid" )['data'] && '' === T::message( $mid )['body'] );
wp_delete_file( $pic );

exit( $t->finish() );
