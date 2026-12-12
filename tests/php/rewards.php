<?php
/**
 * Reward events: registering, who earns, once-only protection, scopes, conditions, several subjects and manual events.
 *
 * Run: php tests/php/rewards.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Rewards;

global $wpdb;
$ok = static fn( ...$a ) => $t->ok( ...$a );
Rewards::create_table();
$table = Rewards::table();
$wpdb->query( "DELETE FROM {$table} WHERE reward_key LIKE 'zz\\_%'" );
$t->cleanup( static function () use ( $wpdb, $table ) {
	$wpdb->query( "DELETE FROM {$table} WHERE reward_key LIKE 'zz\\_%'" );
} );

$heard = array();
add_action( 'clanbite_reward_event', static function ( $key, $subject, $scope, $context ) use ( &$heard ) {
	if ( 0 === strpos( $key, 'zz_' ) ) {
		$heard[] = array( $key, $subject, $scope, $context );
	}
}, 10, 4 );

$ok( 'a key and a label are required', ! clanbite_register_reward_event( '', array( 'label' => 'x' ) ) && ! clanbite_register_reward_event( 'zz_nolabel', array() ) );
$ok( 'a required function that does not exist hides the event', ! clanbite_register_reward_event( 'zz_needs', array( 'label' => 'x', 'requires' => array( 'zz_no_such_function' ) ) ) );
$ok( 'a callable can hide an event', ! clanbite_register_reward_event( 'zz_hidden', array( 'label' => 'x', 'available' => '__return_false' ) ) );
$ok( 'a key longer than 64 characters is refused', ! clanbite_register_reward_event( str_repeat( 'a', 65 ), array( 'label' => 'x' ) ) );

$ok( 'an event is registered', clanbite_register_reward_event( 'zz_boss', array(
	'label'   => 'Defeat a boss',
	'group'   => 'ZZ',
	'hook'    => 'zz_boss_killed',
	'args'    => 3,
	'subject' => 1,
	'ref'     => static fn( $user, array $args ): string => 'boss:' . $args[1],
) ) );
$event = clanbite_get_reward_event( 'zz_boss' );
$ok( 'it is stored with defaults (scope player, once off)', $event && 'player' === $event['scope'] && false === $event['once'] && 'ZZ' === $event['group'] );
Rewards::boot();
do_action( 'zz_boss_killed', 7, 'dragon', 'x' );
$ok( 'the hook rewards the user it names, in the player scope', 1 === count( $heard ) && 7 === $heard[0][1] && 'player' === $heard[0][2] );
do_action( 'zz_boss_killed', 7, 'dragon', 'x' );
$ok( 'the same boss for the same person is not rewarded twice', 1 === count( $heard ) );
do_action( 'zz_boss_killed', 7, 'troll', 'x' );
do_action( 'zz_boss_killed', 8, 'dragon', 'x' );
$ok( 'another boss, or another person, is', 3 === count( $heard ) );

// Once only, with a late registration (after boot).
clanbite_register_reward_event( 'zz_linked', array( 'label' => 'Linked', 'hook' => 'zz_linked_account', 'once' => true ) );
$heard = array();
do_action( 'zz_linked_account', 11 );
do_action( 'zz_linked_account', 11 );
$ok( 'an event registered after the hooks were attached still works, and "once" pays once', 1 === count( $heard ) );

// Scope, amount, condition, several subjects.
clanbite_register_reward_event( 'zz_team', array( 'label' => 'Team thing', 'hook' => 'zz_team_thing', 'scope' => 'team', 'amount' => static fn( $team, $n ) => (int) $n, 'args' => 2 ) );
$heard = array();
do_action( 'zz_team_thing', 5, 3 );
$ok( 'a team-scoped event carries its scope and a computed amount', 1 === count( $heard ) && 'team' === $heard[0][2] && 5 === $heard[0][1] && 3 === $heard[0][3]['amount'] );
clanbite_register_reward_event( 'zz_cond', array( 'label' => 'C', 'hook' => 'zz_cond_hook', 'args' => 2, 'condition' => static fn( $u, $ok ) => (bool) $ok ) );
$heard = array();
do_action( 'zz_cond_hook', 3, false );
do_action( 'zz_cond_hook', 3, true );
$ok( 'a condition ignores the firings it rejects', 1 === count( $heard ) );
clanbite_register_reward_event( 'zz_many', array( 'label' => 'M', 'hook' => 'zz_many_hook', 'resolve' => static fn( $match ) => array(
	array( 'subject_id' => 21, 'ref' => 'm:' . $match ),
	array( 'subject_id' => 22, 'ref' => 'm:' . $match ),
	array( 'subject_id' => 0 ),
) ) );
$heard = array();
do_action( 'zz_many_hook', 99 );
do_action( 'zz_many_hook', 99 );
$ok( 'resolve rewards several subjects, skips empty ones, and still protects repeats', 2 === count( $heard ) );

// Manual events and refusals.
clanbite_register_reward_event( 'zz_manual', array( 'label' => 'Manual' ) );
$heard = array();
$ok( 'a manual event is announced', clanbite_reward_event( 'zz_manual', 31, array( 'ref' => 'a' ) ) && 1 === count( $heard ) );
$ok( 'and its repeat is refused', ! clanbite_reward_event( 'zz_manual', 31, array( 'ref' => 'a' ) ) );
$ok( 'an event with no reference counts every time', clanbite_reward_event( 'zz_manual', 31 ) && clanbite_reward_event( 'zz_manual', 31 ) );
$ok( 'an unknown key, or no subject, announces nothing', ! clanbite_reward_event( 'zz_nope', 31 ) && ! clanbite_reward_event( 'zz_manual', 0 ) );
$ok( 'a scope longer than ten characters falls back to player', 'player' === clanbite_get_reward_event( 'zz_manual' )['scope'] && ( clanbite_register_reward_event( 'zz_longscope', array( 'label' => 'L', 'scope' => 'waytoolongscope' ) ) && 'player' === clanbite_get_reward_event( 'zz_longscope' )['scope'] ) );

// Key-specific action.
$specific = 0;
add_action( 'clanbite_reward_event_zz_specific', static function () use ( &$specific ) { ++$specific; } );
clanbite_register_reward_event( 'zz_specific', array( 'label' => 'S' ) );
clanbite_reward_event( 'zz_specific', 41 );
$ok( 'a per-event action fires too', 1 === $specific );

// Privacy: claims go with a deleted user.
$uid = (int) wp_insert_user( array( 'user_login' => 'zzrw' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'user_email' => 'zzrw' . wp_rand( 1000, 9999 ) . '@example.test' ) );
clanbite_reward_event( 'zz_manual', $uid, array( 'ref' => 'x' ) );
$before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE scope = 'player' AND subject_id = %d", $uid ) );
wp_delete_user( $uid );
$after = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE scope = 'player' AND subject_id = %d", $uid ) );
$ok( 'deleting a user forgets what they were rewarded for', 1 === $before && 0 === $after );

// Built-in events.
$ok( 'core registers its own events (teams, matches, events)', null !== clanbite_get_reward_event( 'team_created' ) && null !== clanbite_get_reward_event( 'player_match_won' ) && null !== clanbite_get_reward_event( 'event_rsvp_accepted' ) );
$ok( 'and the new ones: result confirmed and challenges sent', null !== clanbite_get_reward_event( 'match_result_confirmed' ) && null !== clanbite_get_reward_event( 'team_challenge_created' ) );

exit( $t->finish() );
