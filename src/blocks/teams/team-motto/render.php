<?php
/**
 * Render callback: team motto.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$team_id = clanbite_team_single_block_team_id( $block );
$motto   = $team_id > 0 ? trim( (string) get_post_meta( $team_id, 'clanbite_team_motto', true ) ) : '';

// No motto means nothing is printed. Only the block editor's preview shows a stand-in, so the block can be seen and placed.
if ( '' === $motto ) {
	if ( function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview() ) {
		$wrapper = get_block_wrapper_attributes(
			array(
				'class' => 'clanbite-team-motto clanbite-team-motto--placeholder',
			),
			$block
		);
		echo wp_kses( '<div ' . $wrapper . '><span>' . esc_html__( 'Team motto', 'clanbite' ) . '</span></div>', clanbite_block_fragment_allowed_html() );
	}
	return;
}

$wrapper_attributes = get_block_wrapper_attributes(
	array(
		'class' => 'clanbite-team-motto',
	),
	$block
);

echo wp_kses( '<div ' . $wrapper_attributes . '><p class="clanbite-team-motto__text">' . esc_html( $motto ) . '</p></div>', clanbite_block_fragment_allowed_html() );
