<?php
/**
 * The shared avatar and cover editor for teams and groups: stored positions, removal, what is drawn, and refusals.
 *
 * Run: php tests/php/entity-media.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Entity_Media;

global $wpdb;
$ok   = static fn( ...$a ) => $t->ok( ...$a );
$team = (int) wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_status' => 'publish', 'post_title' => 'zz media team' ) );
$user = get_user_by( 'login', 'zzmedia' );
if ( $user ) {
	wp_delete_user( $user->ID );
}
$uid = (int) wp_insert_user( array( 'user_login' => 'zzmedia', 'user_pass' => wp_generate_password(), 'user_email' => 'zzmedia@example.test', 'role' => 'subscriber' ) );
$t->cleanup(
	static function () use ( $team, $uid ) {
		wp_delete_post( $team, true );
		wp_delete_user( $uid );
	}
);
wp_set_current_user( $uid );

$ok( 'teams are a built-in kind and unknown kinds are not', null !== Entity_Media::type( 'team' ) && null === Entity_Media::type( 'zzthing' ) );
add_filter( 'clanbite_entity_media_types', static fn( $types ) => $types + array( 'zzkind' => array( 'post_type' => 'post', 'avatar_key' => 'zz_avatar_id', 'cover_key' => 'zz_cover_id', 'subdir' => 'clanbite/zz/%d', 'label' => 'zz' ) ) );
$ok( 'an add-on can register its own kind', null !== Entity_Media::type( 'zzkind' ) );

$state = Entity_Media::state( 'team', $team );
$ok( 'a team with no images starts centred and unzoomed', ! $state['hasAvatar'] && ! $state['hasCover'] && 0.5 === $state['coverPosition']['x'] && 1.0 === $state['coverPosition']['zoom'] );
$ok( 'with no picture the cover style centres without zooming', 'object-position: 50% 50%;' === Entity_Media::cover_style( 'team', $team ) );

// Saving a kept cover takes the position and zoom that were sent, clamped.
update_post_meta( $team, 'clanbite_team_cover_id', 999999 );
$_POST = array( 'profile_cover_position_x' => '0.25', 'profile_cover_position_y' => '2', 'profile_cover_zoom' => '9' );
$res   = Entity_Media::save( 'team', $team, 'zz_nonce', 'zz_key' );
$ok( 'saving with no new files succeeds', true === $res );
$pos = Entity_Media::state( 'team', $team )['coverPosition'];
$ok( 'the cover position is stored and clamped (focal 0 to 1, zoom 1 to 4)', 0.25 === $pos['x'] && 1.0 === $pos['y'] && 4.0 === $pos['zoom'] );
$ok( 'the cover is drawn at that position and zoomed around it', 'object-position: 25% 100%; transform: scale(4); transform-origin: 25% 100%;' === Entity_Media::cover_style( 'team', $team ) );

// Junk is ignored, not stored.
$_POST = array( 'profile_cover_position_x' => 'abc', 'profile_cover_position_y' => array( 'x' ), 'profile_cover_zoom' => '' );
Entity_Media::save( 'team', $team, 'zz_nonce', 'zz_key' );
$pos = Entity_Media::state( 'team', $team )['coverPosition'];
$ok( 'non-numeric values fall back to the centre', 0.5 === $pos['x'] && 0.5 === $pos['y'] && 1.0 === $pos['zoom'] );

// Removal.
$_POST = array( 'profile_cover_remove' => '1' );
Entity_Media::save( 'team', $team, 'zz_nonce', 'zz_key' );
$ok( 'removing the cover deletes it and its position', ! metadata_exists( 'post', $team, 'clanbite_team_cover_id' ) && ! metadata_exists( 'post', $team, 'clanbite_team_cover_zoom' ) );
$_POST = array( 'profile_cover_remove' => '0' );
update_post_meta( $team, 'clanbite_team_cover_id', 999999 );
Entity_Media::save( 'team', $team, 'zz_nonce', 'zz_key' );
$ok( 'a "0" remove flag keeps the cover', 999999 === (int) get_post_meta( $team, 'clanbite_team_cover_id', true ) );

// Refusals.
$err = Entity_Media::save( 'nothing', $team, 'a', 'b' );
$ok( 'an unknown kind is refused', is_wp_error( $err ) );
$other = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'zz page' ) );
$err   = Entity_Media::save( 'team', $other, 'a', 'b' );
wp_delete_post( $other, true );
$ok( 'a post of the wrong type is refused', is_wp_error( $err ) );

// The editor prints the fields the shared script fills in.
ob_start();
Entity_Media::render_editor( 'team', $team );
$html = (string) ob_get_clean();
$ok( 'the editor prints the shared fields', false !== strpos( $html, 'data-clanbite-media-editor' ) && false !== strpos( $html, 'name="profile_cover_zoom"' ) && false !== strpos( $html, 'name="profile_avatar_focal_x"' ) && false !== strpos( $html, 'type="file"' ) );
ob_start();
Entity_Media::render_editor( 'nothing', 1 );
$ok( 'an unknown kind prints nothing', '' === ob_get_clean() );

$_POST = array();
exit( $t->finish() );
