<?php
/**
 * The shared allowed-HTML, number and empty-state components.
 *
 * Run: php tests/php/shared-components.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

$ok = static fn( ...$a ) => $t->ok( ...$a );

// ---------------------------------------------------------------------------------------------------------------------------------
// Allowed HTML: one entry point and one filter.
// ---------------------------------------------------------------------------------------------------------------------------------
$ok( 'every context gives a tag list, and the default is the block fragment list', is_array( clanbite_allowed_html() ) && clanbite_allowed_html() === clanbite_block_fragment_allowed_html() && isset( clanbite_allowed_html( 'list' )['div'] ) && isset( clanbite_allowed_html( 'notification' )['button'] ) && isset( clanbite_allowed_html( 'affix' )['strong'] ) );
$seen = array();
$add  = static function ( array $allowed, string $context ) use ( &$seen ): array {
	$seen[]                          = $context;
	$allowed['span']['data-zz-test'] = true;
	return $allowed;
};
add_filter( 'clanbite_allowed_html', $add, 10, 2 );
$ok( 'one filter widens any of them, and tells you which', isset( clanbite_allowed_html( 'list' )['span']['data-zz-test'] ) && isset( clanbite_allowed_html( 'notification' )['span']['data-zz-test'] ) && isset( clanbite_allowed_html( 'affix' )['span']['data-zz-test'] ) && isset( clanbite_allowed_html()['span']['data-zz-test'] ) && in_array( 'list', $seen, true ) && in_array( 'notification', $seen, true ) && in_array( 'affix', $seen, true ) && in_array( 'fragment', $seen, true ) );
$ok( 'and what it adds survives wp_kses', false !== strpos( wp_kses( '<span data-zz-test="1" onclick="x()">a</span>', clanbite_allowed_html( 'list' ) ), 'data-zz-test="1"' ) && false === strpos( wp_kses( '<span data-zz-test="1" onclick="x()">a</span>', clanbite_allowed_html( 'list' ) ), 'onclick' ) );
remove_filter( 'clanbite_allowed_html', $add, 10 );
$ok( 'without it the extra attribute is gone again', ! isset( clanbite_allowed_html( 'list' )['span']['data-zz-test'] ) );

// ---------------------------------------------------------------------------------------------------------------------------------
// Numbers.
// ---------------------------------------------------------------------------------------------------------------------------------
$ok( 'a number is grouped the way the site writes numbers', number_format_i18n( 1234567 ) === clanbite_format_number( 1234567 ) && number_format_i18n( 12.5, 1 ) === clanbite_format_number( 12.5, array( 'decimals' => 1 ) ) && '0' === clanbite_format_number( 0 ) && '3' === clanbite_format_number( '3' ) );
$compact = static fn( string $text, float $number ): string => $number >= 1000 ? round( $number / 1000, 1 ) . 'k' : $text;
add_filter( 'clanbite_number_text', $compact, 10, 2 );
$ok( 'one filter changes every number', '1.2k' === clanbite_format_number( 1234 ) && '12' === clanbite_format_number( 12 ) );
remove_filter( 'clanbite_number_text', $compact, 10 );
$pts = static fn( string $text ): string => $text . ' pts';
add_filter( 'clanbite_number_text_points', $pts );
$ok( 'or the numbers of one place', '12 pts' === clanbite_format_number( 12, array( 'context' => 'points' ) ) && '12' === clanbite_format_number( 12, array( 'context' => 'members' ) ) );
remove_filter( 'clanbite_number_text_points', $pts );

// ---------------------------------------------------------------------------------------------------------------------------------
// Empty states.
// ---------------------------------------------------------------------------------------------------------------------------------
$html = clanbite_render_empty_state( 'Nothing <b>here</b> & now', array( 'context' => 'matches', 'class' => 'my-own__empty' ) );
$ok( 'a message is escaped, carries the shared class, its place and the block’s own class', 0 === strpos( $html, '<p class="clanbite-empty is-matches my-own__empty">' ) && false !== strpos( $html, 'Nothing &lt;b&gt;here&lt;/b&gt; &amp; now' ) );
$ok( 'a list item or a span can be asked for, and anything else becomes a paragraph', 0 === strpos( clanbite_render_empty_state( 'x', array( 'tag' => 'li' ) ), '<li' ) && 0 === strpos( clanbite_render_empty_state( 'x', array( 'tag' => 'span' ) ), '<span' ) && 0 === strpos( clanbite_render_empty_state( 'x', array( 'tag' => 'script' ) ), '<p' ) );
$ok( 'an empty message prints nothing', '' === clanbite_render_empty_state( '' ) && '' === clanbite_render_empty_state( "  \n" ) );
$attr = clanbite_render_empty_state( 'x', array( 'attrs' => array( 'hidden' => true, 'data-wp-bind--hidden' => '!context.isEmpty', 'onclick' => 'evil()', 'data-x' => '"><script>' ) ) );
$ok( 'extra attributes are allowed (an Interactivity directive, hidden), escaped, and event handlers are refused', false !== strpos( $attr, ' hidden' ) && false !== strpos( $attr, 'data-wp-bind--hidden="!context.isEmpty"' ) && false === strpos( $attr, 'onclick' ) && false === strpos( $attr, '<script' ) );
$act = clanbite_render_empty_state( 'No teams yet.', array( 'action' => array( 'label' => 'Create a team', 'url' => 'https://example.test/teams/create/' ) ) );
$ok( 'a call to action can follow the message', false !== strpos( $act, '<a class="clanbite-empty__action" href="https://example.test/teams/create/">Create a team</a>' ) );
$reword = static fn( string $m ): string => 'Quiet in here.';
add_filter( 'clanbite_empty_state_text', $reword );
$ok( 'one filter rewords every empty message', false !== strpos( clanbite_render_empty_state( 'No players found.' ), 'Quiet in here.' ) );
remove_filter( 'clanbite_empty_state_text', $reword );
$ctx = static fn( string $m ): string => 'No groups, sorry.';
add_filter( 'clanbite_empty_state_text_groups', $ctx );
$ok( 'or those of one place', false !== strpos( clanbite_render_empty_state( 'x', array( 'context' => 'groups' ) ), 'No groups, sorry.' ) && false !== strpos( clanbite_render_empty_state( 'x', array( 'context' => 'matches' ) ), '>x<' ) );
remove_filter( 'clanbite_empty_state_text_groups', $ctx );

// ---------------------------------------------------------------------------------------------------------------------------------
// Nobody formats these themselves any more.
// ---------------------------------------------------------------------------------------------------------------------------------
$plugins = dirname( __DIR__, 3 );
$raw     = array();
foreach ( array( 'clanbite', 'clanbite-social-kit', 'clanbite-forums', 'clanbite-points', 'clanbite-ranks', 'clanbite-shop', 'clanbite-support-desk', 'clanbite-awards' ) as $plugin ) {
	foreach ( array( 'inc', 'src', 'templates' ) as $dir ) {
		// This plugin is found from this file, not by its folder name (a CI checkout is named after the repository, and case matters on Linux).
		$base = ( 'clanbite' === $plugin ? dirname( __DIR__, 2 ) : $plugins . '/' . $plugin ) . '/' . $dir;
		if ( ! is_dir( $base ) ) {
			continue;
		}
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$path = (string) $file;
			if ( 'php' !== $file->getExtension() || false !== strpos( $path, '/node_modules/' ) || false !== strpos( $path, '/vendor/' ) ) {
				continue;
			}
			$rel  = $plugin . '/' . $dir . substr( $path, strlen( $base ) );
			$code = (string) file_get_contents( $path );
			// The shared function and each add-on's fallback wrapper are the only places that may call it.
			if ( preg_match( '/number_format_i18n\(/', $code ) && ! preg_match( '#(functions-number|functions-global|inc/messages)\.php$#', $path ) ) {
				$raw[] = $rel;
			}
		}
	}
}
$ok( 'no file calls number_format_i18n() itself any more', array() === $raw, implode( ', ', $raw ) );

// ---------------------------------------------------------------------------------------------------------------------------------
// One look for the same control, whichever plugin draws it.
// ---------------------------------------------------------------------------------------------------------------------------------
$glyphs = array();
foreach ( array( 'clanbite', 'clanbite-social-kit', 'clanbite-forums', 'clanbite-points', 'clanbite-ranks', 'clanbite-shop', 'clanbite-support-desk', 'clanbite-awards' ) as $plugin ) {
	foreach ( array( 'inc', 'src', 'templates' ) as $dir ) {
		$base = ( 'clanbite' === $plugin ? dirname( __DIR__, 2 ) : $plugins . '/' . $plugin ) . '/' . $dir;
		if ( ! is_dir( $base ) ) {
			continue;
		}
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$path = (string) $file;
			if ( ! in_array( $file->getExtension(), array( 'php', 'js', 'html' ), true ) || false !== strpos( $path, '/node_modules/' ) || false !== strpos( $path, '/vendor/' ) ) {
				continue;
			}
			// The shared "more actions" trigger is the vertical three dots everywhere; a horizontal one (U+22EF) next to it looks like another product.
			if ( preg_match( '/data-clanbite-menu-trigger(?:\?>|[^>])*>\s*(?:⋯|&#8943;|&hellip;|\x{2026})\s*</u', (string) file_get_contents( $path ) ) ) {
				$glyphs[] = $plugin . '/' . $dir . substr( $path, strlen( $base ) );
			}
		}
	}
}
$ok( 'every "more actions" trigger uses the shared vertical dots', array() === $glyphs, implode( ', ', $glyphs ) );

exit( $t->finish() );
