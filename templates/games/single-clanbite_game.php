<?php
/**
 * Front template: single game (classic / hybrid themes).
 *
 * Block markup: `single-clanbite_game.html` (also registered for FSE as `clanbite//single-clanbite_game`).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( function_exists( 'clanbite_render_block_markup_file' ) ) {
	clanbite_render_block_markup_file( __DIR__ . '/single-clanbite_game.html' );
}

get_footer();
