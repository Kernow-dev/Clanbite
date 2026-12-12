<?php
/**
 * The Messages tab on a team page: where a team's captains read and write their challenge conversations.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Teams;

defined( 'ABSPATH' ) || exit;

/**
 * `/teams/{team}/messages/`, shown to the team's captains only (team admins and editors, and site administrators). Everyone else
 * gets a 404, and the tab is left out of their menu. The page holds the `clanbite/team-messages` block.
 *
 * @since 1.13.1
 */
final class Challenge_Thread_Tab {

	public const ACTION = 'messages';

	private const REWRITE_OPTION = 'clanbite_team_messages_rewrite';

	/**
	 * Hook the tab.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'clanbite_team_front_action_rewrite_slugs', array( $this, 'add_action_slug' ), 22 );
		add_action( 'init', array( $this, 'menu_entry' ), 16 );
		add_action( 'init', array( $this, 'maybe_flush_rewrites' ), 99 );
		add_filter( 'clanbite_load_team_action_template', array( $this, 'template' ), 10, 3 );
		add_filter( 'clanbite_team_virtual_route_team_id', array( $this, 'route_team_id' ), 10, 2 );
		add_filter( 'clanbite_team_profile_route_current_slug', array( $this, 'current_slug' ), 10, 2 );
		add_filter( 'clanbite_profile_subpage_nav_visible', array( $this, 'nav_visible' ), 10, 4 );
		add_filter( 'clanbite_team_manage_form_sections', array( $this, 'manage_section' ), 10, 2 );
		add_filter( 'clanbite_team_manage_tab_descriptions', array( $this, 'manage_tab_description' ) );
		add_filter( 'document_title_parts', array( $this, 'title' ), 99 );
		add_action( 'wp', array( $this, 'editor_template_id' ), 99 );
	}

	/**
	 * Whether team pages have a Messages tab.
	 *
	 * @return bool
	 */
	public static function tab_enabled(): bool {
		return function_exists( 'clanbite_teams_get_team_mode' ) && 'team_directories' === clanbite_teams_get_team_mode();
	}

	/**
	 * The address of a team's Messages tab, optionally opening one conversation.
	 *
	 * @param int $team_id   Team ID.
	 * @param int $thread_id Conversation to open, or 0.
	 * @return string
	 */
	public static function thread_url( int $team_id, int $thread_id = 0 ): string {
		$url = function_exists( 'clanbite_teams_get_team_action_url' ) ? clanbite_teams_get_team_action_url( $team_id, self::ACTION ) : '';
		$url = '' !== $url ? $url : (string) get_permalink( $team_id );

		return $thread_id > 0 ? add_query_arg( 'thread', $thread_id, $url ) : $url;
	}

	/**
	 * Give the tab its address.
	 *
	 * @param mixed $actions Team front actions.
	 * @return array<string, string>
	 */
	public function add_action_slug( $actions ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( self::tab_enabled() ) {
			$actions[ self::ACTION ] = __( 'Messages', 'clanbite' );
		}

		return $actions;
	}

	/**
	 * Add the tab to the team menu.
	 *
	 * @return void
	 */
	public function menu_entry(): void {
		if ( self::tab_enabled() && function_exists( 'clanbite_register_team_subpage' ) ) {
			clanbite_register_team_subpage(
				self::ACTION,
				array(
					'label'      => __( 'Messages', 'clanbite' ),
					'position'   => 18,
					'capability' => 'read',
				)
			);
		}
	}

	/**
	 * The conversations live in the team's settings, so the public team menu does not list them. The address `/teams/{team}/messages/`
	 * still works for the links in notifications.
	 *
	 * @param mixed  $visible Visible so far.
	 * @param string $context Context.
	 * @param string $slug    Tab.
	 * @param int    $team    Team ID.
	 * @return bool
	 */
	public function nav_visible( $visible, $context, $slug, $team = 0 ): bool {
		if ( 'team' === $context && self::ACTION === $slug ) {
			return false;
		}

		return (bool) $visible;
	}

