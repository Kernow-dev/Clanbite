<?php
/**
 * Lists of players, teams and groups: the REST route behind search, sorting and "load more".
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register `GET clanbite/v1/lists`.
 *
 * Anyone may call it, but only with settings the server signed when it drew a list, and the source's privacy check runs again
 * for whoever is asking.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_list_register_rest_route(): void {
	register_rest_route(
		'clanbite/v1',
		'/lists',
		array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => 'clanbite_list_rest_page',
			'permission_callback' => '__return_true',
			'args'                => array(
				'payload'   => array(
					'type'     => 'string',
					'required' => true,
				),
				'signature' => array(
					'type'     => 'string',
					'required' => true,
				),
				'page'      => array(
					'type'    => 'integer',
					'default' => 1,
					'minimum' => 1,
					'maximum' => 1000,
				),
				'search'    => array(
					'type'    => 'string',
					'default' => '',
				),
				'sort'      => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'clanbite_list_register_rest_route' );

/**
 * One more page of a list.
 *
 * @since 1.10.0
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response|\WP_Error `html` (list entries), `total`, `hasMore`, `countText`.
 */
function clanbite_list_rest_page( \WP_REST_Request $request ) {
	$payload = (string) $request['payload'];
	if ( strlen( $payload ) > 8000 || ! hash_equals( clanbite_list_sign( $payload ), (string) $request['signature'] ) ) {
		return new \WP_Error( 'clanbite_list_signature', __( 'This list can no longer be loaded. Refresh the page.', 'clanbite' ), array( 'status' => 403 ) );
	}
	$data   = json_decode( (string) base64_decode( $payload, true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Signed transport, verified above.
	$type   = is_array( $data ) ? (string) ( $data['type'] ?? '' ) : '';
	$args   = clanbite_list_sanitize_args( is_array( $data ) ? (array) ( $data['args'] ?? array() ) : array(), $type );
	$source = clanbite_get_list_source( $args['source'] );
	if ( ! $source || $type !== $source['type'] ) {
		return new \WP_Error( 'clanbite_list_unknown', __( 'This list is not available.', 'clanbite' ), array( 'status' => 404 ) );
	}

	$subject = absint( $data['subject'] ?? 0 );
	$viewer  = get_current_user_id();
	if ( ! clanbite_list_can_view( $source, $subject, $viewer, $args['sourceArgs'] ) ) {
		return new \WP_Error( 'clanbite_list_forbidden', __( 'You cannot view this list.', 'clanbite' ), array( 'status' => $viewer > 0 ? 403 : 401 ) );
	}

	$sort    = (string) $request['sort'];
	$orderby = $args['enableSort'] && 'random' !== $sort && array_key_exists( $sort, clanbite_list_order_choices( $source ) ) ? $sort : $args['orderBy'];
	$search  = $args['enableSearch'] ? mb_substr( sanitize_text_field( (string) $request['search'] ), 0, 60 ) : '';
	$page    = (int) $request['page'];
	if ( $page > 1 && 'none' === $args['pagination'] ) {
		$page = 1;
	}

	$context = array(
		'source'     => $args['source'],
		'subject_id' => $subject,
		'viewer_id'  => $viewer,
		'args'       => $args['sourceArgs'],
		'search'     => $search,
		'orderby'    => $orderby,
		'offset'     => ( $page - 1 ) * $args['perPage'],
		'limit'      => $args['perPage'],
		'preview'    => false,
	);
	$result  = clanbite_list_query( $source, $context );

	$response = rest_ensure_response(
		array(
			'html'      => clanbite_list_items_html( $result['ids'], $type, $args, $context ),
			'total'     => $result['total'],
			'hasMore'   => 'none' !== $args['pagination'] && $context['offset'] + $args['perPage'] < $result['total'],
			'countText' => clanbite_list_count_text( $type, $result['total'] ),
		)
	);
	// What a list shows depends on who asks, so it must not be shared by caches.
	$response->header( 'Cache-Control', 'private, no-store' );

	return $response;
}
