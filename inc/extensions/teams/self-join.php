<?php
/**
 * Players joining open teams themselves, and the list of teams looking for members.
 *
 * Joining is **off** unless the site owner switches on "Let players join open teams", and then only for teams that have
 * saved "Open join" as their join mode. A team that never chose a mode is not open, whatever the default says.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the site lets players join open teams themselves.
 *
 * @since 1.10.0
 *
 * @return bool
 */
function clanbite_teams_self_join_enabled(): bool {
	$enabled = function_exists( 'clanbite_teams_get_setting' ) && rest_sanitize_boolean( clanbite_teams_get_setting( 'allow_self_join', false ) );

	/**
	 * Filters whether players may join open teams themselves.
	 *
	 * @since 1.10.0
	 *
	 * @param bool $enabled The Teams setting (off by default).
	 */
	return (bool) apply_filters( 'clanbite_teams_self_join_enabled', $enabled );
}

/**
 * The join mode a team's managers have saved.
 *
 * @since 1.10.0
 *
 * @param int $team_id Team.
 * @return string `open_join`, `join_with_permission`, `invite_only`, another registered mode, or empty when never saved.
 */
function clanbite_teams_get_saved_join_mode( int $team_id ): string {
	// The meta is registered with an "open_join" default, which get_post_meta() returns for a team that never saved one.
	return metadata_exists( 'post', $team_id, 'clanbite_team_join_mode' )
		? sanitize_key( (string) get_post_meta( $team_id, 'clanbite_team_join_mode', true ) )
		: '';
}

/**
 * Why a player cannot join a team, or null when they can.
 *
 * @since 1.10.0
 *
 * @param int $team_id Team.
 * @param int $user_id Player.
 * @return \WP_Error|null
 */
function clanbite_teams_self_join_error( int $team_id, int $user_id ): ?\WP_Error {
	$teams = function_exists( 'clanbite_teams' ) ? clanbite_teams() : null;
	if ( ! $teams || ! clanbite_teams_self_join_enabled() ) {
		return new \WP_Error( 'clanbite_join_off', __( 'Joining teams is not available.', 'clanbite' ), array( 'status' => 403 ) );
	}
	if ( 'clanbite_team' !== get_post_type( $team_id ) || 'publish' !== get_post_status( $team_id ) || '' !== (string) get_post_field( 'post_password', $team_id ) ) {
		return new \WP_Error( 'clanbite_join_not_found', __( 'Team not found.', 'clanbite' ), array( 'status' => 404 ) );
	}
	if ( $user_id < 1 ) {
		return new \WP_Error( 'clanbite_join_login', __( 'Sign in to join a team.', 'clanbite' ), array( 'status' => 401 ) );
	}
	// Any role, a ban included, means this route has nothing to do.
	if ( null !== $teams->get_team_member_role( $team_id, $user_id ) ) {
		return new \WP_Error( 'clanbite_join_member', __( 'You cannot join this team.', 'clanbite' ), array( 'status' => 409 ) );
	}
	if ( 'open_join' !== clanbite_teams_get_saved_join_mode( $team_id ) || ! $teams->can_user_join_team( $team_id, $user_id ) ) {
		return new \WP_Error( 'clanbite_join_closed', __( 'This team is not open to join.', 'clanbite' ), array( 'status' => 403 ) );
	}
	if ( $teams->user_at_team_membership_limit( $user_id ) ) {
		return new \WP_Error( 'clanbite_join_limit', __( 'You already belong to as many teams as you can.', 'clanbite' ), array( 'status' => 403 ) );
	}

	return null;
}

/**
 * Add a player to an open team at their own request.
 *
 * @since 1.10.0
 *
 * @param int $team_id Team.
 * @param int $user_id Player (must be the person asking).
 * @return true|\WP_Error
 */
