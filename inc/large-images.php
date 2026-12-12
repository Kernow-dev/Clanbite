<?php
/**
 * Large image uploads: keep the original, serve a correctly sized copy.
 *
 * The layout is WordPress's own for big images: the original file is stored untouched (attachment meta `original_image`), the
 * attachment's file is a copy no longer than 2,560 pixels, and every other size is made from that copy. WordPress does this
 * itself when the server can open the picture. A very large picture needs more memory than many servers have, and then
 * WordPress silently keeps only the original, which pages would send to every visitor. For that case the browser sends a
 * smaller copy with the upload (the `clanbite-image-upload` script), and without one the upload is refused.
 *
 * Every Clanbite upload goes through {@see clanbite_with_display_copy()}. Extensions that accept images should too:
 *
 *     $result = clanbite_with_display_copy( 'file', static fn() => media_handle_upload( 'file', 0 ) );
 *
 * and in the browser, before sending: `await window.clanbite.images.append( formData, 'file', file );`
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * The form field that carries the browser's smaller copy of a field's image.
 *
 * @since 1.10.0
 *
 * @param string $field Upload field name.
 * @return string
 */
function clanbite_display_copy_field( string $field ): string {
	return $field . '_display';
}

/**
 * Longest edge, in pixels, of the copy shown on the site.
 *
 * @since 1.10.0
 *
 * @return int WordPress's own limit for big images (2560 unless a site changes it); 0 when the site switched it off.
 */
function clanbite_image_display_max_edge(): int {
	/** This filter is documented in wp-admin/includes/image.php */
	// WordPress's own filter, read so the site's setting for the size of a large picture is respected (not a hook of this plugin).
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	return max( 0, (int) apply_filters( 'big_image_size_threshold', 2560, array( 0, 0 ), '', 0 ) );
}

/**
 * The largest picture, in pixels (width times height), that the server is asked to resize.
 *
 * Running out of memory while resizing cannot be caught, so larger pictures are never opened on the server.
 *
 * @since 1.10.0
 *
 * @return int
 */
function clanbite_image_server_max_pixels(): int {
	/**
	 * Filters the largest picture, in pixels (width times height), that the server resizes itself.
	 *
	 * Raise it on a server with plenty of memory. Larger pictures are resized by the uploader's browser.
	 *
	 * @since 1.10.0
	 *
	 * @param int $pixels Default 25,000,000, for example 5,000 by 5,000.
	 */
	return max( 1, (int) apply_filters( 'clanbite_image_server_max_pixels', 25000000 ) );
}

/**
 * Width, height and type of an uploaded file, if it is a picture.
 *
 * @since 1.10.0
 *
 * @param string $path File.
 * @return array{width: int, height: int, mime: string}|null
 */
function clanbite_image_file_info( string $path ): ?array {
	if ( '' === $path || ! is_readable( $path ) ) {
		return null;
	}
	$info = wp_getimagesize( $path );
	if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) || empty( $info['mime'] ) ) {
		return null;
	}

	return array(
		'width'  => (int) $info[0],
		'height' => (int) $info[1],
		'mime'   => (string) $info['mime'],
	);
}

/**
 * The browser's smaller copy sent with an upload, when it is a usable one.
 *
 * It must be a JPEG, PNG or WebP no longer than the display limit, with the same proportions as the original (either way
 * round, because a photo may be stored rotated).
 *
 * @since 1.10.0
 *
 * @param string                                       $field    Upload field name of the original.
 * @param array{width: int, height: int, mime: string} $original The original picture.
 * @return array{path: string, mime: string, ext: string}|null
 */
function clanbite_get_display_copy( string $field, array $original ): ?array {
	$key = clanbite_display_copy_field( $field );
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only read next to an upload whose own handler checked the request; the path is PHP's temporary file and is verified below.
	if ( empty( $_FILES[ $key ]['tmp_name'] ) || ! is_string( $_FILES[ $key ]['tmp_name'] ) || ! empty( $_FILES[ $key ]['error'] ) ) {
		return null;
	}
	$path = $_FILES[ $key ]['tmp_name'];
	// phpcs:enable

	/**
	 * Filters whether a file counts as part of this upload. For automated tests and unusual hosting only: the path always comes
	 * from PHP's own upload list.
	 *
	 * @since 1.10.0
	 *
	 * @param bool   $uploaded Whether PHP received the file in this request.
	 * @param string $path     Temporary file.
	 */
	if ( ! (bool) apply_filters( 'clanbite_image_is_uploaded_file', is_uploaded_file( $path ), $path ) ) {
		return null;
	}

	$copy = clanbite_image_file_info( $path );
	$ext  = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	);
	if ( null === $copy || ! isset( $ext[ $copy['mime'] ] ) || max( $copy['width'], $copy['height'] ) > clanbite_image_display_max_edge() ) {
		return null;
	}

	$shape = $copy['width'] / $copy['height'];
	$same  = static fn( float $other ): bool => abs( $shape - $other ) / $other < 0.02;
	if ( ! $same( $original['width'] / $original['height'] ) && ! $same( $original['height'] / $original['width'] ) ) {
		return null;
	}

	return array(
		'path' => $path,
		'mime' => $copy['mime'],
		'ext'  => $ext[ $copy['mime'] ],
	);
}

