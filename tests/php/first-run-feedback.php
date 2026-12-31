<?php
/**
 * Things a first-time site owner hit on a fresh install: the team menu in every teams mode, team details typed in wp-admin, a team's
 * record following its matches, the events blocks finding their team, and the team Feed address. Rolled back.
 *
 * Run: php tests/php/first-run-feedback.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Extensions\Matches\Team_Feed;
use Kernowdev\Clanbite\Extensions\Matches\Team_Records;

if ( ! function_exists( 'clanbite_teams' ) || ! clanbite_teams() || ! function_exists( 'clanbite_matches' ) || ! clanbite_matches() ) {
	echo "SKIP: Teams and Matches are not both on.\n";
	exit( 0 );
}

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

add_filter( 'pre_http_request', static fn() => new WP_Error( 'blocked', 'Blocked in tests.' ) );
do_action( 'rest_api_init' );

$admin = (int) wp_insert_user(
	array(
		'user_login' => 'zzfr' . wp_rand( 1000, 9999 ),
		'user_pass'  => 'x',
		'user_email' => 'zzfr' . wp_rand( 1000, 9999 ) . '@e.invalid',
		'role'       => 'administrator',
	)
);
wp_set_current_user( $admin );

// Only the teams this test makes count when it works out "the only team of the site".
$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_status = 'draft' WHERE post_type = %s", 'clanbite_team' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Test data, rolled back.
wp_cache_flush();

$make_team = static fn( string $title ): int => (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_team',
		'post_status' => 'publish',
		'post_title'  => $title,
		'post_author' => $admin,
	)
);
$alpha     = $make_team( 'zzfr Alpha' );
$bravo     = $make_team( 'zzfr Bravo' );

// 1. The team menu offers Matches, Events and Feed in every teams mode, not only "team directories".
foreach ( array( 'single_team', 'multiple_teams', 'team_directories' ) as $mode ) {
	$force = static fn() => $mode;
	add_filter( 'clanbite_teams_mode', $force, 99 );
	clanbite_matches()->register_team_matches_subpage();
	( new Team_Feed( clanbite_matches() ) )->menu_entry();
	if ( class_exists( '\Kernowdev\Clanbite\Events\Events' ) && function_exists( 'clanbite_events_are_globally_enabled' ) && clanbite_events_are_globally_enabled() ) {
		\Kernowdev\Clanbite\Events\Events::instance()->register_team_events_subpage();
	}
	$tabs = array_keys( clanbite_get_team_subpages() );
	remove_filter( 'clanbite_teams_mode', $force, 99 );
	$ok( "{$mode}: the Matches tab is in the team menu", in_array( 'matches', $tabs, true ) );
	$ok( "{$mode}: the Feed tab is in the team menu", in_array( Team_Feed::ACTION, $tabs, true ) );
	$ok( "{$mode}: and the Players tab, as before", in_array( 'players', $tabs, true ) );
	if ( function_exists( 'clanbite_events_are_globally_enabled' ) && clanbite_events_are_globally_enabled() ) {
		$ok( "{$mode}: the Events tab is in the team menu", in_array( 'events', $tabs, true ) );
	}
}

// 2. Code, motto and country typed in the team editor are kept: the team's meta is in REST, which is what the editor saves through.
$ok( 'the team post type supports custom fields, so its meta is in REST', post_type_supports( 'clanbite_team', 'custom-fields' ) );
$request = new WP_REST_Request( 'POST', '/wp/v2/clanbite_team/' . $alpha );
$request->set_header( 'content-type', 'application/json' );
$request->set_body(
	(string) wp_json_encode(
		array(
			'meta' => array(
				'clanbite_team_code'    => 'ALP',
				'clanbite_team_motto'   => 'Always first',
				'clanbite_team_country' => 'GB',
			),
		)
	)
);
$response = rest_do_request( $request );
$ok( 'saving them from the editor answers with success', ! $response->is_error(), $response->is_error() ? $response->as_error()->get_error_message() : '' );
wp_cache_flush();
$ok( 'the code is stored', 'ALP' === (string) get_post_meta( $alpha, 'clanbite_team_code', true ) );
$ok( 'the motto is stored', 'Always first' === (string) get_post_meta( $alpha, 'clanbite_team_motto', true ) );
$ok( 'the country is stored', 'GB' === (string) get_post_meta( $alpha, 'clanbite_team_country', true ) );

// 3. A team's record follows its finished matches.
$record = static fn( int $team ): array => array(
	(int) get_post_meta( $team, 'clanbite_team_wins', true ),
	(int) get_post_meta( $team, 'clanbite_team_losses', true ),
	(int) get_post_meta( $team, 'clanbite_team_draws', true ),
);
update_post_meta( $alpha, 'clanbite_team_wins', 4 ); // A record typed in by hand is kept and grown from.
$match = (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_match',
		'post_status' => 'publish',
		'post_title'  => 'zzfr match',
	)
);
$won   = array(
	'home_team_id'   => $alpha,
	'away_team_id'   => $bravo,
	'home_score'     => 3,
	'away_score'     => 1,
	'winner_team_id' => $alpha,
	'loser_team_id'  => $bravo,
);
$records = new Team_Records( clanbite_matches() );
$records->on_result_recorded( $match, $won );
$ok( 'a win adds to the winner (4 typed in, now 5) and a loss to the loser', array( 5, 0, 0 ) === $record( $alpha ) && array( 0, 1, 0 ) === $record( $bravo ), array( $record( $alpha ), $record( $bravo ) ) );
$records->on_result_recorded( $match, $won );
$ok( 'the same result announced again adds nothing', array( 5, 0, 0 ) === $record( $alpha ) && array( 0, 1, 0 ) === $record( $bravo ) );

$match2 = (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_match',
		'post_status' => 'publish',
		'post_title'  => 'zzfr draw',
	)
);
$records->on_result_recorded(
	$match2,
	array(
		'home_team_id'   => $alpha,
		'away_team_id'   => $bravo,
		'home_score'     => 2,
		'away_score'     => 2,
		'winner_team_id' => 0,
		'loser_team_id'  => 0,
	)
);
$ok( 'a draw adds a draw to both', array( 5, 0, 1 ) === $record( $alpha ) && array( 0, 1, 1 ) === $record( $bravo ) );

$match3 = (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_match',
		'post_status' => 'publish',
		'post_title'  => 'zzfr external',
	)
);
$records->on_result_recorded(
	$match3,
	array(
		'home_team_id'   => $alpha,
		'away_team_id'   => 0,
		'home_score'     => 0,
		'away_score'     => 2,
		'winner_team_id' => 0,
		'loser_team_id'  => $alpha,
	)
);
$ok( 'a loss to an outside opponent counts for the team on this site', array( 5, 1, 1 ) === $record( $alpha ) );

$match4 = (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_match',
		'post_status' => 'publish',
		'post_title'  => 'zzfr opt out',
	)
);
add_filter( 'clanbite_match_updates_team_record', '__return_false' );
$records->on_result_recorded( $match4, $won );
remove_filter( 'clanbite_match_updates_team_record', '__return_false' );
$ok( 'a site can keep its own record with the filter', array( 5, 1, 1 ) === $record( $alpha ) );

// 4. The events blocks find their team.
// The REST request above left the last team it described as the current post; a visitor's page has none.
unset( $GLOBALS['post'] );
wp_reset_postdata();
$ok( 'a team chosen in the block is the team', $bravo === clanbite_events_resolve_team_id( $bravo ) );
$ok( 'on a page that is not a team, with two teams on the site, no team is guessed', 0 === clanbite_events_resolve_team_id( 0 ) );
wp_update_post(
	array(
		'ID'          => $bravo,
		'post_status' => 'draft',
	)
);
wp_cache_flush();
$ok( 'a site with one team shows that team', $alpha === clanbite_events_resolve_team_id( 0 ) );
wp_update_post(
	array(
		'ID'          => $bravo,
		'post_status' => 'publish',
	)
);
wp_cache_flush();
if ( WP_Block_Type_Registry::get_instance()->is_registered( 'clanbite/event-calendar' ) && function_exists( 'clanbite_events_missing_context_markup' ) ) {
	$block = new WP_Block( array( 'blockName' => 'clanbite/event-calendar', 'attrs' => array() ) );
	wp_set_current_user( 0 );
	$ok( 'a visitor is told nothing about a setting', '' === clanbite_events_missing_context_markup( 'clanbite-event-calendar', 'team', $block ) );
	wp_set_current_user( $admin );
	$note = clanbite_events_missing_context_markup( 'clanbite-event-calendar', 'team', $block );
	$ok( 'an editor is told to choose a team', false !== strpos( $note, 'Choose a team' ) );
	$ok( 'and the old "No team context" wording is gone', false === strpos( $note, 'No team context' ) );
}

// 5. The team's "/feed/" address goes to the Feed tab.
$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/inc/extensions/matches/class-team-feed.php' );
$ok( 'the Feed class redirects a team RSS address to the tab', false !== strpos( $source, "add_action( 'template_redirect', array( \$this, 'redirect_rss_address' )" ) );

// 6. The invite box has its own Interactivity root, or its search never runs.
$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/inc/extensions/teams/class-extension-teams.php' );
$ok( 'the invite box is an Interactivity root for the manage store', false !== strpos( $source, 'class="clanbite-team-invite" data-wp-interactive="clanbite-team-manage-form"' ) );

// 7. The event address is printed with line breaks, not preserved white space.
$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/blocks/events/event-detail/render.php' );
$style  = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/blocks/events/event-detail/style.scss' );
$ok( 'the event address uses line breaks', false !== strpos( $source, "implode( '<br />'" ) );
$ok( 'and nothing keeps the template white space', false === strpos( $style, 'pre-wrap' ) );

exit( $t->finish() );
