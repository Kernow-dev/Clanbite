<?php
/**
 * A match's squad: who plays for each team, in which position and in which shirt, and whether it has been announced.
 *
 * Each side keeps one JSON value in `clanbite_match_squad_home` / `clanbite_match_squad_away`: `starters` and `bench` (each a list of
 * `{ user, number, position }`, a snapshot of the player's number and position **at the time of selection**, so changing a number later never
 * rewrites a match that was played) and `published`.
 *
 * **Privacy.** A squad is private until a manager of that team publishes it. Until then only the managers of that team can see it. Once
 * published it is shown to anyone who may see the match. {@see self::view()} is the only way a squad is read for display, and it applies both
 * rules, so a block, a REST answer or an add-on cannot forget them. Only people on the team's roster can be picked. Names are the player
 * name component's; there are no photos.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Selects, publishes and reads the squads of a match.
 *
 * Third parties read a squad with {@see self::view()} and change who may see a player with the filter `clanbite_match_squad_player_visible`.
 */
class Match_Squad {

	/**
	 * Meta key prefix; the side (`home` or `away`) follows.
	 */
	public const META_PREFIX = 'clanbite_match_squad_';

	/**
	 * Hook the wording of the notification.
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_messages' ), 20 );
	}

	/**
	 * Register the notification wording, so the site owner can reword it under Matches → Messages.
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public static function register_messages(): void {
		if ( ! function_exists( 'clanbite_register_message' ) ) {
			return;
		}
		clanbite_register_message(
			'matches.squad_selected',
			array(
				'group'        => 'matches',
				'label'        => __( 'Match squad: you are picked', 'clanbite' ),
				'default'      => __( 'You are in the squad for {match}.', 'clanbite' ),
				'placeholders' => array( 'match' => __( 'match title', 'clanbite' ) ),
			)
		);
	}

	/**
	 * The team of a side of a match.
	 *
	 * @param int    $match_id Match post ID.
	 * @param string $side     `home` or `away`.
	 * @return int Team post ID, 0 for an outside opponent or an unknown side.
	 */
	private static function team_of( int $match_id, string $side ): int {
		$sides = Match_Events::sides( $match_id );

		return isset( $sides[ $side ] ) ? (int) $sides[ $side ] : 0;
	}

	/**
	 * Whether a person manages a side's team, and so may pick and publish its squad.
	 *
	 * @since 1.16.0
	 *
	 * @param int    $match_id Match post ID.
	 * @param string $side     `home` or `away`.
	 * @param int    $user_id  User ID.
	 * @return bool
	 */
	public static function can_manage( int $match_id, string $side, int $user_id ): bool {
		$team = self::team_of( $match_id, $side );

		return $team > 0 && $user_id > 0 && function_exists( 'clanbite_teams_user_can_manage' ) && clanbite_teams_user_can_manage( $team, $user_id );
	}

	/**
	 * What is stored for a side, with the defaults filled in.
	 *
	 * @since 1.16.0
	 *
	 * @param int    $match_id Match post ID.
	 * @param string $side     `home` or `away`.
	 * @return array{starters: array<int, array{user: int, number: int|null, position: string}>, bench: array<int, array{user: int, number: int|null, position: string}>, published: bool}
	 */
	public static function raw( int $match_id, string $side ): array {
		$stored = json_decode( (string) get_post_meta( $match_id, self::META_PREFIX . $side, true ), true );
		$stored = is_array( $stored ) ? $stored : array();
		$clean  = static function ( $values ): array {
			$out = array();
			foreach ( is_array( $values ) ? $values : array() as $row ) {
				if ( is_array( $row ) && ! empty( $row['user'] ) ) {
					$out[] = array(
						'user'     => (int) $row['user'],
						'number'   => isset( $row['number'] ) && is_numeric( $row['number'] ) ? max( 0, min( 99, (int) $row['number'] ) ) : null,
						'position' => sanitize_key( (string) ( $row['position'] ?? '' ) ),
					);
				}
			}

			return $out;
		};

		return array(
			'starters'  => $clean( $stored['starters'] ?? null ),
			'bench'     => $clean( $stored['bench'] ?? null ),
			'published' => ! empty( $stored['published'] ),
		);
	}