/**
 * Whether an upload can be given a correctly sized copy. Check this before deleting the picture it replaces.
 *
 * @since 1.10.0
 *
 * @param string $field Upload field name in `$_FILES`.
 * @return true|\WP_Error True when it can, or when the file is not a large picture.
 */
function clanbite_check_image_upload( string $field ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Reads PHP's temporary file path only; the caller's handler checks the request.
	$path     = isset( $_FILES[ $field ]['tmp_name'] ) && is_string( $_FILES[ $field ]['tmp_name'] ) ? $_FILES[ $field ]['tmp_name'] : '';
	$original = clanbite_image_file_info( $path );
	$edge     = clanbite_image_display_max_edge();
	if ( null === $original || 0 === $edge || max( $original['width'], $original['height'] ) <= $edge ) {
		return true;
	}
	if ( $original['width'] * $original['height'] <= clanbite_image_server_max_pixels() || null !== clanbite_get_display_copy( $field, $original ) ) {
		return true;
	}

	return clanbite_image_too_large_error( $original );
}

/**
 * The message for a picture that cannot be resized.
 *
 * @since 1.10.0
 *
 * @param array{width: int, height: int, mime: string} $original The picture.
 * @return \WP_Error
 */
function clanbite_image_too_large_error( array $original ): \WP_Error {
	return new \WP_Error(
		'clanbite_image_too_large',
		sprintf(
			/* translators: 1: image width, 2: image height, 3: pixels along the longest side. */
			__( 'This image (%1$s × %2$s pixels) is too large to resize. Try again in an up-to-date browser, or choose an image no bigger than %3$s pixels on its longest side.', 'clanbite' ),
			clanbite_format_number( $original['width'] ),
			clanbite_format_number( $original['height'] ),
			clanbite_format_number( clanbite_image_display_max_edge() )
		),
		array( 'status' => 400 )
	);
}

/**
 * Run an upload so that a large picture ends up with a correctly sized copy and its original kept.
 *
 * `$upload` must move the file with `wp_handle_upload()` or `media_handle_upload()`, and may create the attachment and its
 * metadata. A file that is not a large picture is uploaded exactly as before.
 *
 * @since 1.10.0
 *
 * @param string   $field  Upload field name in `$_FILES`.
 * @param callable $upload The upload. Its return value is passed back.
 * @return mixed|\WP_Error What `$upload` returned, or an error when the picture cannot be resized (nothing is stored).
 */
