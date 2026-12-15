<?php
/**
 * The example add-on in docs/example-addon/ keeps working: the extension registers, and each extension point it shows (a report
 * target, a reward event, customisable wording) accepts it. Run: php tests/php/example-addon.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

global $wpdb;
$ok = static fn( ...$a ) => $t->ok( ...$a );

require_once dirname( __DIR__, 2 ) . '/docs/example-addon/clanbite-example-addon.php';

$extensions = (array) apply_filters( 'clanbite_registered_extensions', array() );
$ok( 'the extension registers under its slug', isset( $extensions['example_addon'] ) && $extensions['example_addon'] instanceof \Kernowdev\Clanbite\Extensions\Skeleton );

example_addon_register_report_targets();
$target = clanbite_get_report_target( 'example_note' );
$ok( 'the report target is registered with its action', null !== $target && isset( $target['actions']['delete_note'] ) );
$ok( 'a missing note is refused', is_wp_error( call_user_func( $target['resolve'], 999999 ) ) );

$author = (int) wp_insert_user( array( 'user_login' => 'zzex' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'user_email' => 'zzex' . wp_rand( 1000, 9999 ) . '@example.test' ) );
$fan    = (int) wp_insert_user( array( 'user_login' => 'zzexf' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'user_email' => 'zzexf' . wp_rand( 1000, 9999 ) . '@example.test' ) );
$note   = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'zz example note', 'post_author' => $author ) );
$t->cleanup(
	static function () use ( $author, $fan, $note, $wpdb ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}clanbite_reports WHERE target_type = 'example_note' AND target_id = %d", $note ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		wp_delete_post( $note, true );
		wp_delete_user( $author );
		wp_delete_user( $fan );
	}
);
$described = call_user_func( $target['resolve'], $note );
$ok( 'a note is described for the queue', is_array( $described ) && 'zz example note' === $described['title'] && $author === $described['author_id'] );
$ok( 'a member can report it', is_int( clanbite_report_content( $fan, 'example_note', $note, 'zz-example' ) ) );
$ok( 'its author cannot', is_wp_error( clanbite_report_content( $author, 'example_note', $note, 'zz-own' ) ) );

example_addon_register_reward_events();
$event = clanbite_get_reward_event( 'example_note_written' );
$ok( 'the reward event is registered with its hook', is_array( $event ) && 'example_addon_note_written' === $event['hook'] );

example_addon_register_messages();
$ok( 'the wording comes from the message registry', false !== strpos( clanbite_get_message( 'example_addon.note_published', array( 'title' => 'Hello' ) ), 'Hello' ) );

exit( $t->finish() );
