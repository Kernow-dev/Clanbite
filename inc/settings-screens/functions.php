<?php
/**
 * Settings screens: one front-end settings component for players, teams, groups and anything an extension adds.
 *
 * A *screen* is a page of settings about one thing (a team, a group). It lists *sections* down the side (Profile, Images, Members…)
 * and shows the open one. Core draws the list, the panel, the Save button, the saving (over the REST API, with a plain form fallback),
 * the notices and the hooks. An extension only says which sections exist and what is in them:
 *
 *     add_action( 'clanbite_register_settings_sections', function () {
 *         clanbite_register_settings_section( 'team', 'my_section', array(
 *             'title'  => __( 'My section', 'my-plugin' ),
 *             'render' => function ( int $team_id ) { echo '<p><label>…</label><input name="my_field" /></p>'; },
 *             'save'   => function ( int $team_id, array $data ) { update_post_meta( $team_id, 'my_meta', sanitize_text_field( $data['my_field'] ?? '' ) ); return true; },
 *         ) );
 *     } );
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Screens and sections registered so far, collected once from `init` on.
 *
 * @since 1.15.0
 *
 * @return array{screens: array<string, array<string, mixed>>, sections: array<string, array<string, array<string, mixed>>>, collected: bool}
 */
function &clanbite_settings_state(): array {
	static $state = array(
		'screens'   => array(),
		'sections'  => array(),
		'collected' => false,
	);

	return $state;
}

/**
 * Register a settings screen.
 *
 * @since 1.15.0
 *
 * @param string               $id   Lowercase slug, `a-z0-9_`: `team`, `group`, `player`.
 * @param array<string, mixed> $args {
 *     Definition.
 *
 *     @type string   $label      What the screen is called ("Team settings"). Required.
 *     @type callable $can_access `( int $object_id, int $user_id ): bool`. Who may open it at all. Required.
 *     @type callable $url        `( int $object_id ): string`. The page that shows the screen; sections are `?section={id}` on it. Required.
 *     @type callable $title      `( int $object_id ): string`. Heading above the list (optional).
 *     @type array|callable $groups   `array( group_id => label )`, or `( int $object_id ): array`: headings the nav lists sections under (optional).
 *     @type callable $section_url `( int $object_id, string $section_id, string $group_id ): string`. A section's own address, when it is not
 *                                `{url}?section={id}` (the player settings keep `/players/settings/{group}/{section}/`). Optional.
 *     @type callable $current_section `( int $object_id ): string`. Which section the request asks for, when the address says it some other way. Optional.
 * }
 * @return bool True when registered.
 */
function clanbite_register_settings_screen( string $id, array $args ): bool {
	$id    = sanitize_key( $id );
	$state = &clanbite_settings_state();
	if ( '' === $id || isset( $state['screens'][ $id ] ) || empty( $args['label'] ) || ! isset( $args['can_access'], $args['url'] ) || ! is_callable( $args['can_access'] ) || ! is_callable( $args['url'] ) ) {
		return false;
	}
	foreach ( array( 'title', 'section_url', 'current_section' ) as $optional ) {
		if ( isset( $args[ $optional ] ) && ! is_callable( $args[ $optional ] ) ) {
			unset( $args[ $optional ] );
		}
	}
	$state['screens'][ $id ] = array_merge(
		array(
			'title'           => null,
			'groups'          => array(),
			'section_url'     => null,
			'current_section' => null,
		),
		$args,
		array( 'id' => $id )
	);
	if ( ! isset( $state['sections'][ $id ] ) ) {
		$state['sections'][ $id ] = array();
	}

	return true;
}

/**
 * Add a section to a settings screen. Call it on the `clanbite_register_settings_sections` action.
 *
 * @since 1.15.0
 *
 * @param string               $screen Screen ID (`team`, `group`, or one an extension registered).
 * @param string               $id     Section slug, `a-z0-9_`, unique on the screen.
 * @param array<string, mixed> $args   {
 *     Definition.
 *
 *     @type string   $title       Name in the list and heading of the panel. Required.
 *     @type string   $description One line under the name in the list.
 *     @type string   $group       A group ID the screen declared, to list the section under its heading.
 *     @type int      $priority    Order in the list (default 10; lower first).
 *     @type callable $render      `( int $object_id, array $context ): void`. Prints the fields (no `<form>`: core wraps it). Required.
 *     @type callable $save        `( int $object_id, array $data, array $files, array $context ): true|array|WP_Error`. Saves the fields. Omit it for
 *                                 a section that has no Save button (live actions, a delete button). Return an array with `message` to
 *                                 say something other than "Saved.", `reload => true` to reload the page (new pictures), or a WP_Error.
 *     @type callable $can         `( int $object_id, int $user_id ): bool`. Hide the section from people who may open the screen but not this part.
 *     @type bool     $uploads     Whether the form sends files.
 *     @type bool     $checkbox_zero Whether an unticked checkbox is sent as `0` (for save code that treats a missing field as "leave it").
 *     @type string   $save_label  Text of the Save button.
 *     @type string   $class       Extra class on the panel.
 * }
 * @return bool True when added.
 */
