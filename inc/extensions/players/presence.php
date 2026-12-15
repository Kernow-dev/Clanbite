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
		// Pages already open show the dot at once, and keep it for as long as this visit counts.
		clanbite_players_signal_presence( $user_id, 'online' );
	}
}
add_action( 'template_redirect', 'clanbite_players_touch_last_active' );

/**
 * Keep the indexed presence table in step with the player's last-active meta, whoever writes it (this plugin, another plugin or a test).
 *
 * @since 1.15.1
 *
 * @param int|int[] $meta_id    Meta row (unused).
 * @param int       $user_id    Player.
 * @param string    $meta_key   Meta key.
 * @param mixed     $meta_value New value.
 * @return void
 */
function clanbite_players_sync_presence( $meta_id, $user_id, $meta_key, $meta_value ): void {
	if ( CLANBITE_LAST_ACTIVE_META === $meta_key ) {
		\Kernowdev\Clanbite\Presence::touch( (int) $user_id, (int) $meta_value );
	}
}
add_action( 'added_user_meta', 'clanbite_players_sync_presence', 10, 4 );
add_action( 'updated_user_meta', 'clanbite_players_sync_presence', 10, 4 );

/**
 * Remove a player from the presence table when their last-active meta is deleted.
 *
 * @since 1.15.1
 *
 * @param string[]|int[] $meta_ids  Deleted meta rows (unused).
 * @param int            $user_id   Player.
 * @param string         $meta_key  Meta key.
 * @return void
 */
