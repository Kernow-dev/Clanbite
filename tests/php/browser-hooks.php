<?php
/**
 * Every browser script that writes to the server must fire a `wp.hooks` action, so third parties can build on it.
 *
 * Scans `src/` of this plugin and of every `clanbite-*` plugin next to it. No WordPress needed. Run: `php tests/php/browser-hooks.php`.
 * This plugin is always scanned, whatever its folder is called (a CI checkout is named after the repository, for example `Clanbite`);
 * the others are found beside it by name, ignoring case.
 *
 * @package clanbite
 */

$clanbite_plugins = dirname( __DIR__, 3 );
// A write: a fetch or apiFetch with a changing method (also one chosen by a condition, `x ? 'PUT' : 'POST'`), or a call through a
// plugin's own `api( 'POST', … )` helper.
$clanbite_write = '/\?\s*[\'"](POST|PUT|PATCH|DELETE)[\'"]\s*:\s*[\'"](GET|POST|PUT|PATCH|DELETE)[\'"]|method:\s*[\'"](POST|PUT|PATCH|DELETE)[\'"]|\bapi\(\s*[\'"](POST|PUT|PATCH|DELETE)[\'"]|^\s*[\'"](POST|PUT|PATCH|DELETE)[\'"],\s*$/';
// How many lines after the write the action must appear within, and never past the next write: an action cannot cover two.
const CLANBITE_HOOK_REACH = 70;
// Writes that are not something a person did, with the reason.
$clanbite_exempt = array(
	'clanbite-awards/src/assets/index.js' => 'collects queued celebrations; announces each with clanbite.awards.celebrated',
);

// Source folders to scan, by the plugin's slug: this plugin first, then any `clanbite*` folder beside it.
$clanbite_sources = array( 'clanbite' => dirname( __DIR__, 2 ) . '/src' );
foreach ( scandir( $clanbite_plugins ) ?: array() as $clanbite_folder ) {
	$clanbite_slug = strtolower( $clanbite_folder );
	if ( 0 === strpos( $clanbite_slug, 'clanbite' ) && ! isset( $clanbite_sources[ $clanbite_slug ] ) && is_dir( $clanbite_plugins . '/' . $clanbite_folder . '/src' ) ) {
		$clanbite_sources[ $clanbite_slug ] = $clanbite_plugins . '/' . $clanbite_folder . '/src';
	}
}

$clanbite_checked = 0;
$clanbite_missing = array();
foreach ( $clanbite_sources as $clanbite_slug => $clanbite_src ) {
	if ( ! is_dir( $clanbite_src ) ) {
		continue;
	}
	$clanbite_files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $clanbite_src, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $clanbite_files as $clanbite_file ) {
		if ( 'js' !== $clanbite_file->getExtension() ) {
			continue;
		}
		$clanbite_name = $clanbite_slug . '/src/' . ltrim( substr( $clanbite_file->getPathname(), strlen( $clanbite_src ) ), '/' );
		if ( isset( $clanbite_exempt[ $clanbite_name ] ) ) {
			continue;
		}
		$clanbite_lines = file( $clanbite_file->getPathname() );
		foreach ( $clanbite_lines as $clanbite_number => $clanbite_line ) {
			if ( ! preg_match( $clanbite_write, $clanbite_line ) ) {
				continue;
			}
			++$clanbite_checked;
			$clanbite_after = array_slice( $clanbite_lines, $clanbite_number, CLANBITE_HOOK_REACH );
			foreach ( array_slice( $clanbite_after, 1, null, true ) as $clanbite_offset => $clanbite_later ) {
				if ( preg_match( $clanbite_write, $clanbite_later ) ) {
					$clanbite_after = array_slice( $clanbite_after, 0, $clanbite_offset );
					break;
				}
			}
			if ( ! str_contains( implode( '', $clanbite_after ), 'doAction' ) ) {
				$clanbite_missing[] = $clanbite_name . ':' . ( $clanbite_number + 1 );
			}
		}
	}
}

foreach ( $clanbite_missing as $clanbite_item ) {
	echo "FAIL no wp.hooks action after the write at {$clanbite_item}\n";
}
echo "\n" . ( $clanbite_checked - count( $clanbite_missing ) ) . ' passed, ' . count( $clanbite_missing ) . " failed\n";
exit( $clanbite_missing || 0 === $clanbite_checked ? 1 : 0 );
