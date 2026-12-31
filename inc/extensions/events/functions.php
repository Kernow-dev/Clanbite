<?php
/**
 * Events extension helpers for themes and third-party code.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the Events extension (`clanbite_events`) is installed and enabled.
 *
 * `clanbite_event` CPT, RSVP tables, REST routes, and event blocks load only when this is true.
 *
 * @return bool
 */
function clanbite_events_extension_active(): bool {
	if ( ! class_exists( \Kernowdev\Clanbite\Extensions\Loader::class ) ) {
		return false;
	}

	$active = \Kernowdev\Clanbite\Extensions\Loader::instance()->is_extension_installed( 'clanbite_events' );

	/**
	 * Filter whether the Events extension is considered active.
	 *
	 * @param bool $active True when `clanbite_events` is in the installed-extensions option.
	 */
	return (bool) apply_filters( 'clanbite_events_extension_active', $active );
}

/**
 * Whether the Events extension should register the player profile Events subpage and template.
 *
 * Controlled from Clanbite → Events → Profile tabs (`clanbite_events_settings.subpage_player`).
 * Falls back to the old Players toggle (`clanbite_players_settings.events_profile_subpage`) until that tab is saved.
 *
 * @return bool
 */
function clanbite_events_subpage_player_enabled(): bool {
	if ( ! clanbite_events_extension_active() ) {
		return false;
	}

	// Clanbite → Events. Sites that have not saved that tab yet keep the old toggle on the Players tab.
	$stored = get_option( 'clanbite_events_settings', array() );
	if ( is_array( $stored ) && array_key_exists( 'subpage_player', $stored ) ) {
		return ! empty( $stored['subpage_player'] );
	}

	$legacy = get_option( 'clanbite_players_settings', array() );
	if ( is_array( $legacy ) && array_key_exists( 'events_profile_subpage', $legacy ) ) {
		return ! empty( $legacy['events_profile_subpage'] );
	}

	return true;
}

/**
 * The ID of the only published team of the site, or 0 when there are none or several.
 *
 * Asking for two tells whether there is more than one. The answer is kept for the request, and for as long as an object cache keeps it,
 * until a team is published, unpublished or deleted; a page with several events blocks asks once.
 *
 * @since 1.16.0
 *
 * @return int Team post ID, or 0.
 */
function clanbite_events_only_team_id(): int {
	$cached = wp_cache_get( 'only_team_id', 'clanbite' );
	if ( false !== $cached ) {
		return (int) $cached;
	}

	$ids  = get_posts(
		array(
			'post_type'      => 'clanbite_team',
			'post_status'    => 'publish',
			'posts_per_page' => 2,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);
	$only = 1 === count( $ids ) ? (int) $ids[0] : 0;
	wp_cache_set( 'only_team_id', $only, 'clanbite', HOUR_IN_SECONDS );

	return $only;
}

add_action(
	'transition_post_status',
	static function ( $new_status, $old_status, $post ): void {
		if ( $new_status !== $old_status && $post instanceof \WP_Post && 'clanbite_team' === $post->post_type ) {
			wp_cache_delete( 'only_team_id', 'clanbite' );
		}
	},
	10,
	3
);
add_action(
	'deleted_post',
	static function ( $post_id ): void {
		if ( 'clanbite_team' === get_post_type( (int) $post_id ) || ! get_post( (int) $post_id ) ) {
			wp_cache_delete( 'only_team_id', 'clanbite' );
		}
	}
);

/**
 * The team an events block (calendar, list) shows events for.
 *
 * Order: the team chosen in the block, the team of an Events page (`/teams/{team}/events/`), the team whose page this is
 * (a team page, or a Query Loop of teams), and finally the only team of a site that has just one. A page that is not a team's and
 * sits on a site with several teams has no answer, so the block asks the editor to choose one.
 *
 * @since 1.16.0
 *
 * @param int            $chosen Team ID set in the block, 0 for none.
 * @param \WP_Block|null $block  The block, for its context.
 * @return int Team post ID, or 0 when none applies.
 */
function clanbite_events_resolve_team_id( int $chosen, ?\WP_Block $block = null ): int {
	$team_id = $chosen;

	if ( $team_id < 1 ) {
		$team_id = (int) get_query_var( 'clanbite_events_team_id' );
	}

	if ( $team_id < 1 && function_exists( 'clanbite_team_block_resolve_team_id' ) ) {
		$team_id = clanbite_team_block_resolve_team_id( $block && isset( $block->context ) ? (array) $block->context : array() );
	}

	if ( $team_id < 1 && post_type_exists( 'clanbite_team' ) ) {
		$team_id = clanbite_events_only_team_id();
	}

	/**
	 * Filters the team an events block shows events for.
	 *
	 * @since 1.16.0
	 *
	 * @param int            $team_id Team post ID, 0 when none could be worked out.
	 * @param int            $chosen  Team ID set in the block, 0 for none.
	 * @param \WP_Block|null $block   The block.
	 */
	return max( 0, (int) apply_filters( 'clanbite_events_block_team_id', $team_id, $chosen, $block ) );
}

/**
 * What an events block prints when it has no team to show.
 *
 * Visitors get nothing, because a note about a setting is no use to them. Anyone who can edit the page is told what to do.
 *
 * @since 1.16.0
 *
 * @param string                        $class_name Block class, for the wrapper.
 * @param string                        $scope      `team` or `group`.
 * @param array<string,mixed>|\WP_Block $block Block, for its wrapper attributes.
 * @return string Markup, escaped, or an empty string.
 */
function clanbite_events_missing_context_markup( string $class_name, string $scope, $block ): string {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return '';
	}

	$wrapper = get_block_wrapper_attributes( array( 'class' => $class_name . ' ' . $class_name . '--placeholder' ), $block );
	$note    = 'group' === $scope
		? __( 'Choose a group for these events in the block settings, or put the block on a group page.', 'clanbite' )
		: __( 'Choose a team for these events in the block settings, or put the block on a team page.', 'clanbite' );

	return '<div ' . $wrapper . '><p>' . esc_html( $note ) . '</p></div>';
}

