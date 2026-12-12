<?php
/**
 * A member's Steam games as shown on the site: matched to game pages, with the right picture.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches\Games;

/**
 * Turns stored rows into what a block shows. A game is matched to a page on this site by its Steam app number (set in the game editor) and, failing
 * that, by an exact title. The site's own picture always wins; what appears when a game has no page or no picture is the owner's choice.
 *
 * @since 1.15.0
 */
final class Library {

	/**
	 * Matches already looked up in this request, keyed by app ID and name.
	 *
	 * @var array<string, array<string, mixed>|null>
	 */
	private static array $matches = array();

	/**
	 * Hook registration: a changed game page forgets the matches looked up before it.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		foreach ( array( 'save_post_clanbite_game', 'deleted_post', 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'forget_matches' ) );
		}
	}

	/**
	 * Forget the matches looked up so far.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function forget_matches(): void {
		self::$matches = array();
	}

	/**
	 * Games to show for a member, for the person looking.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $user_id   Member.
	 * @param int    $viewer_id Person looking.
	 * @param string $sort      `recent`, `played` or `name`.
	 * @param int    $limit     Most games to return.
	 * @return array<int, array<string, mixed>> Empty when the viewer may not see the member's games.
	 */
	public static function games( int $user_id, int $viewer_id, string $sort = 'recent', int $limit = 12 ): array {
		if ( ! Visibility::can_see( $user_id, 'games', $viewer_id ) ) {
			return array();
		}
		global $wpdb;
		$order = array(
			'name'   => 'name ASC',
			'played' => 'playtime_forever DESC, name ASC',
			'recent' => 'playtime_2weeks DESC, last_played DESC, name ASC',
		);
		// Only ever one of the fixed orders above; the escaping is for the checker and costs nothing.
		$by    = sanitize_sql_orderby( $order[ $sort ] ?? $order['recent'] );
		$by    = false === $by ? 'name ASC' : $by;
		$games = esc_sql( Schema::games_table() );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Our own table; the order comes from a fixed list.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare( "SELECT appid, name, playtime_forever, playtime_2weeks, last_played FROM {$games} WHERE user_id = %d ORDER BY {$by} LIMIT %d", $user_id, max( 1, min( 100, $limit ) ) ),
			ARRAY_A
		);
		// phpcs:enable
		$show_time = Visibility::can_see( $user_id, 'playtime', $viewer_id );
		$out       = array();
		foreach ( $rows as $row ) {
			$game  = self::present( (int) $row['appid'], (string) $row['name'] );
			$out[] = $game + array(
				'hours'        => $show_time ? round( (int) $row['playtime_forever'] / 60, 1 ) : null,
				'recent_hours' => $show_time ? round( (int) $row['playtime_2weeks'] / 60, 1 ) : null,
			);
		}

