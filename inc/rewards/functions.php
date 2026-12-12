<?php
/**
 * Reward events: the functions an extension calls to opt in to Points and Awards.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Rewards;

/**
 * Register something people can be rewarded for.
 *
 * One call makes the event available to **Clanbite Points** (as an earning action the site owner can price) and to **Clanbite Awards**
 * (as a quest trigger), with once-only protection, without your plugin depending on either. Call it on the
 * `clanbite_register_reward_events` action:
 *
 *     add_action( 'clanbite_register_reward_events', function () {
 *         clanbite_register_reward_event( 'my_plugin_boss_killed', array(
 *             'label'   => __( 'Defeat a boss', 'my-plugin' ),
 *             'group'   => __( 'My plugin', 'my-plugin' ),
 *             'hook'    => 'my_plugin_boss_killed', // An action your plugin already fires…
 *             'args'    => 2,                       // …with this many arguments…
 *             'subject' => 1,                       // …the first of which is the user ID.
 *             'ref'     => static fn( $user_id, $args ) => 'boss:' . $args[1], // Rewarded once per boss and person.
 *         ) );
 *     } );
 *
 * Arguments:
 * - `label` (string, required): shown to the site owner in Points and Awards.
 * - `group` (string): heading in the pickers, usually your plugin's name.
 * - `description` (string): help text.
 * - `hook` (string) and `args` (int): the action to listen to and how many arguments it passes. Leave `hook` out and call
 *   {@see clanbite_reward_event()} yourself when it happens.
 * - `subject` (int|callable): 1-based position of the argument holding the ID of whoever earned it, or a callable that receives
 *   the hook arguments and returns the ID. Default 1.
 * - `scope` (string): who earns it. `player` (default, a user ID), `team`, `group`, or any scope registered with Awards.
 *   Points pays players only.
 * - `resolve` (callable): for an event that rewards several subjects or computes the amount, receives the hook arguments and returns a
 *   list of `array( 'subject_id' => int, 'scope' => string, 'amount' => int, 'ref' => string )`; it replaces `subject`.
 * - `condition` (callable): receives the hook arguments; return false to ignore this firing.
 * - `amount` (int|callable): how much one event counts for in Awards quests. Default 1.
 * - `once` (bool): reward it once per subject ever (for example "linked an account").
 * - `ref` (string|callable): what makes one real-world event different from another. A callable receives `( $subject_id, $hook_args )`.
 *   The same `ref` is rewarded only once per subject, so a repeat of the hook never pays twice.
 * - `requires` (string[]) and `available` (callable): hide the event unless the functions exist or the callable returns true.
 *
 * @since 1.15.0
 *
 * @param string               $key  Unique key, lowercase letters, numbers and `_` (prefix it with your plugin's slug).
 * @param array<string, mixed> $args Event definition.
 * @return bool Whether the event was registered.
 */
function clanbite_register_reward_event( string $key, array $args ): bool {
	return Rewards::register( $key, $args );
}

/**
 * Every registered reward event.
 *
 * @since 1.15.0
 *
 * @return array<string, array<string, mixed>> Events by key.
 */
function clanbite_get_reward_events(): array {
	return Rewards::all();
}

/**
 * One registered reward event.
 *
 * @since 1.15.0
 *
 * @param string $key Event key.
 * @return array<string, mixed>|null
 */
function clanbite_get_reward_event( string $key ): ?array {
	return Rewards::get( $key );
}

/**
 * Reward an event by hand, for events that have no `hook`.
 *
 * @since 1.15.0
 *
 * @param string               $key        Registered event key.
 * @param int                  $subject_id User, team, group or other ID, matching the event's scope.
 * @param array<string, mixed> $context    `scope`, `amount` and `ref` (the same `ref` is rewarded only once per subject).
 * @return bool True when it was announced, false when the event is unknown or was already rewarded for this `ref`.
 */
function clanbite_reward_event( string $key, int $subject_id, array $context = array() ): bool {
	return Rewards::fire( $key, $subject_id, $context );
}