	/**
	 * Both squads of a match as a person may see them.
	 *
	 * A person who cannot see the match gets nothing. A side that is not published is empty for everyone except that team's managers.
	 *
	 * @since 1.16.0
	 *
	 * @param int $match_id Match post ID.
	 * @param int $viewer   Person looking, 0 for a visitor.
	 * @return array<string, array{team_id: int, published: bool, can_manage: bool, starters: array<int, array<string, mixed>>, bench: array<int, array<string, mixed>>}> Keyed `home` and `away`; empty when the match cannot be seen.
	 */
	public static function view( int $match_id, int $viewer ): array {
		$post    = get_post( $match_id );
		$matches = function_exists( 'clanbite_matches' ) ? clanbite_matches() : null;
		if ( ! $post instanceof \WP_Post || 'clanbite_match' !== $post->post_type || ! $matches || ! $matches->viewer_can_see_match( $post, $viewer ) ) {
			return array();
		}
		$positions = function_exists( 'clanbite_get_positions' ) ? clanbite_get_positions() : array();
		$out       = array();
		foreach ( array( 'home', 'away' ) as $side ) {
			$team         = self::team_of( $match_id, $side );
			$manage       = self::can_manage( $match_id, $side, $viewer );
			$raw          = self::raw( $match_id, $side );
			$shown        = $raw['published'] || $manage;
			$build        = static function ( array $entries ) use ( $positions, $match_id, $viewer ): array {
				$rows = array();
				foreach ( $entries as $entry ) {
					$user = get_userdata( $entry['user'] );
					/**
					 * Filters whether a player appears in a squad shown to this person. Return false to hide a player (a site that must not
					 * name its junior members, say). The person's own team managers always see their own selection.
					 *
					 * @since 1.16.0
					 *
					 * @param bool $visible  Whether the player is shown. Default true.
					 * @param int  $user_id  The player.
					 * @param int  $match_id Match post ID.
					 * @param int  $viewer   Person looking, 0 for a visitor.
					 */
					if ( ! $user || ! (bool) apply_filters( 'clanbite_match_squad_player_visible', true, $entry['user'], $match_id, $viewer ) ) {
						continue;
					}
					$url    = function_exists( 'clanbite_get_player_profile_url' ) ? (string) clanbite_get_player_profile_url( $entry['user'] ) : '';
					$rows[] = array(
						'user'     => $entry['user'],
						'name'     => clanbite_get_player_name( $user, array( 'context' => 'match' ) ),
						'url'      => $url,
						'number'   => $entry['number'],
						'position' => $entry['position'],
						'label'    => $positions[ $entry['position'] ]['label'] ?? '',
						'short'    => $positions[ $entry['position'] ]['short'] ?? '',
					);
				}

				return $rows;
			};
			$out[ $side ] = array(
				'team_id'    => $team,
				'published'  => $raw['published'],
				'can_manage' => $manage,
				'starters'   => $shown ? $build( $raw['starters'] ) : array(),
				'bench'      => $shown ? $build( $raw['bench'] ) : array(),
			);
		}

		return $out;
	}

	/**
	 * The most a squad may have, from the match's sport.
	 *
	 * @since 1.16.0
	 *
	 * @param int $match_id Match post ID.
	 * @return array{starters: int, bench: int}
	 */
	public static function limits( int $match_id ): array {
		$squad  = function_exists( 'clanbite_get_active_sport' ) ? (array) ( clanbite_get_active_sport( $match_id )['squad'] ?? array() ) : array();
		$limits = array(
			'starters' => (int) ( $squad['starters'] ?? 11 ),
			'bench'    => (int) ( $squad['bench'] ?? 7 ),
		);

		/**
		 * Filters how many starters and substitutes a match's squad may have.
		 *
		 * @since 1.16.0
		 *
		 * @param array{starters: int, bench: int} $limits   Sizes from the match's sport.
		 * @param int                              $match_id Match post ID.
		 */
		return (array) apply_filters( 'clanbite_match_squad_limits', $limits, $match_id );
	}

