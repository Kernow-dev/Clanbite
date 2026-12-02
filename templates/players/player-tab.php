<?php
/**
 * Front template for a profile tab that brings its own blocks (classic and hybrid themes). Block themes use the tab's block
 * template, `clanbite//player-{tab}`.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

get_header();

$clanbite_tab = function_exists( 'clanbite_get_player_subpage' ) ? clanbite_get_player_subpage( sanitize_key( (string) get_query_var( 'clanbite_player_subpage' ) ) ) : null;
if ( is_array( $clanbite_tab ) && ! empty( $clanbite_tab['default_blocks'] ) ) {
	clanbite_echo_block_fragment_html( do_shortcode( do_blocks( clanbite_profile_tab_markup( (string) $clanbite_tab['default_blocks'], false ) ) ) );
}

get_footer();
