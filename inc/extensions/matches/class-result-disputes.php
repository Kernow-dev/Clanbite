<?php
/**
 * Confirming match results with both teams, and settling the ones they disagree about.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches;
use WP_Error;
use WP_Post;

/**
 * The life of a result when the site asks both teams to confirm it (Clanbite → Settings → Matches, off by default).
 *
 * States (meta {@see Result_Disputes::META_STATE}):
 * - `''` nobody has reported.
 * - `awaiting` one team has reported; its score stays hidden until the other reports.
 * - `disputed` the reports differ, or the other team did not answer in time. A referee decides.
 * - `decided` a referee has decided; either team may appeal once before it takes effect.
 * - `appealed` waiting for the site owner, whose decision is final.
 * - `confirmed` both teams reported the same score.
 * - `final` settled by a referee, the site owner or site staff.
 *
 * The match's own status and scores change only on `confirmed` or `final`, so records, ranks and awards wait until then
 * ({@see Matches::record_result_if_finished()}). Every step is written to {@see Result_Log}.
 *
 * Only matches between two teams on this site take part.
 *
 * @since 1.13.0
 */
final class Result_Disputes {

	public const META_STATE    = 'clanbite_match_result_state';
	public const META_REPORTS  = 'clanbite_match_result_reports';
	public const META_DECISION = 'clanbite_match_result_decision';
	public const META_REASON   = 'clanbite_match_result_dispute_reason';
	public const META_DEADLINE = 'clanbite_match_result_deadline';
	public const META_APPEALS  = 'clanbite_match_result_appeals';

	public const STATE_AWAITING  = 'awaiting';
	public const STATE_DISPUTED  = 'disputed';
	public const STATE_DECIDED   = 'decided';
	public const STATE_APPEALED  = 'appealed';
	public const STATE_CONFIRMED = 'confirmed';
	public const STATE_FINAL     = 'final';

	public const REFEREE_ROLE = 'clanbite_referee';
	public const REFEREE_CAP  = 'clanbite_referee_matches';

	/**
	 * Team meta: Unix time until which the team may not send or accept challenges.
	 */
	public const TEAM_BAN_META = 'clanbite_team_challenge_ban_until';

	private const CRON_REPORT   = 'clanbite_match_report_deadline';
	private const CRON_DECISION = 'clanbite_match_decision_final';

	private const MAX_EVIDENCE = 20;
	private const MAX_LINKS    = 5;

	/**
	 * Matches extension.
	 *
	 * @var Matches
	 */
	private Matches $matches;

	/**
	 * Match whose result this class is writing now, so it is not mistaken for site staff.
	 *
	 * @var int
	 */
	private static int $applying = 0;

	/**
	 * Constructor.
	 *
	 * @param Matches $matches Matches extension.
	 */
	public function __construct( Matches $matches ) {
		$this->matches = $matches;
	}

	/**
	 * Hook everything up.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( self::CRON_REPORT, array( $this, 'on_report_deadline' ) );
		add_action( self::CRON_DECISION, array( $this, 'on_appeal_window_closed' ) );
		add_action( 'clanbite_match_result_recorded', array( $this, 'on_result_recorded' ), 1 );
		add_filter( 'clanbite_viewer_can_see_match', array( $this, 'let_those_involved_see' ), 10, 3 );
		add_filter( 'map_meta_cap', array( $this, 'keep_disputed_matches' ), 10, 4 );
		add_action( 'before_delete_post', array( $this, 'forget_match' ) );
		add_action( 'before_delete_post', array( $this, 'forget_events' ) );
		add_filter( 'clanbite_message_groups', array( $this, 'message_group' ) );
		add_filter( 'clanbite_message_group_extensions', array( $this, 'message_group_extension' ) );
		add_action( 'init', array( $this, 'register_messages' ), 5 );
	}

	/**
	 * The result settings, with their defaults.
	 *
	 * @return array{confirm_results: bool, report_window_hours: int, appeal_window_hours: int}
	 */
	public static function settings(): array {
		$saved = get_option( 'clanbite_matches_settings', array() );
		$saved = is_array( $saved ) ? $saved : array();

		return array(
			'confirm_results'     => ! empty( $saved['confirm_results'] ),
			'report_window_hours' => max( 1, min( 720, (int) ( $saved['report_window_hours'] ?? 48 ) ) ),
			'appeal_window_hours' => max( 0, min( 720, (int) ( $saved['appeal_window_hours'] ?? 48 ) ) ),
		);
	}

