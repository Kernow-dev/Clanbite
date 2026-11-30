<?php
/**
 * Who is online, as far as each player is willing to show it.
 *
 * A signed-in player's last page view is kept in user meta, written at most once every five minutes. Anything that shows who
 * is online must go through {@see clanbite_players_get_online_ids()}, which applies each player's choice.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * User meta: when the player last viewed a page (Unix time).
 *
 * @since 1.10.0
 */
const CLANBITE_LAST_ACTIVE_META = 'clanbite_last_active';

/**
 * User meta: who may see that the player is online (`everyone`, `members`, `friends` or `only_me`).
 *
 * @since 1.10.0
 */
const CLANBITE_ONLINE_VISIBILITY_META = 'clanbite_online_visibility';

/**
 * Note that the signed-in player is here.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_players_touch_last_active(): void {
	$user_id = get_current_user_id();
	if ( $user_id < 1 ) {
		return;
	}
	// The meta is already cached with the user, so a request inside the five minutes costs no query.
	if ( time() - (int) get_user_meta( $user_id, CLANBITE_LAST_ACTIVE_META, true ) >= 5 * MINUTE_IN_SECONDS ) {
		update_user_meta( $user_id, CLANBITE_LAST_ACTIVE_META, time() );
	}
}
add_action( 'template_redirect', 'clanbite_players_touch_last_active' );

/**
 * A player who signs out is no longer online.
 *
 * @since 1.10.0
 *
 * @param int $user_id Player.
 * @return void
 */
function clanbite_players_forget_last_active( $user_id ): void {
	delete_user_meta( (int) $user_id, CLANBITE_LAST_ACTIVE_META );
}
add_action( 'wp_logout', 'clanbite_players_forget_last_active' );

/**
 * Who may see that a player is online.
 *
 * @since 1.10.0
 *
 * @param int $user_id Player.
 * @return string `everyone`, `members`, `friends` or `only_me`.
 */
function clanbite_players_get_online_visibility( int $user_id ): string {
	$stored = (string) get_user_meta( $user_id, CLANBITE_ONLINE_VISIBILITY_META, true );

	if ( ! in_array( $stored, array( 'everyone', 'members', 'friends', 'only_me' ), true ) ) {
		/**
		 * Filters who may see that a player who has not chosen is online.
		 *
		 * @since 1.10.0
		 *
		 * @param string $visibility Default `friends`, or `members` on a site without friendships.
		 * @param int    $user_id    Player.
		 */
		$stored = (string) apply_filters( 'clanbite_players_online_default_visibility', clanbite_players_friends_available() ? 'friends' : 'members', $user_id );
	}

	return $stored;
}

/**
 * The players who are online and let this viewer know it, most recently seen first.
 *
 * @since 1.10.0
 *
 * @param int        $viewer_id Person looking (0 when signed out).
 * @param int        $minutes   Seen within this many minutes (5–1440, default 15).
 * @param int[]|null $among     Only these players; null for everyone.
 * @return int[] User IDs (at most 500). The viewer is not included.
 */
function clanbite_players_get_online_ids( int $viewer_id, int $minutes = 15, ?array $among = null ): array {
	if ( null !== $among ) {
		$among = array_values( array_filter( array_map( 'absint', $among ) ) );
		if ( array() === $among ) {
			return array();
		}
	}
	// The stored time is up to five minutes old, so a shorter window would miss people who are still here.
	$since = time() - max( 5, min( 1440, $minutes ) ) * MINUTE_IN_SECONDS;
	$args  = array(
		'fields'     => 'ID',
		'number'     => 2000,
		'meta_key'   => CLANBITE_LAST_ACTIVE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Recently active players.
		'orderby'    => 'meta_value_num',
		'order'      => 'DESC',
		'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Recently active players.
			array(
				'key'     => CLANBITE_LAST_ACTIVE_META,
				'value'   => $since,
				'compare' => '>=',
				'type'    => 'NUMERIC',
			),
		),
	);
	if ( null !== $among ) {
		$args['include'] = $among;
	}

	$online = array();
	foreach ( array_map( 'intval', get_users( $args ) ) as $user_id ) {
		if ( $user_id !== $viewer_id && clanbite_players_viewer_in_audience( clanbite_players_get_online_visibility( $user_id ), $user_id, $viewer_id ) ) {
			$online[] = $user_id;
			if ( count( $online ) >= 500 ) {
				break;
			}
		}
	}

	return $online;
}

/**
 * Register the "Players online" list and number.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_register_presence_sources(): void {
	clanbite_register_list_source(
		'online-players',
		array(
			'type'        => 'player',
			'label'       => __( 'Players online', 'clanbite' ),
			'description' => __( 'Signed-in players seen recently who let the visitor know they are online.', 'clanbite' ),
			'ordered'     => true,
			'can_view'    => static fn(): bool => clanbite_list_can_view_all_players(),
			'ids'         => static fn( array $context ): array => clanbite_players_get_online_ids( (int) $context['viewer_id'] ),
			'variation'   => array(
				'name'        => 'online-players',
				'title'       => __( 'Players online', 'clanbite' ),
				'description' => __( 'Who is around right now.', 'clanbite' ),
				'attributes'  => array(
					'source'     => 'online-players',
					'layout'     => 'stack',
					'perPage'    => 12,
					'avatarSize' => 'small',
					'emptyText'  => __( 'Nobody to show right now.', 'clanbite' ),
				),
			),
		)
	);
}
add_action( 'clanbite_register_list_sources', 'clanbite_register_presence_sources' );
