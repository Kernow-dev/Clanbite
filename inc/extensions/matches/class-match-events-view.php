<?php
/**
 * Who may score a match, what each viewer sees of its feed, and the timeline markup.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches;

/**
 * The one place that decides what a viewer may know about a match's events. Public viewers get official events, or the shared
 * (unofficial) ones while there are none. Private server logs go only to referees, the team that owns the server, and both teams
 * once the result is in dispute.
 *
 * @since 1.13.0
 */
final class Match_Events_View {

	/**
	 * The authority a person's scoring carries on a match.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $user_id  User ID.
	 * @return string `official`, `shared`, or empty when they may not score.
	 */
	public static function scorer_authority( int $match_id, int $user_id ): string {
		$authority = '';
		// A disputed result is settled with the referee's decision form, not by scoring over it.
		if ( $user_id > 0 && 'clanbite_match' === get_post_type( $match_id ) && Result_Disputes::STATE_DISPUTED !== Result_Disputes::state( $match_id ) ) {
			$managed  = self::managed( $match_id, $user_id );
			$neutral  = array() === array_filter(
				Match_Events::sides( $match_id ),
				static fn( int $team ): bool => $team > 0 && function_exists( 'clanbite_teams_get_member_role' ) && null !== clanbite_teams_get_member_role( $team, $user_id )
			);
			$settings = get_option( 'clanbite_matches_settings', array() );
			if ( Result_Disputes::can_referee( $match_id, $user_id ) || ( $neutral && user_can( $user_id, 'edit_others_posts' ) ) ) {
				$authority = Match_Events::AUTHORITY_OFFICIAL;
			} elseif ( array() !== $managed && ! empty( $settings['scorer_team_admins'] ) ) {
				$authority = Match_Events::AUTHORITY_SHARED;
			}
		}

		/**
		 * Filters who may use the live scorer, and with what authority.
		 *
		 * @since 1.13.0
		 *
		 * @param string $authority `official`, `shared` or empty.
		 * @param int    $match_id  Match post ID.
		 * @param int    $user_id   User ID.
		 */
		$authority = (string) apply_filters( 'clanbite_match_scorer_authority', $authority, $match_id, $user_id );

		return $user_id > 0 && in_array( $authority, array( Match_Events::AUTHORITY_OFFICIAL, Match_Events::AUTHORITY_SHARED ), true ) ? $authority : '';
	}

	/**
	 * Whether a match is being played now, or is about to be: marked live, or between an hour before and twelve hours after its
	 * start.
	 *
	 * @param int $match_id Match post ID.
	 * @return bool
	 */
	public static function in_play( int $match_id ): bool {
		if ( Matches::STATUS_LIVE === get_post_meta( $match_id, 'clanbite_match_status', true ) ) {
			return true;
		}
		$starts = strtotime( (string) get_post_meta( $match_id, 'clanbite_match_scheduled_at', true ) . ' UTC' );

		return false !== $starts && time() >= $starts - HOUR_IN_SECONDS && time() <= $starts + 12 * HOUR_IN_SECONDS;
	}

