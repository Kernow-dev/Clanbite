<?php
/**
 * Players extension: player profiles, directory, settings and avatars.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions;
defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Abstract_Settings;
use Kernowdev\Clanbite\Extensions\Players\Admin;
use Kernowdev\Clanbite\Extensions\Players\Player_Media;
use Kernowdev\Clanbite\Extensions\Players\Player_Settings_Screen;

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/functions-player-query.php';

/**
 * Extension: Players.
 *
 * This extension adds player functionality, including player profiles and
 * settings.
 */
class Players extends Skeleton {
	/**
	 * Slug for the virtual `wp_template_part` resolved from `templates/players/parts/player-profile-header.html`.
	 */
	public const PLAYER_PROFILE_HEADER_TEMPLATE_PART_SLUG = 'clanbite-player-profile-header';

	/**
	 * Cached {@see \WP_Block_Template} for {@see Players::PLAYER_PROFILE_HEADER_TEMPLATE_PART_SLUG} (per request).
	 *
	 * @var \WP_Block_Template|null
	 */
	protected static ?\WP_Block_Template $player_profile_header_template_part_cache = null;

	/**
	 * Players admin settings handler (set in {@see self::run()}).
	 *
	 * @var Admin
	 */
	protected Admin $admin;

	/**
	 * Sets up our extension loader.
	 */
	public function __construct() {
		parent::__construct(
			'Players',
			'clanbite_players',
			__(
				'Player profiles, avatars, cover images and account settings.',
				'clanbite'
			),
			'',
			'1.0.0',
			array()
		);
	}

	/**
	 * Setup and validate extension values.
	 *
	 * @param string $name        The human-readable name of the extension.
	 * @param string $slug        The extensions slug.
	 * @param string $description The extensions description.
	 * @param string $parent_slug The slug of the parent extension.
	 * @param string $version              The extension version.
	 * @param array  $requires             An array of required extensions.
	 * @param string $requires_clanbite  Minimum Clanbite core version (`x.y.z`).
	 */
	public function setup_extension(
		string $name,
		string $slug,
		string $description,
		string $parent_slug,
		string $version,
		array $requires,
		string $requires_clanbite = ''
	): void {
		parent::setup_extension(
			$name,
			$slug,
			$description,
			$parent_slug,
			$version,
			$requires,
			$requires_clanbite
		);

		// Built-in extensions register as official, not third-party.
		remove_filter( 'clanbite_registered_extensions', array( $this, 'register_extension' ) );
		add_filter(
			'clanbite_official_registered_extensions',
			array( $this, 'register_extension' )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function run_installer(): void {
	}

	/**
	 * {@inheritDoc}
	 */
	public function run_uninstaller(): void {
	}

	/**
	 * {@inheritDoc}
	 */
	public function run_updater(): void {
	}

	/**
	 * {@inheritDoc}
	 *
	 * Boots the Players admin settings and the player features. The `enable_profiles` setting only decides whether profile pages
	 * are public ({@see clanbite_players_profiles_enabled()}); account settings, blocks and avatars never depend on it.
	 */
	public function run(): void {
		// Initiate admin functionality and settings.
		$this->admin = new Admin();

		$this->enable_profiles();
		add_action( 'update_option_clanbite_players_settings', array( self::class, 'on_settings_saved' ), 10, 2 );
		add_action(
			'add_option_clanbite_players_settings',
			static function ( $option, $value ): void {
				self::on_settings_saved( array(), $value );
			},
			10,
			2
		);
	}

	/**
	 * Read a Players setting from `clanbite_players_settings`.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Value returned when the key is unset.
	 * @return mixed
	 */
	public function get_setting( string $key, $fallback = null ) {
		return $this->admin->get( $key, $fallback );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_settings_admin(): ?Abstract_Settings {
		return isset( $this->admin ) ? $this->admin : null;
	}

	/**
	 * Enable player profile functionality.
	 *
	 * The function adds various actions and filters to enable the following
	 * functionality: profile endpoints (players/username), player settings
	 * (player/settings), custom profile gutenberg templates and blocks, custom
	 *  player meta keys.
	 *
	 * @return void
	 */
	public function enable_profiles(): void {
		add_action( 'init', array( $this, 'register_profile_endpoints' ) );
		add_filter( 'author_link', array( $this, 'modify_author_links' ), 10, 3 );
		add_filter( 'query_vars', array( $this, 'register_profile_query_vars' ) );
		add_filter( 'request', array( $this, 'filter_request_for_players_virtual_routes' ), 9999 );
		add_action( 'pre_get_posts', array( $this, 'pre_get_posts_force_player_author_archive' ), 1 );
		add_action( 'parse_query', array( $this, 'parse_query_for_players_directory' ) );
		add_filter( 'posts_pre_query', array( $this, 'posts_pre_query_players_directory' ), 10, 2 );
		add_filter( 'template_include', array( $this, 'maybe_load_players_directory_template' ), 15 );
		add_filter( 'template_include', array( $this, 'maybe_load_player_subpage_template' ), 90 );
		add_action( 'template_redirect', array( $this, 'maybe_normalize_player_profile_stolen_query' ), -1 );
		add_action( 'template_redirect', array( $this, 'maybe_fix_players_directory_404' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_fix_players_profile_404' ), 1 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_closed_profile' ), 2 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_author_archives_to_players' ), 3 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_old_player_address' ), 6 );
		add_action( 'template_redirect', array( $this, 'maybe_canonicalize_player_profile_subpage' ), 4 );
		add_filter( 'template_include', array( $this, 'maybe_load_player_profile_template' ), 100 );
		add_filter( 'get_block_templates', array( $this, 'prefer_plugin_players_directory_block_template' ), 100, 3 );
		add_filter( 'get_block_templates', array( $this, 'prefer_plugin_players_player_profile_block_template' ), 100, 3 );
		add_filter( 'get_block_templates', array( $this, 'prefer_plugin_player_subpage_block_template' ), 100, 3 );
		// After WordPress has looked in the theme, so a theme's own copy of the template part is used instead of ours.
		add_filter( 'get_block_file_template', array( $this, 'filter_pre_get_block_file_template_player_profile_header' ), 10, 3 );
		add_filter( 'get_block_templates', array( $this, 'filter_get_block_templates_include_player_profile_header' ), 10, 3 );
		add_action( 'template_redirect', array( $this, 'maybe_canonicalize_player_settings_url' ), 5 );
		add_filter( 'template_include', array( $this, 'maybe_load_player_settings_template' ) );
		add_filter( 'document_title_parts', array( $this, 'filter_player_settings_title' ), 20 );
		add_action( 'wp', array( $this, 'set_plugin_block_template_id_for_site_editor' ), 99 );
		add_action( 'init', array( $this, 'register_players_directory_shortcode' ) );
		add_action( 'init', array( $this, 'register_profile_templates' ) );
		// Extensions can start after `after_setup_theme` has run; waiting for it then would never register the sizes.
		if ( did_action( 'after_setup_theme' ) ) {
			$this->register_image_sizes();
		} else {
			add_action( 'after_setup_theme', array( $this, 'register_image_sizes' ) );
		}

		// Blocks and assets.
		add_action( 'init', array( $this, 'register_profile_blocks' ) );
		add_filter( 'render_block_context', array( $this, 'filter_render_block_context_social_on_player_profile' ), 10, 3 );

		// Profile meta.
		add_action( 'init', array( $this, 'register_user_meta_keys' ) );

		// Profile settings.
		add_filter( 'clanbite_players_settings_nav_items', array( $this, 'register_player_settings_nav_items' ) );
		add_filter( 'clanbite_players_settings_nav_profile_sub_items', array( $this, 'register_profile_nav_items' ) );
		add_filter( 'clanbite_players_settings_nav_account_sub_items', array( $this, 'register_account_nav_items' ) );
		// Before add-ons, so core's panel comes first in the Privacy section.
		add_filter( 'clanbite_players_settings_nav_privacy_sub_items', array( $this, 'register_privacy_nav_items' ), 5 );
		add_action( 'clanbite_player_settings_panel_privacy-visibility', array( $this, 'render_privacy_visibility_panel' ) );
		add_action( 'clanbite_player_settings_panel_profile-info', array( $this, 'do_profile_avatar_fields' ) );
		add_action( 'clanbite_player_settings_panel_profile-info', array( $this, 'do_profile_info_fields' ), 20 );
		add_action( 'clanbite_player_settings_panel_social-networks', array( $this, 'do_social_networks_fields' ) );
		add_action( 'clanbite_player_settings_panel_account-info', array( $this, 'do_account_info_fields' ) );

		// Save profile settings.
		add_action( 'clanbite_save_player_settings', array( $this, 'save_player_profile_settings' ), 10, 4 );
		add_action( 'clanbite_save_player_settings', array( $this, 'save_player_account_info_settings' ), 10, 4 );
		Player_Settings_Screen::register( $this );

		// Avatar and cover positioning, remove and reset.
		( new Player_Media() )->register();

		// Ajax handlers.
		add_action( 'wp_ajax_clanbite_save_player_settings', array( $this, 'ajax_save_player_settings' ) );
	}

	/**
	 * Point author links at the canonical `/players/{nicename}` URL.
	 *
	 * Hooked to `author_link`.
	 *
	 * @param string $link            Original author URL.
	 * @param int    $author_id       Author user ID.
	 * @param string $author_nicename Author `user_nicename`.
	 * @return string Player profile URL.
	 */
	public function modify_author_links( $link, $author_id, $author_nicename ) {
		if ( ! \clanbite_players_profiles_enabled() ) {
			return $link;
		}

		return \clanbite_players_url( $author_nicename );
	}

	/**
	 * Send `/author/{nicename}/` and plain `?author=` archives to `/players/{nicename}/`.
	 *
	 * Skips when the request is already under `/players/` (canonical player URLs still use author query internals).
	 *
	 * @return void
	 */
	public function maybe_redirect_author_archives_to_players(): void {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( ! is_author() || ! \clanbite_players_profiles_enabled() ) {
			return;
		}

		$path = \clanbite_players_route_path( $this->get_canonical_request_path() );
		if ( preg_match( '#^players(?:/|$)#', $path ) ) {
			return;
		}

		$user = get_queried_object();
		if ( ! $user instanceof \WP_User ) {
			return;
		}

		$nicename = $user->user_nicename;
		if ( '' === $nicename ) {
			return;
		}

		$paged = max( 0, (int) get_query_var( 'paged' ) );
		if ( $paged > 1 ) {
			$target = trailingslashit( \clanbite_players_url( $nicename . '/page/' . $paged ) );
		} else {
			$target = trailingslashit( \clanbite_players_url( $nicename ) );
		}

		/**
		 * Filter the 301 target when redirecting core author archives to player profile URLs.
		 *
		 * @param string   $target Full URL.
		 * @param \WP_User $user   Queried author.
		 */
		$target = (string) apply_filters( 'clanbite_redirect_author_archive_to_players_url', $target, $user );

		wp_safe_redirect( $target, 301 );
		exit;
	}

	/**
	 * Register profile endpoints.
	 *
	 * @return void
	 */
	public function register_profile_endpoints() {
		// The slug holds only letters, numbers and hyphens, so quoting it is enough to place it in a pattern.
		$base = '^' . preg_quote( \clanbite_players_get_slug(), '#' ) . '/';

		// 1a. Players settings deep links: /players/settings/{nav}/{panel}/
		add_rewrite_rule(
			$base . 'settings/([^/]+)/([^/]+)/?$',
			'index.php?players_settings=1&players_settings_nav=$matches[1]&players_settings_panel=$matches[2]',
			'top'
		);

		// 1b. /players/settings/{nav}/ → canonicalize to first panel in template_redirect
		add_rewrite_rule(
			$base . 'settings/([^/]+)/?$',
			'index.php?players_settings=1&players_settings_nav=$matches[1]',
			'top'
		);

		// 1c. Players settings index
		add_rewrite_rule(
			$base . 'settings/?$',
			'index.php?players_settings=1',
			'top'
		);

		// 2. Players directory pagination (must run before author rules so "page" is not treated as a username).
		add_rewrite_rule(
			$base . 'page/([0-9]+)/?$',
			'index.php?clanbite_players_directory=1&paged=$matches[1]',
			'top'
		);

		// 3. Author pagination
		add_rewrite_rule(
			$base . '(?!settings/?$)([^/]+)/page/([0-9]+)/?$',
			'index.php?author_name=$matches[1]&paged=$matches[2]',
			'top'
		);

		// 4. Player profile subpages: /players/{nicename}/{subpage}/
		add_rewrite_rule(
			$base . '(?!settings/?$)([^/]+)/([^/]+)/?$',
			'index.php?author_name=$matches[1]&clanbite_player_subpage=$matches[2]',
			'top'
		);

		// 5. Author first page (default profile overview).
		add_rewrite_rule(
			$base . '(?!settings/?$)([^/]+)/?$',
			'index.php?author_name=$matches[1]',
			'top'
		);

		// 6. Players directory root (/players/).
		add_rewrite_rule(
			rtrim( $base, '/' ) . '/?$',
			'index.php?clanbite_players_directory=1',
			'top'
		);
	}

	/**
	 * Register the query vars used by player settings and profile sub-pages.
	 *
	 * @param string[] $vars Existing public query vars.
	 * @return string[]
	 */
	public function register_profile_query_vars( $vars ) {
		$vars[] = 'players_settings';
		$vars[] = 'players_settings_nav';
		$vars[] = 'players_settings_panel';
		$vars[] = 'clanbite_player_subpage';
		$vars[] = 'clanbite_players_directory';
		return $vars;
	}

	/**
	 * Supplies `clanbite/playerId` to Social Kit blocks on player-profile routes.
	 *
	 * The `players-player-profile` template renders `post-content` without a `player-query` ancestor, so
	 * blocks that declare `usesContext: [ "clanbite/playerId" ]` would otherwise get `0` and render empty.
	 *
	 * - **Feed / composer:** still requires `feedContext` `profile` (same as before).
	 * - **Player stats / add friend:** always receive the profile owner when this resolves (no `feedContext` gate).
	 *
	 * Caches a positive profile owner ID only after the first successful resolution so an early `0` from
	 * this filter never blocks later blocks on the same request.
	 *
	 * @param array<string, mixed>      $context      Default block context.
	 * @param array<string, mixed>      $parsed_block Parsed block (core shape).
	 * @param \WP_Block|null|array|null $parent_block Parent block instance when available.
	 * @return array<string, mixed>
	 */
	public function filter_render_block_context_social_on_player_profile( array $context, array $parsed_block, $parent_block ): array {
		unset( $parent_block );

		static $cached_positive_profile_owner_id = null;

		$name = (string) ( $parsed_block['blockName'] ?? '' );

		$feed_blocks            = array(
			'clanbite-social/social-feed',
			'clanbite-social/social-composer',
		);
		$profile_context_blocks = array(
			'clanbite-social/player-friends-count',
			'clanbite-social/player-post-count',
			'clanbite-social/player-add-friend',
		);

		if ( ! in_array( $name, array_merge( $feed_blocks, $profile_context_blocks ), true ) ) {
			return $context;
		}

		$attrs = $parsed_block['attrs'] ?? array();
		if ( ! is_array( $attrs ) ) {
			$attrs = array();
		}

		if ( in_array( $name, $feed_blocks, true ) ) {
			$feed = $attrs['feedContext'] ?? 'home';
			$feed = is_string( $feed ) ? $feed : 'home';
			if ( 'profile' !== $feed ) {
				return $context;
			}
		}

		if ( ! empty( $context['clanbite/playerId'] ) && (int) $context['clanbite/playerId'] > 0 ) {
			return $context;
		}

		$profile_owner_id = 0;
		if ( null !== $cached_positive_profile_owner_id && $cached_positive_profile_owner_id > 0 ) {
			$profile_owner_id = (int) $cached_positive_profile_owner_id;
		} else {
			$profile_owner_id = function_exists( 'clanbite_player_profile_context_user_id' )
				? (int) clanbite_player_profile_context_user_id()
				: 0;
			if ( $profile_owner_id > 0 ) {
				$cached_positive_profile_owner_id = $profile_owner_id;
			}
		}

		if ( $profile_owner_id <= 0 ) {
			return $context;
		}

		$context['clanbite/playerId'] = $profile_owner_id;

		return $context;
	}

	/**
	 * Request path after the home URL path (no leading/trailing slashes).
	 *
	 * @return string
	 */
	protected function get_canonical_request_path(): string {
		return clanbite_get_canonical_request_path();
	}

	/**
	 * Whether the requested address is a player page that is closed because profiles are off.
	 *
	 * Closed: the directory, every profile overview and every profile tab, except the tool tabs for signed-in players
	 * (notifications and events, which apply their own permission rules). Account settings are never closed.
	 *
	 * @since 1.9.0
	 *
	 * @return bool
	 */
	public function is_closed_player_route(): bool {
		if ( \clanbite_players_profiles_enabled() ) {
			return false;
		}
		$path = \clanbite_players_route_path( $this->get_canonical_request_path() );
		if ( 1 !== preg_match( '#^players(?:/|$)#', $path ) || 1 === preg_match( '#^players/settings(?:/|$)#', $path ) ) {
			return false;
		}
		if ( 1 !== preg_match( '#^players/(?!page(?:/|$))[^/]+/([^/]+)/?$#', $path, $m ) || ! is_user_logged_in() ) {
			return true;
		}

		/**
		 * Filter the profile tabs signed-in players can still open while profiles are off. Only list tabs that are tools with their
		 * own permission checks, never ones that show a player's profile.
		 *
		 * @since 1.9.0
		 *
		 * @param array<int, string> $tabs Tab slugs.
		 */
		$tools = (array) apply_filters( 'clanbite_players_tabs_without_profiles', array( 'notifications', 'events' ) );

		return ! in_array( sanitize_key( $m[1] ), $tools, true );
	}

	/**
	 * With profiles off, send a player who opens their own profile to their account settings.
	 *
	 * @since 1.9.0
	 *
	 * @return void
	 */
	public function maybe_redirect_closed_profile(): void {
		if ( \clanbite_players_profiles_enabled() || ! is_user_logged_in() ) {
			return;
		}
		$path = \clanbite_players_route_path( $this->get_canonical_request_path() );
		$own  = 'players/' . wp_get_current_user()->user_nicename;
		if ( $path === $own || $path === $own . '/' ) {
			wp_safe_redirect( \clanbite_players_url( 'settings/' ), 302 );
			exit;
		}
	}

	/**
	 * After the player address slug changed, send visitors from an address that used an earlier slug to the same place under the
	 * current one. Only when nothing else lives there now.
	 *
	 * @since 1.9.0
	 *
	 * @return void
	 */
	public function maybe_redirect_old_player_address(): void {
		\clanbite_url_slug_redirect_old( 'players', \clanbite_players_get_slug() );
	}

	/**
	 * When the player address slug changes: rebuild the permalinks on the next request and remember the old slug.
	 *
	 * @since 1.9.0
	 *
	 * @param mixed $old_value Option before.
	 * @param mixed $value     Option after.
	 * @return void
	 */
	public static function on_settings_saved( $old_value, $value ): void {
		$slug_of = static function ( $settings ): string {
			$slug = is_array( $settings ) ? (string) ( $settings['player_url_slug'] ?? '' ) : '';

			return '' === $slug ? \CLANBITE_PLAYERS_DEFAULT_SLUG : $slug;
		};
		\clanbite_url_slug_changed( 'players', $slug_of( $old_value ), $slug_of( $value ) );
	}

	/**
	 * Remove query vars that would resolve to a post/page and conflict with virtual player routes.
	 *
	 * @param array<string, mixed> $query_vars Query variables.
	 * @return array<string, mixed>
	 */
	protected function strip_conflicting_query_vars_for_players_virtual_routes( array $query_vars ): array {
		foreach ( array( 'pagename', 'name', 'page_id', 'p', 'attachment', 'attachment_id', 'year', 'monthnum', 'day', 'feed', 'post_type', 'error', 'clanbite_team' ) as $key ) {
			unset( $query_vars[ $key ] );
		}

		return $query_vars;
	}

	/**
	 * Recover /players/ directory query vars when rewrite rules are stale.
	 *
	 * @param array<string, mixed> $query_vars Query variables.
	 * @return array<string, mixed>
	 */
	public function filter_request_for_players_virtual_routes( array $query_vars ): array {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $query_vars;
		}

		if ( $this->is_closed_player_route() ) {
			return array( 'error' => '404' );
		}

		if ( ! empty( $query_vars['clanbite_players_directory'] ) ) {
			return $query_vars;
		}

		$path = \clanbite_players_route_path( $this->get_canonical_request_path() );
		if ( '' === $path ) {
			return $query_vars;
		}

		if ( 'players' === $path ) {
			$query_vars['clanbite_players_directory'] = '1';

			return $this->strip_conflicting_query_vars_for_players_virtual_routes( $query_vars );
		}

		if ( preg_match( '#^players/page/([0-9]+)/?$#', $path, $m ) ) {
			$query_vars['clanbite_players_directory'] = '1';
			$query_vars['paged']                      = max( 1, (int) $m[1] );

			return $this->strip_conflicting_query_vars_for_players_virtual_routes( $query_vars );
		}

		if ( str_starts_with( $path, 'players/settings' ) || 'players/settings' === $path ) {
			return $query_vars;
		}

		// Profile routes when rewrites are stale or a page/CPT stole the query (force author archive).
		if ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/page/([0-9]+)/?$#', $path, $m ) ) {
			$query_vars['author_name'] = $m[1];
			$query_vars['paged']       = max( 1, (int) $m[2] );
			unset( $query_vars['clanbite_player_subpage'] );

			return $this->strip_conflicting_query_vars_for_players_virtual_routes( $query_vars );
		}

		if ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/([^/]+)/?$#', $path, $m ) ) {
			$query_vars['author_name']             = $m[1];
			$query_vars['clanbite_player_subpage'] = $m[2];

			return $this->strip_conflicting_query_vars_for_players_virtual_routes( $query_vars );
		}

