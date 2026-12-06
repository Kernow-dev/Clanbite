<?php
/**
 * Reporting servers owned by teams: who may add them, what they may change, what they can report. Rolled back.
 *
 * Run: php tests/php/team-report-sources.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Extensions\Matches\Match_Events;
use Kernowdev\Clanbite\Extensions\Matches\Report_Sources;
use Kernowdev\Clanbite\Extensions\Matches\Team_Report_Sources;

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
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

$run  = 'zzts' . wp_rand( 1000, 9999 );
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
$red   = $team( 'red', array( $alice => 'admin', $mia => 'member' ) );
$blue  = $team( 'blue', array( $bob => 'admin' ) );
$ok    = static fn( ...$a ) => $t->ok( ...$a );
$call  = static function ( int $as, string $method, string $path, ?array $body = null ) {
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

// Off by default, and needs the listener.
update_option( 'clanbite_matches_settings', array() );
$restart();
$ok( 'team servers are off by default', ! Report_Sources::teams_may_add() );
$ok( 'so a team admin is refused', in_array( $call( $alice, 'POST', "teams/$red/report-sources", array( 'name' => 'x' ) )->get_status(), array( 403 ), true ) );
update_option( 'clanbite_matches_settings', array( 'team_report_sources' => true ) );
$restart();
$ok( 'the team setting alone does nothing without the listener', ! Report_Sources::teams_may_add() );
update_option( 'clanbite_matches_settings', array( 'report_listener' => true, 'team_report_sources' => true ) );
$restart();
$ok( 'with both on, teams may add', Report_Sources::teams_may_add() );

// Who may use it.
$ok( 'a signed-out visitor is refused', 401 === $call( 0, 'GET', "teams/$red/report-sources" )->get_status() );
$ok( 'an ordinary member of the team is refused', 403 === $call( $mia, 'GET', "teams/$red/report-sources" )->get_status() );
$ok( 'a manager of another team is refused', 403 === $call( $bob, 'GET', "teams/$red/report-sources" )->get_status() );
$ok( 'the team manager may list', 200 === $call( $alice, 'GET', "teams/$red/report-sources" )->get_status() );

// Adding: the team and trust are not theirs to choose.
$made = $call( $alice, 'POST', "teams/$red/report-sources", array( 'name' => 'Red box', 'team_id' => $blue, 'trusted' => true, 'scope' => 'any' ) )->get_data();
$id   = (int) ( $made['source']['id'] ?? 0 );
$row  = Report_Sources::get( $id );
$ok( 'a server is made with a secret shown once', $id > 0 && 48 === strlen( (string) ( $made['secret'] ?? '' ) ) );
$ok( 'it belongs to the team in the address, whatever the body says', $red === (int) ( $row['team_id'] ?? 0 ) );
$ok( 'and is never trusted, even when asked', empty( $row['trusted'] ) );
$list = (string) wp_json_encode( $call( $alice, 'GET', "teams/$red/report-sources" )->get_data() );
$ok( 'the secret is never listed again', ! str_contains( $list, (string) $made['secret'] ) );
$ok( 'the list shows only this team\'s servers', 1 === count( (array) $call( $alice, 'GET', "teams/$red/report-sources" )->get_data()['sources'] ) );

// Limit.
$call( $alice, 'POST', "teams/$red/report-sources", array( 'name' => 'Two' ) );
$call( $alice, 'POST', "teams/$red/report-sources", array( 'name' => 'Three' ) );
$ok( 'a team has at most three servers', 409 === $call( $alice, 'POST', "teams/$red/report-sources", array( 'name' => 'Four' ) )->get_status() && 3 === count( Report_Sources::for_team( $red ) ) );

// Changing someone else's.
$theirs = (int) $call( $bob, 'POST', "teams/$blue/report-sources", array( 'name' => 'Blue box' ) )->get_data()['source']['id'];
$ok( 'a manager cannot change another team\'s server through their own team', 404 === $call( $alice, 'PUT', "teams/$red/report-sources/$theirs", array( 'name' => 'Hijacked' ) )->get_status() && 'Blue box' === Report_Sources::get( $theirs )['name'] );
$ok( 'nor remove it', 404 === $call( $alice, 'DELETE', "teams/$red/report-sources/$theirs" )->get_status() && null !== Report_Sources::get( $theirs ) );
$ok( 'nor re-key it', 404 === $call( $alice, 'POST', "teams/$red/report-sources/$theirs/secret" )->get_status() );
$ok( 'nor reach it through the other team\'s address', 403 === $call( $alice, 'PUT', "teams/$blue/report-sources/$theirs", array( 'name' => 'Hijacked' ) )->get_status() );
$site = (int) Report_Sources::create( array( 'name' => 'Site box', 'trusted' => true ) )['source']['id'];
$ok( 'and cannot touch a site server', 404 === $call( $alice, 'DELETE', "teams/$red/report-sources/$site" )->get_status() && null !== Report_Sources::get( $site ) );

// Changing their own.
$ok( 'a manager can turn their server off', 200 === $call( $alice, 'PUT', "teams/$red/report-sources/$id", array( 'enabled' => false, 'team_id' => 0, 'trusted' => true ) )->get_status() && empty( Report_Sources::get( $id )['enabled'] ) );
$ok( 'trying to move or trust it changes nothing', $red === (int) Report_Sources::get( $id )['team_id'] && empty( Report_Sources::get( $id )['trusted'] ) );
$new = $call( $alice, 'POST', "teams/$red/report-sources/$id/secret" )->get_data();
$ok( 'a new secret is shown once', 48 === strlen( (string) ( $new['secret'] ?? '' ) ) );

// What a team server may report.
$other = $team( 'other', array( $mia => 'admin' ) );
$mine  = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz mine', 'post_status' => 'publish', 'post_author' => $admin ) );
$away  = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz away', 'post_status' => 'publish', 'post_author' => $admin ) );
foreach ( array( $mine => array( $red, $blue ), $away => array( $blue, $other ) ) as $m => $sides ) {
	foreach ( array( 'home_team_id' => $sides[0], 'away_team_id' => $sides[1], 'status' => 'live', 'visibility' => 'public' ) as $k => $v ) {
		update_post_meta( $m, "clanbite_match_$k", $v );
	}
}
$source = Report_Sources::get( $id );
$ok( 'a team server may report a match its team plays', \Kernowdev\Clanbite\Extensions\Matches\Report_Webhook::may_report( $source, $mine ) );
$ok( 'but not one its team is not in', ! \Kernowdev\Clanbite\Extensions\Matches\Report_Webhook::may_report( $source, $away ) );

// Switching the feature off stops existing servers.
update_option( 'clanbite_matches_settings', array( 'report_listener' => true ) );
$ok( 'with team servers switched off again, they are no longer allowed', ! Report_Sources::teams_may_add() );

// Tidying.
update_option( 'clanbite_matches_settings', array( 'report_listener' => true, 'team_report_sources' => true ) );
wp_delete_post( $red, true );
$ok( 'a deleted team takes its servers with it', array() === Report_Sources::for_team( $red ) && null !== Report_Sources::get( $theirs ) );

exit( $t->finish() );
