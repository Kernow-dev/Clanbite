<?php
/**
 * The routes the Messages tab uses to read and write challenge conversations.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Teams;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches\Evidence_Files;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * `clanbite/v1/teams/{team}/threads`, `clanbite/v1/challenge-threads/{id}` and the actions on it. Every route requires a signed-in
 * captain of one of the two teams ({@see Challenge_Threads::side_of()}); what a person sees is decided here, once, by their side.
 * Pictures are served only to those captains, at `/?clanbite_thread_file={thread}&file={id}`.
 *
 * @since 1.13.1
 */
final class Challenge_Thread_Rest {

	private const BASE = 'challenge-threads';

	/**
	 * Hook the routes and the picture download.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'template_redirect', array( $this, 'maybe_serve_file' ), 1 );
	}

	/**
	 * How many messages wait for the signed-in captain, and the Messages tab's text for that number.
	 *
	 * @return WP_REST_Response
	 */
	public static function unread(): \WP_REST_Response {
		$count = Challenge_Threads::unread_total( get_current_user_id() );

		return new \WP_REST_Response(
			array(
				'unread' => $count,
				'label'  => Challenge_Threads::tab_text( $count ),
			)
		);
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function routes(): void {
		$in = static fn( string $cb ): array => array(
			'callback'            => array( self::class, $cb ),
			'permission_callback' => 'is_user_logged_in',
		);
		register_rest_route( 'clanbite/v1', '/challenge-threads/unread', array( 'methods' => WP_REST_Server::READABLE ) + $in( 'unread' ) );
		register_rest_route( 'clanbite/v1', '/teams/(?P<team>\d+)/threads', array( 'methods' => WP_REST_Server::READABLE ) + $in( 'index' ) );
		register_rest_route( 'clanbite/v1', '/teams/(?P<team>\d+)/thread-blocks', array( 'methods' => WP_REST_Server::READABLE ) + $in( 'blocks' ) );
		register_rest_route( 'clanbite/v1', '/teams/(?P<team>\d+)/thread-blocks/(?P<block>\d+)', array( 'methods' => WP_REST_Server::DELETABLE ) + $in( 'unblock' ) );
		register_rest_route( 'clanbite/v1', '/' . self::BASE . '/(?P<id>\d+)', array( 'methods' => WP_REST_Server::READABLE ) + $in( 'show' ) );
		register_rest_route( 'clanbite/v1', '/' . self::BASE . '/(?P<id>\d+)', array( 'methods' => WP_REST_Server::DELETABLE ) + $in( 'delete' ) );
		register_rest_route( 'clanbite/v1', '/' . self::BASE . '/(?P<id>\d+)/messages', array( 'methods' => WP_REST_Server::CREATABLE ) + $in( 'post' ) );
		register_rest_route( 'clanbite/v1', '/' . self::BASE . '/(?P<id>\d+)/messages/(?P<message>\d+)/retry', array( 'methods' => WP_REST_Server::CREATABLE ) + $in( 'retry' ) );
		register_rest_route( 'clanbite/v1', '/' . self::BASE . '/(?P<id>\d+)/outcome', array( 'methods' => WP_REST_Server::CREATABLE ) + $in( 'outcome' ) );
		register_rest_route( 'clanbite/v1', '/' . self::BASE . '/(?P<id>\d+)/confirm', array( 'methods' => WP_REST_Server::CREATABLE ) + $in( 'confirm' ) );
		register_rest_route( 'clanbite/v1', '/' . self::BASE . '/(?P<id>\d+)/block', array( 'methods' => WP_REST_Server::CREATABLE ) + $in( 'block' ) );
	}

	/**
	 * The thread in the address, and the viewer's side of it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{0: array<string, mixed>, 1: string}|WP_Error
	 */
	private static function open( WP_REST_Request $request ) {
		$thread = Challenge_Threads::get( (int) ( $request->get_url_params()['id'] ?? 0 ) );
		$side   = $thread ? Challenge_Threads::side_of( $thread, get_current_user_id() ) : '';
		$hidden = $thread && ( 'a' === $side ? ! empty( $thread['hidden_local'] ) : ! empty( $thread['hidden_peer'] ) );
		if ( ! $thread || '' === $side || $hidden ) {
			return new WP_Error( 'not_found', __( 'That conversation does not exist.', 'clanbite' ), array( 'status' => 404 ) );
		}

		return array( $thread, $side );
	}

	/**
	 * The team a viewer speaks for in a thread.
	 *
	 * @param array<string, mixed> $thread Thread.
	 * @param string               $side   Viewer's side.
	 * @return int
	 */
	private static function my_team( array $thread, string $side ): int {
		return 'a' === $side ? (int) $thread['local_team_id'] : (int) $thread['peer_team_id'];
	}

	/**
	 * A team's conversations.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function index( WP_REST_Request $request ) {
		$team = (int) $request->get_url_params()['team'];
		if ( 'clanbite_team' !== get_post_type( $team ) || ! clanbite_teams_user_can_manage( $team ) ) {
			return new WP_Error( 'forbidden', __( 'Only the captains of this team can read its conversations.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$out = array();
		foreach ( Challenge_Threads::for_team( $team ) as $thread ) {
			$side  = (int) $thread['local_team_id'] === $team ? 'a' : 'b';
			$last  = Challenge_Threads::messages( (int) $thread['id'], max( 0, (int) $thread['last_message_id'] - 1 ), 1 );
			$out[] = self::summary( $thread, $side, $last ? $last[0] : null );
		}

		return rest_ensure_response( array( 'threads' => $out ) );
	}

	/**
	 * A thread as the list shows it.
	 *
	 * @param array<string, mixed>      $thread  Thread.
	 * @param string                    $side    Viewer's side.
	 * @param array<string, mixed>|null $last    Last message.
	 * @return array<string, mixed>
	 */
	private static function summary( array $thread, string $side, ?array $last ): array {
		$other = self::other_party( $thread, $side );

		return array(
			'id'        => (int) $thread['id'],
			'other'     => $other,
			'status'    => (string) $thread['status'],
			'role'      => (string) $thread['role'],
			'confirmed' => ! empty( $thread['confirmed'] ),
			'muted'     => ! empty( $thread['muted'] ),
			'unread'    => Challenge_Threads::unread( $thread, get_current_user_id(), $side ),
			'updated'   => (int) strtotime( $thread['updated_gmt'] . ' UTC' ),
			'snippet'   => $last ? wp_trim_words( (string) $last['body'], 14 ) : '',
		);
	}

	/**
	 * The team on the other side.
	 *
	 * @param array<string, mixed> $thread Thread.
	 * @param string               $side   Viewer's side.
	 * @return array<string, mixed>
	 */
	private static function other_party( array $thread, string $side ): array {
		if ( 'b' === $side ) {
			$id = (int) $thread['local_team_id'];

			return array(
				'name' => wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES ),
				'url'  => (string) get_permalink( $id ),
				'logo' => function_exists( 'clanbite_teams_get_display_team_avatar' ) ? (string) clanbite_teams_get_display_team_avatar( $id, false, '', 'challenge_thread', 'small' ) : '',
				'site' => '',
			);
		}
		$site = (string) wp_parse_url( (string) $thread['peer_site'], PHP_URL_HOST );
		if ( '' === $thread['peer_site'] && (int) $thread['peer_team_id'] > 0 && function_exists( 'clanbite_teams_get_display_team_avatar' ) ) {
			return array(
				'name' => wp_specialchars_decode( get_the_title( (int) $thread['peer_team_id'] ), ENT_QUOTES ),
				'url'  => (string) get_permalink( (int) $thread['peer_team_id'] ),
				'logo' => (string) clanbite_teams_get_display_team_avatar( (int) $thread['peer_team_id'], false, '', 'challenge_thread', 'small' ),
				'site' => '',
			);
		}

		return array(
			'name' => (string) $thread['peer_team_name'],
			'url'  => (string) $thread['peer_team_url'],
			'logo' => (string) $thread['peer_logo_url'],
			'site' => $site,
		);
	}

