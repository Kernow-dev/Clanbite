<?php
/**
 * Regressions from review: editor previews, finished match results, country flags.
 *
 * Needs the Matches extension. Runs in a rolled-back transaction. Run: `php tests/php/review-regressions.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

global $wpdb;
$wpdb->query( 'SET autocommit=0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
do_action( 'init' );
do_action( 'rest_api_init' );

// Editor previews: asking core to render a block for the editor switches preview mode on.
$admin = (int) wp_insert_user(
	array(
		'user_login' => 'zzrev' . wp_rand( 1000, 9999 ),
		'user_pass'  => wp_generate_password( 24 ),
		'user_email' => 'zzrev' . wp_rand( 1000, 9999 ) . '@example.invalid',
		'role'       => 'administrator',
	)
);
wp_set_current_user( $admin );
$seen = null;
add_action(
	'clanbite_editor_preview_start',
	static function () use ( &$seen ): void {
		$seen = clanbite_is_editor_preview();
	}
);
$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/clanbite/player-display-name' );
$request->set_param( 'context', 'edit' );
rest_do_request( $request );
$t->ok( 'a block preview request turns editor preview mode on', true === $seen, $seen );
// Core switches it off as the response is served, a step `rest_do_request()` leaves to the caller.
apply_filters( 'rest_post_dispatch', new WP_REST_Response(), rest_get_server(), $request );
$t->ok( 'and it is off again once the response is served', ! clanbite_is_editor_preview() );

// Match results.
$matches = function_exists( 'clanbite_matches' ) ? clanbite_matches() : null;
if ( $matches ) {
	$fired = array();
	add_action(
		'clanbite_match_result_recorded',
		static function ( $id, $result ) use ( &$fired ): void {
			$fired[] = array( $id, $result['home_score'], $result['away_score'] );
		},
		10,
		2
	);
	$make = static function (): int {
		$id = (int) wp_insert_post(
			array(
				'post_type'   => 'clanbite_match',
				'post_status' => 'publish',
				'post_title'  => 'zz review match',
			)
		);
		update_post_meta( $id, 'clanbite_match_status', 'finished' );
		return $id;
	};
	$a    = $make();
	$t->ok( 'a finished match without scores is not recorded as a draw', ! $matches->record_result_if_finished( $a ) && array() === $fired );
	update_post_meta( $a, 'clanbite_match_home_score', 3 );
	$t->ok( 'nor with only one score', ! $matches->record_result_if_finished( $a ) );
	update_post_meta( $a, 'clanbite_match_away_score', 1 );
	$t->ok( 'with both scores it is recorded', $matches->record_result_if_finished( $a ) && array( $a, 3, 1 ) === end( $fired ), $fired );
	$t->ok( 'and only once', ! $matches->record_result_if_finished( $a ) && 1 === count( $fired ) );

	// A 0-0 sent by the editor is stored, although 0 is the registered default.
	$b    = $make();
	$save = new WP_REST_Request( 'POST', '/wp/v2/' . ( get_post_type_object( 'clanbite_match' )->rest_base ?: 'clanbite_match' ) . '/' . $b );
	$save->set_header( 'content-type', 'application/json' );
	$save->set_body(
		(string) wp_json_encode(
			array(
				'meta' => array(
					'clanbite_match_home_score' => 0,
					'clanbite_match_away_score' => 0,
				),
			)
		)
	);
	$status = rest_do_request( $save )->get_status();
	$t->ok( 'a goalless draw saved in the editor is stored', 200 === $status && metadata_exists( 'post', $b, 'clanbite_match_home_score' ) && metadata_exists( 'post', $b, 'clanbite_match_away_score' ), $status );
	$t->ok( 'and recorded', $matches->record_result_if_finished( $b ) && array( $b, 0, 0 ) === end( $fired ), $fired );

	// Another request holding the match's lock: this one stands back.
	$c = $make();
	update_post_meta( $c, 'clanbite_match_home_score', 2 );
	update_post_meta( $c, 'clanbite_match_away_score', 2 );
	$other = new mysqli( DB_HOST, DB_USER, DB_PASSWORD, DB_NAME );
	$lock  = 'cb_result_' . substr( md5( $wpdb->prefix ), 0, 8 ) . '_' . $c;
	$other->query( "SELECT GET_LOCK('" . $other->real_escape_string( $lock ) . "', 0)" );
	$count = count( $fired );
	$t->ok( 'while another request records a match, a second does not', ! $matches->record_result_if_finished( $c ) && count( $fired ) === $count );
	$other->query( "SELECT RELEASE_LOCK('" . $other->real_escape_string( $lock ) . "')" );
	$other->close();

	// A listener that fails: not marked as recorded, a retry is scheduled, and the next try delivers.
	$boom = static function (): void {
		throw new RuntimeException( 'zz listener failed' );
	};
	add_action( 'clanbite_match_result_recorded', $boom, 20 );
	try {
		$matches->record_result_if_finished( $c );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	remove_action( 'clanbite_match_result_recorded', $boom, 20 );
	$t->ok( 'a failed delivery is left pending with a retry scheduled', 'pending' === get_post_meta( $c, 'clanbite_match_result_recorded', true ) && (bool) wp_next_scheduled( 'clanbite_match_result_retry', array( $c ) ) );
	$t->ok( 'the lock was released and the retry delivers it', $matches->record_result_if_finished( $c ) && '1' === get_post_meta( $c, 'clanbite_match_result_recorded', true ) );
	$t->ok( 'and cancels the scheduled retry', ! wp_next_scheduled( 'clanbite_match_result_retry', array( $c ) ) );
} else {
	$t->ok( 'the Matches extension is available', false );
}

// Flags.
$flag = static fn( string $code ): string => clanbite_country_flag_asset_slug( clanbite_normalize_country_code( $code ) );
foreach ( array(
	'016' => 'as',
	'ASM' => 'as',
	'036' => 'au',
	'826' => 'gb-ukm',
	'GB'  => 'gb-ukm',
) as $code => $want ) {
	$got = $flag( (string) $code );
	$t->ok( "country code {$code} shows the {$want} flag", $want === $got, $got );
}
$custom = static function ( array $aliases ): array {
	$aliases['036'] = 'gb-ukm';
	return $aliases;
};
add_filter( 'clanbite_country_flag_slug_aliases', $custom );
$t->ok( 'a site can point a shared code at another flag', 'gb-ukm' === $flag( '036' ), $flag( '036' ) );
remove_filter( 'clanbite_country_flag_slug_aliases', $custom );
$t->ok( 'and without that it shows the bundled one', 'au' === $flag( '036' ), $flag( '036' ) );

$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( 'SET autocommit=1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
wp_cache_flush();
exit( $t->finish() );
