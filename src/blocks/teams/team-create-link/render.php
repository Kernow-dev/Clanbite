<?php
/**
 * Render callback: “Create team” button (only when this person may create a team).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$preview = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
if ( ! $preview && ( ! function_exists( 'clanbite_teams_user_can_create_team' ) || ! clanbite_teams_user_can_create_team() ) ) {
	return;
}

$url = function_exists( 'clanbite_teams_get_team_create_url' ) ? clanbite_teams_get_team_create_url() : '';
if ( '' === $url ) {
	return;
}

$label = isset( $attributes['label'] ) ? trim( (string) $attributes['label'] ) : '';
if ( '' === $label ) {
	$label = __( 'Create team', 'clanbite' );
}

$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => 'clanbite-team-create-link' ), $block );

echo wp_kses( '<div ' . $wrapper_attributes . '><div class="wp-block-button clanbite-button clanbite-button--primary"><a class="wp-block-button__link wp-element-button clanbite-button__element" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></div></div>', clanbite_block_fragment_allowed_html() );
