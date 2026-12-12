<?php
/**
 * Server render for the Report button block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

$target = sanitize_key( (string) ( $attributes['target'] ?? 'auto' ) );
$type   = '';
$id     = 0;

$post_type = (string) ( $block->context['postType'] ?? '' );
$post_id   = (int) ( $block->context['postId'] ?? 0 );
if ( 'clanbite_team' === $post_type && $post_id > 0 && in_array( $target, array( 'auto', 'team' ), true ) ) {
	$type = 'team';
	$id   = $post_id;
} elseif ( in_array( $target, array( 'auto', 'player' ), true ) && function_exists( 'clanbite_player_blocks_resolve_subject_user_id' ) ) {
	$id = (int) clanbite_player_blocks_resolve_subject_user_id( $block );
	if ( $id > 0 ) {
		$type = 'player';
	}
}

/**
 * Filters what the Report button block reports on this page. Return the type and ID of any registered report target (see
 * `clanbite_register_report_target()`), for a page that is about something other than a team or a player.
 *
 * @param array{0: string, 1: int} $resolved Target type and ID (empty type and 0 when the page is about neither).
 * @param array                    $attributes Block attributes.
 * @param WP_Block                 $block      Block instance.
 */
$resolved = (array) apply_filters( 'clanbite_report_button_target', array( $type, $id ), $attributes, $block );
$type     = (string) ( $resolved[0] ?? '' );
$id       = (int) ( $resolved[1] ?? 0 );

$button = '' !== $type && $id > 0 ? clanbite_render_report_button(
	$type,
	$id,
	array(
		'label'   => (string) ( $attributes['label'] ?? '' ),
		'context' => 'page',
	)
) : '';

if ( '' === $button && function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview() ) {
	$button = '<button type="button" class="clanbite-report-button wp-element-button clanbite-button clanbite-button--ghost" disabled>'
		. esc_html( '' !== (string) ( $attributes['label'] ?? '' ) ? (string) $attributes['label'] : __( 'Report', 'clanbite' ) )
		. '</button>';
}
if ( '' === $button ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( array(), $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in clanbite_render_report_button(). ?>
</div>
