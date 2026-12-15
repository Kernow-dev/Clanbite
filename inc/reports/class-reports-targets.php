<?php
/**
 * What core lets members report: teams and players.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Teams and players exist without any add-on, so they can be reported without one. Add-ons register their own content (forum posts,
 * feed posts…) the same way, with `clanbite_register_report_target()`.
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
		add_action( 'clanbite_register_report_targets', array( self::class, 'targets' ) );
		add_filter( 'clanbite_notification_types', array( self::class, 'notification_types' ) );
	}

	/**
	 * Register core's targets.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function targets(): void {
		clanbite_register_report_target(
			'team',
			array(
				'label'      => __( 'Team', 'clanbite' ),
				'resolve'    => static function ( int $id ) {
					$post = get_post( $id );
					if ( ! $post instanceof \WP_Post || 'clanbite_team' !== $post->post_type || 'publish' !== $post->post_status ) {
						return new \WP_Error( 'clanbite_report_target', __( 'That team was not found.', 'clanbite' ), array( 'status' => 404 ) );
					}

					return array(
						'author_id'  => (int) $post->post_author,
						'title'      => clanbite_get_team_name(
							$post,
							array(
								'plain'   => true,
								'context' => 'report',
							)
						),
						'excerpt'    => wp_trim_words( wp_strip_all_tags( (string) $post->post_content ), 40, '…' ),
						'url'        => clanbite_get_team_url( $post, array( 'context' => 'report' ) ),
						'context_id' => 0,
						'parent_id'  => 0,
					);
				},
				// A team's own managers do not report it; everyone else can.
				'can_report' => static fn( int $viewer, array $content, int $id ) => function_exists( 'clanbite_teams_user_can_manage' ) && clanbite_teams_user_can_manage( $id, $viewer )
					? new \WP_Error( 'clanbite_report_own', __( 'You cannot report your own team.', 'clanbite' ), array( 'status' => 400 ) )
					: true,
			)
		);
		clanbite_register_report_target(
			'event',
			array(
				'label'      => __( 'Event', 'clanbite' ),
				'resolve'    => static function ( int $id ) {
					$post = get_post( $id );
					if ( ! $post instanceof \WP_Post || 'clanbite_event' !== $post->post_type || 'publish' !== $post->post_status
						|| ! class_exists( '\Kernowdev\Clanbite\Events\Event_Permissions' ) || ! \Kernowdev\Clanbite\Events\Event_Permissions::viewer_can_see( $post, get_current_user_id() ) ) {
						return new \WP_Error( 'clanbite_report_target', __( 'That event was not found.', 'clanbite' ), array( 'status' => 404 ) );
					}

					return array(
						'author_id'  => (int) $post->post_author,
						'title'      => get_the_title( $post ),
						'excerpt'    => wp_trim_words( wp_strip_all_tags( (string) $post->post_content ), 40, '…' ),
						'url'        => (string) get_permalink( $post ),
						'context_id' => 0,
						'parent_id'  => 0,
					);
				},
				// Whoever runs the event does not report it.
				'can_report' => static fn( int $viewer, array $content, int $id ) => class_exists( '\Kernowdev\Clanbite\Events\Event_Permissions' ) && \Kernowdev\Clanbite\Events\Event_Permissions::user_can_manage_event( $id, $viewer )
					? new \WP_Error( 'clanbite_report_own', __( 'You cannot report your own event.', 'clanbite' ), array( 'status' => 400 ) )
					: true,
			)
		);
		clanbite_register_report_target(
			'player',
			array(
				'label'   => __( 'Player profile', 'clanbite' ),
				'resolve' => static function ( int $id ) {
					$user = get_userdata( $id );
					if ( ! $user instanceof \WP_User ) {
						return new \WP_Error( 'clanbite_report_target', __( 'That player was not found.', 'clanbite' ), array( 'status' => 404 ) );
					}

					return array(
						'author_id'  => (int) $user->ID,
						'title'      => clanbite_get_player_name( $user, array( 'context' => 'report' ) ),
						'excerpt'    => '',
						'url'        => function_exists( 'clanbite_get_player_profile_url' ) ? (string) clanbite_get_player_profile_url( (int) $user->ID ) : '',
						'context_id' => 0,
						'parent_id'  => 0,
					);
				},
			)
		);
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
		$types['report_created']  = array(
			'label' => __( 'Something was reported', 'clanbite' ),
			'icon'  => 'flag',
		);
		$types['report_response'] = array(
			'label' => __( 'Answer to your report', 'clanbite' ),
			'icon'  => 'flag',
		);

		return $types;
	}
}
