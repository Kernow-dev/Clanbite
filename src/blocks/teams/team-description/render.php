<?php
/**
 * Render callback: team description (post content).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$team_id = clanbite_team_single_block_team_id( $block );
$post    = $team_id > 0 ? get_post( $team_id ) : null;
$content = $post && 'clanbite_team' === $post->post_type ? $post->post_content : '';

// Nothing to say means nothing is printed. Only the block editor's preview shows a stand-in, so the block can be seen and placed.
if ( '' === trim( $content ) ) {
	if ( function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview() ) {
		$wrapper = get_block_wrapper_attributes(
			array(
				'class' => 'clanbite-team-description clanbite-team-description--placeholder',
			),
			$block
		);
		echo wp_kses( '<div ' . $wrapper . '><span class="clanbite-team-description__content">' . esc_html__( 'Team description', 'clanbite' ) . '</span></div>', clanbite_block_fragment_allowed_html() );
	}
	return;
}

/** This filter is documented in wp-includes/post-template.php */
$html = apply_filters( 'the_content', $content );

$wrapper_attributes = get_block_wrapper_attributes(
	array(
		'class' => 'clanbite-team-description entry-content',
	),
	$block
);

echo wp_kses( '<div ' . $wrapper_attributes . '><div class="clanbite-team-description__content">' . $html . '</div></div>', clanbite_block_fragment_allowed_html() );
