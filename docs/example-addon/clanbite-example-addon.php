<?php
/**
 * Plugin Name:       Clanbite Example Add-on
 * Description:       A small, working add-on that shows how to plug into Clanbite: an extension, something members can report, an event that earns Points and Awards, and customisable wording.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      8.2
 * Requires Plugins:  clanbite
 * Requires Clanbite: ^1.15.1
 * Text Domain:       clanbite-example-addon
 * License:           GPL-2.0-or-later
 *
 * Copy this folder, rename the prefix (`example_addon` / `Example_Addon`) and delete what you do not need. Each numbered block below
 * is one extension point; the matching test is `tests/php/example-addon.php` in Clanbite core.
 *
 * @package clanbite-example-addon
 */

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Skeleton;

/**
 * 1. The extension. A site owner switches it on under Clanbite → Extensions. Use `requires` for extensions that must be on first and
 *    leave `parent_slug` empty (it is only for a true sub-extension that is listed under its parent). The last argument is the lowest
 *    Clanbite version that can run it.
 */
final class Example_Addon_Extension extends Skeleton {

	/**
	 * Describe the extension.
	 */
	public function __construct() {
		parent::__construct(
			__( 'Example add-on', 'clanbite-example-addon' ),
			'example_addon',
			__( 'Shows how an add-on plugs into Clanbite.', 'clanbite-example-addon' ),
			'',
			'1.0.0',
			array( 'clanbite_players' ),
			'1.15.1'
		);
	}
}

// Third-party extensions register here. (First-party add-ons use a different, whitelisted filter; do not copy that one.)
add_filter(
	'clanbite_registered_extensions',
	static function ( $extensions ) {
		$extensions                   = is_array( $extensions ) ? $extensions : array();
		$extensions['example_addon'] = new Example_Addon_Extension();

		return $extensions;
	}
);

/**
 * 2. Something members can report. Register it and Clanbite supplies the Report button, the form, the queue screen (Reports in the
 *    admin menu), the notice to moderators and the answer to the reporter. You only describe your content and who looks after it.
 *    Show the button with `clanbite_render_report_button( 'example_note', $note_id )` (it is empty for your own content and for
 *    signed-out visitors), or open the form from your own control with `window.clanbite.reports.open( 'example_note', id )`.
 *
 * @return void
 */
function example_addon_register_report_targets(): void {
	clanbite_register_report_target(
		'example_note',
		array(
			'label'   => __( 'Note', 'clanbite-example-addon' ),
			// Describe the content, or return a WP_Error when it is gone or the viewer may not see it (the report is then refused).
			'resolve' => static function ( int $id ) {
				$note = get_post( $id );
				if ( ! $note instanceof WP_Post || 'publish' !== $note->post_status ) {
					return new WP_Error( 'example_note_gone', __( 'That note no longer exists.', 'clanbite-example-addon' ), array( 'status' => 404 ) );
				}

				return array(
					'author_id'  => (int) $note->post_author,
					'title'      => get_the_title( $note ),
					'excerpt'    => wp_trim_words( wp_strip_all_tags( $note->post_content ), 40, '…' ),
					'url'        => (string) get_permalink( $note ),
					'context_id' => 0,
					'parent_id'  => 0,
				);
			},
			// Extra moderator actions. The report is closed as resolved after one of them runs.
			'actions' => array(
				'delete_note' => array(
					'label'    => __( 'Delete the note', 'clanbite-example-addon' ),
					'callback' => static function ( object $report ) {
						return wp_delete_post( (int) $report->target_id, true ) ? true : new WP_Error( 'example_note_delete', __( 'Could not delete the note.', 'clanbite-example-addon' ) );
					},
				),
			),
		)
	);
}
if ( function_exists( 'clanbite_register_report_target' ) ) {
	add_action( 'clanbite_register_report_targets', 'example_addon_register_report_targets' );
}

/**
 * 3. Something that earns rewards. Register it once: Clanbite Points can pay it and Clanbite Awards can use it as a quest step,
 *    with no listener of your own. A repeat of the same `ref` for the same person is never paid twice.
 *    Fire your own hook when it happens: `do_action( 'example_addon_note_written', $user_id, $note_id );`
 *
 * @return void
 */
function example_addon_register_reward_events(): void {
	clanbite_register_reward_event(
		'example_note_written',
		array(
			'label'   => __( 'Write a note', 'clanbite-example-addon' ),
			'group'   => __( 'Example add-on', 'clanbite-example-addon' ),
			'hook'    => 'example_addon_note_written',
			'args'    => 2,
			'subject' => 1,
			'ref'     => static fn( $user_id, array $args ): string => 'note:' . (int) $args[1],
		)
	);
}
if ( function_exists( 'clanbite_register_reward_event' ) ) {
	add_action( 'clanbite_register_reward_events', 'example_addon_register_reward_events' );
}

/**
 * 4. Wording the site owner can change. Register it and it appears under your extension's Messages tab; build it with
 *    `clanbite_get_message( 'example_addon.note_published', array( 'title' => $title ) )` instead of writing the text in code.
 *
 * @return void
 */
function example_addon_register_messages(): void {
	clanbite_register_message(
		'example_addon.note_published',
		array(
			'group'        => 'general',
			'label'        => __( 'Example: a note was published', 'clanbite-example-addon' ),
			'default'      => __( 'Your note "{title}" is now live.', 'clanbite-example-addon' ),
			'placeholders' => array( 'title' => __( 'title of the note', 'clanbite-example-addon' ) ),
		)
	);
}
if ( function_exists( 'clanbite_register_message' ) ) {
	add_action( 'init', 'example_addon_register_messages', 5 );
}
