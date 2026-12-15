<?php
/**
 * `%i` stands for one complete identifier and is quoted as such, so it must never sit next to other identifier text.
 *
 * `"DROP TABLE IF EXISTS %i{$suffix}"` or `FROM %i_posts` produce broken SQL (the identifier is closed before the rest), and no suite
 * notices when the statement is only run on uninstall. Pass the whole name as the argument instead: `prepare( '… %i', $prefix . $suffix )`.
 * Scans every `clanbite*` plugin next to this one.
 *
 * Run: `php tests/php/identifier-placeholders.php`
 *
 * @package clanbite
 */

$root     = dirname( __DIR__, 3 );
$failures = array();
$checked  = 0;
foreach ( glob( $root . '/clanbite*', GLOB_ONLYDIR ) ?: array() as $plugin ) {
	foreach ( array( 'inc', 'src', 'templates', 'uninstall.php' ) as $part ) {
		$target = "$plugin/$part";
		if ( is_file( $target ) ) {
			$paths = array( $target );
		} elseif ( is_dir( $target ) ) {
			$paths = array();
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				if ( 'php' === $file->getExtension() && false === strpos( $file->getPathname(), '/node_modules/' ) && false === strpos( $file->getPathname(), '/vendor/' ) ) {
					$paths[] = $file->getPathname();
				}
			}
		} else {
			continue;
		}
		foreach ( $paths as $path ) {
			foreach ( file( $path ) as $i => $line ) {
				if ( false === strpos( $line, '%i' ) ) {
					continue;
				}
				++$checked;
				if ( preg_match( '/%i[A-Za-z0-9_{$`]|[A-Za-z0-9_`.]%i/', $line ) ) {
					$failures[] = substr( $path, strlen( $root ) + 1 ) . ':' . ( $i + 1 ) . '  ' . trim( substr( $line, 0, 110 ) );
				}
			}
		}
	}
}
if ( array() !== $failures ) {
	echo "FAIL a %i placeholder is next to other identifier text:\n  " . implode( "\n  ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS every %i stands alone ({$checked} lines with one checked)\n";
exit( 0 );