	/**
	 * A match's feed as a viewer may see it. Callers check the viewer may see the match itself.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $viewer   Viewer.
	 * @return array<string, mixed>
	 */
	public static function view( int $match_id, int $viewer ): array {
		$all      = Match_Events::entries( $match_id );
		$by       = static fn( string $authority ): array => array_values( array_filter( $all, static fn( array $e ): bool => $e['authority'] === $authority ) );
		$official = $by( Match_Events::AUTHORITY_OFFICIAL );
		$public   = array() !== $official ? $official : $by( Match_Events::AUTHORITY_SHARED );
		$private  = array_values( array_filter( $by( Match_Events::AUTHORITY_PRIVATE ), static fn( array $e ): bool => self::may_see_private( $match_id, $viewer, $e ) ) );
		$score    = Match_Events::score( $public, Match_Events::sport_of( $match_id ) );
		$status   = (string) get_post_meta( $match_id, 'clanbite_match_status', true );
		$teams    = array();
		foreach ( Match_Events::sides( $match_id ) as $side => $team ) {
			$teams[ $side ]         = array(
				'id'   => $team,
				'name' => 'away' === $side && $team < 1 ? clanbite_matches_resolve_away_team_title( $match_id ) : clanbite_matches_team_title( $team ),
			);
			$teams[ $side ]['name'] = wp_specialchars_decode( (string) $teams[ $side ]['name'], ENT_QUOTES );
		}

		return array(
			'matchId' => $match_id,
			'teams'   => $teams,
			'score'   => array(
				'home' => $score['home'],
				'away' => $score['away'],
			),
			'phase'   => $score['phase'],
		) + ( isset( $score['decided'] ) ? array(
			// A match that was played on: in overtime, or by a shootout whose goals are below.
			'decided'       => $score['decided'],
			'shootout'      => $score['shootout'] ?? null,
			'overtimeLabel' => (string) ( Match_Events::sport_of( $match_id )['overtime']['label'] ?? '' ),
		) : array() ) + ( self::timed( $match_id ) ? array(
			// Match time so far, for a sport with timed periods: a page ticks it up from here.
			'clock' => self::clock_of( $public ),
		) : array() ) + ( isset( $score['sets'] ) ? array(
			// A match played as sets: the score above is sets won; these are the points behind it.
			'sets'    => $score['sets'],
			'current' => $score['current'],
			'winner'  => $score['winner'],
		) + ( isset( $score['game'] ) ? array(
			// Tennis and padel: the game in play, as it is called (15, 30, 40, Deuce, Ad).
			'game' => Match_Events::game_text( $score, (array) Match_Events::sport_of( $match_id )['scoring'] ),
		) : array() ) : array() ) + array(
			'unofficial' => array() === $official && array() !== $public,
			// Whether a page should keep asking for news.
			'follow'     => 'ended' !== $score['phase'] && Match_Events::is_open( $match_id ) && ( '' !== $score['phase'] || self::in_play( $match_id ) ),
			'events'     => array_map( array( self::class, 'describe' ), $public ),
			'serverLog'  => array_map( array( self::class, 'describe' ), $private ),
			'last'       => $all ? (int) end( $all )['id'] : 0,
		);
	}

	/**
	 * Whether a match is played in timed periods, so it has a clock.
	 *
	 * @param int $match_id Match post ID.
	 * @return bool
	 */
	private static function timed( int $match_id ): bool {
		$sport = Match_Events::sport_of( $match_id );

		return null !== $sport && (int) ( $sport['period']['minutes'] ?? 0 ) > 0;
	}

	/**
	 * The match clock for the events a viewer may see.
	 *
	 * @param array<int, array<string, mixed>> $events Public events, oldest first.
	 * @return array{seconds: int, running: bool, text: string}
	 */
	private static function clock_of( array $events ): array {
		$clock = Match_Events::clock( $events );

		return array(
			'seconds' => $clock['seconds'],
			'running' => $clock['running'],
			'text'    => clanbite_format_match_clock( $clock['seconds'] ),
		);
	}

	/**
	 * The score a team's own server reported, to fill in that team's result report.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $team_id  Team.
	 * @return array{home: int, away: int}|null Null unless the server reported full time.
	 */
	public static function suggested_score( int $match_id, int $team_id ): ?array {
		foreach ( array_reverse( Match_Events::entries( $match_id, array( Match_Events::AUTHORITY_PRIVATE ) ) ) as $event ) {
			if ( 'end' === Match_Events::kind_of( $event['type'] ) && $team_id > 0 && Report_Sources::team_of( $event['source_id'] ) === $team_id ) {
				return array(
					'home' => $event['home_score'],
					'away' => $event['away_score'],
				);
			}
		}

		return null;
	}

