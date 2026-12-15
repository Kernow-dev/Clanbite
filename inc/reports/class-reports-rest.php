<?php
/**
 * REST routes of the reports system.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Reports;

defined( 'ABSPATH' ) || exit;

use WP_REST_Request;
use WP_REST_Response;

/**
 * `POST clanbite/v1/reports` (report something), `GET clanbite/v1/reports` (the queue) and `POST clanbite/v1/reports/{id}/handle`.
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
		register_rest_route(
			'clanbite/v1',
			'/reports',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'create' ),
					'permission_callback' => static fn(): bool => is_user_logged_in(),
					'args'                => array(
						'target_type' => array(
							'type'     => 'string',
							'required' => true,
						),
						'target_id'   => array(
							'type'     => 'integer',
							'required' => true,
						),
						'reason'      => array(
							'type'     => 'string',
							'required' => true,
						),
						'escalate'    => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'index' ),
					'permission_callback' => static fn(): bool => Service::can_access_queue( get_current_user_id() ),
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/reports/options',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'options' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
				'args'                => array(
					'target_type' => array(
						'type'     => 'string',
						'required' => true,
					),
					'target_id'   => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/reports/(?P<id>\d+)/handle',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => static fn(): bool => Service::can_access_queue( get_current_user_id() ),
			)
		);
	}

	/**
	 * Report something.
	 *
	 * @since 1.15.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		$id = Service::create( get_current_user_id(), (string) $request['target_type'], (int) $request['target_id'], (string) $request['reason'], (bool) $request['escalate'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$report = Service::get( (int) $id );

		return new WP_REST_Response(
			array(
				'id'        => $id,
				'ok'        => true,
				'escalated' => $report && ! empty( $report->escalated ),
			),
			201
		);
	}

	/**
	 * What the reporter may choose for one thing, before they send: whether they can keep the report for site moderators only.
	 *
	 * @since 1.15.1
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function options( WP_REST_Request $request ): WP_REST_Response {
		$type    = sanitize_key( (string) $request['target_type'] );
		$target  = \clanbite_get_report_target( $type );
		$content = $target ? call_user_func( $target['resolve'], (int) $request['target_id'] ) : null;

		return new WP_REST_Response( array( 'can_escalate' => is_array( $content ) && Service::can_escalate( $type, $content ) ) );
	}

	/**
	 * The queue.
	 *
	 * @since 1.15.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function index( WP_REST_Request $request ): WP_REST_Response {
		$viewer = get_current_user_id();
		$page   = max( 1, (int) $request->get_param( 'page' ) );
		$per    = max( 1, min( 100, (int) ( $request->get_param( 'per_page' ) ?: 20 ) ) ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- Zero means "not given".
		$data   = Service::list_for_viewer(
			$viewer,
			array(
				'status'   => (string) ( $request->get_param( 'status' ) ?: Service::PENDING ), // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- Empty means the default.
				'page'     => $page,
				'per_page' => $per,
				'type'     => (string) $request->get_param( 'target_type' ),
			)
		);

		return new WP_REST_Response(
			array(
				'reports'     => array_map( static fn( object $row ): array => self::present( $row, $viewer ), $data['rows'] ),
				'total'       => $data['total'],
				'page'        => $page,
				'per_page'    => $per,
				'total_pages' => max( 1, (int) ceil( max( 1, $data['total'] ) / $per ) ),
			)
		);
	}

	/**
	 * Act on a report.
	 *
	 * @since 1.15.0
	 *
	 * @param WP_REST_Request $request Request (the ID comes from the address).
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function handle( WP_REST_Request $request ) {
		$params = $request->get_url_params();
		$body   = $request->get_json_params();
		$done   = Service::handle( (int) ( $params['id'] ?? 0 ), get_current_user_id(), is_array( $body ) ? $body : array() );
		if ( is_wp_error( $done ) ) {
			return $done;
		}

		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * A report as the queue shows it to one person.
	 *
	 * @since 1.15.0
	 *
	 * @param object $row    Report row.
	 * @param int    $viewer Person looking.
	 * @return array<string, mixed>
	 */
	public static function present( object $row, int $viewer ): array {
		$target  = \clanbite_get_report_target( (string) $row->target_type );
		$content = $target ? call_user_func( $target['resolve'], (int) $row->target_id ) : array();
		$content = is_array( $content ) ? $content : array();
		$name    = static fn( int $id ): string => $id > 0 ? \clanbite_get_player_name( $id, array( 'context' => 'report' ) ) : '';
		$actions = array();
		foreach ( Service::actions_for( $viewer, $row ) as $id => $action ) {
			$actions[] = array(
				'id'    => (string) $id,
				'label' => (string) $action['label'],
			);
		}

		return array(
			'id'                 => (int) $row->id,
			'status'             => (string) $row->status,
			'target_type'        => (string) $row->target_type,
			'target_label'       => $target ? (string) $target['label'] : (string) $row->target_type,
			'target_id'          => (int) $row->target_id,
			'title'              => (string) ( $content['title'] ?? '' ),
			'excerpt'            => (string) ( $content['excerpt'] ?? '' ),
			'url'                => (string) ( $content['url'] ?? '' ),
			'gone'               => array() === $content,
			'author_id'          => (int) ( $content['author_id'] ?? 0 ),
			'author_name'        => $name( (int) ( $content['author_id'] ?? 0 ) ),
			'reporter_id'        => (int) $row->reporter_id,
			'reporter_name'      => $name( (int) $row->reporter_id ),
			'reason'             => (string) $row->reason,
			'moderator_response' => (string) $row->moderator_response,
			'handled_by_name'    => $name( (int) $row->handled_by ),
			'escalated'          => ! empty( $row->escalated ),
			'created_at'         => (string) $row->created_at,
			'handled_at'         => (string) $row->handled_at,
			'can_handle'         => Service::can_handle( $viewer, $row ),
			'actions'            => $actions,
		);
	}
}
