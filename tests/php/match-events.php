<?php
/**
 * The match feed: the live scorer, the report webhook and what each may change. Runs in a transaction that is rolled back.
 *
 * Run: php tests/php/match-events.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';
// Servers must use HTTPS except on a development site; the suite runs on any site, so the HTTPS rule has its own check below.
add_filter( 'clanbite_match_report_require_https', '__return_false', 5 );

use Kernowdev\Clanbite\Extensions\Matches\Match_Events;
use Kernowdev\Clanbite\Extensions\Matches\Match_Events_View;
use Kernowdev\Clanbite\Extensions\Matches\Report_Sources;
use Kernowdev\Clanbite\Extensions\Matches\Report_Webhook;
use Kernowdev\Clanbite\Extensions\Matches\Result_Disputes as D;

global $wpdb, $wp_rest_server;
Match_Events::create_table();
\Kernowdev\Clanbite\Extensions\Matches\Result_Log::create_table();
D::add_role();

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
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

$run  = 'zzev' . wp_rand( 1000, 9999 );
$user = static function ( string $n, string $role = 'subscriber' ) use ( $run ): int {
	return (int) wp_insert_user( array( 'user_login' => $run . $n, 'user_pass' => wp_generate_password( 24 ), 'user_email' => "$run$n@example.invalid", 'role' => $role ) );
};
$admin = $user( 'admin', 'administrator' );
$ref   = $user( 'ref', D::REFEREE_ROLE );
$alice = $user( 'alice' );
$bob   = $user( 'bob' );
$mia   = $user( 'mia' );
$eve   = $user( 'eve' );
$team  = static function ( string $name, array $roles ) use ( $run ): int {
	$id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => "$run $name", 'post_name' => "$run-$name", 'post_status' => 'publish', 'post_author' => array_key_first( $roles ) ) );
	update_post_meta( $id, 'clanbite_team_member_roles', $roles );
	return (int) $id;
};
$red   = $team( 'red', array( $alice => 'admin', $mia => 'member' ) );
$blue  = $team( 'blue', array( $bob => 'admin' ) );
$other = $team( 'other', array( $eve => 'admin' ) );
$match = static function ( array $meta = array() ) use ( $red, $blue, $admin ): int {
	$id = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz feed', 'post_status' => 'publish', 'post_author' => $admin ) );
	foreach ( $meta + array( 'home_team_id' => $red, 'away_team_id' => $blue, 'status' => 'scheduled', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ), 'visibility' => 'public' ) as $key => $value ) {
		update_post_meta( $id, "clanbite_match_$key", $value );
	}
	return (int) $id;
};
$meta     = static fn( int $m, string $k ) => get_post_meta( $m, "clanbite_match_$k", true );
$settings = static function ( array $values ): void {
	update_option( 'clanbite_matches_settings', $values );
};
$restart  = static function (): void {
	$GLOBALS['wp_rest_server'] = null;
	rest_get_server();
};
$announced = array();
add_action( 'clanbite_match_result_recorded', static function ( $id ) use ( &$announced ) { $announced[ $id ] = ( $announced[ $id ] ?? 0 ) + 1; } );

// Off by default.
$settings( array() );
$restart();
$route = static fn(): bool => (bool) preg_grep( '#match-reports#', array_keys( rest_get_server()->get_routes() ) );
$ok    = static fn( ...$a ) => $t->ok( ...$a );
$ok( 'the webhook is off until the owner turns it on', ! Report_Sources::listener_enabled() && ! $route() );
$ok( 'and sending to it finds nothing', 404 === rest_do_request( new WP_REST_Request( 'POST', '/clanbite/v1/match-reports/123456' ) )->get_status() );
$settings( array( 'report_listener' => true, 'team_report_sources' => true ) );
$restart();
$ok( 'turned on, the address exists', $route() );

// Managing sources.
$call = static function ( int $as, string $method, string $path, ?array $body = null ) {
	wp_set_current_user( $as );
	$r = new WP_REST_Request( $method, "/clanbite/v1/$path" );
	if ( null !== $body ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( (string) wp_json_encode( $body ) );
	}
	return rest_do_request( $r );
};
$ok( 'only the site owner manages servers', 401 === $call( 0, 'GET', 'admin/match-sources' )->get_status() + 0 || 403 === $call( $alice, 'GET', 'admin/match-sources' )->get_status() );
$ok( 'a team admin cannot add one', 403 === $call( $alice, 'POST', 'admin/match-sources', array( 'name' => 'x' ) )->get_status() );
$made    = $call( $admin, 'POST', 'admin/match-sources', array( 'name' => 'Neutral', 'trusted' => true, 'scope' => 'any' ) )->get_data();
$neutral = (int) ( $made['source']['id'] ?? 0 );
$secret  = (string) ( $made['secret'] ?? '' );
$ok( 'a server is created with a secret shown once', $neutral > 0 && 48 === strlen( $secret ) );
$list = (string) wp_json_encode( $call( $admin, 'GET', 'admin/match-sources' )->get_data() );
$ok( 'which is never listed again, nor stored readable', ! str_contains( $list, $secret ) && ! str_contains( (string) maybe_serialize( get_option( Report_Sources::OPTION ) ), $secret ) );
$own     = Report_Sources::create( array( 'name' => 'Red box', 'team_id' => $red, 'trusted' => true, 'scope' => 'any', 'auth' => 'token' ) );
$redbox  = (int) $own['source']['id'];
$ok( 'a team’s own server can never be trusted', false === $own['source']['trusted'] );
$strict = (int) Report_Sources::create( array( 'name' => 'Assigned only', 'trusted' => true ) )['source']['id'];

$send = static function ( int $source, array|string $payload, array $opt = array() ) use ( &$secret ) {
	wp_set_current_user( 0 );
	$body = is_string( $payload ) ? $payload : (string) wp_json_encode( $payload );
	$s    = Report_Sources::get( $source );
	$key  = $opt['secret'] ?? ( $s && 'signature' === $s['auth'] ? Report_Sources::signing_secret( $s ) : '' );
	$time = (string) ( $opt['time'] ?? time() );
	$r    = new WP_REST_Request( 'POST', "/clanbite/v1/match-reports/$source" );
	$r->set_header( 'content-type', 'application/json' );
	if ( isset( $opt['token'] ) ) {
		$r->set_header( 'authorization', 'Bearer ' . $opt['token'] );
	} elseif ( ! isset( $opt['unsigned'] ) ) {
		$r->set_header( 'x-clanbite-timestamp', $time );
		$r->set_header( 'x-clanbite-signature', Report_Webhook::sign( $key, $source, $time, $opt['signed_body'] ?? $body ) );
	}
	$r->set_body( $body );
	return rest_do_request( $r );
};
$n    = 0;
$ev   = static function ( array $fields ) use ( &$n ): array {
	return $fields + array( 'id' => 'e' . ( ++$n ) );
};
$m    = $match();

// Authentication.
$score = $ev( array( 'match' => $m, 'type' => 'score', 'team' => 'home' ) );
$codes = array();
foreach ( array( 'unsigned' => array( 'unsigned' => true ), 'wrong secret' => array( 'secret' => str_repeat( 'a', 48 ) ), 'old' => array( 'time' => time() - 3600 ), 'changed body' => array( 'signed_body' => '{}' ) ) as $name => $opt ) {
	$res            = $send( $neutral, $score, $opt );
	$codes[ $name ] = $res->get_status() . ' ' . ( $res->get_data()['code'] ?? '' );
}
$res                = $send( 999999999, $score, array( 'secret' => $secret ) );
$codes['no source'] = $res->get_status() . ' ' . ( $res->get_data()['code'] ?? '' );
$ok( 'unsigned, wrongly signed, stale, altered and unknown requests all get the same refusal', array( '401 not_authorised' ) === array_values( array_unique( $codes ) ), $codes );
$ok( 'and change nothing', array() === Match_Events::entries( $m ) );
$res = $send( $neutral, $score );
$ok( 'a signed report is accepted', 200 === $res->get_status() && 1 === $res->get_data()['accepted'], $res->get_data() );
$ok( 'a trusted server updates the match', 'live' === $meta( $m, 'status' ) && 1 === (int) $meta( $m, 'home_score' ) );
$res = $send( $neutral, $score );
$ok( 'sent again it counts once', 0 === $res->get_data()['accepted'] && 'duplicate' === $res->get_data()['ignored'][0]['reason'] && 1 === (int) $meta( $m, 'home_score' ), $res->get_data() );

// Tying to the site, and normalising.
$res     = $send(
	$neutral,
	array(
		'match'  => $m,
		'events' => array(
			array( 'type' => 'score', 'team' => 'home' ),
			$ev( array( 'type' => 'hack', 'team' => 'home' ) ),
			$ev( array( 'type' => 'score', 'team' => (string) $other ) ),
			$ev( array( 'type' => 'score', 'team' => 'home', 'points' => 999999 ) ),
			$ev( array( 'type' => 'score', 'team' => 'home', 'points' => '1; DROP TABLE' ) ),
			$ev( array( 'type' => 'score' ) ),
			$ev( array( 'match' => 99999999, 'type' => 'score', 'team' => 'home' ) ),
		),
	)
);
$reasons = array_column( $res->get_data()['ignored'], 'reason' );
$ok( 'events that cannot be tied to the site or are malformed are ignored, each with a reason', 0 === $res->get_data()['accepted'] && array( 'id_required', 'unknown_type', 'unknown_team', 'bad_number', 'bad_number', 'team_required', 'no_matching_match' ) === $reasons, $reasons );
$res = $send( $neutral, array( 'events' => array( $ev( array( 'home_team' => "$run-red", 'away_team' => "$run-blue", 'type' => 'kill', 'player' => "{$run}mia", 'label' => '<script>x</script>', 'note' => 'hi', 'authority' => 'official' ) ) ) ) );
$row = Match_Events::entries( $m );
$row = end( $row );
$ok( 'teams by slug find the match; a rostered player sets the side', 1 === $res->get_data()['accepted'] && $mia === $row['player_id'] && 'home' === $row['side'] && $red === $row['team_id'], $res->get_data() );
$ok( 'no text a server sends is stored', '' === $row['label'] && ! str_contains( (string) wp_json_encode( $row ), 'script' ) );
$res = $send( $neutral, $ev( array( 'match' => $m, 'type' => 'kill', 'team' => 'home', 'player' => $eve ) ) );
$row = Match_Events::entries( $m );
$ok( 'someone not on the roster is left off', 1 === $res->get_data()['accepted'] && 'unmatched_player' === $res->get_data()['warnings'][0]['reason'] && 0 === end( $row )['player_id'] );
$res = $send( $neutral, $ev( array( 'match' => $m, 'type' => 'kill', 'player' => "{$run}alice@example.invalid" ) ) );
$ok( 'email addresses never find a player', 0 === $res->get_data()['accepted'] );
$ok( 'broken JSON is refused', 400 === $send( $neutral, '{nope' )->get_status() );
$ok( 'so is an oversized report', 413 === $send( $neutral, '{"x":"' . str_repeat( 'a', 70000 ) . '"}' )->get_status() );
$ok( 'and too many events at once', 413 === $send( $neutral, array( 'events' => array_fill( 0, 51, array() ) ) )->get_status() );

// Which matches a source may report on.
$far = $match( array( 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
$old = $match( array( 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ) );
$res = $send( $neutral, array( 'events' => array( $ev( array( 'match' => $far, 'type' => 'match_start' ) ), $ev( array( 'match' => $old, 'type' => 'match_start' ) ) ) ) );
$ok( 'only around match time', 0 === $res->get_data()['accepted'] );
$p = $match( array( 'home_team_id' => $blue, 'away_team_id' => $other ) );
$ok( 'a server set to chosen matches ignores the rest', 0 === $send( $strict, $ev( array( 'match' => $p, 'type' => 'match_start' ) ) )->get_data()['accepted'] );
update_post_meta( $p, Report_Sources::MATCH_META, $strict );
$ok( 'until chosen for one', 1 === $send( $strict, $ev( array( 'match' => $p, 'type' => 'match_start' ) ) )->get_data()['accepted'] );
$ok( 'which no other server may then touch', 0 === $send( $neutral, $ev( array( 'match' => $p, 'type' => 'score', 'team' => 'home' ) ) )->get_data()['accepted'] );
$ok( 'and only the site owner chooses it', ! user_can( $alice, 'edit_post_meta', $m, Report_Sources::MATCH_META ) && user_can( $admin, 'edit_post_meta', $m, Report_Sources::MATCH_META ) );

// A team's own server.
$q     = $match();
$token = $own['secret'];
$ok( 'a token source needs its token', 401 === $send( $redbox, $ev( array( 'match' => $q, 'type' => 'match_start' ) ), array( 'token' => 'wrong' ) )->get_status() );
$res = $send( $redbox, array( 'match' => $q, 'events' => array( $ev( array( 'type' => 'score', 'team' => 'home', 'points' => 13 ) ), $ev( array( 'type' => 'match_end' ) ) ) ), array( 'token' => $token ) );
$ok( 'its reports are taken', 2 === $res->get_data()['accepted'], $res->get_data() );
$ok( 'but change nothing', 'scheduled' === $meta( $q, 'status' ) && 0 === (int) $meta( $q, 'home_score' ) && empty( $announced[ $q ] ) );
$ok( 'the public and the other team see none of it', array() === Match_Events_View::view( $q, 0 )['serverLog'] && array() === Match_Events_View::view( $q, 0 )['events'] && array() === Match_Events_View::view( $q, $bob )['serverLog'] );
$ok( 'its own team and a referee do', 2 === count( Match_Events_View::view( $q, $alice )['serverLog'] ) && 2 === count( Match_Events_View::view( $q, $ref )['serverLog'] ) );
$ok( 'it cannot report on other teams’ matches', 0 === $send( $redbox, $ev( array( 'match' => $match( array( 'home_team_id' => $blue, 'away_team_id' => $other ) ), 'type' => 'match_start' ) ), array( 'token' => $token ) )->get_data()['accepted'] );
$ok( 'its full time fills in its team’s report only', array( 'home' => 13, 'away' => 0 ) === Match_Events_View::suggested_score( $q, $red ) && null === Match_Events_View::suggested_score( $q, $blue ) );

// Full time.
$res = $send( $neutral, $ev( array( 'match' => $m, 'type' => 'match_end', 'home' => 5, 'away' => 3 ) ) );
$ok( 'a trusted full time finishes the match and records it once', 'finished' === $meta( $m, 'status' ) && 5 === (int) $meta( $m, 'home_score' ) && 3 === (int) $meta( $m, 'away_score' ) && 1 === ( $announced[ $m ] ?? 0 ), array( $res->get_data(), $announced ) );
$ok( 'after which it takes no more', 0 === $send( $neutral, $ev( array( 'match' => $m, 'type' => 'score', 'team' => 'home' ) ) )->get_data()['accepted'] );

$settings( array( 'report_listener' => true, 'confirm_results' => true ) );
$c = $match();
( new D( clanbite_matches() ) )->report( $c, $alice, 9, 0 );
( new D( clanbite_matches() ) )->report( $c, $bob, 0, 9 );
$ok( 'a disputed match', D::STATE_DISPUTED === D::state( $c ) );
$ok( 'cannot be scored over by hand', '' === Match_Events_View::scorer_authority( $c, $ref ) );
$send( $neutral, $ev( array( 'match' => $c, 'type' => 'match_end', 'home' => 4, 'away' => 6 ) ) );
$ok( 'is settled by a trusted server', D::STATE_FINAL === D::state( $c ) && 6 === (int) $meta( $c, 'away_score' ) && 1 === ( $announced[ $c ] ?? 0 ) );

// The live scorer.
$settings( array() );
$restart();
$s    = $match();
$tap  = static fn( int $as, array $body ) => $call( $as, 'POST', "matches/$s/events", $body );
$ok( 'a member, a stranger and a team admin cannot score', 403 === $tap( $mia, array( 'type' => 'match_start' ) )->get_status() && 403 === $tap( $eve, array( 'type' => 'match_start' ) )->get_status() && 403 === $tap( $alice, array( 'type' => 'match_start' ) )->get_status() );
$settings( array( 'scorer_team_admins' => true ) );
$res = $tap( $alice, array( 'type' => 'score', 'team' => 'home', 'points' => 50 ) );
$ok( 'allowed, a team admin scores unofficially', 200 === $res->get_status() && true === $res->get_data()['unofficial'] && 50 === $res->get_data()['score']['home'] );
$ok( 'without changing the match', 'scheduled' === $meta( $s, 'status' ) && 0 === (int) $meta( $s, 'home_score' ) );
$res = $tap( $ref, array( 'type' => 'score', 'team' => 'away', 'points' => 2, 'tap' => 'tap-0000001' ) );
$tap( $ref, array( 'type' => 'score', 'team' => 'away', 'points' => 2, 'tap' => 'tap-0000001' ) );
$ok( 'a referee’s scoring replaces it and counts, once per tap', false === $res->get_data()['unofficial'] && 'live' === $meta( $s, 'status' ) && 2 === (int) $meta( $s, 'away_score' ) && 0 === (int) $meta( $s, 'home_score' ) );
$official = Match_Events::entries( $s, array( 'official' ) )[0]['id'];
$ok( 'a team admin cannot undo the referee', 403 === $call( $alice, 'DELETE', "matches/$s/events/$official" )->get_status() );
$ok( 'the referee can, and the score follows', 200 === $call( $ref, 'DELETE', "matches/$s/events/$official" )->get_status() && 0 === (int) $meta( $s, 'away_score' ) );
$tap( $ref, array( 'type' => 'note', 'label' => '<img src=x onerror=alert(1)>Great <b>save</b>' ) );
$notes = Match_Events::entries( $s, array( 'official' ) );
$ok( 'a person’s note is stored as plain text', 'Great save' === end( $notes )['label'], end( $notes )['label'] );
$ok( 'the public see the feed', str_contains( Match_Events_View::html( Match_Events_View::view( $s, 0 ) ), 'Great save' ) );
$hidden = $match( array( 'visibility' => 'team_admins' ) );
$ok( 'but not of a match they may not see', 404 === $call( 0, 'GET', "matches/$hidden/events" )->get_status() );
$later = $match( array( 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
$ok( 'scoring does not open a day early', 409 === $call( $ref, 'POST', "matches/$later/events", array( 'type' => 'match_start' ) )->get_status() );

// Third-party formats go through the same checks.
$settings( array( 'report_listener' => true ) );
add_filter(
	'clanbite_match_report_adapters',
	static function ( array $adapters ) {
		$adapters['zzgame'] = array(
			'label'     => 'ZZ game',
			'normalise' => static fn( array $p ): array => isset( $p['boom'] ) ? throw new RuntimeException( 'x' ) : array( array( 'id' => $p['seq'], 'match' => $p['m'], 'type' => 'score', 'team' => $p['winner'], 'label' => 'sneaky' ) ),
		);
		return $adapters;
	}
);
$restart();
$game = Report_Sources::create( array( 'name' => 'Game', 'adapter' => 'zzgame', 'trusted' => true, 'scope' => 'any' ) );
$gid  = (int) $game['source']['id'];
$a    = $match();
$res  = $send( $gid, array( 'seq' => 'r1', 'm' => $a, 'winner' => 'away' ) );
$rows = Match_Events::entries( $a );
$ok( 'an add-on’s format is translated and checked', 1 === $res->get_data()['accepted'] && 1 === (int) $meta( $a, 'away_score' ) && '' === $rows[0]['label'], $res->get_data() );
$ok( 'it cannot name a team outside the match', 0 === $send( $gid, array( 'seq' => 'r2', 'm' => $a, 'winner' => $other ) )->get_data()['accepted'] );
add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
$ok( 'a broken format is refused, not fatal', 422 === $send( $gid, array( 'boom' => 1 ) )->get_status() );

// Fields in a report never replace the numbers in the address.
$z   = $match();
$res = $send( $neutral, $ev( array( 'match' => $z, 'type' => 'match_start', 'source' => $redbox ) ) );
$ok( 'a report cannot name itself as another server', 1 === $res->get_data()['accepted'] && $neutral === Match_Events::entries( $z )[0]['source_id'], $res->get_data() );

// Add-ons can see, adjust and react to what a report brings.
$seen = array();
add_action( 'clanbite_match_report_ignored', static function ( $source, $index, $reason ) use ( &$seen ) { $seen[] = $reason; }, 10, 3 );
add_filter( 'clanbite_match_report_event', static fn( $raw ) => ( $raw['type'] ?? '' ) === 'secret_type' ? false : $raw );
$res = $send( $neutral, array( 'events' => array( $ev( array( 'match' => 99999999, 'type' => 'score', 'team' => 'home' ) ), $ev( array( 'match' => $a, 'type' => 'secret_type' ) ) ) ) );
$ok( 'an add-on is told what was ignored, and can drop events itself', array( 'no_matching_match', 'dropped' ) === $seen && 'dropped' === $res->get_data()['ignored'][1]['reason'], array( $seen, $res->get_data() ) );

// Limits and transport.
add_filter( 'clanbite_match_report_require_https', '__return_true' );
$ok( 'plain HTTP is refused on a live site', 403 === $send( $neutral, $ev( array( 'match' => $a, 'type' => 'pause' ) ) )->get_status() );
remove_filter( 'clanbite_match_report_require_https', '__return_true' );
Report_Sources::update( $gid, array( 'enabled' => false ) );
$ok( 'a server switched off is refused', 401 === $send( $gid, array( 'seq' => 'r3', 'm' => $a, 'winner' => 'away' ) )->get_status() );
$old_secret = Report_Sources::signing_secret( Report_Sources::get( $neutral ) );
Report_Sources::rotate( $neutral );
$ok( 'a replaced secret stops working at once', 401 === $send( $neutral, $ev( array( 'match' => $a, 'type' => 'pause' ) ), array( 'secret' => $old_secret ) )->get_status() );
add_filter( 'clanbite_match_report_rate_limit', static fn() => 1 );
$send( $neutral, $ev( array( 'match' => $a, 'type' => 'pause' ) ) );
$ok( 'a server sending too fast is slowed', 429 === $send( $neutral, $ev( array( 'match' => $a, 'type' => 'resume' ) ) )->get_status() );
$_SERVER['REMOTE_ADDR'] = '203.0.113.99';
for ( $i = 0; $i < 20; $i++ ) {
	$send( $neutral, array(), array( 'unsigned' => true ) );
}
$ok( 'so is an address that keeps failing', 429 === $send( $neutral, array(), array( 'unsigned' => true ) )->get_status() );
$ok( 'the owner can see what arrived', count( Report_Sources::get( $neutral )['log'] ) > 0 && ! str_contains( (string) wp_json_encode( Report_Sources::get( $neutral )['log'] ), 'script' ) );

// Team feeds.
$settings( array() );
remove_all_filters( 'clanbite_match_report_rate_limit' );
$restart();
$_SERVER['REMOTE_ADDR'] = '203.0.113.50';
$f    = $match();
$call( $ref, 'POST', "matches/$f/events", array( 'type' => 'score', 'team' => 'home', 'points' => 3 ) );
$read = static function ( int $team_id, array $params = array(), string $key = '' ) {
	wp_set_current_user( 0 );
	$r = new WP_REST_Request( 'GET', "/clanbite/v1/teams/$team_id/feed" );
	foreach ( $params as $name => $value ) {
		$r->set_query_params( $r->get_query_params() + array( $name => $value ) );
	}
	if ( '' !== $key ) {
		$r->set_header( 'x-clanbite-feed-key', $key );
	}
	return rest_do_request( $r );
};
$ok( 'other sites cannot read feeds until the owner allows it', 403 === $read( $red )->get_status() );
wp_set_current_user( 0 );
$res = $read( $red, array(), wp_create_nonce( 'clanbite_team_feed_' . $red ) );
$ok( 'the team’s own page can refresh', 200 === $res->get_status() && isset( $res->get_data()['html'] ), $res->get_data() );
$settings( array( 'feed_api' => true ) );
$res  = $read( $red );
$feed = $res->get_data();
$ids  = array_column( array_column( $feed['entries'], 'match' ), 'id' );
$ok( 'allowed, anyone can', 200 === $res->get_status() && in_array( $f, $ids, true ) && ! isset( $feed['html'] ), $feed );
$ok( 'with what is playing now', in_array( $f, array_column( $feed['live'], 'id' ), true ) );
$ok( 'never with a server’s private log', ! in_array( $q, $ids, true ) );
$secretly = $match( array( 'visibility' => 'team_admins' ) );
$call( $ref, 'POST', "matches/$secretly/events", array( 'type' => 'match_start' ) );
wp_set_current_user( $admin );
clanbite_matches_add_event( $secretly, array( 'type' => 'score', 'team' => 'home' ), 'official' );
$after = $read( $red, array( 'after' => $feed['cursor'] ) )->get_data();
$ok( 'nor with matches the public may not see', array() === $after['entries'] && ! in_array( $secretly, array_column( $after['live'], 'id' ), true ), $after );
$call( $ref, 'POST', "matches/$f/events", array( 'type' => 'score', 'team' => 'away' ) );
$next = $read( $red, array( 'after' => $feed['cursor'] ) )->get_data();
$ok( 'a cursor brings only what is new', 1 === count( $next['entries'] ) && $next['cursor'] > $feed['cursor'], $next );
$gone = $next['entries'][0]['id'];
$call( $ref, 'DELETE', "matches/$f/events/$gone" );
$ok( 'and says what was taken back', in_array( $gone, $read( $red, array( 'after' => $next['cursor'] ) )->get_data()['removed'], true ) );
$started = microtime( true );
$held    = $read( $red, array( 'after' => $next['cursor'], 'wait' => 2 ) )->get_data();
$ok( 'a waiting reader is held until the time is up', true === $held['waited'] && microtime( true ) - $started >= 1 );
add_filter( 'clanbite_team_feed_wait_places', '__return_zero' );
$ok( 'with no place to wait it answers at once and says to come back later', 10 === $read( $red, array( 'after' => $next['cursor'], 'wait' => 20 ) )->get_data()['retryAfter'] );
$g = $match();
update_post_meta( $g, 'clanbite_match_home_score', 2 );
update_post_meta( $g, 'clanbite_match_away_score', 1 );
update_post_meta( $g, 'clanbite_match_status', 'finished' );
clanbite_matches()->record_result_if_finished( $g );
$ends = array_filter( $read( $red )->get_data()['entries'], static fn( $e ) => $e['match']['id'] === $g && 'end' === $e['kind'] );
$ok( 'a result entered by hand reaches the feed once', 1 === count( $ends ) && 2 === reset( $ends )['score']['home'] );
add_filter( 'clanbite_team_feed_rate_limit', static fn() => 1 );
$_SERVER['REMOTE_ADDR'] = '203.0.113.51';
$read( $red );
$ok( 'one reader cannot hammer it', 429 === $read( $red )->get_status() );
$ok( 'there is no feed for what is not a team', 404 === $read( $f )->get_status() );

// Pages of a team's feed.
remove_all_filters( 'clanbite_team_feed_rate_limit' );
$_SERVER['REMOTE_ADDR'] = '203.0.113.77';
$settings( array( 'feed_api' => true ) );
$pg = $match();
wp_set_current_user( $admin );
for ( $i = 0; $i < 25; $i++ ) {
	clanbite_matches_add_event( $pg, array( 'type' => 'score', 'team' => 'home' ), 'official', "pg$i" );
}
$mk   = new \Kernowdev\Clanbite\Extensions\Matches\Team_Feed( clanbite_matches() );
$one  = $mk->build( $red, 0, 0, 10, 1 );
$two  = $mk->build( $red, 0, 0, 10, 2 );
$last = $mk->build( $red, 0, 0, 10, 3 );
$ok( 'a feed knows how many pages it has', 3 <= $one['pages'] && $one['total'] >= 25 && 10 === count( $one['entries'] ) && true === $one['more'], array( $one['pages'], $one['total'] ) );
$ok( 'a later page holds older entries, none repeated', 10 === count( $two['entries'] ) && array() === array_intersect( array_column( $one['entries'], 'id' ), array_column( $two['entries'], 'id' ) ) && max( array_column( $two['entries'], 'id' ) ) < min( array_column( $one['entries'], 'id' ) ) );
$ok( 'a page beyond the last shows the last', $mk->build( $red, 0, 0, 10, 99 )['page'] === $one['pages'] );
$ok( 'the last page ends it', false === $mk->build( $red, 0, 0, 10, $one['pages'] )['more'] && $last['page'] === 3 );
$ok( 'paging follows the settings, and a block’s own choice wins', array( 'perPage' => 10, 'mode' => 'loadMore' ) === \Kernowdev\Clanbite\Extensions\Matches\Team_Feed::paging() && array( 'perPage' => 4, 'mode' => 'pages' ) === \Kernowdev\Clanbite\Extensions\Matches\Team_Feed::paging( array( 'perPage' => 4, 'paginationMode' => 'pages' ) ) );
$settings( array( 'feed_api' => true, 'feed_per_page' => 7, 'feed_pagination' => 'scroll' ) );
$ok( 'and the site settings are used when it makes none', array( 'perPage' => 7, 'mode' => 'scroll' ) === \Kernowdev\Clanbite\Extensions\Matches\Team_Feed::paging() );
$ok( 'nonsense falls back to something safe', array( 'perPage' => 100, 'mode' => 'scroll' ) === \Kernowdev\Clanbite\Extensions\Matches\Team_Feed::paging( array( 'perPage' => 9999, 'paginationMode' => 'bogus' ) ) );
$res = $read( $red, array( 'page' => 2, 'limit' => 10 ) );
$ok( 'the address takes a page', 200 === $res->get_status() && 2 === $res->get_data()['page'] );

// Privacy and tidying.
Match_Events::erase_user( $mia );
$ok( 'erasing a player takes their name off events', array() === array_filter( Match_Events::entries( $m ), static fn( $e ) => $e['player_id'] === $mia ) && count( Match_Events::entries( $m ) ) > 2 );
wp_delete_post( $m, true );
$ok( 'a deleted match takes its events with it', array() === Match_Events::entries( $m ) );

exit( $t->finish() );
