<?php
/**
 * Fails when `vendor/` does not load every file composer.json lists under `autoload.files`.
 *
 * Those files define the plugin's global helper functions. A `vendor/` generated before a file was added silently lacks it, and the
 * site then breaks with "call to undefined function". The release build runs `composer install`, which is always current; run this
 * (`composer check:autoload`) in a development checkout after pulling, or let CI run it.
 *
 * @package clanbite
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$root     = dirname( __DIR__ );
$manifest = json_decode( (string) file_get_contents( $root . '/composer.json' ), true );
$wanted   = (array) ( $manifest['autoload']['files'] ?? array() );
$loaded   = is_readable( $root . '/vendor/composer/autoload_files.php' ) ? array_values( (array) require $root . '/vendor/composer/autoload_files.php' ) : array();
$loaded   = array_map( static fn( string $path ): string => str_replace( '\\', '/', (string) realpath( $path ) ), $loaded );

$missing = array();
foreach ( $wanted as $file ) {
	if ( ! is_readable( $root . '/' . $file ) ) {
		$missing[] = $file . ' (the file does not exist)';
	} elseif ( ! in_array( str_replace( '\\', '/', (string) realpath( $root . '/' . $file ) ), $loaded, true ) ) {
		$missing[] = $file . ' (vendor/ does not load it: run composer dump-autoload)';
	}
}

if ( array() !== $missing ) {
	fwrite( STDERR, "vendor/ is out of date:\n  - " . implode( "\n  - ", $missing ) . "\n" );
	exit( 1 );
}
echo 'vendor/ loads all ' . count( $wanted ) . " helper files.\n";
