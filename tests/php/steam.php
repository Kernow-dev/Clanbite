<?php
/**
 * Steam extension: consent gating, key sealing, OpenID verification, linking, registration, the one-time avatar copy and the sign-in routes.
 * Steam is faked through `pre_http_request`; nothing leaves the machine.
 *
 * Run: php tests/php/steam.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Steam\Accounts;
use Kernowdev\Clanbite\Steam\Avatar_Import;
use Kernowdev\Clanbite\Steam\Crypto;
use Kernowdev\Clanbite\Steam\Flow;
use Kernowdev\Clanbite\Steam\Messages;
use Kernowdev\Clanbite\Steam\OpenID;
use Kernowdev\Clanbite\Steam\Admin_Screen;
use Kernowdev\Clanbite\Steam\Integrations;
use Kernowdev\Clanbite\Steam\Library;
use Kernowdev\Clanbite\Steam\Schema;
use Kernowdev\Clanbite\Steam\Sync;
use Kernowdev\Clanbite\Steam\Visibility;

$ok = static fn( ...$a ) => $t->ok( ...$a );

// A test that stopped half way leaves its members behind: remove them first.
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( get_users(
	array(
		'search'         => 'zzsteam_*',
		'search_columns' => array( 'user_login' ),
		'fields'         => 'ID',
	)
) as $leftover ) {
	wp_delete_user( (int) $leftover );
}
foreach ( get_posts(
	array(
		'post_type'   => 'clanbite_game',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
		's'           => '',
		'meta_key'    => 'clanbite_game_steam_appid',
	)
) as $leftover_game ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Test cleanup.
	wp_delete_post( (int) $leftover_game, true );
}
foreach ( array( 'Counter-Strike 2', 'CS2', 'Dota 2' ) as $title ) {
	$stale = get_page_by_title( $title, OBJECT, 'clanbite_game' ); // phpcs:ignore WordPress.WP.DeprecatedFunctions.get_page_by_titleFound -- Test cleanup of leftovers.
	if ( $stale ) {
		wp_delete_post( $stale->ID, true );
	}
}
foreach ( array( 'ZzNewcomer', 'ZzSteamPlayer' ) as $login ) {
	$old = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
}

// Hooks the extension registers when it runs; here the extension is not installed on this site, so register them by hand.
Messages::register();
Accounts::register();
Schema::create_tables();
add_filter( 'send_auth_cookies', '__return_false' );

delete_transient( 'clanbite_steam_rate_' . md5( 'unknown' ) );
// A stopped run may have left settings behind; this site has not installed the extension, so there is nothing of the owner's to keep.
delete_option( 'clanbite_steam_settings' );
delete_option( 'clanbite_steam_calls' );
$settings_before = null;
$calls_before    = null;
$created_users   = array();

// Consent gating.
$ok( 'nothing is allowed until the owner agrees (extension off, box unticked)', false === clanbite_steam_connected() );
add_filter( 'clanbite_steam_extension_active', '__return_true' );
$ok( 'installing the extension alone is not consent', false === clanbite_steam_connected() );
update_option(
	'clanbite_steam_settings',
	array(
		'connected' => true,
		'api_key'   => Crypto::seal( 'ABCDEF0123456789' ),
	)
);
$ok( 'installed and ticked is consent', true === clanbite_steam_connected() );
$ok( 'the key is stored sealed and read back', 'ABCDEF0123456789' === clanbite_steam_api_key() && 0 === strpos( (string) clanbite_steam_setting( 'api_key' ), 's1:' ) && false === strpos( (string) clanbite_steam_setting( 'api_key' ), 'ABCDEF' ) );
$ok( 'a new key typed in settings is sealed, a sealed one is kept, junk sealed values are dropped', 0 === strpos( Crypto::sanitize_setting( 'abc123' ), 's1:' ) && Crypto::sanitize_setting( Crypto::seal( 'KEY1' ) ) !== '' && '' === Crypto::sanitize_setting( 's1:notvalid' ) && '' === Crypto::sanitize_setting( '' ) );

// A fake Steam.
$steam           = array(
	'valid'    => true,
	'summary'  => array(
		'steamid'     => '76561198000000001',
		'personaname' => 'ZzSteamPlayer',
		'avatarfull'  => 'https://avatars.steamstatic.com/abc_full.jpg',
	),
	'avatar'   => null,
	'requests' => array(),
);
$png             = static function ( int $size = 64 ): string {
	$im = imagecreatetruecolor( $size, $size );
	ob_start();
	imagepng( $im );
	return (string) ob_get_clean();
};
$steam['avatar'] = $png();
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) use ( &$steam ) {
		$steam['requests'][] = $url;
		if ( 0 === strpos( $url, OpenID::ENDPOINT ) ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => "ns:http://specs.openid.net/auth/2.0\nis_valid:" . ( $steam['valid'] ? 'true' : 'false' ) . "\n",
			);
		}
		if ( false !== strpos( $url, 'GetPlayerSummaries' ) ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( array( 'response' => array( 'players' => $steam['summary'] ? array( $steam['summary'] ) : array() ) ) ),
			);
		}
		if ( 0 === strpos( $url, 'https://avatars.steamstatic.com/' ) ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => $steam['avatar'],
			);
		}
		return $pre;
	},
	10,
	3
);

$return_to = home_url( '/?clanbite_steam=return&state=TOKEN123' );
$params    = static fn( array $over = array() ): array => $over + array(
	'openid.ns'             => 'http://specs.openid.net/auth/2.0',
	'openid.mode'           => 'id_res',
	'openid.op_endpoint'    => OpenID::ENDPOINT,
	'openid.claimed_id'     => 'https://steamcommunity.com/openid/id/76561198000000001',
	'openid.identity'       => 'https://steamcommunity.com/openid/id/76561198000000001',
	'openid.return_to'      => $return_to,
	'openid.response_nonce' => gmdate( 'Y-m-d\TH:i:s\Z' ) . 'n' . wp_generate_password( 8, false ),
	'openid.assoc_handle'   => '1234567890',
	'openid.signed'         => 'signed,op_endpoint,claimed_id,identity,return_to,response_nonce,assoc_handle',
	'openid.sig'            => 'c2ln',
);

// OpenID.
$url = OpenID::auth_url( $return_to, home_url( '/' ) );
$ok( 'the sign-in address goes to Steam over https with our return address', 0 === strpos( $url, 'https://steamcommunity.com/openid/login?' ) && false !== strpos( $url, rawurlencode( $return_to ) ) && false !== strpos( $url, 'identifier_select' ) );
$ok(
	'a raw query keeps the dots in openid names',
	array(
		'openid.mode' => 'id_res',
		'openid.sig'  => 'a+b=',
	) === OpenID::parse_query( 'clanbite_steam=return&openid.mode=id_res&openid.sig=a%2Bb%3D&x=1' )
);
$ok( 'a good answer gives the Steam ID', '76561198000000001' === OpenID::verify( $params(), $return_to ) );
$ok( 'Steam is asked to check, with check_authentication', (bool) array_filter( $steam['requests'], static fn( $u ) => 0 === strpos( $u, OpenID::ENDPOINT ) ) );
$replayed = $params();
OpenID::verify( $replayed, $return_to );
$ok( 'the same answer cannot be used twice', is_wp_error( OpenID::verify( $replayed, $return_to ) ) );
$ok( 'an answer for another return address is refused', is_wp_error( OpenID::verify( $params(), home_url( '/?clanbite_steam=return&state=OTHER' ) ) ) );
$ok(
	'a claimed ID that is not a Steam ID on steamcommunity.com is refused',
	is_wp_error(
		OpenID::verify(
			$params(
				array(
					'openid.claimed_id' => 'https://evil.example/openid/id/76561198000000001',
					'openid.identity'   => 'https://evil.example/openid/id/76561198000000001',
				)
			),
			$return_to
		)
	) && is_wp_error(
		OpenID::verify(
			$params(
				array(
					'openid.claimed_id' => 'https://steamcommunity.com/openid/id/123',
					'openid.identity'   => 'https://steamcommunity.com/openid/id/123',
				)
			),
			$return_to
		)
	)
);
$ok( 'an identity that differs from the claimed ID is refused', is_wp_error( OpenID::verify( $params( array( 'openid.identity' => 'https://steamcommunity.com/openid/id/76561198000000002' ) ), $return_to ) ) );
$ok( 'a field Steam did not sign is refused', is_wp_error( OpenID::verify( $params( array( 'openid.signed' => 'signed,op_endpoint,claimed_id,identity,response_nonce,assoc_handle' ) ), $return_to ) ) );
$ok( 'an old answer is refused', is_wp_error( OpenID::verify( $params( array( 'openid.response_nonce' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 3600 ) . 'old' ) ), $return_to ) ) );
$ok( 'an answer from another provider is refused', is_wp_error( OpenID::verify( $params( array( 'openid.op_endpoint' => 'https://evil.example/openid/login' ) ), $return_to ) ) );
$steam['valid'] = false;
$ok( 'an answer Steam does not confirm is refused', is_wp_error( OpenID::verify( $params(), $return_to ) ) );
$steam['valid'] = true;

// Accounts.
$alice           = wp_insert_user(
	array(
		'user_login' => 'zzsteam_alice',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_alice@example.invalid',
	)
);
$bob             = wp_insert_user(
	array(
		'user_login' => 'zzsteam_bob',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_bob@example.invalid',
	)
);
$created_users[] = $alice;
$created_users[] = $bob;
$ok( 'a member can link a Steam ID', true === Accounts::link( $alice, '76561198000000010' ) && '76561198000000010' === clanbite_steam_get_steam_id( $alice ) && $alice === clanbite_steam_get_user_id( '76561198000000010' ) );
$ok( 'another member cannot take that Steam ID', is_wp_error( Accounts::link( $bob, '76561198000000010' ) ) && 0 === (int) clanbite_steam_get_user_id( '76561198000000011' ) );
$ok( 'a member cannot quietly swap to another Steam ID', is_wp_error( Accounts::link( $alice, '76561198000000012' ) ) && '76561198000000010' === clanbite_steam_get_steam_id( $alice ) );
global $wpdb;
$wpdb->insert(
	Schema::games_table(),
	array(
		'user_id'    => $alice,
		'appid'      => 730,
		'name'       => 'Zz Game',
		'updated_at' => time(),
	)
); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$linked_seen = 0;
add_action(
	'clanbite_steam_unlinked',
	static function () use ( &$linked_seen ): void {
		++$linked_seen;
	}
);
Accounts::unlink( $alice );
$ok( 'unlinking deletes the link and every game stored from Steam', '' === clanbite_steam_get_steam_id( $alice ) && 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::games_table() . ' WHERE user_id = ' . (int) $alice ) && 1 === $linked_seen ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

$ok( 'registration follows WordPress by default', ( (bool) get_option( 'users_can_register' ) ) === Accounts::registration_open() );
update_option(
	'clanbite_steam_settings',
	array(
		'connected'    => true,
		'registration' => 'always',
	)
);
$open_always = Accounts::registration_open();
update_option(
	'clanbite_steam_settings',
	array(
		'connected'    => true,
		'registration' => 'never',
	)
);
$open_never = Accounts::registration_open();
$ok( 'the owner can always allow or never allow it', true === $open_always && false === $open_never );

// Placeholder mail.
$ok( 'a placeholder address is recognised', Accounts::is_placeholder_email( 'steam-1@steam.invalid' ) && ! Accounts::is_placeholder_email( 'me@example.com' ) );
$ok( 'mail only to placeholder addresses is dropped, mixed mail goes ahead', false === Accounts::skip_placeholder_mail( null, array( 'to' => 'steam-1@steam.invalid' ) ) && null === Accounts::skip_placeholder_mail( null, array( 'to' => array( 'steam-1@steam.invalid', 'me@example.com' ) ) ) );

// One-time avatar copy.
update_option(
	'clanbite_steam_settings',
	array(
		'connected'     => true,
		'import_avatar' => true,
	)
);
$carol           = wp_insert_user(
	array(
		'user_login' => 'zzsteam_carol',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_carol@example.invalid',
	)
);
$created_users[] = $carol;
$avatar_events   = 0;
add_action(
	'clanbite_player_avatar_updated',
	static function () use ( &$avatar_events ): void {
		++$avatar_events;
	}
);
$bad_host = Avatar_Import::import( $carol, 'https://evil.example/a.png' );
$ok( 'a picture is only fetched from Steam’s avatar hosts', is_wp_error( $bad_host ) );
delete_user_meta( $carol, 'clanbite_steam_avatar_imported' );
$id = Avatar_Import::import( $carol, 'https://avatars.steamstatic.com/abc_full.jpg' );
$ok( 'the picture becomes the avatar and the usual action fires', is_int( $id ) && $id > 0 && (int) get_user_meta( $carol, 'clanbite_player_avatar_id', true ) === $id && 1 === $avatar_events );
$ok( 'it is never copied a second time', null === Avatar_Import::import( $carol, 'https://avatars.steamstatic.com/abc_full.jpg' ) && 1 === $avatar_events );
$dave            = wp_insert_user(
	array(
		'user_login' => 'zzsteam_dave',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_dave@example.invalid',
	)
);
$created_users[] = $dave;
update_user_meta( $dave, 'clanbite_player_avatar_id', 999999 );
$ok( 'and never over a picture the member already has', null === Avatar_Import::import( $dave, 'https://avatars.steamstatic.com/abc_full.jpg' ) );
$erin            = wp_insert_user(
	array(
		'user_login' => 'zzsteam_erin',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_erin@example.invalid',
	)
);
$created_users[] = $erin;
$steam['avatar'] = 'this is not a picture';
$erin_result     = Avatar_Import::import( $erin, 'https://avatars.steamstatic.com/abc_full.jpg' );
$ok( 'something that is not an image is refused and nothing is stored', is_wp_error( $erin_result ) && ! metadata_exists( 'user', $erin, 'clanbite_player_avatar_id' ) );
$steam['avatar'] = $png( 5000 );
$frank           = wp_insert_user(
	array(
		'user_login' => 'zzsteam_frank',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_frank@example.invalid',
	)
);
$created_users[] = $frank;
$ok( 'a huge picture is refused', is_wp_error( Avatar_Import::import( $frank, 'https://avatars.steamstatic.com/abc_full.jpg' ) ) );
$steam['avatar'] = $png();
update_option(
	'clanbite_steam_settings',
	array(
		'connected'     => true,
		'import_avatar' => false,
	)
);
$gina            = wp_insert_user(
	array(
		'user_login' => 'zzsteam_gina',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_gina@example.invalid',
	)
);
$created_users[] = $gina;
$ok( 'the owner can switch the copy off', null === Avatar_Import::import( $gina, 'https://avatars.steamstatic.com/abc_full.jpg' ) );

// Routes. A redirect is caught as an exception so the test can read where the visitor was sent.
final class Zz_Steam_Redirect extends Exception {}
add_action(
	'clanbite_steam_before_redirect',
	static function ( $url ): void {
		throw new Zz_Steam_Redirect( (string) $url );
	}
);
$run      = static function ( callable $fn ): string {
	try {
		$fn();
	} catch ( Zz_Steam_Redirect $e ) {
		return $e->getMessage();
	}
	return '';
};
$token_of = static function ( string $steam_url ): string {
	parse_str( (string) wp_parse_url( $steam_url, PHP_URL_QUERY ), $q );
	parse_str( (string) wp_parse_url( (string) ( $q['openid_return_to'] ?? $q['openid.return_to'] ?? '' ), PHP_URL_QUERY ), $r );
	return (string) ( $r['state'] ?? '' );
};
$begin    = static function ( array $get = array() ) use ( $run, $token_of ): array {
	$_GET = array( 'clanbite_steam' => 'start' ) + $get;
	$to   = $run( array( Flow::class, 'start' ) );
	return array( $to, $token_of( $to ) );
};
$answer   = static function ( string $token, array $over = array(), ?string $cookie = null ) use ( $run, $params ): string {
	$rt                              = add_query_arg(
		array(
			'clanbite_steam' => 'return',
			'state'          => $token,
		),
		home_url( '/' )
	);
	$all                             = $params( array( 'openid.return_to' => $rt ) + $over );
	$_GET                            = array(
		'clanbite_steam' => 'return',
		'state'          => $token,
	);
	$_COOKIE['clanbite_steam_state'] = $cookie ?? $token;
	$_SERVER['QUERY_STRING']         = http_build_query(
		array(
			'clanbite_steam' => 'return',
			'state'          => $token,
		) + $all,
		'',
		'&',
		PHP_QUERY_RFC3986
	);
	return $run( array( Flow::class, 'finish' ) );
};

$key = Crypto::seal( 'ABCDEF0123456789' );
update_option(
	'clanbite_steam_settings',
	array(
		'connected'     => true,
		'api_key'       => $key,
		'registration'  => 'always',
		'login_enabled' => true,
		'import_avatar' => true,
	)
);
wp_set_current_user( 0 );
list( $to, $token ) = $begin();
$ok( 'starting sends the visitor to Steam', 0 === strpos( $to, 'https://steamcommunity.com/openid/login?' ) && strlen( $token ) === 32 );

// A brand new visitor registers.
$steam['summary'] = array(
	'steamid'     => '76561198000000020',
	'personaname' => 'ZzNewcomer',
	'avatarfull'  => 'https://avatars.steamstatic.com/new_full.jpg',
);
$claim            = array(
	'openid.claimed_id' => 'https://steamcommunity.com/openid/id/76561198000000020',
	'openid.identity'   => 'https://steamcommunity.com/openid/id/76561198000000020',
);
$dest             = $answer( $token, $claim );
$new_id           = clanbite_steam_get_user_id( '76561198000000020' );
$created_users[]  = $new_id;
$new_user         = $new_id ? get_userdata( $new_id ) : null;
$ok( 'a new visitor gets an account named after their Steam profile, signed in', $new_id > 0 && $new_user && 'ZzNewcomer' === $new_user->user_login && get_current_user_id() === $new_id, wp_json_encode( array( $dest, $new_id, $new_user ? $new_user->user_login : null, get_current_user_id() ) ) );
$ok( 'with a placeholder email, flagged, and sent to add a real one', $new_user && Accounts::is_placeholder_email( $new_user->user_email ) && Accounts::needs_email( $new_id ) && false !== strpos( $dest, 'settings' ) );
$ok( 'and their Steam picture became their avatar, once', (int) get_user_meta( $new_id, 'clanbite_player_avatar_id', true ) > 0 && '1' === (string) get_user_meta( $new_id, 'clanbite_steam_avatar_imported', true ) );
wp_update_user(
	array(
		'ID'         => $new_id,
		'user_email' => 'zznewcomer@example.com',
	)
);
$ok( 'giving a real email clears the reminder', ! Accounts::needs_email( $new_id ) );

// The same person comes back: signed in, not registered again, no second picture.
wp_set_current_user( 0 );
$avatar_before   = (int) get_user_meta( $new_id, 'clanbite_player_avatar_id', true );
list( , $token ) = $begin();
$answer( $token, $claim );
$ok(
	'the next visit signs the same member in and copies nothing',
	get_current_user_id() === $new_id && (int) get_user_meta( $new_id, 'clanbite_player_avatar_id', true ) === $avatar_before && 1 === count(
		get_users(
			array(
				'meta_key'   => 'clanbite_steam_id',
				'meta_value' => '76561198000000020',
			)
		)
	)
); // phpcs:ignore WordPress.DB.SlowDBQuery

// Closed registration.
wp_set_current_user( 0 );
update_option(
	'clanbite_steam_settings',
	array(
		'connected'    => true,
		'registration' => 'never',
	)
);
list( , $token ) = $begin();
$dest            = $answer(
	$token,
	array(
		'openid.claimed_id' => 'https://steamcommunity.com/openid/id/76561198000000030',
		'openid.identity'   => 'https://steamcommunity.com/openid/id/76561198000000030',
	)
);
$ok( 'with registration closed, a stranger gets a clear error and no account', false !== strpos( $dest, 'clanbite_steam_error=registration_closed' ) && 0 === clanbite_steam_get_user_id( '76561198000000030' ) && 0 === get_current_user_id() );
update_option(
	'clanbite_steam_settings',
	array(
		'connected'    => true,
		'api_key'      => $key,
		'registration' => 'always',
	)
);

// Forged or stale returns.
list( , $token ) = $begin();
$ok( 'a return without the browser’s cookie is refused', false !== strpos( $answer( $token, $claim, 'WRONGCOOKIE' ), 'clanbite_steam_error=expired' ) );
list( , $token ) = $begin();
$answer( $token, $claim );
wp_set_current_user( 0 );
$ok( 'a return can be used once', false !== strpos( $answer( $token, $claim ), 'clanbite_steam_error=expired' ) );
wp_set_current_user( 0 );
list( , $token ) = $begin();
$steam['valid']  = false;
$ok( 'an answer Steam does not confirm signs nobody in', false !== strpos( $answer( $token, $claim ), 'clanbite_steam_error=failed' ) && 0 === get_current_user_id() );
$steam['valid'] = true;

// Switched off.
update_option(
	'clanbite_steam_settings',
	array(
		'connected'     => true,
		'login_enabled' => false,
	)
);
$_GET = array( 'clanbite_steam' => 'start' );
$ok( 'with sign-in switched off nothing starts', false !== strpos( $run( array( Flow::class, 'start' ) ), 'clanbite_steam_error=disabled' ) );
update_option( 'clanbite_steam_settings', array( 'connected' => false ) );
$ok( 'and without the owner’s consent nothing starts', false !== strpos( $run( array( Flow::class, 'start' ) ), 'clanbite_steam_error=disabled' ) );
update_option(
	'clanbite_steam_settings',
	array(
		'connected'    => true,
		'api_key'      => $key,
		'registration' => 'always',
	)
);

// Linking while signed in.
delete_transient( 'clanbite_steam_rate_' . md5( 'unknown' ) );
wp_set_current_user( $bob );
$_GET    = array(
	'clanbite_steam' => 'start',
	'intent'         => 'link',
	'_wpnonce'       => wp_create_nonce( 'clanbite_steam_start' ),
);
$to      = $run( array( Flow::class, 'start' ) );
$token   = $token_of( $to );
$claim_b = array(
	'openid.claimed_id' => 'https://steamcommunity.com/openid/id/76561198000000040',
	'openid.identity'   => 'https://steamcommunity.com/openid/id/76561198000000040',
);
$dest    = $answer( $token, $claim_b );
$ok( 'a signed-in member can link Steam, and no email or name is involved', '76561198000000040' === clanbite_steam_get_steam_id( $bob ) && false !== strpos( $dest, 'clanbite_steam_notice=linked' ) && get_current_user_id() === $bob );
$_GET = array(
	'clanbite_steam' => 'start',
	'intent'         => 'link',
	'_wpnonce'       => 'bad',
);
$ok( 'linking needs the member’s own nonce', false !== strpos( $run( array( Flow::class, 'start' ) ), 'clanbite_steam_error=expired' ) );
wp_set_current_user( $dave );
$_GET  = array(
	'clanbite_steam' => 'start',
	'intent'         => 'link',
	'_wpnonce'       => wp_create_nonce( 'clanbite_steam_start' ),
);
$token = $token_of( $run( array( Flow::class, 'start' ) ) );
$dest  = $answer( $token, $claim_b );
$ok( 'a Steam account another member already linked cannot be linked again', '' === clanbite_steam_get_steam_id( $dave ) && false !== strpos( $dest, 'error-already_linked' ) );

// Unlink.
wp_set_current_user( $bob );
$_GET = array(
	'clanbite_steam' => 'unlink',
	'_wpnonce'       => wp_create_nonce( 'clanbite_steam_unlink' ),
);
$dest = $run( array( Flow::class, 'maybe_handle' ) );
$ok( 'a member can unlink with their own nonce', '' === clanbite_steam_get_steam_id( $bob ) && false !== strpos( $dest, 'clanbite_steam_notice=unlinked' ) );
Accounts::link( $bob, '76561198000000040' );
$_GET = array(
	'clanbite_steam' => 'unlink',
	'_wpnonce'       => 'bad',
);
$run( array( Flow::class, 'maybe_handle' ) );
$ok( 'and not without it', '76561198000000040' === clanbite_steam_get_steam_id( $bob ) );

// Messages and privacy tools.
$ok( 'every error shown can be reworded by the site owner', '' !== Messages::get( 'steam.error.failed' ) && isset( Messages::definitions()['steam.error.registration_closed'] ) );
$_GET = array( 'clanbite_steam_error' => 'failed' );
$ok( 'the sign-in page shows the error', false !== strpos( Flow::login_message( '' ), Messages::get( 'steam.error.failed' ) ) );
$_GET = array( 'clanbite_steam_error' => '<script>' );
$ok( 'and an unknown code shows nothing', '' === Flow::login_message( '' ) );
$export = \Kernowdev\Clanbite\Steam\Privacy::export( 'zzsteam_bob@example.invalid' );
$ok( 'the personal data export includes the Steam ID', 1 === count( $export['data'] ) );
$erase = \Kernowdev\Clanbite\Steam\Privacy::erase( 'zzsteam_bob@example.invalid' );
$ok( 'the eraser unlinks and reports it', true === $erase['items_removed'] && '' === clanbite_steam_get_steam_id( $bob ) );


// ---------------------------------------------------------------------------------------------------------------------------------
// The sync, game matching, visibility and the games block.
// ---------------------------------------------------------------------------------------------------------------------------------
$key = Crypto::seal( 'ABCDEF0123456789' );
update_option(
	'clanbite_steam_settings',
	array(
		'connected'       => true,
		'api_key'         => $key,
		'image_fallback'  => 'placeholder',
		'default_privacy' => 'only_me',
		'games_cap'       => 2,
	)
);
delete_option( 'clanbite_steam_calls' );
Visibility::register();
Library::register();
\Kernowdev\Clanbite\Steam\Sync::register();

$owner           = wp_insert_user(
	array(
		'user_login' => 'zzsteam_owner',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_owner@example.invalid',
	)
);
$viewer          = wp_insert_user(
	array(
		'user_login' => 'zzsteam_viewer',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_viewer@example.invalid',
	)
);
$created_users[] = $owner;
$created_users[] = $viewer;
Accounts::link( $owner, '76561198000000099' );

$fake = array(
	'visibility' => 3,
	'games'      => array(
		array(
			'appid'             => 730,
			'name'              => 'Counter-Strike® 2',
			'playtime_forever'  => 6000,
			'playtime_2weeks'   => 300,
			'rtime_last_played' => 1700000000,
		),
		array(
			'appid'             => 570,
			'name'              => 'Dota 2',
			'playtime_forever'  => 1200,
			'playtime_2weeks'   => 0,
			'rtime_last_played' => 1690000000,
		),
		array(
			'appid'             => 440,
			'name'              => 'Team Fortress 2',
			'playtime_forever'  => 60,
			'playtime_2weeks'   => 0,
			'rtime_last_played' => 1600000000,
		),
	),
	'ach'        => array(
		730 => array(
			array(
				'apiname'    => 'WIN_ROUND',
				'achieved'   => 1,
				'unlocktime' => 1700000100,
			),
		),
		570 => array(),
	),
	'playing'    => array(
		'gameid'        => '730',
		'gameextrainfo' => 'Counter-Strike 2',
	),
	'bans'       => array(
		'VACBanned'        => false,
		'NumberOfGameBans' => 0,
		'CommunityBanned'  => false,
		'DaysSinceLastBan' => 0,
	),
	'status'     => 200,
	'friends'    => array(),
	'schema'     => array(),
	'ustats'     => array(),
	'calls'      => array(),
);
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) use ( &$fake ) {
		if ( false === strpos( $url, 'api.steampowered.com' ) ) {
			return $pre;
		}
		$fake['calls'][] = $url;
		$json            = static fn( $d ) => array(
			'response' => array( 'code' => $fake['status'] ),
			'body'     => wp_json_encode( $d ),
		);
		if ( false !== strpos( $url, 'GetPlayerSummaries' ) ) {
			return $json(
				array(
					'response' => array(
						'players' => array(
							array(
								'steamid'                  => '76561198000000099',
								'personaname'              => 'ZzOwner',
								'profileurl'               => 'https://steamcommunity.com/id/zz/',
								'communityvisibilitystate' => $fake['visibility'],
								'personastate'             => 1,
							) + $fake['playing'],
						),
					),
				)
			);
		}
		if ( false !== strpos( $url, 'GetOwnedGames' ) ) {
			return $json(
				array(
					'response' => 3 === $fake['visibility'] ? array(
						'game_count' => count( $fake['games'] ),
						'games'      => $fake['games'],
					) : array(),
				)
			);
		}
		if ( false !== strpos( $url, 'GetSteamLevel' ) ) {
			return $json( array( 'response' => array( 'player_level' => 42 ) ) );
		}
		if ( false !== strpos( $url, 'GetPlayerBans' ) ) {
			return $json( array( 'players' => array( $fake['bans'] ) ) );
		}
		if ( false !== strpos( $url, 'GetFriendList' ) ) {
			return $fake['friends'] ? $json(
				array(
					'friendslist' => array(
						'friends' => array_map(
							static fn( $id ) => array(
								'steamid'      => $id,
								'relationship' => 'friend',
							),
							$fake['friends']
						),
					),
				)
			) : array(
				'response' => array( 'code' => 401 ),
				'body'     => '',
			);
		}
		if ( false !== strpos( $url, 'GetSchemaForGame' ) ) {
			preg_match( '/appid=(\d+)/', $url, $m );
			return $json( array( 'game' => array( 'availableGameStats' => $fake['schema'][ (int) ( $m[1] ?? 0 ) ] ?? array() ) ) );
		}
		if ( false !== strpos( $url, 'GetUserStatsForGame' ) ) {
			preg_match( '/appid=(\d+)/', $url, $m );
			return $json( array( 'playerstats' => array( 'stats' => $fake['ustats'][ (int) ( $m[1] ?? 0 ) ] ?? array() ) ) );
		}
		if ( false !== strpos( $url, 'GetPlayerAchievements' ) ) {
			preg_match( '/appid=(\d+)/', $url, $m );
			$rows = $fake['ach'][ (int) ( $m[1] ?? 0 ) ] ?? array();
			return $json(
				array(
					'playerstats' => array(
						'success'      => true,
						'achievements' => $rows,
					),
				)
			);
		}
		return $pre;
	},
	10,
	3
);

Sync::sync_user( $owner, true );
$count   = static fn( string $table, int $uid ): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $table . ' WHERE user_id = %d', $uid ) ); // phpcs:ignore WordPress.DB
$profile = (array) get_user_meta( $owner, 'clanbite_steam_profile', true );
$ok( 'a sync stores the profile, level, games and the achievements of the top games', 'ZzOwner' === ( $profile['persona'] ?? '' ) && 42 === ( $profile['level'] ?? 0 ) && 'ok' === ( $profile['games_state'] ?? '' ) && 3 === $count( Schema::games_table(), $owner ) && 1 === $count( Schema::achievements_table(), $owner ) );
$ok( 'only as many games as the setting allows had their achievements asked for', 2 === count( array_filter( $fake['calls'], static fn( $u ) => false !== strpos( $u, 'GetPlayerAchievements' ) ) ) );
$ok( 'every call is counted against the daily budget', Kernowdev\Clanbite\Steam\Api::calls_today() === count( $fake['calls'] ) );
$ach_events = 0;
add_action(
	'clanbite_steam_achievement_unlocked',
	static function () use ( &$ach_events ): void {
		++$ach_events;
	}
);
$fake['ach'][730][] = array(
	'apiname'    => 'MVP',
	'achieved'   => 1,
	'unlocktime' => 1700000200,
);
Sync::sync_user( $owner, true );
$ok( 'a second sync adds only the new achievement and announces it once', 2 === $count( Schema::achievements_table(), $owner ) && 1 === $ach_events );
$fake['games'] = array_slice( $fake['games'], 0, 2 );
Sync::sync_user( $owner, true );
$ok( 'a game the member no longer has is removed', 2 === $count( Schema::games_table(), $owner ) );
$fake['visibility'] = 1;
Sync::sync_user( $owner, true );
$profile = (array) get_user_meta( $owner, 'clanbite_steam_profile', true );
$ok( 'a private Steam profile is recorded as private', 'private' === ( $profile['visibility'] ?? '' ) && 'private' === ( $profile['games_state'] ?? '' ) );
$fake['visibility'] = 3;
$fake['bans']       = array(
	'VACBanned'        => true,
	'NumberOfGameBans' => 1,
	'CommunityBanned'  => false,
	'DaysSinceLastBan' => 5,
);
$bans_seen          = 0;
add_action(
	'clanbite_steam_ban_detected',
	static function () use ( &$bans_seen ): void {
		++$bans_seen;
	}
);
Sync::sync_user( $owner, true );
Sync::sync_user( $owner, true );
$ok( 'a ban is noticed once for staff and is not shown on the public profile data', 1 === $bans_seen && true === get_user_meta( $owner, 'clanbite_steam_profile', true )['vac_banned'] );

$fake['calls'] = array();
update_option(
	'clanbite_steam_calls',
	array(
		'day' => gmdate( 'Y-m-d' ),
		'n'   => 80000,
	)
);
Sync::sync_user( $owner, true );
$ok( 'at the daily limit nothing is asked of Steam', array() === $fake['calls'] );
delete_option( 'clanbite_steam_calls' );
update_option(
	'clanbite_steam_settings',
	array(
		'connected' => false,
		'api_key'   => $key,
	)
);
Sync::sync_user( $owner, true );
$ok( 'and without the owner’s consent nothing is asked either', array() === $fake['calls'] );
update_option(
	'clanbite_steam_settings',
	array(
		'connected'       => true,
		'api_key'         => $key,
		'image_fallback'  => 'placeholder',
		'default_privacy' => 'only_me',
	)
);
$fake['visibility'] = 3;
$fake['bans']       = array(
	'VACBanned'        => false,
	'NumberOfGameBans' => 0,
	'CommunityBanned'  => false,
	'DaysSinceLastBan' => 0,
);
$fake['games']      = array(
	array(
		'appid'             => 730,
		'name'              => 'Counter-Strike® 2',
		'playtime_forever'  => 6000,
		'playtime_2weeks'   => 300,
		'rtime_last_played' => 1700000000,
	),
	array(
		'appid'             => 570,
		'name'              => 'Dota 2',
		'playtime_forever'  => 1200,
		'playtime_2weeks'   => 0,
		'rtime_last_played' => 1690000000,
	),
);
Sync::sync_user( $owner, true );
update_user_meta( $owner, 'clanbite_steam_presence_at', time() );

// Visibility: nothing is public until the member says so.
$ok( 'by default nobody but the member sees their games', array() === Library::games( $owner, $viewer, 'recent', 10 ) && array() === Library::games( $owner, 0, 'recent', 10 ) && 2 === count( Library::games( $owner, $owner, 'recent', 10 ) ) );
update_user_meta(
	$owner,
	'clanbite_steam_privacy',
	array(
		'games'    => 'members',
		'playtime' => 'only_me',
		'status'   => 'everyone',
	)
);
$members_view = Library::games( $owner, $viewer, 'recent', 10 );
$ok( 'a member can show games to signed-in members only', 2 === count( $members_view ) && array() === Library::games( $owner, 0, 'recent', 10 ) );
$ok( 'and keep hours to themselves', null === $members_view[0]['hours'] && is_float( Library::games( $owner, $owner, 'recent', 10 )[0]['hours'] ) );
$ok( 'the game being played right now follows its own choice', null !== Library::playing_now( $owner, 0 ) && 'Counter-Strike 2' === Library::playing_now( $owner, 0 )['name'] );
update_user_meta(
	$owner,
	'clanbite_steam_privacy',
	array(
		'games'  => 'everyone',
		'status' => 'only_me',
	)
);
$ok( 'and hide that from everyone else', null === Library::playing_now( $owner, $viewer ) && null !== Library::playing_now( $owner, $owner ) );

// Matching to game pages and the picture rule.
update_user_meta(
	$owner,
	'clanbite_steam_privacy',
	array(
		'games'    => 'everyone',
		'playtime' => 'everyone',
		'status'   => 'everyone',
	)
);
$page_id = wp_insert_post(
	array(
		'post_type'   => 'clanbite_game',
		'post_status' => 'publish',
		'post_title'  => 'Counter-Strike 2',
	)
);
update_post_meta( $page_id, 'clanbite_game_public', true );
$upload = wp_upload_bits( 'zz-steam-cs2.png', null, $png( 32 ) );
$att    = wp_insert_attachment(
	array(
		'post_title'     => 'zz cs2 image',
		'post_mime_type' => 'image/png',
		'post_status'    => 'inherit',
	),
	$upload['file']
);
require_once ABSPATH . 'wp-admin/includes/image.php';
wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $upload['file'] ) );
set_post_thumbnail( $page_id, $att );
$all = Library::games( $owner, 0, 'recent', 10 );
$cs2 = array_values( array_filter( $all, static fn( $g ) => 730 === $g['appid'] ) )[0];
$ok( 'a game matches the page with the same title even with a trademark sign', true === $cs2['matched'] && get_permalink( $page_id ) === $cs2['url'] );
update_post_meta( $page_id, 'clanbite_game_steam_appid', '730' );
wp_update_post(
	array(
		'ID'         => $page_id,
		'post_title' => 'CS2',
	)
);
$cs2 = array_values( array_filter( Library::games( $owner, 0, 'recent', 10 ), static fn( $g ) => 730 === $g['appid'] ) )[0];
$ok( 'and by the Steam app number, whatever the title, using the page’s name', true === $cs2['matched'] && 'CS2' === $cs2['name'] );
$dota = array_values( array_filter( Library::games( $owner, 0, 'recent', 10 ), static fn( $g ) => 570 === $g['appid'] ) )[0];
$ok( 'a game with no page and the default setting has no Steam picture', false === $dota['matched'] && '' === $dota['image'] && '' === $dota['url'] && false === $dota['steam_image'] );
update_option(
	'clanbite_steam_settings',
	array(
		'connected'      => true,
		'api_key'        => $key,
		'image_fallback' => 'steam',
	)
);
$dota = array_values( array_filter( Library::games( $owner, 0, 'recent', 10 ), static fn( $g ) => 570 === $g['appid'] ) )[0];
$ok( 'the owner can choose Steam’s picture for games with no page', 'https://cdn.cloudflare.steamstatic.com/steam/apps/570/header.jpg' === $dota['image'] && true === $dota['steam_image'] );
$cs2 = array_values( array_filter( Library::games( $owner, 0, 'recent', 10 ), static fn( $g ) => 730 === $g['appid'] ) )[0];
$ok( 'but a game page’s own picture always wins', false === $cs2['steam_image'] && false === strpos( $cs2['image'], 'steamstatic' ) );
update_option(
	'clanbite_steam_settings',
	array(
		'connected'      => true,
		'api_key'        => $key,
		'image_fallback' => 'none',
	)
);
$dota = array_values( array_filter( Library::games( $owner, 0, 'recent', 10 ), static fn( $g ) => 570 === $g['appid'] ) )[0];
$ok( 'or no picture at all', '' === $dota['image'] );
$draft = wp_insert_post(
	array(
		'post_type'   => 'clanbite_game',
		'post_status' => 'draft',
		'post_title'  => 'Dota 2',
	)
);
update_post_meta( $draft, 'clanbite_game_steam_appid', '570' );
$dota = array_values( array_filter( Library::games( $owner, 0, 'recent', 10 ), static fn( $g ) => 570 === $g['appid'] ) )[0];
$ok( 'a game page that is not published is never used', false === $dota['matched'] );

// The block (registered by the extension when it runs; here by hand).
if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'clanbite/steam-games' ) ) {
	register_block_type_from_metadata( dirname( __DIR__, 2 ) . '/build/steam/steam-games' );
}
$render = static function ( int $as, array $atts = array() ) use ( $owner ): string {
	wp_set_current_user( $as );
	$block = new WP_Block(
		array(
			'blockName' => 'clanbite/steam-games',
			'attrs'     => $atts,
		),
		array( 'clanbite/playerId' => $owner )
	);
	return (string) $block->render();
};
update_option(
	'clanbite_steam_settings',
	array(
		'connected'       => true,
		'api_key'         => $key,
		'image_fallback'  => 'placeholder',
		'default_privacy' => 'only_me',
	)
);
update_user_meta(
	$owner,
	'clanbite_steam_privacy',
	array(
		'games'    => 'everyone',
		'playtime' => 'everyone',
		'status'   => 'everyone',
	)
);
$html = $render( 0 );
$ok( 'the block shows the games, their hours, and links a matched game to its page', false !== strpos( $html, 'CS2' ) && false !== strpos( $html, 'Dota 2' ) && false !== strpos( $html, '100 hours' ) && false !== strpos( $html, esc_url( get_permalink( $page_id ) ) ) );
$ok( 'and says what they are playing now', false !== strpos( $html, 'Playing CS2 now' ) );
$ok(
	'hours and the playing line can be switched off',
	false === strpos(
		$render(
			0,
			array(
				'showHours'   => false,
				'showPlaying' => false,
			)
		),
		'hours'
	) && false === strpos(
		$render(
			0,
			array( 'showPlaying' => false )
		),
		'Playing'
	)
);
$ok( 'a Steam picture is only loaded when the owner chose it', false === strpos( $html, 'steamstatic' ) );
update_user_meta( $owner, 'clanbite_steam_privacy', array( 'games' => 'only_me' ) );
$ok( 'the block shows a stranger nothing when the member keeps games private', '' === trim( $render( $viewer ) ) && '' !== trim( $render( $owner ) ) );
update_option( 'clanbite_steam_settings', array( 'connected' => false ) );
$ok( 'and nothing at all when the owner has not agreed to connect', '' === trim( $render( $owner ) ) );
update_option(
	'clanbite_steam_settings',
	array(
		'connected' => true,
		'api_key'   => $key,
	)
);
Accounts::unlink( $owner );
$ok( 'unlinking removes the games and the block shows nothing', 0 === $count( Schema::games_table(), $owner ) && 0 === $count( Schema::achievements_table(), $owner ) && '' === trim( $render( $owner ) ) );


// Refresh now: once per ten minutes, with the member's own nonce.
update_option(
	'clanbite_steam_settings',
	array(
		'connected' => true,
		'api_key'   => $key,
	)
);
$refresher       = wp_insert_user(
	array(
		'user_login' => 'zzsteam_refresh',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_refresh@example.invalid',
	)
);
$created_users[] = $refresher;
Accounts::link( $refresher, '76561198000000098' );
wp_set_current_user( $refresher );
$_GET = array(
	'clanbite_steam' => 'sync',
	'_wpnonce'       => wp_create_nonce( 'clanbite_steam_sync' ),
);
$dest = $run( array( Flow::class, 'maybe_handle' ) );
$ok( 'a member can ask for a refresh', false !== strpos( $dest, 'clanbite_steam_notice=sync-queued' ) && (bool) wp_next_scheduled( Sync::USER_HOOK, array( $refresher, true ) ) );
$dest = $run( array( Flow::class, 'maybe_handle' ) );
$ok( 'but not again straight away', false !== strpos( $dest, 'clanbite_steam_notice=sync-wait' ) );
$_GET = array(
	'clanbite_steam' => 'sync',
	'_wpnonce'       => 'bad',
);
$ok( 'and not without their own nonce', false !== strpos( $run( array( Flow::class, 'maybe_handle' ) ), 'clanbite_steam_error=expired' ) );
wp_clear_scheduled_hook( Sync::USER_HOOK, array( $refresher, true ) );
$_GET = array();

// ---------------------------------------------------------------------------------------------------------------------------------
// Achievements, profile block, friends, stats, lists, tab, social link, Awards/Points hooks and the admin tools.
// ---------------------------------------------------------------------------------------------------------------------------------
foreach ( array( 'steam-achievements', 'steam-profile' ) as $name ) {
	if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'clanbite/' . $name ) ) {
		register_block_type_from_metadata( dirname( __DIR__, 2 ) . '/build/steam/' . $name );
	}
}
Integrations::register();
Admin_Screen::register();
update_option(
	'clanbite_steam_settings',
	array(
		'connected'       => true,
		'api_key'         => $key,
		'games_cap'       => 5,
		'stats_cap'       => 2,
		'default_privacy' => 'only_me',
	)
);
delete_option( 'clanbite_steam_calls' );

$fan   = wp_insert_user(
	array(
		'user_login' => 'zzsteam_fan',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_fan@example.invalid',
	)
);
$pal   = wp_insert_user(
	array(
		'user_login' => 'zzsteam_pal',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_pal@example.invalid',
	)
);
$other = wp_insert_user(
	array(
		'user_login' => 'zzsteam_other',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'zzsteam_other@example.invalid',
	)
);
array_push( $created_users, $fan, $pal, $other );
Accounts::link( $fan, '76561198000000099' );
Accounts::link( $pal, '76561198000000077' );

$fake['calls']      = array();
$fake['friends']    = array( '76561198000000077', '76561198000000055' );
$fake['schema']     = array(
	730 => array(
		'achievements' => array(
			array(
				'name'        => 'WIN_ROUND',
				'displayName' => 'Round winner',
			),
			array(
				'name'        => 'MVP',
				'displayName' => 'Most valuable',
			),
			array(
				'name'        => 'ACE',
				'displayName' => 'Ace',
			),
		),
		'stats'        => array(
			array(
				'name'        => 'total_kills',
				'displayName' => 'Total kills',
			),
			array(
				'name'        => 'total_wins',
				'displayName' => 'Total wins',
			),
			array(
				'name'        => 'secret_x',
				'displayName' => '',
			),
		),
	),
);
$fake['ustats']     = array(
	730 => array(
		array(
			'name'  => 'total_kills',
			'value' => 5400,
		),
		array(
			'name'  => 'total_wins',
			'value' => 320,
		),
		array(
			'name'  => 'secret_x',
			'value' => 9,
		),
	),
);
$fake['games']      = array(
	array(
		'appid'             => 730,
		'name'              => 'Counter-Strike® 2',
		'playtime_forever'  => 6000,
		'playtime_2weeks'   => 300,
		'rtime_last_played' => 1700000000,
	),
	array(
		'appid'             => 570,
		'name'              => 'Dota 2',
		'playtime_forever'  => 1200,
		'playtime_2weeks'   => 0,
		'rtime_last_played' => 1690000000,
	),
);
$fake['ach']        = array(
	730 => array(
		array(
			'apiname'    => 'WIN_ROUND',
			'achieved'   => 1,
			'unlocktime' => 1700000100,
		),
		array(
			'apiname'    => 'MVP',
			'achieved'   => 1,
			'unlocktime' => 1700000200,
		),
	),
	570 => array(),
);
$fake['visibility'] = 3;
delete_transient( 'clanbite_steam_schema_730' );
delete_transient( 'clanbite_steam_schema_570' );
Sync::sync_user( $fan, true );
$friends_stored = get_user_meta( $fan, 'clanbite_steam_friend_users', true );
$ok( 'the sync keeps only the Steam friends who are members here, never the friend list', array( $pal ) === $friends_stored );
$ok( 'game names, the total and the member’s own numbers are fetched for the top games', 3 === Kernowdev\Clanbite\Steam\Api::schema( 730 )['total'] && 'Round winner' === Kernowdev\Clanbite\Steam\Api::schema( 730 )['names']['WIN_ROUND'] );
$stats_json = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT stats FROM ' . Schema::games_table() . ' WHERE user_id = %d AND appid = 730', $fan ) ); // phpcs:ignore WordPress.DB
$decoded    = json_decode( $stats_json, true );
$ok( 'stats are stored under the game’s own names, biggest first, and a stat with no name is left out', is_array( $decoded ) && 2 === count( $decoded ) && 'Total kills' === $decoded[0]['name'] );
$ok( 'only as many games as the setting allow had their stats asked for', 2 >= count( array_filter( $fake['calls'], static fn( $u ) => false !== strpos( $u, 'GetUserStatsForGame' ) ) ) );

// Achievements and the profile blocks.
update_user_meta(
	$fan,
	'clanbite_steam_privacy',
	array(
		'games'        => 'everyone',
		'achievements' => 'everyone',
		'profile'      => 'everyone',
		'status'       => 'everyone',
		'friends'      => 'members',
		'playtime'     => 'everyone',
	)
);
$render2 = static function ( string $name, int $as, array $atts = array() ) use ( $fan ): string {
	wp_set_current_user( $as );
	return (string) ( new WP_Block(
		array(
			'blockName' => 'clanbite/' . $name,
			'attrs'     => $atts,
		),
		array( 'clanbite/playerId' => $fan )
	) )->render();
};
$ach     = $render2( 'steam-achievements', 0, array( 'showStats' => true ) );
$ok( 'the achievements block shows progress, the latest unlocks by name and the member’s own numbers', false !== strpos( $ach, '2 of 3' ) && false !== strpos( $ach, 'Most valuable' ) && false !== strpos( $ach, 'Total kills' ) && false !== strpos( $ach, '<progress' ) );
$ok( 'the stats stay out unless asked for', false === strpos( $render2( 'steam-achievements', 0 ), 'Total kills' ) );
$prof = $render2( 'steam-profile', 0 );
$ok( 'the profile block shows the Steam name as a link, the level and what they are playing', false !== strpos( $prof, 'ZzOwner' ) && false !== strpos( $prof, 'https://steamcommunity.com/id/zz/' ) && false !== strpos( $prof, 'Steam level 42' ) && false !== strpos( $prof, 'Playing' ) );
update_user_meta(
	$fan,
	'clanbite_steam_privacy',
	array(
		'games'        => 'everyone',
		'achievements' => 'only_me',
		'profile'      => 'only_me',
		'status'       => 'only_me',
	)
);
$ok( 'a member can hide achievements, their profile and their status separately', '' === trim( $render2( 'steam-achievements', $other ) ) && '' === trim( $render2( 'steam-profile', $other ) ) && '' !== trim( $render2( 'steam-achievements', $fan ) ) );
update_user_meta(
	$fan,
	'clanbite_steam_privacy',
	array(
		'games'        => 'everyone',
		'achievements' => 'everyone',
		'profile'      => 'everyone',
		'status'       => 'everyone',
		'friends'      => 'members',
		'playtime'     => 'everyone',
	)
);

// Friends and players of a game.
$ok( 'friends here follow their own audience (members only here)', array( $pal ) === Library::friends_here( $fan, $other ) && array() === Library::friends_here( $fan, 0 ) );
$ok( 'the people who play a game are the members who show their games, most hours first', array( $fan ) === Library::players_of( 730, $other ) );
update_user_meta( $fan, 'clanbite_steam_privacy', array( 'games' => 'only_me' ) );
$ok( 'and a member who hides their games is not listed', array() === Library::players_of( 730, $other ) && array( $fan ) === Library::players_of( 730, $fan ) );
update_user_meta(
	$fan,
	'clanbite_steam_privacy',
	array(
		'games'        => 'everyone',
		'achievements' => 'everyone',
		'profile'      => 'everyone',
		'playtime'     => 'everyone',
	)
);

// Numbers and lists.
clanbite_get_stats();
do_action( 'clanbite_register_stats' );
$stat = static fn( string $slug, int $viewer ) => clanbite_get_stat_value( $slug, $fan, $viewer );
$ok( 'the stats show the member’s games, hours, level and achievements', 2 === $stat( 'steam_games', $other ) && 120 === $stat( 'steam_hours', $other ) && 42 === $stat( 'steam_level', $other ) && 2 === $stat( 'steam_achievements', $other ), wp_json_encode( array( $stat( 'steam_games', $other ), $stat( 'steam_hours', $other ), $stat( 'steam_level', $other ), $stat( 'steam_achievements', $other ) ) ) );
$ok(
	'and give nothing to someone who may not see them',
	null === ( function () use ( $fan, $wpdb ) {
		update_user_meta( $fan, 'clanbite_steam_privacy', array( 'games' => 'only_me' ) );
		$r = clanbite_get_stat_value( 'steam_games', $fan, 0 );
		update_user_meta(
			$fan,
			'clanbite_steam_privacy',
			array(
				'games'        => 'everyone',
				'achievements' => 'everyone',
				'profile'      => 'everyone',
				'playtime'     => 'everyone',
			)
		);
		return $r;
	} )()
);
do_action( 'clanbite_register_list_sources' );
$sources = clanbite_get_list_sources();
$ok( 'the lists of Steam friends here and of players of a game are registered', isset( $sources['steam-friends-here'], $sources['steam-game-players'] ) );

// The tab and the social link.
do_action( 'init' );
$tabs = function_exists( 'clanbite_get_player_subpages' ) ? clanbite_get_player_subpages() : array();
$ok( 'the profile gets a Steam tab that members can choose who sees', isset( $tabs['steam'] ) && ! empty( $tabs['steam']['player_choice'] ) );
$links = Integrations::social_link(
	array(
		array(
			'slug'  => 'steam',
			'url'   => 'https://typed.example/me',
			'label' => 'Steam',
		),
		array(
			'slug'  => 'twitch',
			'url'   => 'https://twitch.tv/x',
			'label' => 'Twitch',
		),
	),
	$fan
);
wp_set_current_user( 0 );
$links       = Integrations::social_link(
	array(
		array(
			'slug'  => 'steam',
			'url'   => 'https://typed.example/me',
			'label' => 'Steam',
		),
		array(
			'slug'  => 'twitch',
			'url'   => 'https://twitch.tv/x',
			'label' => 'Twitch',
		),
	),
	$fan
);
$steam_links = array_values( array_filter( $links, static fn( $r ) => 'steam' === $r['slug'] ) );
$ok( 'the Steam link on a profile is the verified one, replacing a typed-in address', 1 === count( $steam_links ) && 'https://steamcommunity.com/id/zz/' === $steam_links[0]['url'] && 2 === count( $links ) );

// Awards and Points.
$points_seen = array();
add_filter( 'clanbite_points_actions', static fn( $a ) => $a, 99 );
$actions = Integrations::points_actions( array() );
$ok( 'Points can attach rules to linking, achievements and playtime milestones', isset( $actions['steam_linked'], $actions['steam_achievement_unlocked'], $actions['steam_playtime_milestone'] ) );
$ok( 'Steam fires events Awards can count', has_action( 'clanbite_awards_register_triggers', array( Integrations::class, 'award_triggers' ) ) );
Integrations::points_achievement( $fan, 730, 'ACE' );
Integrations::points_achievement( $fan, 730, 'ACE' );
$ok( 'an achievement is only ever paid for once, however often it is seen (checked when Clanbite Points is active)', ! function_exists( 'clanbite_points_award' ) || 1 === count( array_filter( (array) get_user_meta( $fan, 'clanbite_steam_points_refs', true ), static fn( $r ) => 0 === strpos( $r, 'steam-ach-' ) ) ) );

// Admin tools.
wp_set_current_user( 0 );
$get    = static fn( string $m, string $route, array $params = array() ) => rest_do_request(
	( static function () use ( $m, $route, $params ) {
	$r = new WP_REST_Request( $m, $route );
	foreach ( $params as $k => $v ) {
	$r->set_param( $k, $v );
	} return $r;
	} )()
);
$ok(
	'the admin tools are closed to visitors and ordinary members',
	401 === $get( 'GET', '/clanbite/v1/admin/steam' )->get_status() && ( function () use ( $other, $get ) {
		wp_set_current_user( $other );
		return 403 === $get( 'GET', '/clanbite/v1/admin/steam' )->get_status();
	} )()
);
$admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( (int) $admins[0] );
$idx            = $get( 'GET', '/clanbite/v1/admin/steam' )->get_data();
$unmatched_apps = array_column( $idx['unmatched'], 'appid' );
$ok( 'an administrator sees the games members own that have no page, with the number of members', in_array( 570, $unmatched_apps, true ) && count( $idx['members'] ) >= 2 && true === $idx['connected'] );
$created = $get( 'POST', '/clanbite/v1/admin/steam/games/570/page' );
$new_id  = (int) ( $created->get_data()['id'] ?? 0 );
$ok( 'one click creates a draft game page carrying the Steam app number', 201 === $created->get_status() && 'draft' === get_post_status( $new_id ) && '570' === get_post_meta( $new_id, 'clanbite_game_steam_appid', true ) && 'Dota 2' === get_the_title( $new_id ) );
$ok( 'a draft is not used until it is published, so the game stays on the list', in_array( 570, array_column( $get( 'GET', '/clanbite/v1/admin/steam' )->get_data()['unmatched'], 'appid' ), true ) );
wp_update_post(
	array(
		'ID'          => $new_id,
		'post_status' => 'publish',
	)
);
Library::forget_matches();
$ok( 'once published it is matched, and cannot be created twice', ! in_array( 570, array_column( $get( 'GET', '/clanbite/v1/admin/steam' )->get_data()['unmatched'], 'appid' ), true ) && 409 === $get( 'POST', '/clanbite/v1/admin/steam/games/570/page' )->get_status() );
wp_delete_post( $new_id, true );
$ok( 'an administrator can queue a refresh and unlink a member', 200 === $get( 'POST', "/clanbite/v1/admin/steam/members/$pal/sync" )->get_status() && (bool) wp_next_scheduled( Sync::USER_HOOK, array( $pal, true ) ) && 200 === $get( 'POST', "/clanbite/v1/admin/steam/members/$pal/unlink" )->get_status() && '' === clanbite_steam_get_steam_id( $pal ) );
wp_clear_scheduled_hook( Sync::USER_HOOK, array( $pal, true ) );
$ok( 'an unknown member is a clean 404', 404 === $get( 'POST', "/clanbite/v1/admin/steam/members/$other/unlink" )->get_status() );

wp_delete_post( $page_id, true );
wp_delete_post( $draft, true );
wp_delete_attachment( $att, true );
delete_post_meta_by_key( 'clanbite_game_steam_appid' );

// Clean up.
$_GET    = array();
$_COOKIE = array();
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( array_filter( $created_users ) as $uid ) {
	$att = (int) get_user_meta( $uid, 'clanbite_player_avatar_id', true );
	if ( $att ) {
		wp_delete_attachment( $att, true );
	}
	wp_delete_user( (int) $uid );
}
$wpdb->query( 'DELETE FROM ' . Schema::games_table() . ' WHERE name = "Zz Game"' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
null === $settings_before ? delete_option( 'clanbite_steam_settings' ) : update_option( 'clanbite_steam_settings', $settings_before );
null === $calls_before ? delete_option( 'clanbite_steam_calls' ) : update_option( 'clanbite_steam_calls', $calls_before );

exit( $t->finish() );