	/**
	 * A conversation and its messages.
	 *
	 * @param WP_REST_Request $request Request. `after` limits to newer messages, `read` marks them read.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function show( WP_REST_Request $request ) {
		$opened = self::open( $request );
		if ( is_wp_error( $opened ) ) {
			return $opened;
		}
		list( $thread, $side ) = $opened;
		$after                 = absint( $request->get_param( 'after' ) );
		$messages              = array();
		foreach ( Challenge_Threads::messages( (int) $thread['id'], $after ) as $message ) {
			$messages[] = self::present( $thread, $message, $side );
		}
		if ( $messages && rest_sanitize_boolean( $request->get_param( 'read' ) ) ) {
			Challenge_Threads::mark_read( (int) $thread['id'], get_current_user_id(), (int) end( $messages )['id'] );
		}
		$mine    = self::my_team( $thread, $side );
		$teams   = clanbite_teams();
		$can_dec = 'host' === $thread['role'] && 'a' === $side && 'pending' === $thread['status'] && $teams && $teams->user_is_team_admin_on_frontend( (int) $thread['local_team_id'] );
		$match   = (int) $thread['match_id'];

		return rest_ensure_response(
			array(
				'id'           => (int) $thread['id'],
				'me'           => $side,
				'myTeam'       => wp_specialchars_decode( get_the_title( $mine ), ENT_QUOTES ),
				'other'        => self::other_party( $thread, $side ),
				'status'       => (string) $thread['status'],
				'role'         => (string) $thread['role'],
				'confirmed'    => ! empty( $thread['confirmed'] ) || '' === $thread['peer_site'],
				'muted'        => ! empty( $thread['muted'] ),
				'remote'       => '' !== $thread['peer_site'],
				'matchUrl'     => $match > 0 ? (string) get_permalink( $match ) : '',
				'agreed'       => self::present_agreed( $thread ),
				'canWrite'     => empty( $thread['muted'] ) && ! in_array( $thread['status'], array( 'declined', 'closed' ), true ) && ( '' === $thread['peer_site'] || ! empty( $thread['confirmed'] ) ),
				'canDecide'    => (bool) $can_dec,
				'hasGames'     => class_exists( \Kernowdev\Clanbite\Extensions\Matches\Games::class ) && \Kernowdev\Clanbite\Extensions\Matches\Games::count() > 0,
				'matchGame'    => self::match_game( $thread ),
				'canReason'    => Challenge_Threads::reason_allowed( $thread, $side ) && empty( $thread['muted'] ),
				'canBlockSite' => '' !== $thread['peer_site'] && current_user_can( 'manage_options' ),
				'messages'     => $messages,
				'cursor'       => (int) $thread['last_message_id'],
			)
		);
	}

	/**
	 * The game of a conversation's match (or the one agreed), with its modes and maps, for the proposal form.
	 *
	 * @param array<string, mixed> $thread Thread.
	 * @return array<string, mixed>|null
	 */
	private static function match_game( array $thread ): ?array {
		if ( ! class_exists( \Kernowdev\Clanbite\Extensions\Matches\Games::class ) ) {
			return null;
		}
		$game = (int) $thread['match_id'] > 0 ? \Kernowdev\Clanbite\Extensions\Matches\Games::for_match( (int) $thread['match_id'] )['game'] : null;
		if ( ! $game && ! empty( $thread['agreed']['game'] ) ) {
			$game = \Kernowdev\Clanbite\Extensions\Matches\Games::find_by_name( (string) $thread['agreed']['game'] );
		}

		return $game ? array(
			'name'  => (string) $game['name'],
			'modes' => (array) $game['modes'],
			'maps'  => (array) $game['maps'],
		) : null;
	}

