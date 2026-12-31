<?php
/**
 * Renders teams ranked by their record.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$preview = clanbite_is_editor_preview();
$rows    = clanbite_matches_get_standings(
	array(
		'source'      => (string) ( $attributes['source'] ?? 'record' ),
		'rank_by'     => (string) ( $attributes['rankBy'] ?? 'points' ),
		'win_points'  => (int) ( $attributes['winPoints'] ?? -1 ),
		'draw_points' => (int) ( $attributes['drawPoints'] ?? -1 ),
		// One competition or season, or its current season: the table of a league is of that league's matches only.
		'competition' => \Kernowdev\Clanbite\Extensions\Matches\Competitions::resolve( absint( $attributes['competitionId'] ?? 0 ), ! empty( $attributes['competitionCurrent'] ) ),
		// The editor shows every team, so the table has something in it before anybody has played.
		'min_played'  => $preview ? 0 : (int) ( $attributes['minPlayed'] ?? 1 ),
	)
);

$current = absint( $attributes['teamId'] ?? 0 );
if ( $current < 1 && ! $preview ) {
	$current = (int) clanbite_team_block_resolve_team_id( (array) $block->context );
}

$limit = max( 1, min( 500, (int) ( $attributes['limit'] ?? 10 ) ) );
$shown = array_slice( $rows, 0, $limit );
// The highlighted team stays in view even when it is below the cut.
if ( ! empty( $attributes['highlightTeam'] ) && $current > 0 ) {
	foreach ( array_slice( $rows, $limit ) as $row ) {
		if ( $row['team_id'] === $current ) {
			$shown[] = $row;
		}
	}
}

// Points for, against, difference and bonus exist only when the table was built from finished matches, so they are never shown over a
// stored record (every cell would read 0). The sport chosen under Matches says which of them a table has unless the block says.
$has_detail  = array() !== array_filter( $rows, static fn( array $row ): bool => ! empty( $row['detail'] ) );
$sport_shows = function_exists( 'clanbite_get_active_sport' ) ? (array) ( clanbite_get_active_sport()['standings']['columns'] ?? array() ) : array();

$columns = array();
foreach (
	array(
		'played'     => array( 'showPlayed', _x( 'P', 'matches played column', 'clanbite' ), __( 'Played', 'clanbite' ) ),
		'wins'       => array( 'showWins', _x( 'W', 'wins column', 'clanbite' ), __( 'Won', 'clanbite' ) ),
		'draws'      => array( 'showDraws', _x( 'D', 'draws column', 'clanbite' ), __( 'Drawn', 'clanbite' ) ),
		'losses'     => array( 'showLosses', _x( 'L', 'losses column', 'clanbite' ), __( 'Lost', 'clanbite' ) ),
		'winrate'    => array( 'showWinRate', _x( 'Win %', 'win rate column', 'clanbite' ), __( 'Win rate', 'clanbite' ) ),
		'for'        => array( 'forColumn', _x( 'PF', 'points for column', 'clanbite' ), __( 'Points for', 'clanbite' ) ),
		'against'    => array( 'againstColumn', _x( 'PA', 'points against column', 'clanbite' ), __( 'Points against', 'clanbite' ) ),
		'difference' => array( 'differenceColumn', _x( 'PD', 'points difference column', 'clanbite' ), __( 'Points difference', 'clanbite' ) ),
		'bonus'      => array( 'bonusColumn', _x( 'B', 'bonus points column', 'clanbite' ), __( 'Bonus points', 'clanbite' ) ),
		'points'     => array( 'showPoints', _x( 'Pts', 'points column', 'clanbite' ), __( 'Points', 'clanbite' ) ),
	) as $key => $column
) {
	if ( in_array( $key, array( 'for', 'against', 'difference', 'bonus' ), true ) ) {
		$mode = (string) ( $attributes[ $column[0] ] ?? 'auto' );
		if ( $has_detail && ( 'show' === $mode || ( 'auto' === $mode && in_array( $key, $sport_shows, true ) ) ) ) {
			$columns[ $key ] = $column;
		}
		continue;
	}
	if ( ! isset( $attributes[ $column[0] ] ) || $attributes[ $column[0] ] ) {
		// The win rate is left out of a table that shows points for and against, as a rugby or football table does, unless the block says so.
		if ( 'winrate' === $key ) {
			$mode = (string) ( $attributes['winRateColumn'] ?? 'auto' );
			if ( 'hide' === $mode || ( 'auto' === $mode && $has_detail && array() !== $sport_shows ) ) {
				continue;
			}
		}
		$columns[ $key ] = $column;
	}
}

$sortable = ! empty( $attributes['enableSort'] ) && count( $shown ) > 1 && ! $preview;
$wrapper  = get_block_wrapper_attributes(
	array(
		'class' => 'clanbite-league-table'
			. ( ! isset( $attributes['striped'] ) || $attributes['striped'] ? ' is-striped' : '' )
			// A table with many columns (a rugby table has ten) tightens up, so the points column is not pushed out of view.
			. ( count( $columns ) > 8 ? ' is-dense' : '' ),
	)
);

$head = static function ( string $key, string $short, string $long ) use ( $sortable ): void {
	$label = '<abbr title="' . esc_attr( $long ) . '">' . esc_html( $short ) . '</abbr>';
	echo '<th scope="col" class="clanbite-league-table__col clanbite-league-table__col--' . esc_attr( $key ) . '"' . ( $sortable ? ' aria-sort="' . ( 'position' === $key ? 'ascending' : 'none' ) . '"' : '' ) . '>';
	if ( $sortable ) {
		echo '<button type="button" class="clanbite-league-table__sort" data-wp-on--click="actions.sort" data-column="' . esc_attr( $key ) . '">' . wp_kses_post( $label ) . '</button>';
	} else {
		echo wp_kses_post( $label );
	}
	echo '</th>';
};
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	<?php echo $sortable ? 'data-wp-interactive="clanbite/league-table"' : ''; ?>
>

	<?php if ( array() === $shown ) : ?>
		<?php $empty = trim( (string) ( $attributes['emptyText'] ?? '' ) ); ?>
		<?php
		echo wp_kses(
			clanbite_render_empty_state(
				'' !== $empty ? $empty : __( 'No team has played a match yet.', 'clanbite' ),
				array(
					'context' => 'matches',
					'class'   => 'clanbite-league-table__empty',
				)
			),
			array( 'p' => array( 'class' => true ) )
		);
		?>
	<?php else : ?>
		<div class="clanbite-league-table__scroll">
			<table>
				<caption class="screen-reader-text"><?php echo esc_html( __( 'League table', 'clanbite' ) ); ?></caption>
				<thead>
					<tr>
						<?php $head( 'position', '#', __( 'Position', 'clanbite' ) ); ?>
						<?php $head( 'name', __( 'Team', 'clanbite' ), __( 'Team', 'clanbite' ) ); ?>
						<?php
						foreach ( $columns as $key => $column ) {
							$head( $key, $column[1], $column[2] );
						}
						?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $shown as $row ) : ?>
						<tr<?php echo ! empty( $attributes['highlightTeam'] ) && $row['team_id'] === $current ? ' class="is-current" aria-current="true"' : ''; ?>>
							<td data-value="<?php echo esc_attr( (string) $row['position'] ); ?>"><?php echo esc_html( clanbite_format_number( $row['position'] ) ); ?></td>
							<th scope="row" data-value="<?php echo esc_attr( $row['name'] ); ?>">
								<span class="clanbite-league-table__team">
									<?php
									if ( ! empty( $attributes['showAvatars'] ) ) {
										echo wp_kses(
											clanbite_render_avatar(
												array(
													'type' => 'team',
													'id'   => $row['team_id'],
													'size' => 'small',
													'context' => 'league_table',
													'extension' => 'clanbite',
												)
											),
											clanbite_block_fragment_allowed_html()
										);
									}
									?>
									<a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['name'] ); ?></a>
								</span>
							</th>
							<?php foreach ( array_keys( $columns ) as $key ) : ?>
								<td data-value="<?php echo esc_attr( (string) $row[ $key ] ); ?>"><?php echo esc_html( 'winrate' === $key ? clanbite_format_stat( (float) $row[ $key ], 'percent' ) : ( ( 'difference' === $key && $row[ $key ] > 0 ? '+' : '' ) . clanbite_format_number( $row[ $key ] ) ) ); ?></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</div>
