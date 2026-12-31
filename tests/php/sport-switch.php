<?php
/**
 * What happens when a site changes its sport: matches that have started keep the sport they were played under, matches still to be played
 * follow the site, league tables score each match by its own sport, and the upgrade step pins what already exists. Rolled back.
 *
 * Run: php tests/php/sport-switch.php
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

do_action( 'init' );
$site = static function ( string $sport ): void {
	update_option( 'clanbite_matches_settings', '' === $sport ? array() : array( 'sport' => $sport ) );
};
$user = (int) wp_insert_user(
	array(
		'user_login' => 'zzsw' . wp_rand( 100, 999 ),
		'user_pass'  => 'x',
		'user_email' => 'zzsw' . wp_rand( 100, 999 ) . '@e.invalid',
	)
);
$team = static fn( string $n ): int => (int) wp_insert_post(
	array(
		'post_type'   => 'clanbite_team',
		'post_title'  => $n,
		'post_status' => 'publish',
		'post_author' => $user,
	)
);
$A    = $team( 'zzsw Alpha' );
$B    = $team( 'zzsw Bravo' );
$n    = 0;
$make = static function ( string $status = 'live', array $extra = array() ) use ( $A, $B, $user, &$n ): int {
	$id = (int) wp_insert_post(
		array(
			'post_type'   => 'clanbite_match',
			'post_title'  => 'zz switch',
			'post_status' => 'publish',
			'post_author' => $user,
		)
	);
	foreach ( array(
		'home_team_id' => $A,
		'away_team_id' => $B,
		'status'       => $status,
		'visibility'   => 'public',
		'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 7200 + ( ++$n ) ),
	) + $extra as $k => $v ) {
		update_post_meta( $id, "clanbite_match_$k", $v );
	}

	return $id;
};
$tap  = static function ( int $m, string $type, string $side, int $times = 1 ) use ( &$n ): void {
	static $seq = 0;
	for ( $i = 0; $i < $times; $i++ ) {
		clanbite_matches_add_event(
			$m,
			array(
				'type' => $type,
				'team' => $side,
			),
			'official',
			'sw' . $m . '_' . ( ++$seq )
		);
	}
};
$meta = static fn( int $m, string $k ): string => (string) get_post_meta( $m, "clanbite_match_$k", true );

// A rugby match is under way when the site changes to volleyball.
$site( 'rugby-union' );
$live = $make();
$ok( 'a match not yet started follows the site and is not pinned', '' === $meta( $live, 'sport' ) && 'rugby-union' === clanbite_get_active_sport( $live )['slug'] );
$tap( $live, 'try', 'home', 2 );
$ok( 'its first event pins it to the sport it began under', 'rugby-union' === $meta( $live, 'sport' ) );
$site( 'volleyball' );
$ok( 'the site changes sport, and the match keeps rugby union', 'rugby-union' === clanbite_get_active_sport( $live )['slug'] && ! clanbite_sport_uses_sets( $live ) );
$tap( $live, 'conversion', 'home' );
$ok( 'it carries on adding up by rugby rules: two tries and a conversion are 12, not volleyball points', '12' === $meta( $live, 'home_score' ) && '0' === $meta( $live, 'away_score' ), $meta( $live, 'home_score' ) );
$view = Match_Events_View::view( $live, 0 );
$ok( 'and the public view still shows 12, with no sets', 12 === $view['score']['home'] && ! isset( $view['sets'] ), wp_json_encode( $view['score'] ) );
$fresh = $make();
$tap( $fresh, 'point', 'home', 25 );
$ok( 'a match that starts after the change uses the new sport: 25 points is a set', 'volleyball' === $meta( $fresh, 'sport' ) && '1' === $meta( $fresh, 'home_score' ), $meta( $fresh, 'sport' ) . ' ' . $meta( $fresh, 'home_score' ) );
$later = $make( 'scheduled' );
$ok( 'a match still to be played follows the site, whichever it is', 'volleyball' === clanbite_get_active_sport( $later )['slug'] && '' === $meta( $later, 'sport' ) );
$site( 'football' );
$ok( 'and moves with it when the site changes again, until it starts', 'football' === clanbite_get_active_sport( $later )['slug'] );
$ok( 'while the started ones stay where they began', 'rugby-union' === clanbite_get_active_sport( $live )['slug'] && 'volleyball' === clanbite_get_active_sport( $fresh )['slug'] );

// A match entered by hand is pinned when it is finished.
$site( 'rugby-union' );
$by_hand = $make( 'live' );
update_post_meta( $by_hand, 'clanbite_match_home_score', 20 );
update_post_meta( $by_hand, 'clanbite_match_away_score', 10 );
update_post_meta( $by_hand, 'clanbite_match_status', 'finished' );
clanbite_matches()->record_result_if_finished( $by_hand );
$ok( 'a result entered by hand pins the match when it is recorded', 'rugby-union' === $meta( $by_hand, 'sport' ), $meta( $by_hand, 'sport' ) );
$ok(
	'pinning again changes nothing, even after the site has moved on',
	( function () use ( $by_hand, $site ) {
		$site( 'basketball' );

		return 'rugby-union' === clanbite_pin_match_sport( $by_hand );
	} )()
);

// League tables: each match by its own sport.
$site( 'rugby-union' );
$rugby = $make();
$tap( $rugby, 'try', 'home', 4 ); // Alphas win 20-0 with four tries: 4 league points and the try bonus.
update_post_meta( $rugby, 'clanbite_match_status', 'finished' );
$site( 'football' );
$football = $make();
$tap( $football, 'goal', 'home', 2 ); // Alphas win 2-0 under football: 3 points.
update_post_meta( $football, 'clanbite_match_status', 'finished' );
// Whatever the site plays now, Alphas have: 4 (a rugby win entered by hand) + 5 (a rugby win, four tries: 4 and the bonus) + 3 (a football win).
$points_of = static function ( int $team_id ) {
	foreach ( clanbite_matches_get_standings(
		array(
			'min_played' => 0,
			'source'     => 'matches',
		)
	) as $row ) {
		if ( $team_id === $row['team_id'] ) {
			return $row;
		}
	}

	return null;
};
$seen      = array();
foreach ( array( 'rugby-union', 'football', 'basketball', 'volleyball', '' ) as $current ) {
	$site( $current );
	$row              = $points_of( $A );
	$seen[ $current ] = $row ? array( $row['points'], $row['played'], $row['bonus'] ) : null;
}
$ok( 'each match is scored by its own sport, so the table is 12 points from 3 matches with 1 bonus under any sport the site plays', array( array( 12, 3, 1 ) ) === array_values( array_unique( $seen, SORT_REGULAR ) ), wp_json_encode( $seen ) );
$site( 'rugby-union' );
$row = $points_of( $B );
$ok( 'and Bravos, who lost all three, are shown as such', $row && 0 === $row['wins'] && 3 === $row['losses'], wp_json_encode( $row ) );

// A match with no sport of its own, in a finished state, would have followed the site: the upgrade step pins those.
$site( 'football' );
$legacy_live     = $make( 'live' );
$legacy_finished = $make( 'finished' );
$legacy_future   = $make( 'scheduled' );
$has_game        = $make( 'finished', array( 'game' => 12345 ) );
$already         = $make( 'finished', array( 'sport' => 'volleyball' ) );
$site( 'rugby-union' );
$ran = new ReflectionMethod( \Kernowdev\Clanbite\Maintenance::class, 'run_13' );
$ran->setAccessible( true );
$ran->invoke( null );
$ok( 'the upgrade step pins a match in progress and a finished one to the sport the site plays', 'rugby-union' === $meta( $legacy_live, 'sport' ) && 'rugby-union' === $meta( $legacy_finished, 'sport' ), $meta( $legacy_live, 'sport' ) . ' ' . $meta( $legacy_finished, 'sport' ) );
$ok( 'and leaves a match not yet played alone', '' === $meta( $legacy_future, 'sport' ) );
$ok( 'a match whose game gives it a sport is left to its game', '' === $meta( $has_game, 'sport' ) );
$ok( 'and one that already has a sport keeps it', 'volleyball' === $meta( $already, 'sport' ) );
$site( 'basketball' );
$ran->invoke( null );
$ok( 'running it again changes nothing', 'rugby-union' === $meta( $legacy_live, 'sport' ) && 'rugby-union' === $meta( $legacy_finished, 'sport' ) && '' === $meta( $legacy_future, 'sport' ) );
$site( '' );
update_post_meta( $legacy_future, 'clanbite_match_status', 'live' );
$ran->invoke( null );
$ok( 'with no sport chosen it pins the default, esports', 'esports' === $meta( $legacy_future, 'sport' ) );

// The sweep works in batches and carries on where it stopped. Five matches, two at a time: three rounds.
$site( 'football' );
$sweep = array();
foreach ( array( 'live', 'finished', 'live', 'finished', 'live' ) as $i => $status ) {
	$sweep[] = $make( $status );
}
$sweep[] = $make( 'scheduled' );
$sweep[] = $make( 'finished', array( 'game' => 777 ) );
update_option(
	\Kernowdev\Clanbite\Maintenance::PIN_SWEEP_OPTION,
	array(
		'slug'   => 'handball',
		'cursor' => 0,
	),
	false
);
$rounds = 0;
do {
	$done = \Kernowdev\Clanbite\Maintenance::pin_started_matches( 0, 2 );
	++$rounds;
} while ( ! $done && $rounds < 100 );
$ok( 'a sweep that runs out of time stops, and carries on from where it was until nothing is left', $rounds >= 2 && true === $done, (string) $rounds );
$ok( 'every started match it found is pinned to the sport the sweep was started with, whatever the site plays now', 'handball' === $meta( $sweep[0], 'sport' ) && 'handball' === $meta( $sweep[1], 'sport' ) && 'handball' === $meta( $sweep[4], 'sport' ) );
$ok( 'a match not yet played, and one with a game, are left alone', '' === $meta( $sweep[5], 'sport' ) && '' === $meta( $sweep[6], 'sport' ) );
$ok( 'and the sweep is finished: its bookmark is gone', false === get_option( \Kernowdev\Clanbite\Maintenance::PIN_SWEEP_OPTION ) );
$pins = array_map( static fn( int $id ): string => $meta( $id, 'sport' ), $sweep );
\Kernowdev\Clanbite\Maintenance::pin_started_matches( 0, 2 );
$ok( 'with no sweep under way it does nothing', array_map( static fn( int $id ): string => $meta( $id, 'sport' ), $sweep ) === $pins );
$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'clanbite_match_sport'", $sweep[0] ) );
$ok( 'and no match was pinned twice', 1 === $count );

// A sport that is no longer registered falls back to esports rather than failing.
$site( 'esports' );
update_post_meta( $legacy_finished, 'clanbite_match_sport', 'gone-sport' );
$ok( 'a match pinned to a sport that has gone reads as esports', 'esports' === clanbite_get_active_sport( $legacy_finished )['slug'] );

exit( $t->finish() );
