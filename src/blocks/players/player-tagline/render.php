<?php
/**
 * Renders the player tagline when set.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$user_id = function_exists( 'clanbite_player_blocks_resolve_subject_user_id' )
	? (int) clanbite_player_blocks_resolve_subject_user_id( $block )
	: 0;

if ( $user_id < 1 ) {
	$wrapper = get_block_wrapper_attributes(
		array(
			'class' => 'clanbite-player-tagline clanbite-player-tagline--placeholder',
		),
		$block
	);
	echo wp_kses( '<div ' . $wrapper . '><p class="clanbite-player-tagline__text">' . esc_html__( 'Player tagline', 'clanbite' ) . '</p></div>', clanbite_block_fragment_allowed_html() );
	return;
}

$tagline = function_exists( 'clanbite_players_get_display_tagline' )
	? trim( (string) clanbite_players_get_display_tagline( $user_id ) )
	: '';

if ( '' === $tagline && '' === clanbite_block_affix_html( $attributes, '', 'clanbite-player-tagline' ) ) {
	return '';
}

$align = isset( $attributes['textAlign'] ) ? sanitize_key( (string) $attributes['textAlign'] ) : '';
$class = array( 'clanbite-player-tagline__text' );
if ( $align && in_array( $align, array( 'left', 'center', 'right', 'justify' ), true ) ) {
	$class[] = 'has-text-align-' . $align;
}

$wrapper_attributes = get_block_wrapper_attributes( array(), $block );

echo wp_kses(
	sprintf(
		'<div %1$s><p class="%2$s">%3$s</p></div>',
		$wrapper_attributes,
		esc_attr( implode( ' ', $class ) ),
		clanbite_block_affix_html( $attributes, esc_html( $tagline ), 'clanbite-player-tagline' )
	),
	clanbite_block_fragment_allowed_html()
);