function clanbite_register_settings_section( string $screen, string $id, array $args ): bool {
	$screen = sanitize_key( $screen );
	$id     = sanitize_key( $id );
	$state  = &clanbite_settings_state();
	if ( '' === $screen || '' === $id || isset( $state['sections'][ $screen ][ $id ] ) || empty( $args['title'] ) || ! isset( $args['render'] ) || ! is_callable( $args['render'] ) ) {
		return false;
	}
	foreach ( array( 'save', 'can' ) as $callback ) {
		if ( isset( $args[ $callback ] ) && ! is_callable( $args[ $callback ] ) ) {
			unset( $args[ $callback ] );
		}
	}
	$state['sections'][ $screen ][ $id ] = array_merge(
		array(
			'description'   => '',
			'group'         => '',
			'priority'      => 10,
			'save'          => null,
			'can'           => null,
			'uploads'       => false,
			'checkbox_zero' => false,
			'save_label'    => '',
			'class'         => '',
		),
		$args,
		array(
			'id'     => $id,
			'screen' => $screen,
		)
	);

	return true;
}

/**
 * Make sure everything that registers screens and sections has done so.
 *
 * @since 1.15.0
 *
 * @return void
 */
function clanbite_settings_collect(): void {
	$state = &clanbite_settings_state();
	if ( $state['collected'] || ! ( did_action( 'init' ) || doing_action( 'init' ) ) ) {
		return;
	}
	$state['collected'] = true;
	/**
	 * Fires once so core and extensions can register settings screens with {@see clanbite_register_settings_screen()}.
	 *
	 * @since 1.15.0
	 */
	do_action( 'clanbite_register_settings_screens' );
	/**
	 * Fires once so core and extensions can add sections to any settings screen with {@see clanbite_register_settings_section()}.
	 *
	 * @since 1.15.0
	 */
	do_action( 'clanbite_register_settings_sections' );
}

/**
 * One settings screen.
 *
 * @since 1.15.0
 *
 * @param string $id Screen ID.
 * @return array<string, mixed>|null
 */
function clanbite_get_settings_screen( string $id ): ?array {
	clanbite_settings_collect();
	$state = &clanbite_settings_state();

	return $state['screens'][ sanitize_key( $id ) ] ?? null;
}

/**
 * The sections of a screen that a person may see, in order.
 *
 * @since 1.15.0
 *
 * @param string $screen    Screen ID.
 * @param int    $object_id What the settings are about (a team ID).
 * @param int    $user_id   Person (default: the current user).
 * @return array<string, array<string, mixed>> Section ID => definition.
 */
function clanbite_get_settings_sections( string $screen, int $object_id, int $user_id = 0 ): array {
	clanbite_settings_collect();
	$state    = &clanbite_settings_state();
	$screen   = sanitize_key( $screen );
	$user_id  = $user_id > 0 ? $user_id : get_current_user_id();
	$sections = $state['sections'][ $screen ] ?? array();

	/**
	 * Filters every section of every settings screen: add, remove or reorder. Prefer {@see clanbite_register_settings_section()} to add one.
	 *
	 * @since 1.15.0
	 *
	 * @param array<string, array<string, mixed>> $sections  Section ID => definition.
	 * @param string                              $screen    Screen ID.
	 * @param int                                 $object_id What the settings are about.
	 * @param int                                 $user_id   Person looking.
	 */
	$sections = (array) apply_filters( 'clanbite_settings_sections', $sections, $screen, $object_id, $user_id );
	/** This filter is documented in inc/settings-screens/functions.php */
	$sections = (array) apply_filters( "clanbite_settings_sections_{$screen}", $sections, $screen, $object_id, $user_id );

	$out = array();
	foreach ( $sections as $id => $section ) {
		if ( ! is_array( $section ) || empty( $section['render'] ) || ! is_callable( $section['render'] ) ) {
			continue;
		}
		if ( isset( $section['can'] ) && is_callable( $section['can'] ) && ! call_user_func( $section['can'], $object_id, $user_id ) ) {
			continue;
		}
		// Sections an adapter builds from older registries come without every key.
		$section               = array_merge(
			array(
				'description'   => '',
				'group'         => '',
				'priority'      => 10,
				'save'          => null,
				'can'           => null,
				'uploads'       => false,
				'checkbox_zero' => false,
				'save_label'    => '',
				'class'         => '',
			),
			$section
		);
		$section['id']         = sanitize_key( (string) $id );
		$out[ $section['id'] ] = $section;
	}
	uasort(
		$out,
		static fn( array $a, array $b ): int => (int) ( $a['priority'] ?? 10 ) <=> (int) ( $b['priority'] ?? 10 )
	);

	return $out;
}

/**
 * Print a settings screen.
 *
 * @since 1.15.0
 *
 * @param string               $screen    Screen ID.
 * @param int                  $object_id What the settings are about.
 * @param array<string, mixed> $args      `section` to open a particular section (default: the `section` query argument, then the first).
 * @return void
 */
function clanbite_render_settings_screen( string $screen, int $object_id, array $args = array() ): void {
	\Kernowdev\Clanbite\Settings_Screens\Renderer::render( $screen, $object_id, $args );
}

/**
 * Enqueue the settings screen's script and style.
 *
 * @since 1.15.0
 *
 * @return void
 */
function clanbite_enqueue_settings_screens(): void {
	wp_enqueue_script( 'clanbite-settings' );
	wp_enqueue_style( 'clanbite-settings' );
	wp_enqueue_style( 'clanbite-forms' );
	wp_enqueue_style( 'clanbite-buttons' );
}
