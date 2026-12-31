<?php
/**
 * Renders finished matches as a list, a form guide or a head-to-head.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

if ( ! clanbite_matches() ) {
	return;
}

$preview = clanbite_is_editor_preview();
$scope   = sanitize_key( (string) ( $attributes['scope'] ?? 'auto' ) );
$display = sanitize_key( (string) ( $attributes['display'] ?? 'list' ) );
$context = (array) $block->context;

$team_id   = absint( $attributes['teamId'] ?? 0 );
$player_id = absint( $attributes['playerId'] ?? 0 );
if ( 'team' === $scope || 'auto' === $scope ) {
	$team_id = $team_id > 0 || $preview ? $team_id : (int) clanbite_team_block_resolve_team_id( $context );
}

$team_ids = null;
if ( 'player' === $scope ) {
	$player_id = $player_id > 0 ? $player_id : (int) clanbite_player_blocks_resolve_subject_user_id( $block );
	$team_ids  = clanbite_players_get_team_ids( $player_id );
} elseif ( 'site' !== $scope && $team_id > 0 ) {
	$team_ids = array( $team_id );
} elseif ( 'team' === $scope ) {
	$team_ids = array();
}

$opponent = absint( $attributes['opponentId'] ?? 0 );
$count    = max( 1, min( 100, (int) ( $attributes['count'] ?? 5 ) ) );
$scores   = clanbite_matches_scores_visible();

// A form guide and a head-to-head only make sense from one side, and only while results may be shown.
$results = clanbite_matches_get_results(
	array(
		'team_ids'    => $team_ids,
		'opponent_id' => $opponent,
		'competition' => \Kernowdev\Clanbite\Extensions\Matches\Competitions::resolve( absint( $attributes['competitionId'] ?? 0 ), ! empty( $attributes['competitionCurrent'] ) ),
		// The summary counts every meeting, not only the ones listed.
		'limit'       => ! empty( $attributes['showSummary'] ) ? 500 : $count,
	)
);

if ( array() === $results && $preview ) {
	foreach ( array( array( 3, 1, 'win' ), array( 2, 2, 'draw' ), array( 0, 2, 'loss' ), array( 4, 0, 'win' ), array( 2, 1, 'win' ) ) as $index => $sample ) {
		$results[] = array(
			'id'         => 0,
			'url'        => '#',
			'time'       => time() - ( $index + 1 ) * WEEK_IN_SECONDS,
			'home_id'    => 0,
			'away_id'    => 0,
			'home'       => __( 'Home team', 'clanbite' ),
			'away'       => __( 'Away team', 'clanbite' ),
			'home_score' => $sample[0],
			'away_score' => $sample[1],
			'side'       => 'home',
			'outcome'    => $sample[2],
		);
	}
}

if ( array() === $results && ! empty( $attributes['hideWhenEmpty'] ) ) {
	return;
}

$outcomes = array(
	'win'  => array( _x( 'W', 'match won, one letter', 'clanbite' ), __( 'Won', 'clanbite' ) ),
	'draw' => array( _x( 'D', 'match drawn, one letter', 'clanbite' ), __( 'Drew', 'clanbite' ) ),
	'loss' => array( _x( 'L', 'match lost, one letter', 'clanbite' ), __( 'Lost', 'clanbite' ) ),
);
$badge    = static function ( string $outcome, string $extra = '' ) use ( $outcomes ): string {
	if ( ! isset( $outcomes[ $outcome ] ) ) {
		return '';
	}

	return '<span class="clanbite-match-results__outcome is-' . esc_attr( $outcome ) . '" title="' . esc_attr( trim( $outcomes[ $outcome ][1] . ' ' . $extra ) ) . '"><span aria-hidden="true">' . esc_html( $outcomes[ $outcome ][0] ) . '</span><span class="screen-reader-text">' . esc_html( trim( $outcomes[ $outcome ][1] . ' ' . $extra ) ) . '</span></span>';
};

$summary = array(
	'win'  => 0,
	'draw' => 0,
	'loss' => 0,
);
foreach ( $results as $result ) {
	if ( isset( $summary[ $result['outcome'] ] ) ) {
		++$summary[ $result['outcome'] ];
	}
}
$shown     = array_slice( $results, 0, $count );
$page_size = absint( $attributes['pageSize'] ?? 0 );
$paged     = 'list' === $display && $page_size > 0 && count( $shown ) > $page_size && ! $preview;

$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-match-results is-display-' . ( 'form' === $display ? 'form' : 'list' ) ) );
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	<?php if ( $paged ) : ?>
		data-wp-interactive="clanbite/match-results"
		<?php
		echo wp_interactivity_data_wp_context( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
			array(
				'visible'  => $page_size,
				'pageSize' => $page_size,
				'total'    => count( $shown ),
			)
		);
		?>
		data-wp-watch="callbacks.reveal"
	<?php endif; ?>
>

	<?php if ( array() === $results ) : ?>
		<?php $empty = trim( (string) ( $attributes['emptyText'] ?? '' ) ); ?>
		<?php
		echo wp_kses(
			clanbite_render_empty_state(
				'' !== $empty ? $empty : __( 'No results yet.', 'clanbite' ),
				array(
					'context' => 'matches',
					'class'   => 'clanbite-match-results__empty',
				)
			),
			array( 'p' => array( 'class' => true ) )
		);
		?>
	<?php else : ?>

		<?php if ( ! empty( $attributes['showSummary'] ) && $scores && null !== $team_ids ) : ?>
			<dl class="clanbite-match-results__summary">
				<?php
				foreach ( array(
					'win'  => __( 'Wins', 'clanbite' ),
					'draw' => __( 'Draws', 'clanbite' ),
					'loss' => __( 'Losses', 'clanbite' ),
				) as $key => $label ) :
					?>
					<div class="is-<?php echo esc_attr( $key ); ?>"><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( clanbite_format_number( $summary[ $key ] ) ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
		<?php endif; ?>

		<?php if ( 'form' === $display ) : ?>
			<?php if ( $scores && null !== $team_ids ) : ?>
				<ol class="clanbite-match-results__form" aria-label="<?php esc_attr_e( 'Recent form, oldest first', 'clanbite' ); ?>">
					<?php foreach ( array_reverse( $shown ) as $result ) : ?>
						<li><a href="<?php echo esc_url( $result['url'] ); ?>"><?php echo wp_kses_post( $badge( $result['outcome'], sprintf( '%s %d–%d %s', $result['home'], $result['home_score'], $result['away_score'], $result['away'] ) ) ); ?></a></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		<?php else : ?>
			<ul class="clanbite-match-results__list">
				<?php foreach ( $shown as $index => $result ) : ?>
					<li class="clanbite-match-results__item"<?php echo $paged && $index >= $page_size ? ' hidden' : ''; ?>>
						<?php
						if ( $scores && ! empty( $attributes['showOutcome'] ) ) {
							echo wp_kses_post( $badge( $result['outcome'] ) );
						}
						?>
						<a class="clanbite-match-results__match" href="<?php echo esc_url( $result['url'] ); ?>">
							<?php foreach ( array( 'home', 'away' ) as $side ) : ?>
								<span class="clanbite-match-results__team clanbite-match-results__team--<?php echo esc_attr( $side ); ?><?php echo $result['side'] === $side ? ' is-subject' : ''; ?>">
									<?php
									if ( ! empty( $attributes['showAvatars'] ) && $result[ $side . '_id' ] > 0 ) {
										echo wp_kses(
											clanbite_render_avatar(
												array(
													'type' => 'team',
													'id'   => $result[ $side . '_id' ],
													'size' => 'small',
													'context' => 'match_results',
													'extension' => 'clanbite',
												)
											),
											clanbite_block_fragment_allowed_html()
										);
									}
									?>
									<span><?php echo esc_html( $result[ $side ] ); ?></span>
								</span>
								<?php if ( 'home' === $side ) : ?>
									<span class="clanbite-match-results__score">
										<?php echo esc_html( $scores && ! empty( $attributes['showScore'] ) ? $result['home_score'] . ' – ' . $result['away_score'] : __( 'vs', 'clanbite' ) ); ?>
									</span>
									<?php if ( $scores && ! empty( $attributes['showScore'] ) && 'regulation' !== ( $result['decided'] ?? 'regulation' ) ) : ?>
										<span class="clanbite-match-results__decided"><?php echo esc_html( clanbite_format_decided( (string) $result['decided'], (int) $result['shootout']['home'], (int) $result['shootout']['away'], (string) ( clanbite_get_active_sport( (int) $result['id'] )['overtime']['label'] ?? '' ) ) ); ?></span>
									<?php endif; ?>
									<?php if ( $scores && ! empty( $attributes['showScore'] ) && ! empty( $result['sets'] ) ) : ?>
										<span class="clanbite-match-results__sets"><?php echo esc_html( clanbite_format_set_scores( $result['sets'] ) ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							<?php endforeach; ?>
						</a>
						<?php if ( ! empty( $attributes['showDate'] ) && $result['time'] > 0 ) : ?>
							<?php
							echo wp_kses(
								clanbite_render_time(
									$result['time'],
									array(
										'type'    => 'date',
										'context' => 'match',
										'class'   => 'clanbite-match-results__date',
									)
								),
								array(
									'time' => array(
										'class'    => true,
										'datetime' => true,
										'title'    => true,
									),
								)
							);
							?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $paged ) : ?>
				<button type="button" class="wp-element-button clanbite-button clanbite-button--ghost clanbite-match-results__more" data-wp-on--click="actions.more" data-wp-bind--hidden="state.allShown"><?php esc_html_e( 'Show more', 'clanbite' ); ?></button>
			<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
<?php
if ( $paged ) {
	wp_interactivity_state(
		'clanbite/match-results',
		array(
			'allShown' => static function (): bool {
				$context = wp_interactivity_get_context( 'clanbite/match-results' );

				return (int) ( $context['visible'] ?? 0 ) >= (int) ( $context['total'] ?? 0 );
			},
		)
	);
}
