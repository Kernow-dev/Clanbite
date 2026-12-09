<?php
/**
 * Realtime signals for live matches and team feeds (see `inc/realtime.php`).
 *
 * Only a signal is sent ("this match has news"); the page then asks the REST API, which applies the match's and the team's own privacy.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'clanbite_register_realtime_channels',
	static function (): void {
		// Anyone who may see a match may listen for its news (the people the match page already shows its timeline to).
		clanbite_register_realtime_channel(
			'clanbite.match.{match_id}',
			array(
				'label'     => __( 'News about one match (its timeline and score).', 'clanbite' ),
				'authorize' => static function ( int $user_id, array $params ): bool {
					$post    = get_post( absint( $params['match_id'] ?? 0 ) );
					$matches = function_exists( 'clanbite_matches' ) ? clanbite_matches() : null;

					return $post instanceof WP_Post && 'clanbite_match' === $post->post_type && $matches && $matches->viewer_can_see_match( $post, $user_id );
				},
			)
		);
		// A team's feed holds only what a signed-out visitor may also see, so a signal for it tells a signed-in person nothing new.
		clanbite_register_realtime_channel(
			'clanbite.team.{team_id}',
			array(
				'label'     => __( 'News about one team (its feed).', 'clanbite' ),
				'authorize' => static fn( int $user_id, array $params ): bool => $user_id > 0 && 'clanbite_team' === get_post_type( absint( $params['team_id'] ?? 0 ) ),
			)
		);
	}
);

/**
 * Signal a match's listeners, and the feeds of both its teams, that something happened.
 *
 * @param int $match_id Match ID.
 * @return void
 */
function clanbite_matches_realtime_signal( int $match_id ): void {
	if ( ! function_exists( 'clanbite_realtime_publish' ) || $match_id < 1 ) {
		return;
	}
	clanbite_realtime_publish( 'clanbite.match.' . $match_id, 'events', array( 'match' => $match_id ) );
	foreach ( array( 'home_team_id', 'away_team_id' ) as $key ) {
		$team = (int) get_post_meta( $match_id, 'clanbite_match_' . $key, true );
		if ( $team > 0 ) {
			clanbite_realtime_publish( 'clanbite.team.' . $team, 'feed', array( 'match' => $match_id ) );
		}
	}
}
add_action(
	'clanbite_match_event_recorded',
	static function ( $match_id ): void {
		clanbite_matches_realtime_signal( (int) $match_id );
	}
);
add_action(
	'clanbite_match_event_removed',
	static function ( $match_id ): void {
		clanbite_matches_realtime_signal( (int) $match_id );
	}
);
add_action(
	'clanbite_match_result_recorded',
	static function ( $post_id ): void {
		clanbite_matches_realtime_signal( (int) $post_id );
	}
);
