<?php
/**
 * The match editor gets and saves match details through WordPress REST, without opening restricted matches to anyone else.
 * Runs in a rolled-back transaction: `php tests/php/match-editor.php` against a development database with Matches on.
 *
 * @package clanbite
 */

define( 'WP_USE_THEMES', false );
require getenv( 'WP_LOAD_PATH' ) ? (string) getenv( 'WP_LOAD_PATH' ) : dirname( __DIR__, 5 ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$passed = 0;
$failed = 0;
$ok     = static function ( string $name, bool $condition, $detail = '' ) use ( &$passed, &$failed ): void {
	$condition ? ++$passed : ++$failed;
	echo ( $condition ? 'PASS ' : 'FAIL ' ) . $name . ( $condition || '' === $detail ? '' : ' -> ' . wp_json_encode( $detail ) ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Command line.
};

global $wpdb;
$wpdb->query( 'SET autocommit=0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
do_action( 'rest_api_init' );

$run   = 'zzme' . wp_rand( 1000, 9999 );
$admin = (int) wp_insert_user(
	array(
		'user_login' => $run,
		'user_pass'  => wp_generate_password( 24 ),
		'user_email' => "$run@example.invalid",
		'role'       => 'administrator',
	)
);
$match = (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_match',
		'post_title'  => 'ZZ editor match',
		'post_status' => 'publish',
		'post_author' => $admin,
	)
);
foreach ( array( 'home_team_id' => 11, 'away_team_id' => 12, 'home_score' => 13, 'away_score' => 7, 'venue' => 'Dust', 'status' => 'scheduled', 'visibility' => 'public' ) as $key => $value ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	update_post_meta( $match, "clanbite_match_$key", $value );
}
$call = static function ( string $method, int $user, array $body = array() ) use ( $match ) {
	wp_set_current_user( $user );
	$request = new WP_REST_Request( $method, "/wp/v2/clanbite_match/$match" );
	if ( 'GET' === $method ) {
		$request->set_param( 'context', $user ? 'edit' : 'view' );
	} else {
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
	}
	return rest_do_request( $request );
};

$loaded = $call( 'GET', $admin )->get_data();
$meta   = (array) ( $loaded['meta'] ?? array() );
$ok( 'the editor is given the saved details', 11 === ( $meta['clanbite_match_home_team_id'] ?? 0 ) && 13 === ( $meta['clanbite_match_home_score'] ?? 0 ) && 'Dust' === ( $meta['clanbite_match_venue'] ?? '' ), $meta );

$when = (string) ( $meta['clanbite_match_scheduled_at'] ?? '' );

// The editor sends the whole set back with the change.
$meta['clanbite_match_away_score'] = 16;
$saved                             = $call( 'POST', $admin, array( 'meta' => $meta ) );
$ok( 'saving the panel works', 200 === $saved->get_status(), $saved->get_data() );
$ok( 'the change is stored and the rest kept', '16' === get_post_meta( $match, 'clanbite_match_away_score', true ) && '13' === get_post_meta( $match, 'clanbite_match_home_score', true ) && 'Dust' === get_post_meta( $match, 'clanbite_match_venue', true ) );
$ok( 'saving does not move the scheduled time', get_post_meta( $match, 'clanbite_match_scheduled_at', true ) === $when, array( $when, get_post_meta( $match, 'clanbite_match_scheduled_at', true ) ) );
$ok( 'a visitor cannot change it', 401 === $call( 'POST', 0, array( 'meta' => array( 'clanbite_match_away_score' => 99 ) ) )->get_status() );

$member = (int) wp_insert_user(
	array(
		'user_login' => "{$run}m",
		'user_pass'  => wp_generate_password( 24 ),
		'user_email' => "{$run}m@example.invalid",
		'role'       => 'subscriber',
	)
);
$ok( 'a signed-in member cannot change it', 403 === $call( 'POST', $member, array( 'meta' => array( 'clanbite_match_away_score' => 99 ) ) )->get_status() );

// WordPress refuses those requests before it reaches the per-detail check, so ask that check itself, offering it "yes".
$keys = array_keys( array_filter( get_registered_meta_keys( 'post', 'clanbite_match' ), static fn( array $args ): bool => ! empty( $args['show_in_rest'] ) ) );
$open = array();
$shut = array();
foreach ( $keys as $key ) {
	$ask = static function ( int $user ) use ( $key, $match ): bool {
		wp_set_current_user( $user );
		return (bool) apply_filters( "auth_post_meta_{$key}_for_clanbite_match", true, $key, $match, $user, 'edit_post_meta', array() );
	};
	if ( $ask( 0 ) || $ask( $member ) ) {
		$open[] = $key;
	}
	if ( ! $ask( $admin ) ) {
		$shut[] = $key;
	}
}
$ok( 'every match detail in REST has its own check that refuses visitors and members', count( $keys ) >= 12 && array() === $open, array( count( $keys ), $open ) );
$ok( 'and lets whoever may edit the match through', array() === $shut, $shut );

// One away side only, whatever order the details arrive in.
$team    = (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_team',
		'post_title'  => 'ZZ away side',
		'post_status' => 'publish',
		'post_author' => $admin,
	)
);
$outside = static fn(): string => (string) get_post_meta( $match, 'clanbite_match_away_external_label', true );
update_post_meta( $match, 'clanbite_match_away_team_id', 0 );
update_post_meta( $match, 'clanbite_match_away_external_label', 'Outsiders' );
$ok( 'an outside opponent can be named', 'Outsiders' === $outside() );
update_post_meta( $match, 'clanbite_match_away_team_id', $team );
$ok( 'linking a team drops the outside name, even if nothing else is saved', '' === $outside() );
$call( 'POST', $admin, array( 'meta' => array( 'clanbite_match_away_external_label' => 'Outsiders' ) ) );
$ok( 'an old tab cannot bring it back', '' === $outside(), $outside() );

// Finishing from the editor, which sends only what changed.
$finish = static function ( bool $confirm ) use ( $admin, $call, $match ): array {
	delete_post_meta( $match, 'clanbite_match_home_score' );
	delete_post_meta( $match, 'clanbite_match_away_score' );
	update_post_meta( $match, 'clanbite_match_status', 'scheduled' );
	$call( 'POST', $admin, array( 'meta' => array( 'clanbite_match_status' => 'finished' ) ) + ( $confirm ? array( 'clanbite_confirm_scores' => true ) : array() ) );
	return array( metadata_exists( 'post', $match, 'clanbite_match_home_score' ), metadata_exists( 'post', $match, 'clanbite_match_away_score' ) );
};
$ok( 'another client finishing without scores still waits for them', array( false, false ) === $finish( false ) );
$ok( 'finishing in the editor keeps the 0-0 it shows', array( true, true ) === $finish( true ) );
update_post_meta( $match, 'clanbite_match_home_score', 13 );
$call( 'POST', $admin, array( 'meta' => array( 'clanbite_match_status' => 'finished' ), 'clanbite_confirm_scores' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
$ok( 'and never replaces a stored score', '13' === get_post_meta( $match, 'clanbite_match_home_score', true ) );
$ok( 'a visitor may read a public match', 200 === $call( 'GET', 0 )->get_status() );

update_post_meta( $match, 'clanbite_match_visibility', 'team_admins' );
$hidden = $call( 'GET', 0 );
$ok( 'a restricted match gives a visitor nothing', 200 !== $hidden->get_status() && ! isset( $hidden->get_data()['meta'] ), $hidden->get_data() );

$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( 'SET autocommit=1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
wp_cache_flush();
echo "\n$passed passed, $failed failed\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Command line.
exit( $failed ? 1 : 0 );