/**
 * Whether the Events extension should register the team profile Events subpage and routes.
 *
 * Controlled from Clanbite → Events → Profile tabs (`clanbite_events_settings.subpage_team`).
 * Falls back to the old Teams toggle (`clanbite_teams_settings.events_profile_subpage`) until that tab is saved.
 *
 * @return bool
 */
function clanbite_events_subpage_team_enabled(): bool {
	if ( ! clanbite_events_extension_active() ) {
		return false;
	}

	// Clanbite → Events. Sites that have not saved that tab yet keep the old toggle on the Teams tab.
	$stored = get_option( 'clanbite_events_settings', array() );
	if ( is_array( $stored ) && array_key_exists( 'subpage_team', $stored ) ) {
		return ! empty( $stored['subpage_team'] );
	}

	$legacy = get_option( 'clanbite_teams_settings', array() );
	if ( is_array( $legacy ) && array_key_exists( 'events_profile_subpage', $legacy ) ) {
		return ! empty( $legacy['events_profile_subpage'] );
	}

	return true;
}

/**
 * Whether the Events extension should register the group profile Events subpage and block template.
 *
 * Controlled from Clanbite → Events → Profile tabs (`clanbite_events_settings.subpage_group`).
 * Falls back to the old Groups toggle (`clanbite_groups_settings.events_profile_subpage`) until that tab is saved.
 *
 * @return bool
 */
function clanbite_events_subpage_group_enabled(): bool {
	if ( ! clanbite_events_extension_active() ) {
		return false;
	}

	// Clanbite → Events. Sites that have not saved that tab yet keep the old toggle on the Groups tab.
	$stored = get_option( 'clanbite_events_settings', array() );
	if ( is_array( $stored ) && array_key_exists( 'subpage_group', $stored ) ) {
		return ! empty( $stored['subpage_group'] );
	}

	$legacy = get_option( 'clanbite_groups_settings', array() );
	if ( is_array( $legacy ) && array_key_exists( 'events_profile_subpage', $legacy ) ) {
		return ! empty( $legacy['events_profile_subpage'] );
	}

	return true;
}

/**
 * One-time move of the Events switches from their old places into Clanbite → Events (`clanbite_events_settings`).
 *
 * The switch for scheduled events used to live under General and the three "Events tab" toggles on the Players, Teams and Groups
 * tabs. Their values are copied once, before any of those tabs is saved again (saving rebuilds an option from the fields it still
 * shows). Nothing is deleted: the old keys stay where they are.
 *
 * @return void
 */
function clanbite_events_maybe_migrate_settings(): void {
	if ( get_option( 'clanbite_events_settings_migrated' ) ) {
		return;
	}

	$events = get_option( 'clanbite_events_settings', array() );
	$events = is_array( $events ) ? $events : array();

	$general = get_option( 'clanbite_general_settings', array() );
	if ( ! array_key_exists( 'events_enabled', $events ) && is_array( $general ) && array_key_exists( 'events_enabled', $general ) ) {
		$events['events_enabled'] = ! empty( $general['events_enabled'] );
	}

	$sources = array(
		'subpage_player' => 'clanbite_players_settings',
		'subpage_team'   => 'clanbite_teams_settings',
		'subpage_group'  => 'clanbite_groups_settings',
	);
	foreach ( $sources as $key => $option ) {
		$old = get_option( $option, array() );
		if ( ! array_key_exists( $key, $events ) && is_array( $old ) && array_key_exists( 'events_profile_subpage', $old ) ) {
			$events[ $key ] = ! empty( $old['events_profile_subpage'] );
		}
	}

	update_option( 'clanbite_events_settings', $events );
	update_option( 'clanbite_events_settings_migrated', 1, true );
}
add_action( 'init', 'clanbite_events_maybe_migrate_settings', 1 );
