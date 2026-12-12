<?php
/**
 * Front template: the list of teams (classic / hybrid themes).
 *
 * Block markup: `archive-clanbite_team.html` (also registered for FSE as `clanbite//archive-clanbite_team`).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( function_exists( 'clanbite_render_block_markup_file' ) ) {
	clanbite_render_block_markup_file( __DIR__ . '/archive-clanbite_team.html' );
}

get_footer();
