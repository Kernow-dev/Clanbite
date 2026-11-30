<?php
/**
 * Clanbite core's community numbers: players, teams and matches.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * The inserter entry for a stat: a block named after it.
 *
 * @internal
 *
 * @param string               $slug       Stat slug.
 * @param string               $title      Block name.
 * @param string               $description What it shows.
 * @param array<string, mixed> $attributes Extra attributes.
 * @return array<string, mixed>
 */
function clanbite_stat_variation( string $slug, string $title, string $description, array $attributes = array() ): array {
	return array(
		'title'       => $title,
		'description' => $description,
		'attributes'  => array( 'stat' => $slug ) + $attributes,
	);
}

/**
 * A team's record from its profile.
 *
 * @internal
 *
 * @param int $team_id Team.
 * @return array{wins: int, played: int}
 */
function clanbite_stat_team_record( int $team_id ): array {
	$wins = max( 0, (int) get_post_meta( $team_id, 'clanbite_team_wins', true ) );

	return array(
		'wins'   => $wins,
		'played' => $wins + max( 0, (int) get_post_meta( $team_id, 'clanbite_team_losses', true ) ) + max( 0, (int) get_post_meta( $team_id, 'clanbite_team_draws', true ) ),
	);
}

/**
 * Register core's numbers.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_register_core_stats(): void {
	clanbite_register_stat(
		'players',
		array(
			'label'     => __( 'Total players', 'clanbite' ),
			'icon'      => '👥',
			'preview'   => 248,
			'value'     => static function (): int {
				$counts = count_users();

				return (int) $counts['total_users'];
			},
			'noun'      => static fn( int $n ): string => _n( 'Player', 'Players', $n, 'clanbite' ),
			'variation' => clanbite_stat_variation( 'players', __( 'Total players', 'clanbite' ), __( 'How many players have joined.', 'clanbite' ) ),
		)
	);

	clanbite_register_stat(
		'new-players',
		array(
			'label'     => __( 'New players', 'clanbite' ),
			'icon'      => '✨',
			'preview'   => 12,
			'controls'  => array(
				array(
					'key'     => 'days',
					'label'   => __( 'Joined in the last', 'clanbite' ),
					'type'    => 'select',
					'options' => array(
						'1'   => __( '24 hours', 'clanbite' ),
						'7'   => __( '7 days', 'clanbite' ),
						'30'  => __( '30 days', 'clanbite' ),
						'365' => __( 'Year', 'clanbite' ),
					),
					'default' => '30',
				),
			),
			'value'     => static function ( array $context ): int {
				$query = new \WP_User_Query(
					array(
						'fields'      => 'ID',
						'number'      => 1,
						'count_total' => true,
						'date_query'  => array(
							array(
								'column' => 'user_registered',
								'after'  => gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) clanbite_stat_arg( $context, 'days' ) ) * DAY_IN_SECONDS ),
							),
						),
					)
				);

				return (int) $query->get_total();
			},
			'noun'      => static fn( int $n ): string => _n( 'New player', 'New players', $n, 'clanbite' ),
			'variation' => clanbite_stat_variation( 'new-players', __( 'New players count', 'clanbite' ), __( 'How many players joined recently.', 'clanbite' ) ),
		)
	);

	if ( ! post_type_exists( 'clanbite_team' ) ) {
		return;
	}

	clanbite_register_stat(
		'teams',
		array(
			'label'     => __( 'Total teams', 'clanbite' ),
			'icon'      => '🛡️',
			'preview'   => 31,
			'value'     => static fn(): int => (int) wp_count_posts( 'clanbite_team' )->publish,
			'noun'      => static fn( int $n ): string => _n( 'Team', 'Teams', $n, 'clanbite' ),
			'variation' => clanbite_stat_variation( 'teams', __( 'Total teams', 'clanbite' ), __( 'How many teams there are.', 'clanbite' ) ),
		)
	);

	clanbite_register_stat(
		'player-teams',
		array(
			'label'     => __( 'A player’s team count', 'clanbite' ),
			'subject'   => 'player',
			'icon'      => '🛡️',
			'preview'   => 3,
			'value'     => static fn( array $context ): int => count( clanbite_players_get_team_ids( (int) $context['subject_id'] ) ),
			'noun'      => static fn( int $n ): string => _n( 'Team', 'Teams', $n, 'clanbite' ),
			'variation' => clanbite_stat_variation( 'player-teams', __( 'Player team count', 'clanbite' ), __( 'How many teams a player is in.', 'clanbite' ) ),
		)
	);

	$team_visible = static fn( int $team_id ): bool => 'clanbite_team' === get_post_type( $team_id )
		&& ( ( 'publish' === get_post_status( $team_id ) && ! post_password_required( $team_id ) ) || current_user_can( 'edit_post', $team_id ) );

	clanbite_register_stat(
		'team-played',
		array(
			'label'     => __( 'Team matches played', 'clanbite' ),
			'subject'   => 'team',
			'can_view'  => $team_visible,
			'icon'      => '🎮',
			'preview'   => 57,
			'value'     => static fn( array $context ): int => clanbite_stat_team_record( (int) $context['subject_id'] )['played'],
			'noun'      => static fn( int $n ): string => _n( 'Match played', 'Matches played', $n, 'clanbite' ),
			'variation' => clanbite_stat_variation( 'team-played', __( 'Team matches played', 'clanbite' ), __( 'Wins, losses and draws added up.', 'clanbite' ) ),
		)
	);

	clanbite_register_stat(
		'team-win-rate',
		array(
			'label'     => __( 'Team win rate', 'clanbite' ),
			'subject'   => 'team',
			'can_view'  => $team_visible,
			'format'    => 'percent',
			'icon'      => '🏆',
			'preview'   => 64,
			// A team that has not played has no win rate, which is not the same as 0%.
			'value'     => static function ( array $context ): ?int {
				$record = clanbite_stat_team_record( (int) $context['subject_id'] );

				return $record['played'] > 0 ? (int) round( $record['wins'] / $record['played'] * 100 ) : null;
			},
			'noun'      => static fn(): string => __( 'Win rate', 'clanbite' ),
			'variation' => clanbite_stat_variation( 'team-win-rate', __( 'Team win rate', 'clanbite' ), __( 'The share of matches a team has won.', 'clanbite' ) ),
		)
	);
}
add_action( 'clanbite_register_stats', 'clanbite_register_core_stats' );
