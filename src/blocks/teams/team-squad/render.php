<?php
/**
 * Server render for the Team squad block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$team_id = function_exists( 'clanbite_team_block_resolve_team_id' ) ? (int) clanbite_team_block_resolve_team_id( (array) $block->context ) : 0;
if ( $team_id < 1 ) {
	return;
}
$positions = function_exists( 'clanbite_get_positions' ) ? clanbite_get_positions() : array();
$groups    = array();
foreach ( \Kernowdev\Clanbite\Extensions\Matches\Squad::roster( $team_id ) as $player ) {
	// Nothing is shown for a player who has neither a number nor a position: the block is for a squad, not a member list.
	if ( null === $player['number'] && '' === $player['position'] ) {
		continue;
	}
	$label              = '' !== $player['position'] && isset( $positions[ $player['position'] ] ) ? $positions[ $player['position'] ]['label'] : '';
	$groups[ $label ][] = $player;
}
if ( array() === $groups ) {
	return;
}
$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-team-squad' ), $block );
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>
	<?php foreach ( $groups as $label => $players ) : ?>
		<section class="clanbite-team-squad__group">
			<?php if ( '' !== $label ) : ?>
				<h3 class="clanbite-team-squad__position"><?php echo esc_html( (string) $label ); ?></h3>
			<?php endif; ?>
			<ul class="clanbite-team-squad__list">
				<?php foreach ( $players as $player ) : ?>
					<?php
					$url = function_exists( 'clanbite_get_player_profile_url' ) ? (string) clanbite_get_player_profile_url( $player['user_id'] ) : '';
					?>
					<li class="clanbite-team-squad__player">
						<span class="clanbite-team-squad__number"><?php echo null === $player['number'] ? '' : esc_html( (string) $player['number'] ); ?></span>
						<?php
						if ( ! empty( $attributes['showAvatars'] ) && function_exists( 'clanbite_render_avatar' ) ) {
							echo wp_kses(
								clanbite_render_avatar(
									array(
										'type'      => 'player',
										'id'        => $player['user_id'],
										'size'      => 'small',
										'context'   => 'team_squad',
										'extension' => 'clanbite',
									)
								),
								clanbite_block_fragment_allowed_html()
							);
						}
						?>
						<span class="clanbite-team-squad__name">
							<?php if ( '' !== $url ) : ?>
								<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $player['name'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $player['name'] ); ?>
							<?php endif; ?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endforeach; ?>
</div>
