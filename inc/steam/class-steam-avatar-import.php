<?php
/**
 * Copying a Steam profile picture into the Clanbite avatar, once, when a member registers.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Runs only for a member created by signing in with Steam: never on a later sign-in, when linking an existing account, or during a
 * sync, and never over a picture the member already has. The download is limited to Steam's own avatar hosts, to small images and to
 * real image types; any failure leaves the default avatar and is not retried.
 *
 * @since 1.15.0
 */
final class Avatar_Import {

	/**
	 * Hosts Steam serves avatars from.
	 *
	 * @since 1.15.0
	 *
	 * @return array<int, string> Regular expressions for the host.
	 */
	public static function allowed_hosts(): array {
		/**
		 * Filters which hosts a Steam avatar may be downloaded from (regular expressions matched against the whole host name).
		 *
		 * @since 1.15.0
		 *
		 * @param array<int, string> $patterns Host patterns.
		 */
		return (array) apply_filters(
			'clanbite_steam_avatar_hosts',
			array( '#^avatars(\.[a-z0-9-]+)?\.steamstatic\.com$#', '#^steamcdn-a\.akamaihd\.net$#', '#^avatars\.[a-z0-9-]+\.steamstatic\.com$#' )
		);
	}

	/**
	 * Copy the picture as the member's avatar.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $user_id Newly registered member.
	 * @param string $url     Steam's `avatarfull` address.
	 * @return int|\WP_Error|null Attachment ID, an error, or null when nothing was to be done.
	 */
	public static function import( int $user_id, string $url ) {
		if ( ! \clanbite_steam_setting( 'import_avatar', true ) || $user_id < 1 || '' === $url ) {
			return null;
		}
		// Once and only once, even if the download fails.
		if ( get_user_meta( $user_id, 'clanbite_steam_avatar_imported', true ) || get_user_meta( $user_id, 'clanbite_player_avatar_id', true ) ) {
			return null;
		}
		update_user_meta( $user_id, 'clanbite_steam_avatar_imported', 1 );

		$parts = wp_parse_url( $url );
		$host  = is_array( $parts ) ? strtolower( (string) ( $parts['host'] ?? '' ) ) : '';
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || '' === $host || ! self::host_allowed( $host ) ) {
			return new \WP_Error( 'clanbite_steam_avatar_host', 'avatar host not allowed' );
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => MB_IN_BYTES,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'clanbite_steam_avatar_fetch', 'avatar download failed' );
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( '' === $body || strlen( $body ) >= MB_IN_BYTES ) {
			return new \WP_Error( 'clanbite_steam_avatar_size', 'avatar too large' );
		}

		return self::save( $user_id, $body );
	}

	/**
	 * Whether a host is one of Steam's avatar hosts.
	 *
	 * @param string $host Lower-case host name.
	 * @return bool
	 */
	private static function host_allowed( string $host ): bool {
		foreach ( self::allowed_hosts() as $pattern ) {
			if ( is_string( $pattern ) && 1 === preg_match( $pattern, $host ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Store image bytes as the member's avatar, the way an upload from player settings is stored.
	 *
	 * @param int    $user_id Member.
	 * @param string $bytes   Image data.
	 * @return int|\WP_Error Attachment ID.
	 */
	private static function save( int $user_id, string $bytes ) {
		if ( function_exists( 'clanbite_require_wp_admin_media_includes' ) ) {
			\clanbite_require_wp_admin_media_includes();
		} else {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$tmp = wp_tempnam( 'steam-avatar' );
		if ( ! $tmp ) {
			return new \WP_Error( 'clanbite_steam_avatar_tmp', 'no temporary file' );
		}
		file_put_contents( $tmp, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file inside the uploads handling, removed below.
		$info  = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken file is refused just below.
		$types = array(
			IMAGETYPE_JPEG => 'jpg',
			IMAGETYPE_PNG  => 'png',
			IMAGETYPE_GIF  => 'gif',
			IMAGETYPE_WEBP => 'webp',
		);
		if ( ! is_array( $info ) || ! isset( $types[ $info[2] ] ) || $info[0] > 2048 || $info[1] > 2048 || $info[0] < 16 ) {
			wp_delete_file( $tmp );
			return new \WP_Error( 'clanbite_steam_avatar_type', 'not a usable image' );
		}

		$subdir     = 'clanbite/players/' . $user_id;
		$final_name = 'avatar-' . gmdate( 'YmdHis' ) . '.' . $types[ $info[2] ];
		$dir_cb     = static function ( array $dirs ) use ( $subdir ): array {
			$dirs['subdir'] = '/' . $subdir;
			$dirs['path']   = $dirs['basedir'] . $dirs['subdir'];
			$dirs['url']    = $dirs['baseurl'] . $dirs['subdir'];
			return $dirs;
		};
		add_filter( 'upload_dir', $dir_cb );
		$attachment = media_handle_sideload(
			array(
				'name'     => $final_name,
				'tmp_name' => $tmp,
			),
			0
		);
		remove_filter( 'upload_dir', $dir_cb );
		if ( is_wp_error( $attachment ) ) {
			wp_delete_file( $tmp );
			return $attachment;
		}
		$attachment = (int) $attachment;
		if ( defined( 'CLANBITE_ATTACHMENT_HIDE_FROM_LIBRARY' ) ) {
			update_post_meta( $attachment, CLANBITE_ATTACHMENT_HIDE_FROM_LIBRARY, '1' );
		}
		update_user_meta( $user_id, 'clanbite_player_avatar_id', $attachment );
		update_user_meta( $user_id, 'clanbite_player_avatar', wp_get_attachment_url( $attachment ) );
		if ( class_exists( \Kernowdev\Clanbite\Extensions\Players\Player_Media::class ) ) {
			\Kernowdev\Clanbite\Extensions\Players\Player_Media::register_new_avatar_source( $user_id, $attachment );
		}

		// Same action as an upload from player settings, so Ranks, Awards and live avatars react.
		do_action( 'clanbite_player_avatar_updated', $user_id, $attachment );

		return $attachment;
	}
}
