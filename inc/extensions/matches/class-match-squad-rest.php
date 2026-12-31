<?php
/**
 * REST routes for a match's squad.
 *
 * `GET clanbite/v1/matches/{id}/squad` reads both squads as the signed-in person may see them (see {@see Match_Squad::view()}), and
 * `POST clanbite/v1/matches/{id}/squad/{side}` picks and publishes one side's squad (team managers only).
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the squad routes.
 */
class Match_Squad_Rest {

	/**
	 * Hook the routes.
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the routes.
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			'clanbite/v1',
			'/matches/(?P<id>\\d+)/squad',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'read' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/matches/(?P<id>\\d+)/squad/(?P<side>home|away)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'write' ),
				'permission_callback' => array( self::class, 'can_write' ),
			)
		);
	}

	/**
	 * Read both squads. The same plain answer whether the match does not exist or cannot be seen.
	 *
	 * @since 1.16.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function read( WP_REST_Request $request ) {
		$match_id = absint( $request->get_url_params()['id'] ?? 0 );
		$view     = Match_Squad::view( $match_id, get_current_user_id() );
		if ( array() === $view ) {
			return new WP_Error( 'clanbite_squad_not_found', __( 'That match was not found.', 'clanbite' ), array( 'status' => 404 ) );
		}

		return new WP_REST_Response( $view );
	}

	/**
	 * Only signed-in managers of the side's team may write; the match must be visible to them.
	 *
	 * @since 1.16.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function can_write( WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'clanbite_not_logged_in', __( 'You must be signed in.', 'clanbite' ), array( 'status' => 401 ) );
		}
		$params = $request->get_url_params();
		if ( ! Match_Squad::can_manage( absint( $params['id'] ?? 0 ), (string) ( $params['side'] ?? '' ), get_current_user_id() ) ) {
			return new WP_Error( 'clanbite_squad_forbidden', __( 'You cannot pick this team’s squad.', 'clanbite' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Save one side's squad, and answer with both as this person now sees them.
	 *
	 * The match and the side come from the address; the body only has the picks, so a body cannot name another match.
	 *
	 * @since 1.16.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function write( WP_REST_Request $request ) {
		$params   = $request->get_url_params();
		$match_id = absint( $params['id'] ?? 0 );
		$saved    = Match_Squad::save( $match_id, (string) ( $params['side'] ?? '' ), (array) $request->get_json_params(), get_current_user_id() );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return new WP_REST_Response( Match_Squad::view( $match_id, get_current_user_id() ) );
	}
}
