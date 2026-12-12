<?php
/**
 * REST routes for match result confirmation and disputes.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * `clanbite/v1/matches/{id}/result`: read where a result stands; report, add evidence, decide and appeal.
 *
 * Everything a viewer may know comes from {@see Result_Rest::view()}, which the match page block uses too, so the rule that
 * neither team sees the other's score early lives in one place.
 *
 * @since 1.13.0
 */
final class Result_Rest {

	/**
	 * Matches extension.
	 *
	 * @var Matches
	 */
	private Matches $matches;

	/**
	 * Result rules.
	 *
	 * @var Result_Disputes
	 */
	private Result_Disputes $disputes;

	/**
	 * Constructor.
	 *
	 * @param Matches         $matches  Matches extension.
	 * @param Result_Disputes $disputes Result rules.
	 */
	public function __construct( Matches $matches, Result_Disputes $disputes ) {
		$this->matches  = $matches;
		$this->disputes = $disputes;
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$base = '/matches/(?P<id>\d+)/result';
		register_rest_route(
			'clanbite/v1',
			$base,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_result' ),
				'permission_callback' => array( $this, 'can_read' ),
			)
		);
		$writes = array(
			'report'   => array(
				'home' => array(
					'type'     => 'integer',
					'required' => true,
					'minimum'  => 0,
				),
				'away' => array(
					'type'     => 'integer',
					'required' => true,
					'minimum'  => 0,
				),
				'note' => array(
					'type'    => 'string',
					'default' => '',
				),
			),
			'evidence' => array(
				'text'  => array(
					'type'    => 'string',
					'default' => '',
				),
				'links' => array(
					'type'    => 'array',
					'items'   => array( 'type' => 'string' ),
					'default' => array(),
				),
			),
			'decision' => array(
				'home'       => array(
					'type'     => 'integer',
					'required' => true,
					'minimum'  => 0,
				),
				'away'       => array(
					'type'     => 'integer',
					'required' => true,
					'minimum'  => 0,
				),
				'reason'     => array(
					'type'     => 'string',
					'required' => true,
				),
				'finding'    => array(
					'type'    => 'string',
					'enum'    => array( 'none', 'mistake', 'false_report' ),
					'default' => 'none',
				),
				'fault_team' => array(
					'type'    => 'integer',
					'default' => 0,
				),
				'ban_days'   => array(
					'type'    => 'integer',
					'default' => 0,
					'minimum' => 0,
					'maximum' => 365,
				),
			),
			'appeal'   => array(
				'reason' => array(
					'type'     => 'string',
					'required' => true,
				),
			),
		);
		foreach ( $writes as $action => $args ) {
			register_rest_route(
				'clanbite/v1',
				$base . '/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'post_' . $action ),
					// Who may do what depends on the match; each rule checks it.
					'permission_callback' => 'is_user_logged_in',
					'args'                => $args,
				)
			);
		}
	}

	/**
	 * Whether the viewer may read a match's result.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function can_read( WP_REST_Request $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! $post || 'clanbite_match' !== $post->post_type || 'publish' !== $post->post_status || ! $this->matches->viewer_can_see_match( $post, get_current_user_id() ) ) {
			return new WP_Error( 'clanbite_result_not_found', __( 'Match not found.', 'clanbite' ), array( 'status' => 404 ) );
		}

		return true;
	}

	/**
	 * Where a result stands, for this viewer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_result( WP_REST_Request $request ) {
		return rest_ensure_response( self::view( (int) $request['id'], get_current_user_id() ) );
	}

	/**
	 * Report a score.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function post_report( WP_REST_Request $request ) {
		return $this->reply( $request, $this->disputes->report( (int) $request['id'], get_current_user_id(), (int) $request['home'], (int) $request['away'], (string) $request['note'] ) );
	}

	/**
	 * Add evidence.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function post_evidence( WP_REST_Request $request ) {
		return $this->reply( $request, $this->disputes->add_evidence( (int) $request['id'], get_current_user_id(), (string) $request['text'], (array) $request['links'], self::uploaded_files( $request ) ) );
	}

	/**
	 * The pictures sent with a request, one entry each (`$_FILES` lists several files by field).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<int, array<string, mixed>>
	 */
	private static function uploaded_files( WP_REST_Request $request ): array {
		$sent = (array) ( $request->get_file_params()['files'] ?? array() );
		if ( array() === $sent || ! isset( $sent['tmp_name'] ) ) {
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
	 * Decide a dispute or an appeal.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function post_decision( WP_REST_Request $request ) {
		$decision = array();
		foreach ( array( 'home', 'away', 'reason', 'finding', 'fault_team', 'ban_days' ) as $key ) {
			$decision[ $key ] = $request[ $key ];
		}

		return $this->reply( $request, $this->disputes->decide( (int) $request['id'], get_current_user_id(), $decision ) );
	}

	/**
	 * Appeal a decision.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function post_appeal( WP_REST_Request $request ) {
		return $this->reply( $request, $this->disputes->appeal( (int) $request['id'], get_current_user_id(), (string) $request['reason'] ) );
	}

	/**
	 * Everything one viewer may know about a match's result.
	 *
	 * A visitor learns the state and, once settled, the referee's reason. The two teams' admins and editors and referees also see the
	 * reports and evidence, but never before both teams have reported (or the match has gone to a referee).
	 *
	 * @param int $match_id Match post ID.
	 * @param int $viewer   Viewer user ID (0 for a visitor).
	 * @return array<string, mixed>
	 */
	public static function view( int $match_id, int $viewer ): array {
		$applies = Result_Disputes::applies( $match_id );
		$state   = Result_Disputes::state( $match_id );
		$teams   = Result_Disputes::teams_of( $match_id );
		$view    = array(
			'applies' => $applies,
			'state'   => $state,
			'label'   => Result_Disputes::state_label( $state ),
			'teams'   => array_map(
				static fn( int $team ): array => array(
					'id'   => $team,
					'name' => clanbite_get_team_name(
						$team,
						array(
							'context' => 'match',
							'plain'   => true,
						)
					),
				),
				$teams
			),
		);
		if ( ! $applies && '' === $state ) {
			return $view;
		}

		$decision = get_post_meta( $match_id, Result_Disputes::META_DECISION, true );
		$decision = is_array( $decision ) ? $decision : array();
		$settled  = in_array( $state, array( Result_Disputes::STATE_CONFIRMED, Result_Disputes::STATE_FINAL ), true );
		if ( $settled ) {
			$view['score'] = array(
				'home' => (int) get_post_meta( $match_id, 'clanbite_match_home_score', true ),
				'away' => (int) get_post_meta( $match_id, 'clanbite_match_away_score', true ),
			);
		}
		if ( array() !== $decision && ( Result_Disputes::STATE_FINAL === $state || Result_Disputes::STATE_DECIDED === $state || Result_Disputes::STATE_APPEALED === $state ) ) {
			$view['decision'] = array(
				'home'   => (int) $decision['home'],
				'away'   => (int) $decision['away'],
				'reason' => (string) $decision['reason'],
			);
		}

		$team    = Result_Disputes::team_for( $match_id, $viewer );
		$managed = Result_Disputes::managed_teams( $match_id, $viewer );
		$referee = Result_Disputes::can_referee( $match_id, $viewer );
		if ( 0 === $team && ! $referee ) {
			$view['me'] = array( 'bothTeams' => count( $managed ) > 1 );
			return $view;
		}

		$reports = Result_Disputes::reports( $match_id );
		$reason  = (string) get_post_meta( $match_id, Result_Disputes::META_REASON, true );
		$blind   = '' === $state || Result_Disputes::STATE_AWAITING === $state;
		$late    = Result_Disputes::STATE_DISPUTED === $state && 'no_reply' === $reason && $team > 0 && ! isset( $reports[ $team ] );
		$open    = in_array( $state, array( Result_Disputes::STATE_DISPUTED, Result_Disputes::STATE_APPEALED ), true );

		$view['me'] = array(
			'team'        => $team,
			'referee'     => $referee,
			'canReport'   => $team > 0 && $applies && ( $blind || $late ),
			'canEvidence' => $team > 0 && $open,
			'canAppeal'   => $team > 0 && Result_Disputes::can_appeal( $match_id, $team ),
			'canDecide'   => $referee && $open && ( Result_Disputes::STATE_APPEALED !== $state || user_can( $viewer, 'manage_options' ) ),
		);
		if ( $team > 0 && isset( $reports[ $team ] ) ) {
			$view['ownReport'] = array(
				'home' => $reports[ $team ]['home'],
				'away' => $reports[ $team ]['away'],
			);
		}
		if ( ! empty( $view['me']['canReport'] ) && ! isset( $reports[ $team ] ) ) {
			// What the team's own reporting server said, to fill in the form: the team still checks and sends it.
			$suggested = Match_Events_View::suggested_score( $match_id, $team );
			if ( $suggested ) {
				$view['suggested'] = $suggested;
			}
		}
		$view['otherReported'] = count( array_diff( array_keys( $reports ), array( $team ) ) ) > 0;
		if ( Result_Disputes::STATE_AWAITING === $state ) {
			$view['deadline'] = (int) get_post_meta( $match_id, Result_Disputes::META_DEADLINE, true );
		}
		if ( Result_Disputes::STATE_DECIDED === $state ) {
			$view['appealUntil'] = (int) ( $decision['appeal_until'] ?? 0 );
		}

		// A late reply must not be written with the other team's score in view.
		if ( $blind || $late ) {
			return $view;
		}

		$view['disputeReason'] = $reason;
		$view['reports']       = array();
		$view['history']       = array();
		foreach ( Result_Log::entries( $match_id ) as $entry ) {
			if ( in_array( $entry['type'], array( 'report', 'evidence', 'appeal' ), true ) ) {
				$item = array(
					'type'    => $entry['type'],
					'team'    => $entry['team_id'],
					'time'    => (int) strtotime( $entry['created_gmt'] . ' UTC' ),
					'removed' => $entry['redacted'],
					'data'    => $entry['data'],
				);
				// Each picture's address works only for people who may see this evidence.
				foreach ( (array) ( $item['data']['files'] ?? array() ) as $i => $file ) {
					$item['data']['files'][ $i ]['url'] = Evidence_Files::url( $match_id, (string) $file['id'] );
				}
				$view[ 'report' === $entry['type'] ? 'reports' : 'history' ][] = $item;
			}
		}
		if ( array() !== $decision ) {
			$view['decision']['finding']   = (string) $decision['finding'];
			$view['decision']['faultTeam'] = (int) $decision['fault_team'];
			$view['decision']['banDays']   = (int) $decision['ban_days'];
		}
		if ( $referee ) {
			$view['historyIntact'] = Result_Log::verify( $match_id );
		}

		return $view;
	}

	/**
	 * Answer a write with the new view, or its error.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param true|WP_Error   $result  Outcome.
	 * @return \WP_REST_Response|WP_Error
	 */
	private function reply( WP_REST_Request $request, $result ) {
		return is_wp_error( $result ) ? $result : rest_ensure_response( self::view( (int) $request['id'], get_current_user_id() ) );
	}
}
