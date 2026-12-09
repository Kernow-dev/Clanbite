<?php
/**
 * Live avatars and covers: when a player or team changes their picture, pages that show it update without a reload.
 *
 * Built on `inc/realtime.php`. The signal carries nothing but "the avatar changed"; the page then asks `GET clanbite/v1/media/{type}/{id}/{kind}`
 * for the new address. Avatars and covers are public wherever they are shown, so the channel and the route are open to everyone.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'clanbite_register_realtime_channels',
	static function (): void {
		clanbite_register_realtime_channel(
			'clanbite.profile.{type}.{id}',
			array(
				'label'  => __( 'A player\'s or team\'s picture changed (avatar, cover).', 'clanbite' ),
				'public' => true,
			)
		);
	}
);

/**
 * Signal that a player's or team's avatar or cover changed.
 *
 * @param string $type `player` or `team`.
 * @param int    $id   User or team ID.
 * @param string $kind `avatar` or `cover`.
 * @return void
 */
function clanbite_realtime_media_changed( string $type, int $id, string $kind ): void {
	if ( $id > 0 && function_exists( 'clanbite_realtime_publish' ) ) {
		clanbite_realtime_publish( "clanbite.profile.{$type}.{$id}", $kind, array( 'id' => $id ) );
	}
}
add_action(
	'clanbite_player_avatar_updated',
	static function ( $user_id ): void {
		clanbite_realtime_media_changed( 'player', (int) $user_id, 'avatar' );
	}
);
add_action(
	'clanbite_player_cover_updated',
	static function ( $user_id ): void {
		clanbite_realtime_media_changed( 'player', (int) $user_id, 'cover' );
	}
);
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $clanbite_media_hook ) {
	add_action(
		$clanbite_media_hook,
		static function ( $meta_id, $post_id, $meta_key = '' ): void {
			// A deleted_post_meta call passes the meta IDs as an array; the key is still the third argument.
			if ( 'clanbite_team_avatar_id' === $meta_key ) {
				clanbite_realtime_media_changed( 'team', (int) $post_id, 'avatar' );
			} elseif ( 'clanbite_team_cover_id' === $meta_key ) {
				clanbite_realtime_media_changed( 'team', (int) $post_id, 'cover' );
			}
		},
		10,
		3
	);
}
unset( $clanbite_media_hook );

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'clanbite/v1',
			'/media/(?P<type>player|team)/(?P<id>\d+)/(?P<kind>avatar|cover)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				// An avatar or cover is shown to anyone wherever it appears, so its address is public too.
				'permission_callback' => '__return_true',
				'callback'            => 'clanbite_rest_current_media',
				'args'                => array(
					'size'    => array(
						'type'              => 'string',
						'default'           => 'medium',
						'sanitize_callback' => 'sanitize_key',
					),
					'context' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}
);

/**
 * The current address (and `srcset`) of a player's or team's avatar or cover.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function clanbite_rest_current_media( WP_REST_Request $request ) {
	$type = (string) $request['type'];
	$id   = absint( $request['id'] );
	$kind = (string) $request['kind'];
	$size = in_array( (string) $request['size'], array( 'small', 'medium', 'large' ), true ) ? (string) $request['size'] : 'medium';
	if ( 'player' === $type ? ! get_userdata( $id ) : 'clanbite_team' !== get_post_type( $id ) ) {
		return new WP_Error( 'clanbite_not_found', __( 'Not found.', 'clanbite' ), array( 'status' => 404 ) );
	}

	$url   = '';
	$attrs = array();
	if ( 'avatar' === $kind ) {
		$url = clanbite_get_avatar_url( $type, $id, $size, (string) $request['context'] );
		if ( '' === $url ) {
			$url = clanbite_get_default_avatar_url( $type );
		}
		$attrs = clanbite_avatar_srcset_attributes( $type, $id, $url, $size );
	} elseif ( 'player' === $type && function_exists( 'clanbite_players_get_display_cover' ) ) {
		$url   = (string) clanbite_players_get_display_cover( $id );
		$attrs = clanbite_cover_srcset_attributes( (int) clanbite_players_get_display_cover_id( $id ), $url, (float) clanbite_players_get_display_cover_zoom( $id ) );
	} elseif ( 'team' === $type ) {
		$cover = (int) get_post_meta( $id, 'clanbite_team_cover_id', true );
		$url   = $cover ? (string) wp_get_attachment_image_url( $cover, 'full' ) : '';
		$attrs = $cover ? clanbite_cover_srcset_attributes( $cover, $url ) : array();
	}

	$response = new WP_REST_Response(
		array(
			'url'    => esc_url_raw( $url ),
			'srcset' => (string) ( $attrs['srcset'] ?? '' ),
			'sizes'  => (string) ( $attrs['sizes'] ?? '' ),
		)
	);
	// Picture addresses change when someone uploads; never let a cache keep the old answer.
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}

/**
 * Load the script that swaps pictures when a signal arrives. Cheap to call on every avatar: it does nothing without a realtime transport.
 *
 * @return void
 */
function clanbite_enqueue_live_media(): void {
	static $done = false;
	if ( $done || ! function_exists( 'clanbite_realtime_is_ready' ) || ! clanbite_realtime_is_ready() ) {
		return;
	}
	$done = true;
	clanbite_enqueue_realtime();
	wp_enqueue_script( 'clanbite-live-media' );
}
