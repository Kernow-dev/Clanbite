<?php
/**
 * Sharp avatars: the sizes each avatar offers the browser, and the repair of avatars saved before the sizes existed.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * JPEG and WebP quality for avatars. Avatars are small and looked at closely, and they are made from copies of a photo, so
 * they are compressed less than WordPress compresses other images.
 */
const CLANBITE_AVATAR_QUALITY = 92;

/**
 * Run something that writes avatar images at avatar quality.
 *
 * @since 1.11.0
 *
 * @param callable $work Image work.
 * @return mixed What `$work` returned.
 */
function clanbite_with_avatar_quality( callable $work ) {
	$quality = static function ( $current ) {
		/**
		 * Filters the compression quality of avatar images (1 to 100).
		 *
		 * @since 1.11.0
		 *
		 * @param int $quality Default 92.
		 */
		return max( (int) $current, (int) apply_filters( 'clanbite_avatar_image_quality', CLANBITE_AVATAR_QUALITY ) );
	};
	add_filter( 'wp_editor_set_quality', $quality, 99 );
	try {
		return $work();
	} finally {
		remove_filter( 'wp_editor_set_quality', $quality, 99 );
	}
}

/**
 * The square versions of an avatar, for `srcset`, so a high resolution screen loads enough pixels.
 *
 * @since 1.11.0
 *
 * @param int    $attachment_id Avatar image.
 * @param string $shown_url     Address the avatar is about to use. Nothing is returned when it belongs to another image,
 *                              for example one a filter supplies.
 * @return string Empty when there is nothing to choose between.
 */
function clanbite_get_avatar_srcset( int $attachment_id, string $shown_url ): string {
	$meta = $attachment_id > 0 ? wp_get_attachment_metadata( $attachment_id ) : false;
	$full = $attachment_id > 0 ? (string) wp_get_attachment_url( $attachment_id ) : '';
	if ( ! is_array( $meta ) || '' === $full || '' === $shown_url ) {
		return '';
	}
	$folder = trailingslashit( dirname( $full ) );
	if ( ! str_starts_with( $shown_url, $folder ) ) {
		return '';
	}

	$found = array();
	foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
		if ( ! empty( $size['file'] ) && ! empty( $size['width'] ) && (int) ( $size['height'] ?? 0 ) === (int) ( $size['width'] ?? 0 ) ) {
			$found[ (int) $size['width'] ] = $folder . $size['file'];
		}
	}
	// A square original no bigger than the avatar copy is the sharpest choice.
	$width = (int) ( $meta['width'] ?? 0 );
	if ( 0 < $width && (int) ( $meta['height'] ?? 0 ) === $width && $width <= \Kernowdev\Clanbite\Extensions\Players\Player_Media::AVATAR_SIZE ) {
		$found[ $width ] = $full;
	}
	if ( count( $found ) < 2 ) {
		return '';
	}
	ksort( $found );

	$parts = array();
	foreach ( $found as $pixels => $url ) {
		$parts[] = esc_url_raw( $url ) . ' ' . $pixels . 'w';
	}

	return implode( ', ', $parts );
}

/**
 * `<img>` attributes that let the browser pick a sharp enough version of a player or team avatar.
 *
 * @since 1.11.0
 *
 * @param string $type `player` or `team`.
 * @param int    $id   Player or team.
 * @param string $url  Address the avatar uses by default.
 * @param string $size Avatar size: `small`, `medium` or `large`.
 * @return array<string, string> `srcset` and `sizes`, or nothing.
 */
function clanbite_avatar_srcset_attributes( string $type, int $id, string $url, string $size ): array {
	if ( 'player' === $type && function_exists( 'clanbite_players_get_display_avatar_id' ) ) {
		$attachment_id = (int) clanbite_players_get_display_avatar_id( $id );
	} elseif ( 'team' === $type ) {
		$attachment_id = (int) get_post_meta( $id, 'clanbite_team_avatar_id', true );
	} else {
		return array();
	}
	$srcset = clanbite_get_avatar_srcset( $attachment_id, $url );
	if ( '' === $srcset ) {
		return array();
	}
	// `auto` measures the avatar where the browser supports it; the width after it covers the others.
	$widest = array(
		'small'  => 80,
		'medium' => 128,
		'large'  => 240,
	);

	return array(
		'srcset' => $srcset,
		'sizes'  => 'auto, ' . ( $widest[ $size ] ?? 128 ) . 'px',
	);
}

