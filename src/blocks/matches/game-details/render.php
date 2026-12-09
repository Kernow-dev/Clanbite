<?php
/**
 * Server render for the Game details block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Extensions\Matches\Games;

if ( ! class_exists( Games::class ) ) {
	return;
}
$preview = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$id      = (int) ( $attributes['game'] ?? 0 );
if ( $id < 1 && 'clanbite_game' === ( $block->context['postType'] ?? '' ) ) {
	$id = (int) ( $block->context['postId'] ?? 0 );
}
if ( $id < 1 && is_singular( 'clanbite_game' ) ) {
	$id = (int) get_queried_object_id();
}
$game = $id > 0 ? Games::get( $id ) : null;
if ( $game && ! $game['public'] && ! current_user_can( 'edit_post', $id ) && ! (int) ( $attributes['game'] ?? 0 ) ) {
	// A game with no page of its own is not described on one.
	$game = null;
}
if ( ! $game && $preview ) {
	$found = Games::search( '', 1 );
	$game  = $found ? $found[0] : array(
		'name'  => __( 'Sample game', 'clanbite' ),
		'modes' => array( __( '5v5', 'clanbite' ) ),
		'maps'  => array( __( 'Sample map', 'clanbite' ) ),
		'sport' => '',
	);
}
if ( ! $game ) {
	return;
}
$sports = function_exists( 'clanbite_get_sports' ) ? clanbite_get_sports() : array();
$rules  = ! empty( $game['sport'] ) && isset( $sports[ $game['sport'] ] ) ? (string) $sports[ $game['sport'] ]['rules'] : '';
if ( '' === $rules && array() === $game['modes'] && array() === $game['maps'] ) {
	return;
}
$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-game-details' ), $block );
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php if ( '' !== $rules ) : ?>
		<h2><?php esc_html_e( 'Rules', 'clanbite' ); ?></h2>
		<p class="clanbite-game-details__rules"><?php echo nl2br( esc_html( $rules ) ); ?></p>
	<?php endif; ?>
	<?php if ( ! empty( $game['modes'] ) ) : ?>
		<h2><?php esc_html_e( 'Game modes', 'clanbite' ); ?></h2>
		<ul class="clanbite-game-details__list">
			<?php foreach ( (array) $game['modes'] as $mode ) : ?>
				<li><?php echo esc_html( (string) $mode ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php if ( ! empty( $game['maps'] ) ) : ?>
		<h2><?php esc_html_e( 'Maps', 'clanbite' ); ?></h2>
		<ul class="clanbite-game-details__list">
			<?php foreach ( (array) $game['maps'] as $map ) : ?>
				<li><?php echo esc_html( (string) $map ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
