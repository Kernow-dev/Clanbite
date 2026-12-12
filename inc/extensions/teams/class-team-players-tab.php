<?php
/**
 * The Players tab on team pages (`/teams/{team}/players/`).
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Teams;

defined( 'ABSPATH' ) || exit;

/**
 * A public roster page for every team: the members with their roles, as the shared player list (`team-roster` source), so the
 * list's own privacy applies. Turn it off with the Teams setting "Players tab on team pages". Built on the same public hooks an
 * add-on would use to add a team tab.
 *
 * @since 1.15.0
 */
final class Team_Players_Tab {

	/**
	 * The URL segment after the team: `/teams/{team}/players/`.
	 */
	public const ACTION = 'players';

	/**
	 * Option remembering that the rewrite rules were refreshed for this tab.
	 */
	private const REWRITE_OPTION = 'clanbite_team_players_rewrite';

	/**
	 * Hook the tab.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'clanbite_team_front_action_rewrite_slugs', array( $this, 'add_action_slug' ), 23 );
		add_action( 'init', array( $this, 'menu_entry' ), 16 );
		add_action( 'init', array( $this, 'maybe_flush_rewrites' ), 99 );
		add_filter( 'clanbite_load_team_action_template', array( $this, 'template' ), 10, 3 );
		add_filter( 'clanbite_team_public_actions', array( $this, 'make_public' ) );
		add_filter( 'clanbite_team_virtual_route_team_id', array( $this, 'route_team_id' ), 10, 2 );
		add_filter( 'clanbite_team_profile_route_current_slug', array( $this, 'current_slug' ), 10, 2 );
		add_filter( 'document_title_parts', array( $this, 'title' ), 99 );
		add_action( 'wp', array( $this, 'editor_template_id' ), 99 );
	}

	/**
	 * Whether team pages have a Players tab.
	 *
	 * @since 1.15.0
	 *
	 * @return bool
	 */
	public static function tab_enabled(): bool {
		$on = function_exists( 'clanbite_teams_get_setting' ) ? (bool) clanbite_teams_get_setting( 'subpage_team_players', true ) : true;

		/**
		 * Filters whether team pages have a Players tab.
		 *
		 * @since 1.15.0
		 *
		 * @param bool $on Whether the tab is on (the Teams setting "Players tab on team pages").
		 */
		return (bool) apply_filters( 'clanbite_team_players_tab_enabled', $on );
	}

	/**
	 * Give the tab its address.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $actions Team front actions.
	 * @return array<string, string>
	 */
	public function add_action_slug( $actions ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( self::tab_enabled() ) {
			$actions[ self::ACTION ] = __( 'Players', 'clanbite' );
		}

		return $actions;
	}

	/**
	 * Add the tab to the team menu.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function menu_entry(): void {
		if ( self::tab_enabled() && function_exists( 'clanbite_register_team_subpage' ) ) {
			clanbite_register_team_subpage(
				self::ACTION,
				array(
					'label'      => __( 'Players', 'clanbite' ),
					'position'   => 12,
					'capability' => 'exist',
				)
			);
		}
	}

	/**
	 * Refresh the rewrite rules once when the tab appears or goes.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function maybe_flush_rewrites(): void {
		$state = self::tab_enabled() ? 'on' : 'off';
		if ( get_option( self::REWRITE_OPTION ) !== $state ) {
			update_option( self::REWRITE_OPTION, $state, true );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Let signed-out visitors open the page; the list applies the team's own visibility.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $actions Public team actions.
	 * @return array<int, string>
	 */
	public function make_public( $actions ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( self::tab_enabled() ) {
			$actions[] = self::ACTION;
		}

		return $actions;
	}

	/**
	 * Supply the page.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed  $template Template so far.
	 * @param string $action   Team action.
	 * @param int    $team     Team post ID.
	 * @return string
	 */
	public function template( $template, $action, $team ): string {
		$template = (string) $template;
		if ( self::ACTION !== $action ) {
			return $template;
		}
		if ( ! self::tab_enabled() ) {
			status_header( 404 );
			nocache_headers();
			$not_found = get_404_template();

			return $not_found ? $not_found : $template;
		}
		set_query_var( 'clanbite_players_team_id', (int) $team );
		global $wp_query;
		if ( $wp_query instanceof \WP_Query && $wp_query->is_404() ) {
			$wp_query->is_404 = false;
			status_header( 200 );
			nocache_headers();
		}

		return clanbite_locate_block_or_plugin_template(
			(string) locate_template( array( 'teams-players.php' ) ),
			clanbite()->path . 'templates/teams/teams-players.php',
			'teams-players',
			array( 'teams-players.php', 'index.php' )
		);
	}

	/**
	 * Which team the page is for.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed  $team   Team so far.
	 * @param string $action Team action.
	 * @return int
	 */
	public function route_team_id( $team, $action = '' ): int {
		$own = (int) get_query_var( 'clanbite_players_team_id' );

		return self::ACTION === $action && $own > 0 ? $own : (int) $team;
	}

	/**
	 * Highlight the tab.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed  $slug   Menu entry so far.
	 * @param string $action Team action.
	 * @return string
	 */
	public function current_slug( $slug, $action = '' ): string {
		return self::ACTION === $action ? self::ACTION : (string) $slug;
	}

	/**
	 * Browser title: "Players — Team name".
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $parts Title parts.
	 * @return mixed
	 */
	public function title( $parts ) {
		$team = (int) get_query_var( 'clanbite_players_team_id' );
		if ( $team > 0 && is_array( $parts ) && ! is_404() ) {
			/* translators: %s: team name. */
			$parts['title'] = sprintf( __( 'Players — %s', 'clanbite' ), clanbite_get_team_name( $team, array( 'context' => 'team-players' ) ) );
		}

		return $parts;
	}

	/**
	 * Point "Edit site" at this page's template.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function editor_template_id(): void {
		if ( (int) get_query_var( 'clanbite_players_team_id' ) > 0 ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core global `$_wp_current_template_id`.
			$GLOBALS['_wp_current_template_id'] = 'clanbite//teams-players';
		}
	}
}
