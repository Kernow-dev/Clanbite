<?php
/**
 * Front template: team players list (classic / hybrid themes).
 *
 * Block markup: `teams-players.html` (also registered for FSE as `clanbite//teams-players`).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( function_exists( 'clanbite_render_block_markup_file' ) ) {
	clanbite_render_block_markup_file( __DIR__ . '/teams-players.html' );
}

get_footer();