function clanbite_players_unsync_presence( $meta_ids, $user_id, $meta_key ): void {
	if ( CLANBITE_LAST_ACTIVE_META === $meta_key ) {
		\Kernowdev\Clanbite\Presence::forget( (int) $user_id );
	}
}
add_action( 'deleted_user_meta', 'clanbite_players_unsync_presence', 10, 3 );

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
	clanbite_players_signal_presence( (int) $user_id, 'offline' );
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
	// The indexed table answers when it covers the window; otherwise (just after an upgrade) the meta query below does.
	$from_table = \Kernowdev\Clanbite\Presence::recent_ids( $since, 2000, $among );
	$args       = array(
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
	foreach ( null !== $from_table ? $from_table : array_map( 'intval', get_users( $args ) ) as $user_id ) {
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
 * How avatars show that a player is online, as chosen by the site owner.
 *
 * @since 1.11.0
 *
 * @return string `dot`, `ring` (inside the frame), `outer` (around the avatar) or `off`.
 */
function clanbite_players_online_indicator_style(): string {
	$settings = get_option( 'clanbite_players_settings', array() );
	$style    = is_array( $settings ) ? (string) ( $settings['player_online_indicator'] ?? 'dot' ) : 'dot';

	/**
	 * Filters how avatars show that a player is online.
	 *
	 * @since 1.11.0
	 *
	 * @param string $style `dot` (top right), `ring` (a ring inside the frame), `outer` (a ring around the avatar) or `off`.
	 */
	$style = (string) apply_filters( 'clanbite_players_online_indicator_style', $style );

	return in_array( $style, array( 'dot', 'ring', 'outer', 'off' ), true ) ? $style : 'off';
}

/**
 * Whether a player's avatar may show this viewer that the player is online.
 *
 * The player's own choice ("Who can see when you are online") decides. "Only me" turns the indicator off for everyone,
 * the player included.
 *
 * @since 1.11.0
 *
 * @param int      $user_id   Player.
 * @param int|null $viewer_id Person looking (0 when signed out). Default: the current user.
 * @return bool
 */
function clanbite_players_is_online_to( int $user_id, ?int $viewer_id = null ): bool {
	if ( $user_id < 1 ) {
		return false;
	}
	$viewer_id = null === $viewer_id ? get_current_user_id() : $viewer_id;

	/**
	 * Filters how recently a player must have been seen to show as online on avatars.
	 *
	 * The time of a visit is saved at most every five minutes, so values under 5 are raised to 5.
	 *
	 * @since 1.11.0
	 *
	 * @param int $minutes Default 15.
	 */
	$minutes = max( 5, (int) apply_filters( 'clanbite_players_online_window', 15 ) );

	// The time is cached with the user, and a feed full of people who are away costs nothing more.
	$online = (int) get_user_meta( $user_id, CLANBITE_LAST_ACTIVE_META, true ) >= time() - $minutes * MINUTE_IN_SECONDS;
	if ( $online ) {
		static $audiences = array();
		$visibility       = clanbite_players_get_online_visibility( $user_id );
		$key              = "{$user_id}:{$viewer_id}:{$visibility}";
		if ( ! isset( $audiences[ $key ] ) ) {
			$audiences[ $key ] = 'only_me' !== $visibility && clanbite_players_viewer_in_audience( $visibility, $user_id, $viewer_id );
		}
		$online = $audiences[ $key ];
	}

	/**
	 * Filters whether a player shows as online to a viewer.
	 *
	 * @since 1.11.0
	 *
	 * @param bool $online    Result of the last visit and the player's privacy choice.
	 * @param int  $user_id   Player.
	 * @param int  $viewer_id Person looking (0 when signed out).
	 */
	return (bool) apply_filters( 'clanbite_players_is_online_to', $online, $user_id, $viewer_id );
}

/**
 * Whether one avatar shows the online indicator.
 *
 * @since 1.11.0
 *
 * @param array<string, mixed> $args    Avatar arguments (`type`, `context`, `viewer_id`, `show_online`, …).
 * @param int                  $user_id Player.
 * @return bool
 */
function clanbite_avatar_shows_online( array $args, int $user_id ): bool {
	if ( 'player' !== ( $args['type'] ?? '' ) || false === ( $args['show_online'] ?? null ) || 'off' === clanbite_players_online_indicator_style() ) {
		return false;
	}
	// The viewer's own menu would always say they are online.
	if ( null === ( $args['show_online'] ?? null ) && 'user_nav' === ( $args['context'] ?? '' ) ) {
		return false;
	}

	return clanbite_players_is_online_to( $user_id, (int) ( $args['viewer_id'] ?? get_current_user_id() ) );
}

/**
 * Whether one avatar carries the parts of the online indicator, so it can switch on and off while the page is open.
 *
 * Unlike {@see clanbite_avatar_shows_online()} this does not depend on the player being online right now.
 *
 * @since 1.14.0
 *
 * @param array<string, mixed> $args    Avatar arguments.
 * @param int                  $user_id Player.
 * @return bool
 */
function clanbite_avatar_can_track_online( array $args, int $user_id ): bool {
	if ( 'player' !== ( $args['type'] ?? '' ) || false === ( $args['show_online'] ?? null ) ) {
		return false;
	}
	// The viewer's own menu would always say they are online.
	if ( null === ( $args['show_online'] ?? null ) && 'user_nav' === ( $args['context'] ?? '' ) ) {
		return false;
	}

	return clanbite_players_online_trackable( $user_id, (int) ( $args['viewer_id'] ?? get_current_user_id() ) );
}

/**
 * Tell live-updating avatars (feed and forums) whether each author is online.
 *
 * Add-ons send authors to the browser with an `avatar_badge` object, which their avatars read.
 *
 * @since 1.11.0
 *
 * @param mixed $payload Author data.
 * @param int   $user_id Author.
 * @return mixed
 */
function clanbite_players_add_online_to_author( $payload, $user_id ) {
	if ( ! is_array( $payload ) ) {
		return $payload;
	}
	$badge              = isset( $payload['avatar_badge'] ) && is_array( $payload['avatar_badge'] ) ? $payload['avatar_badge'] : array();
	$badge['is_online'] = clanbite_avatar_shows_online( array( 'type' => 'player' ), (int) $user_id );
	// With nothing else to show, the ring and badge stay hidden.
	$payload['avatar_badge'] = $badge + array(
		'hide_ring'  => true,
		'hide_badge' => true,
	);

	return $payload;
}
// After Ranks, which replaces the badge object.
add_filter( 'clanbite_social_kit_rest_author', 'clanbite_players_add_online_to_author', 50, 2 );
add_filter( 'clanbite_forums_rest_author', 'clanbite_players_add_online_to_author', 50, 2 );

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

/**
 * How many seconds a visit counts as being online (the same window avatars use).
 *
 * @since 1.14.0
 *
 * @return int
 */
function clanbite_players_online_window_seconds(): int {
	// phpcs:ignore WordPress.NamingConventions.ValidHookName -- Documented where it is first applied, in clanbite_players_is_online_to().
	return max( 5, (int) apply_filters( 'clanbite_players_online_window', 15 ) ) * MINUTE_IN_SECONDS;
}

/**
 * Whether this viewer may be told when a player comes online or goes offline: the indicator is on, and the player's own choice
 * ("Who can see when you are online") includes the viewer. It says nothing about whether the player is online right now.
 *
 * @since 1.14.0
 *
 * @param int      $user_id   Player.
 * @param int|null $viewer_id Person looking (0 when signed out). Default: the current user.
 * @return bool
 */
function clanbite_players_online_trackable( int $user_id, ?int $viewer_id = null ): bool {
	if ( $user_id < 1 || 'off' === clanbite_players_online_indicator_style() ) {
		return false;
	}
	$viewer_id  = null === $viewer_id ? get_current_user_id() : $viewer_id;
	$visibility = clanbite_players_get_online_visibility( $user_id );

	return 'only_me' !== $visibility && clanbite_players_viewer_in_audience( $visibility, $user_id, $viewer_id );
}

/**
 * Tell the people who may see it that a player came online or went offline (Clanbite realtime).
 *
 * Only members of the player's chosen audience may listen to the channel, and nothing is sent for "only me".
 *
 * @since 1.14.0
 *
 * @param int    $user_id Player.
 * @param string $event   `online` or `offline`.
 * @return void
 */
function clanbite_players_signal_presence( int $user_id, string $event ): void {
	if ( ! function_exists( 'clanbite_realtime_publish' ) || 'only_me' === clanbite_players_get_online_visibility( $user_id ) || 'off' === clanbite_players_online_indicator_style() ) {
		return;
	}
	clanbite_realtime_publish( 'clanbite.presence.' . $user_id, $event, array( 'ttl' => 'online' === $event ? clanbite_players_online_window_seconds() : 0 ) );
}

add_action(
	'clanbite_register_realtime_channels',
	static function (): void {
		clanbite_register_realtime_channel(
			'clanbite.presence.{user_id}',
			array(
				'label'     => __( 'A player came online or went offline (only for people the player lets see it).', 'clanbite' ),
				'authorize' => static fn( int $viewer_id, array $params ): bool => clanbite_players_online_trackable( absint( $params['user_id'] ?? 0 ), $viewer_id ),
			)
		);
	}
);
