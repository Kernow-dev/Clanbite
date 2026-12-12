<?php
/**
 * Pictures a team adds as evidence on a disputed result.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use WP_Error;

/**
 * Evidence pictures are private: only the two teams' managers, referees and the site owner may open them, by the same rule that
 * decides who sees the rest of the evidence ({@see Result_Rest::view()}).
 *
 * - Stored under `uploads/clanbite-evidence/{match}/` in a folder the web server is told never to serve (`.htaccess`, `index.php`),
 *   each under a random 128-bit name, so a server that ignores `.htaccess` still gives nobody an address to guess.
 * - Only PNG, JPEG and WebP pictures are accepted. Each is decoded and written again by WordPress's image editor, so what is kept is
 *   a plain picture (never a script or a file hiding one) with its camera and location details removed, and no larger than
 *   {@see Evidence_Files::MAX_SIDE} pixels on its longest side.
 * - Opened through `/?clanbite_evidence={match}&file={id}`, which checks who is asking each time, and sends the picture with
 *   `nosniff`, a sandboxing content policy and no caching.
 * - Deleted with the match, and when the person who added them is erased.
 *
 * @since 1.13.0
 */
final class Evidence_Files {

	public const QUERY_VAR = 'clanbite_evidence';

	/**
	 * Largest picture accepted, in bytes.
	 */
	public const MAX_BYTES = 5242880;

	/**
	 * Most pictures in one submission.
	 */
	public const MAX_PER_SUBMISSION = 5;

	/**
	 * Most pictures one team may add to one match.
	 */
	public const MAX_PER_TEAM = 10;

	/**
	 * Longest side kept, in pixels.
	 */
	public const MAX_SIDE = 2400;

	private const TYPES = array(
		IMAGETYPE_PNG  => array( 'image/png', 'png' ),
		IMAGETYPE_JPEG => array( 'image/jpeg', 'jpg' ),
		IMAGETYPE_WEBP => array( 'image/webp', 'webp' ),
	);

	/**
	 * Hook the download and the clean-up.
	 *
	 * @return void
	 */
	public static function register(): void {
		// After everything (teams, matches) has loaded, before WordPress picks a template or redirects.
		add_action( 'template_redirect', array( self::class, 'maybe_serve' ), 1 );
		add_action( 'before_delete_post', array( self::class, 'match_deleted' ) );
	}

	/**
	 * Whether evidence pictures can be taken on this server.
	 *
	 * @return bool
	 */
	public static function available(): bool {
		return wp_image_editor_supports( array( 'mime_type' => 'image/jpeg' ) );
	}

	/**
	 * The address a person opens a picture at. It works only for people allowed to see it.
	 *
	 * @param int    $match_id Match post ID.
	 * @param string $file_id  Picture ID.
	 * @return string
	 */
	public static function url( int $match_id, string $file_id ): string {
		return add_query_arg(
			array(
				self::QUERY_VAR => $match_id,
				'file'          => $file_id,
			),
			home_url( '/' )
		);
	}