	/**
	 * What was agreed, in a form to show.
	 *
	 * @param array<string, mixed> $thread Thread.
	 * @return array<string, mixed>
	 */
	private static function present_agreed( array $thread ): array {
		$agreed = (array) $thread['agreed'];
		$out    = array();
		if ( isset( $agreed['host'] ) ) {
			$out['host'] = (string) $agreed['host'];
		}
		if ( ! empty( $agreed['time'] ) ) {
			$out['time'] = (int) strtotime( (string) $agreed['time'] . ' UTC' );
		}
		foreach ( array( 'game', 'mode', 'map' ) as $key ) {
			if ( ! empty( $agreed[ $key ] ) ) {
				$out[ $key ] = (string) $agreed[ $key ];
			}
		}
		if ( ! empty( $agreed['custom'] ) ) {
			$out['custom'] = (array) $agreed['custom'];
		}

		return $out;
	}

	/**
	 * A message as the viewer sees it.
	 *
	 * @param array<string, mixed> $thread  Thread.
	 * @param array<string, mixed> $message Message.
	 * @param string               $side    Viewer's side.
	 * @return array<string, mixed>
	 */
	private static function present( array $thread, array $message, string $side ): array {
		$files = array();
		foreach ( (array) ( $message['data']['files'] ?? array() ) as $file ) {
			$files[] = array(
				'name' => (string) $file['name'],
				'url'  => add_query_arg(
					array(
						'clanbite_thread_file' => (int) $thread['id'],
						'file'                 => (string) $file['id'],
					),
					home_url( '/' )
				),
			);
		}
		$data = array_diff_key( (array) $message['data'], array( 'files' => 1 ) );
		$out  = array(
			'id'       => (int) $message['id'],
			'uid'      => (string) $message['uid'],
			'mine'     => $message['side'] === $side,
			'kind'     => (string) $message['kind'],
			'author'   => (string) $message['author_name'],
			'body'     => (string) $message['body'],
			'data'     => $data,
			'files'    => $files,
			'time'     => (int) strtotime( $message['created_gmt'] . ' UTC' ),
			'delivery' => $message['side'] === $side ? (string) $message['delivery'] : '',
		);
		if ( 'proposal' === $message['kind'] ) {
			$out['state'] = Challenge_Threads::proposal_state( (int) $thread['id'], $message );
		}

		return $out;
	}

