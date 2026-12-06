<?php
/**
 * REST routes for the match feed, the live scorer and the reporting servers.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * - `GET clanbite/v1/matches/{id}/events` the feed as the viewer may see it, with the timeline markup in `html`.
 * - `POST clanbite/v1/matches/{id}/events` score a match (live scorer).
 * - `DELETE clanbite/v1/matches/{id}/events/{event}` take an event back.
 * - `clanbite/v1/admin/match-sources` manage reporting servers (site owner).
 *
 * @since 1.13.0
 */
final class Match_Events_Rest {

	/**
	 * Matches extension.
	 *
	 * @var Matches
	 */
	private Matches $matches;

	/**
	 * Constructor.
	 *
	 * @param Matches $matches Matches extension.
	 */
	public function __construct( Matches $matches ) {
		$this->matches = $matches;
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			'clanbite/v1',
			'/matches/(?P<id>\d+)/events',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'read' ),
					// Public: match visibility is checked in the callback.
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => 'is_user_logged_in',
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/matches/(?P<id>\d+)/events/(?P<event>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'remove' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);

		$admin = static fn(): bool => current_user_can( (string) apply_filters( 'clanbite_admin_rest_manage_capability', 'manage_options' ) );
		register_rest_route(
			'clanbite/v1',
			'/admin/match-sources',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'sources' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => static fn( WP_REST_Request $request ) => rest_ensure_response( Report_Sources::create( (array) $request->get_json_params() ) ),
					'permission_callback' => $admin,
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/admin/match-sources/(?P<source>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => static fn( WP_REST_Request $request ) => rest_ensure_response( Report_Sources::update( (int) $request->get_url_params()['source'], (array) $request->get_json_params() ) ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => static fn( WP_REST_Request $request ) => rest_ensure_response( Report_Sources::delete( (int) $request->get_url_params()['source'] ) ),
					'permission_callback' => $admin,
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/admin/match-sources/(?P<source>\d+)/secret',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static fn( WP_REST_Request $request ) => rest_ensure_response( Report_Sources::rotate( (int) $request->get_url_params()['source'] ) ),
				'permission_callback' => $admin,
			)
		);
	}

	/**
	 * The feed of a match.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function read( WP_REST_Request $request ) {
		$match = $this->visible_match( (int) $request->get_url_params()['id'] );

		return is_wp_error( $match ) ? $match : $this->answer( $match );
	}

	/**
	 * Add an event from the live scorer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ) {
		$match = $this->visible_match( (int) $request->get_url_params()['id'] );
		if ( is_wp_error( $match ) ) {
			return $match;
		}
		$user      = get_current_user_id();
		$authority = Match_Events_View::scorer_authority( $match, $user );
		if ( '' === $authority ) {
			return new WP_Error( 'not_allowed', __( 'You cannot score this match.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$starts = strtotime( (string) get_post_meta( $match, 'clanbite_match_scheduled_at', true ) . ' UTC' );
		if ( false !== $starts && $starts > time() + HOUR_IN_SECONDS && Matches::STATUS_LIVE !== get_post_meta( $match, 'clanbite_match_status', true ) ) {
			return new WP_Error( 'too_early', __( 'Scoring opens an hour before the match.', 'clanbite' ), array( 'status' => 409 ) );
		}
		$input = (array) $request->get_json_params();
		$event = Match_Events::normalize( $match, $input, true );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		// The page sends its own ID for each tap, so a retry on a poor connection does not score twice.
		$tap    = isset( $input['tap'] ) && is_string( $input['tap'] ) && 1 === preg_match( '/^[A-Za-z0-9-]{8,40}$/', $input['tap'] ) ? 'u' . $user . ':' . $input['tap'] : null;
		$stored = Match_Events::add(
			$match,
			$event,
			array(
				'authority'   => $authority,
				'actor_id'    => $user,
				'external_id' => $tap,
			)
		);
		if ( is_wp_error( $stored ) && 'duplicate' !== $stored->get_error_code() ) {
			return $stored;
		}

		return $this->answer( $match );
	}

	/**
	 * Take an event back.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove( WP_REST_Request $request ) {
		$match = $this->visible_match( (int) $request->get_url_params()['id'] );
		if ( is_wp_error( $match ) ) {
			return $match;
		}
		$user      = get_current_user_id();
		$authority = Match_Events_View::scorer_authority( $match, $user );
		$event     = Match_Events::get( (int) $request->get_url_params()['event'] );
		// Officials may correct anything public; a team's scorer only what teams scored.
		$allowed = '' !== $authority && $event && $event['match_id'] === $match
			&& ( Match_Events::AUTHORITY_OFFICIAL === $authority || Match_Events::AUTHORITY_SHARED === $event['authority'] );
		if ( ! $allowed ) {
			return new WP_Error( 'not_allowed', __( 'You cannot remove that event.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$done = Match_Events::void( $match, $event['id'], $user );

		return is_wp_error( $done ) ? $done : $this->answer( $match );
	}

	/**
	 * The reporting servers, for the admin screen.
	 *
	 * @return WP_REST_Response
	 */
	public function sources() {
		return rest_ensure_response(
			array(
				'listening' => Report_Sources::listener_enabled(),
				'sources'   => array_values( array_map( array( Report_Sources::class, 'public_data' ), Report_Sources::all() ) ),
				'adapters'  => array_map( static fn( array $adapter ): string => (string) $adapter['label'], Report_Webhook::adapters() ),
				'teams'     => array_map(
					static fn( $team ): array => array(
						'id'   => (int) $team->ID,
						'name' => wp_specialchars_decode( $team->post_title, ENT_QUOTES ),
					),
					get_posts(
						array(
							'post_type'   => 'clanbite_team',
							'post_status' => 'publish',
							'numberposts' => 200,
							'orderby'     => 'title',
							'order'       => 'ASC',
						)
					)
				),
			)
		);
	}

	/**
	 * A match the current visitor may see.
	 *
	 * @param int $match_id Match post ID.
	 * @return int|WP_Error
	 */
	private function visible_match( int $match_id ) {
		$post = get_post( $match_id );
		if ( ! $post || 'clanbite_match' !== $post->post_type || ! $this->matches->viewer_can_see_match( $post, get_current_user_id() ) ) {
			return new WP_Error( 'not_found', __( 'Match not found.', 'clanbite' ), array( 'status' => 404 ) );
		}

		return $match_id;
	}

	/**
	 * The feed as a response.
	 *
	 * @param int $match_id Match post ID.
	 * @return WP_REST_Response
	 */
	private function answer( int $match_id ) {
		$view         = Match_Events_View::view( $match_id, get_current_user_id() );
		$view['html'] = Match_Events_View::html( $view );
		$response     = rest_ensure_response( $view );
		if ( is_user_logged_in() ) {
			$response->header( 'Cache-Control', 'no-store, private' );
		}

		return $response;
	}
}
