<?php
/**
 * Cover images offer smaller copies, so a phone does not download the original. Creates a picture and deletes it again.
 * Run: `php tests/php/cover-images.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );
require_once ABSPATH . 'wp-admin/includes/image.php';

$path  = wp_upload_dir()['path'] . '/zz-cover-' . wp_rand() . '.jpg';
$image = imagecreatetruecolor( 2560, 1000 );
imagefilledrectangle( $image, 0, 0, 1200, 1000, imagecolorallocate( $image, 40, 90, 160 ) );
imagejpeg( $image, $path, 90 );
$id = (int) wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'zz cover', 'post_status' => 'inherit' ), $path );
register_shutdown_function( static fn() => wp_delete_attachment( $id, true ) );
wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );
$url = wp_get_attachment_url( $id );

$attrs = clanbite_cover_srcset_attributes( $id, $url, 1.0 );
$t->ok( 'smaller copies and the full picture are offered', str_contains( $attrs['srcset'] ?? '', ' 768w' ) && str_contains( $attrs['srcset'], ' 2560w' ), $attrs['srcset'] ?? '(none)' );
$t->ok( 'a phone is told the cover is wider than the screen when the box is tall', str_contains( $attrs['sizes'] ?? '', 'max(100vw, 614px)' ), $attrs['sizes'] ?? '' );
$t->ok( 'zooming in asks for more pixels', str_contains( clanbite_cover_srcset_attributes( $id, $url, 2.0 )['sizes'], '2560px' ) );
$t->ok( 'another address, such as a default cover, gets no copies of this picture', array() === clanbite_cover_srcset_attributes( $id, 'https://elsewhere.example/cover.jpg' ) );
$printed = clanbite_cover_image_attributes( $id, $url );
$filtered = wp_kses( '<img src="' . esc_url( $url ) . '"' . $printed . ' />', clanbite_block_fragment_allowed_html() );
$t->ok( 'the block safety filter keeps them', str_contains( $filtered, 'srcset=' ) && str_contains( $filtered, 'sizes=' ), $filtered );
$t->ok( 'the first cover loads at once, with high priority', str_contains( $printed, 'fetchpriority="high"' ) && ! str_contains( $printed, 'loading=' ), $printed );
$t->ok( 'later covers load when scrolled to', str_contains( clanbite_cover_image_attributes( $id, $url ), 'loading="lazy"' ) );

exit( $t->finish() );
