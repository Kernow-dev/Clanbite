<?php
/**
 * Page structure: every full-page template of Clanbite and its add-ons has exactly one `main` landmark, a profile header sits
 * inside it (not above it, where a screen reader would find it outside any landmark), and the profile tab markup built in PHP follows
 * the same shape. Reads template files only. Run: `php tests/php/page-structure.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

$plugins = dirname( __DIR__, 3 );
$files   = array();
foreach ( array( 'clanbite', 'clanbite-forums', 'clanbite-social-kit', 'clanbite-shop', 'clanbite-support-desk', 'clanbite-awards', 'clanbite-points', 'clanbite-ranks' ) as $plugin ) {
	// This plugin is found from this file, not by its folder name (a CI checkout is named after the repository, and on Linux case matters).
	$dir = ( 'clanbite' === $plugin ? dirname( __DIR__, 2 ) : $plugins . '/' . $plugin ) . '/templates';
	if ( ! is_dir( $dir ) ) {
		continue;
	}
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( 'html' === $file->getExtension() && ! str_contains( $file->getPath(), '/parts' ) ) {
			$files[ $plugin . '/' . ltrim( str_replace( $dir, '', $file->getPathname() ), '/' ) ] = (string) file_get_contents( $file->getPathname() );
		}
	}
}

$pages      = 0;
$core_pages = 0;
foreach ( $files as $name => $markup ) {
	// A full page starts with the site header part; fragments (a block pattern, a part) are not pages.
	if ( ! str_contains( $markup, '"slug":"header"' ) ) {
		continue;
	}
	++$pages;
	if ( 0 === strpos( $name, 'clanbite/' ) ) {
		++$core_pages;
	}
	$mains = substr_count( $markup, '<main' );
	$t->ok( "$name has exactly one main landmark", 1 === $mains, $mains );
	$t->ok( "$name builds it with the group block's tagName", 1 === substr_count( $markup, '"tagName":"main"' ) );
	if ( preg_match( '/"slug":"clanbite-(?:player|team|group)-profile-header"/', $markup, $header, PREG_OFFSET_CAPTURE ) ) {
		$t->ok( "$name keeps its profile header inside main", strpos( $markup, '<main' ) < $header[0][1] && $header[0][1] < strpos( $markup, '</main>' ) );
	}
}
// Core's own pages are always there; the add-ons' are only checked when they sit beside this plugin (as on a development site).
$t->ok( 'there are page templates to check', $core_pages >= 5, array( $core_pages, $pages ) );

// One h1: the team header has it on team pages; the create-team page has no header, so its own heading is it.
$core = dirname( __DIR__, 2 ) . '/templates/teams/';
foreach ( glob( $core . '*.html' ) as $file ) {
	$markup = (string) file_get_contents( $file );
	if ( str_contains( $markup, 'clanbite-team-profile-header' ) ) {
		$t->ok( basename( $file ) . ' leaves the h1 to the team header', ! str_contains( $markup, '<h1' ) );
	}
}
$t->ok( 'the create-team page has one h1 of its own', 1 === substr_count( (string) file_get_contents( $core . 'teams-create.html' ), '<h1' ) );

// Classic themes open their own main around ours.
$page = '<main id="theme"><div><main class="wp-block-group" data-x="1"><p>a</p></main></div></main>';
$t->ok( 'a main inside the theme’s becomes a div', '<main id="theme"><div><div class="wp-block-group" data-x="1"><p>a</p></div></div></main>' === clanbite_flatten_nested_main( $page ), clanbite_flatten_nested_main( $page ) );
$t->ok( 'a page with one main is untouched', '<body><main><p>a</p></main></body>' === clanbite_flatten_nested_main( '<body><main><p>a</p></main></body>' ) );
$code = '<main><script>var s = "<main></main>";</script><!-- <main> --><textarea><main></textarea><mainly></mainly></main>';
$t->ok( 'scripts, comments, text areas and other names are left alone', $code === clanbite_flatten_nested_main( $code ), clanbite_flatten_nested_main( $code ) );

// The profile tab pages are assembled in PHP.
$tab = clanbite_profile_tab_markup( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->', true );
$t->ok( 'a profile tab page has one main landmark', 1 === substr_count( $tab, '<main' ) );
$t->ok( 'and its profile header is inside it', strpos( $tab, '<main' ) < strpos( $tab, 'clanbite-player-profile-header' ) && strpos( $tab, 'clanbite-player-profile-header' ) < strpos( $tab, '</main>' ) );

// The player name can be a heading, a paragraph or another element, and refuses anything else.
do_action( 'init' );
$uid  = (int) ( get_users(
	array(
		'number' => 1,
		'fields' => 'ID',
	)
)[0] ?? 0 );
$name = static function ( array $attrs ) use ( $uid ): string {
	$block = new WP_Block(
		array(
			'blockName' => 'clanbite/player-display-name',
			'attrs'     => $attrs,
		),
		array( 'clanbite/playerId' => $uid )
	);

	return $block->render();
};
$t->ok( 'the player name is a paragraph by default (nothing changes on existing pages)', (bool) preg_match( '/<p class="clanbite-player-display-name__text"/', $name( array() ) ) );
$t->ok( 'it can be the page heading', (bool) preg_match( '/<h1 class="clanbite-player-display-name__text"/', $name( array( 'tagName' => 'h1' ) ) ) );
$t->ok( 'or a span', (bool) preg_match( '/<span class="clanbite-player-display-name__text"/', $name( array( 'tagName' => 'span' ) ) ) );
$t->ok( 'and an unknown element falls back to a paragraph', (bool) preg_match( '/<p class="clanbite-player-display-name__text"/', $name( array( 'tagName' => 'script' ) ) ) );
$header = (string) file_get_contents( dirname( __DIR__, 2 ) . '/templates/players/parts/player-profile-header.html' );
$t->ok( 'the profile header makes the name the page heading', str_contains( $header, '"tagName":"h1"' ) );

exit( $t->finish() );
