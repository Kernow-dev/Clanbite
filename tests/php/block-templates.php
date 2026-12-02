<?php
/**
 * Block templates: the single match template, the match card's post context and themes overriding header parts. Creates a
 * match, and briefly a template part file in the active theme; removes both. Run: `php tests/php/block-templates.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );

$team  = (int) ( get_posts( array( 'post_type' => 'clanbite_team', 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0 );
$match = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_status' => 'publish', 'post_title' => 'zz template match' ) );
update_post_meta( $match, 'clanbite_match_home_team_id', $team );
update_post_meta( $match, 'clanbite_match_away_external_name', 'zz Visitors' );
update_post_meta( $match, 'clanbite_match_venue', 'zz Arena' );
$made = array();
register_shutdown_function(
	static function () use ( $match, &$made ) {
		wp_delete_post( $match, true );
		foreach ( array_reverse( $made ) as $path ) {
			is_dir( $path ) ? rmdir( $path ) : unlink( $path );
		}
	}
);

$template = get_block_template( 'clanbite//single-clanbite_match' ) ?? get_block_file_template( 'clanbite//single-clanbite_match' );
$registry = WP_Block_Templates_Registry::get_instance()->get_registered( 'clanbite//single-clanbite_match' );
$t->ok( 'the single match template is registered', null !== $registry && str_contains( $registry->content, 'wp:clanbite/match-card' ) );

$card = static function ( int $post_id, array $attrs = array() ): string {
	$block = new WP_Block( array( 'blockName' => 'clanbite/match-card', 'attrs' => $attrs ), array( 'postId' => $post_id, 'postType' => get_post_type( $post_id ) ) );

	return $block->render();
};
$t->ok( 'with no match chosen, the card shows the post in context', str_contains( $card( $match ), 'zz Arena' ) );
$t->ok( 'away from a match page it keeps its title', str_contains( $card( $match ), 'clanbite-match-card__title' ) );
$page = (int) ( get_posts( array( 'post_type' => 'page', 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0 );
$t->ok( 'on other posts it shows nothing', '' === trim( $card( $page ) ) );
wp_update_post( array( 'ID' => $match, 'post_status' => 'draft' ) );
$t->ok( 'a draft match is not shown to visitors', ! str_contains( $card( $match ), 'zz Arena' ) );
wp_update_post( array( 'ID' => $match, 'post_status' => 'publish' ) );

// A theme's own template part replaces the plugin's.
foreach ( array( 'clanbite-player-profile-header', 'clanbite-team-profile-header', 'clanbite-group-profile-header' ) as $slug ) {
	if ( 'clanbite-group-profile-header' === $slug && ! post_type_exists( 'clanbite_group' ) ) {
		continue;
	}
	$id     = get_stylesheet() . '//' . $slug;
	$plugin = get_block_file_template( $id, 'wp_template_part' );
	$t->ok( "{$slug}: the plugin supplies it when the theme has none", null !== $plugin && 'plugin' === $plugin->source );
	$folder = get_stylesheet_directory() . '/parts';
	$file   = "{$folder}/{$slug}.html";
	if ( file_exists( $file ) ) {
		continue;
	}
	if ( ! is_dir( $folder ) ) {
		mkdir( $folder );
		$made[] = $folder;
	}
	file_put_contents( $file, "<!-- wp:paragraph --><p>zz from the theme</p><!-- /wp:paragraph -->" );
	$made[] = $file;
	$found  = get_block_file_template( $id, 'wp_template_part' );
	$t->ok( "{$slug}: the theme's file wins", null !== $found && str_contains( $found->content, 'zz from the theme' ), $found->source ?? '(none)' );
	unlink( $file );
	array_pop( $made );
}

exit( $t->finish() );
