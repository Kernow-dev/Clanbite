<?php
/**
 * Reporting servers that a team's managers add for their own team.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * `clanbite/v1/teams/{team}/report-sources`: a team's managers add, change, remove and re-key servers or bots that report that team's
 * matches. The site owner turns this on separately (Matches → Let team managers add their own reporting servers), and it needs the
 * report listener to be on.
 *
 * A team's server is never trusted: it can only add the team's own unofficial scoring to matches the team plays in, and never
 * settles a result. Every route checks the person manages that team and that the source belongs to it, so a manager can never reach
 * another team's or the site's servers. At most {@see Team_Report_Sources::LIMIT} per team.
 */
final class Team_Report_Sources {

	/**
	 * Most servers one team may have.
	 */
	public const LIMIT = 3;

	/**
	 * Hook the routes and the clean-up.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'before_delete_post', array( $this, 'team_deleted' ) );
		add_filter( 'clanbite_team_manage_form_sections', array( $this, 'manage_section' ), 10, 2 );
		add_filter( 'clanbite_team_manage_tab_descriptions', array( $this, 'manage_tab_description' ) );
	}

	/**
	 * The "Servers & updates" tab of the team manage form: where a manager adds the game servers and bots that report scores, and the
	 * addresses that receive the team's feed. Only when the site owner has allowed either.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $sections Sections so far.
	 * @param int   $team_id  The team.
	 * @return array<string, mixed>
	 */
	public function manage_section( $sections, $team_id = 0 ): array {
		$sections = is_array( $sections ) ? $sections : array();
		if ( ( Report_Sources::teams_may_add() || Team_Feed_Push::enabled() ) && function_exists( 'clanbite_teams_user_can_manage' ) && clanbite_teams_user_can_manage( (int) $team_id ) ) {
			$sections['servers'] = array(
				'title'    => __( 'Servers & updates', 'clanbite' ),
				'priority' => 35,
				'callback' => static function ( int $team_id ): void {
					echo do_blocks( '<!-- wp:clanbite/team-report-servers {"teamId":' . (int) $team_id . '} /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by the block, which escapes its own output.
				},
			);
		}

		return $sections;
	}

	/**
	 * The line under the "Servers & updates" tab.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $descriptions Descriptions so far.
	 * @return array<string, string>
	 */
	public function manage_tab_description( $descriptions ): array {
		$descriptions            = is_array( $descriptions ) ? $descriptions : array();
		$descriptions['servers'] = __( 'Game servers, bots and update addresses', 'clanbite' );

		return $descriptions;
	}

	/**
	 * Drop a deleted team's servers.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function team_deleted( $post_id ): void {
		if ( 'clanbite_team' === get_post_type( (int) $post_id ) ) {
			Report_Sources::delete_for_team( (int) $post_id );
		}
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$team = array(
			'team' => array(
				'type'     => 'integer',
				'required' => true,
			),
		);
		register_rest_route(
			'clanbite/v1',
			'/teams/(?P<team>\d+)/report-sources',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'may_manage' ),
					'args'                => $team,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'may_manage' ),
					'args'                => $team,
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/teams/(?P<team>\d+)/report-sources/(?P<source>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'may_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => array( $this, 'may_manage' ),
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/teams/(?P<team>\d+)/report-sources/(?P<source>\d+)/secret',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rotate' ),
				'permission_callback' => array( $this, 'may_manage' ),
			)
		);
	}

	/**
	 * Who may use the routes: a signed-in manager of that team, while the site allows it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function may_manage( WP_REST_Request $request ) {
		$team = (int) ( $request->get_url_params()['team'] ?? 0 );
		if ( ! is_user_logged_in() || ! function_exists( 'clanbite_teams_user_can_manage' ) || $team < 1 || 'clanbite_team' !== get_post_type( $team ) || ! clanbite_teams_user_can_manage( $team ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You cannot manage this team’s servers.', 'clanbite' ), array( 'status' => rest_authorization_required_code() ) );
		}
		if ( ! Report_Sources::teams_may_add() ) {
			return new WP_Error( 'servers_off', __( 'Team reporting servers are switched off on this site.', 'clanbite' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * The team's servers.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function index( WP_REST_Request $request ) {
		$team = (int) $request->get_url_params()['team'];

		return rest_ensure_response(
			array(
				'limit'    => self::LIMIT,
				'sources'  => array_values( array_map( array( Report_Sources::class, 'public_data' ), Report_Sources::for_team( $team ) ) ),
				'adapters' => array_map( static fn( array $adapter ): string => (string) $adapter['label'], Report_Webhook::adapters() ),
			)
		);
	}

	/**
	 * Add a server.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ) {
		$team = (int) $request->get_url_params()['team'];
		if ( count( Report_Sources::for_team( $team ) ) >= self::LIMIT ) {
			return new WP_Error( 'too_many', __( 'A team can have up to three reporting servers.', 'clanbite' ), array( 'status' => 409 ) );
		}

		return rest_ensure_response( Report_Sources::create( $this->fields( $request, $team ) + array( 'scope' => 'any' ) ) );
	}

	/**
	 * Change a server.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update( WP_REST_Request $request ) {
		$own = $this->own( $request );
		if ( is_wp_error( $own ) ) {
			return $own;
		}
		$input = $this->fields( $request, (int) $request->get_url_params()['team'] );
		if ( array_key_exists( 'enabled', (array) $request->get_json_params() ) ) {
			$input['enabled'] = rest_sanitize_boolean( $request->get_json_params()['enabled'] );
		}

		return rest_ensure_response( Report_Sources::update( $own, $input ) );
	}

	/**
	 * Remove a server.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete( WP_REST_Request $request ) {
		$own = $this->own( $request );

		return is_wp_error( $own ) ? $own : rest_ensure_response( Report_Sources::delete( $own ) );
	}

	/**
	 * Give a server a new secret.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function rotate( WP_REST_Request $request ) {
		$own = $this->own( $request );

		return is_wp_error( $own ) ? $own : rest_ensure_response( Report_Sources::rotate( $own ) );
	}

	/**
	 * The source in the address, if it belongs to the team in the address.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return int|WP_Error Source ID.
	 */
	private function own( WP_REST_Request $request ) {
		$params = $request->get_url_params();
		$id     = (int) ( $params['source'] ?? 0 );
		if ( $id < 1 || Report_Sources::team_of( $id ) !== (int) $params['team'] ) {
			return new WP_Error( 'not_found', __( 'That reporting server does not exist.', 'clanbite' ), array( 'status' => 404 ) );
		}

		return $id;
	}

	/**
	 * The fields a team manager may set. The team is always the one in the address, and a team's server is never trusted.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param int             $team    Team post ID.
	 * @return array<string, mixed>
	 */
	private function fields( WP_REST_Request $request, int $team ): array {
		$body   = (array) $request->get_json_params();
		$fields = array(
			'team_id' => $team,
			'trusted' => false,
		);
		foreach ( array( 'name', 'adapter', 'auth' ) as $key ) {
			if ( isset( $body[ $key ] ) && is_scalar( $body[ $key ] ) ) {
				$fields[ $key ] = (string) $body[ $key ];
			}
		}

		return $fields;
	}
}
