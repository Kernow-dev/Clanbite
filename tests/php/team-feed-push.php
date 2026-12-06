<?php
/**
 * Pushing a team's feed to other sites: who may add an address, what is sent, how it is signed, and how failure is handled. Rolled back.
 *
 * Run: php tests/php/team-feed-push.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Extensions\Matches\Match_Events;
use Kernowdev\Clanbite\Extensions\Matches\Team_Feed_Push as Push;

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

$run  = 'zzfp' . wp_rand( 1000, 9999 );
$user = static fn( string $n, string $role = 'subscriber' ): int => (int) wp_insert_user( array( 'user_login' => $run . $n, 'user_pass' => wp_generate_password( 24 ), 'user_email' => "$run$n@example.invalid", 'role' => $role ) );
$admin = $user( 'admin', 'administrator' );
$alice = $user( 'alice' );
$bob   = $user( 'bob' );
$mia   = $user( 'mia' );
$team  = static function ( string $n, array $roles ) use ( $run ): int {
	$id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => "$run $n", 'post_name' => "$run-$n", 'post_status' => 'publish', 'post_author' => array_key_first( $roles ) ) );
	update_post_meta( $id, 'clanbite_team_member_roles', $roles );
	return (int) $id;
};
$red  = $team( 'red', array( $alice => 'admin', $mia => 'member' ) );
$blue = $team( 'blue', array( $bob => 'admin' ) );
$ok   = static fn( ...$a ) => $t->ok( ...$a );
$call = static function ( int $as, string $method, string $path, ?array $body = null ) {
	wp_set_current_user( $as );
	$r = new WP_REST_Request( $method, "/clanbite/v1/$path" );
	if ( null !== $body ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( (string) wp_json_encode( $body ) );
	}
	return rest_do_request( $r );
};
$restart = static function (): void {
	$GLOBALS['wp_rest_server'] = null;
	rest_get_server();
};
$sent = array();
$code = 200;
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) use ( &$sent, &$code ) {
		$sent[] = array( 'url' => $url, 'args' => $args );
		return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	},
	10,
	3
);
// The addresses are only checked for being public https; resolving a made-up host is not what is tested.
add_filter( 'http_request_host_is_external', static fn( $external, $host ) => false === filter_var( $host, FILTER_VALIDATE_IP ) ? true : $external, 10, 2 );
$allow = static function ( $ok, $url ) {
	return $ok;
};
add_filter( 'clanbite_team_feed_push_allowed_url', $allow, 5, 2 );

// Off by default.
update_option( 'clanbite_matches_settings', array() );
$restart();
$ok( 'pushing is off by default', ! Push::enabled() );
$ok( 'so a manager cannot add an address', 403 === $call( $alice, 'POST', "teams/$red/feed-subscribers", array( 'url' => 'https://example.com/hook' ) )->get_status() );
update_option( 'clanbite_matches_settings', array( 'feed_push' => true ) );
$restart();
$ok( 'turned on, it is allowed', Push::enabled() );

// Who may.
$ok( 'a signed-out visitor is refused', 401 === $call( 0, 'GET', "teams/$red/feed-subscribers" )->get_status() );
$ok( 'a plain member is refused', 403 === $call( $mia, 'GET', "teams/$red/feed-subscribers" )->get_status() );
$ok( 'another team\'s manager is refused', 403 === $call( $bob, 'GET', "teams/$red/feed-subscribers" )->get_status() );

// Addresses.
$bad = array( 'http://example.com/hook', 'https://192.168.1.5/hook', 'https://user:pw@example.com/hook', 'ftp://example.com/x', 'javascript:alert(1)', home_url( '/hook' ), '' );
foreach ( $bad as $url ) {
	$ok( 'refuses ' . ( '' === $url ? '(empty)' : $url ), 400 === $call( $alice, 'POST', "teams/$red/feed-subscribers", array( 'url' => $url ) )->get_status() );
}
// A match with a first event, so the cursor is not zero when the subscriber is added.
$match = static function ( array $meta = array() ) use ( $red, $blue, $admin ): int {
	$id = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz push', 'post_status' => 'publish', 'post_author' => $admin ) );
	foreach ( $meta + array( 'home_team_id' => $red, 'away_team_id' => $blue, 'status' => 'live', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ), 'visibility' => 'public' ) as $k => $v ) {
		update_post_meta( $id, "clanbite_match_$k", $v );
	}
	return (int) $id;
};
$m = $match();
clanbite_matches_add_event( $m, array( 'type' => 'score', 'team' => 'home' ), 'official', 'old1' );
$made = $call( $alice, 'POST', "teams/$red/feed-subscribers", array( 'url' => 'https://example.com/hook' ) );
$ok( 'a public https address is added', 200 === $made->get_status(), $made->get_data() );
$sub    = (int) ( $made->get_data()['subscriber']['id'] ?? 0 );
$secret = (string) ( $made->get_data()['secret'] ?? '' );
$ok( 'with a secret shown once', 48 === strlen( $secret ) );
$ok( 'never listed again nor stored readable', ! str_contains( (string) wp_json_encode( $call( $alice, 'GET', "teams/$red/feed-subscribers" )->get_data() ), $secret ) && ! str_contains( (string) maybe_serialize( get_option( Push::OPTION ) ), $secret ) );
$ok( 'the same address twice is refused', 409 === $call( $alice, 'POST', "teams/$red/feed-subscribers", array( 'url' => 'https://example.com/hook' ) )->get_status() );
$call( $alice, 'POST', "teams/$red/feed-subscribers", array( 'url' => 'https://example.org/two' ) );
$call( $alice, 'POST', "teams/$red/feed-subscribers", array( 'url' => 'https://example.net/three' ) );
$ok( 'at most three per team', 409 === $call( $alice, 'POST', "teams/$red/feed-subscribers", array( 'url' => 'https://example.edu/four' ) )->get_status() );
// Keep only the first to make delivery easy to follow.
foreach ( Push::for_team( $red ) as $row ) {
	if ( (int) $row['id'] !== $sub ) {
		$call( $alice, 'DELETE', "teams/$red/feed-subscribers/" . (int) $row['id'] );
	}
}

// Delivery.
$sent = array();
$push = new Push( clanbite_matches() );
$push->deliver( $red );
$ok( 'a new subscriber is not sent the team\'s history', array() === $sent );
clanbite_matches_add_event( $m, array( 'type' => 'score', 'team' => 'away' ), 'official', 'new1' );
$ok( 'news schedules a delivery within seconds', false !== wp_next_scheduled( Push::CRON, array( $red ) ) );
$sent = array();
$push->deliver( $red );
$ok( 'and is sent to the address', 1 === count( $sent ) && 'https://example.com/hook' === $sent[0]['url'] );
$args = $sent[0]['args'] ?? array();
$body = (string) ( $args['body'] ?? '' );
$data = json_decode( $body, true );
$ok( 'as JSON that holds the new entry only', 'clanbite.team_feed' === ( $data['type'] ?? '' ) && 1 === count( (array) ( $data['entries'] ?? array() ) ) && $red === (int) ( $data['team']['id'] ?? 0 ), $body );
preg_match( '/^t=(\d+),v1=([a-f0-9]{64})$/', (string) ( $args['headers']['X-Clanbite-Signature'] ?? '' ), $sig );
$ok( 'signed so the receiver can check it came from here', 3 === count( $sig ) && hash_equals( hash_hmac( 'sha256', $sig[1] . '.' . $body, $secret ), $sig[2] ) );
$ok( 'with no redirects, a short timeout and a small answer', 0 === $args['redirection'] && $args['timeout'] <= 5 && $args['limit_response_size'] <= 4096 );
$sent = array();
$push->deliver( $red );
$ok( 'told once: nothing is sent again', array() === $sent );

// Only what a visitor may read.
$private = $match( array( 'visibility' => 'members' ) );
clanbite_matches_add_event( $private, array( 'type' => 'score', 'team' => 'home' ), 'official', 'p1' );
$secret_team = $match();
clanbite_matches_add_event( $secret_team, array( 'type' => 'score', 'team' => 'home' ), 'private', 'p2' );
$sent = array();
$push->deliver( $red );
$ok( 'a private match and private server events are never pushed', array() === $sent || array() === ( json_decode( (string) $sent[0]['args']['body'], true )['entries'] ?? array() ), $sent ? (string) $sent[0]['args']['body'] : '' );

// Failure and retry.
clanbite_matches_add_event( $m, array( 'type' => 'score', 'team' => 'home' ), 'official', 'new2' );
$code = 500;
$sent = array();
$push->deliver( $red );
$row = Push::all()[ $sub ];
$ok( 'a failed delivery is noted and delayed', 1 === (int) $row['failures'] && (int) $row['next_try'] > time() && 'HTTP 500' === $row['last_error'] );
$sent = array();
$push->deliver( $red );
$ok( 'and not tried again before its time', array() === $sent );
$code = 200;
$all = Push::all();
$all[ $sub ]['next_try'] = 0;
update_option( Push::OPTION, $all );
$sent = array();
$push->deliver( $red );
$row = Push::all()[ $sub ];
$ok( 'a later try sends what it missed and clears the failures', 1 === count( $sent ) && 0 === (int) $row['failures'] && 1 === count( json_decode( (string) $sent[0]['args']['body'], true )['entries'] ) );
$code = 500;
for ( $i = 0; $i < 9; $i++ ) {
	clanbite_matches_add_event( $m, array( 'type' => 'score', 'team' => 'home' ), 'official', "f$i" );
	$all = Push::all();
	$all[ $sub ]['next_try'] = 0;
	update_option( Push::OPTION, $all );
	$push->deliver( $red );
}
$ok( 'one that keeps failing is switched off', empty( Push::all()[ $sub ]['enabled'] ) );
$code = 200;
$sent = array();
clanbite_matches_add_event( $m, array( 'type' => 'score', 'team' => 'home' ), 'official', 'after-off' );
$push->deliver( $red );
$ok( 'and sent nothing more', array() === $sent );
$call( $alice, 'PUT', "teams/$red/feed-subscribers/$sub", array( 'enabled' => true ) );
$ok( 'the manager can turn it back on', ! empty( Push::all()[ $sub ]['enabled'] ) && 0 === (int) Push::all()[ $sub ]['failures'] );

// Boundaries.
$theirs = (int) $call( $bob, 'POST', "teams/$blue/feed-subscribers", array( 'url' => 'https://example.com/blue' ) )->get_data()['subscriber']['id'];
$ok( 'a manager cannot change another team\'s address', 404 === $call( $alice, 'DELETE', "teams/$red/feed-subscribers/$theirs" )->get_status() && 404 === $call( $alice, 'POST', "teams/$red/feed-subscribers/$theirs/secret" )->get_status() && isset( Push::all()[ $theirs ] ) );
update_option( 'clanbite_matches_settings', array() );
$sent = array();
$push->deliver( $red );
$ok( 'switched off by the owner, nothing is sent', array() === $sent );
update_option( 'clanbite_matches_settings', array( 'feed_push' => true ) );
wp_delete_post( $red, true );
$ok( 'a deleted team takes its addresses with it', array() === Push::for_team( $red ) && isset( Push::all()[ $theirs ] ) );

exit( $t->finish() );