/**
 * Make the missing sizes of one player's avatar, and cut it again from the original at full quality when possible.
 *
 * The previous cut-out is kept: this runs by itself, and cached pages or earlier messages may still link to it.
 *
 * @since 1.11.0
 *
 * @param int $user_id Player.
 * @return void
 */
function clanbite_rebuild_player_avatar( int $user_id ): void {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$avatar_id = absint( get_user_meta( $user_id, 'clanbite_player_avatar_id', true ) );
	$source_id = absint( get_user_meta( $user_id, 'clanbite_player_avatar_source_id', true ) );
	$media     = \Kernowdev\Clanbite\Extensions\Players\Player_Media::class;

	if ( $source_id > 0 && $source_id !== $avatar_id && $media::source_can_be_cut( $source_id ) ) {
		$focal = $media::editor_state( $user_id )['avatarFocal'];
		$cut   = $media::bake_avatar( $user_id, $source_id, (float) $focal['x'], (float) $focal['y'], (float) $focal['zoom'] );
		if ( ! is_wp_error( $cut ) ) {
			update_user_meta( $user_id, 'clanbite_player_avatar_id', $cut );
			update_user_meta( $user_id, 'clanbite_player_avatar', wp_get_attachment_url( $cut ) );

			return;
		}
	}
	clanbite_make_missing_image_sizes( $avatar_id );
}

/**
 * Make any sizes an image is missing, when it is small enough to open safely.
 *
 * @since 1.11.0
 *
 * @param int $attachment_id Image.
 * @return void
 */
function clanbite_make_missing_image_sizes( int $attachment_id ): void {
	$meta = $attachment_id > 0 ? wp_get_attachment_metadata( $attachment_id ) : false;
	if ( ! is_array( $meta ) || (int) ( $meta['width'] ?? 0 ) * (int) ( $meta['height'] ?? 0 ) > clanbite_image_server_max_pixels() ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	clanbite_with_avatar_quality( static fn() => wp_update_image_subsizes( $attachment_id ) );
}

/**
 * Repair avatars a few at a time in the background, until all have been done.
 *
 * @since 1.11.0
 *
 * @return void
 */
function clanbite_rebuild_avatar_sizes_batch(): void {
	global $wpdb;
	$done = 'clanbite_image_sizes_rebuilt';

	// A cursor moves forward by ID, so every batch costs the same however many accounts or teams there are. Looking for "not done yet"
	// instead rereads everything already done, and gets slower with every batch.
	$user_cursor = (int) get_option( 'clanbite_image_sizes_user_cursor', 0 );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-off background repair, a bounded range read.
	$players = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE user_id > %d AND meta_key = %s ORDER BY user_id ASC LIMIT 10", $user_cursor, 'clanbite_player_avatar_id' ) ) );
	foreach ( $players as $user_id ) {
		$user_cursor = max( $user_cursor, $user_id );
		if ( metadata_exists( 'user', $user_id, $done ) ) {
			continue;
		}
		// Marked first, so one image that fails cannot stop the rest.
		update_user_meta( $user_id, $done, 1 );
		clanbite_rebuild_player_avatar( $user_id );
	}
	if ( array() !== $players ) {
		update_option( 'clanbite_image_sizes_user_cursor', $user_cursor, false );
	}

	$team_cursor = (int) get_option( 'clanbite_image_sizes_team_cursor', 0 );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-off background repair, a bounded range read.
	$teams = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_type = %s AND post_status NOT IN ('trash', 'auto-draft') ORDER BY ID ASC LIMIT 10", $team_cursor, 'clanbite_team' ) ) );
	foreach ( $teams as $team_id ) {
		$team_cursor = max( $team_cursor, $team_id );
		if ( metadata_exists( 'post', $team_id, $done ) ) {
			continue;
		}
		update_post_meta( $team_id, $done, 1 );
		clanbite_make_missing_image_sizes( absint( get_post_meta( $team_id, 'clanbite_team_avatar_id', true ) ) );
	}
	if ( array() !== $teams ) {
		update_option( 'clanbite_image_sizes_team_cursor', $team_cursor, false );
	}

	if ( ( array() !== $players || array() !== $teams ) && ! wp_next_scheduled( 'clanbite_rebuild_avatar_sizes' ) ) {
		wp_schedule_single_event( time() + 30, 'clanbite_rebuild_avatar_sizes' );
	}
}
add_action( 'clanbite_rebuild_avatar_sizes', 'clanbite_rebuild_avatar_sizes_batch' );
