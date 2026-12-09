<?php
/**
 * Front template: archive game (classic / hybrid themes).
 *
 * Block markup: `archive-clanbite_game.html` (also registered for FSE as `clanbite//archive-clanbite_game`).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( function_exists( 'clanbite_render_block_markup_file' ) ) {
	clanbite_render_block_markup_file( __DIR__ . '/archive-clanbite_game.html' );
}

get_footer();
