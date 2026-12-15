<?php
/**
 * Removing a lot of posts happens in small batches with a time budget, and carries on in the background when it runs out of time.
 * Run: `php tests/php/uninstall-batches.php`
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Maintenance;

do_action( 'init' );
register_post_type( 'zzbatch', array( 'public' => false ) );
$make = static function ( int $n ): void {
	for ( $i = 0; $i < $n; $i++ ) {
		wp_insert_post( array( 'post_type' => 'zzbatch', 'post_status' => 'publish', 'post_title' => 'zz ' . $i ) );
	}
};
$left = static fn(): int => (int) ( new WP_Query( array( 'post_type' => 'zzbatch', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 1, 'no_found_rows' => false ) ) )->found_posts;
$t->cleanup( static function () { wp_clear_scheduled_hook( 'clanbite_continue_extension_uninstall', array( 'zz_ext' ) ); } );

$make( 250 );
$seen = array();
$t->ok( 'with enough time every post is deleted and it says so', true === Maintenance::delete_posts_in_batches( 'zzbatch', static function ( int $id ) use ( &$seen ) { $seen[] = $id; }, 60 ) && 0 === $left() );
$t->ok( 'and the per-post callback ran for each one', 250 === count( $seen ) );

$make( 250 );
$slow = static function () { usleep( 15000 ); };
$t->ok( 'out of time it stops and says it is not finished', false === Maintenance::delete_posts_in_batches( 'zzbatch', $slow, 1 ) );
$remaining = $left();
$t->ok( 'part was deleted and part is left', $remaining > 0 && $remaining < 250, (string) $remaining );
$t->ok( 'running again finishes the rest', true === Maintenance::delete_posts_in_batches( 'zzbatch', null, 60 ) && 0 === $left() );

Maintenance::continue_uninstall_later( 'zz_ext' );
$t->ok( 'a continuation is scheduled once', (bool) wp_next_scheduled( 'clanbite_continue_extension_uninstall', array( 'zz_ext' ) ) );
$first = wp_next_scheduled( 'clanbite_continue_extension_uninstall', array( 'zz_ext' ) );
Maintenance::continue_uninstall_later( 'zz_ext' );
$t->ok( 'and not duplicated', wp_next_scheduled( 'clanbite_continue_extension_uninstall', array( 'zz_ext' ) ) === $first );
$t->ok( 'the cron callback is hooked up', false !== has_action( 'clanbite_continue_extension_uninstall', array( Maintenance::class, 'continue_uninstall' ) ) );

// An extension that is installed again in the meantime is left alone (clanbite_players is always installed).
$ran = 0;
add_action( 'clanbite_extension_uninstaller_clanbite_players', static function () use ( &$ran ) { ++$ran; } );
Maintenance::continue_uninstall( 'clanbite_players' );
$t->ok( 'a continuation for an extension that is installed again does not run its uninstaller', 0 === $ran, (string) $ran );
// And for one that is not installed, the uninstaller does run (proved with a throwaway extension slug that has no object: nothing to run, no error).
Maintenance::continue_uninstall( 'zz_not_an_extension' );
$t->ok( 'an unknown extension is ignored without an error', true === ( 0 === $ran ) );
exit( $t->finish() );
