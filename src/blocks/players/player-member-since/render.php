<?php
/**
 * Renders when the player joined the community.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$user_id = (int) clanbite_player_blocks_resolve_subject_user_id( $block );
$user    = $user_id > 0 ? get_userdata( $user_id ) : false;
$joined  = $user ? (int) strtotime( $user->user_registered . ' UTC' ) : 0;
$value   = '';

if ( $joined > 0 ) {
	$format = clanbite_block_date_format( $attributes );
	$format = '' !== $format ? $format : (string) get_option( 'date_format', 'F j, Y' );
	$value  = '<time class="clanbite-player-member-since__date" datetime="' . esc_attr( gmdate( 'Y-m-d', $joined ) ) . '">' . esc_html( (string) wp_date( $format, $joined ) ) . '</time>';
}

$inner = clanbite_block_affix_html( $attributes, $value, 'clanbite-player-member-since' );
if ( '' === $inner ) {
	return;
}

$align = sanitize_key( (string) ( $attributes['textAlign'] ?? '' ) );
$class = array( 'clanbite-player-member-since__text' );
if ( in_array( $align, array( 'left', 'center', 'right', 'justify' ), true ) ) {
	$class[] = 'has-text-align-' . $align;
}

$allowed         = clanbite_block_fragment_allowed_html();
$allowed['time'] = array(
	'class'    => true,
	'datetime' => true,
);

echo wp_kses(
	sprintf( '<div %1$s><p class="%2$s">%3$s</p></div>', get_block_wrapper_attributes( array(), $block ), esc_attr( implode( ' ', $class ) ), $inner ),
	$allowed
);
