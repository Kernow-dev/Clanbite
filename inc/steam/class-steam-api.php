<?php
/**
 * Calls to the Steam Web API.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * The only place that talks to `api.steampowered.com`. Nothing is sent unless the owner has agreed (`clanbite_steam_connected()`) and
 * entered a key; calls are counted against a daily budget so a busy site never exceeds Steam's limit.
 *
 * @since 1.15.0
 */
final class Api {

	private const HOST = 'https://api.steampowered.com/';

	/**
	 * Whether a call may be made right now.
	 *
	 * @since 1.15.0
	 *
	 * @return bool
	 */
	public static function available(): bool {
		return \clanbite_steam_connected() && '' !== \clanbite_steam_api_key() && self::calls_today() < (int) \clanbite_steam_setting( 'daily_call_limit', 80000 );
	}

	/**
	 * Calls made today (UTC).
	 *
	 * @since 1.15.0
	 *
	 * @return int
	 */
	public static function calls_today(): int {
		$row = get_option( 'clanbite_steam_calls', array() );

		return is_array( $row ) && ( $row['day'] ?? '' ) === gmdate( 'Y-m-d' ) ? (int) ( $row['n'] ?? 0 ) : 0;
	}

	/**
	 * A member's public profile summary.
	 *
	 * @since 1.15.0
	 *
	 * @param string $steam_id 64-bit Steam ID.
	 * @return array<string, mixed>|null `personaname`, `avatarfull`, `profileurl`, … or null.
	 */
	public static function player_summary( string $steam_id ): ?array {
		$data = self::get( 'ISteamUser/GetPlayerSummaries/v2/', array( 'steamids' => $steam_id ) );
		$row  = is_array( $data ) ? ( $data['response']['players'][0] ?? null ) : null;

		return is_array( $row ) && (string) ( $row['steamid'] ?? '' ) === $steam_id ? $row : null;
	}

	/**
	 * Profile summaries for up to 100 members in one call.
	 *
	 * @since 1.15.0
	 *
	 * @param array<int, string> $steam_ids 64-bit Steam IDs.
	 * @return array<string, array<string, mixed>>|null Rows keyed by Steam ID, null on failure.
	 */
	public static function player_summaries( array $steam_ids ): ?array {
		$steam_ids = array_slice( array_values( array_unique( array_filter( $steam_ids, static fn( $id ): bool => (bool) preg_match( '/^\d{17}$/', (string) $id ) ) ) ), 0, 100 );
		if ( array() === $steam_ids ) {
			return array();
		}
		$data = self::get( 'ISteamUser/GetPlayerSummaries/v2/', array( 'steamids' => implode( ',', $steam_ids ) ) );
		if ( ! is_array( $data ) || ! isset( $data['response'] ) ) {
			return null;
		}
		$out = array();
		foreach ( (array) ( $data['response']['players'] ?? array() ) as $row ) {
			if ( is_array( $row ) && isset( $row['steamid'] ) ) {
				$out[ (string) $row['steamid'] ] = $row;
			}
		}

		return $out;
	}

	/**
	 * The games a member owns, with playtime. Empty when their game details are private.
	 *
	 * @since 1.15.0
	 *
	 * @param string $steam_id 64-bit Steam ID.
	 * @return array<int, array<string, mixed>>|null Rows (`appid`, `name`, `playtime_forever`, `playtime_2weeks`, `rtime_last_played`), null on failure.
	 */
	public static function owned_games( string $steam_id ): ?array {
		$data = self::get(
			'IPlayerService/GetOwnedGames/v1/',
			array(
				'steamid'                   => $steam_id,
				'include_appinfo'           => 1,
				'include_played_free_games' => 1,
			)
		);
		if ( ! is_array( $data ) || ! isset( $data['response'] ) ) {
			return null;
		}

		return array_values( array_filter( (array) ( $data['response']['games'] ?? array() ), static fn( $g ): bool => is_array( $g ) && ! empty( $g['appid'] ) ) );
	}

	/**
	 * A member's Steam level.
	 *
	 * @since 1.15.0
	 *
	 * @param string $steam_id 64-bit Steam ID.
	 * @return int|null Level, null when Steam did not say.
	 */
	public static function level( string $steam_id ): ?int {
		$data = self::get( 'IPlayerService/GetSteamLevel/v1/', array( 'steamid' => $steam_id ) );

		return is_array( $data ) && isset( $data['response']['player_level'] ) ? (int) $data['response']['player_level'] : null;
	}

