<?php
/**
 * Runs the WordPress.org Plugin Check STATIC checks against a folder, without WP-CLI.
 *
 *   WP_LOAD_PATH=/path/to/wp-load.php php tests/plugin-check/run.php /path/to/extracted-plugin-folder [results.json]
 *
 * Needs the Plugin Check plugin installed in the same WordPress (wp-content/plugins/plugin-check). Check the **extracted release zip**,
 * not the working tree: the zip is what ships. Prints the number of errors and warnings and writes every finding to the JSON file.
 * The runtime checks need WP-CLI's separate environment and are not run here.
 *
 * @package clanbite
 */

if ( empty( $argv[1] ) || ! is_dir( $argv[1] ) ) {
	fwrite( STDERR, "usage: WP_LOAD_PATH=/path/to/wp-load.php php tests/plugin-check/run.php <plugin-folder> [results.json]\n" );
	exit( 2 );
}
$dir  = rtrim( realpath( $argv[1] ), '/' );
$load = getenv( 'WP_LOAD_PATH' ) ? (string) getenv( 'WP_LOAD_PATH' ) : dirname( __DIR__, 5 ) . '/wp-load.php';
if ( ! is_readable( $load ) ) {
	fwrite( STDERR, "wp-load.php not found; set WP_LOAD_PATH.\n" );
	exit( 2 );
}
define( 'WP_USE_THEMES', false );
require $load;
$autoload = WP_PLUGIN_DIR . '/plugin-check/vendor/autoload.php';
if ( ! is_readable( $autoload ) ) {
	fwrite( STDERR, "Plugin Check is not installed in this WordPress.\n" );
	exit( 2 );
}
require_once $autoload;

use WordPress\Plugin_Check\Checker\Abstract_Check_Runner;
use WordPress\Plugin_Check\Checker\Check_Repository;
use WordPress\Plugin_Check\Checker\Default_Check_Repository;

/**
 * A runner whose parameters are set from this script instead of from WP-CLI arguments.
 */
final class Clanbite_Static_Check_Runner extends Abstract_Check_Runner {
	/** @var string */
	public string $folder = '';
	/** @var string[] */
	public array $slugs = array();

	protected function get_plugin_param() {
		return $this->folder;
	}
	protected function get_check_slugs_param() {
		return $this->slugs;
	}
	protected function get_check_exclude_slugs_param() {
		return array();
	}
	protected function get_include_experimental_param() {
		return false;
	}
	protected function get_categories_param() {
		return array();
	}
	protected function get_slug_param() {
		return basename( $this->folder );
	}
	protected function get_mode_param() {
		return 'new';
	}
	public static function is_plugin_check() {
		return false;
	}
}

$repository = new Default_Check_Repository();
$slugs      = array_keys( $repository->get_checks( Check_Repository::TYPE_STATIC )->to_map() );
$runner     = new Clanbite_Static_Check_Runner();
$runner->folder = $dir;
$runner->slugs  = $slugs;
$runner->set_plugin( $dir );
$runner->set_check_slugs( $slugs );
$runner->set_slug( basename( $dir ) );
$runner->set_mode( 'new' );
try {
	$result = $runner->run();
} catch ( Throwable $e ) {
	fwrite( STDERR, 'Plugin Check failed: ' . $e->getMessage() . "\n" );
	exit( 2 );
}

$flatten = static function ( array $by_file, string $level ): array {
	$out = array();
	foreach ( $by_file as $file => $lines ) {
		foreach ( $lines as $line => $columns ) {
			foreach ( $columns as $items ) {
				foreach ( $items as $item ) {
					$out[] = array(
						'level'   => $level,
						'file'    => $file,
						'line'    => $line,
						'code'    => $item['code'] ?? '',
						'message' => $item['message'] ?? '',
					);
				}
			}
		}
	}
	return $out;
};
$errors   = $flatten( $result->get_errors(), 'error' );
$warnings = $flatten( $result->get_warnings(), 'warning' );
if ( ! empty( $argv[2] ) ) {
	file_put_contents( $argv[2], wp_json_encode( array( 'plugin' => basename( $dir ), 'checks' => count( $slugs ), 'errors' => $errors, 'warnings' => $warnings ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
}
printf( "%s: %d static checks, %d errors, %d warnings\n", basename( $dir ), count( $slugs ), count( $errors ), count( $warnings ) );
foreach ( array_slice( array_merge( $errors, $warnings ), 0, 15 ) as $item ) {
	printf( "  %s %s %s:%s\n", $item['level'], $item['code'], $item['file'], $item['line'] );
}
exit( array() === $errors && array() === $warnings ? 0 : 1 );
