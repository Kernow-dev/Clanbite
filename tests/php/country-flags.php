<?php
/**
 * Country flags: every code a site might store (alpha-2, alpha-3, numeric, the regional extras) resolves to a real file, and the alpha-3
 * and numeric forms are not shipped as copies. Reads files only. Run: `php tests/php/country-flags.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

$dir     = dirname( __DIR__, 2 ) . '/assets/flags/';
$aliases = clanbite_country_flag_file_aliases();
$resolve = static fn( string $code ): string => clanbite_country_flag_file_path( clanbite_normalize_country_code( $code ) );

$t->ok( 'the alias table is not empty', count( $aliases ) > 400, count( $aliases ) );
$t->ok( 'the United States and its minor outlying islands (one drawing, two countries) keep their own files', is_readable( $dir . 'us.svg' ) && is_readable( $dir . 'um.svg' ) && is_readable( $dir . 'usa.svg' ) && ! isset( $aliases['usa'] ) );
$broken = array();
foreach ( $aliases as $code => $target ) {
	if ( ! is_readable( $dir . $target . '.svg' ) || is_readable( $dir . $code . '.svg' ) ) {
		$broken[] = $code;
	}
}
$t->ok( 'every alias points at a file that exists, and no copy is shipped under the alias', array() === $broken, array_slice( $broken, 0, 5 ) );

foreach ( array(
	'DE' => array( 'DEU', '276' ),
	'SA' => array( 'SAU', '682' ),
	'JP' => array( 'JPN', '392' ),
) as $alpha2 => $others ) {
	$main = $resolve( $alpha2 );
	$t->ok( "$alpha2 resolves to a flag file", '' !== $main && is_readable( $main ) );
	foreach ( $others as $code ) {
		$t->ok( "$code gives the same flag as $alpha2", $resolve( $code ) === $main, $resolve( $code ) );
	}
}
foreach ( array( 'US', 'USA', '840' ) as $code ) {
	$t->ok( "$code still resolves to a flag file", is_readable( $resolve( $code ) ) );
}
$t->ok( 'GB (UK) still uses its own flag file', str_ends_with( $resolve( 'GB' ), 'gb-ukm.svg' ) || str_ends_with( $resolve( 'GB' ), 'gb.svg' ) );
$t->ok( 'regional flags keep their files', is_readable( $dir . 'gb-sct.svg' ) && is_readable( $dir . 'gb-wls.svg' ) );
$t->ok( 'an unknown code gives no file (and no error)', '' === $resolve( 'ZZZ' ) || ! is_readable( $resolve( 'ZZZ' ) ) );

// Every alpha-2 code the Players country list can store has a flag, except obsolete or reserved codes the bundled flag set never
// had a drawing for (this list was the same before the duplicate copies were folded away).
$never_had = array( 'BQ', 'CT', 'NQ', 'DD', 'FQ', 'JT', 'FX', 'MI', 'AN', 'NT', 'VD', 'PC', 'PZ', 'YD', 'CS', 'PU', 'SU', 'ZZ', 'WK' );
$missing   = array();
foreach ( array_keys( (array) clanbite_players_get_countries() ) as $code ) {
	$path = $resolve( (string) $code );
	if ( ( '' === $path || ! is_readable( $path ) ) && ! in_array( $code, $never_had, true ) ) {
		$missing[] = $code;
	}
}
$t->ok( 'every other country in the Players list still has a flag', array() === $missing, $missing );

exit( $t->finish() );