	/**
	 * A member's ban record.
	 *
	 * @since 1.15.0
	 *
	 * @param string $steam_id 64-bit Steam ID.
	 * @return array<string, mixed>|null
	 */
	public static function bans( string $steam_id ): ?array {
		$data = self::get( 'ISteamUser/GetPlayerBans/v1/', array( 'steamids' => $steam_id ) );
		$row  = is_array( $data ) ? ( $data['players'][0] ?? null ) : null;

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Achievements a member unlocked in one game.
	 *
	 * @since 1.15.0
	 *
	 * @param string $steam_id 64-bit Steam ID.
	 * @param int    $appid    Steam app ID.
	 * @return array<int, array<string, mixed>>|null Unlocked achievements (`apiname`, `unlocktime`), null when the game has none or they are private.
	 */
	public static function achievements( string $steam_id, int $appid ): ?array {
		$data = self::get(
			'ISteamUserStats/GetPlayerAchievements/v1/',
			array(
				'steamid' => $steam_id,
				'appid'   => $appid,
			)
		);
		if ( ! is_array( $data ) || empty( $data['playerstats']['success'] ) ) {
			return null;
		}

		return array_values( array_filter( (array) ( $data['playerstats']['achievements'] ?? array() ), static fn( $a ): bool => is_array( $a ) && ! empty( $a['achieved'] ) && ! empty( $a['apiname'] ) ) );
	}

	/**
	 * The Steam IDs of a member's Steam friends. Only works when their friend list is public.
	 *
	 * @since 1.15.0
	 *
	 * @param string $steam_id 64-bit Steam ID.
	 * @return array<int, string>|null Friends' Steam IDs, null when the list is private or Steam did not answer.
	 */
	public static function friends( string $steam_id ): ?array {
		$data = self::get(
			'ISteamUser/GetFriendList/v1/',
			array(
				'steamid'      => $steam_id,
				'relationship' => 'friend',
			)
		);
		if ( ! is_array( $data ) || ! isset( $data['friendslist']['friends'] ) ) {
			return null;
		}

		return array_values( array_filter( array_map( static fn( $f ): string => is_array( $f ) ? (string) ( $f['steamid'] ?? '' ) : '', (array) $data['friendslist']['friends'] ), static fn( string $id ): bool => (bool) preg_match( '/^\d{17}$/', $id ) ) );
	}

	/**
	 * What a game calls its achievements and stats (display names and the total number), cached for a week.
	 *
	 * @since 1.15.0
	 *
	 * @param int  $appid Steam app ID.
	 * @param bool $fetch Whether to ask Steam when nothing is cached (only the background sync does).
	 * @return array{names: array<string, string>, stats: array<string, string>, total: int}|null
	 */
	public static function schema( int $appid, bool $fetch = false ): ?array {
		$key    = 'clanbite_steam_schema_' . $appid;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		if ( ! $fetch ) {
			return null;
		}
		$data = self::get( 'ISteamUserStats/GetSchemaForGame/v2/', array( 'appid' => $appid ) );
		if ( null === $data ) {
			// Steam did not answer: try again next time instead of remembering nothing for a week.
			return null;
		}
		$game = $data['game']['availableGameStats'] ?? array();
		$out  = array(
			'names' => array(),
			'stats' => array(),
			'total' => 0,
		);
		foreach ( (array) ( $game['achievements'] ?? array() ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['name'] ) ) {
				$out['names'][ (string) $row['name'] ] = sanitize_text_field( (string) ( $row['displayName'] ?? '' ) );
				++$out['total'];
			}
		}
		foreach ( (array) ( $game['stats'] ?? array() ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['name'] ) && ! empty( $row['displayName'] ) ) {
				$out['stats'][ (string) $row['name'] ] = sanitize_text_field( (string) $row['displayName'] );
			}
		}
		// A game Steam knows nothing about is remembered too, so it is not asked for again all week.
		set_transient( $key, $out, WEEK_IN_SECONDS );

		return $out;
	}

	/**
	 * A member's own statistics in one game.
	 *
	 * @since 1.15.0
	 *
	 * @param string $steam_id 64-bit Steam ID.
	 * @param int    $appid    Steam app ID.
	 * @return array<string, float>|null Stat name => value, null when the game has none or they are private.
	 */
	public static function user_stats( string $steam_id, int $appid ): ?array {
		$data = self::get(
			'ISteamUserStats/GetUserStatsForGame/v2/',
			array(
				'steamid' => $steam_id,
				'appid'   => $appid,
			)
		);
		if ( ! is_array( $data ) || ! isset( $data['playerstats']['stats'] ) ) {
			return null;
		}
		$out = array();
		foreach ( (array) $data['playerstats']['stats'] as $row ) {
			if ( is_array( $row ) && isset( $row['name'], $row['value'] ) && is_numeric( $row['value'] ) ) {
				$out[ (string) $row['name'] ] = (float) $row['value'];
			}
		}

		return $out;
	}

	/**
	 * One GET against the Web API.
	 *
	 * @since 1.15.0
	 *
	 * @param string               $path Interface and method path.
	 * @param array<string, mixed> $args Query arguments (the key is added here).
	 * @return array<string, mixed>|null Decoded JSON, null on any failure.
	 */
	public static function get( string $path, array $args = array() ): ?array {
		if ( ! self::available() ) {
			return null;
		}
		self::count_call();
		$args['key']    = \clanbite_steam_api_key();
		$args['format'] = 'json';
		$response       = wp_safe_remote_get(
			self::HOST . ltrim( $path, '/' ) . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ),
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => 2 * MB_IN_BYTES,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return is_array( $data ) ? $data : null;
	}

	/**
	 * Add one call to today's count.
	 *
	 * @return void
	 */
	private static function count_call(): void {
		$row = get_option( 'clanbite_steam_calls', array() );
		$n   = is_array( $row ) && ( $row['day'] ?? '' ) === gmdate( 'Y-m-d' ) ? (int) ( $row['n'] ?? 0 ) : 0;
		update_option(
			'clanbite_steam_calls',
			array(
				'day' => gmdate( 'Y-m-d' ),
				'n'   => $n + 1,
			),
			false
		);
	}
}