	/**
	 * The timeline markup for a view, newest first. Everything in it is escaped here.
	 *
	 * @param array<string, mixed> $view From {@see Match_Events_View::view()}.
	 * @return string Empty when there is nothing to show.
	 */
	public static function html( array $view ): string {
		if ( array() === $view['events'] && array() === $view['serverLog'] ) {
			return '';
		}
		$live = '';
		$body = '';
		if ( array() !== $view['events'] ) {
			$phases = array(
				'live'   => __( 'Live', 'clanbite' ),
				'paused' => __( 'Paused', 'clanbite' ),
				'ended'  => __( 'Full time', 'clanbite' ),
			);
			$live  .= sprintf(
				'<div class="clanbite-match-timeline__score is-%s"><span class="clanbite-match-timeline__team">%s</span><strong>%d – %d</strong><span class="clanbite-match-timeline__team">%s</span></div>',
				esc_attr( $view['phase'] ),
				esc_html( $view['teams']['home']['name'] ),
				(int) $view['score']['home'],
				(int) $view['score']['away'],
				esc_html( $view['teams']['away']['name'] )
			);
			// A match played as sets: the points of each finished set, and of the one in play.
			if ( ! empty( $view['sets'] ) || ! empty( $view['current']['home'] ) || ! empty( $view['current']['away'] ) ) {
				$live .= sprintf(
					'<p class="clanbite-match-timeline__sets">%s%s</p>',
					esc_html( function_exists( 'clanbite_format_set_scores' ) ? clanbite_format_set_scores( (array) ( $view['sets'] ?? array() ) ) : '' ),
					'ended' !== $view['phase'] && ( ! empty( $view['current']['home'] ) || ! empty( $view['current']['away'] ) )
						? sprintf(
							/* translators: 1: home points, 2: away points in the set being played. */
							' <span class="clanbite-match-timeline__set-now">' . esc_html__( '(this set: %1$d–%2$d)', 'clanbite' ) . '</span>',
							(int) $view['current']['home'],
							(int) $view['current']['away']
						)
						: ''
				);
			}
			// How it was decided, and the match time while it is on.
			$how = function_exists( 'clanbite_format_decided' ) && ! empty( $view['decided'] ) ? clanbite_format_decided( (string) $view['decided'], (int) ( $view['shootout']['home'] ?? 0 ), (int) ( $view['shootout']['away'] ?? 0 ), (string) ( $view['overtimeLabel'] ?? '' ) ) : '';
			if ( '' !== $how ) {
				$live .= '<p class="clanbite-match-timeline__decided">' . esc_html( $how ) . '</p>';
			}
			if ( ! empty( $view['clock'] ) && 'ended' !== $view['phase'] ) {
				$live .= sprintf(
					'<p class="clanbite-match-timeline__clock"><output data-clock data-seconds="%d" data-running="%d">%s</output></p>',
					(int) $view['clock']['seconds'],
					! empty( $view['clock']['running'] ) ? 1 : 0,
					esc_html( (string) $view['clock']['text'] )
				);
			}
			$live .= sprintf(
				'<p class="clanbite-match-timeline__phase">%s%s</p>',
				esc_html( $phases[ $view['phase'] ] ?? '' ),
				$view['unofficial'] ? ' <span class="clanbite-match-timeline__unofficial">' . esc_html__( 'Unofficial: scored by a team', 'clanbite' ) . '</span>' : ''
			);
			// A match played as sets has a point for every rally: the timeline lists what happened in the match (timeouts, notes, full time)
			// and the sets above tell the score, rather than printing a line for each point. The points stay in `events`.
			$listed = isset( $view['sets'] ) ? array_values( array_filter( $view['events'], static fn( array $item ): bool => 'score' !== $item['kind'] ) ) : $view['events'];
			$body  .= self::list_html( $listed, $view['teams'], (int) ( $view['matchId'] ?? 0 ) );
		}
		if ( array() !== $view['serverLog'] ) {
			$body .= sprintf(
				'<details class="clanbite-match-timeline__log"><summary>%s</summary>%s</details>',
				esc_html__( 'Server log (not public)', 'clanbite' ),
				self::list_html( $view['serverLog'], $view['teams'], (int) ( $view['matchId'] ?? 0 ) )
			);
		}

		// Only the score is announced to a screen reader when it changes; the list below it is not read out again each time.
		$html  = '' === $live ? '' : '<div class="clanbite-match-timeline__live" data-part="live" role="status" aria-live="polite" aria-atomic="true">' . $live . '</div>';
		$html .= '<div class="clanbite-match-timeline__body" data-part="body">' . $body . '</div>';

		return $html;
	}

	/**
	 * One event, ready to show.
	 *
	 * @param array<string, mixed> $event Stored event.
	 * @return array<string, mixed>
	 */
	public static function describe( array $event ): array {
		static $players = array();
		$types          = Match_Events::types();
		$kind           = Match_Events::kind_of( $event['type'] );
		$pid            = (int) $event['player_id'];
		if ( $pid > 0 && ! array_key_exists( $pid, $players ) ) {
			$user            = get_userdata( $pid );
			$players[ $pid ] = $user ? array(
				'id'   => (int) $user->ID,
				'name' => clanbite_get_player_name( $user, array( 'context' => 'match' ) ),
				'url'  => function_exists( 'clanbite_get_player_profile_url' ) ? clanbite_get_player_profile_url( (int) $user->ID ) : '',
			) : null;
		}
		$item = array(
			'id'     => $event['id'],
			'type'   => $event['type'],
			'kind'   => $kind,
			'title'  => (string) ( $types[ $event['type'] ]['label'] ?? $event['type'] ),
			'side'   => $event['side'],
			'player' => $pid > 0 ? $players[ $pid ] : null,
			'points' => $event['points'],
			'period' => $event['period'],
			'clock'  => $event['clock'],
			'note'   => $event['label'],
			'time'   => (int) strtotime( $event['created_gmt'] . ' UTC' ),
		);
		if ( 'set' === $kind || 'end' === $kind ) {
			$item['score'] = array(
				'home' => $event['home_score'],
				'away' => $event['away_score'],
			);
		}

		/**
		 * Filters how one match event is described on the timeline and in REST.
		 *
		 * @since 1.13.0
		 *
		 * @param array<string, mixed> $item  What is shown.
		 * @param array<string, mixed> $event Stored event.
		 */
		return (array) apply_filters( 'clanbite_match_event_item', $item, $event );
	}