	/**
	 * Whether a match's sport has squads at all (its profile lists `positions`). Tennis, esports and the like do not, so the picker is
	 * not offered for them.
	 *
	 * @since 1.16.0
	 *
	 * @param int $match_id Match post ID.
	 * @return bool
	 */
	public static function enabled( int $match_id ): bool {
		$sport   = function_exists( 'clanbite_get_active_sport' ) ? (array) clanbite_get_active_sport( $match_id ) : array();
		$enabled = ! empty( $sport['positions'] );

		/**
		 * Filters whether a match offers squad picking.
		 *
		 * @since 1.16.0
		 *
		 * @param bool $enabled  True when the match's sport lists positions.
		 * @param int  $match_id Match post ID.
		 */
		return (bool) apply_filters( 'clanbite_match_squad_enabled', $enabled, $match_id );
	}

	/**
	 * Pick, change or publish one side's squad.
	 *
	 * `$input` has `starters` and `bench` (lists of `{ user, number, position }`) and `published` (bool). Only people on the team's roster can
	 * be picked, each at most once, and each number once. Positions must be ones the match's sport offers (none when it has none). The squad
	 * is saved under the match's lock, so two managers saving together cannot mix their picks. Players who are newly in a published squad are
	 * notified.
	 *
	 * @since 1.16.0
	 *
	 * @param int                  $match_id Match post ID.
	 * @param string               $side     `home` or `away`.
	 * @param array<string, mixed> $input    The new squad.
	 * @param int                  $user_id  Who is saving.
	 * @return true|WP_Error
	 */
	public static function save( int $match_id, string $side, array $input, int $user_id ) {
		if ( ! in_array( $side, array( 'home', 'away' ), true ) || 'clanbite_match' !== get_post_type( $match_id ) ) {
			return new WP_Error( 'clanbite_squad_not_found', __( 'That match was not found.', 'clanbite' ), array( 'status' => 404 ) );
		}
		if ( ! self::can_manage( $match_id, $side, $user_id ) ) {
			return new WP_Error( 'clanbite_squad_forbidden', __( 'You cannot pick this team’s squad.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$team     = self::team_of( $match_id, $side );
		$roster   = function_exists( 'clanbite_teams_get_member_roles_map' ) ? array_keys( clanbite_teams_get_member_roles_map( $team ) ) : array();
		$sport    = function_exists( 'clanbite_get_active_sport' ) ? clanbite_get_active_sport( $match_id ) : array();
		$allowed  = array_column( (array) ( $sport['positions'] ?? array() ), 'key' );
		$limits   = self::limits( $match_id );
		$defaults = Squad::stored( $team );
		$seen     = array();
		$numbers  = array();
		$lists    = array();
		foreach ( array( 'starters', 'bench' ) as $group ) {
			$lists[ $group ] = array();
			foreach ( is_array( $input[ $group ] ?? null ) ? $input[ $group ] : array() as $row ) {
				$pick = (int) ( is_array( $row ) ? ( $row['user'] ?? 0 ) : 0 );
				if ( ! in_array( $pick, $roster, true ) ) {
					return new WP_Error( 'clanbite_squad_not_on_roster', __( 'Only players on the team can be picked.', 'clanbite' ), array( 'status' => 400 ) );
				}
				if ( isset( $seen[ $pick ] ) ) {
					return new WP_Error( 'clanbite_squad_twice', __( 'A player can only be picked once.', 'clanbite' ), array( 'status' => 400 ) );
				}
				$seen[ $pick ] = true;
				$number        = array_key_exists( 'number', $row ) ? $row['number'] : ( $defaults[ $pick ]['number'] ?? null );
				if ( '' !== (string) $number && null !== $number && ( ! is_numeric( $number ) || (int) $number < 0 || (int) $number > 99 ) ) {
					return new WP_Error( 'clanbite_squad_bad_number', __( 'A shirt number is a whole number from 0 to 99.', 'clanbite' ), array( 'status' => 400 ) );
				}
				$number = '' === (string) $number || null === $number ? null : (int) $number;
				if ( null !== $number ) {
					if ( isset( $numbers[ $number ] ) ) {
						/* translators: %d: shirt number. */
						return new WP_Error( 'clanbite_squad_duplicate_number', sprintf( __( 'Number %d is given to two players.', 'clanbite' ), $number ), array( 'status' => 400 ) );
					}
					$numbers[ $number ] = true;
				}
				$position = array_key_exists( 'position', $row ) ? sanitize_key( (string) $row['position'] ) : ( $defaults[ $pick ]['position'] ?? '' );
				if ( '' !== $position && ! in_array( $position, $allowed, true ) ) {
					return new WP_Error( 'clanbite_squad_bad_position', __( 'That position does not exist in this sport.', 'clanbite' ), array( 'status' => 400 ) );
				}
				$lists[ $group ][] = array(
					'user'     => $pick,
					'number'   => $number,
					'position' => $position,
				);
			}
		}
		if ( count( $lists['starters'] ) > $limits['starters'] || count( $lists['bench'] ) > $limits['bench'] ) {
			return new WP_Error(
				'clanbite_squad_too_big',
				/* translators: 1: starters allowed, 2: substitutes allowed. */
				sprintf( __( 'This sport allows %1$d starters and %2$d substitutes.', 'clanbite' ), $limits['starters'], $limits['bench'] ),
				array( 'status' => 400 )
			);
		}

		$lock = 'cb_squad_' . $match_id . '_' . $side;
		if ( ! clanbite_lock_acquire( $lock ) ) {
			return new WP_Error( 'clanbite_squad_busy', __( 'The squad is being saved by someone else. Try again in a moment.', 'clanbite' ), array( 'status' => 409 ) );
		}
		try {
			$before    = self::raw( $match_id, $side );
			$published = ! empty( $input['published'] );
			$after     = array(
				'starters'  => $lists['starters'],
				'bench'     => $lists['bench'],
				'published' => $published,
			);
			update_post_meta( $match_id, self::META_PREFIX . $side, wp_slash( (string) wp_json_encode( $after ) ) );
		} finally {
			clanbite_lock_release( $lock );
		}

		/**
		 * Fires after a side's squad was saved.
		 *
		 * @since 1.16.0
		 *
		 * @param int                  $match_id Match post ID.
		 * @param string               $side     `home` or `away`.
		 * @param array<string, mixed> $squad    The squad as stored (`starters`, `bench`, `published`).
		 * @param int                  $user_id  Who saved it.
		 */
		do_action( 'clanbite_match_squad_saved', $match_id, $side, $after, $user_id );

		if ( $published ) {
			$was    = $before['published'] ? array_column( array_merge( $before['starters'], $before['bench'] ), 'user' ) : array();
			$picked = array_column( array_merge( $after['starters'], $after['bench'] ), 'user' );
			self::notify( $match_id, array_values( array_diff( $picked, $was ) ), $user_id );

			if ( ! $before['published'] ) {
				/**
				 * Fires when a side's squad is published, the first time and after it was taken back.
				 *
				 * @since 1.16.0
				 *
				 * @param int                  $match_id Match post ID.
				 * @param string               $side     `home` or `away`.
				 * @param array<string, mixed> $squad    The squad as stored.
				 * @param int                  $user_id  Who published it.
				 */
				do_action( 'clanbite_match_squad_published', $match_id, $side, $after, $user_id );
			}
		}

		return true;
	}

	/**
	 * Tell newly picked players they are in the squad.
	 *
	 * @param int   $match_id Match post ID.
	 * @param int[] $users    Players to tell.
	 * @param int   $actor    Who picked them (not told).
	 * @return void
	 */
	private static function notify( int $match_id, array $users, int $actor ): void {
		if ( ! function_exists( 'clanbite_notify' ) || ! function_exists( 'clanbite_get_message' ) ) {
			return;
		}
		$title = clanbite_get_message( 'matches.squad_selected', array( 'match' => wp_specialchars_decode( get_the_title( $match_id ), ENT_QUOTES ) ) );
		foreach ( array_unique( array_filter( array_map( 'intval', $users ) ) ) as $user ) {
			if ( $user === $actor ) {
				continue;
			}
			clanbite_notify(
				$user,
				'match_squad_selected',
				$title,
				array(
					'url'         => (string) get_permalink( $match_id ),
					'actor_id'    => $actor,
					'object_type' => 'clanbite_match',
					'object_id'   => $match_id,
					'dedupe'      => false,
				)
			);
		}
	}
}
