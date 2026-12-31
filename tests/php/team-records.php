<?php
/**
 * A team's wins, losses and draws follow its matches: a result adds once, a corrected score moves one count to another, a reopened,
 * trashed or deleted match takes its count back, hand-typed numbers are kept, and "recalculate" starts again. Rolled back.
 *
 * Run: php tests/php/team-records.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Extensions\Matches\Team_Records;

if ( ! function_exists( 'clanbite_matches' ) || ! clanbite_matches() ) {
	echo "SKIP: Matches is not on.\n";
	exit( 0 );
}

define( 'DISABLE_WP_CRON', true );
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

$admin = (int) wp_insert_user(
	array(
		'user_login' => 'zztr' . wp_rand( 1000, 9999 ),
		'user_pass'  => 'x',
		'user_email' => 'zztr' . wp_rand( 1000, 9999 ) . '@e.invalid',
		'role'       => 'administrator',
	)
);
wp_set_current_user( $admin );
do_action( 'rest_api_init' );

$team  = static fn( string $n ): int => (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_team',
		'post_status' => 'publish',
		'post_title'  => $n,
		'post_author' => $admin,
	)
);
$a     = $team( 'zztr Alpha' );
$b     = $team( 'zztr Bravo' );
$rec   = static function ( int $id ): string {
	wp_cache_delete( $id, 'post_meta' );
	return (int) get_post_meta( $id, 'clanbite_team_wins', true ) . '-' . (int) get_post_meta( $id, 'clanbite_team_losses', true ) . '-' . (int) get_post_meta( $id, 'clanbite_team_draws', true );
};
$check = static function (): void {
	clanbite_matches()->run_result_checks();
};

update_post_meta( $a, 'clanbite_team_wins', 4 ); // Typed in by hand.

$m = (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_match',
		'post_status' => 'publish',
		'post_title'  => 'zztr match',
	)
);
$set = static function ( string $status, int $home, int $away ) use ( $m, $a, $b ): void {
	update_post_meta( $m, 'clanbite_match_home_team_id', $a );
	update_post_meta( $m, 'clanbite_match_away_team_id', $b );
	update_post_meta( $m, 'clanbite_match_home_score', $home );
	update_post_meta( $m, 'clanbite_match_away_score', $away );
	update_post_meta( $m, 'clanbite_match_status', $status );
};

$set( 'scheduled', 0, 0 );
$check();
$ok( 'a match that is not finished adds nothing', '4-0-0' === $rec( $a ) && '0-0-0' === $rec( $b ) );

$set( 'finished', 2, 1 );
$check();
$ok( 'finishing it adds a win and a loss to the typed-in numbers', '5-0-0' === $rec( $a ) && '0-1-0' === $rec( $b ), array( $rec( $a ), $rec( $b ) ) );
$check();
$ok( 'checking again adds nothing', '5-0-0' === $rec( $a ) && '0-1-0' === $rec( $b ) );

$set( 'finished', 1, 2 );
$check();
$ok( 'a corrected score moves the count: Bravo wins now', '4-1-0' === $rec( $a ) && '1-0-0' === $rec( $b ), array( $rec( $a ), $rec( $b ) ) );

$set( 'finished', 1, 1 );
$check();
$ok( 'a corrected draw moves both to draws', '4-0-1' === $rec( $a ) && '0-0-1' === $rec( $b ), array( $rec( $a ), $rec( $b ) ) );

$set( 'scheduled', 1, 1 );
$check();
$ok( 'a reopened match takes its count back', '4-0-0' === $rec( $a ) && '0-0-0' === $rec( $b ), array( $rec( $a ), $rec( $b ) ) );

$set( 'finished', 3, 0 );
$check();
$ok( 'finished again, it counts again', '5-0-0' === $rec( $a ) && '0-1-0' === $rec( $b ), array( $rec( $a ), $rec( $b ) ) );

wp_trash_post( $m );
$ok( 'a trashed match takes its count back', '4-0-0' === $rec( $a ) && '0-0-0' === $rec( $b ), array( $rec( $a ), $rec( $b ) ) );
wp_untrash_post( $m );
$ok( 'a restored match is a draft and still counts for nothing', '4-0-0' === $rec( $a ) && '0-0-0' === $rec( $b ), array( $rec( $a ), $rec( $b ) ) );
wp_update_post(
	array(
		'ID'          => $m,
		'post_status' => 'publish',
	)
);
$ok( 'and counts again once it is published', '5-0-0' === $rec( $a ) && '0-1-0' === $rec( $b ), array( $rec( $a ), $rec( $b ) ) );

// A match finished before records were followed is not counted, even when it is edited.
$old = (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_match',
		'post_status' => 'publish',
		'post_title'  => 'zztr old',
	)
);
foreach ( array(
	'home_team_id' => $a,
	'away_team_id' => $b,
	'home_score'   => 1,
	'away_score'   => 0,
	'status'       => 'finished',
) as $k => $v ) {
	update_post_meta( $old, "clanbite_match_{$k}", $v );
}
update_post_meta( $old, 'clanbite_match_result_recorded', '1' );
$sync = new Team_Records( clanbite_matches() );
$sync->sync( $old );
$ok( 'a match recorded before this existed is left alone', '5-0-0' === $rec( $a ) && '0-1-0' === $rec( $b ) );

// Recalculating starts again from the finished matches.
$result = ( new Team_Records( clanbite_matches() ) )->recalculate( $a );
$ok( 'recalculating counts both finished matches Alpha played (3-0 and 1-0, both wins)', is_array( $result ) && 2 === $result['wins'] && 0 === $result['losses'] && 2 === $result['matches'], $result );
$ok( 'and replaces the typed-in numbers', '2-0-0' === $rec( $a ) );
$ok( 'recalculating a post that is not a team is an error', is_wp_error( ( new Team_Records( clanbite_matches() ) )->recalculate( $m ) ) );

// The route: a team manager only.
$request = new WP_REST_Request( 'POST', "/clanbite/v1/teams/{$a}/recalculate-record" );
$ok( 'the route answers a site admin', 200 === rest_do_request( $request )->get_status() );
wp_set_current_user( 0 );
$ok( 'and refuses a visitor', in_array( rest_do_request( $request )->get_status(), array( 401, 403 ), true ) );
wp_set_current_user( $admin );

wp_delete_post( $m, true );
$ok( 'a deleted match takes its count back', '1-0-0' === $rec( $a ) && '0-0-0' === $rec( $b ), array( $rec( $a ), $rec( $b ) ) );

exit( $t->finish() );
