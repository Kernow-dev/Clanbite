<?php
/**
 * The referee desk: the results waiting for a person's decision.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

/**
 * One list of what needs a referee, shown by the **Referee desk** block and on the WordPress dashboard.
 *
 * It lists, for the person looking, only the matches they may referee ({@see Result_Disputes::can_referee()}, which leaves out any
 * match their own team plays in). A result waiting for the site owner after an appeal is listed only for administrators.
 * The list never shows what the teams reported: the match page does that, with the evidence, and it applies its own privacy rules.
 *
 * @since 1.13.0
 */
final class Referee_Desk {

	/**
	 * Most matches listed.
	 */
	private const LIMIT = 50;

	/**
	 * Hook the dashboard widget.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'dashboard_widget' ) );
	}

	/**
	 * Whether a person may use the desk at all.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function may_use( int $user_id ): bool {
		return $user_id > 0 && Result_Disputes::enabled() && ( user_can( $user_id, Result_Disputes::REFEREE_CAP ) || user_can( $user_id, 'manage_options' ) );
	}

	/**
	 * The matches waiting for the person, most urgent first.
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array{id: int, title: string, url: string, teams: string, state: string, group: string, label: string, note: string, when: int}>
	 */
	public static function queue( int $user_id ): array {
		if ( ! self::may_use( $user_id ) ) {
			return array();
		}
		$groups = array(
			Result_Disputes::STATE_DISPUTED => 0,
			Result_Disputes::STATE_APPEALED => 1,
			Result_Disputes::STATE_DECIDED  => 2,
		);
		$ids    = get_posts(
			array(
				'post_type'        => 'clanbite_match',
				'post_status'      => 'publish',
				'fields'           => 'ids',
				'numberposts'      => self::LIMIT,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A short list, narrowed by a single meta key.
					array(
						'key'     => Result_Disputes::META_STATE,
						'value'   => array_keys( $groups ),
						'compare' => 'IN',
					),
				),
				'suppress_filters' => false,
			)
		);
		$rows   = array();
		foreach ( $ids as $id ) {
			$id    = (int) $id;
			$state = Result_Disputes::state( $id );
			// An appeal is the site owner's to decide.
			if ( ! isset( $groups[ $state ] ) || ! Result_Disputes::can_referee( $id, $user_id ) || ( Result_Disputes::STATE_APPEALED === $state && ! user_can( $user_id, 'manage_options' ) ) ) {
				continue;
			}
			$teams = array_map(
				static fn( int $team ): string => clanbite_get_team_name(
					$team,
					array(
						'context' => 'referee',
						'plain'   => true,
					)
				),
				Result_Disputes::teams_of( $id )
			);
			$note  = '';
			if ( Result_Disputes::STATE_DISPUTED === $state ) {
				$note = 'no_reply' === (string) get_post_meta( $id, Result_Disputes::META_REASON, true )
					? __( 'The other team did not answer in time.', 'clanbite' )
					: __( 'The two teams reported different scores.', 'clanbite' );
			} elseif ( Result_Disputes::STATE_DECIDED === $state ) {
				$until = (int) ( (array) get_post_meta( $id, Result_Disputes::META_DECISION, true ) )['appeal_until'];
				if ( $until > 0 ) {
					/* translators: %s: date and time the appeal window closes. */
					$note = sprintf( __( 'Final unless appealed by %s.', 'clanbite' ), clanbite_format_time( $until, array( 'context' => 'referee' ) ) );
				}
			} else {
				$note = __( 'A team appealed. The site owner decides.', 'clanbite' );
			}
			$entries = Result_Log::entries( $id, Result_Disputes::STATE_DISPUTED === $state ? 'disputed' : ( Result_Disputes::STATE_APPEALED === $state ? 'appeal' : 'decision' ) );
			$last    = end( $entries );
			$rows[]  = array(
				'id'    => $id,
				'title' => wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES ),
				'url'   => (string) get_permalink( $id ),
				'teams' => implode( ' – ', $teams ),
				'state' => $state,
				'group' => (string) $groups[ $state ],
				'label' => Result_Disputes::state_label( $state ),
				'note'  => $note,
				'when'  => $last ? (int) strtotime( $last['created_gmt'] . ' UTC' ) : 0,
			);
		}
		// What needs a decision first, then appeals, then what is only waiting out its appeal window; the longest wait first.
		usort(
			$rows,
			static fn( array $a, array $b ): int => array( $a['group'], $a['when'] ) <=> array( $b['group'], $b['when'] )
		);

		/**
		 * Filters the matches on the referee desk for a person.
		 *
		 * @since 1.13.0
		 *
		 * @param array<int, array<string, mixed>> $rows    Rows: `id`, `title`, `url`, `teams`, `state`, `label`, `note`, `when`.
		 * @param int                              $user_id The person looking.
		 */
		return (array) apply_filters( 'clanbite_referee_desk_queue', $rows, $user_id );
	}

	/**
	 * The desk as HTML.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows from {@see Referee_Desk::queue()}.
	 * @return string Empty when there are no rows.
	 */
	public static function html( array $rows ): string {
		if ( array() === $rows ) {
			return '';
		}
		$out = '<ul class="clanbite-referee-desk__list">';
		foreach ( $rows as $row ) {
			$waiting = (int) $row['when'] > 0
				? sprintf(
					/* translators: %s: how long, such as "3 hours". */
					__( 'Waiting %s', 'clanbite' ),
					clanbite_format_time(
						(int) $row['when'],
						array(
							'type'    => 'duration',
							'context' => 'referee',
						)
					)
				)
				: '';
			$out .= '<li class="clanbite-referee-desk__item is-' . esc_attr( (string) $row['state'] ) . '">'
				. '<a class="clanbite-referee-desk__match" href="' . esc_url( (string) $row['url'] ) . '">' . esc_html( '' !== $row['teams'] ? (string) $row['teams'] : (string) $row['title'] ) . '</a>'
				. '<span class="clanbite-referee-desk__state">' . esc_html( (string) $row['label'] ) . '</span>'
				. ( '' !== $row['note'] ? '<span class="clanbite-referee-desk__note">' . esc_html( (string) $row['note'] ) . '</span>' : '' )
				. ( '' !== $waiting ? '<span class="clanbite-referee-desk__wait">' . esc_html( $waiting ) . '</span>' : '' )
				. '</li>';
		}

		return $out . '</ul>';
	}

	/**
	 * Show the desk on the WordPress dashboard for people who referee.
	 *
	 * @return void
	 */
	public function dashboard_widget(): void {
		if ( ! self::may_use( get_current_user_id() ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'clanbite_referee_desk',
			__( 'Matches waiting for a referee', 'clanbite' ),
			static function (): void {
				$html = self::html( self::queue( get_current_user_id() ) );
				if ( '' === $html ) {
					echo '<p>' . esc_html__( 'Nothing is waiting for a decision.', 'clanbite' ) . '</p>';
					return;
				}
				echo wp_kses_post( $html );
			}
		);
	}
}
