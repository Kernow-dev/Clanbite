<?php
/**
 * What core lets people be invited to: teams. (Groups come from Clanbite Social Kit.)
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Invites;

defined( 'ABSPATH' ) || exit;

use WP_Error;

/**
 * Registers the team target and the "Invite links" section of the team settings.
 *
 * @since 1.15.0
 */
final class Targets {

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'clanbite_register_invite_targets', array( self::class, 'register_team' ) );
		add_action( 'clanbite_register_settings_sections', array( self::class, 'register_team_section' ) );
		add_filter( 'clanbite_notification_types', array( self::class, 'notification_types' ) );
	}

	/**
	 * Notification types.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $types Types.
	 * @return array<string, array<string, string>>
	 */
	public static function notification_types( $types ): array {
		$types                    = is_array( $types ) ? $types : array();
		$types['invite_accepted'] = array(
			'label' => __( 'Someone joined from your invite link', 'clanbite' ),
			'icon'  => 'users',
		);

		return $types;
	}

	/**
	 * The team target.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register_team(): void {
		if ( ! function_exists( 'clanbite_teams' ) || ! clanbite_teams() ) {
			return;
		}
		clanbite_register_invite_target(
			'team',
			array(
				'label'      => __( 'team', 'clanbite' ),
				'describe'   => static function ( int $team_id ) {
					if ( 'clanbite_team' !== get_post_type( $team_id ) || 'publish' !== get_post_status( $team_id ) || '' !== (string) get_post_field( 'post_password', $team_id ) ) {
						return new WP_Error( 'clanbite_invite_target', __( 'That team was not found.', 'clanbite' ), array( 'status' => 404 ) );
					}

					return array(
						'name'    => clanbite_get_team_name(
							$team_id,
							array(
								'plain'   => true,
								'context' => 'invite',
							)
						),
						'url'     => clanbite_get_team_url( $team_id, array( 'context' => 'invite' ) ),
						'avatar'  => function_exists( 'clanbite_render_avatar' ) ? clanbite_render_avatar(
							array(
								'type'    => 'team',
								'id'      => $team_id,
								'size'    => 'large',
								'context' => 'invite',
							)
						) : '',
						'members' => count( clanbite_teams_get_roster_user_ids( $team_id, true ) ),
					);
				},
				'can_create' => static fn( int $team_id, int $user_id ): bool => function_exists( 'clanbite_teams_user_can_manage' ) && clanbite_teams_user_can_manage( $team_id, $user_id ),
				'is_member'  => static function ( int $team_id, int $user_id ): bool {
					$role = clanbite_teams()->get_team_member_role( $team_id, $user_id );

					return null !== $role && \Kernowdev\Clanbite\Extensions\Teams::TEAM_ROLE_BANNED !== $role;
				},
				'can_join'   => static function ( int $team_id, int $user_id ) {
					$teams = clanbite_teams();
					if ( \Kernowdev\Clanbite\Extensions\Teams::TEAM_ROLE_BANNED === $teams->get_team_member_role( $team_id, $user_id ) ) {
						return new WP_Error( 'clanbite_invite_cannot_join', __( 'You cannot join this team.', 'clanbite' ), array( 'status' => 403 ) );
					}
					if ( $teams->user_at_team_membership_limit( $user_id ) ) {
						return new WP_Error( 'clanbite_invite_cannot_join', __( 'You already belong to as many teams as you can.', 'clanbite' ), array( 'status' => 403 ) );
					}

					return true;
				},
				'join'       => static function ( int $team_id, int $user_id ) {
					$teams           = clanbite_teams();
					$map             = $teams->get_team_member_roles_map( $team_id );
					$map[ $user_id ] = 'member';
					if ( ! $teams->persist_team_roles_map( $team_id, $map ) ) {
						return new WP_Error( 'clanbite_invite_failed', __( 'Could not join the team.', 'clanbite' ), array( 'status' => 500 ) );
					}
					/** This action is documented in inc/extensions/teams/self-join.php */
					do_action( 'clanbite_team_self_joined', $team_id, $user_id );

					return true;
				},
			)
		);
	}

	/**
	 * The "Invite links" section of the team settings.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register_team_section(): void {
		if ( null === clanbite_get_invite_target( 'team' ) ) {
			return;
		}
		clanbite_register_settings_section(
			'team',
			'invites',
			array(
				'title'       => __( 'Invite links', 'clanbite' ),
				'description' => __( 'Bring people in with a link', 'clanbite' ),
				'priority'    => 25,
				'group'       => 'people',
				'save_label'  => __( 'Create invite link', 'clanbite' ),
				'can'         => static fn( int $team_id, int $user_id ): bool => function_exists( 'clanbite_teams_user_can_manage' ) && clanbite_teams_user_can_manage( $team_id, $user_id ),
				'render'      => static fn( int $team_id ) => clanbite_render_invite_links_panel( 'team', $team_id ),
				'save'        => static fn( int $team_id, array $data ) => clanbite_save_invite_links_form( 'team', $team_id, $data ),
			)
		);
	}
}
