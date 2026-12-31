<?php
/**
 * Server render for the Match squads block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$match_id = (int) ( $block->context['postId'] ?? 0 );
if ( $match_id < 1 && is_singular( 'clanbite_match' ) ) {
	$match_id = (int) get_queried_object_id();
}
if ( $match_id < 1 || 'clanbite_match' !== get_post_type( $match_id ) ) {
	return;
}

// The one read path: it applies the match's visibility and keeps an unannounced squad to its own team's managers.
$view  = \Kernowdev\Clanbite\Extensions\Matches\Match_Squad::view( $match_id, get_current_user_id() );
$sides = array();
foreach ( array( 'home', 'away' ) as $side ) {
	if ( isset( $view[ $side ] ) && array() !== array_merge( $view[ $side ]['starters'], $view[ $side ]['bench'] ) ) {
		$sides[ $side ] = $view[ $side ];
	}
}
if ( array() === $sides ) {
	return;
}

$team_name = static function ( string $side ) use ( $match_id, $view ): string {
	$team = (int) $view[ $side ]['team_id'];
	if ( $team > 0 && function_exists( 'clanbite_get_team_name' ) ) {
		return (string) clanbite_get_team_name(
			$team,
			array(
				'context' => 'match',
				'plain'   => true,
			)
		);
	}

	return 'away' === $side && function_exists( 'clanbite_matches_resolve_away_team_title' ) ? (string) clanbite_matches_resolve_away_team_title( $match_id ) : '';
};
$row       = static function ( array $player ): void {
	$name = '' !== $player['url'] ? '<a href="' . esc_url( $player['url'] ) . '">' . esc_html( $player['name'] ) . '</a>' : esc_html( $player['name'] );
	echo '<li class="clanbite-match-squad__player">';
	echo '<span class="clanbite-match-squad__number">' . ( null === $player['number'] ? '' : esc_html( (string) $player['number'] ) ) . '</span> ';
	echo '<span class="clanbite-match-squad__name">' . $name . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	if ( '' !== $player['label'] ) {
		echo ' <span class="clanbite-match-squad__position">' . esc_html( $player['label'] ) . '</span>';
	}
	echo '</li>';
};
$wrapper   = get_block_wrapper_attributes( array( 'class' => 'clanbite-match-squad' ), $block );
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>
	<?php foreach ( $sides as $side => $squad ) : ?>
		<section class="clanbite-match-squad__side is-<?php echo esc_attr( $side ); ?>">
			<h3 class="clanbite-match-squad__team"><?php echo esc_html( $team_name( $side ) ); ?></h3>
			<?php if ( ! $squad['published'] ) : ?>
				<p class="clanbite-match-squad__private"><?php esc_html_e( 'Only you can see this squad until you publish it.', 'clanbite' ); ?></p>
			<?php endif; ?>
			<?php if ( array() !== $squad['starters'] ) : ?>
				<h4 class="clanbite-match-squad__group"><?php esc_html_e( 'Starting', 'clanbite' ); ?></h4>
				<ul class="clanbite-match-squad__list">
					<?php array_map( $row, $squad['starters'] ); ?>
				</ul>
			<?php endif; ?>
			<?php if ( array() !== $squad['bench'] ) : ?>
				<h4 class="clanbite-match-squad__group"><?php esc_html_e( 'Substitutes', 'clanbite' ); ?></h4>
				<ul class="clanbite-match-squad__list">
					<?php array_map( $row, $squad['bench'] ); ?>
				</ul>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>
