<?php
/**
 * The reward events Clanbite core itself offers.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

/**
 * Core's own reward events, registered the way any extension registers its own (see {@see clanbite_register_reward_event()}): teams,
 * matches, events, profile, Steam and challenges. Keys that Clanbite Awards already counts under the same name (`team_created`,
 * `player_match_won` and so on) are not counted twice: Awards keeps its own listener for those and Points uses this registration.
 *
 * @since 1.15.0
 */
final class Builtin_Rewards {

	/**
	 * Hook the registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_action( 'clanbite_register_reward_events', array( self::class, 'register' ) );
	}

	/**
	 * Register everything.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		$players = __( 'Players', 'clanbite' );
		$teams   = __( 'Teams', 'clanbite' );
		$matches = __( 'Matches', 'clanbite' );

		clanbite_register_reward_event(
			'player_profile_completed',
			array(
				'label'     => __( 'Complete the profile', 'clanbite' ),
				'group'     => $players,
				'hook'      => 'clanbite_save_player_settings',
				'args'      => 4,
				'subject'   => 4,
				'once'      => true,
				'condition' => static function ( $filtered, $data, $files, $user_id ): bool {
					unset( $filtered, $data, $files );
					if ( ! function_exists( 'clanbite_players_get_profile_completion' ) ) {
						return false;
					}
					foreach ( (array) clanbite_players_get_profile_completion( (int) $user_id ) as $step ) {
						if ( empty( $step['done'] ) ) {
							return false;
						}
					}

					return true;
				},
				'requires'  => array( 'clanbite_players_get_profile_completion' ),
			)
		);

		clanbite_register_reward_event(
			'team_created',
			array(
				'label'   => __( 'Create a team', 'clanbite' ),
				'group'   => $teams,
				'hook'    => 'clanbite_team_created',
				'args'    => 3,
				'subject' => 2,
				'ref'     => static fn( $user_id, array $args ): string => 'team:' . (int) ( $args[0] ?? 0 ),
			)
		);
		clanbite_register_reward_event(
			'team_joined',
			array(
				'label'   => __( 'Join a team', 'clanbite' ),
				'group'   => $teams,
				'hook'    => 'clanbite_team_self_joined',
				'args'    => 2,
				'subject' => 2,
				'ref'     => static fn( $user_id, array $args ): string => 'team:' . (int) ( $args[0] ?? 0 ),
			)
		);
		clanbite_register_reward_event(
			'team_invite_accepted',
			array(
				'label'   => __( 'Accept a team invitation', 'clanbite' ),
				'group'   => $teams,
				'hook'    => 'clanbite_team_invite_accepted',
				'args'    => 3,
				'subject' => 2,
				'ref'     => static fn( $user_id, array $args ): string => 'team:' . (int) ( $args[0] ?? 0 ),
			)
		);
		clanbite_register_reward_event(
			'team_challenge_created',
			array(
				'label'       => __( 'Send a challenge to another team', 'clanbite' ),
				'description' => __( 'Counts for the person who sent it, when they were signed in.', 'clanbite' ),
				'group'       => $teams,
				'hook'        => 'clanbite_team_challenge_created',
				'args'        => 2,
				'subject'     => static fn( $challenge_id ): int => (int) get_post_field( 'post_author', (int) $challenge_id ),
				'ref'         => static fn( $user_id, array $args ): string => 'challenge:' . (int) ( $args[0] ?? 0 ),
			)
		);

		$roster = static function ( int $team_id ): array {
			return function_exists( 'clanbite_teams_get_roster_user_ids' ) ? array_map( 'intval', clanbite_teams_get_roster_user_ids( $team_id ) ) : array();
		};
		clanbite_register_reward_event(
			'player_match_won',
			array(
				'label'       => __( 'Win a match with your team', 'clanbite' ),
				'description' => __( 'Counts for every player on the winning team.', 'clanbite' ),
				'group'       => $matches,
				'hook'        => 'clanbite_match_result_recorded',
				'args'        => 2,
				'resolve'     => static function ( $post_id, $result ) use ( $roster ): array {
					$winner = is_array( $result ) ? (int) ( $result['winner_team_id'] ?? 0 ) : 0;

					return array_map(
						static fn( int $id ): array => array(
							'subject_id' => $id,
							'ref'        => 'match:' . (int) $post_id,
						),
						$winner > 0 ? $roster( $winner ) : array()
					);
				},
			)
		);
		clanbite_register_reward_event(
			'player_match_played',
			array(
				'label'       => __( 'Play a match with your team', 'clanbite' ),
				'description' => __( 'Counts for every player on either team when a match is finished.', 'clanbite' ),
				'group'       => $matches,
				'hook'        => 'clanbite_match_result_recorded',
				'args'        => 2,
				'resolve'     => static function ( $post_id, $result ) use ( $roster ): array {
					$ids = array();
					foreach ( array( 'home_team_id', 'away_team_id' ) as $side ) {
						$team = is_array( $result ) ? (int) ( $result[ $side ] ?? 0 ) : 0;
						if ( $team > 0 ) {
							$ids = array_merge( $ids, $roster( $team ) );
						}
					}

					return array_map(
						static fn( int $id ): array => array(
							'subject_id' => $id,
							'ref'        => 'match:' . (int) $post_id,
						),
						array_values( array_unique( $ids ) )
					);
				},
			)
		);
		clanbite_register_reward_event(
			'match_result_confirmed',
			array(
				'label'       => __( 'Confirm a match result', 'clanbite' ),
				'description' => __( 'Counts for the captains of both teams when the two reports agree.', 'clanbite' ),
				'group'       => $matches,
				'hook'        => 'clanbite_match_result_confirmed',
				'args'        => 3,
				'resolve'     => static function ( $match_id ) use ( $roster ): array {
					if ( ! function_exists( 'clanbite_teams_get_member_role' ) ) {
						return array();
					}
					$out = array();
					foreach ( array( 'clanbite_match_home_team_id', 'clanbite_match_away_team_id' ) as $key ) {
						$team = (int) get_post_meta( (int) $match_id, $key, true );
						foreach ( $team > 0 ? $roster( $team ) : array() as $user_id ) {
							if ( 'admin' === clanbite_teams_get_member_role( $team, $user_id ) ) {
								$out[ $user_id ] = array(
									'subject_id' => $user_id,
									'ref'        => 'match:' . (int) $match_id,
								);
							}
						}
					}

					return array_values( $out );
				},
			)
		);

		clanbite_register_reward_event(
			'event_rsvp_accepted',
			array(
				'label'     => __( 'Accept an event invitation', 'clanbite' ),
				'group'     => __( 'Events', 'clanbite' ),
				'hook'      => 'clanbite_event_rsvp_updated',
				'args'      => 5,
				'subject'   => 3,
				'ref'       => static fn( $user_id, array $args ): string => 'rsvp:' . sanitize_key( (string) ( $args[0] ?? '' ) ) . ':' . (int) ( $args[1] ?? 0 ),
				'condition' => static function ( $type, $event_id, $user_id, $status, $old ): bool {
					unset( $type, $event_id, $user_id );

					return 'accepted' === $status && 'accepted' !== $old;
				},
			)
		);

		if ( function_exists( 'clanbite_steam_connected' ) ) {
			$steam = __( 'Steam', 'clanbite' );
			clanbite_register_reward_event(
				'steam_linked',
				array(
					'label'   => __( 'Link a Steam account', 'clanbite' ),
					'group'   => $steam,
					'hook'    => 'clanbite_steam_linked',
					'args'    => 2,
					'subject' => 1,
					'once'    => true,
				)
			);
			clanbite_register_reward_event(
				'steam_achievement_unlocked',
				array(
					'label'       => __( 'Unlock a Steam achievement', 'clanbite' ),
					'description' => __( 'Each achievement counts once.', 'clanbite' ),
					'group'       => $steam,
					'hook'        => 'clanbite_steam_achievement_unlocked',
					'args'        => 3,
					'subject'     => 1,
					'ref'         => static fn( $user_id, array $args ): string => 'achievement:' . (int) ( $args[1] ?? 0 ) . ':' . sanitize_text_field( (string) ( $args[2] ?? '' ) ),
				)
			);
			clanbite_register_reward_event(
				'steam_playtime_milestone',
				array(
					'label'       => __( 'Reach a Steam playtime milestone', 'clanbite' ),
					'description' => __( 'Each milestone counts once.', 'clanbite' ),
					'group'       => $steam,
					'hook'        => 'clanbite_steam_playtime_milestone',
					'args'        => 3,
					'subject'     => 1,
					'ref'         => static fn( $user_id, array $args ): string => 'milestone:' . sanitize_text_field( (string) ( $args[1] ?? '' ) ),
				)
			);
		}
	}
}