	/**
	 * Write a message.
	 *
	 * @param WP_REST_Request $request Request: `kind`, `body`, `data`, and pictures as `files`.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function post( WP_REST_Request $request ) {
		$opened = self::open( $request );
		if ( is_wp_error( $opened ) ) {
			return $opened;
		}
		$json  = (array) $request->get_json_params();
		$param = static fn( string $key, $fallback = '' ) => $json[ $key ] ?? $request->get_param( $key ) ?? $fallback;
		$data  = $param( 'data', array() );
		$data  = is_string( $data ) ? (array) json_decode( $data, true ) : (array) $data;
		$id    = Challenge_Threads::post( $opened[0], get_current_user_id(), (string) $param( 'kind', 'text' ), (string) $param( 'body', '' ), $data, self::uploaded_files( $request ) );

		return is_wp_error( $id ) ? $id : self::show( self::after( $request, (int) $id - 1 ) );
	}

	/**
	 * A copy of a request that asks for messages after one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param int             $after   Message ID.
	 * @return WP_REST_Request
	 */
	private static function after( WP_REST_Request $request, int $after ): WP_REST_Request {
		$copy = new WP_REST_Request( 'GET', $request->get_route() );
		$copy->set_url_params( $request->get_url_params() );
		$copy->set_param( 'after', max( 0, $after ) );
		$copy->set_param( 'read', true );

		return $copy;
	}

	/**
	 * Pictures sent with a request, one entry each.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<int, array<string, mixed>>
	 */
	private static function uploaded_files( WP_REST_Request $request ): array {
		$sent = (array) ( $request->get_file_params()['files'] ?? array() );
		if ( ! isset( $sent['tmp_name'] ) ) {
			return array();
		}
		if ( ! is_array( $sent['tmp_name'] ) ) {
			return '' === (string) $sent['tmp_name'] ? array() : array( $sent );
		}
		$files = array();
		foreach ( array_keys( $sent['tmp_name'] ) as $i ) {
			if ( UPLOAD_ERR_NO_FILE === (int) ( $sent['error'][ $i ] ?? UPLOAD_ERR_OK ) ) {
				continue;
			}
			$files[] = array(
				'name'     => $sent['name'][ $i ] ?? '',
				'tmp_name' => $sent['tmp_name'][ $i ] ?? '',
				'size'     => $sent['size'][ $i ] ?? 0,
				'error'    => $sent['error'][ $i ] ?? UPLOAD_ERR_NO_FILE,
			);
		}

		return $files;
	}