		if ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/?$#', $path, $m ) ) {
			$query_vars['author_name'] = $m[1];
			unset( $query_vars['clanbite_player_subpage'] );

			return $this->strip_conflicting_query_vars_for_players_virtual_routes( $query_vars );
		}

		return $query_vars;
	}

	/**
	 * Clear query vars that would resolve to a singular post/page instead of a player author archive.
	 *
	 * @param \WP_Query $query Main query.
	 * @return void
	 */
	protected function scrub_main_query_conflicting_vars_for_player_routes( \WP_Query $query ): void {
		$query->set( 'pagename', '' );
		$query->set( 'name', '' );
		$query->set( 'page_id', 0 );
		$query->set( 'p', 0 );
		$query->set( 'attachment', '' );
		$query->set( 'attachment_id', 0 );
		$query->set( 'year', '' );
		$query->set( 'monthnum', 0 );
		$query->set( 'day', 0 );
		$query->set( 'feed', '' );
		$query->set( 'post_type', '' );
		$query->set( 'error', '' );
		$query->set( 'clanbite_team', '' );
	}

	/**
	 * Force the main query to treat `/players/{nicename}/` as an author archive when a page/CPT stole early parsing.
	 *
	 * Runs on `pre_get_posts` so WordPress re-parses query flags after vars are normalized.
	 *
	 * @param \WP_Query $query Query instance.
	 * @return void
	 */
	public function pre_get_posts_force_player_author_archive( \WP_Query $query ): void {
		if ( ! is_admin() && $this->is_closed_player_route() ) {
			return;
		}

		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( ! $query->is_main_query() ) {
			return;
		}

		if ( (int) $query->get( 'clanbite_players_directory' ) ) {
			return;
		}

		if ( (int) $query->get( 'players_settings' ) ) {
			return;
		}

		$path = \clanbite_players_route_path( $this->get_canonical_request_path() );
		if ( '' === $path ) {
			return;
		}

		if ( 'players' === $path || preg_match( '#^players/page/[0-9]+/?$#', $path ) ) {
			return;
		}

		if ( str_starts_with( $path, 'players/settings' ) || 'players/settings' === $path ) {
			return;
		}

		if ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/page/([0-9]+)/?$#', $path, $m ) ) {
			$query->set( 'author_name', $m[1] );
			$query->set( 'paged', max( 1, (int) $m[2] ) );
			$query->set( 'clanbite_player_subpage', '' );
			$this->scrub_main_query_conflicting_vars_for_player_routes( $query );
			return;
		}

		if ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/([^/]+)/?$#', $path, $m ) ) {
			$query->set( 'author_name', $m[1] );
			$query->set( 'clanbite_player_subpage', $m[2] );
			$query->set( 'paged', 0 );
			$this->scrub_main_query_conflicting_vars_for_player_routes( $query );
			return;
		}

		if ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/?$#', $path, $m ) ) {
			$query->set( 'author_name', $m[1] );
			$query->set( 'clanbite_player_subpage', '' );
			$query->set( 'paged', 0 );
			$this->scrub_main_query_conflicting_vars_for_player_routes( $query );
		}
	}

	/**
	 * Whether a registered player subpage has a dedicated front template (`player-{slug}.php`).
	 *
	 * @param string $slug Sanitized subpage slug.
	 * @return bool
	 */
	protected function player_subpage_has_dedicated_template( string $slug ): bool {
		if ( '' === $slug ) {
			return false;
		}

		if ( function_exists( '\clanbite_get_player_subpage' ) ) {
			$config = \clanbite_get_player_subpage( $slug );
			if ( null === $config ) {
				return false;
			}
		}

		$candidates = array(
			"players/player-{$slug}.php",
			"player-{$slug}.php",
			"players/subpage-{$slug}.php",
			"subpage-{$slug}.php",
		);

		if ( locate_template( $candidates ) ) {
			return true;
		}

		$plugin = clanbite()->path . "templates/players/player-{$slug}.php";

		return is_readable( $plugin ) || ! empty( $config['default_blocks'] );
	}

	/**
	 * Whether the front request should use the default player profile block template (overview).
	 *
	 * Subpages with a dedicated template (e.g. notifications) use {@see maybe_load_player_subpage_template()} instead.
	 *
	 * @return bool
	 */
	protected function should_use_player_profile_template(): bool {
		if ( ! is_author() ) {
			return false;
		}

		$sub = sanitize_key( (string) get_query_var( 'clanbite_player_subpage' ) );
		if ( '' !== $sub && $this->player_subpage_has_dedicated_template( $sub ) ) {
			return false;
		}

		$path = \clanbite_players_route_path( $this->get_canonical_request_path() );
		return '' === $path || (bool) preg_match( '#^players/(?!settings(?:/|$))#', $path );
	}

	/**
	 * Normalize main query flags for the virtual players directory.
	 *
	 * @param \WP_Query $query Main query.
	 * @return void
	 */
	public function parse_query_for_players_directory( \WP_Query $query ): void {
		if ( ! $query->is_main_query() ) {
			return;
		}

		if ( ! (int) $query->get( 'clanbite_players_directory' ) ) {
			return;
		}

		$query->is_home              = false;
		$query->is_front_page        = false;
		$query->is_posts_page        = false;
		$query->is_page              = false;
		$query->is_singular          = false;
		$query->is_single            = false;
		$query->is_archive           = false;
		$query->is_post_type_archive = false;
		$query->is_category          = false;
		$query->is_tag               = false;
		$query->is_author            = false;
		$query->is_date              = false;
		$query->is_404               = false;
	}

	/**
	 * Skip SQL for the players directory virtual route.
	 *
	 * @param mixed     $posts Posts or null.
	 * @param \WP_Query $query Query object.
	 * @return mixed
	 */
	public function posts_pre_query_players_directory( $posts, \WP_Query $query ) {
		if ( ! $query->is_main_query() ) {
			return $posts;
		}

		if ( (int) $query->get( 'clanbite_players_directory' ) ) {
			$query->found_posts   = 0;
			$query->max_num_pages = 0;
			return array();
		}

		return $posts;
	}

	/**
	 * If /players/ was still a 404, recover before templates load.
	 *
	 * @return void
	 */
	public function maybe_fix_players_directory_404(): void {
		if ( ! is_admin() && $this->is_closed_player_route() ) {
			return;
		}

		if ( ! is_404() ) {
			return;
		}

		$path = \clanbite_players_route_path( $this->get_canonical_request_path() );
		if ( 'players' !== $path && ! preg_match( '#^players/page/[0-9]+/?$#', $path ) ) {
			return;
		}

		global $wp_query;

		status_header( 200 );
		nocache_headers();
		$wp_query->is_404               = false;
		$wp_query->is_home              = false;
		$wp_query->is_front_page        = false;
		$wp_query->is_posts_page        = false;
		$wp_query->is_page              = false;
		$wp_query->is_singular          = false;
		$wp_query->is_single            = false;
		$wp_query->is_archive           = false;
		$wp_query->is_post_type_archive = false;
		$wp_query->found_posts          = 0;
		$wp_query->max_num_pages        = 0;
		$wp_query->posts                = array();

		set_query_var( 'clanbite_players_directory', '1' );
		if ( preg_match( '#^players/page/([0-9]+)/?$#', $path, $m ) ) {
			set_query_var( 'paged', max( 1, (int) $m[1] ) );
		}
	}

	/**
	 * Force the main query to an author archive for a resolved player (shared 404 + stolen-query recovery).
	 *
	 * @param \WP_User $user    Player user.
	 * @param int      $paged   Author archive page (1 = first page).
	 * @param string   $subpage Optional virtual subpage slug (empty string if none).
	 * @param bool     $recover_404 When true, send 200 and no-cache headers (404 recovery).
	 * @return void
	 */
	protected function hydrate_main_query_as_player_profile( \WP_User $user, int $paged, string $subpage, bool $recover_404 = false ): void {
		if ( $recover_404 ) {
			status_header( 200 );
			nocache_headers();
		}

		global $wp_query;

		$wp_query->is_404               = false;
		$wp_query->is_home              = false;
		$wp_query->is_front_page        = false;
		$wp_query->is_posts_page        = false;
		$wp_query->is_page              = false;
		$wp_query->is_singular          = false;
		$wp_query->is_single            = false;
		$wp_query->is_category          = false;
		$wp_query->is_tag               = false;
		$wp_query->is_date              = false;
		$wp_query->is_post_type_archive = false;
		$wp_query->is_attachment        = false;
		$wp_query->is_author            = true;
		$wp_query->is_archive           = true;
		$wp_query->queried_object       = $user;
		$wp_query->queried_object_id    = (int) $user->ID;
		$wp_query->posts                = array();
		$wp_query->post_count           = 0;
		$wp_query->found_posts          = 0;
		$wp_query->max_num_pages        = 0;

		set_query_var( 'author_name', $user->user_nicename );
		if ( $paged > 1 ) {
			set_query_var( 'paged', $paged );
		} else {
			set_query_var( 'paged', 0 );
		}
		if ( '' !== $subpage ) {
			set_query_var( 'clanbite_player_subpage', $subpage );
		} else {
			set_query_var( 'clanbite_player_subpage', '' );
		}
	}

	/**
	 * When a hierarchical Page (or other singular) steals `/players/{nicename}/`, fix flags before the template loader.
	 *
	 * Core evaluates `is_page` / `is_singular` before `is_author` in {@see wp-includes/template-loader.php}, so a wrong
	 * main query never reaches author templates. Teams avoid this by using the `clanbite_team` post type.
	 *
	 * @return void
	 */
	public function maybe_normalize_player_profile_stolen_query(): void {
		if ( ! is_admin() && $this->is_closed_player_route() ) {
			return;
		}

		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( is_404() ) {
			return;
		}

		if ( (int) get_query_var( 'clanbite_players_directory' ) || get_query_var( 'players_settings' ) ) {
			return;
		}

		$path = \clanbite_players_route_path( $this->get_canonical_request_path() );
		if ( '' === $path || 'players' === $path || preg_match( '#^players/page/[0-9]+/?$#', $path ) ) {
			return;
		}

		if ( str_starts_with( $path, 'players/settings' ) || 'players/settings' === $path ) {
			return;
		}

		$nicename = '';
		$paged    = 0;
		$subpage  = '';

		if ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/page/([0-9]+)/?$#', $path, $m ) ) {
			$nicename = $m[1];
			$paged    = max( 1, (int) $m[2] );
		} elseif ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/([^/]+)/?$#', $path, $m ) ) {
			$nicename = $m[1];
			$subpage  = $m[2];
		} elseif ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/?$#', $path, $m ) ) {
			$nicename = $m[1];
		} else {
			return;
		}

		$user = get_user_by( 'slug', $nicename );
		if ( ! $user instanceof \WP_User ) {
			return;
		}

		if ( is_author() && (int) get_queried_object_id() === (int) $user->ID ) {
			return;
		}

		$this->hydrate_main_query_as_player_profile( $user, $paged, $subpage, false );
	}

	/**
	 * If /players/{nicename}/ is still 404, recover before templates load (rewrite / query conflict edge cases).
	 *
	 * @return void
	 */
	public function maybe_fix_players_profile_404(): void {
		if ( ! is_admin() && $this->is_closed_player_route() ) {
			return;
		}

		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( ! is_404() ) {
			return;
		}

		$path = \clanbite_players_route_path( $this->get_canonical_request_path() );
		if ( '' === $path || 'players' === $path || preg_match( '#^players/page/[0-9]+/?$#', $path ) ) {
			return;
		}

		$nicename = '';
		$paged    = 0;
		$subpage  = '';

		if ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/page/([0-9]+)/?$#', $path, $m ) ) {
			$nicename = $m[1];
			$paged    = max( 1, (int) $m[2] );
		} elseif ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/([^/]+)/?$#', $path, $m ) ) {
			$nicename = $m[1];
			$subpage  = $m[2];
		} elseif ( preg_match( '#^players/(?!settings(?:/|$))([^/]+)/?$#', $path, $m ) ) {
			$nicename = $m[1];
		} else {
			return;
		}

		$user = get_user_by( 'slug', $nicename );
		if ( ! $user instanceof \WP_User ) {
			return;
		}

		$this->hydrate_main_query_as_player_profile( $user, $paged, $subpage, true );
	}

	/**
	 * Load the plugin players directory template (FSE or classic).
	 *
	 * @param string $template Default template path.
	 * @return string
	 */
	public function maybe_load_players_directory_template( string $template ): string {
		if ( ! (int) get_query_var( 'clanbite_players_directory' ) ) {
			return $template;
		}

		$templates = array( 'players/players-directory.php', 'players-directory.php' );
		$located   = locate_template( $templates );

		$resolved = clanbite_locate_block_or_plugin_template(
			$located,
			clanbite()->path . 'templates/players/players-directory.php',
			'players-directory',
			$templates
		);

		/**
		 * Filters the resolved template path for the players directory.
		 *
		 * @param string $path               Resolved template path.
		 * @param string $located_theme_path Template path found in the active theme, if any.
		 */
		$resolved = (string) apply_filters(
			'clanbite_load_players_directory_template',
			$resolved,
			$located
		);

		return '' !== $resolved ? $resolved : $template;
	}

	/**
	 * Register shortcode used by the players directory block template.
	 *
	 * @return void
	 */
	public function register_players_directory_shortcode(): void {
		add_shortcode( 'clanbite_players_directory', array( $this, 'render_players_directory_shortcode' ) );
	}

	/**
	 * Renders a simple paginated list of users linked to /players/{nicename}/.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes (unused).
	 * @return string
	 */
	public function render_players_directory_shortcode( $atts = array() ): string {
		if ( ! \clanbite_players_profiles_enabled() ) {
			return '';
		}

		/**
		 * Filters the page size of the players directory shortcode.
		 *
		 * @param int $per_page Users per page (default 20).
		 */
		$per_page = (int) apply_filters( 'clanbite_players_directory_per_page', 20 );
		$per_page = max( 1, min( 100, $per_page ) );

		$paged = max( 1, (int) get_query_var( 'paged' ) );
		if ( $paged < 1 ) {
			$paged = 1;
		}

		$offset = ( $paged - 1 ) * $per_page;

		$user_query = new \WP_User_Query(
			array(
				'orderby'     => 'display_name',
				'order'       => 'ASC',
				'number'      => $per_page,
				'offset'      => $offset,
				'count_total' => true,
				'fields'      => 'all',
			)
		);

		$users = $user_query->get_results();
		$total = (int) $user_query->get_total();
		$pages = $per_page > 0 ? (int) ceil( $total / $per_page ) : 1;

		ob_start();

		echo '<div class="clanbite-players-directory">';

		if ( empty( $users ) ) {
			echo wp_kses(
				clanbite_render_empty_state(
					__( 'No players found.', 'clanbite' ),
					array(
						'context' => 'players',
						'class'   => 'clanbite-players-directory__empty',
					)
				),
				array( 'p' => array( 'class' => true ) )
			);
		} else {
			$this->enqueue_players_directory_style();
			echo '<ul class="clanbite-players-directory__list">';
			foreach ( $users as $user ) {
				if ( ! $user instanceof \WP_User ) {
					continue;
				}
				echo '<li class="clanbite-players-directory__item">' . $this->render_players_directory_card( $user ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block output and escaped fallback.
			}
			echo '</ul>';
		}

		if ( $pages > 1 ) {
			$base   = \clanbite_players_url( 'page/%#%/' );
			$paging = paginate_links(
				array(
					'base'      => $base,
					'format'    => '',
					'current'   => $paged,
					'total'     => max( 1, $pages ),
					'type'      => 'list',
					'prev_text' => __( 'Previous', 'clanbite' ),
					'next_text' => __( 'Next', 'clanbite' ),
				)
			);
			if ( is_string( $paging ) && '' !== $paging ) {
				echo '<nav class="clanbite-players-directory__pagination" aria-label="' . esc_attr__( 'Players list pagination', 'clanbite' ) . '">' . wp_kses_post( $paging ) . '</nav>';
			}
		}

		echo '</div>';

		// A shortcode block runs wpautop() over this output, which would add paragraphs and line breaks inside the cards.
		return (string) preg_replace( '/>\s+</', '><', str_replace( array( "\r", "\n", "\t" ), ' ', (string) ob_get_clean() ) );
	}

	/**
	 * Load the directory's card styles.
	 *
	 * @return void
	 */
	private function enqueue_players_directory_style(): void {
		$file = clanbite()->path . 'assets/dist/css/clanbite-players-directory.css';
		wp_enqueue_style(
			'clanbite-players-directory',
			clanbite()->url . 'assets/dist/css/clanbite-players-directory.css',
			wp_style_is( 'clanbite-tokens', 'registered' ) ? array( 'clanbite-tokens' ) : array(),
			is_readable( $file ) ? (string) filemtime( $file ) : \Kernowdev\Clanbite\Main::VERSION
		);
	}

	/**
	 * One player's card in the directory, built from the same player blocks as the cards on team pages.
	 *
	 * @param \WP_User $user Player.
	 * @return string Card HTML.
	 */
	private function render_players_directory_card( \WP_User $user ): string {
		static $template = null;
		if ( null === $template ) {
			$file     = clanbite()->path . 'templates/players/parts/player-directory-card.html';
			$template = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
		}

		/**
		 * Filters the block markup of one card in the player directory. Player blocks inside it show the card's player. Return an
		 * empty string to list names only.
		 *
		 * @since 1.9.0
		 *
		 * @param string $markup  Block markup.
		 * @param int    $user_id Player.
		 */
		$markup = (string) apply_filters( 'clanbite_players_directory_card_markup', $template, (int) $user->ID );

		$html = '';
		foreach ( parse_blocks( $markup ) as $parsed ) {
			if ( empty( $parsed['blockName'] ) ) {
				continue;
			}
			$html .= ( new \WP_Block( $parsed, array( 'clanbite/playerId' => (int) $user->ID ) ) )->render();
		}

		if ( '' === trim( $html ) ) {
			$url  = \clanbite_get_player_profile_url( (int) $user->ID );
			$html = '<div class="clanbite-players-directory__body"><a href="' . esc_url( $url ) . '">' . esc_html( \clanbite_get_player_name( $user, array( 'context' => 'directory' ) ) ) . '</a></div>';
		}

		return $html;
	}

	/**
	 * Redirect invalid or inaccessible player subpages to the profile root.
	 *
	 * The root URL (/players/{username}/) is the default profile view.
	 * Redirects when the slug is unknown or when the current viewer may not view that tab (owner-only by default).
	 *
	 * @return void
	 */
	public function maybe_canonicalize_player_profile_subpage(): void {
		if ( ! is_author() ) {
			return;
		}

		$requested = sanitize_key( (string) get_query_var( 'clanbite_player_subpage' ) );

		// No subpage requested - this is the profile root, which is valid.
		if ( empty( $requested ) ) {
			return;
		}

		$user = get_queried_object();
		if ( ! $user instanceof \WP_User ) {
			return;
		}

		$subpages = function_exists( '\clanbite_get_player_subpages' ) ? \clanbite_get_player_subpages() : array();

		// Unknown subpage slug — redirect to profile root.
		if ( ! isset( $subpages[ $requested ] ) ) {
			$url = trailingslashit( \clanbite_players_url( $user->user_nicename ) );
			wp_safe_redirect( $url, 301 );
			exit;
		}

		$visible = function_exists( '\clanbite_profile_subpages_visible_for_nav' )
			? \clanbite_profile_subpages_visible_for_nav( 'player', (int) $user->ID, $subpages )
			: array();

		if ( isset( $visible[ $requested ] ) ) {
			return;
		}

		$url = trailingslashit( \clanbite_players_url( $user->user_nicename ) );
		wp_safe_redirect( $url, 302 );
		exit;
	}

	/**
	 * Point the Site Editor admin-bar link at Clanbite plugin templates, not the theme fallback (e.g. Archive).
	 *
	 * Block themes set the global `$_wp_current_template_id` during template resolution. Author archives often
	 * resolve to `archive` while we render `clanbite//players-player-profile` via `template_include`.
	 *
	 * @return void
	 */
	public function set_plugin_block_template_id_for_site_editor(): void {
		if ( is_admin() || ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
			return;
		}

		$path                 = $this->get_canonical_request_path();
		$is_players_directory = (int) get_query_var( 'clanbite_players_directory' )
			|| 'players' === $path
			|| ( '' !== $path && preg_match( '#^players/page/[0-9]+/?$#', $path ) );

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core global index `$_wp_current_template_id`; must match WordPress internals.
		if ( $is_players_directory ) {
			$GLOBALS['_wp_current_template_id'] = 'clanbite//players-directory';
		} elseif ( get_query_var( 'players_settings' ) ) {
			$GLOBALS['_wp_current_template_id'] = 'clanbite//player-settings';
		} else {
			$sub = sanitize_key( (string) get_query_var( 'clanbite_player_subpage' ) );
			if ( '' !== $sub && is_author() && $this->player_subpage_has_dedicated_template( $sub ) ) {
				$GLOBALS['_wp_current_template_id'] = 'clanbite//player-' . $sub;
			} elseif ( $this->should_use_player_profile_template() ) {
				$GLOBALS['_wp_current_template_id'] = 'clanbite//players-player-profile';
			}
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
	}

	/**
	 * Prefer the plugin `players-directory` block template when resolving that slug (e.g. Site Editor preview).
	 *
	 * @param \WP_Block_Template[] $query_result  Block templates.
	 * @param array<string, mixed> $query         Query args.
	 * @param string               $template_type Template type.
	 * @return \WP_Block_Template[]
	 */
	public function prefer_plugin_players_directory_block_template( $query_result, $query, $template_type ) {
		if ( 'wp_template' !== $template_type || empty( $query['slug__in'] ) || ! in_array( 'players-directory', $query['slug__in'], true ) ) {
			return $query_result;
		}

		if ( ! is_array( $query_result ) ) {
			return $query_result;
		}

		$filtered = array();
		foreach ( $query_result as $t ) {
			if ( ! $t instanceof \WP_Block_Template ) {
				continue;
			}
			if ( 'players-directory' !== $t->slug ) {
				$filtered[] = $t;
				continue;
			}
			if ( ! empty( $t->is_custom ) ) {
				$filtered[] = $t;
				continue;
			}
			if ( isset( $t->id ) && 'clanbite//players-directory' === $t->id ) {
				$filtered[] = $t;
			}
		}

		foreach ( $filtered as $t ) {
			if ( $t instanceof \WP_Block_Template && 'players-directory' === $t->slug ) {
				return $filtered;
			}
		}

		$plugin = \get_block_template( 'clanbite//players-directory' );
		if ( $plugin instanceof \WP_Block_Template ) {
			$filtered[] = $plugin;
		}

		return $filtered;
	}

	/**
	 * Prefer the plugin `players-player-profile` block template when resolving that slug (matches {@see register_block_template} id).
	 *
	 * @param \WP_Block_Template[] $query_result  Block templates.
	 * @param array<string, mixed> $query         Query args.
	 * @param string               $template_type Template type.
	 * @return \WP_Block_Template[]
	 */
	public function prefer_plugin_players_player_profile_block_template( $query_result, $query, $template_type ) {
		if ( 'wp_template' !== $template_type || empty( $query['slug__in'] ) || ! in_array( 'players-player-profile', $query['slug__in'], true ) ) {
			return $query_result;
		}

		if ( ! is_author() ) {
			return $query_result;
		}

		if ( ! is_array( $query_result ) ) {
			return $query_result;
		}

		$filtered = array();
		foreach ( $query_result as $t ) {
			if ( ! $t instanceof \WP_Block_Template ) {
				continue;
			}
			if ( 'players-player-profile' !== $t->slug ) {
				$filtered[] = $t;
				continue;
			}
			if ( ! empty( $t->is_custom ) ) {
				$filtered[] = $t;
				continue;
			}
			if ( isset( $t->id ) && 'clanbite//players-player-profile' === $t->id ) {
				$filtered[] = $t;
			}
		}

		foreach ( $filtered as $t ) {
			if ( $t instanceof \WP_Block_Template && 'players-player-profile' === $t->slug ) {
				return $filtered;
			}
		}

		$plugin = \get_block_template( 'clanbite//players-player-profile' );
		if ( $plugin instanceof \WP_Block_Template ) {
			$filtered[] = $plugin;
		}

		return $filtered;
	}

	/**
	 * Prefer the plugin `player-{subpage}` block template when resolving that slug on a matching author sub-route.
	 *
	 * @param \WP_Block_Template[] $query_result  Block templates.
	 * @param array<string, mixed> $query         Query args.
	 * @param string               $template_type Template type.
	 * @return \WP_Block_Template[]
	 */
	public function prefer_plugin_player_subpage_block_template( $query_result, $query, $template_type ) {
		if ( 'wp_template' !== $template_type || empty( $query['slug__in'] ) || ! is_author() ) {
			return $query_result;
		}

		$sub = sanitize_key( (string) get_query_var( 'clanbite_player_subpage' ) );
		if ( '' === $sub || ! $this->player_subpage_has_dedicated_template( $sub ) ) {
			return $query_result;
		}

		$slug = 'player-' . $sub;
		if ( ! in_array( $slug, $query['slug__in'], true ) ) {
			return $query_result;
		}

		if ( ! is_array( $query_result ) ) {
			return $query_result;
		}

		$plugin_id = 'clanbite//' . $slug;

		$filtered = array();
		foreach ( $query_result as $t ) {
			if ( ! $t instanceof \WP_Block_Template ) {
				continue;
			}
			if ( $slug !== $t->slug ) {
				$filtered[] = $t;
				continue;
			}
			if ( ! empty( $t->is_custom ) ) {
				$filtered[] = $t;
				continue;
			}
			if ( isset( $t->id ) && $plugin_id === $t->id ) {
				$filtered[] = $t;
			}
		}

		foreach ( $filtered as $t ) {
			if ( $t instanceof \WP_Block_Template && $slug === $t->slug ) {
				return $filtered;
			}
		}

		$plugin = \get_block_template( $plugin_id );
		if ( $plugin instanceof \WP_Block_Template ) {
			$filtered[] = $plugin;
		}

		return $filtered;
	}

	/**
	 * Load a dedicated template for registered player subpages (e.g. `player-notifications.php`).
	 *
	 * @param string $template Resolved template path.
	 * @return string
	 */
	public function maybe_load_player_subpage_template( string $template ): string {
		if ( ! is_author() ) {
			return $template;
		}

		$sub = sanitize_key( (string) get_query_var( 'clanbite_player_subpage' ) );
		if ( '' === $sub || ! $this->player_subpage_has_dedicated_template( $sub ) ) {
			return $template;
		}

		$candidates = array(
			"players/player-{$sub}.php",
			"player-{$sub}.php",
			"players/subpage-{$sub}.php",
			"subpage-{$sub}.php",
		);

		$located         = locate_template( $candidates );
		$plugin_template = clanbite()->path . "templates/players/player-{$sub}.php";
		if ( ! is_readable( $plugin_template ) ) {
			// A tab that brings its own blocks (see inc/profile-tabs.php).
			$tab = clanbite_get_player_subpage( $sub );
			if ( ! empty( $tab['default_blocks'] ) ) {
				$plugin_template = clanbite()->path . 'templates/players/player-tab.php';
			}
		}

		if ( ! $located && ! is_readable( $plugin_template ) ) {
			return $template;
		}

		$slug      = 'player-' . $sub;
		$hierarchy = array( "{$slug}.php", 'index.php' );

		$found = clanbite_locate_block_or_plugin_template( $located, $plugin_template, $slug, $hierarchy );

		/**
		 * Filter the resolved player subpage template path.
		 *
		 * @param string $resolved Resolved path (may be empty).
		 * @param string $sub      Subpage slug.
		 * @param string $located  Theme or plugin PHP path.
		 */
		$found = (string) apply_filters( 'clanbite_load_player_subpage_template', $found, $sub, $located );

		return '' !== $found ? $found : $template;
	}

	/**
	 * Prefer the Clanbite player profile template for player author archives.
	 *
	 * @param string $template Resolved template path.
	 * @return string
	 */
	public function maybe_load_player_profile_template( string $template ): string {
		if ( ! $this->should_use_player_profile_template() ) {
			return $template;
		}

		$templates = array(
			'players-player-profile.php',
			'players/player-profile.php',
			'player-profile.php',
		);
		$located   = locate_template( $templates );

		$found = clanbite_locate_block_or_plugin_template(
			$located,
			clanbite()->path . 'templates/players/player-profile.php',
			'players-player-profile',
			$templates
		);

		return $found ? $found : $template;
	}

	/**
	 * Resolve nav/panel slugs from query vars to registered settings sections.
	 *
	 * @return array{0: string, 1: string} Nav key and panel sub-key (may be empty if nothing registered).
	 */
	public function get_resolved_player_settings_route(): array {
		$nav   = sanitize_key( (string) get_query_var( 'players_settings_nav' ) );
		$panel = sanitize_key( (string) get_query_var( 'players_settings_panel' ) );

		/**
		 * Filters the top-level player settings navigation.
		 *
		 * Add entries keyed by slug, each with `label` and `description`.
		 *
		 * @param array<string, array<string, string>> $items Navigation items.
		 */
		$nav_items = (array) apply_filters( 'clanbite_players_settings_nav_items', array() );
		if ( empty( $nav_items ) ) {
			return array( '', '' );
		}

		if ( $nav && ! isset( $nav_items[ $nav ] ) ) {
			$nav   = '';
			$panel = '';
		}

		if ( $nav && $panel ) {
			/**
			 * Filters the sub-navigation of one player settings section.
			 *
			 * The dynamic portion is the top-level navigation slug (for example `profile`, `account`).
			 *
			 * @param array<string, array<string, string>> $items Sub-navigation items keyed by slug (`label`, `description`).
			 */
			$sub = (array) apply_filters( "clanbite_players_settings_nav_{$nav}_sub_items", array() );
			if ( ! isset( $sub[ $panel ] ) ) {
				$panel = '';
			}
		}

		if ( $nav && ! $panel ) {
			$sub   = (array) apply_filters( "clanbite_players_settings_nav_{$nav}_sub_items", array() );
			$panel = (string) array_key_first( $sub );
		}

		if ( ! $nav || ! $panel ) {
			$nav   = (string) array_key_first( $nav_items );
			$sub   = (array) apply_filters( "clanbite_players_settings_nav_{$nav}_sub_items", array() );
			$panel = (string) array_key_first( $sub );
		}

		return array( $nav, $panel );
	}

	/**
	 * Redirect single-segment settings URLs to /players/settings/{nav}/{first-panel}/.
	 *
	 * @return void
	 */
	public function maybe_canonicalize_player_settings_url(): void {
		if ( ! get_query_var( 'players_settings' ) ) {
			return;
		}

		$nav_in   = sanitize_key( (string) get_query_var( 'players_settings_nav' ) );
		$panel_in = sanitize_key( (string) get_query_var( 'players_settings_panel' ) );

		list( $canonical_nav, $canonical_panel ) = $this->get_resolved_player_settings_route();

		if ( ! $canonical_nav || ! $canonical_panel ) {
			return;
		}

		$target = trailingslashit( \clanbite_players_url( "settings/{$canonical_nav}/{$canonical_panel}/" ) );

		// /players/settings/ — keep as-is (JS defaults to first tab).
		if ( ! $nav_in ) {
			return;
		}

		// /players/settings/{nav}/ → /players/settings/{nav}/{first-panel}/
		if ( $nav_in && ! $panel_in ) {
			wp_safe_redirect( $target, 301 );
			exit;
		}

		// Invalid or outdated slugs in the URL.
		if ( $nav_in !== $canonical_nav || $panel_in !== $canonical_panel ) {
			wp_safe_redirect( $target, 302 );
			exit;
		}
	}

	/**
	 * Name the account settings screen in the browser tab. It is not a real page, so WordPress has no title for it.
	 *
	 * @since 1.9.0
	 *
	 * @param mixed $title Title parts.
	 * @return mixed
	 */
	public function filter_player_settings_title( $title ) {
		if ( is_array( $title ) && get_query_var( 'players_settings' ) ) {
			$title['title'] = __( 'Account settings', 'clanbite' );
			if ( ! isset( $title['site'] ) ) {
				$title['site'] = get_bloginfo( 'name', 'display' );
			}
			unset( $title['tagline'] );
		}

		return $title;
	}

	/**
	 * Load the player settings template when `players_settings` is set; guests are sent to the login screen.
	 *
	 * @param string $template Template path resolved by core.
	 * @return string
	 */
	public function maybe_load_player_settings_template( $template ) {
		if ( ! get_query_var( 'players_settings' ) ) {
			return $template;
		}

		// Redirect to login if user is not logged in.
		if ( ! is_user_logged_in() ) {
			// The settings screen is not a real page, so ask for the requested address: get_permalink() would name some other post.
			$asked = \clanbite_get_canonical_request_path();
			wp_safe_redirect( wp_login_url( home_url( '/' . trailingslashit( $asked ) ) ) ); // Redirect back after login.
			exit;
		}

		// The template hierarchy of the route.
		$templates = array(
			'player-settings.php',
			'index.php',
		);

		// First, search the theme for its own settings template. Never ask for `index.php` here: a classic theme always has one, so it
		// would be chosen (the blog's post list) instead of Clanbite's own screen.
		$located = locate_template( array( 'player-settings.php' ) );

		// Let the block template locator decide whether block templates are supported and this template exists.
		$resolved = clanbite_locate_block_or_plugin_template(
			$located,
			clanbite()->path . 'templates/players/player-settings.php',
			'player-settings',
			$templates
		);

		/**
		 * Filters the template used for the player settings route.
		 *
		 * @param string $template Resolved template path.
		 */
		return apply_filters( 'clanbite_load_player_settings_template', $resolved ? $resolved : $template );
	}

	/**
	 * Register the Players FSE templates (see {@see self::get_profile_templates()}).
	 *
	 * @return void
	 */
	public function register_profile_templates() {
		$this->register_extension_templates( $this->get_profile_templates() );
	}

	/**
	 * Get FSE templates owned by the Players extension.
	 *
	 * @return array<string, array<string, string>>
	 */
	protected function get_profile_templates(): array {
		return array(
			'player-settings'        => array(
				'title' => __( 'Player Settings', 'clanbite' ),
				'path'  => clanbite()->path . 'templates/players/player-settings.html',
			),
			'players-player-profile' => array(
				'title' => __( 'Player Profile', 'clanbite' ),
				'path'  => clanbite()->path . 'templates/players/player-profile.html',
			),
			'players-directory'      => array(
				'title' => __( 'Players Directory', 'clanbite' ),
				'path'  => clanbite()->path . 'templates/players/players-directory.html',
			),
		);
	}

	/**
	 * Register the avatar image sizes used by player profiles.
	 *
	 * There is deliberately no cover size. Covers are shown from the uploaded picture, so they stay sharp on wide and high
	 * resolution screens and the player's chosen position applies to the whole picture.
	 *
	 * @return void
	 */
	public function register_image_sizes() {
		add_image_size( 'clanbite-avatar-large', 512, 512, true );
		add_image_size( 'clanbite-avatar-medium', 256, 256, true );
		add_image_size( 'clanbite-avatar-small', 96, 96, true );
	}

	/**
	 * Register the Players blocks from `build/players` and hook the front-end script enqueue.
	 *
	 * @return void
	 */
	public function register_profile_blocks() {
		$this->register_extension_block_types_from_metadata_collection( 'build/players' );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Whether to print `CLANBITEPLAYERSETTINGS` for this front request.
	 *
	 * Defaults avoid per-request nonce generation and inline script output on pages that
	 * never mount player settings (most cached views).
	 *
	 * @return bool
	 */
	protected function should_enqueue_player_settings_frontend_assets(): bool {
		if ( is_admin() ) {
			return false;
		}

		$enqueue = false;

		if ( (int) get_query_var( 'players_settings' ) ) {
			$enqueue = true;
		} elseif ( (int) get_query_var( 'clanbite_players_directory' ) ) {
			$enqueue = false;
		} elseif ( is_user_logged_in() ) {
			// Author archives include `/players/{nicename}/` after the main query runs on `wp`.
			if ( is_author() ) {
				$enqueue = true;
			} elseif ( is_singular() ) {
				$post = get_queried_object();
				if ( $post instanceof \WP_Post ) {
					$player_blocks = array(
						'clanbite/player-settings',
					);
					foreach ( $player_blocks as $block_name ) {
						if ( has_block( $block_name, $post ) ) {
							$enqueue = true;
							break;
						}
					}
				}
			}
		}

		/**
		 * Whether to enqueue the inline script that defines `CLANBITEPLAYERSETTINGS`.
		 *
		 * Return true if a custom template or block needs REST/ajax nonces outside the
		 * default routes (player settings URL, author profile, or singular posts that
		 * contain the player-settings block).
		 *
		 * @param bool $enqueue Default decision from core heuristics.
		 */
		return (bool) apply_filters( 'clanbite_should_enqueue_player_settings_frontend_assets', $enqueue );
	}

	/**
	 * Register and localize `CLANBITEPLAYERSETTINGS` when {@see self::should_enqueue_player_settings_frontend_assets()} allows it.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		if ( ! $this->should_enqueue_player_settings_frontend_assets() ) {
			return;
		}

		wp_register_script(
			'clanbite-player-settings-localize',
			'',
			array(),
			\Kernowdev\Clanbite\Main::VERSION,
			true
		);

		$config = array(
			'ajax_url'   => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'clanbite_profile_settings_save_action' ),
			'rest_url'   => esc_url_raw( rest_url() ),
			'rest_nonce' => wp_create_nonce( 'wp_rest' ),
		);

		if ( get_query_var( 'players_settings' ) ) {
			list( $settings_nav, $settings_panel ) = $this->get_resolved_player_settings_route();
			$config['settings_url_base']           = trailingslashit( \clanbite_players_url( 'settings' ) );
			$config['settings_initial_nav']        = $settings_nav;
			$config['settings_initial_panel']      = $settings_panel;
		}

		/**
		 * Filters the data localized as `CLANBITEPLAYERSETTINGS` for the player settings front end.
		 *
		 * Keys include `ajax_url`, `nonce`, `rest_url`, `rest_nonce` and, on the settings screen, `settings_url_base`, `settings_initial_nav`, `settings_initial_panel`.
		 *
		 * @param array<string, mixed> $config Localized configuration.
		 */
		wp_localize_script(
			'clanbite-player-settings-localize',
			'CLANBITEPLAYERSETTINGS',
			apply_filters(
				'clanbite_player_settings_frontend_config',
				$config
			)
		);

		wp_enqueue_script( 'clanbite-player-settings-localize' );
	}

	/**
	 * Add the core Profile and Account sections to the player settings navigation.
	 *
	 * @param array<string, array<string, string>> $items Nav items keyed by slug (`label`, `description`).
	 * @return array<string, array<string, string>>
	 */
	public function register_player_settings_nav_items( array $items ) {
		$items['profile'] = array(
			'label'       => __( 'Profile', 'clanbite' ),
			'description' => __( 'Public profile data', 'clanbite' ),
		);

		$items['account'] = array(
			'label'       => __( 'Account', 'clanbite' ),
			'description' => __( 'Account settings', 'clanbite' ),
		);

		// Add-ons add their own choices to this section.
		$items['privacy'] = array(
			'label'       => __( 'Privacy', 'clanbite' ),
			'description' => __( 'Choose what others can see', 'clanbite' ),
		);

		return $items;
	}

	/**
	 * Add core's Privacy sub-item, first in the section.
	 *
	 * @since 1.11.0
	 *
	 * @param array<string, array<string, string>> $items Sub-nav items keyed by slug.
	 * @return array<string, array<string, string>>
	 */
	public function register_privacy_nav_items( array $items ) {
		$items['privacy-visibility'] = array(
			'label'       => __( 'Visibility', 'clanbite' ),
			'description' => __( 'Who can see your details', 'clanbite' ),
		);

		return $items;
	}

	/**
	 * Render who can see a player's birthday, age and online status.
	 *
	 * Hooked to `clanbite_player_settings_panel_privacy-visibility`; outputs nothing for guests. The fields are saved by
	 * {@see save_player_profile_settings()}.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public function render_privacy_visibility_panel(): void {
		$user_id = (int) get_current_user_id();
		if ( $user_id < 1 ) {
			return;
		}
		$birthday_audience = clanbite_players_get_birthday_visibility( $user_id );
		$birthday_parts    = clanbite_players_get_birthday_parts( $user_id );
		$online_audience   = clanbite_players_get_online_visibility( $user_id );
		?>
		<div class="settings-section">
			<h2 class="settings-section-title"><?php esc_html_e( 'Your birthday', 'clanbite' ); ?></h2>
			<div class="settings-section-row">
				<div class="form-item">
					<div class="form-input">
						<label for="profile-birthday-visibility"><?php esc_html_e( 'Who can see your birthday', 'clanbite' ); ?></label>
						<select id="profile-birthday-visibility" name="profile_birthday_visibility">
							<?php foreach ( clanbite_players_audience_choices() as $audience_slug => $audience_label ) : ?>
								<option value="<?php echo esc_attr( $audience_slug ); ?>" <?php selected( $birthday_audience, $audience_slug ); ?>><?php echo esc_html( $audience_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>
				<div class="form-item">
					<div class="form-input">
						<label for="profile-birthday-parts"><?php esc_html_e( 'What others see', 'clanbite' ); ?></label>
						<select id="profile-birthday-parts" name="profile_birthday_parts">
							<option value="full" <?php selected( $birthday_parts, 'full' ); ?>><?php esc_html_e( 'Full date and age', 'clanbite' ); ?></option>
							<option value="day_month" <?php selected( $birthday_parts, 'day_month' ); ?>><?php esc_html_e( 'Day and month only (hides your age)', 'clanbite' ); ?></option>
						</select>
					</div>
				</div>
			</div>
		</div>
		<div class="settings-section">
			<h2 class="settings-section-title"><?php esc_html_e( 'Your online status', 'clanbite' ); ?></h2>
			<div class="settings-section-row">
				<div class="form-item">
					<div class="form-input">
						<label for="profile-online-visibility"><?php esc_html_e( 'Who can see when you are online', 'clanbite' ); ?></label>
						<select id="profile-online-visibility" name="profile_online_visibility">
							<?php foreach ( clanbite_players_audience_choices() as $audience_slug => $audience_label ) : ?>
								<option value="<?php echo esc_attr( $audience_slug ); ?>" <?php selected( $online_audience, $audience_slug ); ?>><?php echo esc_html( $audience_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Choose “Only me” to hide that you’re online, including on your avatar.', 'clanbite' ); ?></p>
					</div>
				</div>
			</div>
		</div>
		<?php $profile_tabs = clanbite_players_profile_tab_choices(); ?>
		<?php if ( array() !== $profile_tabs ) : ?>
		<div class="settings-section">
			<h2 class="settings-section-title"><?php esc_html_e( 'Your profile tabs', 'clanbite' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Choose who sees each tab on your profile. “Only me” hides it from everyone else.', 'clanbite' ); ?></p>
			<div class="settings-section-row">
				<?php foreach ( $profile_tabs as $tab_slug => $tab_label ) : ?>
				<div class="form-item">
					<div class="form-input">
						<label for="<?php echo esc_attr( 'profile-tab-' . $tab_slug ); ?>"><?php echo esc_html( $tab_label ); ?></label>
						<select id="<?php echo esc_attr( 'profile-tab-' . $tab_slug ); ?>" name="<?php echo esc_attr( 'profile_tab_visibility_' . $tab_slug ); ?>">
							<?php $tab_audience = clanbite_players_get_profile_tab_visibility( $user_id, $tab_slug ); ?>
							<?php foreach ( clanbite_players_audience_choices() as $audience_slug => $audience_label ) : ?>
								<option value="<?php echo esc_attr( $audience_slug ); ?>" <?php selected( $tab_audience, $audience_slug ); ?>><?php echo esc_html( $audience_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Register Players user meta (avatar, cover and profile fields) for REST and sanitization.
	 *
	 * @return void
	 */
	public function register_user_meta_keys() {
		register_meta(
			'user',
			'clanbite_player_avatar_id',
			array(
				'type'              => 'integer',
				'single'            => true,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
				'default'           => 0,
			)
		);

		register_meta(
			'user',
			'clanbite_player_avatar',
			array(
				'type'              => 'string',
				'description'       => 'Player avatar url.',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => function () {
					return current_user_can( 'read' );
				},
			)
		);

		register_meta(
			'user',
			'clanbite_player_cover_id',
			array(
				'type'              => 'integer',
				'single'            => true,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
				'default'           => 0,
			)
		);

		register_meta(
			'user',
			'clanbite_player_cover',
			array(
				'type'              => 'string',
				'description'       => 'Player cover url.',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => function () {
					return current_user_can( 'read' );
				},
			)
		);

		register_meta(
			'user',
			'clanbite_player_cover_position_x',
			array(
				'type'              => 'number',
				'single'            => true,
				'sanitize_callback' => function ( $value ) {
					return min( 1, max( 0, (float) $value ) );
				},
				'show_in_rest'      => true,
				'default'           => 0.5,
			)
		);

		register_meta(
			'user',
			'clanbite_player_cover_position_y',
			array(
				'type'              => 'number',
				'single'            => true,
				'sanitize_callback' => function ( $value ) {
					return min( 1, max( 0, (float) $value ) );
				},
				'show_in_rest'      => true,
				'default'           => 0.5,
			)
		);

		register_meta(
			'user',
			'clanbite_player_tagline',
			array(
				'type'              => 'string',
				'description'       => 'Player tagline',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => function () {
					return current_user_can( 'read' );
				},
			)
		);

		register_meta(
			'user',
			'clanbite_player_website',
			array(
				'type'              => 'string',
				'description'       => 'Player website',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => function () {
					return current_user_can( 'read' );
				},
			)
		);

		register_meta(
			'user',
			'clanbite_player_bio',
			array(
				'type'              => 'string',
				'description'       => 'Player biography',
				'single'            => true,
				'sanitize_callback' => 'sanitize_textarea_field',
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => function () {
					return current_user_can( 'read' );
				},
			)
		);

		register_meta(
			'user',
			'clanbite_player_country',
			array(
				'type'              => 'string',
				'description'       => 'Player country',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => function () {
					return current_user_can( 'read' );
				},
			)
		);

		register_meta(
			'user',
			'clanbite_player_city',
			array(
				'type'              => 'string',
				'description'       => 'Player city',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => function () {
					return current_user_can( 'read' );
				},
			)
		);

		register_meta(
			'user',
			'clanbite_player_birthday',
			array(
				'type'              => 'string',
				'description'       => 'Player birthday',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => function () {
					return current_user_can( 'read' );
				},
			)
		);

		register_meta(
			'user',
			'clanbite_player_first_name',
			array(
				'type'              => 'string',
				'description'       => 'Player first name',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => function () {
					return current_user_can( 'read' );
				},
			)
		);

		register_meta(
			'user',
			'clanbite_player_last_name',
			array(
				'type'              => 'string',
				'description'       => 'Player last name',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => function () {
					return current_user_can( 'read' );
				},
			)
		);

		if ( function_exists( 'clanbite_players_get_social_profile_field_definitions' ) ) {
			foreach ( array_keys( clanbite_players_get_social_profile_field_definitions() ) as $social_slug ) {
				$meta_key = clanbite_players_social_profile_meta_key( $social_slug );
				register_meta(
					'user',
					$meta_key,
					array(
						'type'              => 'string',
						'description'       => 'Player social profile: ' . $social_slug,
						'single'            => true,
						'sanitize_callback' => 'clanbite_players_sanitize_social_profile_value',
						'show_in_rest'      => true,
						'default'           => '',
						'auth_callback'     => function () {
							return current_user_can( 'read' );
						},
					)
				);
			}
		}

		// register_meta(
		// 'user',
		// 'clanbite_player_avatar_id',
		// array(
		// 'type'              => 'integer',
		// 'single'            => true,
		// 'sanitize_callback' => 'absint',
		// 'show_in_rest'      => true,
		// 'default'           => 0,
		// )
		// );.
	}

	/**
	 * Add the Profile sub-items (profile info, social networks) to the player settings navigation.
	 *
	 * @param array<string, array<string, string>> $items Sub-nav items keyed by slug.
	 * @return array<string, array<string, string>>
	 */
	public function register_profile_nav_items( array $items ) {
		$items['profile-info'] = array(
			'label'       => __( 'Profile Info', 'clanbite' ),
			'description' => __( 'General account data', 'clanbite' ),
		);

		$items['social-networks'] = array(
			'label'       => __( 'Social Networks', 'clanbite' ),
			'description' => __( 'Public social links', 'clanbite' ),
		);

		return $items;
	}

	/**
	 * Add the Account sub-items to the player settings navigation.
	 *
	 * @param array<string, array<string, string>> $items Sub-nav items keyed by slug.
	 * @return array<string, array<string, string>>
	 */
	public function register_account_nav_items( array $items ) {
		$items['account-info'] = array(
			'label'       => __( 'Account Info', 'clanbite' ),
			'description' => __( 'General account data', 'clanbite' ),
		);

		return $items;
	}

	/**
	 * Data the avatar and cover position editor script needs (image addresses, current positions, defaults and wording).
	 *
	 * @param int                  $user_id Player.
	 * @param array<string, mixed> $media   {@see Player_Media::editor_state()}.
	 * @param string               $avatar  Current avatar address.
	 * @param string               $cover   Current cover address.
	 * @return array<string, mixed>
	 */
	private function media_editor_config( int $user_id, array $media, string $avatar, string $cover ): array {
		// File times as versions: the editor files change between releases of the same version number, and a stale cached copy would break the popup.
		$css_file = clanbite()->path . 'assets/dist/css/clanbite-player-media-editor.css';
		$js_file  = clanbite()->path . 'assets/dist/js/clanbite-player-media-editor.js';
		// A missing file falls back to the plugin version.
		$css_ver = (string) ( is_readable( $css_file ) ? filemtime( $css_file ) : \Kernowdev\Clanbite\Main::VERSION );
		$js_ver  = (string) ( is_readable( $js_file ) ? filemtime( $js_file ) : \Kernowdev\Clanbite\Main::VERSION );
		wp_enqueue_style( 'clanbite-player-media-editor', clanbite()->url . 'assets/dist/css/clanbite-player-media-editor.css', array(), $css_ver );
		wp_enqueue_script( 'clanbite-player-media-editor', clanbite()->url . 'assets/dist/js/clanbite-player-media-editor.js', array( 'wp-i18n' ), $js_ver, true );

		$config = array(
			'state'         => $media + array(
				'avatarUrl' => $avatar,
				'coverUrl'  => $cover,
			),
			'defaultAvatar' => function_exists( 'clanbite_players_get_default_avatar' ) ? (string) clanbite_players_get_default_avatar( $user_id ) : '',
			'defaultCover'  => function_exists( 'clanbite_players_get_default_cover' ) ? (string) clanbite_players_get_default_cover( $user_id ) : '',
			'maxZoom'       => Player_Media::MAX_ZOOM,
			'i18n'          => array(
				'avatarTitle'   => __( 'Your avatar', 'clanbite' ),
				'coverTitle'    => __( 'Your cover image', 'clanbite' ),
				'help'          => __( 'Drag the dot to choose which part of the image is shown. Use the slider to zoom in.', 'clanbite' ),
				'noImage'       => __( 'No image yet. Choose one to get started.', 'clanbite' ),
				'choose'        => __( 'Choose image…', 'clanbite' ),
				'change'        => __( 'Change image…', 'clanbite' ),
				'focalLabel'    => __( 'Focal point', 'clanbite' ),
				'zoomLabel'     => __( 'Zoom', 'clanbite' ),
				'previewLabel'  => __( 'Preview', 'clanbite' ),
				'reset'         => __( 'Reset position', 'clanbite' ),
				'remove'        => __( 'Remove image', 'clanbite' ),
				'confirmRemove' => __( 'Click again to remove', 'clanbite' ),
				'cancel'        => __( 'Cancel', 'clanbite' ),
				'apply'         => __( 'Apply', 'clanbite' ),
				'applied'       => __( 'Done. Press “Save changes” to keep it.', 'clanbite' ),
				'removed'       => __( 'The default image will be used. Press “Save changes” to confirm.', 'clanbite' ),
			),
		);

		/**
		 * Filters the data the avatar and cover editor popup works with (image addresses, positions, defaults and wording).
		 *
		 * @since 1.6.3
		 *
		 * @param array<string, mixed> $config  Editor configuration (`state`, `defaultAvatar`, `defaultCover`, `maxZoom`, `i18n`).
		 * @param int                  $user_id Player.
		 */
		return (array) apply_filters( 'clanbite_player_media_editor_config', $config, $user_id );
	}

	/**
	 * Render the avatar and cover upload fields on the Profile Info settings panel.
	 *
	 * Hooked to `clanbite_player_settings_panel_profile-info`; outputs nothing for guests.
	 *
	 * @return void
	 */
	public function do_profile_avatar_fields() {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return;
		}

		$user_avatar = clanbite_players_get_display_avatar( $user_id, true, '', '', 'large' );
		$user_cover  = clanbite_players_get_display_cover( $user_id, true );
		$media       = Player_Media::editor_state( $user_id );
		$cover_pos   = $media['coverPosition'];
		$cover_css   = sprintf( 'object-position: %1$s%% %2$s%%;', round( $cover_pos['x'] * 100, 2 ), round( $cover_pos['y'] * 100, 2 ) );
		if ( $cover_pos['zoom'] > 1.0 ) {
			$cover_css .= sprintf( ' transform: scale(%1$s); transform-origin: %2$s%% %3$s%%;', round( $cover_pos['zoom'], 3 ), round( $cover_pos['x'] * 100, 2 ), round( $cover_pos['y'] * 100, 2 ) );
		}

		/**
		 * Fires before the avatar and cover upload fields on the Profile Info settings panel.
		 *
		 * @param int $user_id Profile owner user ID.
		 */
		do_action( 'clanbite_before_profile_avatar_fields', $user_id );

		$avatars_enabled = $this->admin->get( 'enable_avatars' );
		$covers_enabled  = $this->admin->get( 'enable_covers' );

		if ( $avatars_enabled || $covers_enabled ) :
			?>
		<div class="clanbite-media-editor" data-clanbite-media-editor="<?php echo esc_attr( (string) wp_json_encode( $this->media_editor_config( $user_id, $media, (string) $user_avatar, (string) $user_cover ) ) ); ?>">
			<div class="clanbite-media-header<?php echo $covers_enabled ? '' : ' is-no-cover'; ?>">
				<?php if ( $covers_enabled ) : ?>
					<div class="clanbite-media-header__cover cover-preview">
						<img class="clanbite-media-preview__img" src="<?php echo esc_url( $user_cover ); ?>" alt="" style="<?php echo esc_attr( $cover_css ); ?>">
						<button type="button" class="clanbite-media-header__button clanbite-media-header__button--cover" data-clanbite-media-open="cover"><?php esc_html_e( 'Set cover image', 'clanbite' ); ?></button>
					</div>
				<?php endif; ?>
				<?php if ( $avatars_enabled ) : ?>
					<div class="clanbite-media-header__avatar avatar-preview">
						<?php
						if ( function_exists( 'clanbite_render_avatar' ) ) {
							// The shared avatar (shape, ring, badge), so the preview is the avatar as the site draws it.
							echo clanbite_render_avatar( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup built and escaped by the core avatar helper.
								array(
									'type'    => 'player',
									'id'      => $user_id,
									'size'    => 'large',
									'context' => 'profile_settings',
								)
							);
						} else {
							echo '<img class="clanbite-media-preview__img" src="' . esc_url( $user_avatar ) . '" alt="">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
						}
						?>
						<button type="button" class="clanbite-media-header__button clanbite-media-header__button--avatar" data-clanbite-media-open="avatar"><?php esc_html_e( 'Set avatar', 'clanbite' ); ?></button>
					</div>
				<?php endif; ?>
			</div>
			<?php if ( $avatars_enabled ) : ?>
				<input type="file" accept="image/png,image/jpeg" hidden data-wp-on--change="actions.updateAvatar" id="profile-avatar" name="profile_avatar">
				<input type="hidden" name="profile_avatar_focal_x" value="<?php echo esc_attr( (string) $media['avatarFocal']['x'] ); ?>">
				<input type="hidden" name="profile_avatar_focal_y" value="<?php echo esc_attr( (string) $media['avatarFocal']['y'] ); ?>">
				<input type="hidden" name="profile_avatar_zoom" value="<?php echo esc_attr( (string) $media['avatarFocal']['zoom'] ); ?>">
				<input type="hidden" name="profile_avatar_remove" value="0">
			<?php endif; ?>
			<?php if ( $covers_enabled ) : ?>
				<input type="file" accept="image/png,image/jpeg" hidden data-wp-on--change="actions.updateCover" id="profile-cover" name="profile_cover">
				<input type="hidden" name="profile_cover_position_x" value="<?php echo esc_attr( (string) $cover_pos['x'] ); ?>">
				<input type="hidden" name="profile_cover_position_y" value="<?php echo esc_attr( (string) $cover_pos['y'] ); ?>">
				<input type="hidden" name="profile_cover_zoom" value="<?php echo esc_attr( (string) $cover_pos['zoom'] ); ?>">
				<input type="hidden" name="profile_cover_remove" value="0">
			<?php endif; ?>
			<p class="description clanbite-media-note" role="status" hidden></p>
		</div>
		<?php endif; ?>
			<?php
	}

	/**
	 * Render the display name, tagline, bio, website, country, city and birthday fields on the Profile Info settings panel.
	 *
	 * Hooked to `clanbite_player_settings_panel_profile-info` (priority 20); outputs nothing for guests.
	 *
	 * @return void
	 */
	public function do_profile_info_fields() {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return;
		}

		$user          = get_userdata( $user_id );
		$user_tagline  = clanbite_players_get_display_tagline( $user_id, true );
		$user_bio      = clanbite_players_get_display_bio( $user_id, true );
		$user_website  = clanbite_players_get_display_website( $user_id, true );
		$user_country  = clanbite_players_get_display_country( $user_id, 'code', true );
		$user_city     = clanbite_players_get_display_city( $user_id, true );
		$user_birthday = clanbite_players_get_display_birthday( $user_id, true );

		/**
		 * Fires before the fields on the Profile Info settings panel.
		 *
		 * @param int      $user_id Profile owner user ID.
		 * @param \WP_User $user    Profile owner.
		 */
		do_action( 'clanbite_before_profile_info_fields', $user_id, $user );
		?>
		<div class="settings-section">
			<h2 class="settings-section-title"><?php esc_html_e( 'About You', 'clanbite' ); ?></h2>
			<div class="settings-section-row">
				<div class="form-item">
					<div class="form-input">
						<label for="display-name"><?php esc_html_e( 'Profile Name', 'clanbite' ); ?></label>
						<input type="text" id="display-name" name="display_name" value="<?php echo esc_attr( $user->display_name ); ?>" data-wp-class--error="state.isError">
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="display_name" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
				<div class="form-item">
					<div class="form-input">
						<label for="profile-tagline"><?php esc_html_e( 'Tagline', 'clanbite' ); ?></label>
						<input type="text" id="profile-tagline" name="profile_tagline" value="<?php echo esc_attr( $user_tagline ); ?>" data-wp-class--error="state.isError">
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="profile_tagline" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
			</div>
			<div class="settings-section-row">
				<div class="form-item">
					<div class="form-input">
						<label for="profile-description"><?php esc_html_e( 'Description', 'clanbite' ); ?></label>
						<textarea id="profile-description" name="profile_description" data-wp-class--error="state.isError" placeholder="<?php esc_html_e( 'Write a little description about you...', 'clanbite' ); ?>"><?php echo wp_kses_post( $user_bio ); ?></textarea>
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="profile_description" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
				<div class="form-item">
					<div class="form-input">
						<label for="profile-website"><?php esc_html_e( 'Public website', 'clanbite' ); ?></label>
						<input type="text" id="profile-website" name="profile_website" value="<?php echo esc_attr( $user_website ); ?>" data-wp-class--error="state.isError">
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="profile_website" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
			</div>
			<div class="settings-section-row">
				<div class="form-item">
					<div class="form-input">
						<label for="profile-country"><?php esc_html_e( 'Country', 'clanbite' ); ?></label>
						<select id="profile-country" name="profile_country" data-wp-class--error="state.isError">
							<option value="" <?php selected( $user_country, '', true ); ?>><?php esc_html_e( 'Select Country', 'clanbite' ); ?></option>
							<?php
							$countries = clanbite_players_get_countries();

							if ( $countries ) :
								?>
								<?php foreach ( $countries as $country_code => $country ) : ?>
									<option value="<?php echo esc_attr( $country_code ); ?>" <?php selected( $user_country, $country_code, true ); ?>><?php echo esc_html( $country ); ?></option>
								<?php endforeach; ?>
							<?php endif; ?>
						</select>
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="profile_country" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
				<div class="form-item">
					<div class="form-input">
						<label for="profile-city"><?php esc_html_e( 'City', 'clanbite' ); ?></label>
						<input type="text" id="profile-city" name="profile_city" value="<?php echo esc_attr( $user_city ); ?>" data-wp-class--error="state.isError">
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="profile_city" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
			</div>
			<div class="settings-section-row">
				<div class="form-item">
					<div class="form-input">
						<label for="profile-birthday"><?php esc_html_e( 'Birthday', 'clanbite' ); ?></label>
						<input type="date" id="profile-birthday" name="profile_birthday" value="<?php echo esc_attr( $user_birthday ); ?>" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" data-wp-class--error="state.isError">
						<p class="description"><?php esc_html_e( 'You can choose who sees this under Privacy.', 'clanbite' ); ?></p>
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="profile_birthday" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
			</div>
		</div>
		<?php

		/**
		 * Fires after the fields on the Profile Info settings panel.
		 *
		 * @param int      $user_id Profile owner user ID.
		 * @param \WP_User $user    Profile owner.
		 */
		do_action( 'clanbite_after_profile_info_fields', $user_id, $user );
	}

	/**
	 * Render the first/last name fields (and the read-only email and profile URL) on the Account Info settings panel.
	 *
	 * Hooked to `clanbite_player_settings_panel_account-info`; outputs nothing for guests.
	 *
	 * @return void
	 */
	public function do_account_info_fields() {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return;
		}

		$user            = get_userdata( $user_id );
		$user_first_name = clanbite_players_get_account_firstname( $user_id, true );
		$user_last_name  = clanbite_players_get_account_lastname( $user_id, true );

		/**
		 * Fires before the fields on the Account Info settings panel.
		 *
		 * @param int      $user_id Profile owner user ID.
		 * @param \WP_User $user    Profile owner.
		 */
		do_action( 'clanbite_before_account_info_fields', $user_id, $user );
		?>
		<div class="settings-section">
			<h2 class="settings-section-title"><?php esc_html_e( 'Personal Info', 'clanbite' ); ?></h2>
			<div class="settings-section-row">
				<div class="form-item">
					<div class="form-input">
						<label for="account-first-name"><?php esc_html_e( 'First Name', 'clanbite' ); ?></label>
						<input type="text" id="account-first-name" name="account_first_name" value="<?php echo esc_attr( $user_first_name ); ?>" data-wp-class--error="state.isError">
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="account_first_name" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
				<div class="form-item">
					<div class="form-input">
						<label for="account-last-name"><?php esc_html_e( 'Surname', 'clanbite' ); ?></label>
						<input type="text" id="account-last-name" name="account_last_name" value="<?php echo esc_attr( $user_last_name ); ?>" data-wp-class--error="state.isError">
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="account_last_name" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
			</div>
			<div class="settings-section-row">
				<div class="form-item">
					<div class="form-input">
						<label for="account-email"><?php esc_html_e( 'Email Address', 'clanbite' ); ?></label>
						<input type="text" id="account-email" name="account_email" value="<?php echo esc_attr( $user->user_email ); ?>" data-wp-class--error="state.isError" disabled>
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="account_email" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
				<div class="form-item">
					<div class="form-input">
						<label for="account-url"><?php esc_html_e( 'Profile URL', 'clanbite' ); ?></label>
						<p class="description"><?php echo esc_html( \clanbite_players_url() ); ?></p>
						<input type="text" id="account-url" name="account_url" value="<?php echo esc_attr( $user->user_nicename ); ?>" data-wp-class--error="state.isError" disabled>
						<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="account_url" data-wp-text="state.errorMessage"></div>
					</div>
				</div>
			</div>
		</div>
		<?php

		/**
		 * Fires after the fields on the Account Info settings panel.
		 *
		 * @param int      $user_id Profile owner user ID.
		 * @param \WP_User $user    Profile owner.
		 */
		do_action( 'clanbite_after_account_info_fields', $user_id, $user );
	}

	/**
	 * Renders Profile → Social Networks fields on the front-end player settings screen.
	 *
	 * @return void
	 */
	public function do_social_networks_fields() {
		$user_id = get_current_user_id();

		if ( ! $user_id || ! function_exists( 'clanbite_players_get_social_profile_field_definitions' ) ) {
			return;
		}

		$definitions = clanbite_players_get_social_profile_field_definitions();
		if ( array() === $definitions ) {
			return;
		}

		/**
		 * Fires before the Social Networks fields on the player settings screen.
		 *
		 * @param int $user_id Profile owner user ID.
		 */
		do_action( 'clanbite_before_social_networks_fields', $user_id );
		?>
		<div class="settings-section">
			<h2 class="settings-section-title"><?php esc_html_e( 'Social profiles', 'clanbite' ); ?></h2>
			<p class="description"><?php esc_html_e( 'These may appear on your public profile. Enter a full web address, @handle or username, depending on the network.', 'clanbite' ); ?></p>
			<?php
			$row_open = false;
			$index    = 0;
			foreach ( $definitions as $slug => $field ) {
				$label       = isset( $field['label'] ) ? (string) $field['label'] : $slug;
				$placeholder = isset( $field['placeholder'] ) ? (string) $field['placeholder'] : '';
				$post_name   = 'profile_social_' . sanitize_key( $slug );
				$input_id    = 'profile-social-' . sanitize_key( $slug );
				$value       = clanbite_players_get_display_social( (string) $slug, $user_id, true );

				if ( 0 === $index % 2 ) {
					if ( $row_open ) {
						echo '</div>';
					}
					echo '<div class="settings-section-row">';
					$row_open = true;
				}
				?>
			<div class="form-item">
				<div class="form-input">
					<label for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $label ); ?></label>
					<input
						type="text"
						id="<?php echo esc_attr( $input_id ); ?>"
						name="<?php echo esc_attr( $post_name ); ?>"
						value="<?php echo esc_attr( $value ); ?>"
						placeholder="<?php echo esc_attr( $placeholder ); ?>"
						autocomplete="off"
						data-wp-class--error="state.isError"
					>
					<div class="error-message" hidden data-wp-bind--hidden="state.showError" data-wp-args="<?php echo esc_attr( $post_name ); ?>" data-wp-text="state.errorMessage"></div>
				</div>
			</div>
				<?php
				++$index;
			}
			if ( $row_open ) {
				echo '</div>';
			}
			?>
		</div>
		<?php
		/**
		 * Fires after the Social Networks fields on the player settings screen.
		 *
		 * @param int $user_id Profile owner user ID.
		 */
		do_action( 'clanbite_after_social_networks_fields', $user_id );
	}

	/**
	 * Save the Profile Info panel (avatar, cover and profile fields).
	 *
	 * Hooked to `clanbite_save_player_settings`. Extensions can veto individual values via the
	 * `clanbite_player_settings_update_*` filters (return a `WP_Error`).
	 *
	 * @param array<string, mixed> $filtered_data Sanitized request fields.
	 * @param array<string, mixed> $data          Raw request data.
	 * @param array<string, mixed> $files         Uploaded files keyed by field name.
	 * @param int                  $user_id       User being updated.
	 * @return void
	 */
	public function save_player_profile_settings( $filtered_data, $data, $files, $user_id ) {
		$errors = array();

		// Handle avatar and cover image first (isolated under uploads/clanbite/players/{id}/).
		if ( isset( $files['profile_avatar'] ) ) {
			$_FILES['profile_avatar'] = $files['profile_avatar'];
		}
		// A picture that cannot be resized is turned down before the one it would replace is touched.
		$fits = isset( $files['profile_avatar'] ) ? \clanbite_check_image_upload( 'profile_avatar' ) : true;
		if ( is_wp_error( $fits ) ) {
			$errors['profile_avatar'] = $fits->get_error_message();
			unset( $files['profile_avatar'] );
		}

		if ( isset( $files['profile_avatar'] ) ) {

			// The previous avatar and its original (when a cut-out was made from one) are replaced.
			$old_avatar        = absint( get_user_meta( $user_id, 'clanbite_player_avatar_id', true ) );
			$old_avatar_source = absint( get_user_meta( $user_id, 'clanbite_player_avatar_source_id', true ) );
			if ( $old_avatar ) {
				wp_delete_attachment( $old_avatar, true );
			}
			if ( $old_avatar_source && $old_avatar_source !== $old_avatar ) {
				wp_delete_attachment( $old_avatar_source, true );
			}

			if ( function_exists( 'clanbite_handle_isolated_image_upload' ) ) {
				$attachment_id = clanbite_handle_isolated_image_upload(
					'profile_avatar',
					0,
					'clanbite/players/' . $user_id,
					'avatar-' . gmdate( 'YmdHis' ), // A new name per upload, so caches never serve the previous picture.
					'clanbite_profile_settings_save_action',
					'nonce'
				);
			} else {
				$attachment_id = new \WP_Error( 'clanbite_upload_missing', __( 'Upload handler unavailable.', 'clanbite' ) );
			}

			if ( ! is_wp_error( $attachment_id ) ) {
				update_user_meta( $user_id, 'clanbite_player_avatar_id', $attachment_id );
				update_user_meta( $user_id, 'clanbite_player_avatar', wp_get_attachment_url( (int) $attachment_id ) );
				// The upload is the original: the chosen part is cut from it after this handler (see Player_Media).
				Player_Media::register_new_avatar_source( (int) $user_id, (int) $attachment_id );
				/**
				 * Fires after the player successfully uploads a new profile avatar attachment.
				 *
				 * @param int $user_id        Profile owner user ID.
				 * @param int $attachment_id New attachment ID.
				 */
				do_action( 'clanbite_player_avatar_updated', $user_id, (int) $attachment_id );
			} else {
				$errors['profile_avatar'] = $attachment_id->get_error_message();
			}
		}

		if ( isset( $files['profile_cover'] ) ) {
			$_FILES['profile_cover'] = $files['profile_cover'];
		}
		// A picture that cannot be resized is turned down before the one it would replace is touched.
		$fits = isset( $files['profile_cover'] ) ? \clanbite_check_image_upload( 'profile_cover' ) : true;
		if ( is_wp_error( $fits ) ) {
			$errors['profile_cover'] = $fits->get_error_message();
			unset( $files['profile_cover'] );
		}

		if ( isset( $files['profile_cover'] ) ) {

			$old_cover = absint( get_user_meta( $user_id, 'clanbite_player_cover_id', true ) );
			if ( $old_cover ) {
				wp_delete_attachment( $old_cover, true );
			}

			if ( function_exists( 'clanbite_handle_isolated_image_upload' ) ) {
				$attachment_id = clanbite_handle_isolated_image_upload(
					'profile_cover',
					0,
					'clanbite/players/' . $user_id,
					'cover-' . gmdate( 'YmdHis' ),
					'clanbite_profile_settings_save_action',
					'nonce'
				);
			} else {
				$attachment_id = new \WP_Error( 'clanbite_upload_missing', __( 'Upload handler unavailable.', 'clanbite' ) );
			}

			if ( ! is_wp_error( $attachment_id ) ) {
				update_user_meta( $user_id, 'clanbite_player_cover_id', $attachment_id );
				update_user_meta( $user_id, 'clanbite_player_cover', wp_get_attachment_image_url( (int) $attachment_id, 'clanbite-cover' ) );
				/**
				 * Fires after the player successfully uploads a new profile cover attachment.
				 *
				 * @param int $user_id        Profile owner user ID.
				 * @param int $attachment_id New attachment ID.
				 */
				do_action( 'clanbite_player_cover_updated', $user_id, (int) $attachment_id );
			} else {
				$errors['profile_cover'] = $attachment_id->get_error_message();
			}
		}

		if ( isset( $filtered_data['profile_cover_position_x'] ) ) {
			/**
			 * Filters the horizontal cover focal position before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$profile_cover_position_x = apply_filters( 'clanbite_player_settings_update_display_cover_position_x', $filtered_data['profile_cover_position_x'], $user_id );

			if ( ! is_wp_error( $profile_cover_position_x ) ) {
				update_user_meta( $user_id, 'clanbite_player_cover_position_x', $profile_cover_position_x );
			} else {
				$errors['profile_cover_position_x'] = $profile_cover_position_x->get_error_message();
			}
		}

		if ( isset( $filtered_data['profile_cover_position_y'] ) ) {
			/**
			 * Filters the vertical cover focal position before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$profile_cover_position_y = apply_filters( 'clanbite_player_settings_update_display_cover_position_y', $filtered_data['profile_cover_position_y'], $user_id );

			if ( ! is_wp_error( $profile_cover_position_y ) ) {
				update_user_meta( $user_id, 'clanbite_player_cover_position_y', $profile_cover_position_y );
			} else {
				$errors['profile_cover_position_y'] = $profile_cover_position_y->get_error_message();
			}
		}

		if ( isset( $filtered_data['display_name'] ) ) {
			/**
			 * Filters the display name before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$display_name = apply_filters( 'clanbite_player_settings_update_display_name', sanitize_user( $filtered_data['display_name'] ), $user_id );

			if ( ! is_wp_error( $display_name ) ) {
				$old_user = get_userdata( $user_id );
				if ( ! $old_user instanceof \WP_User ) {
					$errors['display_name'] = __( 'Could not load your profile.', 'clanbite' );
				} else {
					global $wpdb;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Single-field update to `display_name` for the authenticated profile owner; fires `profile_update` below (not `wp_login` / session APIs).
					$updated = $wpdb->update(
						$wpdb->users,
						array( 'display_name' => $display_name ),
						array( 'ID' => $user_id ),
						array( '%s' ),
						array( '%d' )
					);
					if ( false === $updated ) {
						$errors['display_name'] = __( 'Could not update profile name.', 'clanbite' );
					} else {
						clean_user_cache( $user_id );
						/** This action is documented in wp-includes/user.php */
						do_action(
							'profile_update', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core action name; must remain `profile_update` for hooks expecting core’s user update flow.
							$user_id,
							$old_user,
							array(
								'ID'           => $user_id,
								'display_name' => $display_name,
							)
						);
					}
				}
			} else {
				$errors['display_name'] = $display_name->get_error_message();
			}
		}

		if ( isset( $filtered_data['profile_tagline'] ) ) {
			/**
			 * Filters the profile tagline before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$display_tagline = apply_filters( 'clanbite_player_settings_update_tagline', sanitize_text_field( $filtered_data['profile_tagline'] ), $user_id );

			if ( ! is_wp_error( $display_tagline ) ) {
				update_user_meta( $user_id, 'clanbite_player_tagline', $display_tagline );
			} else {
				$errors['profile_tagline'] = $display_tagline->get_error_message();
			}
		}

		if ( isset( $filtered_data['profile_description'] ) ) {
			/**
			 * Filters the profile description before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$display_description = apply_filters( 'clanbite_player_settings_update_description', wp_kses_post( $filtered_data['profile_description'] ), $user_id );

			if ( ! is_wp_error( $display_description ) ) {
				update_user_meta( $user_id, 'clanbite_player_bio', $display_description );
			} else {
				$errors['profile_description'] = $display_description->get_error_message();
			}
		}

		if ( isset( $filtered_data['profile_website'] ) ) {
			/**
			 * Filters the profile website before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$display_website = apply_filters( 'clanbite_player_settings_update_website', sanitize_text_field( $filtered_data['profile_website'] ), $user_id );

			if ( ! is_wp_error( $display_website ) ) {
				update_user_meta( $user_id, 'clanbite_player_website', $display_website );
			} else {
				$errors['profile_website'] = $display_website->get_error_message();
			}
		}

		if ( isset( $filtered_data['profile_country'] ) ) {
			/**
			 * Filters the profile country code before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$display_country = apply_filters( 'clanbite_player_settings_update_country', sanitize_text_field( $filtered_data['profile_country'] ), $user_id );

			if ( ! is_wp_error( $display_country ) ) {
				update_user_meta( $user_id, 'clanbite_player_country', $display_country );
			} else {
				$errors['profile_country'] = $display_country->get_error_message();
			}
		}

		if ( isset( $filtered_data['profile_city'] ) ) {
			/**
			 * Filters the profile city before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$display_city = apply_filters( 'clanbite_player_settings_update_city', sanitize_text_field( $filtered_data['profile_city'] ), $user_id );

			if ( ! is_wp_error( $display_city ) ) {
				update_user_meta( $user_id, 'clanbite_player_city', $display_city );
			} else {
				$errors['profile_city'] = $display_city->get_error_message();
			}
		}

		if ( isset( $filtered_data['profile_birthday'] ) ) {
			/**
			 * Filters the profile birthday before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$display_birthday = apply_filters( 'clanbite_player_settings_update_birthday', sanitize_text_field( $filtered_data['profile_birthday'] ), $user_id );

			if ( ! is_wp_error( $display_birthday ) && '' !== (string) $display_birthday && null === clanbite_players_parse_birthday( (string) $display_birthday ) ) {
				$display_birthday = new \WP_Error( 'clanbite_invalid_birthday', __( 'Enter a real date of birth that is not in the future.', 'clanbite' ) );
			}

			if ( ! is_wp_error( $display_birthday ) ) {
				update_user_meta( $user_id, 'clanbite_player_birthday', $display_birthday );
			} else {
				$errors['profile_birthday'] = $display_birthday->get_error_message();
			}
		}

		if ( isset( $filtered_data['profile_birthday_visibility'] ) ) {
			$birthday_audience = sanitize_key( (string) $filtered_data['profile_birthday_visibility'] );
			if ( array_key_exists( $birthday_audience, clanbite_players_audience_choices() ) ) {
				update_user_meta( $user_id, CLANBITE_BIRTHDAY_VISIBILITY_META, $birthday_audience );
			}
		}

		if ( isset( $filtered_data['profile_online_visibility'] ) ) {
			$online_audience = sanitize_key( (string) $filtered_data['profile_online_visibility'] );
			if ( array_key_exists( $online_audience, clanbite_players_audience_choices() ) ) {
				update_user_meta( $user_id, CLANBITE_ONLINE_VISIBILITY_META, $online_audience );
			}
		}

		$tab_choices = array();
		foreach ( array_keys( clanbite_players_profile_tab_choices() ) as $tab_slug ) {
			$tab_audience = isset( $filtered_data[ 'profile_tab_visibility_' . $tab_slug ] ) ? sanitize_key( (string) $filtered_data[ 'profile_tab_visibility_' . $tab_slug ] ) : '';
			if ( array_key_exists( $tab_audience, clanbite_players_audience_choices() ) ) {
				$tab_choices[ $tab_slug ] = $tab_audience;
			}
		}
		if ( array() !== $tab_choices ) {
			// Choices for tabs that are switched off at the moment are kept.
			$saved_tabs = get_user_meta( $user_id, CLANBITE_PROFILE_TAB_VISIBILITY_META, true );
			update_user_meta( $user_id, CLANBITE_PROFILE_TAB_VISIBILITY_META, array_merge( is_array( $saved_tabs ) ? $saved_tabs : array(), $tab_choices ) );
		}

		if ( isset( $filtered_data['profile_birthday_parts'] ) ) {
			update_user_meta( $user_id, CLANBITE_BIRTHDAY_PARTS_META, 'day_month' === $filtered_data['profile_birthday_parts'] ? 'day_month' : 'full' );
		}

		if ( function_exists( 'clanbite_players_get_social_profile_field_definitions' ) ) {
			foreach ( array_keys( clanbite_players_get_social_profile_field_definitions() ) as $social_slug ) {
				$social_slug = sanitize_key( (string) $social_slug );
				if ( '' === $social_slug ) {
					continue;
				}
				$post_key = 'profile_social_' . $social_slug;
				if ( ! array_key_exists( $post_key, $filtered_data ) ) {
					continue;
				}
				$raw = clanbite_players_sanitize_social_profile_value( (string) $filtered_data[ $post_key ] );
				/**
				 * Filters a social profile value before it is saved from player settings.
				 *
				 * @param string|WP_Error $value     Sanitized string, or WP_Error to reject.
				 * @param string          $slug      Field slug (e.g. `facebook`).
				 * @param int             $user_id   User ID.
				 */
				$stored = apply_filters( 'clanbite_player_settings_update_social_profile_value', $raw, $social_slug, $user_id );
				if ( is_wp_error( $stored ) ) {
					$errors[ $post_key ] = $stored->get_error_message();
					continue;
				}
				$stored = clanbite_players_sanitize_social_profile_value( (string) $stored );
				update_user_meta( $user_id, clanbite_players_social_profile_meta_key( $social_slug ), $stored );
			}
		}

		if ( ! empty( $errors ) ) {
			add_filter(
				'clanbite_save_player_settings_save_status',
				function ( $saved ) {
					return false;
				}
			);

			add_filter(
				'clanbite_save_player_settings_errors',
				function ( $known_errors ) use ( $errors ) {
					return array_merge( $errors, $known_errors );
				}
			);
		}
	}

	/**
	 * Save the Account Info panel (first and last name).
	 *
	 * Hooked to `clanbite_save_player_settings`.
	 *
	 * @param array<string, mixed> $filtered_data Sanitized request fields.
	 * @param array<string, mixed> $data          Raw request data.
	 * @param array<string, mixed> $files         Uploaded files keyed by field name.
	 * @param int                  $user_id       User being updated.
	 * @return void
	 */
	public function save_player_account_info_settings( $filtered_data, $data, $files, $user_id ) {
		$errors = array();

		if ( isset( $filtered_data['account_first_name'] ) ) {
			/**
			 * Filters the account first name before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$account_first_name = apply_filters( 'clanbite_player_settings_update_account_firstname', sanitize_text_field( $filtered_data['account_first_name'] ), $user_id );

			if ( ! is_wp_error( $account_first_name ) ) {
				update_user_meta( $user_id, 'clanbite_player_first_name', $account_first_name );
			} else {
				$errors['account_first_name'] = $account_first_name->get_error_message();
			}
		}

		if ( isset( $filtered_data['account_last_name'] ) ) {
			/**
			 * Filters the account last name before it is saved from player settings.
			 *
			 * @param mixed $value   Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field).
			 * @param int   $user_id Profile owner user ID.
			 */
			$account_last_name = apply_filters( 'clanbite_player_settings_update_account_lastname', sanitize_text_field( $filtered_data['account_last_name'] ), $user_id );

			if ( ! is_wp_error( $account_last_name ) ) {
				update_user_meta( $user_id, 'clanbite_player_last_name', $account_last_name );
			} else {
				$errors['account_last_name'] = $account_last_name->get_error_message();
			}
		}

		if ( ! empty( $errors ) ) {
			add_filter(
				'clanbite_save_player_settings_save_status',
				function ( $saved ) {
					return false;
				}
			);

			add_filter(
				'clanbite_save_player_settings_errors',
				function ( $known_errors ) use ( $errors ) {
					return array_merge( $errors, $known_errors );
				}
			);
		}
	}

	/**
	 * Ajax: save player settings.
	 *
	 * This function doesn't save any data, it is only the entry point for
	 * other functions to hook in and save the data. This function returns a
	 * json response to the front-end player settings block.
	 *
	 * Successful responses include `avatarUrl` and `coverUrl` (resolved display URLs)
	 * so inline media blocks can swap previews to server URLs and revoke blob URLs.
	 *
	 * @return void
	 */
	public function ajax_save_player_settings() {
		check_ajax_referer( 'clanbite_profile_settings_save_action', 'nonce' );

		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			wp_send_json_error( 'Not logged in' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$result = $this->run_settings_save( $user_id, wp_unslash( $_POST ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'errors' => (array) ( $result->get_error_data()['errors'] ?? array() ) ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Run the player settings save for one person: sanitize what was sent, let every handler hooked to `clanbite_save_player_settings`
	 * read its own fields, and collect their errors. Both the older ajax route and the shared settings screen end up here, so a section
	 * saved on its own and the whole form saved at once behave the same (handlers only touch the fields they find).
	 *
	 * @since 1.15.0
	 *
	 * @param int                  $user_id Profile owner user ID.
	 * @param array<string, mixed> $post    The submitted fields (unslashed).
	 * @return array<string, mixed>|\WP_Error What the page needs afterwards (`avatarUrl`, `coverUrl`…), or a WP_Error whose data holds `errors` by field name.
	 */
	public function run_settings_save( int $user_id, array $post ) {
		$data  = clanbite_sanitize_player_settings_post_array( $post );
		$files = clanbite_sanitize_player_settings_files_array();

		/**
		 * Filter sanitized player settings POST data before save handlers run.
		 *
		 * @param array<string, mixed> $data    Sanitized field map (see {@see clanbite_sanitize_player_settings_post_array()}).
		 * @param int                  $user_id Profile owner user ID.
		 */
		$filtered_data = apply_filters( 'clanbite_save_player_settings_filtered_data', $data, $user_id );

		/**
		 * Fires after player settings POST data and uploads are sanitized.
		 *
		 * @param array<string, mixed> $filtered_data Mutable copy from the filter above (defaults to fully sanitized POST).
		 * @param array<string, mixed> $data          Same sanitized POST snapshot passed to the filter (immutable reference for handlers).
		 * @param array<string, array<string, mixed>> $files Whitelisted upload fields only (`profile_avatar`, `profile_cover`).
		 * @param int                  $user_id       Profile owner user ID.
		 */
		do_action( 'clanbite_save_player_settings', $filtered_data, $data, $files, $user_id );

		/**
		 * Filters whether a player settings save is considered successful.
		 *
		 * Handlers hooked to `clanbite_save_player_settings` return false here to fail the request.
		 *
		 * @param bool $saved Whether the save succeeded (default true).
		 */
		$saved = apply_filters( 'clanbite_save_player_settings_save_status', true );
		/**
		 * Filters the field errors reported after a player settings save.
		 *
		 * Keys are input names (for example `account_first_name`); a non-empty array fails the request.
		 *
		 * @param array<string, string> $errors Error messages keyed by input name.
		 */
		$errors = apply_filters( 'clanbite_save_player_settings_errors', array() );

		if ( ! empty( $errors ) || ! $saved ) {
			return new \WP_Error(
				'clanbite_player_settings_invalid',
				! empty( $errors ) ? implode( ' ', array_map( 'strval', array_values( (array) $errors ) ) ) : __( 'The changes could not be saved.', 'clanbite' ),
				array(
					'status' => 400,
					'errors' => (array) $errors,
				)
			);
		}

		$success_data = array();
		if ( function_exists( 'clanbite_players_get_display_avatar' ) ) {
			$success_data['avatarUrl'] = clanbite_players_get_display_avatar( $user_id, false, '', 'profile_settings_rest', 'large' );
		}
		if ( function_exists( 'clanbite_players_get_display_cover' ) ) {
			$success_data['coverUrl'] = clanbite_players_get_display_cover( $user_id );
		}

		/**
		 * Filters the data sent back after player settings were saved (the page uses it to refresh previews).
		 *
		 * @since 1.6.3
		 *
		 * @param array<string, mixed> $success_data Data so far (`avatarUrl`, `coverUrl`).
		 * @param int                  $user_id      Player.
		 */
		return (array) apply_filters( 'clanbite_player_settings_success_data', $success_data, $user_id );
	}

	/**
	 * Resolves the shared player profile header as a theme-scoped template part for `core/template-part`.
	 *
	 * @param \WP_Block_Template|null $block_template Short-circuit return value.
	 * @param string                  $id             Template id (`theme_slug//slug`).
	 * @param string                  $template_type  `wp_template` or `wp_template_part`.
	 * @return \WP_Block_Template|null
	 */
	public function filter_pre_get_block_file_template_player_profile_header( $block_template, string $id, string $template_type ) {
		if ( null !== $block_template || 'wp_template_part' !== $template_type ) {
			return $block_template;
		}

		$parts = explode( '//', $id, 2 );
		if ( count( $parts ) < 2 ) {
			return $block_template;
		}

		list( $theme, $slug ) = $parts;

		if ( get_stylesheet() !== $theme || self::PLAYER_PROFILE_HEADER_TEMPLATE_PART_SLUG !== $slug ) {
			return $block_template;
		}

		return $this->get_player_profile_header_template_part();
	}

	/**
	 * Lists the virtual player profile header with other template parts (Site Editor, inserter).
	 *
	 * @param mixed  $query_result Found templates (expected array of {@see \WP_Block_Template}).
	 * @param mixed  $query        Query arguments (expected array).
	 * @param string $template_type Template type.
	 * @return mixed
	 */
	public function filter_get_block_templates_include_player_profile_header( $query_result, $query, $template_type ) {
		if ( 'wp_template_part' !== $template_type || ! is_array( $query_result ) ) {
			return $query_result;
		}

		$query = is_array( $query ) ? $query : array();

		$part = $this->get_player_profile_header_template_part();
		if ( null === $part ) {
			return $query_result;
		}

		$slug = $part->slug;

		if ( ! empty( $query['slug__in'] ) && ! in_array( $slug, (array) $query['slug__in'], true ) ) {
			return $query_result;
		}

		if ( ! empty( $query['slug__not_in'] ) && in_array( $slug, (array) $query['slug__not_in'], true ) ) {
			return $query_result;
		}

		foreach ( $query_result as $existing ) {
			if ( isset( $existing->slug ) && $slug === $existing->slug ) {
				return $query_result;
			}
		}

		$query_result[] = $part;

		return $query_result;
	}

	/**
	 * Returns a cached {@see \WP_Block_Template} for the player profile header markup file.
	 *
	 * @return \WP_Block_Template|null
	 */
	protected function get_player_profile_header_template_part(): ?\WP_Block_Template {
		if ( null !== self::$player_profile_header_template_part_cache ) {
			return self::$player_profile_header_template_part_cache;
		}

		self::$player_profile_header_template_part_cache = $this->create_player_profile_header_template_part_object();

		return self::$player_profile_header_template_part_cache;
	}

	/**
	 * Builds the virtual template part from `templates/players/parts/player-profile-header.html`.
	 *
	 * Mirrors {@see _build_block_template_result_from_file()} for `wp_template_part` (hooked blocks).
	 *
	 * @return \WP_Block_Template|null
	 */
	protected function create_player_profile_header_template_part_object(): ?\WP_Block_Template {
		$path = clanbite()->path . 'templates/players/parts/player-profile-header.html';

		if ( ! is_readable( $path ) ) {
			return null;
		}

		$raw = file_get_contents( $path );
		if ( false === $raw || '' === trim( $raw ) ) {
			return null;
		}

		$theme = get_stylesheet();
		$slug  = self::PLAYER_PROFILE_HEADER_TEMPLATE_PART_SLUG;

		$template                 = new \WP_Block_Template();
		$template->id             = $theme . '//' . $slug;
		$template->theme          = $theme;
		$template->slug           = $slug;
		$template->type           = 'wp_template_part';
		$template->title          = __( 'Player profile header', 'clanbite' );
		$template->description    = __( 'The cover, name and menu at the top of player profiles.', 'clanbite' );
		$template->content        = $raw;
		$template->source         = 'plugin';
		$template->origin         = 'plugin';
		$template->plugin         = 'clanbite';
		$template->status         = 'publish';
		$template->has_theme_file = true;
		$template->is_custom      = true;
		$template->area           = \WP_TEMPLATE_PART_AREA_UNCATEGORIZED;

		$content           = get_comment_delimited_block_content(
			'core/template-part',
			array(),
			$template->content
		);
		$content           = apply_block_hooks_to_content(
			$content,
			$template,
			'insert_hooked_blocks_and_set_ignored_hooked_blocks_metadata'
		);
		$template->content = remove_serialized_parent_block( $content );

		return $template;
	}
}