	/**
	 * Check, clean and keep one uploaded picture.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param array<string, mixed> $file     One entry of `$_FILES`: `name`, `tmp_name`, `size`, `error`.
	 * @param string               $area     Folder under uploads. Default `clanbite-evidence`.
	 * @return array{id: string, name: string, mime: string, size: int}|WP_Error
	 */
	public static function store( int $match_id, array $file, string $area = 'clanbite-evidence' ) {
		$tmp  = (string) ( $file['tmp_name'] ?? '' );
		$name = sanitize_file_name( wp_basename( (string) ( $file['name'] ?? 'picture' ) ) );

		/**
		 * Filters the largest evidence picture accepted, in bytes.
		 *
		 * @since 1.13.0
		 *
		 * @param int $bytes Default 5 MB.
		 */
		$max = max( 1, (int) apply_filters( 'clanbite_match_evidence_max_bytes', self::MAX_BYTES ) );
		if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || '' === $tmp || ! is_readable( $tmp ) ) {
			return new WP_Error( 'upload_failed', __( 'A picture could not be uploaded.', 'clanbite' ), array( 'status' => 400 ) );
		}
		/**
		 * Filters whether a file that PHP did not receive as an upload may be taken (for tests and for code that hands over its own
		 * files). Real requests never need this.
		 *
		 * @since 1.13.0
		 *
		 * @param bool                 $trust Whether to trust the file. Default false.
		 * @param array<string, mixed> $file  The `$_FILES` entry.
		 */
		if ( ! is_uploaded_file( $tmp ) && ! apply_filters( 'clanbite_match_evidence_trust_upload', false, $file ) ) {
			return new WP_Error( 'upload_failed', __( 'A picture could not be uploaded.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$size = (int) filesize( $tmp );
		if ( $size < 1 || $size > $max ) {
			/* translators: %s: largest size, such as "5 MB". */
			return new WP_Error( 'too_big', sprintf( __( 'Each picture can be up to %s.', 'clanbite' ), size_format( $max ) ), array( 'status' => 413 ) );
		}
		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that is not a picture returns false.
		if ( ! is_array( $info ) || ! isset( self::TYPES[ (int) $info[2] ] ) || (int) $info[0] < 1 || (int) $info[1] < 1 || (int) $info[0] * (int) $info[1] > 50000000 ) {
			return new WP_Error( 'bad_type', __( 'Add PNG, JPEG or WebP pictures.', 'clanbite' ), array( 'status' => 415 ) );
		}
		if ( ! self::available() ) {
			return new WP_Error( 'no_editor', __( 'This server cannot process pictures, so pictures cannot be added. Add a link instead.', 'clanbite' ), array( 'status' => 501 ) );
		}
		list( $mime, $ext ) = self::TYPES[ (int) $info[2] ];
		$folder             = self::folder( $match_id, true, $area );
		if ( '' === $folder ) {
			return new WP_Error( 'no_folder', __( 'The picture could not be saved.', 'clanbite' ), array( 'status' => 500 ) );
		}
		$id     = bin2hex( random_bytes( 16 ) );
		$target = $folder . '/' . $id . '.' . $ext;
		$editor = wp_get_image_editor( $tmp );
		if ( is_wp_error( $editor ) ) {
			return new WP_Error( 'bad_type', __( 'Add PNG, JPEG or WebP pictures.', 'clanbite' ), array( 'status' => 415 ) );
		}
		// Re-encoding the picture drops what the person's camera or phone wrote into it (where it was taken, and when). The Imagick editor
		// keeps its `strip_meta()` protected and strips while it resizes (the `image_strip_meta` filter is on by default), the GD editor
		// never copies metadata, so every picture is resized, even to its own size, and nothing here calls a method that may not be public.
		$long   = max( (int) $info[0], (int) $info[1] );
		$side   = min( $long, self::MAX_SIDE );
		$scale  = $side / max( 1, $long );
		$saved  = null;
		$failed = false;
		try {
			add_filter( 'image_strip_meta', '__return_true', 99 );
			$editor->resize( max( 1, (int) round( (int) $info[0] * $scale ) ), max( 1, (int) round( (int) $info[1] * $scale ) ), false );
			$editor->set_quality( 85 );
			$saved = $editor->save( $target, $mime );
		} catch ( \Throwable $e ) {
			$failed = true;
		} finally {
			remove_filter( 'image_strip_meta', '__return_true', 99 );
		}
		if ( $failed || is_wp_error( $saved ) || ! is_file( $target ) ) {
			return new WP_Error( 'bad_type', __( 'Add PNG, JPEG or WebP pictures.', 'clanbite' ), array( 'status' => 415 ) );
		}

		return array(
			'id'   => $id,
			'name' => mb_substr( $name, 0, 80 ),
			'mime' => $mime,
			'size' => (int) filesize( $target ),
		);
	}

	/**
	 * Delete pictures.
	 *
	 * @param int                                     $match_id Match post ID.
	 * @param array<int, array<string, mixed>|string> $files    Entries as stored (with `id`), or picture IDs.
	 * @param string                                  $area     Folder under uploads. Default `clanbite-evidence`.
	 * @return void
	 */
	public static function delete( int $match_id, array $files, string $area = 'clanbite-evidence' ): void {
		foreach ( $files as $file ) {
			$id = is_array( $file ) ? (string) ( $file['id'] ?? '' ) : (string) $file;
			if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $id ) ) {
				continue;
			}
			$path = self::path( $match_id, $id, $area );
			if ( '' !== $path ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Delete the pictures named in stored evidence data, when the writer is erased.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param array<string, mixed> $data     A stored log entry's data.
	 * @return void
	 */
	public static function delete_from_data( int $match_id, array $data ): void {
		self::delete( $match_id, (array) ( $data['files'] ?? array() ) );
	}

	/**
	 * Drop a deleted match's pictures.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public static function match_deleted( $post_id ): void {
		if ( 'clanbite_match' !== get_post_type( (int) $post_id ) ) {
			return;
		}
		$folder = self::folder( (int) $post_id, false );
		if ( '' === $folder || ! is_dir( $folder ) ) {
			return;
		}
		foreach ( (array) glob( $folder . '/*' ) as $path ) {
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
		// A folder left empty is removed; anything else is left alone.
		@rmdir( $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Only succeeds when empty.
	}

	/**
	 * Send a picture to someone who may see it, or answer 404.
	 *
	 * @return void
	 */
	public static function maybe_serve(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only download; who may see it is checked below.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$match_id = absint( wp_unslash( $_GET[ self::QUERY_VAR ] ) );
		$file_id  = isset( $_GET['file'] ) ? sanitize_key( wp_unslash( $_GET['file'] ) ) : '';
		// phpcs:enable
		$found = null;
		if ( $match_id > 0 && 1 === preg_match( '/^[a-f0-9]{32}$/', $file_id ) && 'clanbite_match' === get_post_type( $match_id ) && is_user_logged_in() ) {
			// One rule decides who sees the evidence, and it is the one the match page uses.
			$view = Result_Rest::view( $match_id, get_current_user_id() );
			foreach ( (array) ( $view['history'] ?? array() ) as $entry ) {
				foreach ( (array) ( $entry['data']['files'] ?? array() ) as $file ) {
					if ( empty( $entry['removed'] ) && ( $file['id'] ?? '' ) === $file_id ) {
						$found = $file;
					}
				}
			}
		}
		$path = null === $found ? '' : self::path( $match_id, $file_id );
		if ( '' === $path || ! is_readable( $path ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		nocache_headers();
		header( 'Content-Type: ' . $found['mime'] );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'Content-Disposition: inline; filename="' . rawurlencode( (string) $found['name'] ) . '"' );
		header( 'Referrer-Policy: no-referrer' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming a stored picture.
		exit;
	}

	/**
	 * Where a picture is kept.
	 *
	 * @param int    $match_id Match post ID.
	 * @param string $id       Picture ID.
	 * @param string $area     Folder under uploads. Default `clanbite-evidence`.
	 * @return string Empty when it is not there.
	 */
	public static function path( int $match_id, string $id, string $area = 'clanbite-evidence' ): string {
		$folder = self::folder( $match_id, false, $area );
		if ( '' === $folder || 1 !== preg_match( '/^[a-f0-9]{32}$/', $id ) ) {
			return '';
		}
		foreach ( self::TYPES as $type ) {
			$path = $folder . '/' . $id . '.' . $type[1];
			if ( is_file( $path ) ) {
				return $path;
			}
		}

		return '';
	}

	/**
	 * A match's folder.
	 *
	 * @param int    $match_id Match post ID (or other owner ID).
	 * @param bool   $create   Make it, and the protection, when missing.
	 * @param string $area     Folder under uploads. Default `clanbite-evidence`.
	 * @return string Empty on failure.
	 */
	public static function folder( int $match_id, bool $create, string $area = 'clanbite-evidence' ): string {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || $match_id < 1 ) {
			return '';
		}
		$root   = trailingslashit( (string) $uploads['basedir'] ) . sanitize_file_name( $area );
		$folder = $root . '/' . $match_id;
		if ( $create && ! is_dir( $folder ) ) {
			wp_mkdir_p( $folder );
		}
		if ( $create && is_dir( $root ) ) {
			if ( ! is_file( $root . '/.htaccess' ) ) {
				file_put_contents( $root . '/.htaccess', "# Clanbite: evidence is private.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Protecting the folder.
			}
			if ( ! is_file( $root . '/index.php' ) ) {
				file_put_contents( $root . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Protecting the folder.
			}
		}

		return is_dir( $folder ) || ! $create ? $folder : '';
	}
}
