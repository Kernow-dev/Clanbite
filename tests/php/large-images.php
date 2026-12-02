<?php
/**
 * Large image uploads: the original is kept and a correctly sized copy is shown. Creates attachments in the development
 * database and deletes them again. Run: `php tests/php/large-images.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

$made    = array();
$cleanup = static function () use ( &$made ) {
	foreach ( $made as $id ) {
		wp_delete_attachment( $id, true );
	}
	$made = array();
};
register_shutdown_function( $cleanup );

$picture = static function ( int $width, int $height ): string {
	$path  = wp_tempnam( 'zz-large.jpg' );
	$image = imagecreatetruecolor( $width, $height );
	imagefilledrectangle( $image, 0, 0, (int) ( $width / 2 ), $height, imagecolorallocate( $image, 200, 40, 40 ) );
	imagejpeg( $image, $path, 90 );

	return $path;
};
$files   = static function ( string $original, string $copy = '' ): void {
	$row    = static fn( string $path ): array => array(
		'name'     => 'zz-large.jpg',
		'type'     => 'image/jpeg',
		'tmp_name' => $path,
		'error'    => 0,
		'size'     => filesize( $path ),
	);
	$_FILES = array( 'file' => $row( $original ) );
	if ( '' !== $copy ) {
		$_FILES['file_display'] = $row( $copy );
	}
};
// The command line has no real uploads: accept the temporary files, and move them as a sideload does.
add_filter( 'clanbite_image_is_uploaded_file', '__return_true' );
$store = static function () {
	$file  = $_FILES['file'];
	$moved = wp_handle_sideload( $file, array( 'test_form' => false ) );
	if ( isset( $moved['error'] ) ) {
		return new WP_Error( 'zz', $moved['error'] );
	}
	$id = wp_insert_attachment( array( 'post_mime_type' => $moved['type'], 'post_title' => 'zz large', 'post_status' => 'inherit' ), $moved['file'] );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $moved['file'] ) );

	return $id;
};
$count = static function (): int {
	global $wpdb;

	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'" );
};
$check = static function ( string $label, $id, string $hash, array $shown ) use ( $t, &$made ) {
	$t->ok( "{$label}: stored", is_int( $id ) && $id > 0, is_wp_error( $id ) ? $id->get_error_message() : '' );
	if ( ! is_int( $id ) ) {
		return;
	}
	$made[]   = $id;
	$meta     = wp_get_attachment_metadata( $id );
	$original = (string) wp_get_original_image_path( $id );
	$t->ok( "{$label}: the original is kept byte for byte", $original !== get_attached_file( $id ) && hash_file( 'sha256', $original ) === $hash );
	$t->ok( "{$label}: the file shown is the sized copy", array( $meta['width'], $meta['height'] ) === $shown, "{$meta['width']}x{$meta['height']}" );
	$t->ok( "{$label}: smaller sizes were made", ! empty( $meta['sizes']['medium'] ) && ! empty( $meta['sizes']['large'] ) );
	$t->ok( "{$label}: the address shown is not the original", wp_get_attachment_url( $id ) !== wp_get_original_image_url( $id ) );
};

// A picture the server may resize itself.
$source = $picture( 4000, 3000 );
$hash   = hash_file( 'sha256', $source );
$files( $source );
$check( 'server resize', clanbite_with_display_copy( 'file', $store ), $hash, array( 2560, 1920 ) );

// Past the server's limit: the browser's copy is used and the server never opens the original.
$low = static fn() => 1000000;
add_filter( 'clanbite_image_server_max_pixels', $low );
$source = $picture( 4000, 3000 );
$hash   = hash_file( 'sha256', $source );
$files( $source, $picture( 2560, 1920 ) );
$id = clanbite_with_display_copy( 'file', $store );
$check( 'browser copy', $id, $hash, array( 2560, 1920 ) );
if ( is_int( $id ) ) {
	$cut = \Kernowdev\Clanbite\Extensions\Players\Player_Media::bake_avatar( 1, $id, 0.5, 0.5, 1.0 );
	$t->ok( 'an avatar is cut from the sized copy', is_int( $cut ), is_wp_error( $cut ) ? $cut->get_error_message() : '' );
	if ( is_int( $cut ) ) {
		$made[] = $cut;
		$meta   = wp_get_attachment_metadata( $cut );
		$t->ok( 'the avatar is 1024 pixels square', 1024 === $meta['width'] && 1024 === $meta['height'] );
	}
	$paths = array( get_attached_file( $id ), wp_get_original_image_path( $id ) );
	wp_delete_attachment( $id, true );
	$t->ok( 'deleting the picture deletes the copy and the original', ! file_exists( $paths[0] ) && ! file_exists( $paths[1] ) );
}

// Refusals store nothing.
foreach ( array(
	'no copy'                    => '',
	'a copy that is still large' => $picture( 3000, 2250 ),
	'a copy of another shape'    => $picture( 2000, 500 ),
) as $label => $copy ) {
	$files( $picture( 4000, 3000 ), $copy );
	$before = $count();
	$result = clanbite_with_display_copy( 'file', $store );
	$t->ok( "refused with {$label}", is_wp_error( $result ) && 'clanbite_image_too_large' === $result->get_error_code() && $count() === $before );
}
$files( $picture( 4000, 3000 ) );
$t->ok( 'it can be checked before anything is replaced', is_wp_error( clanbite_check_image_upload( 'file' ) ) );
$files( $picture( 3000, 4000 ), $picture( 1920, 2560 ) );
$t->ok( 'a portrait picture passes', true === clanbite_check_image_upload( 'file' ) );

// A small picture is stored as before, whatever the limits.
$source = $picture( 800, 600 );
$files( $source );
$id = clanbite_with_display_copy( 'file', $store );
if ( is_int( $id ) ) {
	$made[] = $id;
}
$t->ok( 'a small picture is untouched', is_int( $id ) && empty( wp_get_attachment_metadata( $id )['original_image'] ) && 800 === wp_get_attachment_metadata( $id )['width'] );
$t->ok( 'the upload hooks are removed afterwards', ! has_filter( 'wp_handle_upload', 'x' ) && 0 === count( $GLOBALS['wp_filter']['wp_generate_attachment_metadata']->callbacks[20] ?? array() ) );
remove_filter( 'clanbite_image_server_max_pixels', $low );

$cleanup();
exit( $t->finish() );
