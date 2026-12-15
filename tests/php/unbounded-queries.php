<?php
/**
 * No query may fetch every row of something that grows with the site unless it says what bounds it.
 *
 * `'posts_per_page' => -1`, `'numberposts' => -1` and `'nopaging' => true` load every matching post. That is fine only when the set can
 * not grow with the site (the variations of one product, the steps of one quest): say so in a comment containing `Bounded by:` within
 * the six lines above. Everything else must page. Scans every `clanbite*` plugin next to this one.
 *
 * Run: `php tests/php/unbounded-queries.php`
 *
 * @package clanbite
 */

$root     = dirname( __DIR__, 3 );
$failures = array();
$checked  = 0;
foreach ( glob( $root . '/clanbite*', GLOB_ONLYDIR ) ?: array() as $plugin ) {
	foreach ( array( 'inc', 'src', 'templates' ) as $dir ) {
		if ( ! is_dir( "$plugin/$dir" ) ) {
			continue;
		}
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$plugin/$dir", FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			$path = $file->getPathname();
			if ( 'php' !== $file->getExtension() || false !== strpos( $path, '/node_modules/' ) || false !== strpos( $path, '/vendor/' ) ) {
				continue;
			}
			$lines = file( $path );
			foreach ( $lines as $i => $line ) {
				if ( ! preg_match( "/'(?:posts_per_page|numberposts)'\s*=>\s*-1|'nopaging'\s*=>\s*true/", $line ) ) {
					continue;
				}
				++$checked;
				$context = implode( '', array_slice( $lines, max( 0, $i - 6 ), 7 ) );
				if ( false === strpos( $context, 'Bounded by:' ) ) {
					$failures[] = substr( $path, strlen( $root ) + 1 ) . ':' . ( $i + 1 );
				}
			}
		}
	}
}
if ( array() !== $failures ) {
	echo "FAIL unbounded queries without a 'Bounded by:' comment:\n  " . implode( "\n  ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS every unbounded query says what bounds it ({$checked} found)\n";
exit( 0 );
