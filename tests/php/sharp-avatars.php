<?php
/**
 * Sharp avatars: sizes, quality, `srcset` and the repair of old avatars. Creates a test player and pictures in the
 * development database and deletes them again. Run: `php tests/php/sharp-avatars.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$media = \Kernowdev\Clanbite\Extensions\Players\Player_Media::class;
$user  = (int) wp_insert_user( array( 'user_login' => 'zz-sharp-' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password(), 'user_email' => 'zz-sharp-' . wp_rand() . '@example.test' ) );
$made  = array();
$saved = array( get_option( 'clanbite_players_settings', null ), get_option( 'clanbite_teams_settings', null ) );
register_shutdown_function(
	static function () use ( &$made, $user, $saved ) {
		foreach ( $made as $id ) {
			wp_delete_attachment( $id, true );
		}
		wp_delete_user( $user );
		foreach ( array( 'clanbite_players_settings', 'clanbite_teams_settings' ) as $i => $name ) {
			null === $saved[ $i ] ? delete_option( $name ) : update_option( $name, $saved[ $i ] );
		}
	}
);

$sizes = get_intermediate_image_sizes();
foreach ( array( 'clanbite-avatar-large', 'clanbite-avatar-medium', 'clanbite-avatar-small', 'clanbite-team-avatar-large', 'clanbite-team-avatar-medium', 'clanbite-team-avatar-small' ) as $name ) {
	$t->ok( "the size {$name} is registered", in_array( $name, $sizes, true ) );
}
$t->ok( 'no cover size is registered, so covers stay as they were', ! in_array( 'clanbite-cover', $sizes, true ) );

// The settings an affected site has.
update_option( 'clanbite_players_settings', array_merge( (array) $saved[0], array( 'player_avatar_image_size_large' => 'thumbnail', 'player_avatar_image_size_medium' => 'thumbnail', 'player_avatar_image_size_small' => 'medium' ) ) );
$repair = new ReflectionMethod( \Kernowdev\Clanbite\Maintenance::class, 'run_5' );
$repair->setAccessible( true );
$scheduled = wp_next_scheduled( 'clanbite_rebuild_avatar_sizes' );
$repair->invoke( null );
$now = get_option( 'clanbite_players_settings' );
$t->ok( 'thumbnail settings move to Clanbite’s sizes', 'clanbite-avatar-large' === $now['player_avatar_image_size_large'] && 'clanbite-avatar-medium' === $now['player_avatar_image_size_medium'] );
$t->ok( 'a size the owner chose is left alone', 'medium' === $now['player_avatar_image_size_small'] );
update_option( 'clanbite_players_settings', array_merge( $now, array( 'player_avatar_image_size_small' => 'clanbite-avatar-small' ) ) );
if ( ! $scheduled ) {
	wp_clear_scheduled_hook( 'clanbite_rebuild_avatar_sizes' );
}

// A player's upload, with fine detail so compression shows.
$dir  = wp_upload_dir()['path'];
$path = $dir . '/zz-sharp-' . wp_rand() . '.jpg';
$art  = imagecreatetruecolor( 2000, 1600 );
for ( $x = 0; $x < 2000; $x += 8 ) {
	imagefilledrectangle( $art, $x, 0, $x + 3, 1600, imagecolorallocate( $art, 240, ( $x / 8 ) % 255, 40 ) );
}
imagejpeg( $art, $path, 95 );
$source = (int) wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'zz sharp', 'post_status' => 'inherit', 'post_author' => $user ), $path );
wp_update_attachment_metadata( $source, wp_generate_attachment_metadata( $source, $path ) );
$made[] = $source;

$qualities = array();
$watch     = static function ( $quality ) use ( &$qualities ) {
	$qualities[] = (int) $quality;

	return $quality;
};
add_filter( 'wp_editor_set_quality', $watch, 100 );
$cut = $media::bake_avatar( $user, $source, 0.5, 0.5, 1.0 );
remove_filter( 'wp_editor_set_quality', $watch, 100 );
$t->ok( 'the avatar is cut', is_int( $cut ), is_wp_error( $cut ) ? $cut->get_error_message() : '' );
$made[] = (int) $cut;
$meta   = wp_get_attachment_metadata( $cut );
$t->ok( 'it is 1024 pixels square', 1024 === $meta['width'] && 1024 === $meta['height'], "{$meta['width']}x{$meta['height']}" );
$t->ok( 'every file is written at quality 92 or better', array() !== $qualities && min( $qualities ) >= 92, implode( ',', $qualities ) );
$t->ok( 'the higher quality does not stay on for other images', false === has_filter( 'wp_editor_set_quality' ) || 92 > (int) apply_filters( 'wp_editor_set_quality', 82, 'image/jpeg' ) );

$small = $media::bake_avatar( $user, $source, 0.5, 0.5, $media::MAX_ZOOM );
$made[] = (int) $small;
$edge   = (int) wp_get_attachment_metadata( $small )['width'];
$t->ok( 'a small selection is never enlarged', $edge <= (int) ceil( 1600 / $media::MAX_ZOOM ) + 1, (string) $edge );

update_user_meta( $user, 'clanbite_player_avatar_id', $cut );
foreach ( array( 'large' => 512, 'medium' => 256 ) as $preset => $pixels ) {
	$url = clanbite_players_get_display_avatar( $user, false, '', 'test', $preset );
	$t->ok( "the {$preset} avatar is {$pixels} pixels", str_contains( $url, "-{$pixels}x{$pixels}." ), $url );
}
foreach ( array( 'small', 'medium', 'large' ) as $size ) {
	$html = clanbite_render_avatar( array( 'type' => 'player', 'id' => $user, 'size' => $size, 'echo' => false ) );
	$t->ok( "the {$size} shared avatar offers 96, 256, 512 and 1024 pixels", str_contains( $html, ' 96w' ) && str_contains( $html, ' 256w' ) && str_contains( $html, ' 512w' ) && str_contains( $html, ' 1024w' ) && str_contains( $html, 'sizes="auto, ' ), $html );
}
$filtered = wp_kses( clanbite_render_avatar( array( 'type' => 'player', 'id' => $user, 'size' => 'medium', 'echo' => false ) ), clanbite_block_fragment_allowed_html() );
$t->ok( 'the block safety filter keeps the versions', str_contains( $filtered, 'srcset="' ) && str_contains( $filtered, 'sizes="auto, 128px"' ), $filtered );
$t->ok( 'another address, such as one from a filter, gets no versions of this picture', '' === clanbite_get_avatar_srcset( $cut, 'https://elsewhere.example/a.png' ) );

// An avatar from before: no sizes of its own.
update_user_meta( $user, 'clanbite_player_avatar_source_id', $source );
$old_file = get_attached_file( $cut );
clanbite_rebuild_player_avatar( $user );
$new = (int) get_user_meta( $user, 'clanbite_player_avatar_id', true );
$made[] = $new;
$t->ok( 'the repair cuts a new avatar from the original', $new !== $cut && $new > 0 );
$t->ok( 'the repair deletes nothing', file_exists( $old_file ) && null !== get_post( $cut ) && file_exists( get_attached_file( $source ) ) );

exit( $t->finish() );