	/**
	 * Whether this site asks both teams to confirm results.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		/**
		 * Filters whether match results are confirmed by both teams.
		 *
		 * @since 1.13.0
		 *
		 * @param bool $enabled The Matches setting.
		 */
		return function_exists( 'clanbite_teams_get_member_role' ) && (bool) apply_filters( 'clanbite_matches_result_confirmation_enabled', self::settings()['confirm_results'] );
	}

	/**
	 * Where a match's result stands.
	 *
	 * @param int $match_id Match post ID.
	 * @return string One of the `STATE_*` values, or empty.
	 */
	public static function state( int $match_id ): string {
		return (string) get_post_meta( $match_id, self::META_STATE, true );
	}

	/**
	 * Wording for a state, as shown to anyone.
	 *
	 * @param string $state State.
	 * @return string Empty for no state.
	 */
	public static function state_label( string $state ): string {
		$labels = array(
			self::STATE_AWAITING  => __( 'Waiting for the other team’s score', 'clanbite' ),
			self::STATE_DISPUTED  => __( 'Result disputed', 'clanbite' ),
			self::STATE_DECIDED   => __( 'Decided by a referee, open to appeal', 'clanbite' ),
			self::STATE_APPEALED  => __( 'Decision under appeal', 'clanbite' ),
			self::STATE_CONFIRMED => __( 'Result confirmed by both teams', 'clanbite' ),
			self::STATE_FINAL     => __( 'Result settled', 'clanbite' ),
		);

		return $labels[ $state ] ?? '';
	}

	/**
	 * The two teams on this site that play a match.
	 *
	 * @param int $match_id Match post ID.
	 * @return int[] Home and away team IDs, or an empty array when the match has no two teams here.
	 */
	public static function teams_of( int $match_id ): array {
		if ( 'clanbite_match' !== get_post_type( $match_id ) ) {
			return array();
		}
		$teams = array(
			(int) get_post_meta( $match_id, 'clanbite_match_home_team_id', true ),
			(int) get_post_meta( $match_id, 'clanbite_match_away_team_id', true ),
		);
		foreach ( $teams as $team ) {
			if ( $team < 1 || 'clanbite_team' !== get_post_type( $team ) || 'publish' !== get_post_status( $team ) ) {
				return array();
			}
		}

		return $teams[0] === $teams[1] ? array() : $teams;
	}

	/**
	 * Whether a match's result goes through confirmation now.
	 *
	 * @param int $match_id Match post ID.
	 * @return bool
	 */
	public static function applies( int $match_id ): bool {
		if ( ! self::enabled() || 'publish' !== get_post_status( $match_id ) || array() === self::teams_of( $match_id ) ) {
			return false;
		}
		if ( '' !== self::state( $match_id ) ) {
			return true;
		}
		$status = (string) get_post_meta( $match_id, 'clanbite_match_status', true );
		if ( in_array( $status, array( Matches::STATUS_CANCELLED, Matches::STATUS_FINISHED ), true ) ) {
			return false;
		}
		$starts = strtotime( (string) get_post_meta( $match_id, 'clanbite_match_scheduled_at', true ) . ' UTC' );

		return Matches::STATUS_LIVE === $status || ( false !== $starts && $starts <= time() );
	}

	/**
	 * The teams in a match that a person manages (admin or editor).
	 *
	 * @param int $match_id Match post ID.
	 * @param int $user_id  User ID.
	 * @return int[]
	 */
	public static function managed_teams( int $match_id, int $user_id ): array {
		if ( $user_id < 1 || ! function_exists( 'clanbite_teams_get_member_role' ) ) {
			return array();
		}

		return array_values(
			array_filter(
				self::teams_of( $match_id ),
				static fn( int $team ): bool => in_array( clanbite_teams_get_member_role( $team, $user_id ), array( 'admin', 'editor' ), true )
			)
		);
	}

	/**
	 * The team a person speaks for. Nobody speaks for both sides.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $user_id  User ID.
	 * @return int Team ID, or 0.
	 */
	public static function team_for( int $match_id, int $user_id ): int {
		$teams = self::managed_teams( $match_id, $user_id );

		return 1 === count( $teams ) ? $teams[0] : 0;
	}

	/**
	 * Whether a person may referee a match: a Match referee or an administrator who is on neither team.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $user_id  User ID.
	 * @return bool
	 */
	public static function can_referee( int $match_id, int $user_id ): bool {
		$teams = self::teams_of( $match_id );
		$can   = $user_id > 0 && array() !== $teams && ( user_can( $user_id, self::REFEREE_CAP ) || user_can( $user_id, 'manage_options' ) );
		foreach ( $can ? $teams : array() as $team ) {
			if ( null !== clanbite_teams_get_member_role( $team, $user_id ) ) {
				$can = false;
			}
		}

		/**
		 * Filters who may referee a match.
		 *
		 * @since 1.13.0
		 *
		 * @param bool $can      Whether they may.
		 * @param int  $match_id Match post ID.
		 * @param int  $user_id  User ID.
		 */
		return (bool) apply_filters( 'clanbite_matches_user_can_referee', $can, $match_id, $user_id );
	}

	/**
	 * Administrators who may decide an appeal on a match: those on neither team.
	 *
	 * @param int $match_id Match post ID.
	 * @return int[]
	 */
	public static function appeal_judges( int $match_id ): array {
		return array_values(
			array_filter(
				array_map( 'intval', get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 20 ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				static fn( int $id ): bool => self::can_referee( $match_id, $id )
			)
		);
	}

	/**
	 * Whether a team manager's direct edit of a match detail is refused, so a result cannot be written past the other team.
	 *
	 * @param int    $match_id Match post ID.
	 * @param string $meta_key Match detail.
	 * @param int    $user_id  User ID.
	 * @return bool
	 */
	public static function locks_detail( int $match_id, string $meta_key, int $user_id ): bool {
		$locked = array( 'clanbite_match_status', 'clanbite_match_home_score', 'clanbite_match_away_score', 'clanbite_match_sets', 'clanbite_match_decided', 'clanbite_match_shootout_home', 'clanbite_match_shootout_away', 'clanbite_match_home_team_id', 'clanbite_match_away_team_id' );

		return in_array( $meta_key, $locked, true ) && self::enabled() && ! user_can( $user_id, 'edit_others_posts' ) && array() !== self::managed_teams( $match_id, $user_id );
	}

	/**
	 * A team reports the score. When both reports match, the result is confirmed.
	 *
	 * @param int    $match_id Match post ID.
	 * @param int    $user_id  A manager of one of the two teams.
	 * @param int    $home     Home team's score.
	 * @param int    $away     Away team's score.
	 * @param string $note     Optional note, shown only to the two teams and referees once both have reported.
	 * @return true|WP_Error
	 */
	public function report( int $match_id, int $user_id, int $home, int $away, string $note = '' ) {
		return $this->locked(
			$match_id,
			function () use ( $match_id, $user_id, $home, $away, $note ) {
				$team = self::team_for( $match_id, $user_id );
				if ( $team < 1 ) {
					return self::error( 'not_your_match', __( 'Only an admin or editor of one of the two teams can report this result.', 'clanbite' ), 403 );
				}
				if ( ! self::applies( $match_id ) ) {
					return self::error( 'not_open', __( 'This match is not open for result reports.', 'clanbite' ), 409 );
				}
				$state   = self::state( $match_id );
				$reports = self::reports( $match_id );
				$late    = self::STATE_DISPUTED === $state && 'no_reply' === (string) get_post_meta( $match_id, self::META_REASON, true ) && ! isset( $reports[ $team ] );
				if ( '' !== $state && self::STATE_AWAITING !== $state && ! $late ) {
					return self::error( 'closed', __( 'Reports for this match are closed.', 'clanbite' ), 409 );
				}
				if ( $home < 0 || $away < 0 || $home > 100000 || $away > 100000 ) {
					return self::error( 'bad_score', __( 'Enter both scores as whole numbers.', 'clanbite' ), 400 );
				}
				$note             = mb_substr( sanitize_textarea_field( $note ), 0, 1000 );
				$reports[ $team ] = array(
					'home' => $home,
					'away' => $away,
					'user' => $user_id,
					'time' => time(),
				);
				update_post_meta( $match_id, self::META_REPORTS, $reports );
				Result_Log::append(
					$match_id,
					'report',
					array(
						'home' => $home,
						'away' => $away,
						'note' => $note,
					),
					$team,
					$user_id
				);

				$other = self::other_team( $match_id, $team );

				/**
				 * Fires after a team reported a match score. The score is not included: the other team may not know it yet.
				 *
				 * @since 1.13.0
				 *
				 * @param int $match_id Match post ID.
				 * @param int $team     Reporting team ID.
				 * @param int $user_id  Who reported.
				 */
				do_action( 'clanbite_match_result_reported', $match_id, $team, $user_id );

				if ( isset( $reports[ $other ] ) ) {
					if ( $reports[ $other ]['home'] === $home && $reports[ $other ]['away'] === $away ) {
						$this->confirm( $match_id, $home, $away );
					} else {
						$this->dispute( $match_id, 'mismatch' );
					}
				} elseif ( '' === $state ) {
					$hours = self::settings()['report_window_hours'];
					update_post_meta( $match_id, self::META_STATE, self::STATE_AWAITING );
					update_post_meta( $match_id, self::META_DEADLINE, time() + $hours * HOUR_IN_SECONDS );
					wp_schedule_single_event( time() + $hours * HOUR_IN_SECONDS, self::CRON_REPORT, array( $match_id ) );
					$this->notify( self::managers_of( $other ), 'match_result_reported', 'match_result.reported', $match_id, $user_id );
				}

				return true;
			}
		);
	}

	/**
	 * A team adds evidence to a disputed result.
	 *
	 * @param int                              $match_id Match post ID.
	 * @param int                              $user_id  A manager of one of the two teams.
	 * @param string                           $text     What it shows.
	 * @param string[]                         $links    Addresses of screenshots, replays or videos.
	 * @param array<int, array<string, mixed>> $files Uploaded pictures, as entries of `$_FILES` ({@see Evidence_Files::store()}).
	 * @return true|WP_Error
	 */
	public function add_evidence( int $match_id, int $user_id, string $text, array $links = array(), array $files = array() ) {
		return $this->locked(
			$match_id,
			function () use ( $match_id, $user_id, $text, $links, $files ) {
				$team = self::team_for( $match_id, $user_id );
				if ( $team < 1 ) {
					return self::error( 'not_your_match', __( 'Only an admin or editor of one of the two teams can add evidence.', 'clanbite' ), 403 );
				}
				if ( ! in_array( self::state( $match_id ), array( self::STATE_DISPUTED, self::STATE_APPEALED ), true ) ) {
					return self::error( 'closed', __( 'Evidence can be added while a result is disputed or under appeal.', 'clanbite' ), 409 );
				}
				$mine = array_filter( Result_Log::entries( $match_id, 'evidence' ), static fn( array $entry ): bool => $entry['team_id'] === $team );
				if ( count( $mine ) >= self::MAX_EVIDENCE ) {
					return self::error( 'too_much', __( 'Your team has added as much evidence as one match can hold.', 'clanbite' ), 409 );
				}
				$clean = array();
				foreach ( $links as $link ) {
					$link = esc_url_raw( trim( (string) $link ), array( 'http', 'https' ) );
					if ( '' !== $link && wp_parse_url( $link, PHP_URL_HOST ) ) {
						$clean[] = $link;
					}
				}
				$clean = array_slice( array_values( array_unique( $clean ) ), 0, self::MAX_LINKS );
				$text  = mb_substr( sanitize_textarea_field( $text ), 0, 2000 );
				if ( '' === $text && array() === $clean && array() === $files ) {
					return self::error( 'empty', __( 'Describe the evidence or add a link or picture.', 'clanbite' ), 400 );
				}
				if ( count( $files ) > Evidence_Files::MAX_PER_SUBMISSION ) {
					/* translators: %d: number of pictures. */
					return self::error( 'too_many_files', sprintf( __( 'Add up to %d pictures at a time.', 'clanbite' ), Evidence_Files::MAX_PER_SUBMISSION ), 400 );
				}
				$have = 0;
				foreach ( $mine as $entry ) {
					$have += count( (array) ( $entry['data']['files'] ?? array() ) );
				}
				if ( $have + count( $files ) > Evidence_Files::MAX_PER_TEAM ) {
					/* translators: %d: number of pictures. */
					return self::error( 'too_much', sprintf( __( 'A team can add up to %d pictures to one match.', 'clanbite' ), Evidence_Files::MAX_PER_TEAM ), 409 );
				}
				$kept = array();
				foreach ( $files as $file ) {
					$stored = Evidence_Files::store( $match_id, (array) $file );
					if ( is_wp_error( $stored ) ) {
						// All or nothing: pictures already kept for this submission go too.
						Evidence_Files::delete( $match_id, $kept );

						return $stored;
					}
					$kept[] = $stored;
				}
				$data = array(
					'text'  => $text,
					'links' => $clean,
				);
				if ( array() !== $kept ) {
					$data['files'] = $kept;
				}
				Result_Log::append( $match_id, 'evidence', $data, $team, $user_id );

				/**
				 * Fires after a team added evidence to a disputed match result.
				 *
				 * @since 1.13.0
				 *
				 * @param int $match_id Match post ID.
				 * @param int $team     Team ID.
				 * @param int $user_id  Who added it.
				 */
				do_action( 'clanbite_match_result_evidence_added', $match_id, $team, $user_id );

				return true;
			}
		);
	}

	/**
	 * A referee decides a disputed result, or the site owner decides an appeal.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param int                  $user_id  Referee.
	 * @param array<string, mixed> $decision `home`, `away` (scores), `reason` (shown publicly), `finding` (`none`, `mistake` or
	 *                                       `false_report`), `fault_team` (with a finding), `ban_days` (0 to 365, only with a false
	 *                                       report). Finding, team at fault and ban are never shown publicly.
	 * @return true|WP_Error
	 */
	public function decide( int $match_id, int $user_id, array $decision ) {
		return $this->locked(
			$match_id,
			function () use ( $match_id, $user_id, $decision ) {
				$state = self::state( $match_id );
				if ( ! self::can_referee( $match_id, $user_id ) ) {
					return self::error( 'not_referee', __( 'Only a referee who is on neither team can decide this match.', 'clanbite' ), 403 );
				}
				if ( self::STATE_APPEALED === $state && ! user_can( $user_id, 'manage_options' ) ) {
					return self::error( 'owner_only', __( 'An appeal is decided by the site owner.', 'clanbite' ), 403 );
				}
				if ( ! in_array( $state, array( self::STATE_DISPUTED, self::STATE_APPEALED ), true ) ) {
					return self::error( 'closed', __( 'This result is not waiting for a decision.', 'clanbite' ), 409 );
				}
				$home    = isset( $decision['home'] ) ? (int) $decision['home'] : -1;
				$away    = isset( $decision['away'] ) ? (int) $decision['away'] : -1;
				$reason  = mb_substr( sanitize_textarea_field( (string) ( $decision['reason'] ?? '' ) ), 0, 2000 );
				$finding = sanitize_key( (string) ( $decision['finding'] ?? 'none' ) );
				$fault   = (int) ( $decision['fault_team'] ?? 0 );
				if ( $home < 0 || $away < 0 || $home > 100000 || $away > 100000 ) {
					return self::error( 'bad_score', __( 'Enter both scores as whole numbers.', 'clanbite' ), 400 );
				}
				if ( mb_strlen( $reason ) < 10 ) {
					return self::error( 'no_reason', __( 'Give a reason of at least 10 characters. It is shown with the result.', 'clanbite' ), 400 );
				}
				if ( ! in_array( $finding, array( 'none', 'mistake', 'false_report' ), true ) ) {
					return self::error( 'bad_finding', __( 'Choose a finding.', 'clanbite' ), 400 );
				}
				if ( 'none' === $finding ) {
					$fault = 0;
				} elseif ( ! in_array( $fault, self::teams_of( $match_id ), true ) ) {
					return self::error( 'bad_team', __( 'Choose which team the finding is about.', 'clanbite' ), 400 );
				}
				$stored = array(
					'home'       => $home,
					'away'       => $away,
					'reason'     => $reason,
					'finding'    => $finding,
					'fault_team' => $fault,
					'ban_days'   => 'false_report' === $finding ? max( 0, min( 365, (int) ( $decision['ban_days'] ?? 0 ) ) ) : 0,
					'user'       => $user_id,
					'time'       => time(),
				);
				$hours  = self::settings()['appeal_window_hours'];
				$final  = self::STATE_APPEALED === $state || 0 === $hours;

				$stored['appeal_until'] = $final ? 0 : time() + $hours * HOUR_IN_SECONDS;
				update_post_meta( $match_id, self::META_DECISION, wp_slash( $stored ) );
				Result_Log::append( $match_id, 'decision', $stored, 0, $user_id );

				if ( $final ) {
					$this->settle( $match_id );
				} else {
					update_post_meta( $match_id, self::META_STATE, self::STATE_DECIDED );
					wp_schedule_single_event( $stored['appeal_until'], self::CRON_DECISION, array( $match_id ) );
					$this->notify( self::all_managers( $match_id ), 'match_result_decided', 'match_result.decided', $match_id, $user_id );
				}

				return true;
			}
		);
	}

	/**
	 * A team appeals a referee's decision, once, before it takes effect.
	 *
	 * @param int    $match_id Match post ID.
	 * @param int    $user_id  A manager of one of the two teams.
	 * @param string $reason   Why.
	 * @return true|WP_Error
	 */
	public function appeal( int $match_id, int $user_id, string $reason ) {
		return $this->locked(
			$match_id,
			function () use ( $match_id, $user_id, $reason ) {
				$team = self::team_for( $match_id, $user_id );
				if ( $team < 1 ) {
					return self::error( 'not_your_match', __( 'Only an admin or editor of one of the two teams can appeal.', 'clanbite' ), 403 );
				}
				if ( ! self::can_appeal( $match_id, $team ) ) {
					return self::error( 'closed', __( 'This decision can no longer be appealed by your team.', 'clanbite' ), 409 );
				}
				$reason = mb_substr( sanitize_textarea_field( $reason ), 0, 2000 );
				if ( mb_strlen( $reason ) < 10 ) {
					return self::error( 'no_reason', __( 'Say why you are appealing, in at least 10 characters.', 'clanbite' ), 400 );
				}
				$appeals = array_map( 'intval', (array) get_post_meta( $match_id, self::META_APPEALS, true ) );
				update_post_meta( $match_id, self::META_APPEALS, array_values( array_filter( array_merge( $appeals, array( $team ) ) ) ) );
				update_post_meta( $match_id, self::META_STATE, self::STATE_APPEALED );
				wp_clear_scheduled_hook( self::CRON_DECISION, array( $match_id ) );
				Result_Log::append( $match_id, 'appeal', array( 'reason' => $reason ), $team, $user_id );

				$this->notify( self::appeal_judges( $match_id ), 'match_result_appealed', 'match_result.appealed', $match_id, $user_id );

				/**
				 * Fires after a team appealed a referee's decision.
				 *
				 * @since 1.13.0
				 *
				 * @param int $match_id Match post ID.
				 * @param int $team     Appealing team ID.
				 * @param int $user_id  Who appealed.
				 */
				do_action( 'clanbite_match_result_appealed', $match_id, $team, $user_id );

				return true;
			}
		);
	}

	/**
	 * Whether a team may still appeal.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $team_id  Team ID.
	 * @return bool
	 */
	public static function can_appeal( int $match_id, int $team_id ): bool {
		$decision = get_post_meta( $match_id, self::META_DECISION, true );

		return self::STATE_DECIDED === self::state( $match_id )
			&& is_array( $decision ) && time() < (int) ( $decision['appeal_until'] ?? 0 )
			&& ! in_array( $team_id, array_map( 'intval', (array) get_post_meta( $match_id, self::META_APPEALS, true ) ), true )
			// With every administrator on one of the teams there is nobody to hear it, and it would wait for ever.
			&& array() !== self::appeal_judges( $match_id );
	}

	/**
	 * The reports on a match.
	 *
	 * @param int $match_id Match post ID.
	 * @return array<int, array{home: int, away: int, user: int, time: int}> By team ID. Never show one team the other's report
	 *                                                                      while the state is `awaiting`.
	 */
	public static function reports( int $match_id ): array {
		$reports = get_post_meta( $match_id, self::META_REPORTS, true );

		return is_array( $reports ) ? $reports : array();
	}

	/**
	 * The other team did not answer in time: the match goes to a referee.
	 *
	 * @param int $match_id Match post ID.
	 * @return void
	 */
	public function on_report_deadline( $match_id ): void {
		$match_id = (int) $match_id;
		$this->locked(
			$match_id,
			function () use ( $match_id ) {
				if ( self::STATE_AWAITING === self::state( $match_id ) && time() >= (int) get_post_meta( $match_id, self::META_DEADLINE, true ) ) {
					$this->dispute( $match_id, 'no_reply' );
				}
				return true;
			}
		);
	}

	/**
	 * Nobody appealed in time: the decision takes effect.
	 *
	 * @param int $match_id Match post ID.
	 * @return void
	 */
	public function on_appeal_window_closed( $match_id ): void {
		$match_id = (int) $match_id;
		$this->locked(
			$match_id,
			function () use ( $match_id ) {
				$decision = get_post_meta( $match_id, self::META_DECISION, true );
				if ( self::STATE_DECIDED === self::state( $match_id ) && is_array( $decision ) && time() >= (int) $decision['appeal_until'] ) {
					$this->settle( $match_id );
				}
				return true;
			}
		);
	}

	/**
	 * Site staff finished the match in the dashboard while it was open: that settles it.
	 *
	 * @param int $match_id Match post ID.
	 * @return void
	 */
	public function on_result_recorded( $match_id ): void {
		$match_id = (int) $match_id;
		$open     = array( self::STATE_AWAITING, self::STATE_DISPUTED, self::STATE_DECIDED, self::STATE_APPEALED );
		if ( self::$applying === $match_id || ! in_array( self::state( $match_id ), $open, true ) ) {
			return;
		}
		update_post_meta( $match_id, self::META_STATE, self::STATE_FINAL );
		delete_post_meta( $match_id, self::META_DECISION );
		$this->unschedule( $match_id );
		Result_Log::append(
			$match_id,
			'staff_set',
			array(
				'home' => (int) get_post_meta( $match_id, 'clanbite_match_home_score', true ),
				'away' => (int) get_post_meta( $match_id, 'clanbite_match_away_score', true ),
			),
			0,
			get_current_user_id()
		);
	}

	/**
	 * The two teams' managers and referees can open a match whose result is in question, whatever its visibility.
	 *
	 * @param bool    $can    Whether the viewer can see it.
	 * @param WP_Post $post   Match.
	 * @param int     $viewer Viewer.
	 * @return bool
	 */
	public function let_those_involved_see( $can, $post, $viewer ) {
		if ( $can || ! $post instanceof WP_Post || $viewer < 1 || '' === self::state( $post->ID ) ) {
			return $can;
		}

		return array() !== self::managed_teams( $post->ID, (int) $viewer ) || self::can_referee( $post->ID, (int) $viewer );
	}

	/**
	 * A team manager cannot make a reported match disappear.
	 *
	 * @param string[] $caps    Required capabilities.
	 * @param string   $cap     Capability asked about.
	 * @param int      $user_id User.
	 * @param array    $args    Extra arguments.
	 * @return string[]
	 */
	public function keep_disputed_matches( $caps, $cap, $user_id, $args ) {
		if ( 'delete_post' !== $cap || empty( $args[0] ) || 'clanbite_match' !== get_post_type( (int) $args[0] ) ) {
			return $caps;
		}
		$match_id = (int) $args[0];
		if ( '' !== self::state( $match_id ) && ! user_can( (int) $user_id, 'edit_others_posts' ) && array() !== self::managed_teams( $match_id, (int) $user_id ) ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}

	/**
	 * A deleted match takes its history and timers with it.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function forget_match( $post_id ): void {
		if ( 'clanbite_match' !== get_post_type( (int) $post_id ) ) {
			return;
		}
		$this->unschedule( (int) $post_id );
		Result_Log::delete_match( (int) $post_id );
	}

	/**
	 * Add the Match referee role.
	 *
	 * @return void
	 */
	public static function add_role(): void {
		if ( ! get_role( self::REFEREE_ROLE ) ) {
			add_role(
				self::REFEREE_ROLE,
				__( 'Match referee', 'clanbite' ),
				array(
					'read'            => true,
					self::REFEREE_CAP => true,
				)
			);
		}
	}

	/**
	 * A Messages group for Matches.
	 *
	 * @param array<string, string> $groups Groups.
	 * @return array<string, string>
	 */
	public function message_group( $groups ) {
		$groups['matches'] = __( 'Matches', 'clanbite' );

		return $groups;
	}

	/**
	 * Which settings tab the group is shown on.
	 *
	 * @param array<string, string> $map Group => extension.
	 * @return array<string, string>
	 */
	public function message_group_extension( $map ) {
		$map['matches'] = 'clanbite_matches';

		return $map;
	}

	/**
	 * Wording of the result notifications.
	 *
	 * @return void
	 */
	public function register_messages(): void {
		$tokens   = array( 'match' => __( 'match title', 'clanbite' ) );
		$messages = array(
			'match_result.needs_referee' => array( __( 'Match result: no referee available', 'clanbite' ), __( '{match} is disputed and needs a referee who is on neither team. Give someone the Match referee role.', 'clanbite' ) ),
			'match_result.reported'      => array( __( 'Match result: the other team reported', 'clanbite' ), __( 'A score was reported for {match}. Report yours.', 'clanbite' ) ),
			'match_result.disputed'      => array( __( 'Match result: disputed', 'clanbite' ), __( 'The result of {match} is disputed.', 'clanbite' ) ),
			'match_result.confirmed'     => array( __( 'Match result: confirmed', 'clanbite' ), __( 'The result of {match} is confirmed.', 'clanbite' ) ),
			'match_result.decided'       => array( __( 'Match result: referee decision', 'clanbite' ), __( 'A referee decided {match}. You can appeal for a short time.', 'clanbite' ) ),
			'match_result.appealed'      => array( __( 'Match result: appeal', 'clanbite' ), __( 'A decision on {match} was appealed.', 'clanbite' ) ),
			'match_result.settled'       => array( __( 'Match result: settled', 'clanbite' ), __( 'The result of {match} is settled.', 'clanbite' ) ),
		);
		foreach ( $messages as $key => $message ) {
			clanbite_register_message(
				$key,
				array(
					'group'        => 'matches',
					'label'        => $message[0],
					'default'      => $message[1],
					'placeholders' => $tokens,
				)
			);
		}
	}

	/**
	 * Both teams agree.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $home     Home score.
	 * @param int $away     Away score.
	 * @return void
	 */
	private function confirm( int $match_id, int $home, int $away ): void {
		update_post_meta( $match_id, self::META_STATE, self::STATE_CONFIRMED );
		$this->unschedule( $match_id );
		Result_Log::append(
			$match_id,
			'confirmed',
			array(
				'home' => $home,
				'away' => $away,
			)
		);
		$this->apply_result( $match_id, $home, $away );
		$this->notify( self::all_managers( $match_id ), 'match_result_confirmed', 'match_result.confirmed', $match_id );

		/**
		 * Fires when both teams reported the same score and it became the result.
		 *
		 * @since 1.13.0
		 *
		 * @param int $match_id Match post ID.
		 * @param int $home     Home score.
		 * @param int $away     Away score.
		 */
		do_action( 'clanbite_match_result_confirmed', $match_id, $home, $away );
	}

	/**
	 * The result needs a referee.
	 *
	 * @param int    $match_id Match post ID.
	 * @param string $reason   `mismatch` or `no_reply`.
	 * @return void
	 */
	private function dispute( int $match_id, string $reason ): void {
		update_post_meta( $match_id, self::META_STATE, self::STATE_DISPUTED );
		update_post_meta( $match_id, self::META_REASON, $reason );
		$this->unschedule( $match_id );
		Result_Log::append( $match_id, 'disputed', array( 'reason' => $reason ) );

		$referees = array_filter(
			array_map( 'intval', get_users( array( 'role__in' => array( self::REFEREE_ROLE, 'administrator' ), 'fields' => 'ID', 'number' => 50 ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			static fn( int $id ): bool => self::can_referee( $match_id, $id )
		);
		$this->notify( array_merge( self::all_managers( $match_id ), $referees ), 'match_result_disputed', 'match_result.disputed', $match_id );
		if ( array() === $referees ) {
			// Nobody can decide it yet: the administrators are asked to appoint someone, whichever team they are on.
			$admins = array_map( 'intval', get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 20 ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			$this->notify( $admins, 'match_result_needs_referee', 'match_result.needs_referee', $match_id );
		}

		/**
		 * Fires when a match result becomes disputed and needs a referee.
		 *
		 * @since 1.13.0
		 *
		 * @param int    $match_id Match post ID.
		 * @param string $reason   `mismatch` (the reports differ) or `no_reply` (one team did not answer in time).
		 */
		do_action( 'clanbite_match_result_disputed', $match_id, $reason );
	}

	/**
	 * A decision takes effect.
	 *
	 * @param int $match_id Match post ID.
	 * @return void
	 */
	private function settle( int $match_id ): void {
		$decision = (array) get_post_meta( $match_id, self::META_DECISION, true );
		update_post_meta( $match_id, self::META_STATE, self::STATE_FINAL );
		$this->unschedule( $match_id );
		Result_Log::append(
			$match_id,
			'final',
			array(
				'home' => (int) $decision['home'],
				'away' => (int) $decision['away'],
			)
		);
		$this->apply_result( $match_id, (int) $decision['home'], (int) $decision['away'] );

		if ( (int) $decision['ban_days'] > 0 && (int) $decision['fault_team'] > 0 ) {
			$team  = (int) $decision['fault_team'];
			$until = max( (int) get_post_meta( $team, self::TEAM_BAN_META, true ), time() + (int) $decision['ban_days'] * DAY_IN_SECONDS );
			update_post_meta( $team, self::TEAM_BAN_META, $until );
		}
		$this->notify( self::all_managers( $match_id ), 'match_result_settled', 'match_result.settled', $match_id );

		/**
		 * Fires when a referee's or the site owner's decision becomes the result. Use it for consequences of your own, such as
		 * taking points from a team found to have reported falsely.
		 *
		 * @since 1.13.0
		 *
		 * @param int                  $match_id Match post ID.
		 * @param array<string, mixed> $decision `home`, `away`, `reason`, `finding`, `fault_team`, `ban_days`, `user`, `time`.
		 */
		do_action( 'clanbite_match_result_decided', $match_id, $decision );
	}

	/**
	 * Write the agreed or decided score to the match; the usual result recording follows.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $home     Home score.
	 * @param int $away     Away score.
	 * @return void
	 */
	private function apply_result( int $match_id, int $home, int $away ): void {
		self::$applying = $match_id;
		update_post_meta( $match_id, 'clanbite_match_home_score', $home );
		update_post_meta( $match_id, 'clanbite_match_away_score', $away );
		update_post_meta( $match_id, 'clanbite_match_status', Matches::STATUS_FINISHED );
		// Recorded now rather than at the end of the request, while it is known to be ours.
		$this->matches->record_result_if_finished( $match_id );
		self::$applying = 0;
	}

	/**
	 * Cancel a match's timers.
	 *
	 * @param int $match_id Match post ID.
	 * @return void
	 */
	private function unschedule( int $match_id ): void {
		wp_clear_scheduled_hook( self::CRON_REPORT, array( $match_id ) );
		wp_clear_scheduled_hook( self::CRON_DECISION, array( $match_id ) );
		delete_post_meta( $match_id, self::META_DEADLINE );
	}

	/**
	 * Tell people about a result. Does nothing without the Notifications extension.
	 *
	 * @param int[]  $users    Recipients.
	 * @param string $type     Notification type.
	 * @param string $message  Message key.
	 * @param int    $match_id Match post ID.
	 * @param int    $actor    Who caused it (they are not told).
	 * @return void
	 */
	private function notify( array $users, string $type, string $message, int $match_id, int $actor = 0 ): void {
		if ( ! function_exists( 'clanbite_notify' ) ) {
			return;
		}
		$title = clanbite_get_message( $message, array( 'match' => wp_specialchars_decode( get_the_title( $match_id ), ENT_QUOTES ) ) );
		foreach ( array_unique( array_filter( array_map( 'intval', $users ) ) ) as $user ) {
			if ( $user === $actor ) {
				continue;
			}
			clanbite_notify(
				$user,
				$type,
				$title,
				array(
					'url'         => (string) get_permalink( $match_id ),
					'actor_id'    => $actor,
					'object_type' => 'clanbite_match',
					'object_id'   => $match_id,
					'dedupe'      => false,
				)
			);
		}
	}

	/**
	 * Run something while holding the match's lock, with fresh values.
	 *
	 * @param int      $match_id Match post ID.
	 * @param callable $work     Work.
	 * @return mixed The work's return value, or WP_Error when the match is busy.
	 */
	private function locked( int $match_id, callable $work ) {
		global $wpdb;

		$lock = 'cb_dispute_' . substr( md5( $wpdb->prefix ), 0, 8 ) . '_' . $match_id;
		if ( ! clanbite_lock_acquire( $lock, 5 ) ) {
			return self::error( 'busy', __( 'This match is being updated. Try again in a moment.', 'clanbite' ), 409 );
		}
		try {
			wp_cache_delete( $match_id, 'post_meta' );

			return $work();
		} finally {
			clanbite_lock_release( $lock );
		}
	}

	/**
	 * Delete a match's event feed with the match.
	 *
	 * @param int $post_id Post being deleted.
	 * @return void
	 */
	public function forget_events( $post_id ): void {
		if ( 'clanbite_match' === get_post_type( (int) $post_id ) ) {
			Match_Events::delete_match( (int) $post_id );
		}
	}

	/**
	 * Settle a result from a neutral source: a trusted reporting server, or a referee using the live scorer. It confirms a match
	 * still waiting on the teams and one whose reports differ; a result already confirmed, decided or appealed is left alone.
	 *
	 * @param int $match_id  Match post ID.
	 * @param int $home      Home score.
	 * @param int $away      Away score.
	 * @param int $source_id Reporting server, or 0 for a person.
	 * @return bool Whether it became the result.
	 */
	public static function settle_from_official_source( int $match_id, int $home, int $away, int $source_id = 0 ): bool {
		$matches = clanbite_matches();
		if ( ! $matches ) {
			return false;
		}
		$service = new self( $matches );
		$settled = $service->locked(
			$match_id,
			static function () use ( $service, $match_id, $home, $away, $source_id ) {
				if ( ! in_array( self::state( $match_id ), array( '', self::STATE_AWAITING, self::STATE_DISPUTED ), true ) ) {
					return false;
				}
				update_post_meta( $match_id, self::META_STATE, self::STATE_FINAL );
				$service->unschedule( $match_id );
				Result_Log::append(
					$match_id,
					'official',
					array(
						'home'   => $home,
						'away'   => $away,
						'source' => $source_id,
					)
				);
				$service->apply_result( $match_id, $home, $away );
				$service->notify( self::all_managers( $match_id ), 'match_result_settled', 'match_result.settled', $match_id );

				return true;
			}
		);

		return true === $settled;
	}

	/**
	 * The opponent of a team in a match.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $team_id  Team.
	 * @return int
	 */
	private static function other_team( int $match_id, int $team_id ): int {
		$teams = self::teams_of( $match_id );

		return (int) ( $teams[0] === $team_id ? $teams[1] : $teams[0] );
	}

	/**
	 * A team's admins and editors.
	 *
	 * @param int $team_id Team.
	 * @return int[]
	 */
	private static function managers_of( int $team_id ): array {
		$roles = function_exists( 'clanbite_teams_get_member_roles_map' ) ? clanbite_teams_get_member_roles_map( $team_id ) : array();

		return array_map( 'intval', array_keys( array_filter( $roles, static fn( $role ): bool => in_array( $role, array( 'admin', 'editor' ), true ) ) ) );
	}

	/**
	 * Both teams' admins and editors.
	 *
	 * @param int $match_id Match post ID.
	 * @return int[]
	 */
	private static function all_managers( int $match_id ): array {
		return array_merge( array(), ...array_map( array( self::class, 'managers_of' ), self::teams_of( $match_id ) ) );
	}

	/**
	 * An error with an HTTP status.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  Status.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( 'clanbite_result_' . $code, $message, array( 'status' => $status ) );
	}
}