function clanbite_teams_self_join( int $team_id, int $user_id ) {
	$error = clanbite_teams_self_join_error( $team_id, $user_id );
	if ( $error ) {
		return $error;
	}
	$teams           = clanbite_teams();
	$map             = $teams->get_team_member_roles_map( $team_id );
	$map[ $user_id ] = 'member';
	if ( ! $teams->persist_team_roles_map( $team_id, $map ) ) {
		return new \WP_Error( 'clanbite_join_failed', __( 'Could not join the team.', 'clanbite' ), array( 'status' => 500 ) );
	}

	$author = (int) get_post_field( 'post_author', $team_id );
	if ( $author > 0 && $author !== $user_id && function_exists( 'clanbite_notify' ) ) {
		$player = get_userdata( $user_id );
		clanbite_notify(
			$author,
			'team_member_joined',
			clanbite_get_message(
				'team_join.title',
				array(
					'player' => $player ? clanbite_get_player_name( $player, array( 'context' => 'team' ) ) : '',
					'team'   => clanbite_get_team_name( $team_id, array( 'context' => 'team' ) ),
				)
			),
			array(
				'actor_id'    => $user_id,
				'object_type' => 'team',
				'object_id'   => $team_id,
				'url'         => clanbite_get_team_url( $team_id, array( 'context' => 'team' ) ),
			)
		);
	}

	/**
	 * Fires after a player joined a team at their own request.
	 *
	 * @since 1.10.0
	 *
	 * @param int $team_id Team.
	 * @param int $user_id Player.
	 */
	do_action( 'clanbite_team_self_joined', $team_id, $user_id );

	return true;
}

/**
 * Register the join route.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_teams_register_join_route(): void {
	register_rest_route(
		'clanbite/v1',
		'/teams/(?P<team_id>\d+)/join',
		array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'permission_callback' => 'is_user_logged_in',
			'callback'            => static function ( \WP_REST_Request $request ) {
				$user_id  = get_current_user_id();
				$key      = 'clanbite_join_rate_' . $user_id;
				$attempts = (int) get_transient( $key );
				if ( $attempts >= 10 ) {
					return new \WP_Error( 'clanbite_join_rate', __( 'Too many attempts. Try again later.', 'clanbite' ), array( 'status' => 429 ) );
				}
				set_transient( $key, $attempts + 1, HOUR_IN_SECONDS );

				$result = clanbite_teams_self_join( (int) $request['team_id'], $user_id );

				return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'joined' => true ) );
			},
		)
	);
}
add_action( 'rest_api_init', 'clanbite_teams_register_join_route' );

/**
 * The "Join team" list button.
 *
 * @since 1.10.0
 *
 * @param int $team_id Team.
 * @return array<string, mixed>
 */
function clanbite_teams_join_action( int $team_id ): array {
	return array(
		'id'    => 'join-team',
		'label' => __( 'Join team', 'clanbite' ),
		'path'  => 'clanbite/v1/teams/' . $team_id . '/join',
		'style' => 'primary',
		'done'  => __( 'You have joined', 'clanbite' ),
	);
}

/**
 * Register the recruiting teams list.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_register_recruiting_source(): void {
	if ( ! post_type_exists( 'clanbite_team' ) ) {
		return;
	}
	clanbite_register_list_source(
		'recruiting-teams',
		array(
			'type'            => 'team',
			'label'           => __( 'Teams looking for members', 'clanbite' ),
			'description'     => __( 'Teams set to “Open join” or “Join with permission”.', 'clanbite' ),
			'ids'             => static fn(): array => array_map(
				'intval',
				get_posts(
					array(
						'post_type'      => 'clanbite_team',
						'post_status'    => 'publish',
						'has_password'   => false,
						'posts_per_page' => 500,
						'fields'         => 'ids',
						'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Teams by saved join mode.
							array(
								'key'     => 'clanbite_team_join_mode',
								'value'   => array( 'open_join', 'join_with_permission' ),
								'compare' => 'IN',
							),
						),
					)
				)
			),
			'meta'            => static function ( int $team_id ): string {
				return 'open_join' === clanbite_teams_get_saved_join_mode( $team_id )
					? __( 'Open to join', 'clanbite' )
					: __( 'Ask to join', 'clanbite' );
			},
			'actions'         => static fn( int $team_id, array $context ): array => null === clanbite_teams_self_join_error( $team_id, (int) $context['viewer_id'] )
				? array( clanbite_teams_join_action( $team_id ) )
				: array(),
			'preview_meta'    => __( 'Open to join', 'clanbite' ),
			'preview_actions' => array( clanbite_teams_join_action( 0 ) ),
			'variation'       => array(
				'name'        => 'recruiting-teams',
				'title'       => __( 'Recruiting teams', 'clanbite' ),
				'description' => __( 'Teams looking for members, with a Join button where anyone can join.', 'clanbite' ),
				'attributes'  => array(
					'source'          => 'recruiting-teams',
					'layout'          => 'cards',
					'showTagline'     => true,
					'showMemberCount' => true,
					'showButton'      => true,
					'emptyText'       => __( 'No teams are recruiting right now.', 'clanbite' ),
				),
			),
		)
	);
}
add_action( 'clanbite_register_list_sources', 'clanbite_register_recruiting_source' );