	/**
	 * The "Messages" section of the team settings: the captains' conversations with the teams they play.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $sections Sections so far.
	 * @param int   $team_id  The team.
	 * @return array<string, mixed>
	 */
	public function manage_section( $sections, $team_id = 0 ): array {
		$sections = is_array( $sections ) ? $sections : array();
		if ( self::tab_enabled() && function_exists( 'clanbite_teams_user_can_manage' ) && clanbite_teams_user_can_manage( (int) $team_id ) ) {
			// Keeps the count in the tab's title current while a realtime transport is connected (a no-op otherwise).
			if ( function_exists( 'clanbite_enqueue_live_nav' ) ) {
				clanbite_enqueue_live_nav();
			}
			$sections['messages'] = array(
				'title'    => Challenge_Threads::tab_text( Challenge_Threads::unread_total( get_current_user_id() ) ),
				'priority' => 30,
				'callback' => static function ( int $team_id ): void {
					echo do_blocks( '<!-- wp:clanbite/team-messages {"teamId":' . (int) $team_id . '} /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by the block, which escapes its own output.
				},
			);
		}

		return $sections;
	}

	/**
	 * The line under the "Messages" section in the team settings.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $descriptions Descriptions so far.
	 * @return array<string, string>
	 */
	public function manage_tab_description( $descriptions ): array {
		$descriptions             = is_array( $descriptions ) ? $descriptions : array();
		$descriptions['messages'] = __( 'Challenges from other teams', 'clanbite' );

		return $descriptions;
	}

	/**
	 * Refresh the rewrite rules once when the tab appears or goes.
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
	 * Supply the page.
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
		if ( ! self::tab_enabled() || ! function_exists( 'clanbite_teams_user_can_manage' ) || ! clanbite_teams_user_can_manage( (int) $team ) ) {
			status_header( 404 );
			nocache_headers();
			$not_found = get_404_template();

			return $not_found ? $not_found : $template;
		}
		set_query_var( 'clanbite_messages_team_id', (int) $team );
		global $wp_query;
		if ( $wp_query instanceof \WP_Query && $wp_query->is_404() ) {
			$wp_query->is_404 = false;
			status_header( 200 );
		}
		nocache_headers();

		return clanbite_locate_block_or_plugin_template(
			(string) locate_template( array( 'teams-messages.php' ) ),
			clanbite()->path . 'templates/teams/teams-messages.php',
			'teams-messages',
			array( 'teams-messages.php', 'index.php' )
		);
	}

	/**
	 * Which team the page is for.
	 *
	 * @param mixed  $team   Team so far.
	 * @param string $action Team action.
	 * @return int
	 */
	public function route_team_id( $team, $action = '' ): int {
		$own = (int) get_query_var( 'clanbite_messages_team_id' );

		return self::ACTION === $action && $own > 0 ? $own : (int) $team;
	}

	/**
	 * Highlight the tab.
	 *
	 * @param mixed  $slug   Menu entry so far.
	 * @param string $action Team action.
	 * @return string
	 */
	public function current_slug( $slug, $action = '' ): string {
		return self::ACTION === $action ? self::ACTION : (string) $slug;
	}

	/**
	 * Browser title.
	 *
	 * @param mixed $parts Title parts.
	 * @return mixed
	 */
	public function title( $parts ) {
		$team = (int) get_query_var( 'clanbite_messages_team_id' );
		if ( $team > 0 && is_array( $parts ) ) {
			/* translators: %s: team name. */
			$parts['title'] = sprintf( __( 'Messages — %s', 'clanbite' ), clanbite_get_team_name( $team, array( 'context' => 'thread' ) ) );
		}

		return $parts;
	}

	/**
	 * Point "Edit site" at this page's template.
	 *
	 * @return void
	 */
	public function editor_template_id(): void {
		if ( (int) get_query_var( 'clanbite_messages_team_id' ) > 0 ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core global `$_wp_current_template_id`.
			$GLOBALS['_wp_current_template_id'] = 'clanbite//teams-messages';
		}
	}
}
