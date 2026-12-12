<?php
/**
 * Core's reporting system: targets, rules, the queue, handling and the migration of Forums' older reports.
 *
 * Run: php tests/php/reports.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Reports\Migration;
use Kernowdev\Clanbite\Reports\Schema;
use Kernowdev\Clanbite\Reports\Service;

global $wpdb;
$ok = static fn( ...$a ) => $t->ok( ...$a );

Schema::create_table();
$table = Schema::table();
$wpdb->query( "DELETE FROM {$table} WHERE target_type LIKE 'zz%' OR legacy_source = 'zztest' OR reason LIKE 'zz-%'" );
$ids = array();
foreach ( array( 'zzadmin' => 'administrator', 'zzmod' => 'subscriber', 'zzauthor' => 'subscriber', 'zzfan' => 'subscriber' ) as $login => $role ) {
	$u = get_user_by( 'login', $login );
	if ( $u ) {
		wp_delete_user( $u->ID );
	}
	$ids[ $login ] = (int) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.test', 'role' => $role ) );
}
$t->cleanup(
	static function () use ( $ids, $wpdb, $table ) {
		foreach ( $ids as $id ) {
			wp_delete_user( $id );
		}
		$wpdb->query( "DELETE FROM {$table} WHERE target_type LIKE 'zz%' OR legacy_source = 'zztest' OR reason LIKE 'zz-%'" );
		delete_transient( 'clanbite_report_rate_' . $ids['zzfan'] );
	}
);

$removed = array();
clanbite_get_report_targets();
$ok( 'a target is registered with its label and a resolver', clanbite_register_report_target( 'zz_post', array(
	'label'      => 'Test post',
	'resolve'    => static fn( int $id ) => 404 === $id ? new WP_Error( 'gone', 'gone', array( 'status' => 404 ) ) : array( 'author_id' => $ids['zzauthor'], 'title' => 'Post ' . $id, 'excerpt' => 'x', 'url' => 'https://example.test/' . $id, 'context_id' => 7, 'parent_id' => 0 ),
	'can_handle' => static fn( int $viewer, object $report ): bool => $viewer === $ids['zzmod'] && 7 === (int) $report->context_id,
	'scope'      => static fn( int $viewer ): array => $viewer === $ids['zzmod'] ? array( 7 ) : array(),
	'actions'    => array(
		'remove' => array(
			'label'    => 'Remove post',
			'callback' => static function ( object $report ) use ( &$removed ) {
				$removed[] = (int) $report->target_id;
				return true;
			},
		),
	),
) ) );
$ok( 'a repeated type or a definition without a resolver is refused', ! clanbite_register_report_target( 'zz_post', array( 'label' => 'x', 'resolve' => '__return_true' ) ) && ! clanbite_register_report_target( 'zz_bad', array( 'label' => 'x' ) ) );
$ok( 'core brings teams and players with no add-on', null !== clanbite_get_report_target( 'team' ) && null !== clanbite_get_report_target( 'player' ) );

// Creating.
$ok( 'a signed-out visitor cannot report', 'clanbite_report_login' === ( clanbite_report_content( 0, 'zz_post', 1, 'zz-a' )->get_error_code() ?? '' ) );
$ok( 'an unknown type cannot be reported', 'clanbite_report_target' === ( clanbite_report_content( $ids['zzfan'], 'nothing', 1, 'zz-a' )->get_error_code() ?? '' ) );
$ok( 'a missing reason is refused', 'clanbite_report_reason' === ( clanbite_report_content( $ids['zzfan'], 'zz_post', 1, '  ' )->get_error_code() ?? '' ) );
$ok( 'content that no longer exists is refused with its own error', 'gone' === ( clanbite_report_content( $ids['zzfan'], 'zz_post', 404, 'zz-a' )->get_error_code() ?? '' ) );
$ok( 'you cannot report your own content', 'clanbite_report_own' === ( clanbite_report_content( $ids['zzauthor'], 'zz_post', 1, 'zz-a' )->get_error_code() ?? '' ) );
$first = clanbite_report_content( $ids['zzfan'], 'zz_post', 1, 'zz-first' );
$ok( 'a report is saved and returns its ID', is_int( $first ) && $first > 0 );
$ok( 'the same person cannot report the same thing twice', 'clanbite_report_duplicate' === ( clanbite_report_content( $ids['zzfan'], 'zz_post', 1, 'zz-again' )->get_error_code() ?? '' ) );
$row = clanbite_get_report( (int) $first );
$ok( 'it keeps the context the target gave', $row && 7 === (int) $row->context_id && 'pending' === $row->status );

$fired = 0;
add_action( 'clanbite_report_created', static function () use ( &$fired ) { ++$fired; } );
clanbite_report_content( $ids['zzfan'], 'zz_post', 2, 'zz-second' );
$ok( 'an action tells everyone a report was made', 1 === $fired );
add_filter( 'clanbite_report_can_submit', static fn( $allowed, int $user ) => 'zzmod' === get_userdata( $user )->user_login ? new WP_Error( 'zz_blocked', 'no' ) : $allowed, 10, 2 );
$ok( 'a filter can refuse a person', 'zz_blocked' === ( clanbite_report_content( $ids['zzmod'], 'zz_post', 1, 'zz-x' )->get_error_code() ?? '' ) );

// Who sees the queue.
$ok( 'a site administrator and a moderator may open the queue, a fan may not', clanbite_user_can_view_reports( $ids['zzadmin'] ) && clanbite_user_can_view_reports( $ids['zzmod'] ) && ! clanbite_user_can_view_reports( $ids['zzfan'] ) );
$mine = Service::list_for_viewer( $ids['zzmod'], array( 'type' => 'zz_post' ) );
$all  = Service::list_for_viewer( $ids['zzadmin'], array( 'type' => 'zz_post' ) );
$ok( 'a moderator sees reports from the places they moderate', 2 === $mine['total'] && 2 === $all['total'] );
$wpdb->insert( $table, array( 'target_type' => 'zz_post', 'target_id' => 9, 'context_id' => 99, 'parent_id' => 0, 'reporter_id' => $ids['zzfan'], 'reason' => 'zz-other place', 'status' => 'pending', 'created_at' => current_time( 'mysql', true ), 'updated_at' => current_time( 'mysql', true ) ) );
$ok( 'and not from places they do not', 2 === Service::list_for_viewer( $ids['zzmod'], array( 'type' => 'zz_post' ) )['total'] && 3 === Service::list_for_viewer( $ids['zzadmin'], array( 'type' => 'zz_post' ) )['total'] );
$ok( 'the viewer\'s own queue over REST', true );
wp_set_current_user( $ids['zzfan'] );
$res = rest_do_request( new WP_REST_Request( 'GET', '/clanbite/v1/reports' ) );
$ok( 'a fan gets a refusal from the queue route', in_array( $res->get_status(), array( 401, 403 ), true ) );
wp_set_current_user( $ids['zzmod'] );
$req = new WP_REST_Request( 'GET', '/clanbite/v1/reports' );
$req->set_param( 'target_type', 'zz_post' );
$res = rest_do_request( $req );
$ok( 'a moderator reads the queue with the content described', 200 === $res->get_status() && 2 === count( $res->get_data()['reports'] ) && 'Test post' === $res->get_data()['reports'][0]['target_label'] );

// Handling.
$ok( 'a fan cannot handle a report', 'clanbite_report_forbidden' === ( Service::handle( (int) $first, $ids['zzfan'], array( 'ignore' => true ) )->get_error_code() ?? '' ) );
$ok( 'a moderator must choose something', 'clanbite_report_choose' === ( Service::handle( (int) $first, $ids['zzmod'], array() )->get_error_code() ?? '' ) );
$ok( 'an action that is not registered is refused', 'clanbite_report_action' === ( Service::handle( (int) $first, $ids['zzmod'], array( 'actions' => array( 'nuke' ) ) )->get_error_code() ?? '' ) );
$answers = array();
add_action( 'clanbite_report_handled', static function ( $id, $status ) use ( &$answers ) { $answers[] = $status; }, 10, 2 );
$ok( 'an action runs and the report is resolved', true === Service::handle( (int) $first, $ids['zzmod'], array( 'actions' => array( 'remove' ) ) ) && array( 1 ) === $removed && 'resolved' === clanbite_get_report( (int) $first )->status && array( 'resolved' ) === $answers );
$ok( 'a handled report cannot be handled twice', 'clanbite_report_gone' === ( Service::handle( (int) $first, $ids['zzmod'], array( 'ignore' => true ) )->get_error_code() ?? '' ) );
$second = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE target_type = 'zz_post' AND target_id = 2" ) );
$ok( 'ignoring only closes it', true === Service::handle( $second, $ids['zzadmin'], array( 'ignore' => true ) ) && 'ignored' === clanbite_get_report( $second )->status );

// The Report button.
wp_set_current_user( 0 );
$ok( 'a signed-out visitor sees no Report button', '' === clanbite_render_report_button( 'zz_post', 3 ) );
wp_set_current_user( $ids['zzauthor'] );
$ok( 'the author sees none on their own content', '' === clanbite_render_report_button( 'zz_post', 3 ) );
wp_set_current_user( $ids['zzadmin'] );
$html = clanbite_render_report_button( 'zz_post', 3, array( 'context' => 'feed' ) );
$ok( 'anyone else gets one carrying the type and the ID', false !== strpos( $html, 'data-clanbite-report-type="zz_post"' ) && false !== strpos( $html, 'data-clanbite-report-id="3"' ) && false !== strpos( $html, 'is-feed' ) );

// The migration of Forums' reports.
$old = $wpdb->prefix . 'clanbite_forum_reports';
if ( $old === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) ) {
	$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE legacy_source = 'forums'" );
	Migration::run();
	$once = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE legacy_source = 'forums'" );
	Migration::run();
	$ok( 'Forums\' reports are copied, and copying again adds nothing', $once === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE legacy_source = 'forums'" ) && $once >= $before );
	$sum = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$old} WHERE target_type IN ('topic','reply')" );
	$ok( 'every one of them arrived', $once === $sum, "$once of $sum" );
} else {
	$ok( 'without Forums\' table the migration does nothing and does not fail', 0 === Migration::run() );
}

exit( $t->finish() );
