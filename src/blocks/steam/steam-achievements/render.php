<?php
/**
 * Server render for the Steam achievements block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Steam\Library;

if ( ! function_exists( 'clanbite_steam_connected' ) || ! class_exists( Library::class ) ) {
	return;
}
$preview     = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$user_id     = function_exists( 'clanbite_player_blocks_resolve_subject_user_id' ) ? (int) clanbite_player_blocks_resolve_subject_user_id( $block ) : 0;
$viewer_id   = get_current_user_id();
$show_stats  = ! empty( $attributes['showStats'] );
$show_recent = ! empty( $attributes['showRecent'] );

if ( $preview && ( 0 === $user_id || '' === clanbite_steam_get_steam_id( $user_id ) ) ) {
	$rows = array(
		array(
			'name'     => __( 'Sample game', 'clanbite' ),
			'url'      => '',
			'unlocked' => 18,
			'total'    => 40,
			'recent'   => array( __( 'First win', 'clanbite' ), __( 'Team player', 'clanbite' ) ),
			'stats'    => array(
				array(
					'name'  => __( 'Total wins', 'clanbite' ),
					'value' => 120,
				),
			),
		),
	);
} elseif ( $user_id > 0 ) {
	$rows = Library::achievements( $user_id, $viewer_id, max( 1, min( 12, (int) ( $attributes['games'] ?? 4 ) ) ), $show_recent ? 3 : 0, $show_stats );
} else {
	$rows = array();
}
if ( array() === $rows ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( array(), $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<ul class="clanbite-steam-achievements__list" aria-label="<?php esc_attr_e( 'Steam achievements', 'clanbite' ); ?>">
		<?php foreach ( $rows as $row ) : ?>
			<li class="clanbite-steam-achievements__game">
				<div class="clanbite-steam-achievements__title">
					<?php if ( '' !== (string) $row['url'] ) : ?>
						<a href="<?php echo esc_url( (string) $row['url'] ); ?>"><?php echo esc_html( (string) $row['name'] ); ?></a>
					<?php else : ?>
						<span><?php echo esc_html( (string) $row['name'] ); ?></span>
					<?php endif; ?>
					<span class="clanbite-steam-achievements__count">
						<?php
						echo esc_html(
							(int) $row['total'] > 0
								/* translators: 1: achievements unlocked, 2: achievements in the game. */
								? sprintf( __( '%1$s of %2$s', 'clanbite' ), clanbite_format_number( (int) $row['unlocked'] ), clanbite_format_number( (int) $row['total'] ) )
								: clanbite_format_number( (int) $row['unlocked'] )
						);
						?>
					</span>
				</div>
				<?php if ( (int) $row['total'] > 0 ) : ?>
					<progress class="clanbite-steam-achievements__bar" max="<?php echo esc_attr( (string) (int) $row['total'] ); ?>" value="<?php echo esc_attr( (string) (int) $row['unlocked'] ); ?>"><?php echo esc_html( (string) (int) $row['unlocked'] ); ?></progress>
				<?php endif; ?>
				<?php if ( $show_recent && array() !== $row['recent'] ) : ?>
					<p class="clanbite-steam-achievements__recent">
						<?php
						/* translators: %s: comma separated names of the latest achievements. */
						echo esc_html( sprintf( __( 'Latest: %s', 'clanbite' ), implode( ', ', array_map( 'strval', $row['recent'] ) ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( $show_stats && ! empty( $row['stats'] ) ) : ?>
					<p class="clanbite-steam-achievements__stats">
						<?php
						$parts = array();
						foreach ( array_slice( (array) $row['stats'], 0, 4 ) as $stat ) {
							$parts[] = sprintf( '%s: %s', (string) $stat['name'], clanbite_format_number( (float) $stat['value'] ) );
						}
						echo esc_html( implode( ' · ', $parts ) );
						?>
					</p>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
