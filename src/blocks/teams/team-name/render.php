<?php
/**
 * Render callback: team name (title).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$team_id = clanbite_team_single_block_team_id( $block );
if ( $team_id < 1 ) {
	$wrapper = get_block_wrapper_attributes(
		array(
			'class' => 'clanbite-team-name clanbite-team-name--placeholder',
		),
		$block
	);
	echo wp_kses( '<div ' . $wrapper . '><span>' . esc_html__( 'Team name', 'clanbite' ) . '</span></div>', clanbite_block_fragment_allowed_html() );
	return;
}

$title = clanbite_get_team_name( $team_id, array( 'context' => 'profile' ) );
if ( '' === $title ) {
	$title = __( 'Untitled team', 'clanbite' );
}

$level = isset( $attributes['level'] ) ? (int) $attributes['level'] : 1;
$level = min( 6, max( 1, $level ) );
$tag   = 'h' . $level;

$align = isset( $attributes['textAlign'] ) ? sanitize_key( (string) $attributes['textAlign'] ) : '';
$class = array( 'clanbite-team-name__heading' );
if ( $align && in_array( $align, array( 'left', 'center', 'right', 'justify' ), true ) ) {
	$class[] = 'has-text-align-' . $align;
}

$inner = esc_html( $title );

if ( ! empty( $attributes['isLink'] ) && function_exists( 'clanbite_block_entity_link_url' ) ) {
	$href = clanbite_block_entity_link_url(
		clanbite_get_team_url( $team_id, array( 'context' => 'profile' ) ),
		'clanbite/team-name',
		$team_id,
		$block
	);
	if ( '' !== $href ) {
		$target = ( isset( $attributes['linkTarget'] ) && '_blank' === $attributes['linkTarget'] ) ? ' target="_blank"' : '';
		$rel    = function_exists( 'clanbite_block_entity_link_rel' ) ? clanbite_block_entity_link_rel( $attributes ) : '';
		$rel_at = '' !== $rel ? ' rel="' . esc_attr( $rel ) . '"' : '';
		$inner  = '<a class="clanbite-team-name__link" href="' . esc_url( $href ) . '"' . $target . $rel_at . '>' . $inner . '</a>';
	}
}

$wrapper_attributes = get_block_wrapper_attributes( array(), $block );

echo wp_kses(
	sprintf(
		'<div %1$s><%2$s class="%3$s">%4$s</%2$s></div>',
		$wrapper_attributes,
		esc_attr( $tag ),
		esc_attr( implode( ' ', $class ) ),
		$inner
	),
	clanbite_block_fragment_allowed_html()
);
