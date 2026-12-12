<?php
/**
 * REST routes of the invite system.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Invites;

defined( 'ABSPATH' ) || exit;

use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET/POST clanbite/v1/invite-links`, `POST clanbite/v1/invite-links/{id}/revoke` for the people who manage a team or group, and
 * `POST clanbite/v1/invites/{code}/accept` for the person joining. Every route is for signed-in people; what each may do is decided in
 * {@see Service}, so the routes and the pages can never disagree.
 *
 * @since 1.15.0
 */
final class Rest {

	/**
	 * Register the routes.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		$signed_in = static fn(): bool => is_user_logged_in();
		register_rest_route(
			'clanbite/v1',
			'/invite-links',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'index' ),
					'permission_callback' => $signed_in,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'create' ),
					'permission_callback' => $signed_in,
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/invite-links/(?P<id>\d+)/revoke',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'revoke' ),
				'permission_callback' => $signed_in,
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/invites/(?P<code>[a-z0-9]{8,32})/accept',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'accept' ),
				'permission_callback' => $signed_in,
			)
		);
	}

	/**
	 * A link as the manager's list shows it.
	 *
	 * @since 1.15.0
	 *
	 * @param object $link Link row.
	 * @return array<string, mixed>
	 */
	public static function present( object $link ): array {
		return array(
			'id'         => (int) $link->id,
			'code'       => (string) $link->code,
			'url'        => \clanbite_get_invite_link_url( (string) $link->code ),
			'state'      => Service::state( $link ),
			'note'       => (string) $link->note,
			'created_at' => (string) $link->created_at,
			'expires_at' => (string) $link->expires_at,
			'max_uses'   => null === $link->max_uses ? 0 : (int) $link->max_uses,
			'uses'       => (int) $link->uses,
			'creator_id' => (int) $link->creator_id,
		);
	}

	/**
	 * List the links of one team or group (for the people who may make them).
	 *
	 * @since 1.15.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function index( WP_REST_Request $request ) {
		$type   = sanitize_key( (string) $request->get_param( 'target_type' ) );
		$object = absint( $request->get_param( 'object_id' ) );
		$target = \clanbite_get_invite_target( $type );
		if ( ! $target || $object < 1 || ! call_user_func( $target['can_create'], $object, get_current_user_id() ) ) {
			return new \WP_Error( 'clanbite_invite_forbidden', __( 'You cannot see these invite links.', 'clanbite' ), array( 'status' => 403 ) );
		}

		return new WP_REST_Response(
			array(
				'links' => array_map( array( self::class, 'present' ), Service::links_for( $type, $object ) ),
				'joins' => Service::joins_for( $type, $object ),
			)
		);
	}

	/**
	 * Make a link.
	 *
	 * @since 1.15.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		$link = Service::create(
			sanitize_key( (string) $request->get_param( 'target_type' ) ),
			absint( $request->get_param( 'object_id' ) ),
			get_current_user_id(),
			array(
				'expires' => (string) $request->get_param( 'expires' ),
				'uses'    => (int) $request->get_param( 'uses' ),
				'note'    => (string) $request->get_param( 'note' ),
			)
		);
		if ( is_wp_error( $link ) ) {
			return $link;
		}

		return new WP_REST_Response( self::present( $link ), 201 );
	}

	/**
	 * Take a link away.
	 *
	 * @since 1.15.0
	 *
	 * @param WP_REST_Request $request Request (the ID comes from the address).
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function revoke( WP_REST_Request $request ) {
		$params = $request->get_url_params();
		$done   = Service::revoke( (int) ( $params['id'] ?? 0 ), get_current_user_id() );

		return is_wp_error( $done ) ? $done : new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Accept an invitation.
	 *
	 * @since 1.15.0
	 *
	 * @param WP_REST_Request $request Request (the code comes from the address).
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function accept( WP_REST_Request $request ) {
		$params = $request->get_url_params();
		$result = Service::redeem( (string) ( $params['code'] ?? '' ), get_current_user_id() );

		return is_wp_error( $result ) ? $result : new WP_REST_Response( array_merge( array( 'ok' => true ), $result ) );
	}
}
