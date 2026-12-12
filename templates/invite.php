<?php
/**
 * Front template: an invitation (classic / hybrid themes).
 *
 * Block markup: `invite.html` (also registered for FSE as `clanbite//invite`).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( function_exists( 'clanbite_render_block_markup_file' ) ) {
	clanbite_render_block_markup_file( __DIR__ . '/invite.html' );
}

get_footer();