	/**
	 * Teams in a match that a person manages. Also works when only one side is a team on this site.
	 *
	 * @param int $match_id Match post ID.
	 * @param int $user_id  User ID.
	 * @return int[]
	 */
	public static function managed( int $match_id, int $user_id ): array {
		if ( $user_id < 1 || ! function_exists( 'clanbite_teams_get_member_role' ) ) {
			return array();
		}

		return array_values(
			array_filter(
				Match_Events::sides( $match_id ),
				static fn( int $team ): bool => $team > 0 && in_array( clanbite_teams_get_member_role( $team, $user_id ), array( 'admin', 'editor' ), true )
			)
		);
	}

	/**
	 * Whether a viewer may see a private (server log) event.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param int                  $viewer   Viewer.
	 * @param array<string, mixed> $event    Event.
	 * @return bool
	 */
	private static function may_see_private( int $match_id, int $viewer, array $event ): bool {
		if ( $viewer < 1 ) {
			return false;
		}
		$managed = self::managed( $match_id, $viewer );
		if ( Result_Disputes::can_referee( $match_id, $viewer ) || ( array() === $managed && user_can( $viewer, 'manage_options' ) ) ) {
			return true;
		}
		$owner = Report_Sources::team_of( $event['source_id'] );
		if ( $owner > 0 && in_array( $owner, $managed, true ) ) {
			return true;
		}

		return array() !== $managed && in_array( Result_Disputes::state( $match_id ), array( Result_Disputes::STATE_DISPUTED, Result_Disputes::STATE_APPEALED ), true );
	}

	/**
	 * A list of described events, newest first.
	 *
	 * @param array<int, array<string, mixed>>    $items Described events.
	 * @param array<string, array<string, mixed>> $teams Teams by side.
	 * @param int                                 $match_id Match post ID, for the sport's wording.
	 * @return string
	 */
	private static function list_html( array $items, array $teams, int $match_id = 0 ): string {
		$html = '';
		foreach ( array_reverse( $items ) as $item ) {
			$title = (string) $item['title'];
			if ( 'score' === $item['kind'] ) {
				$title .= sprintf( ' %+d', (int) $item['points'] );
			} elseif ( isset( $item['score'] ) ) {
				$title .= sprintf( ' %d – %d', (int) $item['score']['home'], (int) $item['score']['away'] );
			}
			$who = $item['side'] ? (string) $teams[ $item['side'] ]['name'] : '';
			if ( $item['player'] ) {
				$name = esc_html( $item['player']['name'] );
				$name = $item['player']['url'] ? sprintf( '<a href="%s">%s</a>', esc_url( $item['player']['url'] ), $name ) : $name;
				$who  = esc_html( $who ) . ( '' === $who ? '' : ' · ' ) . $name;
			} else {
				$who = esc_html( $who );
			}
			$when = array();
			if ( $item['period'] > 0 ) {
				$when[] = function_exists( 'clanbite_sport_period_label' )
					? clanbite_sport_period_label( (int) $item['period'], $match_id )
					/* translators: %d: round or period number. */
					: sprintf( __( 'Round %d', 'clanbite' ), $item['period'] );
			}
			if ( $item['clock'] > 0 ) {
				$when[] = sprintf( '%d:%02d', intdiv( $item['clock'], 60 ), $item['clock'] % 60 );
			}
			$when[] = clanbite_format_time(
				(int) $item['time'],
				array(
					'type'    => 'time',
					'context' => 'match-timeline',
				)
			);
			$html  .= sprintf(
				'<li class="clanbite-match-timeline__event is-%s%s"><span class="clanbite-match-timeline__when">%s</span><span class="clanbite-match-timeline__what"><strong>%s</strong>%s%s</span></li>',
				esc_attr( $item['kind'] ),
				$item['side'] ? ' is-side-' . esc_attr( $item['side'] ) : '',
				esc_html( implode( ' · ', $when ) ),
				esc_html( $title ),
				'' === $who ? '' : '<span>' . $who . '</span>',
				'' === (string) $item['note'] ? '' : '<span>' . esc_html( $item['note'] ) . '</span>'
			);
		}

		return '<ol class="clanbite-match-timeline__events">' . $html . '</ol>';
	}
}