		return $out;
	}

	/**
	 * One game as the site shows it.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $appid Steam app ID.
	 * @param string $name  Steam's name for it.
	 * @return array<string, mixed> `appid`, `name`, `url` (this site's game page, or empty), `image` (address, or empty), `matched`, `steam_image`.
	 */
	public static function present( int $appid, string $name ): array {
		$page = self::match( $appid, $name );
		$url  = '';
		$img  = '';
		$text = $name;
		if ( null !== $page ) {
			$text = '' !== (string) $page['name'] ? (string) $page['name'] : $name;
			$url  = (string) $page['url'];
			$img  = Games::image_url( $page, 'medium' );
		}
		$steam_image = false;
		if ( '' === $img && 'steam' === (string) \clanbite_steam_setting( 'image_fallback', 'placeholder' ) ) {
			$img         = self::steam_image_url( $appid );
			$steam_image = true;
		}
		/**
		 * Filters a Steam game as shown on the site, after it was matched to a game page and its picture chosen.
		 *
		 * @since 1.15.0
		 *
		 * @param array<string, mixed> $game  `appid`, `name`, `url`, `image`, `matched`, `steam_image`.
		 * @param array<string, mixed>|null $page The matching game page, or null.
		 */
		return (array) apply_filters(
			'clanbite_steam_game',
			array(
				'appid'       => $appid,
				'name'        => $text,
				'url'         => $url,
				'image'       => $img,
				'matched'     => null !== $page,
				'steam_image' => $steam_image,
			),
			$page
		);
	}

	/**
	 * The site's game page for a Steam game.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $appid Steam app ID.
	 * @param string $name  Steam's name for it.
	 * @return array<string, mixed>|null
	 */
	public static function match( int $appid, string $name ): ?array {
		$key = $appid . '|' . $name;
		if ( array_key_exists( $key, self::$matches ) ) {
			return self::$matches[ $key ];
		}
		$page = null;
		if ( class_exists( Games::class ) ) {
			$page = Games::find_by_steam_appid( $appid );
			if ( null === $page && '' !== trim( $name ) ) {
				$page = Games::find_by_name( self::tidy( $name ) );
			}
		}
		self::$matches[ $key ] = $page;

		return $page;
	}

	/**
	 * A title without trademark signs, so "Counter-Strike® 2" still finds "Counter-Strike 2".
	 *
	 * @param string $name Title.
	 * @return string
	 */
	private static function tidy( string $name ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', str_replace( array( '®', '™', '©' ), '', $name ) ) );
	}

	/**
	 * Steam's own picture for a game (only used when the owner chose that in settings).
	 *
	 * @since 1.15.0
	 *
	 * @param int $appid Steam app ID.
	 * @return string
	 */
	public static function steam_image_url( int $appid ): string {
		/**
		 * Filters the address of Steam's picture for a game, which is only used when the owner chose "Steam's picture" for games without one of their own.
		 *
		 * @since 1.15.0
		 *
		 * @param string $url   Address.
		 * @param int    $appid Steam app ID.
		 */
		return (string) apply_filters( 'clanbite_steam_image_url', 'https://cdn.cloudflare.steamstatic.com/steam/apps/' . $appid . '/header.jpg', $appid );
	}

	/**
	 * A member's Steam name, level and link, for the person looking.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id   Member.
	 * @param int $viewer_id Person looking.
	 * @return array<string, mixed>|null `persona`, `url`, `level` or null when the viewer may not see it.
	 */
	public static function profile( int $user_id, int $viewer_id ): ?array {
		if ( ! Visibility::can_see( $user_id, 'profile', $viewer_id ) ) {
			return null;
		}
		$profile = get_user_meta( $user_id, 'clanbite_steam_profile', true );
		if ( ! is_array( $profile ) || empty( $profile['persona'] ) ) {
			return null;
		}

		return array(
			'persona' => (string) $profile['persona'],
			'url'     => (string) ( $profile['url'] ?? '' ),
			'level'   => isset( $profile['level'] ) ? (int) $profile['level'] : null,
		);
	}

	/**
	 * A member's achievements per game, for the person looking.
	 *
	 * Only what the background sync already stored: nothing here asks Steam.
	 *
	 * @since 1.15.0
	 *
	 * @param int  $user_id    Member.
	 * @param int  $viewer_id  Person looking.
	 * @param int  $games      Most games to return.
	 * @param int  $recent     Most recent unlocks to name per game.
	 * @param bool $with_stats Whether to include the member's own numbers for each game.
	 * @return array<int, array<string, mixed>> Empty when the viewer may not see achievements.
	 */
	public static function achievements( int $user_id, int $viewer_id, int $games = 4, int $recent = 3, bool $with_stats = false ): array {
		if ( ! Visibility::can_see( $user_id, 'achievements', $viewer_id ) ) {
			return array();
		}
		global $wpdb;
		$ach = esc_sql( Schema::achievements_table() );
		$gm  = esc_sql( Schema::games_table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own tables; names come from the prefix.
		$rows = (array) $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; the name is built from the site prefix.
			$wpdb->prepare( "SELECT a.appid, COUNT(*) AS unlocked, MAX(a.unlocked_at) AS latest, g.name, g.stats FROM {$ach} a LEFT JOIN {$gm} g ON g.user_id = a.user_id AND g.appid = a.appid WHERE a.user_id = %d GROUP BY a.appid, g.name, g.stats ORDER BY latest DESC LIMIT %d", $user_id, max( 1, min( 20, $games ) ) ),
			ARRAY_A
		);
		$out = array();
		foreach ( $rows as $row ) {
			$appid  = (int) $row['appid'];
			$schema = Api::schema( $appid );
			$names  = is_array( $schema ) ? $schema['names'] : array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
			$latest = (array) $wpdb->get_col(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; the name is built from the site prefix.
				$wpdb->prepare( "SELECT api_name FROM {$ach} WHERE user_id = %d AND appid = %d ORDER BY unlocked_at DESC LIMIT %d", $user_id, $appid, max( 0, min( 10, $recent ) ) )
			);
			$stats = array();
			if ( $with_stats && ! empty( $row['stats'] ) ) {
				$decoded = json_decode( (string) $row['stats'], true );
				$stats   = is_array( $decoded ) ? $decoded : array();
			}
			$out[] = self::present( $appid, (string) $row['name'] ) + array(
				'unlocked' => (int) $row['unlocked'],
				'total'    => is_array( $schema ) ? (int) $schema['total'] : 0,
				'recent'   => array_values( array_filter( array_map( static fn( $api ): string => (string) ( $names[ $api ] ?? '' ), $latest ) ) ),
				'stats'    => $stats,
			);
		}

		return $out;
	}

	/**
	 * The members here who are a member's Steam friends, for the person looking.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id   Member.
	 * @param int $viewer_id Person looking.
	 * @return array<int, int> User IDs.
	 */
	public static function friends_here( int $user_id, int $viewer_id ): array {
		if ( ! Visibility::can_see( $user_id, 'friends', $viewer_id ) ) {
			return array();
		}
		$ids = get_user_meta( $user_id, 'clanbite_steam_friend_users', true );

		return is_array( $ids ) ? array_values( array_filter( array_map( 'intval', $ids ) ) ) : array();
	}

	/**
	 * Members who play a game (by Steam app number), for the person looking.
	 *
	 * @since 1.15.0
	 *
	 * @param int $appid     Steam app ID.
	 * @param int $viewer_id Person looking.
	 * @return array<int, int> User IDs, most hours first (members who keep their games or hours private are left out).
	 */
	public static function players_of( int $appid, int $viewer_id ): array {
		if ( $appid < 1 || ! \clanbite_steam_connected() ) {
			return array();
		}
		global $wpdb;
		$games = esc_sql( Schema::games_table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$ids = (array) $wpdb->get_col(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; the name is built from the site prefix.
			$wpdb->prepare( "SELECT user_id FROM {$games} WHERE appid = %d ORDER BY playtime_forever DESC LIMIT 500", $appid )
		);

		return array_values( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => Visibility::can_see( $id, 'games', $viewer_id ) ) );
	}

	/**
	 * What Steam says a member is playing right now, for the person looking.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id   Member.
	 * @param int $viewer_id Person looking.
	 * @return array<string, mixed>|null `name`, `url`, `image` or null.
	 */
	public static function playing_now( int $user_id, int $viewer_id ): ?array {
		if ( ! Visibility::can_see( $user_id, 'status', $viewer_id ) ) {
			return null;
		}
		$profile = get_user_meta( $user_id, 'clanbite_steam_profile', true );
		if ( ! is_array( $profile ) || empty( $profile['playing'] ) || time() - (int) get_user_meta( $user_id, 'clanbite_steam_presence_at', true ) > 20 * MINUTE_IN_SECONDS && time() - (int) get_user_meta( $user_id, 'clanbite_steam_synced_at', true ) > 20 * MINUTE_IN_SECONDS ) {
			return null;
		}

		return self::present( (int) ( $profile['playing_id'] ?? 0 ), (string) $profile['playing'] );
	}
}
