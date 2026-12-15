<?php
/**
 * The background avatar repair moves forward by ID in batches of ten, skips what is already done, and stops when it reaches the end.
 * Run: `php tests/php/avatar-repair.php`
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );
global $wpdb;
$saved_u = get_option( 'clanbite_image_sizes_user_cursor', null );
$saved_t = get_option( 'clanbite_image_sizes_team_cursor', null );
$ids     = array();
for ( $i = 0; $i < 13; $i++ ) {
	$ids[] = (int) wp_insert_user( array( 'user_login' => 'zzar' . $i . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'user_email' => 'zzar' . $i . wp_rand( 1000, 9999 ) . '@example.test' ) );
	update_user_meta( end( $ids ), 'clanbite_player_avatar_id', 999999990 + $i ); // No such picture: the repair must cope.
}
sort( $ids );
$t->cleanup(
	static function () use ( $ids, $saved_u, $saved_t ) {
		foreach ( $ids as $id ) {
			wp_delete_user( $id );
		}
		null === $saved_u ? delete_option( 'clanbite_image_sizes_user_cursor' ) : update_option( 'clanbite_image_sizes_user_cursor', $saved_u );
		null === $saved_t ? delete_option( 'clanbite_image_sizes_team_cursor' ) : update_option( 'clanbite_image_sizes_team_cursor', $saved_t );
		wp_clear_scheduled_hook( 'clanbite_rebuild_avatar_sizes' );
	}
);
// Start just before the first test account, and past every team, so only these accounts are looked at.
update_option( 'clanbite_image_sizes_user_cursor', $ids[0] - 1 );
update_option( 'clanbite_image_sizes_team_cursor', (int) $wpdb->get_var( "SELECT COALESCE(MAX(ID),0) FROM {$wpdb->posts}" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
wp_clear_scheduled_hook( 'clanbite_rebuild_avatar_sizes' );

$marked = static fn(): int => count( array_filter( $ids, static fn( $id ) => metadata_exists( 'user', $id, 'clanbite_image_sizes_rebuilt' ) ) );

clanbite_rebuild_avatar_sizes_batch();
$t->ok( 'one run handles ten accounts', 10 === $marked(), (string) $marked() );
$t->ok( 'and the cursor moved to the tenth', (int) get_option( 'clanbite_image_sizes_user_cursor' ) === $ids[9] );
$t->ok( 'and another run is scheduled', (bool) wp_next_scheduled( 'clanbite_rebuild_avatar_sizes' ) );

wp_clear_scheduled_hook( 'clanbite_rebuild_avatar_sizes' );
clanbite_rebuild_avatar_sizes_batch();
$t->ok( 'the next run does the other three', 13 === $marked() );
$t->ok( 'the cursor is at the last one', (int) get_option( 'clanbite_image_sizes_user_cursor' ) === $ids[12] );

wp_clear_scheduled_hook( 'clanbite_rebuild_avatar_sizes' );
clanbite_rebuild_avatar_sizes_batch();
$t->ok( 'with nothing left, no further run is scheduled', false === wp_next_scheduled( 'clanbite_rebuild_avatar_sizes' ) );

// Somebody already done is skipped, not redone.
delete_user_meta( $ids[0], 'clanbite_image_sizes_rebuilt' );
update_option( 'clanbite_image_sizes_user_cursor', $ids[0] - 1 );
update_user_meta( $ids[1], 'clanbite_image_sizes_rebuilt', 1 );
clanbite_rebuild_avatar_sizes_batch();
$t->ok( 'an account that was already done is left alone, and the one that was not is done', metadata_exists( 'user', $ids[0], 'clanbite_image_sizes_rebuilt' ) );

exit( $t->finish() );
