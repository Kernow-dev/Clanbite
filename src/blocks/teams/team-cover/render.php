<?php
/**
 * Render callback: team cover image and inner blocks.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$team_id = clanbite_team_single_block_team_id( $block );

$position       = isset( $attributes['contentPosition'] ) ? (string) $attributes['contentPosition'] : 'bottom center';
$position_class = 'is-position-' . str_replace( ' ', '-', strtolower( $position ) );
$min_height_raw = isset( $attributes['minHeight'] ) ? trim( (string) $attributes['minHeight'] ) : '220px';
$min_height     = preg_match( '/^\d+(\.\d+)?(px|em|rem|vh|vw|%)$/', $min_height_raw ) ? $min_height_raw : '220px';

$wrapper_classes = 'clanbite-team-cover clanbite-team-cover-block clanbite-cover-block clanbite-cover clanbite-cover--team ' . $position_class;

$cover_placeholder = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

$cover_alt = sprintf(
	/* translators: %s: team name */
	__( 'Cover for %s', 'clanbite' ),
	$team_id >= 1 ? clanbite_get_team_name( $team_id, array( 'context' => 'cover' ) ) : ''
);

if ( $team_id < 1 ) {
	$wrapper = get_block_wrapper_attributes(
		array(
			'class' => $wrapper_classes . ' clanbite-cover--placeholder',
			'style' => sprintf( 'min-height:%s;', $min_height ),
		),
		$block
	);
	echo wp_kses(
		'<div ' . $wrapper . '>'
		. '<div class="clanbite-cover__media-clip"><div class="clanbite-cover__media clanbite-cover__media--placeholder" aria-hidden="true"></div></div>'
		. '<div class="clanbite-cover__content">'
		. wp_kses( $content, clanbite_block_fragment_allowed_html() )
		. '</div></div>',
		clanbite_block_fragment_allowed_html()
	);
	return;
}

$cover_id = (int) get_post_meta( $team_id, 'clanbite_team_cover_id', true );
$url      = $cover_id ? wp_get_attachment_image_url( $cover_id, 'full' ) : '';
if ( ! $url ) {
	$url = clanbite_teams_get_default_cover_url( $team_id );
}
$url = trim( (string) $url );

if ( ! $url ) {
	$wrapper = get_block_wrapper_attributes(
		array(
			'class' => $wrapper_classes . ' clanbite-cover--placeholder',
			'style' => sprintf( 'min-height:%s;', $min_height ),
		),
		$block
	);
	echo wp_kses(
		'<div ' . $wrapper . '>'
		. '<div class="clanbite-cover__media-clip">' . '<img class="clanbite-cover__media clanbite-cover__media--empty" src="' . esc_url( $cover_placeholder ) . '" alt="' . esc_attr( $cover_alt ) . '" loading="lazy" decoding="async" /></div>'
		. '<div class="clanbite-cover__content">'
		. wp_kses( $content, clanbite_block_fragment_allowed_html() )
		. '</div></div>',
		clanbite_block_fragment_allowed_html()
	);
	return;
}

clanbite_enqueue_live_media();

$wrapper_attributes = get_block_wrapper_attributes(
	array(
		'class'                    => $wrapper_classes,
		'style'                    => sprintf( 'min-height:%s;', $min_height ),
		'data-clanbite-cover-type' => 'team',
		'data-clanbite-cover-id'   => (string) $team_id,
	),
	$block
);

echo wp_kses(
	'<div ' . $wrapper_attributes . '>'
	. '<div class="clanbite-cover__media-clip"><img class="clanbite-cover__media" src="' . esc_url( $url ) . '"' . ( $cover_id ? ' style="' . esc_attr( \Kernowdev\Clanbite\Entity_Media::cover_style( 'team', $team_id ) ) . '"' : '' ) . ' alt="' . esc_attr( $cover_alt ) . '"' . ( function_exists( 'clanbite_cover_image_attributes' ) ? clanbite_cover_image_attributes( $cover_id, (string) $url ) : ' loading="lazy" decoding="async"' ) . ' /></div>'
	. '<div class="clanbite-cover__content">'
	. wp_kses( $content, clanbite_block_fragment_allowed_html() )
	. '</div></div>',
	clanbite_block_fragment_allowed_html()
);
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals
