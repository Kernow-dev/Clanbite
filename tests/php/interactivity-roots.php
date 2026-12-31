<?php
/**
 * Every PHP file that prints Interactivity directives (`data-wp-on--…`, `data-wp-bind--…`, `data-wp-text`, …) must also set up the
 * root they run in: `data-wp-interactive`, `wp_interactivity_data_wp_context()` or a block wrapper (`get_block_wrapper_attributes()`
 * on a block with `supports.interactivity`).
 *
 * A directive with no root does nothing, silently: the team invite search printed its handlers in the manage form but never had a root,
 * so typing in it did nothing, and every test that called the REST route passed. Scans this plugin (the add-ons print partials inside a parent's root and are reviewed separately).
 *
 * Files whose directives belong to a root printed by another file are listed below with the reason. Add to the list only with one.
 *
 * Run: `php tests/php/interactivity-roots.php`
 *
 * @package clanbite
 */

$allowed = array(
	// Markup returned to a feed or forum whose own block holds the root.
	'/inc/avatar-helpers.php'                       => 'avatar markup for Interactivity contexts: the caller\'s block is the root',
	// Printed inside the player settings block, which is the root (it uses the block wrapper).
	'/inc/extensions/players/class-extension-players.php' => 'player settings screen: the player-settings block is the root',
);

$root     = dirname( __DIR__, 3 );
$failures = array();
$checked  = 0;
// Core only: the add-ons print many partials inside a parent's root and need a review of their own before they can join.
foreach ( array( dirname( __DIR__, 2 ) ) as $plugin ) {
	foreach ( array( 'inc', 'src', 'templates' ) as $part ) {
		$target = "$plugin/$part";
		if ( ! is_dir( $target ) ) {
			continue;
		}
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$path = $file->getPathname();
			if ( 'php' !== $file->getExtension() || false !== strpos( $path, '/node_modules/' ) || false !== strpos( $path, '/vendor/' ) ) {
				continue;
			}
			$code = (string) file_get_contents( $path );
			if ( ! preg_match( '/data-wp-(on|bind|text|class|each|style|watch|init|key)\b/', $code ) ) {
				continue;
			}
			++$checked;
			$has_root = (bool) preg_match( '/data-wp-interactive|wp_interactivity_data_wp_context|data_wp_interactive|get_block_wrapper_attributes/', $code );
			$short    = substr( $path, strlen( $plugin ) );
			if ( ! $has_root && ! isset( $allowed[ $short ] ) ) {
				$failures[] = basename( $plugin ) . $short;
			}
		}
	}
}

foreach ( $failures as $f ) {
	echo "FAIL {$f} prints Interactivity directives and no data-wp-interactive root\n";
}
echo ( array() === $failures ? 'PASS' : 'FAIL' ) . " every file with directives has a root ({$checked} files checked)\n";
exit( array() === $failures ? 0 : 1 );
