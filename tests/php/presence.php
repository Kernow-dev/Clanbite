<?php
/**
 * "Who is online" is read from an indexed table, stays exact, and falls back to the meta query when the table cannot answer.
 * Run: `php tests/php/presence.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Presence;

do_action( 'init' );
$had_ready = get_option( 'clanbite_presence_ready_since', null );
Presence::create_table();
// Pretend the table has been collecting for two hours, so the windows below are covered by it.
update_option( 'clanbite_presence_ready_since', time() - 2 * HOUR_IN_SECONDS );
global $wpdb;
$table = Presence::table();
$ids   = array();
foreach ( array( 'a', 'b', 'c' ) as $n ) {
	$ids[ $n ] = wp_insert_user( array( 'user_login' => 'zzpres_' . $n . wp_generate_password( 4, false ), 'user_pass' => wp_generate_password(), 'user_email' => 'zzpres_' . $n . '@example.test' ) );
}
$t->cleanup(
	static function () use ( $ids, $wpdb, $table, $had_ready ) {
		null === $had_ready ? delete_option( 'clanbite_presence_ready_since' ) : update_option( 'clanbite_presence_ready_since', $had_ready );
		foreach ( $ids as $id ) {
			$wpdb->delete( $table, array( 'user_id' => $id ) );
			wp_delete_user( $id );
		}
	}
);
$viewer = $ids['c'];
$now    = time();

update_user_meta( $ids['a'], CLANBITE_LAST_ACTIVE_META, $now - 60 );
update_user_meta( $ids['b'], CLANBITE_LAST_ACTIVE_META, $now - 600 );
$t->ok( 'writing the meta also writes the table', (int) $wpdb->get_var( $wpdb->prepare( "SELECT seen FROM {$table} WHERE user_id = %d", $ids['a'] ) ) === $now - 60 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$t->ok( 'a later write moves it (one row per player)', 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $ids['a'] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

$from = Presence::recent_ids( $now - 900, 100, array( $ids['a'], $ids['b'], $ids['c'] ) );
$t->ok( 'the table lists those seen in the window, most recent first', array( $ids['a'], $ids['b'] ) === $from, wp_json_encode( $from ) );
$from = Presence::recent_ids( $now - 300, 100, array( $ids['a'], $ids['b'], $ids['c'] ) );
$t->ok( 'a shorter window leaves out the older one', array( $ids['a'] ) === $from, wp_json_encode( $from ) );
$t->ok( 'an empty list of players is an empty answer', array() === Presence::recent_ids( $now - 900, 100, array() ) );

$ready = (int) get_option( 'clanbite_presence_ready_since' );
$t->ok( 'a window that starts before the table existed is not answered by it (the meta query answers)', null === Presence::recent_ids( $ready - 10, 100 ) );

// The public function gives the same people either way.
add_filter( 'clanbite_players_online_default_visibility', static fn() => 'members' );
$online = clanbite_players_get_online_ids( $viewer, 15, array( $ids['a'], $ids['b'] ) );
$t->ok( 'clanbite_players_get_online_ids() returns the people from the table', array( $ids['a'], $ids['b'] ) === $online, wp_json_encode( $online ) );
update_option( 'clanbite_presence_ready_since', $ready + DAY_IN_SECONDS * 400 );
$fallback = clanbite_players_get_online_ids( $viewer, 15, array( $ids['a'], $ids['b'] ) );
update_option( 'clanbite_presence_ready_since', $ready );
$t->ok( 'and the meta fallback gives the same answer', $fallback === $online, wp_json_encode( $fallback ) );

delete_user_meta( $ids['a'], CLANBITE_LAST_ACTIVE_META );
$t->ok( 'signing out (deleting the meta) removes the row', null === $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$table} WHERE user_id = %d", $ids['a'] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

// Old rows are removed in a bounded batch.
$wpdb->insert( $table, array( 'user_id' => 99999991, 'seen' => $now - 3 * DAY_IN_SECONDS ) );
delete_transient( 'clanbite_presence_purged' );
update_user_meta( $ids['b'], CLANBITE_LAST_ACTIVE_META, $now - 30 );
$t->ok( 'rows older than two days are purged', null === $wpdb->get_var( "SELECT user_id FROM {$table} WHERE user_id = 99999991" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
delete_transient( 'clanbite_presence_purged' );

exit( $t->finish() );
