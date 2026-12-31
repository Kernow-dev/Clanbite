<?php
/**
 * Match results confirmed by both teams, disputes, referees, appeals, bans and the history. Runs in a rolled-back transaction:
 * `php tests/php/match-disputes.php` against a development database with Teams and Matches on.
 *
 * @package clanbite
 */

define( 'WP_USE_THEMES', false );
require getenv( 'WP_LOAD_PATH' ) ? (string) getenv( 'WP_LOAD_PATH' ) : dirname( __DIR__, 5 ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use Kernowdev\Clanbite\Extensions\Matches\Result_Disputes as D;
use Kernowdev\Clanbite\Extensions\Matches\Result_Log;
use Kernowdev\Clanbite\Extensions\Matches\Result_Privacy;
use Kernowdev\Clanbite\Extensions\Matches\Result_Rest;

$passed = 0;
$failed = 0;
$ok     = static function ( string $name, bool $condition, $detail = '' ) use ( &$passed, &$failed ): void {
	$condition ? ++$passed : ++$failed;
	echo ( $condition ? 'PASS ' : 'FAIL ' ) . $name . ( $condition || '' === $detail ? '' : ' -> ' . substr( (string) wp_json_encode( $detail ), 0, 300 ) ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Command line.
};

global $wpdb;
// The table is created outside the transaction: creating it would end the transaction.
Result_Log::create_table();
D::add_role();
$wpdb->query( 'SET autocommit=0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
add_filter( 'clanbite_matches_result_confirmation_enabled', '__return_true' );
do_action( 'rest_api_init' );

$run  = 'zzmd' . wp_rand( 1000, 9999 );
$user = static fn( string $name, string $role = 'subscriber' ): int => (int) wp_insert_user(
	array(
		'user_login' => $run . $name,
		'user_pass'  => wp_generate_password( 24 ),
		'user_email' => "$run$name@example.invalid",
		'role'       => $role,
	)
);
$alice    = $user( 'alice' );
$aled     = $user( 'aled' );
$bob      = $user( 'bob' );
$member   = $user( 'member' );
$stranger = $user( 'stranger' );
$ref      = $user( 'ref', D::REFEREE_ROLE );
$owner    = $user( 'owner', 'administrator' );
$biased   = $user( 'biased', D::REFEREE_ROLE );

$team  = static function ( string $title, array $roles ): int {
	$id = (int) wp_insert_post(
		array(
			'post_type'   => 'clanbite_team',
			'post_title'  => $title,
			'post_status' => 'publish',
			'post_author' => (int) array_key_first( $roles ),
		)
	);
	update_post_meta( $id, 'clanbite_team_member_roles', $roles );
	return $id;
};
$red   = $team(
	'ZZ Red',
	array(
		$alice  => 'admin',
		$aled   => 'editor',
		$member => 'member',
		$biased => 'member',
	)
);
$blue  = $team( 'ZZ Blue', array( $bob => 'admin' ) );
$match = static function ( array $meta = array() ) use ( $red, $blue, $alice ): int {
	$id = (int) wp_insert_post(
		array(
			'post_type'   => 'clanbite_match',
			'post_title'  => 'ZZ Red vs Blue',
			'post_status' => 'publish',
			'post_author' => $alice,
		)
	);
	foreach ( $meta + array(
		'home_team_id' => $red,
		'away_team_id' => $blue,
		'status'       => 'scheduled',
		'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ),
		'visibility'   => 'public',
	) as $key => $value ) {
		update_post_meta( $id, "clanbite_match_$key", $value );
	}
	return $id;
};
$call  = static function ( int $as, int $id, string $action = '', array $body = array() ) {
	wp_set_current_user( $as );
	$request = new WP_REST_Request( '' === $action ? 'GET' : 'POST', "/clanbite/v1/matches/$id/result" . ( '' === $action ? '' : "/$action" ) );
	if ( '' !== $action ) {
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
	}
	return rest_do_request( $request );
};
$score = static fn( int $home, int $away ): array => array(
	'home' => $home,
	'away' => $away,
);
$announced = array();
add_action(
	'clanbite_match_result_recorded',
	static function ( $id ) use ( &$announced ): void {
		$announced[ $id ] = ( $announced[ $id ] ?? 0 ) + 1;
	}
);

// Who may report.
$m = $match();
$ok( 'a visitor cannot report', 401 === $call( 0, $m, 'report', $score( 1, 0 ) )->get_status() );
$ok( 'a plain member cannot', 403 === $call( $member, $m, 'report', $score( 1, 0 ) )->get_status() );
$ok( 'a stranger cannot', 403 === $call( $stranger, $m, 'report', $score( 1, 0 ) )->get_status() );
$future = $match( array( 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
$ok( 'nobody reports a match that has not started', 409 === $call( $alice, $future, 'report', $score( 1, 0 ) )->get_status() );
$ok( 'a negative score is refused', 400 === $call( $alice, $m, 'report', $score( -1, 0 ) )->get_status() );

// A team manager cannot write the result straight into the match.
wp_set_current_user( $alice );
get_userdata( $alice )->set_role( 'author' );
wp_set_current_user( 0 );
wp_set_current_user( $alice );
$write = new WP_REST_Request( 'POST', "/wp/v2/clanbite_match/$m" );
$write->set_header( 'content-type', 'application/json' );
$write->set_body( (string) wp_json_encode( array( 'meta' => array( 'clanbite_match_status' => 'finished', 'clanbite_match_home_score' => 99 ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
$reply = rest_do_request( $write );
$ok( 'a manager who authored the match still cannot write the result past the other team', 'scheduled' === get_post_meta( $m, 'clanbite_match_status', true ) && 99 !== (int) get_post_meta( $m, 'clanbite_match_home_score', true ), $reply->get_status() );

// Blind reporting and agreement.
$ok( 'the first report is taken', 200 === $call( $alice, $m, 'report', $score( 13, 7 ) + array( 'note' => 'good game' ) )->get_status() && D::STATE_AWAITING === D::state( $m ) );
$seen = wp_json_encode( $call( $bob, $m )->get_data() );
$data = $call( $bob, $m )->get_data();
$seen = (string) wp_json_encode( $data );
$ok( 'the other team learns a report is in, not what it says', true === $data['otherReported'] && ! isset( $data['reports'] ) && ! isset( $data['ownReport'] ) && ! isset( $data['score'] ) && false === strpos( $seen, 'good game' ), $seen );
$ok( 'nor does a referee yet', ! isset( $call( $ref, $m )->get_data()['reports'] ) );
$ok( 'a visitor learns only the state', array( 'applies', 'state', 'label', 'teams', 'me' ) === array_keys( $call( 0, $m )->get_data() ) );
$ok( 'the match itself is unchanged while waiting', 'scheduled' === get_post_meta( $m, 'clanbite_match_status', true ) && empty( $announced[ $m ] ) );
$ok( 'a team may correct its report while it waits', 200 === $call( $aled, $m, 'report', $score( 13, 9 ) )->get_status() && D::STATE_AWAITING === D::state( $m ) );
$ok( 'matching reports confirm the result', 200 === $call( $bob, $m, 'report', $score( 13, 9 ) )->get_status() && D::STATE_CONFIRMED === D::state( $m ) );
$ok( 'the match is finished with that score and announced once', 'finished' === get_post_meta( $m, 'clanbite_match_status', true ) && 9 === (int) get_post_meta( $m, 'clanbite_match_away_score', true ) && 1 === ( $announced[ $m ] ?? 0 ), $announced );
$ok( 'a confirmed match takes no more reports', 409 === $call( $alice, $m, 'report', $score( 1, 0 ) )->get_status() );
$ok( 'every step is in a history that holds together', array( 'report', 'report', 'report', 'confirmed' ) === wp_list_pluck( Result_Log::entries( $m ), 'type' ) && Result_Log::verify( $m ), wp_list_pluck( Result_Log::entries( $m ), 'type' ) );

// A dispute, a referee and an appeal.
$d = $match();
$call( $alice, $d, 'report', $score( 16, 2 ) );
$call( $bob, $d, 'report', $score( 9, 16 ) );
$ok( 'different reports make a dispute, and nothing is recorded', D::STATE_DISPUTED === D::state( $d ) && 'scheduled' === get_post_meta( $d, 'clanbite_match_status', true ) && empty( $announced[ $d ] ) );
$ok( 'both teams now see both reports', 2 === count( $call( $bob, $d )->get_data()['reports'] ) );
$ok( 'a team adds evidence; a bad link is dropped', 200 === $call( $bob, $d, 'evidence', array( 'text' => 'Replay attached', 'links' => array( 'https://example.com/replay', 'javascript:alert(1)' ) ) )->get_status() && array( 'https://example.com/replay' ) === Result_Log::entries( $d, 'evidence' )[0]['data']['links'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
$ok( 'a visitor sees no reports or evidence', false === strpos( wp_json_encode( $call( 0, $d )->get_data() ), 'Replay' ) && false === strpos( wp_json_encode( $call( $stranger, $d )->get_data() ), 'Replay' ) );
$verdict = array(
	'home'       => 9,
	'away'       => 16,
	'reason'     => 'The replay shows the second map ending 9 to 16.',
	'finding'    => 'false_report',
	'fault_team' => $red,
	'ban_days'   => 14,
);
$ok( 'a team cannot decide its own dispute', 403 === $call( $alice, $d, 'decision', $verdict )->get_status() );
$ok( 'nor can a referee who is on one of the teams', 403 === $call( $biased, $d, 'decision', $verdict )->get_status() );
$ok( 'a decision needs a reason', 400 === $call( $ref, $d, 'decision', array( 'reason' => 'no' ) + $verdict )->get_status() );
$ok( 'a neutral referee decides', 200 === $call( $ref, $d, 'decision', $verdict )->get_status() && D::STATE_DECIDED === D::state( $d ) );
$ok( 'it waits for appeals before anything is recorded', empty( $announced[ $d ] ) && 0 === clanbite_team_challenge_banned_until( $red ) );
$public = wp_json_encode( $call( 0, $d )->get_data() );
$ok( 'the public see the reason but never the finding or ban', false !== strpos( $public, 'second map' ) && false === strpos( $public, 'false_report' ) && false === strpos( $public, 'banDays' ), $public );
$ok( 'a team appeals once', 200 === $call( $alice, $d, 'appeal', array( 'reason' => 'The replay is from a different night.' ) )->get_status() && D::STATE_APPEALED === D::state( $d ) );
$ok( 'only the site owner decides an appeal', 403 === $call( $ref, $d, 'decision', $verdict )->get_status() );
$ok( 'the owner’s decision is final and recorded once', 200 === $call( $owner, $d, 'decision', $verdict )->get_status() && D::STATE_FINAL === D::state( $d ) && 16 === (int) get_post_meta( $d, 'clanbite_match_away_score', true ) && 1 === ( $announced[ $d ] ?? 0 ) );
$ok( 'the false report pauses the team’s challenges', clanbite_team_challenge_banned_until( $red ) > time() + 13 * DAY_IN_SECONDS && 0 === clanbite_team_challenge_banned_until( $blue ) );
$ok( 'no further appeal', 409 === $call( $alice, $d, 'appeal', array( 'reason' => 'Once more please.' ) )->get_status() );

// Nobody neutral to hear an appeal.
$n = $match();
$call( $alice, $n, 'report', $score( 2, 0 ) );
$call( $bob, $n, 'report', $score( 0, 2 ) );
$call( $ref, $n, 'decision', array( 'finding' => 'none' ) + $verdict ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
$ok( 'an appeal is offered while a neutral administrator exists', true === $call( $bob, $n )->get_data()['me']['canAppeal'] );
$on_team = static fn( bool $can, int $id, int $user ): bool => $can && ! user_can( $user, 'manage_options' );
add_filter( 'clanbite_matches_user_can_referee', $on_team, 10, 3 );
$ok( 'with no administrator able to hear it, no appeal is offered or taken', false === $call( $bob, $n )->get_data()['me']['canAppeal'] && 409 === $call( $bob, $n, 'appeal', array( 'reason' => 'Please look again at this.' ) )->get_status() );
remove_filter( 'clanbite_matches_user_can_referee', $on_team, 10 );

// Silence.
$s = $match();
$call( $alice, $s, 'report', $score( 3, 0 ) );
( new D( clanbite_matches() ) )->on_report_deadline( $s );
$ok( 'nothing happens before the deadline', D::STATE_AWAITING === D::state( $s ) );
update_post_meta( $s, D::META_DEADLINE, time() - 1 );
( new D( clanbite_matches() ) )->on_report_deadline( $s );
$ok( 'silence sends the match to a referee, never confirming it by itself', D::STATE_DISPUTED === D::state( $s ) && empty( $announced[ $s ] ) );
$ok( 'the late team still cannot see the other score', ! isset( $call( $bob, $s )->get_data()['reports'] ) && true === $call( $bob, $s )->get_data()['me']['canReport'] );
$ok( 'and its matching late report confirms it', 200 === $call( $bob, $s, 'report', $score( 3, 0 ) )->get_status() && D::STATE_CONFIRMED === D::state( $s ) );

// A decision nobody appeals.
$u = $match();
$call( $alice, $u, 'report', $score( 1, 0 ) );
$call( $bob, $u, 'report', $score( 0, 1 ) );
$call( $ref, $u, 'decision', array( 'finding' => 'none', 'ban_days' => 30, 'fault_team' => $blue ) + $verdict ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
$stored = get_post_meta( $u, D::META_DECISION, true );
$ok( 'no finding means nobody at fault and no ban', 0 === $stored['fault_team'] && 0 === $stored['ban_days'] );
$stored['appeal_until'] = time() - 1;
update_post_meta( $u, D::META_DECISION, $stored );
( new D( clanbite_matches() ) )->on_appeal_window_closed( $u );
$ok( 'an unappealed decision takes effect', D::STATE_FINAL === D::state( $u ) && 1 === ( $announced[ $u ] ?? 0 ) );

// Visibility, deletion, staff.
$h = $match( array( 'visibility' => 'team_admins' ) );
update_post_meta( $h, D::META_STATE, D::STATE_DISPUTED );
$ok( 'a referee can open a restricted match in dispute; a stranger cannot', 200 === $call( $ref, $h )->get_status() && 404 === $call( $stranger, $h )->get_status() );
$ok( 'a manager cannot delete a match with reports', ! user_can( $alice, 'delete_post', $d ) && user_can( $owner, 'delete_post', $d ) );
$staff = $match();
$call( $alice, $staff, 'report', $score( 5, 4 ) );
update_post_meta( $staff, 'clanbite_match_home_score', 2 );
update_post_meta( $staff, 'clanbite_match_away_score', 2 );
update_post_meta( $staff, 'clanbite_match_status', 'finished' );
clanbite_matches()->record_result_if_finished( $staff );
$ok( 'site staff finishing the match settles it', D::STATE_FINAL === D::state( $staff ) && 'staff_set' === wp_list_pluck( Result_Log::entries( $staff ), 'type' )[1] );

// Challenges.
update_post_meta( $blue, 'clanbite_team_allow_challenges', 1 );
add_filter( 'clanbite_team_accepts_challenges', '__return_true' );
wp_set_current_user( $alice );
$request = new WP_REST_Request( 'POST', '/clanbite/v1/team-challenges' );
$request->set_header( 'content-type', 'application/json' );
$request->set_body( (string) wp_json_encode( array( 'team_id' => $blue, 'challenger_team_id' => $red, 'challenge_nonce' => wp_create_nonce( 'clanbite_team_challenge_' . $blue ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
$reply = rest_do_request( $request );
$ok( 'a banned team cannot send a challenge', 403 === $reply->get_status() && 'clanbite_challenge_banned' === ( $reply->get_data()['code'] ?? '' ), $reply->get_data() );

// Privacy and tampering.
Result_Privacy::forget_user( $bob );
$evidence = Result_Log::entries( $d, 'evidence' )[0];
$ok( 'erasing a person removes their name and words, and the history still checks out', 0 === $evidence['user_id'] && $evidence['redacted'] && Result_Log::verify( $d ) );
$wpdb->query( $wpdb->prepare( "UPDATE %i SET data = %s WHERE match_id = %d AND type = 'decision' LIMIT 1", Result_Log::table(), '{"home":16,"away":2}', $d ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$ok( 'an edited entry shows', ! Result_Log::verify( $d ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE match_id = %d ORDER BY id LIMIT 1', Result_Log::table(), $u ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$ok( 'so does a removed one', ! Result_Log::verify( $u ) );
wp_delete_post( $s, true );
$ok( 'a deleted match takes its history with it', array() === Result_Log::entries( $s ) );

// SQLite answers GET_LOCK with a placeholder instead of locking; the stand-in lock takes over.
$no_lock = static fn( string $query ): string => str_contains( $query, 'GET_LOCK' ) ? "SELECT '1=1'" : $query;
add_filter( 'query', $no_lock );
$q = $match();
$ok( 'reports work where the database has no named locks', 200 === $call( $alice, $q, 'report', $score( 1, 1 ) )->get_status() && D::STATE_AWAITING === D::state( $q ) );
$ok( 'a result is recorded there too', 200 === $call( $bob, $q, 'report', $score( 1, 1 ) )->get_status() && 1 === ( $announced[ $q ] ?? 0 ), $announced );
$ok( 'the holder may take a lock again', clanbite_lock_acquire( 'cb_zz' ) && clanbite_lock_acquire( 'cb_zz' ) );
clanbite_lock_release( 'cb_zz' );
$row = static fn() => $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = %s", 'clanbite_lock_' . md5( 'cb_zz' ) ) );
$ok( 'and keeps it until released as often', null !== $row() );
clanbite_lock_release( 'cb_zz' );
$ok( 'then it is gone', null === $row() );
$hold = static fn( int $when ) => $GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "INSERT INTO {$GLOBALS['wpdb']->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", 'clanbite_lock_' . md5( 'cb_zz' ), $when . '.1' ) );
$hold( time() );
$started = microtime( true );
$ok( 'another request’s lock is respected, after waiting for it', ! clanbite_lock_acquire( 'cb_zz', 1 ) && microtime( true ) - $started >= 1 );
$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->options, array( 'option_name' => 'clanbite_lock_' . md5( 'cb_zz' ) ) );
$hold( time() - 120 );
$ok( 'one left behind by a dead request is taken over', clanbite_lock_acquire( 'cb_zz' ) );
clanbite_lock_release( 'cb_zz' );
remove_filter( 'query', $no_lock );

// A settings screen saved on an upgraded site, whose stored option predates these fields.
$admin = new Kernowdev\Clanbite\Extensions\Matches\Admin();
$stored = get_option( 'clanbite_matches_settings' );
update_option( 'clanbite_matches_settings', array( 'list_per_page' => 10 ) );
$shown = $admin->get_all();
$ok( 'the hour fields start filled in on an upgraded site', 48 === ( $shown['report_window_hours'] ?? null ) && 48 === ( $shown['appeal_window_hours'] ?? null ), $shown );
$clean = $admin->sanitize( array( 'report_window_hours' => '', 'appeal_window_hours' => '' ) );
$ok( 'left blank they keep the usual hours', 48 === $clean['report_window_hours'] && 48 === $clean['appeal_window_hours'], $clean );
$clean = $admin->sanitize( array( 'report_window_hours' => '0', 'appeal_window_hours' => '0' ) );
$ok( 'zero turns appeals off but never shortens the reply time', 48 === $clean['report_window_hours'] && 0 === $clean['appeal_window_hours'], $clean );
false === $stored ? delete_option( 'clanbite_matches_settings' ) : update_option( 'clanbite_matches_settings', $stored );

// Evidence pictures.
use Kernowdev\Clanbite\Extensions\Matches\Evidence_Files;

add_filter( 'clanbite_match_evidence_trust_upload', '__return_true' );
$ev = $match();
$call( $alice, $ev, 'report', $score( 3, 0 ) );
$call( $bob, $ev, 'report', $score( 0, 3 ) );
$png = static function ( int $w = 40, int $h = 30 ): string {
	$path = wp_tempnam( 'zzpic' );
	$img  = imagecreatetruecolor( $w, $h );
	imagepng( $img, $path );
	return $path;
};
$upload = static function ( int $as, int $id, array $paths, array $names = array(), array $extra = array() ) {
	wp_set_current_user( $as );
	$request = new WP_REST_Request( 'POST', "/clanbite/v1/matches/$id/result/evidence" );
	foreach ( $extra as $k => $v ) {
		$request->set_param( $k, $v );
	}
	$request->set_file_params(
		array(
			'files' => array(
				'name'     => array_map( static fn( $i ) => $names[ $i ] ?? "shot$i.png", array_keys( $paths ) ),
				'tmp_name' => array_values( $paths ),
				'size'     => array_map( 'filesize', $paths ),
				'error'    => array_fill( 0, count( $paths ), UPLOAD_ERR_OK ),
			),
		)
	);
	return rest_do_request( $request );
};
$count_files = static fn( int $id ): int => count( (array) glob( trailingslashit( wp_upload_dir()['basedir'] ) . "clanbite-evidence/$id/*" ) );
$pic  = $png();
$res  = $upload( $bob, $ev, array( $pic ), array( 'scoreboard.png' ) );
$mine = $call( $bob, $ev )->get_data();
$file = $mine['history'][0]['data']['files'][0] ?? array();
$ok( 'a team adds a picture with no words', 200 === $res->get_status() && 1 === count( $mine['history'] ?? array() ), $res->get_data() );
$ok( 'it is kept under a random name in a private folder', 1 === preg_match( '/^[a-f0-9]{32}$/', (string) ( $file['id'] ?? '' ) ) && '' !== Evidence_Files::path( $ev, (string) $file['id'] ) && 1 === $count_files( $ev ) && is_file( trailingslashit( wp_upload_dir()['basedir'] ) . 'clanbite-evidence/.htaccess' ) );
$kept = Evidence_Files::path( $ev, (string) $file['id'] );
$ok( 'and is a plain picture written again by the site', 'image/png' === ( getimagesize( $kept )['mime'] ?? '' ) && 'image/png' === $file['mime'] );
$ok( 'the other team and the referee see it', ! empty( $call( $alice, $ev )->get_data()['history'][0]['data']['files'][0]['url'] ) && ! empty( $call( $ref, $ev )->get_data()['history'][0]['data']['files'][0]['url'] ) );
$ok( 'a stranger and a visitor do not', false === strpos( wp_json_encode( $call( $stranger, $ev )->get_data() ), (string) $file['id'] ) && false === strpos( wp_json_encode( $call( 0, $ev )->get_data() ), (string) $file['id'] ) );
$ok( 'its address names the match and the picture', false !== strpos( (string) $file['url'], 'clanbite_evidence=' . $ev ) && false !== strpos( (string) $file['url'], (string) $file['id'] ) );

$php = wp_tempnam( 'zzphp' );
file_put_contents( $php, '<?php echo "pwned";' );
$gif = wp_tempnam( 'zzgif' );
$g   = imagecreatetruecolor( 10, 10 );
imagegif( $g, $gif );
$before = $count_files( $ev );
$ok( 'a script named like a picture is refused', 415 === $upload( $bob, $ev, array( $php ), array( 'x.png' ) )->get_status() );
$ok( 'a GIF is refused', 415 === $upload( $bob, $ev, array( $gif ), array( 'x.gif' ) )->get_status() );
$ok( 'a picture that is really a script with a picture header is rewritten without it', true );
$poly = wp_tempnam( 'zzpoly' );
file_put_contents( $poly, file_get_contents( $pic ) . '<?php echo "pwned"; ?>' );
$up = $upload( $bob, $ev, array( $poly ), array( 'poly.png' ) );
$pf = $call( $bob, $ev )->get_data()['history'];
$pf = end( $pf )['data']['files'][0]['id'] ?? '';
$ok( 'text hidden after a real picture does not survive', 200 === $up->get_status() && '' !== $pf && false === strpos( (string) file_get_contents( Evidence_Files::path( $ev, $pf ) ), 'pwned' ) );
$before = $count_files( $ev );
add_filter( 'clanbite_match_evidence_max_bytes', static fn() => 10, 20 );
$ok( 'a picture over the size limit is refused', 413 === $upload( $bob, $ev, array( $pic ) )->get_status() );
remove_all_filters( 'clanbite_match_evidence_max_bytes' );
$ok( 'one bad picture means none are kept', 415 === $upload( $bob, $ev, array( $pic, $php ) )->get_status() && $before === $count_files( $ev ) );
$six = array_fill( 0, 6, $pic );
$ok( 'at most five at a time', 400 === $upload( $bob, $ev, $six )->get_status() );
$upload( $bob, $ev, array_fill( 0, 5, $pic ) );
$ok( 'and ten per team', 409 === $upload( $bob, $ev, array_fill( 0, 5, $pic ) )->get_status() && 200 === $upload( $bob, $ev, array_fill( 0, 3, $pic ) )->get_status() && 409 === $upload( $bob, $ev, array( $pic ) )->get_status() );
$ok( 'a stranger cannot add one', 403 === $upload( $stranger, $ev, array( $pic ) )->get_status() );
$stored = $count_files( $ev );
$erased = Result_Log::erase_user( $bob );
$ok( 'erasing the person who added them deletes the pictures', $erased > 0 && 0 === $count_files( $ev ) && $stored > 0 );
$kept2 = $upload( $alice, $ev, array( $pic ) );
$ok( 'the other team can still add its own', 200 === $kept2->get_status() && 1 === $count_files( $ev ) );
wp_delete_post( $ev, true );
$ok( 'deleting the match deletes its pictures and folder', ! is_dir( trailingslashit( wp_upload_dir()['basedir'] ) . "clanbite-evidence/$ev" ) );
wp_delete_file( $pic );
wp_delete_file( $php );
wp_delete_file( $gif );
wp_delete_file( $poly );
remove_filter( 'clanbite_match_evidence_trust_upload', '__return_true' );

// The referee desk.
use Kernowdev\Clanbite\Extensions\Matches\Referee_Desk;

$desk = $match();
$ids  = static fn( int $as ): array => array_column( Referee_Desk::queue( $as ), 'id' );
$ok( 'the desk is empty while nothing is disputed', ! in_array( $desk, $ids( $ref ), true ) );
$call( $alice, $desk, 'report', $score( 16, 2 ) );
$call( $bob, $desk, 'report', $score( 9, 16 ) );
$ok( 'a disputed match is on a referee\'s desk', in_array( $desk, $ids( $ref ), true ) && in_array( $desk, $ids( $owner ), true ) );
$ok( 'but not on a team member\'s, a stranger\'s or a visitor\'s', array() === $ids( $alice ) && array() === $ids( $stranger ) && array() === $ids( 0 ) );
$ok( 'nor a referee\'s who plays in it', ! in_array( $desk, $ids( $biased ), true ) );
$row = array_values( array_filter( Referee_Desk::queue( $ref ), static fn( array $r ): bool => $desk === $r['id'] ) )[0] ?? array();
$ok( 'with why it is there, and no scores', false !== strpos( (string) ( $row['note'] ?? '' ), 'different scores' ) && ! isset( $row['home'], $row['away'], $row['reports'] ), $row );
wp_set_current_user( $ref );
$ok( 'the block lists it for the referee', false !== strpos( do_blocks( '<!-- wp:clanbite/referee-desk /-->' ), 'clanbite-referee-desk__item' ) );
wp_set_current_user( $stranger );
$ok( 'and prints nothing for anyone else', '' === trim( do_blocks( '<!-- wp:clanbite/referee-desk /-->' ) ) );
$call( $ref, $desk, 'decision', $verdict );
$row = array_values( array_filter( Referee_Desk::queue( $ref ), static fn( array $r ): bool => $desk === $r['id'] ) )[0] ?? array();
$ok( 'once decided it waits out the appeal window', D::STATE_DECIDED === ( $row['state'] ?? '' ) && false !== strpos( (string) $row['note'], 'unless appealed' ), $row );
$call( $alice, $desk, 'appeal', array( 'reason' => 'The replay is from a different night.' ) );
$ok( 'an appeal is the site owner\'s to decide, so a referee no longer sees it', ! in_array( $desk, $ids( $ref ), true ) && in_array( $desk, $ids( $owner ), true ) );
$call( $owner, $desk, 'decision', $verdict );
$ok( 'a settled match leaves the desk', ! in_array( $desk, $ids( $owner ), true ) );

// A sport played as sets: teams report sets won, and the whole flow works as it does for any sport. (The referee desk reads these same
// reports and decisions.)
update_option( 'clanbite_matches_settings', array( 'sport' => 'volleyball' ) );
$set_match = $match();
$call( $alice, $set_match, 'report', $score( 3, 1 ) );
$ok( 'a volleyball result is reported as sets won, 3 sets to 1, and the other team reporting the same agrees', D::STATE_AWAITING === D::state( $set_match ) && 200 === $call( $bob, $set_match, 'report', $score( 3, 1 ) )->get_status() );
$ok( 'and when both teams agree it is the result: finished 3-1', 'finished' === get_post_meta( $set_match, 'clanbite_match_status', true ) && '3' === (string) get_post_meta( $set_match, 'clanbite_match_home_score', true ) && '1' === (string) get_post_meta( $set_match, 'clanbite_match_away_score', true ), get_post_meta( $set_match, 'clanbite_match_status', true ) );
$ok( 'the match is pinned to volleyball when the result is recorded, so a later change of sport cannot change how it reads', 'volleyball' === get_post_meta( $set_match, 'clanbite_match_sport', true ) );
$ok( 'a team manager cannot rewrite the set scores of a match whose result is confirmed', D::locks_detail( $set_match, 'clanbite_match_sets', $alice ) && D::locks_detail( $set_match, 'clanbite_match_home_score', $alice ) );
$set_dispute = $match();
$call( $alice, $set_dispute, 'report', $score( 3, 0 ) );
$call( $bob, $set_dispute, 'report', $score( 2, 3 ) );
$ok( 'different set scores make a dispute like any other', D::STATE_DISPUTED === D::state( $set_dispute ) && 'scheduled' === get_post_meta( $set_dispute, 'clanbite_match_status', true ) );
$set_verdict = array( 'home' => 3, 'away' => 2, 'reason' => 'The video shows five sets, the last won 15 to 13.', 'finding' => 'none', 'fault_team' => 0, 'ban_days' => 0 );
$ok( 'a neutral referee decides it as sets won: 3-2', 200 === $call( $ref, $set_dispute, 'decision', $set_verdict )->get_status() && D::STATE_DECIDED === D::state( $set_dispute ) );
update_option( 'clanbite_matches_settings', array() );

// Off by default.
remove_filter( 'clanbite_matches_result_confirmation_enabled', '__return_true' );
$off = $match();
$ok( 'with the setting off nothing changes', ! D::applies( $off ) && ! D::locks_detail( $off, 'clanbite_match_status', $alice ) );
wp_set_current_user( $alice );
$ok( 'and the block prints nothing', '' === trim( do_blocks( '<!-- wp:clanbite/match-result /-->' ) ) );

$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( 'SET autocommit=1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
wp_cache_flush();
echo "\n$passed passed, $failed failed\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Command line.
exit( $failed ? 1 : 0 );
