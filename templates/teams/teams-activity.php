<?php
/**
 * Front template: team feed (classic / hybrid themes).
 *
 * Block markup: `teams-activity.html` (also registered for FSE as `clanbite//teams-activity`).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( function_exists( 'clanbite_render_block_markup_file' ) ) {
	clanbite_render_block_markup_file( __DIR__ . '/teams-activity.html' );
}

get_footer();
