<?php
/**
 * The shared player name: one function decides what a person is called, and every surface uses it.
 *
 * Run: php tests/php/player-name.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

$ok = static fn( ...$a ) => $t->ok( ...$a );

require_once ABSPATH . 'wp-admin/includes/user.php';
$leftover = get_user_by( 'login', 'zzname_one' );
if ( $leftover ) {
	wp_delete_user( $leftover->ID );
}
$uid  = wp_insert_user( array( 'user_login' => 'zzname_one', 'user_pass' => wp_generate_password(), 'user_email' => 'zzname_one@example.invalid', 'display_name' => 'Zz Namey', 'role' => 'subscriber' ) );
$user = get_userdata( $uid );

// The plain name.
$ok( 'a user object, an ID and a stdClass from a "fields" query all give the stored name', 'Zz Namey' === clanbite_get_player_name( $user ) && 'Zz Namey' === clanbite_get_player_name( $uid ) && 'Zz Namey' === clanbite_get_player_name( (object) array( 'ID' => $uid ) ) );
$ok( 'zero means the signed-in person', ( function () use ( $uid ) { wp_set_current_user( $uid ); $n = clanbite_get_player_name( 0 ); wp_set_current_user( 0 ); return 'Zz Namey' === $n; } )() );
$ok( 'no such player gives the fallback', '' === clanbite_get_player_name( 99999999 ) && 'Someone' === clanbite_get_player_name( 99999999, array( 'fallback' => 'Someone' ) ) );
wp_update_user( array( 'ID' => $uid, 'display_name' => '' ) );
$ok( 'a player with no display name is still called something (nicename, then login)', '' !== clanbite_get_player_name( $uid ) );
wp_update_user( array( 'ID' => $uid, 'display_name' => 'Zz Namey' ) );

// One filter changes every name.
$tag = static fn( string $name ): string => '[ZZ] ' . $name;
add_filter( 'clanbite_player_name', $tag );
$ok( 'one filter changes the name', '[ZZ] Zz Namey' === clanbite_get_player_name( $uid ) );
$ok( 'and the old display name function follows it', '[ZZ] Zz Namey' === clanbite_players_get_display_name( $uid ) );
$ok( 'unless the caller asks for the stored name to match against', 'Zz Namey' === clanbite_get_player_name( $uid, array( 'raw' => true ) ) && 'Zz Namey' === clanbite_players_get_display_name( $uid, true ) );
$ok( 'it reaches the avatar’s alt text', false !== strpos( clanbite_get_avatar_alt_text( 'player', $uid ), '[ZZ] Zz Namey' ) );
$ok( 'and the player name block on a profile', ( function () use ( $uid ) {
	wp_set_current_user( 0 );
	$block = new WP_Block( array( 'blockName' => 'clanbite/player-display-name', 'attrs' => array() ), array( 'clanbite/playerId' => $uid ) );
	return false !== strpos( (string) $block->render(), '[ZZ] Zz Namey' );
} )() );
remove_filter( 'clanbite_player_name', $tag );

// A name that depends on where it is shown, and who is looking.
$feed_only = static fn( string $name ): string => $name . ' (feed)';
add_filter( 'clanbite_player_name_feed', $feed_only );
$ok( 'a context filter changes a name in one place only', 'Zz Namey (feed)' === clanbite_get_player_name( $uid, array( 'context' => 'feed' ) ) && 'Zz Namey' === clanbite_get_player_name( $uid, array( 'context' => 'forum' ) ) && 'Zz Namey' === clanbite_get_player_name( $uid ) );
remove_filter( 'clanbite_player_name_feed', $feed_only );
$by_viewer = static fn( string $name, int $user_id, array $args ): string => 7 === (int) $args['viewer_id'] ? 'Hidden' : $name;
add_filter( 'clanbite_player_name', $by_viewer, 10, 3 );
$ok( 'a name can differ for one viewer', 'Hidden' === clanbite_get_player_name( $uid, array( 'viewer_id' => 7 ) ) && 'Zz Namey' === clanbite_get_player_name( $uid, array( 'viewer_id' => 8 ) ) );
remove_filter( 'clanbite_player_name', $by_viewer, 10 );
$legacy = static fn( string $name ): string => strtoupper( $name );
add_filter( 'clanbite_players_get_display_name', $legacy );
$ok( 'the older filter still works', 'ZZ NAMEY' === clanbite_get_player_name( $uid ) );
remove_filter( 'clanbite_players_get_display_name', $legacy );

// The markup.
$html = clanbite_render_player_name( $uid, array( 'context' => 'feed', 'link' => false, 'class' => 'extra other' ) );
$ok( 'a name renders as an element with its surface class and the player’s ID', false !== strpos( $html, 'class="clanbite-player-name is-feed extra other"' ) && false !== strpos( $html, 'data-clanbite-player-id="' . $uid . '"' ) && 0 === strpos( $html, '<span' ) );
$linked = clanbite_render_player_name( $uid, array( 'link' => true ) );
$ok( 'it can link to the profile', false !== strpos( $linked, '<a ' ) && ( '' === clanbite_get_player_profile_url( $uid ) || false !== strpos( $linked, 'href="' . esc_url( clanbite_get_player_profile_url( $uid ) ) . '"' ) ) );
$ok( 'and only allowed elements are used', 0 === strpos( clanbite_render_player_name( $uid, array( 'tag' => 'script', 'link' => false ) ), '<span' ) && 0 === strpos( clanbite_render_player_name( $uid, array( 'tag' => 'h2', 'link' => false ) ), '<h2' ) );
$evil = static fn( string $name ): string => '<img src=x onerror=alert(1)>' . $name;
add_filter( 'clanbite_player_name', $evil );
$ok( 'a name is always escaped in markup, whatever a filter returns', false === strpos( clanbite_render_player_name( $uid, array( 'link' => false ) ), '<img' ) );
remove_filter( 'clanbite_player_name', $evil );
$before = static function (): void { echo '<b class="zz-before">TAG</b>'; };
$after  = static function (): void { echo '<i class="zz-after">RANK</i>'; };
add_action( 'clanbite_before_player_name', $before );
add_action( 'clanbite_after_player_name', $after );
$decorated = clanbite_render_player_name( $uid, array( 'link' => false ) );
$ok( 'a badge or tag can be put before or after any name', false !== strpos( $decorated, 'zz-before' ) && false !== strpos( $decorated, 'zz-after' ) && strpos( $decorated, 'zz-before' ) < strpos( $decorated, 'Zz Namey' ) && strpos( $decorated, 'Zz Namey' ) < strpos( $decorated, 'zz-after' ) );
remove_action( 'clanbite_before_player_name', $before );
remove_action( 'clanbite_after_player_name', $after );
$whole = static fn( string $h ): string => '<span class="replaced">x</span>';
add_filter( 'clanbite_player_name_html', $whole );
$ok( 'and the whole markup can be replaced', '<span class="replaced">x</span>' === clanbite_render_player_name( $uid ) );
remove_filter( 'clanbite_player_name_html', $whole );
$ok( 'nothing renders for a player that does not exist', '' === clanbite_render_player_name( 99999999 ) );

// It is a registered component.
do_action( 'clanbite_register_components' );
$ok( 'it is in the component registry, so add-ons reach it without checking for functions', function_exists( 'clanbite_has_component' ) ? clanbite_has_component( 'player-name' ) : true );

// Every place that prints a name has moved over: no raw reads left (apart from the few that must match, sort or store the stored name).
$root    = dirname( __DIR__, 2 );
$allowed = array( 'inc/player-name.php', 'inc/class-wordban.php', 'inc/lists/sources.php', 'inc/extensions/players/class-extension-players.php', 'inc/extensions/players/functions-player-query.php', 'inc/steam/class-steam-accounts.php', 'src/blocks/players/player-query/index.js' );
$raw     = array();
foreach ( array( 'inc', 'src/blocks' ) as $dir ) {
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		$rel = substr( (string) $file, strlen( $root ) + 1 );
		if ( 'php' !== $file->getExtension() || in_array( $rel, $allowed, true ) || false !== strpos( $rel, '/vendor/' ) ) {
			continue;
		}
		if ( preg_match( '/\$\w+(?:\[[^\]]+\])?->display_name\b/', (string) file_get_contents( (string) $file ) ) ) {
			$raw[] = $rel;
		}
	}
}
$ok( 'no file outside the few that match names reads a display name directly any more', array() === $raw, implode( ', ', $raw ) );

wp_delete_user( $uid );
exit( $t->finish() );