function clanbite_with_display_copy( string $field, callable $upload ) {
	$check = clanbite_check_image_upload( $field );
	if ( is_wp_error( $check ) ) {
		return $check;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above.
	$path     = isset( $_FILES[ $field ]['tmp_name'] ) && is_string( $_FILES[ $field ]['tmp_name'] ) ? $_FILES[ $field ]['tmp_name'] : '';
	$original = clanbite_image_file_info( $path );
	$edge     = clanbite_image_display_max_edge();

	// The server resizes what it safely can: WordPress does that while the attachment's metadata is generated.
	if ( null === $original || 0 === $edge || max( $original['width'], $original['height'] ) <= $edge
		|| $original['width'] * $original['height'] <= clanbite_image_server_max_pixels() ) {
		return $upload();
	}
	$copy = clanbite_get_display_copy( $field, $original );
	if ( null === $copy ) {
		return clanbite_image_too_large_error( $original );
	}

	$kept = '';

	// Once the original is in place, put the browser's copy beside it and hand that to the rest of the upload.
	$swap = static function ( $moved ) use ( $copy, &$kept ) {
		if ( ! is_array( $moved ) || empty( $moved['file'] ) || empty( $moved['url'] ) ) {
			return $moved;
		}
		$dir    = dirname( (string) $moved['file'] );
		$name   = wp_unique_filename( $dir, pathinfo( (string) $moved['file'], PATHINFO_FILENAME ) . '-scaled.' . $copy['ext'] );
		$target = trailingslashit( $dir ) . $name;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_move_uploaded_file, Generic.PHP.ForbiddenFunctions.Found -- A verified upload moved next to its original.
		$ok = is_uploaded_file( $copy['path'] ) ? move_uploaded_file( $copy['path'], $target ) : copy( $copy['path'], $target );
		if ( ! $ok ) {
			wp_delete_file( (string) $moved['file'] );

			return array( 'error' => __( 'The resized image could not be saved.', 'clanbite' ) );
		}
		$stat = stat( $dir );
		if ( false !== $stat ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Same permissions as WordPress gives uploads.
			chmod( $target, $stat['mode'] & 0000666 );
		}
		$kept          = (string) $moved['file'];
		$moved['file'] = $target;
		$moved['url']  = trailingslashit( dirname( (string) $moved['url'] ) ) . $name;
		$moved['type'] = $copy['mime'];

		return $moved;
	};

	// Record the original the way WordPress does, so it is kept, can be fetched and is deleted with the attachment.
	$remember = static function ( $metadata, $attachment_id ) use ( &$kept ) {
		if ( '' !== $kept && is_array( $metadata ) && dirname( (string) get_attached_file( $attachment_id ) ) === dirname( $kept ) ) {
			$metadata['original_image'] = wp_basename( $kept );
		}

		return $metadata;
	};

	add_filter( 'wp_handle_upload', $swap, 5 );
	add_filter( 'wp_generate_attachment_metadata', $remember, 20, 2 );
	try {
		return $upload();
	} finally {
		remove_filter( 'wp_handle_upload', $swap, 5 );
		remove_filter( 'wp_generate_attachment_metadata', $remember, 20 );
	}
}

/**
 * Register the script that makes the browser's smaller copy.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_register_image_upload_script(): void {
	$asset = clanbite()->path . 'assets/dist/js/clanbite-image-upload.asset.php';
	if ( ! is_readable( $asset ) ) {
		return;
	}
	$meta = require $asset;
	wp_register_script(
		'clanbite-image-upload',
		clanbite()->url . 'assets/dist/js/clanbite-image-upload.js',
		(array) $meta['dependencies'],
		(string) $meta['version'],
		true
	);
	wp_add_inline_script(
		'clanbite-image-upload',
		'window.clanbiteImageUpload = ' . wp_json_encode( array( 'maxEdge' => clanbite_image_display_max_edge() ) ) . ';',
		'before'
	);
}
add_action( 'init', 'clanbite_register_image_upload_script', 5 );

/**
 * Load the upload script on this page. Call it wherever members can choose an image.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_enqueue_image_upload(): void {
	wp_enqueue_script( 'clanbite-image-upload' );
}

/**
 * `srcset` and `sizes` for a cover image, so a phone does not download the full picture and a wide or high resolution
 * screen still gets every pixel it needs.
 *
 * @since 1.11.0
 *
 * @param int    $attachment_id Cover image.
 * @param string $url           Address the cover uses. Nothing is returned when it is not one of this image's files, for
 *                              example a default cover or one a filter supplies.
 * @param float  $zoom          How far the cover is zoomed in (1 or more).
 * @return array<string, string> `srcset` and `sizes`, or nothing.
 */
function clanbite_cover_srcset_attributes( int $attachment_id, string $url, float $zoom = 1.0 ): array {
	$meta = $attachment_id > 0 ? wp_get_attachment_metadata( $attachment_id ) : false;
	if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) || (string) wp_get_attachment_url( $attachment_id ) !== $url ) {
		return array();
	}
	$srcset = wp_calculate_image_srcset( array( (int) $meta['width'], (int) $meta['height'] ), $url, $meta, $attachment_id );
	if ( ! $srcset ) {
		return array();
	}
	$zoom = max( 1.0, $zoom );
	// A cover fills its box, so on a narrow screen a wide picture is shown wider than the screen: about 240 pixels tall.
	$narrow = (int) round( 240 * (int) $meta['width'] / (int) $meta['height'] * $zoom );

	return array(
		'srcset' => $srcset,
		'sizes'  => sprintf( '(max-width: 600px) max(%1$dvw, %2$dpx), (max-width: 1280px) %1$dvw, %3$dpx', (int) round( 100 * $zoom ), $narrow, (int) round( 1280 * $zoom ) ),
	);
}

/**
 * The `srcset`, `sizes` and loading attributes of a cover `<img>`, ready to print.
 *
 * The first cover on a page is the header picture, usually the largest thing on screen, so it loads at once with high
 * priority. Any further covers load as they are scrolled to.
 *
 * @since 1.11.0
 *
 * @param int    $attachment_id Cover image.
 * @param string $url           Address the cover uses.
 * @param float  $zoom          Zoom.
 * @return string Escaped attributes, starting with a space.
 */
function clanbite_cover_image_attributes( int $attachment_id, string $url, float $zoom = 1.0 ): string {
	static $covers = 0;
	++$covers;

	$load = 1 === $covers ? array( 'fetchpriority' => 'high' ) : array( 'loading' => 'lazy' );

	/**
	 * Filters how a cover image loads.
	 *
	 * @since 1.11.0
	 *
	 * @param array<string, string> $load  `fetchpriority` or `loading` attributes.
	 * @param int                   $count Which cover this is on the page, starting at 1.
	 */
	$load  = (array) apply_filters( 'clanbite_cover_image_loading', $load, $covers );
	$attrs = clanbite_cover_srcset_attributes( $attachment_id, $url, $zoom ) + array_intersect_key( $load, array_flip( array( 'loading', 'fetchpriority' ) ) ) + array( 'decoding' => 'async' );
	$html  = '';
	foreach ( $attrs as $name => $value ) {
		$html .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
	}

	return $html;
}