	/**
	 * Try again to deliver a message that did not arrive.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function retry( WP_REST_Request $request ) {
		$opened  = self::open( $request );
		$message = Challenge_Threads::message( (int) ( $request->get_url_params()['message'] ?? 0 ) );
		if ( is_wp_error( $opened ) || ! $message || (int) $message['thread_id'] !== (int) $opened[0]['id'] || $message['side'] !== $opened[1] || 'failed' !== $message['delivery'] ) {
			return is_wp_error( $opened ) ? $opened : new WP_Error( 'not_found', __( 'That message cannot be sent again.', 'clanbite' ), array( 'status' => 404 ) );
		}
		Challenge_Threads::update_message(
			(int) $message['id'],
			array(
				'delivery' => 'queued',
				'attempts' => 0,
			)
		);
		Challenge_Thread_Peer::schedule( (int) $message['id'], 0 );

		return rest_ensure_response( array( 'queued' => true ) );
	}

	/**
	 * Accept or decline the challenge, with a reason.
	 *
	 * @param WP_REST_Request $request Request: `answer` (`accept` or `decline`) and `reason`.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function outcome( WP_REST_Request $request ) {
		$opened = self::open( $request );
		if ( is_wp_error( $opened ) ) {
			return $opened;
		}
		$thread = $opened[0];
		$teams  = clanbite_teams();
		if ( 'host' !== $thread['role'] || 'a' !== $opened[1] || 'pending' !== $thread['status'] || ! $teams || ! $teams->user_is_team_admin_on_frontend( (int) $thread['local_team_id'] ) ) {
			return new WP_Error( 'forbidden', __( 'Only an admin of the challenged team can answer a pending challenge.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$answer = (string) $request->get_param( 'answer' );
		set_transient( 'clanbite_thr_reason_' . (int) $thread['id'], mb_substr( sanitize_textarea_field( (string) $request->get_param( 'reason' ) ), 0, 1000 ), MINUTE_IN_SECONDS );
		$result = 'accept' === $answer
			? Team_Challenges::handle_notification_accept( (object) array( 'object_id' => (int) $thread['challenge_id'] ), get_current_user_id() )
			: Team_Challenges::handle_notification_decline( (object) array( 'object_id' => (int) $thread['challenge_id'] ), get_current_user_id() );
		if ( empty( $result['success'] ) ) {
			return new WP_Error( 'failed', (string) ( $result['message'] ?? __( 'That did not work.', 'clanbite' ) ), array( 'status' => 409 ) );
		}

		return self::show( self::after( $request, 0 ) );
	}

	/**
	 * Say the team did send the challenge it was named in.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function confirm( WP_REST_Request $request ) {
		$opened = self::open( $request );
		if ( is_wp_error( $opened ) ) {
			return $opened;
		}
		Challenge_Threads::update( (int) $opened[0]['id'], array( 'confirmed' => 1 ) );

		return self::show( self::after( $request, 0 ) );
	}

	/**
	 * Block the other team, or (for an administrator) its whole site.
	 *
	 * @param WP_REST_Request $request Request: `scope` is `team` (default) or `site`.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function block( WP_REST_Request $request ) {
		$opened = self::open( $request );
		if ( is_wp_error( $opened ) ) {
			return $opened;
		}
		list( $thread, $side ) = $opened;
		$name                  = (string) self::other_party( $thread, $side )['name'];
		if ( 'site' === $request->get_param( 'scope' ) ) {
			if ( ! current_user_can( 'manage_options' ) || '' === $thread['peer_site'] ) {
				return new WP_Error( 'forbidden', __( 'Only a site administrator can block a whole site.', 'clanbite' ), array( 'status' => 403 ) );
			}
			Challenge_Blocks::add( 0, (string) $thread['peer_site'], 0, (string) wp_parse_url( (string) $thread['peer_site'], PHP_URL_HOST ), get_current_user_id() );
		} elseif ( 'b' === $side ) {
			Challenge_Blocks::add( (int) $thread['peer_team_id'], '', (int) $thread['local_team_id'], $name, get_current_user_id() );
		} else {
			Challenge_Blocks::add( (int) $thread['local_team_id'], (string) $thread['peer_site'], (int) $thread['peer_team_id'], $name, get_current_user_id() );
		}
		Challenge_Threads::update( (int) $thread['id'], array( 'muted' => 1 ) );

		return self::show( self::after( $request, 0 ) );
	}

	/**
	 * A team's blocks.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function blocks( WP_REST_Request $request ) {
		$team = (int) $request->get_url_params()['team'];
		if ( 'clanbite_team' !== get_post_type( $team ) || ! clanbite_teams_user_can_manage( $team ) ) {
			return new WP_Error( 'forbidden', __( 'Only the captains of this team can see its blocks.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$rows = Challenge_Blocks::for_team( $team );
		if ( current_user_can( 'manage_options' ) ) {
			$rows = array_merge( $rows, Challenge_Blocks::for_team( 0 ) );
		}

		return rest_ensure_response(
			array(
				'blocks' => array_map(
					static fn( array $row ): array => array(
						'id'    => (int) $row['id'],
						'team'  => (int) $row['team_id'],
						'name'  => (string) $row['peer_name'],
						'site'  => (string) $row['peer_site'],
						'whole' => 0 === (int) $row['peer_team_id'],
					),
					$rows
				),
			)
		);
	}

	/**
	 * Lift a block. A muted conversation with that sender can be written in again.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function unblock( WP_REST_Request $request ) {
		$params = $request->get_url_params();
		$team   = (int) $params['team'];
		if ( 'clanbite_team' !== get_post_type( $team ) || ! clanbite_teams_user_can_manage( $team ) ) {
			return new WP_Error( 'forbidden', __( 'Only the captains of this team can lift its blocks.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$id    = (int) $params['block'];
		$owned = array_filter( Challenge_Blocks::for_team( $team ), static fn( array $row ): bool => (int) $row['id'] === $id );
		$site  = array_filter( Challenge_Blocks::for_team( 0 ), static fn( array $row ): bool => (int) $row['id'] === $id );
		if ( array() === $owned && ( array() === $site || ! current_user_can( 'manage_options' ) ) ) {
			return new WP_Error( 'not_found', __( 'That block does not exist.', 'clanbite' ), array( 'status' => 404 ) );
		}
		Challenge_Blocks::remove( $id, array() !== $owned ? $team : 0 );
		foreach ( Challenge_Threads::for_team( $team ) as $thread ) {
			if ( ! empty( $thread['muted'] ) && ! Challenge_Blocks::is_blocked( (int) $thread['local_team_id'], (string) $thread['peer_site'], (int) $thread['peer_team_id'] ) ) {
				Challenge_Threads::update( (int) $thread['id'], array( 'muted' => 0 ) );
			}
		}

		return rest_ensure_response( array( 'removed' => true ) );
	}

	/**
	 * Delete this team's copy of a conversation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function delete( WP_REST_Request $request ) {
		$opened = self::open( $request );
		if ( is_wp_error( $opened ) ) {
			return $opened;
		}
		Challenge_Threads::delete_copy( $opened[0], $opened[1] );

		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * Send a conversation's picture to a captain of one of its teams, or answer 404.
	 *
	 * @return void
	 */
	public function maybe_serve_file(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only download; who may see it is checked below.
		if ( ! isset( $_GET['clanbite_thread_file'] ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$thread_id = absint( wp_unslash( $_GET['clanbite_thread_file'] ) );
		$file_id   = isset( $_GET['file'] ) ? sanitize_key( wp_unslash( $_GET['file'] ) ) : '';
		// phpcs:enable
		$thread = is_user_logged_in() ? Challenge_Threads::get( $thread_id ) : null;
		$found  = null;
		if ( $thread && '' !== Challenge_Threads::side_of( $thread, get_current_user_id() ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $file_id ) ) {
			foreach ( Challenge_Threads::messages( $thread_id, 0, 500 ) as $message ) {
				foreach ( (array) ( $message['data']['files'] ?? array() ) as $file ) {
					if ( ( $file['id'] ?? '' ) === $file_id ) {
						$found = $file;
					}
				}
			}
		}
		$path = null === $found ? '' : Evidence_Files::path( $thread_id, $file_id, Challenge_Threads::FILE_AREA );
		if ( '' === $path || ! is_readable( $path ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		nocache_headers();
		header( 'Content-Type: ' . $found['mime'] );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'Referrer-Policy: no-referrer' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming a stored picture.
		exit;
	}
}
