<?php
/**
 * Teams extension: teams CPT, membership, profiles and front-end team management.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions;
defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Main;
use Kernowdev\Clanbite\Extensions\Abstract_Settings;
use Kernowdev\Clanbite\Extensions\Teams\Admin;
use Kernowdev\Clanbite\Extensions\Teams\Team;
use Kernowdev\Clanbite\Extensions\Teams\Team_Challenges;
use Kernowdev\Clanbite\Extensions\Teams\Team_Data_Store;
use Kernowdev\Clanbite\Extensions\Teams\Team_Data_Store_CPT;

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../data-stores/class-wp-post-meta-data-store.php';
require_once __DIR__ . '/class-team-data-store-cpt.php';
require_once __DIR__ . '/class-team-challenges.php';

/**
 * Extension skeleton.
 *
 * This skeleton outlines the requirements for an extension for the Clanbite plugin.
 * All extensions will need to extend this class.
 */
class Teams extends Skeleton {
	/**
	 * Team post type slug.
	 *
	 * @var string
	 */
	public const POST_TYPE = 'clanbite_team';

	public const TEAM_ROLE_ADMIN  = 'admin';
	public const TEAM_ROLE_EDITOR = 'editor';
	public const TEAM_ROLE_MEMBER = 'member';
	public const TEAM_ROLE_BANNED = 'banned';

	/**
	 * Invitation service, created on first use.
	 *
	 * @var \Kernowdev\Clanbite\Extensions\Teams\Team_Invites|null
	 */
	private $invites = null;

	/**
	 * Slug for the virtual `wp_template_part` resolved from `templates/teams/parts/team-profile-header.html`.
	 */
	public const TEAM_PROFILE_HEADER_TEMPLATE_PART_SLUG = 'clanbite-team-profile-header';

	/**
	 * Cached {@see \WP_Block_Template} for {@see Teams::TEAM_PROFILE_HEADER_TEMPLATE_PART_SLUG} (per request).
	 *
	 * @var \WP_Block_Template|null
	 */
	protected static ?\WP_Block_Template $team_profile_header_template_part_cache = null;

	/**
	 * Teams admin settings manager.
	 *
	 * @var Admin
	 */
	protected Admin $admin;

	/**
	 * Team entity persistence (filtered via `clanbite_team_data_store`).
	 *
	 * @var Team_Data_Store|null
	 */
	protected ?Team_Data_Store $team_data_store = null;

	/**
	 * Sets up our extension loader.
	 */
	public function __construct() {
		parent::__construct(
			'Teams',
			'clanbite_teams',
			'Adds team functionality.',
			'',
			'1.0.0',
			array( 'clanbite_players' )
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
		add_filter( 'clanbite_official_registered_extensions', array( $this, 'register_extension' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run_installer(): void {}

	/**
	 * {@inheritDoc}
	 */
	public function run_uninstaller(): void {}

	/**
	 * {@inheritDoc}
	 */
	public function run_updater(): void {}

	/**
	 * {@inheritDoc}
	 */
	public function run(): void {
		$this->admin = new Admin();

		add_action( 'user_register', array( $this, 'sync_default_team_rosters_on_user_register' ), 20 );
		add_action( 'wp_login', array( $this, 'sync_default_team_rosters_on_wp_login' ), 10, 2 );

		$team_mode = $this->get_team_mode();

		/**
		 * Fires after teams mode has been resolved.
		 *
		 * @param string $team_mode Team mode slug.
		 * @param Teams  $extension Teams extension instance.
		 */
		do_action( 'clanbite_teams_mode_loaded', $team_mode, $this );

		/**
		 * Dynamic teams mode hook for mode-specific boot behavior.
		 *
		 * @param Teams $extension Teams extension instance.
		 */
		do_action( "clanbite_teams_mode_{$team_mode}", $this );

		// After `clanbite_team` rewrites register (init:10) so `teams/create` wins over `teams/([^/]+)`.
		// After WordPress has looked in the theme, so a theme's own copy of the template part is used instead of ours.
		add_filter( 'get_block_file_template', array( $this, 'filter_pre_get_block_file_template_team_profile_header' ), 10, 3 );
		add_filter( 'get_block_templates', array( $this, 'filter_get_block_templates_include_team_profile_header' ), 10, 3 );
		add_action( 'init', array( $this, 'register_team_front_routes' ), 15 );
		add_action( 'init', array( $this, 'register_team_post_type' ), 10 );
		add_action( 'init', array( $this, 'register_team_meta' ), 10 );
		add_action( 'init', array( $this, 'register_team_blocks' ), 10 );
		add_action( 'init', array( $this, 'register_team_templates' ), 10 );
		add_action( 'init', array( $this, 'register_player_teams_tab' ), 12 );
		// Extensions can start after `after_setup_theme` has run; waiting for it then would never register the sizes.
		if ( did_action( 'after_setup_theme' ) ) {
			$this->register_team_image_sizes();
		} else {
			add_action( 'after_setup_theme', array( $this, 'register_team_image_sizes' ) );
		}
		add_action( 'admin_post_clanbite_create_team', array( $this, 'handle_create_team' ) );
		add_action( 'admin_post_nopriv_clanbite_create_team', array( $this, 'handle_create_team' ) );
		add_action( 'admin_post_clanbite_save_team_manage', array( $this, 'handle_save_team_manage' ) );
		add_action( 'admin_post_nopriv_clanbite_save_team_manage', array( $this, 'handle_save_team_manage_nopriv' ) );
		add_action( 'admin_post_clanbite_delete_team', array( $this, 'handle_delete_team' ) );
		add_action( 'admin_post_nopriv_clanbite_delete_team', array( $this, 'handle_delete_team_nopriv' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_team_editor_assets' ) );
		add_action( 'wp_ajax_clanbite_team_invite_search', array( $this, 'ajax_team_invite_search' ) );
		add_action( 'wp_ajax_clanbite_save_team_media', array( $this, 'ajax_save_team_media' ) );
		$this->get_invites()->register();

		// Register notification action handlers for team invites.
		add_filter( 'clanbite_notification_action_handler', array( $this, 'handle_notification_actions' ), 10, 5 );
		add_action( 'init', array( $this, 'integrate_team_preferences' ), 5 );
		add_filter( 'query_vars', array( $this, 'register_team_query_vars' ) );
		add_filter( 'request', array( $this, 'filter_request_for_team_virtual_pages' ), 99 );
		add_action( 'parse_query', array( $this, 'parse_query_for_team_virtual_pages' ) );
		add_filter( 'posts_pre_query', array( $this, 'posts_pre_query_team_virtual_pages' ), 10, 2 );
		add_filter( 'template_include', array( $this, 'maybe_load_team_virtual_templates' ), 100 );
		add_action( 'wp', array( $this, 'set_plugin_block_template_id_for_site_editor' ), 99 );
		add_action( 'template_redirect', array( $this, 'maybe_fix_team_create_route_404' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_fix_team_events_route_404' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_disallowed_team_virtual_actions' ), 3 );
		add_action( 'template_redirect', array( $this, 'maybe_block_banned_team_access' ), 5 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_old_team_address' ), 6 );
		add_filter( 'document_title_parts', array( $this, 'filter_team_route_title' ), 20 );
		add_action( 'update_option_clanbite_teams_settings', array( self::class, 'on_slug_setting_saved' ), 10, 2 );
		add_action( 'add_option_clanbite_teams_settings', array( self::class, 'on_slug_setting_added' ), 10, 2 );
		add_filter( 'pre_render_block', array( $this, 'prime_clanbite_team_single_loop_for_plugin_template' ), 0, 3 );
		add_filter( 'render_block_context', array( $this, 'filter_team_singular_block_context' ), 10, 3 );
		add_filter( 'get_block_templates', array( $this, 'prefer_plugin_single_clanbite_team_block_template' ), 100, 3 );
		add_filter( 'single_template', array( $this, 'maybe_single_team_template' ) );
		add_action( 'clanbite_register_settings_screens', array( $this, 'register_team_settings_screen' ) );
		add_filter( 'clanbite_settings_sections_team', array( $this, 'add_manage_sections_to_settings_screen' ), 5, 4 );
		add_action( 'clanbite_settings_after_section', array( $this, 'relay_manage_after_section' ), 10, 3 );
		add_filter( 'archive_template', array( $this, 'maybe_archive_team_template' ) );
		add_filter( 'rest_prepare_clanbite_team', array( $this, 'rest_prepare_clanbite_team_merge_meta' ), 10, 3 );
		add_action( 'add_meta_boxes', array( $this, 'add_team_events_meta_box' ) );
		add_action( 'save_post_clanbite_team', array( $this, 'save_team_events_meta_box' ), 10, 2 );
		add_filter( 'map_meta_cap', array( $this, 'map_team_front_edit_meta_cap' ), 10, 4 );
		add_filter( 'rest_pre_insert_clanbite_team', array( $this, 'rest_guard_protected_team_fields' ), 99, 2 );
		add_filter( 'wp_insert_post_data', array( $this, 'guard_protected_team_post_data' ), 99, 2 );
		add_filter( 'wp_unique_post_slug', array( $this, 'reserve_team_route_slugs' ), 10, 6 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_team_manage_form_assets' ), 20 );

		Team_Challenges::instance()->register();
		( new \Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads() )->register();
		( new \Kernowdev\Clanbite\Extensions\Teams\Team_Players_Tab() )->register();
	}

	/**
	 * Add the user to configured default team rosters after registration.
	 *
	 * @param int|string $user_id New user ID.
	 * @return void
	 */
	public function sync_default_team_rosters_on_user_register( $user_id ): void {
		$this->sync_default_team_rosters_for_user( (int) $user_id );
	}

	/**
	 * Re-apply default team rosters on login so existing accounts pick up newly configured teams.
	 *
	 * @param string   $user_login Username.
	 * @param \WP_User $user       User object.
	 * @return void
	 */
	public function sync_default_team_rosters_on_wp_login( $user_login, $user ): void {
		unset( $user_login );
		if ( ! $user instanceof \WP_User ) {
			return;
		}
		$this->sync_default_team_rosters_for_user( (int) $user->ID );
	}

	/**
	 * Apply default team roster membership for one user (member role), idempotently.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	private function sync_default_team_rosters_for_user( int $user_id ): void {
		if ( $user_id < 1 ) {
			return;
		}

		/**
		 * Whether to apply default team roster membership for this user.
		 *
		 * @param bool $run     Default true.
		 * @param int  $user_id User ID.
		 */
		if ( ! (bool) apply_filters( 'clanbite_teams_should_auto_roster_sync_user', true, $user_id ) ) {
			return;
		}

		$team_ids = clanbite_teams_global_auto_join_team_ids();
		if ( array() === $team_ids ) {
			return;
		}

		foreach ( $team_ids as $team_id ) {
			$team_id = (int) $team_id;
			if ( $team_id < 1 ) {
				continue;
			}
			$post = get_post( $team_id );
			if ( ! $post instanceof \WP_Post || 'clanbite_team' !== $post->post_type || 'publish' !== $post->post_status ) {
				continue;
			}

			$role = $this->get_team_member_role( $team_id, $user_id );
			if ( null !== $role ) {
				continue;
			}

			$map             = $this->get_team_member_roles_map( $team_id );
			$map[ $user_id ] = self::TEAM_ROLE_MEMBER;
			$this->persist_team_roles_map( $team_id, $map );
		}

		/**
		 * Fires after default team roster memberships are applied for a user.
		 *
		 * @param int $user_id User ID.
		 */
		do_action( 'clanbite_teams_auto_roster_synced', $user_id );
	}

	/**
	 * Team data store instance (swappable).
	 *
	 * @return Team_Data_Store
	 */
	public function get_team_data_store(): Team_Data_Store {
		if ( null === $this->team_data_store ) {
			$default = new Team_Data_Store_CPT( $this );
			/**
			 * Filter team persistence implementation.
			 *
			 * @param Team_Data_Store $store     Default CPT-backed store.
			 * @param Teams           $extension Teams extension instance.
			 */
			$store                 = apply_filters( 'clanbite_team_data_store', $default, $this );
			$this->team_data_store = $store instanceof Team_Data_Store ? $store : $default;
		}

		return $this->team_data_store;
	}

	/**
	 * Hydrate a {@see Team} from storage.
	 *
	 * @param int $id Team post ID.
	 * @return Team|null
	 */
	public function get_team( int $id ): ?Team {
		return $this->get_team_data_store()->read( $id );
	}

	/**
	 * Let team admins/editors update clanbite_team from the front-end manage form.
	 *
	 * @param array  $caps    Primitive caps for the user.
	 * @param string $cap     Capability name.
	 * @param int    $user_id User ID.
	 * @param array  $args    Extra args (post ID for edit_post).
	 * @return array
	 */
	public function map_team_front_edit_meta_cap( array $caps, string $cap, $user_id, array $args ): array {
		$meta_caps = array( 'add_post_meta', 'edit_post_meta', 'delete_post_meta' );
		if ( in_array( $cap, $meta_caps, true ) && isset( $args[0], $args[1] ) ) {
			// Roster roles change only through the roster itself. Compared loosely because the database matches meta keys without regard to case.
			if (
				'clanbite_team_member_roles' === strtolower( trim( (string) $args[1] ) )
				&& 'clanbite_team' === get_post_type( (int) $args[0] )
				&& ! $this->user_is_teams_site_admin( (int) $user_id )
			) {
				return array( 'do_not_allow' );
			}

			return $caps;
		}

		if ( 'edit_post' !== $cap || empty( $args ) ) {
			return $caps;
		}

		$user_id = (int) $user_id;
		$post_id = (int) $args[0];
		$post    = get_post( $post_id );
		if ( ! $post || 'clanbite_team' !== $post->post_type ) {
			return $caps;
		}

		// With front-end editing off, a WordPress role such as Author must not keep access through the team's authorship.
		if ( $this->is_team_field_restricted_user( $user_id ) && ! $this->can_edit_team_frontend( $post_id ) ) {
			return array( 'do_not_allow' );
		}

		if ( ! $this->user_can_manage_team_on_frontend( $post_id, $user_id ) ) {
			return $caps;
		}

		return array( 'read' );
	}

	/**
	 * Whether a user's access to team posts is limited to what the team manage screen offers.
	 *
	 * True for everyone except teams site admins and WordPress roles that can edit other people's posts.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	protected function is_team_field_restricted_user( int $user_id ): bool {
		return $user_id > 0
			&& ! $this->user_is_teams_site_admin( $user_id )
			&& ! user_can( $user_id, 'edit_others_posts' );
	}

	/**
	 * Team post columns the current user may not change.
	 *
	 * Team admins and editors can edit their team's post, but who owns it, whether it is published and where it lives
	 * stay with the site's own roles.
	 *
	 * @param int $team_id Team post ID.
	 * @return string[] `wp_posts` column names, empty when nothing is protected.
	 */
	protected function get_protected_team_post_fields( int $team_id ): array {
		$user_id = get_current_user_id();
		if ( ! $this->is_team_field_restricted_user( $user_id ) ) {
			return array();
		}

		$fields = array( 'post_author', 'post_status', 'post_name', 'post_password', 'post_parent', 'post_date', 'post_date_gmt' );

		/**
		 * Filters the team post columns a restricted user (such as a team admin or editor) may not change.
		 *
		 * @since 1.7.0
		 *
		 * @param string[] $fields  Protected `wp_posts` column names.
		 * @param int      $team_id Team post ID.
		 * @param int      $user_id Current user ID.
		 */
		return (array) apply_filters( 'clanbite_team_protected_post_fields', $fields, $team_id, $user_id );
	}

	/**
	 * Reject REST updates that try to change a protected team field, so the client is told rather than ignored.
	 *
	 * @param \stdClass|\WP_Error $prepared Prepared post object.
	 * @param \WP_REST_Request    $request  Request.
	 * @return \stdClass|\WP_Error
	 */
	public function rest_guard_protected_team_fields( $prepared, $request ) {
		unset( $request );

		if ( is_wp_error( $prepared ) || empty( $prepared->ID ) ) {
			return $prepared;
		}

		$current = get_post( (int) $prepared->ID );
		if ( ! $current instanceof \WP_Post ) {
			return $prepared;
		}

		foreach ( $this->get_protected_team_post_fields( $current->ID ) as $field ) {
			if ( isset( $prepared->$field ) && (string) $prepared->$field !== (string) $current->$field ) {
				return new \WP_Error(
					'clanbite_team_field_protected',
					__( 'Team managers cannot change who owns a team, its status or its address.', 'clanbite' ),
					array( 'status' => 403 )
				);
			}
		}

		return $prepared;
	}

	/**
	 * Keep protected team fields unchanged however the post is saved (wp-admin, quick edit, XML-RPC or code run for the user).
	 *
	 * Moving to and from the Trash stays possible for users who may delete the team post.
	 *
	 * @param array<string, mixed> $data    Slashed post data about to be saved.
	 * @param array<string, mixed> $postarr Original post array.
	 * @return array<string, mixed>
	 */
	public function guard_protected_team_post_data( array $data, array $postarr ): array {
		$team_id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		if ( $team_id < 1 || 'clanbite_team' !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}

		$current = get_post( $team_id );
		if ( ! $current instanceof \WP_Post || 'clanbite_team' !== $current->post_type ) {
			return $data;
		}

		$fields = $this->get_protected_team_post_fields( $team_id );
		$trash  = 'trash' === $current->post_status || 'trash' === ( $data['post_status'] ?? '' );
		if ( $trash && current_user_can( 'delete_post', $team_id ) ) {
			$fields = array_diff( $fields, array( 'post_status', 'post_name' ) );
		}

		foreach ( $fields as $field ) {
			if ( array_key_exists( $field, $data ) && isset( $current->$field ) ) {
				$data[ $field ] = wp_slash( (string) $current->$field );
			}
		}

		return $data;
	}

	/**
	 * Avoid team slugs that collide with the top-level /teams/create/ route.
	 *
	 * @param string $slug        Post slug.
	 * @param int    $post_id     Post ID.
	 * @param string $post_status Post status.
	 * @param string $post_type   Post type.
	 * @param int    $post_parent Parent post ID.
	 * @param string $original    Original slug.
	 * @return string
	 */
	public function reserve_team_route_slugs( string $slug, $post_id, $post_status, $post_type, $post_parent, $original ): string {
		unset( $post_status, $post_parent, $original );
		if ( 'clanbite_team' !== $post_type ) {
			return $slug;
		}

		if ( 'create' === $slug ) {
			return $slug . '-team';
		}

		return $slug;
	}

	/**
	 * Register user meta and (when Players profiles are on) player settings UI for team invites.
	 *
	 * @return void
	 */
	public function integrate_team_preferences(): void {
		register_meta(
			'user',
			'clanbite_open_to_team_invites',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
				'default'           => true,
				'auth_callback'     => static function ( $allowed, $meta_key, $user_id ) {
					unset( $allowed, $meta_key );
					$uid = get_current_user_id();
					$uid = (int) $uid;
					$oid = (int) $user_id;
					return $uid === $oid || current_user_can( 'edit_user', $oid );
				},
			)
		);

		$loader = clanbite()->extensions;
		if ( null === $loader ) {
			return;
		}

		$players = $loader->get( 'clanbite_players' );
		if ( ! $players instanceof Players ) {
			return;
		}

		add_filter( 'clanbite_players_settings_nav_items', array( $this, 'register_teams_player_settings_nav' ), 20 );
		add_filter( 'clanbite_players_settings_nav_teams_sub_items', array( $this, 'register_teams_player_settings_sub_nav' ) );
		add_action( 'clanbite_player_settings_panel_teams-preferences', array( $this, 'render_player_team_preferences_panel' ) );
		add_action( 'clanbite_save_player_settings', array( $this, 'save_player_team_preferences' ), 15, 4 );
	}

	/**
	 * Register teams player settings nav.
	 *
	 * @param array<string, array<string, string>> $items Nav items.
	 * @return array<string, array<string, string>>
	 */
	public function register_teams_player_settings_nav( array $items ): array {
		$items['teams'] = array(
			'label'       => __( 'Teams', 'clanbite' ),
			'description' => __( 'Invites and team visibility', 'clanbite' ),
		);

		return $items;
	}

	/**
	 * Register teams player settings sub nav.
	 *
	 * @param array<string, array<string, string>> $items Sub nav items.
	 * @return array<string, array<string, string>>
	 */
	public function register_teams_player_settings_sub_nav( array $items ): array {
		$items['teams-preferences'] = array(
			'label' => __( 'Preferences', 'clanbite' ),
		);

		return $items;
	}

	/**
	 * Front-end player settings: team invite preference.
	 *
	 * @return void
	 */
	public function render_player_team_preferences_panel(): void {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return;
		}

		$open = $this->user_accepts_team_invites( $user_id );
		?>
		<div class="settings-section">
			<h2 class="settings-section-title"><?php esc_html_e( 'Team invites', 'clanbite' ); ?></h2>
			<div class="settings-section-row">
				<div class="form-item">
					<div class="form-input">
						<label for="clanbite-open-to-team-invites">
							<input
								type="checkbox"
								id="clanbite-open-to-team-invites"
								name="open_to_team_invites"
								value="1"
								<?php checked( $open ); ?>
							/>
							<?php esc_html_e( 'Allow team invites', 'clanbite' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e( 'If you turn this off, you will not appear in team invite search when captains add players to a new team.', 'clanbite' ); ?>
						</p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Persist team invite preference from player settings save.
	 *
	 * @param array $filtered_data Sanitized POST data (see {@see clanbite_sanitize_player_settings_post_array()}).
	 * @param array $data          Sanitized POST snapshot (same shape as the first argument).
	 * @param array $files         Whitelisted uploads (`profile_avatar`, `profile_cover`).
	 * @param int   $user_id       User ID.
	 * @return void
	 */
	public function save_player_team_preferences( $filtered_data, $data, $files, $user_id ): void {
		if ( ! isset( $filtered_data['open_to_team_invites'] ) ) {
			return;
		}

		$open = rest_sanitize_boolean( $filtered_data['open_to_team_invites'] );
		update_user_meta( (int) $user_id, 'clanbite_open_to_team_invites', $open ? '1' : '0' );
	}

	/**
	 * Global setting: players may belong to more than one team.
	 *
	 * @return bool
	 */
	public function allows_multiple_team_memberships(): bool {
		$mode = sanitize_key( (string) $this->get_setting( 'player_team_membership', 'multiple' ) );

		return 'single' !== $mode;
	}

	/**
	 * Count team associations for a user (default: teams they author).
	 *
	 * Third parties can raise this count via filter when they track membership elsewhere.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	public function get_user_team_membership_count( int $user_id ): int {
		$indexed = get_user_meta( $user_id, 'clanbite_team_membership_ids', true );
		if ( is_array( $indexed ) && array() !== $indexed ) {
			$count = 0;
			foreach ( $indexed as $team_id ) {
				$team_id = (int) $team_id;
				$role    = $this->get_team_member_role( $team_id, $user_id );
				if ( $role && self::TEAM_ROLE_BANNED !== $role ) {
					++$count;
				}
			}
		} else {
			$count = (int) count_user_posts( $user_id, 'clanbite_team', true );
		}

		/**
		 * Filter how many team memberships count toward global limits.
		 *
		 * @param int   $count   Membership count.
		 * @param int   $user_id User ID.
		 * @param Teams $extension Teams extension.
		 */
		return (int) apply_filters( 'clanbite_user_team_membership_count', $count, $user_id, $this );
	}

	/**
	 * Whether the user accepts unsolicited team invites (player setting).
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function user_accepts_team_invites( int $user_id ): bool {
		// A saved "no" is stored as an empty string, so only a setting that was never saved means "yes".
		$accepts = ! metadata_exists( 'user', $user_id, 'clanbite_open_to_team_invites' )
			|| rest_sanitize_boolean( get_user_meta( $user_id, 'clanbite_open_to_team_invites', true ) );

		/**
		 * Filter whether a user accepts team invites.
		 *
		 * @param bool  $accepts Whether invites are accepted.
		 * @param int   $user_id User ID.
		 * @param Teams $extension Teams extension.
		 */
		return (bool) apply_filters( 'clanbite_user_accepts_team_invites', $accepts, $user_id, $this );
	}

	/**
	 * Whether the user already has the maximum teams allowed by global settings.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function user_at_team_membership_limit( int $user_id ): bool {
		if ( $this->allows_multiple_team_memberships() ) {
			return false;
		}

		return $this->get_user_team_membership_count( $user_id ) >= 1;
	}

	/**
	 * Whether a user should appear in team invite autocomplete / pending lists.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function user_can_appear_in_team_invite_search( int $user_id ): bool {
		$can = $this->user_accepts_team_invites( $user_id )
			&& ! $this->user_at_team_membership_limit( $user_id );

		/**
		 * Filter final invite-search visibility for a user.
		 *
		 * @param bool  $can     Whether to include the user.
		 * @param int   $user_id User ID.
		 * @param Teams $extension Teams extension.
		 */
		return (bool) apply_filters( 'clanbite_user_can_appear_in_team_invite_search', $can, $user_id, $this );
	}

	/**
	 * Action slugs used for `teams/{slug}/{action}/` rewrite registration (may omit `events` when the Events extension is off).
	 *
	 * @return list<string>
	 */
	protected function get_team_front_action_slugs_for_rewrites(): array {
		$actions = array_keys( $this->get_team_front_action_rewrite_slugs() );
		if ( ! $this->events_extension_is_active() ) {
			$actions = array_values( array_diff( $actions, array( 'events' ) ) );
		}

		return $actions;
	}

	/**
	 * Whether the Events extension is enabled so team event routes and templates should resolve.
	 *
	 * @return bool
	 */
	protected function events_extension_is_active(): bool {
		return function_exists( 'clanbite_events_extension_active' ) && clanbite_events_extension_active();
	}

	/**
	 * Front routes (BuddyPress-style: component / item / action).
	 *
	 * - /teams/create/ — global create (no team context).
	 * - /teams/{slug}/manage/ — team-scoped action (more actions can be registered later).
	 *
	 * @return void
	 */
	public function register_team_front_routes(): void {
		$base = '^' . preg_quote( \clanbite_teams_get_slug(), '#' ) . '/';
		add_rewrite_rule( $base . 'create/?$', 'index.php?clanbite_team_create=1', 'top' );

		$actions = $this->get_team_front_action_slugs_for_rewrites();
		foreach ( $actions as $action_slug ) {
			$action_slug = sanitize_key( (string) $action_slug );
			if ( '' === $action_slug || 'create' === $action_slug ) {
				continue;
			}
			add_rewrite_rule(
				$base . '([^/]+)/' . preg_quote( $action_slug, '/' ) . '/?$',
				'index.php?clanbite_team_slug=$matches[1]&clanbite_team_action=' . $action_slug,
				'top'
			);
		}

		if ( $this->events_extension_is_active() ) {
			// teams/{slug}/events/create/ — add event (before numeric event ID rule).
			add_rewrite_rule(
				$base . '([^/]+)/events/create/?$',
				'index.php?clanbite_team_slug=$matches[1]&clanbite_team_action=events&clanbite_team_events_sub=create',
				'top'
			);

			// teams/{slug}/events/{id}/ — single scheduled event (must be registered after the generic …/events/ rule).
			add_rewrite_rule(
				$base . '([^/]+)/events/([0-9]+)/?$',
				'index.php?clanbite_team_slug=$matches[1]&clanbite_team_action=events&clanbite_team_event_id=$matches[2]',
				'top'
			);
		}

		// Back-compat: /teams/manage/{slug}/ resolves like /teams/{slug}/manage/.
		add_rewrite_rule(
			$base . 'manage/([^/]+)/?$',
			'index.php?clanbite_team_slug=$matches[1]&clanbite_team_action=manage',
			'top'
		);
	}

	/**
	 * Action slugs that receive a dedicated teams/{slug}/{action}/ rewrite rule.
	 *
	 * @return array<string, string> Slug => human label (label for filters/docs only).
	 */
	public function get_team_front_action_rewrite_slugs(): array {
		$actions = array(
			'manage' => __( 'Manage', 'clanbite' ),
			'events' => __( 'Events', 'clanbite' ),
		);

		/**
		 * Register additional team front actions (BuddyPress-style URLs).
		 *
		 * Each key becomes a rewrite segment: teams/{team_slug}/{key}/
		 * Handle routing in `clanbite_team_action_dispatch` or template_include.
		 *
		 * @param array $actions Slug => label.
		 * @param Teams $extension Teams extension.
		 */
		return (array) apply_filters( 'clanbite_team_front_action_rewrite_slugs', $actions, $this );
	}

	/**
	 * Register team query vars.
	 *
	 * @param array<int|string, string> $vars Query vars.
	 * @return array<int|string, string>
	 */
	public function register_team_query_vars( array $vars ): array {
		$vars[] = 'clanbite_team_create';
		$vars[] = 'clanbite_team_action';
		$vars[] = 'clanbite_team_slug';
		$vars[] = 'clanbite_manage_team_id';
		$vars[] = 'clanbite_team_event_id';
		$vars[] = 'clanbite_team_events_sub';
		$vars[] = 'clanbite_events_team_id';
		$vars[] = 'clanbite_matches_team_id';
		$vars[] = 'clanbite_team_subpage';
		return $vars;
	}

	/**
	 * Name the create-team and team matches screens in the browser tab. They are not real pages, so WordPress has no title for them.
	 *
	 * @since 1.9.0
	 *
	 * @param mixed $title Title parts.
	 * @return mixed
	 */
	public function filter_team_route_title( $title ) {
		if ( ! is_array( $title ) || is_404() ) {
			return $title;
		}
		$name = '';
		if ( get_query_var( 'clanbite_team_create' ) ) {
			$name = __( 'Create a team', 'clanbite' );
		} elseif ( 'matches' === get_query_var( 'clanbite_team_action' ) && get_query_var( 'clanbite_matches_team_id' ) ) {
			/* translators: %s: team name. */
			$name = sprintf( __( 'Matches — %s', 'clanbite' ), get_the_title( (int) get_query_var( 'clanbite_matches_team_id' ) ) );
		}
		if ( '' !== $name ) {
			$title['title'] = $name;
			if ( ! isset( $title['site'] ) ) {
				$title['site'] = get_bloginfo( 'name', 'display' );
			}
			unset( $title['tagline'] );
		}

		return $title;
	}

	/**
	 * Send a "not found" address that uses a former team slug to the same place under the current one.
	 *
	 * @since 1.9.0
	 *
	 * @return void
	 */
	public function maybe_redirect_old_team_address(): void {
		\clanbite_url_slug_redirect_old( 'teams', \clanbite_teams_get_slug() );
	}

	/**
	 * When the team address slug changes, remember the old one and rebuild the permalinks.
	 *
	 * @since 1.9.0
	 *
	 * @param mixed $old_value Settings before.
	 * @param mixed $value     Settings now.
	 * @return void
	 */
	public static function on_slug_setting_saved( $old_value, $value ): void {
		$slug_of = static function ( $settings ): string {
			$slug = is_array( $settings ) ? (string) ( $settings['team_url_slug'] ?? '' ) : '';

			return '' === $slug ? \CLANBITE_TEAMS_DEFAULT_SLUG : $slug;
		};
		\clanbite_url_slug_changed( 'teams', $slug_of( $old_value ), $slug_of( $value ) );
	}

	/**
	 * The same for the first time the settings are saved.
	 *
	 * @since 1.9.0
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Settings.
	 * @return void
	 */
	public static function on_slug_setting_added( $option, $value ): void {
		unset( $option );
		self::on_slug_setting_saved( array(), $value );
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
	 * Answer a team subpage with "200 OK". WordPress marks these virtual pages as not found because no post matches them, so
	 * without this the page shows but browsers, caches and search engines are told it does not exist. Call it only once the
	 * subpage has passed its own checks.
	 *
	 * @return void
	 */
	private function mark_team_route_found(): void {
		global $wp_query;

		if ( $wp_query instanceof \WP_Query && $wp_query->is_404() ) {
			$wp_query->is_404 = false;
			status_header( 200 );
			nocache_headers();
		}
	}

	/**
	 * Remove query vars that would resolve to a post/page and conflict with virtual team routes.
	 *
	 * @param array<string, mixed> $query_vars Query variables.
	 * @return array<string, mixed>
	 */
	protected function strip_conflicting_query_vars_for_team_virtual_routes( array $query_vars ): array {
		foreach ( array( 'pagename', 'name', 'page_id', 'p', 'attachment', 'attachment_id', 'year', 'monthnum', 'day', 'feed', 'post_type', 'clanbite_team', 'error' ) as $key ) {
			unset( $query_vars[ $key ] );
		}

		return $query_vars;
	}

	/**
	 * Force team virtual query vars from the URL when rewrite rules did not match (flush/order issues).
	 *
	 * Merges into existing `$query_vars` — replacing the entire array breaks core query resolution and can yield 404s.
	 *
	 * @param array<string, mixed> $query_vars Query variables.
	 * @return array<string, mixed>
	 */
	public function filter_request_for_team_virtual_pages( array $query_vars ): array {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $query_vars;
		}

		if ( ! empty( $query_vars['clanbite_team_action'] ) || ! empty( $query_vars['clanbite_team_create'] ) ) {
			return $query_vars;
		}

		$path = \clanbite_teams_route_path( $this->get_canonical_request_path() );
		if ( '' === $path ) {
			return $query_vars;
		}

		if ( 'teams/create' === $path || str_starts_with( $path, 'teams/create/' ) ) {
			$query_vars['clanbite_team_create'] = '1';

			return $this->strip_conflicting_query_vars_for_team_virtual_routes( $query_vars );
		}

		if ( preg_match( '#^teams/manage/([^/]+)/?$#', $path, $m ) ) {
			$query_vars['clanbite_team_slug']   = $m[1];
			$query_vars['clanbite_team_action'] = 'manage';

			return $this->strip_conflicting_query_vars_for_team_virtual_routes( $query_vars );
		}

		if ( $this->events_extension_is_active() ) {
			if ( preg_match( '#^teams/([^/]+)/events/create/?$#', $path, $m ) ) {
				$query_vars['clanbite_team_slug']       = $m[1];
				$query_vars['clanbite_team_action']     = 'events';
				$query_vars['clanbite_team_events_sub'] = 'create';

				return $this->strip_conflicting_query_vars_for_team_virtual_routes( $query_vars );
			}

			if ( preg_match( '#^teams/([^/]+)/events/([0-9]+)/?$#', $path, $m ) ) {
				$query_vars['clanbite_team_slug']     = $m[1];
				$query_vars['clanbite_team_action']   = 'events';
				$query_vars['clanbite_team_event_id'] = $m[2];

				return $this->strip_conflicting_query_vars_for_team_virtual_routes( $query_vars );
			}
		}

		$actions = $this->get_team_front_action_slugs_for_rewrites();
		foreach ( $actions as $action_slug ) {
			$action_slug = sanitize_key( (string) $action_slug );
			if ( '' === $action_slug || 'create' === $action_slug ) {
				continue;
			}
			$quoted = preg_quote( $action_slug, '#' );
			if ( preg_match( '#^teams/([^/]+)/' . $quoted . '/?$#', $path, $m ) ) {
				$query_vars['clanbite_team_slug']   = $m[1];
				$query_vars['clanbite_team_action'] = $action_slug;

				return $this->strip_conflicting_query_vars_for_team_virtual_routes( $query_vars );
			}
		}

		return $query_vars;
	}

	/**
	 * If core still marked /teams/create as 404, recover before templates load (rewrite flush / ordering edge cases).
	 * Does not depend on team directory mode; create is always available when Teams is enabled.
	 *
	 * @return void
	 */
	public function maybe_fix_team_create_route_404(): void {
		if ( ! is_404() ) {
			return;
		}

		$path = \clanbite_teams_route_path( $this->get_canonical_request_path() );
		if ( 'teams/create' !== $path && ! str_starts_with( $path, 'teams/create/' ) ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $this->get_team_create_url() ) );
			exit;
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

		set_query_var( 'clanbite_team_create', '1' );
	}

	/**
	 * If core still marked /teams/{slug}/events/ as 404, recover before templates load (rewrite flush / ordering edge cases).
	 *
	 * Does not require team directory mode (unlike {@see maybe_fix_team_create_route_404}); events list URLs are public.
	 *
	 * @return void
	 */
	public function maybe_fix_team_events_route_404(): void {
		if ( ! is_404() ) {
			return;
		}

		if ( ! $this->events_extension_is_active() ) {
			return;
		}

		$path       = \clanbite_teams_route_path( $this->get_canonical_request_path() );
		$slug       = '';
		$event_id   = 0;
		$events_sub = '';

		if ( preg_match( '#^teams/([^/]+)/events/([0-9]+)/?$#', $path, $m ) ) {
			$slug     = $m[1];
			$event_id = (int) $m[2];
		} elseif ( preg_match( '#^teams/([^/]+)/events/create/?$#', $path, $m ) ) {
			$slug       = $m[1];
			$events_sub = 'create';
		} elseif ( preg_match( '#^teams/([^/]+)/events/?$#', $path, $m ) ) {
			$slug = $m[1];
		} else {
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

		set_query_var( 'clanbite_team_slug', $slug );
		set_query_var( 'clanbite_team_action', 'events' );
		if ( $event_id > 0 ) {
			set_query_var( 'clanbite_team_event_id', $event_id );
		}
		if ( '' !== $events_sub ) {
			set_query_var( 'clanbite_team_events_sub', $events_sub );
		}
	}

	/**
	 * When an extension disables its team profile subpage, redirect virtual URLs to the public team profile.
	 *
	 * @return void
	 */
	public function maybe_redirect_disallowed_team_virtual_actions(): void {
		$action = sanitize_key( (string) get_query_var( 'clanbite_team_action' ) );
		if ( '' === $action ) {
			return;
		}

		if ( 'events' === $action ) {
			$allowed = function_exists( 'clanbite_events_extension_active' ) && clanbite_events_extension_active()
				&& function_exists( 'clanbite_events_subpage_team_enabled' ) && clanbite_events_subpage_team_enabled();
			if ( $allowed ) {
				return;
			}
			$this->redirect_team_directory_slug_to_profile();
			return;
		}

		if ( 'matches' === $action ) {
			$allowed = function_exists( 'clanbite_matches' ) && clanbite_matches()
				&& function_exists( 'clanbite_matches_subpage_team_enabled' ) && clanbite_matches_subpage_team_enabled();
			if ( $allowed ) {
				return;
			}
			$this->redirect_team_directory_slug_to_profile();
		}
	}

	/**
	 * 301 from the current `clanbite_team_slug` request to the canonical team profile URL.
	 *
	 * Uses `get_permalink()` when a matching `clanbite_team` exists so the target stays aligned with
	 * the post type’s rewrite slug and any core permalink filters.
	 *
	 * @return void
	 */
	private function redirect_team_directory_slug_to_profile(): void {
		$slug = sanitize_title( (string) get_query_var( 'clanbite_team_slug' ) );
		if ( '' === $slug ) {
			return;
		}

		$url = $this->get_team_profile_url_for_slug( $slug );
		if ( '' === $url ) {
			return;
		}

		wp_safe_redirect( $url, 301 );
		exit;
	}

	/**
	 * Public profile URL for a team slug (`clanbite_team` permalink, or fallback from the registered rewrite slug).
	 *
	 * @param string $slug Post name (`post_name`).
	 * @return string Empty when the slug is invalid.
	 */
	public function get_team_profile_url_for_slug( string $slug ): string {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return '';
		}

		$post = get_page_by_path( $slug, OBJECT, 'clanbite_team' );
		if ( $post instanceof \WP_Post ) {
			$permalink = get_permalink( $post );
			$url       = is_string( $permalink ) ? $permalink : '';
		} else {
			$pto  = get_post_type_object( 'clanbite_team' );
			$base = ( $pto && is_array( $pto->rewrite ) && ! empty( $pto->rewrite['slug'] ) )
				? (string) $pto->rewrite['slug']
				: \clanbite_teams_get_slug();
			$url  = home_url( user_trailingslashit( $base . '/' . $slug ) );
		}

		/**
		 * Filter the team profile URL built from a slug (no virtual action segment).
		 *
		 * @param string $url     Full URL.
		 * @param string $slug    Sanitized `post_name`.
		 * @param Teams  $extension Teams extension instance.
		 */
		return (string) apply_filters( 'clanbite_team_profile_url_for_slug', $url, $slug, $this );
	}

	/**
	 * Stop the main query from behaving as the blog / front page for team virtual routes.
	 *
	 * @param \WP_Query $query Main query.
	 * @return void
	 */
	public function parse_query_for_team_virtual_pages( \WP_Query $query ): void {
		if ( ! $query->is_main_query() ) {
			return;
		}

		$action = $query->get( 'clanbite_team_action' );
		$create = $query->get( 'clanbite_team_create' );

		if ( '' === (string) $action && ! $create ) {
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
	 * Skip SQL for team virtual routes so the main loop is empty.
	 *
	 * @param mixed     $posts Posts or null.
	 * @param \WP_Query $query Query object.
	 * @return mixed
	 */
	public function posts_pre_query_team_virtual_pages( $posts, \WP_Query $query ) {
		if ( ! $query->is_main_query() ) {
			return $posts;
		}

		$action = $query->get( 'clanbite_team_action' );
		$create = $query->get( 'clanbite_team_create' );

		if ( '' !== (string) $action || $create ) {
			$query->found_posts   = 0;
			$query->max_num_pages = 0;
			return array();
		}

		return $posts;
	}

	/**
	 * Point the Site Editor admin-bar link at Clanbite team templates instead of the theme fallback.
	 *
	 * Virtual team URLs use PHP loaders while core may have resolved a generic theme template first.
	 *
	 * @return void
	 */
	public function set_plugin_block_template_id_for_site_editor(): void {
		if ( is_admin() || ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
			return;
		}

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core global index `$_wp_current_template_id`; must match WordPress internals.
		if ( is_singular( 'clanbite_team' ) ) {
			$GLOBALS['_wp_current_template_id'] = 'clanbite//single-clanbite_team';
		} elseif ( (int) get_query_var( 'clanbite_team_create' ) ) {
			$GLOBALS['_wp_current_template_id'] = 'clanbite//teams-create';
		} else {
			$action = sanitize_key( (string) get_query_var( 'clanbite_team_action' ) );
			if ( 'manage' === $action ) {
				$GLOBALS['_wp_current_template_id'] = 'clanbite//teams-manage';
			} elseif ( 'events' === $action && $this->events_extension_is_active() ) {
				$events_sub = sanitize_key( (string) get_query_var( 'clanbite_team_events_sub' ) );
				if ( 'create' === $events_sub ) {
					$GLOBALS['_wp_current_template_id'] = 'clanbite//teams-events-create';
				} else {
					$GLOBALS['_wp_current_template_id'] = ( (int) get_query_var( 'clanbite_team_event_id' ) > 0 )
						? 'clanbite//teams-events-single'
						: 'clanbite//teams-events';
				}
			} elseif ( 'matches' === $action
				&& function_exists( 'clanbite_matches' ) && clanbite_matches()
				&& function_exists( 'clanbite_matches_subpage_team_enabled' ) && clanbite_matches_subpage_team_enabled() ) {
				$GLOBALS['_wp_current_template_id'] = 'clanbite//teams-matches';
			}
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
	}

	/**
	 * Load virtual team templates (create / manage).
	 *
	 * @param string $template Default template path.
	 * @return string
	 */
	public function maybe_load_team_virtual_templates( string $template ): string {
		if ( (int) get_query_var( 'clanbite_team_create' ) ) {
			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( wp_login_url( $this->get_team_create_url() ) );
				exit;
			}

			$hierarchy       = array( 'teams-create.php', 'index.php' );
			$located         = locate_template( array( 'teams-create.php' ) );
			$plugin_template = clanbite()->path . 'templates/teams/teams-create.php';

			$resolved = clanbite_locate_block_or_plugin_template( $located, $plugin_template, 'teams-create', $hierarchy );

			/**
			 * Filters the template used for the create-team route.
			 *
			 * @param string $template Resolved template path.
			 */
			return (string) apply_filters(
				'clanbite_load_team_create_template',
				$resolved ? $resolved : $template
			);
		}

		$team_action = sanitize_key( (string) get_query_var( 'clanbite_team_action' ) );
		if ( '' !== $team_action ) {
			/**
			 * Filters the team pages (`/teams/{team}/{action}/`) that signed-out visitors may open.
			 *
			 * Every other action sends a visitor to the login screen first. An add-on that adds a page everyone may see (a team's awards, say)
			 * adds its action here, and must still apply its own privacy to what the page shows.
			 *
			 * @since 1.12.0
			 *
			 * @param string[] $actions Public action slugs. Default `events` and `matches`.
			 * @param Teams    $extension Teams extension.
			 */
			$public_actions = (array) apply_filters( 'clanbite_team_public_actions', array( 'events', 'matches' ), $this );
			if ( ! in_array( $team_action, $public_actions, true ) && ! is_user_logged_in() ) {
				wp_safe_redirect( wp_login_url( $this->get_current_url() ) );
				exit;
			}

			$slug = sanitize_title( (string) get_query_var( 'clanbite_team_slug' ) );
			if ( '' === $slug ) {
				return $template;
			}

			$team = get_posts(
				array(
					'name'           => $slug,
					'post_type'      => 'clanbite_team',
					'post_status'    => array( 'publish', 'draft', 'pending' ),
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);

			if ( empty( $team ) ) {
				status_header( 404 );
				nocache_headers();
				$not_found = get_404_template();
				return $not_found ? $not_found : $template;
			}

			$team_id = (int) $team[0];

			/**
			 * Fires when a team front action URL is resolved (BuddyPress-style dispatch).
			 *
			 * Use to authorize, redirect, or enqueue for custom actions from
			 * `clanbite_team_front_action_rewrite_slugs`. Return a template path
			 * from a callback on `clanbite_load_team_action_template` if needed.
			 *
			 * @param string $team_action Action slug (e.g. manage).
			 * @param int    $team_id     Team post ID.
			 * @param Teams  $extension   Teams extension.
			 */
			do_action( 'clanbite_team_action_dispatch', $team_action, $team_id, $this );

			if ( 'events' === $team_action ) {
				if ( ! $this->events_extension_is_active() ) {
					status_header( 404 );
					nocache_headers();
					$not_found = get_404_template();
					return $not_found ? $not_found : $template;
				}
				if ( function_exists( 'clanbite_events_are_enabled_for_team' ) && ! clanbite_events_are_enabled_for_team( $team_id ) ) {
					status_header( 404 );
					nocache_headers();
					$not_found = get_404_template();
					return $not_found ? $not_found : $template;
				}

				set_query_var( 'clanbite_events_team_id', $team_id );

				$events_sub = sanitize_key( (string) get_query_var( 'clanbite_team_events_sub' ) );
				if ( 'create' === $events_sub ) {
					if ( ! is_user_logged_in() ) {
						wp_safe_redirect( wp_login_url( $this->get_current_url() ) );
						exit;
					}
					if ( ! $this->user_can_manage_team_on_frontend( $team_id ) ) {
						$back = $this->get_team_action_url( $team_id, 'events' );
						wp_safe_redirect( $back ? $back : home_url( '/' ) );
						exit;
					}

					$hierarchy       = array( 'teams-events-create.php', 'index.php' );
					$located         = locate_template( array( 'teams-events-create.php' ) );
					$plugin_template = clanbite()->path . 'templates/teams/teams-events-create.php';

					return (string) apply_filters(
						'clanbite_load_team_action_template',
						clanbite_locate_block_or_plugin_template( $located, $plugin_template, 'teams-events-create', $hierarchy ),
						$team_action,
						$team_id,
						$this
					);
				}

				$event_id = (int) get_query_var( 'clanbite_team_event_id' );
				if ( $event_id > 0 ) {
					$hierarchy       = array( 'teams-events-single.php', 'index.php' );
					$located         = locate_template( array( 'teams-events-single.php' ) );
					$plugin_template = clanbite()->path . 'templates/teams/teams-events-single.php';

					return (string) apply_filters(
						'clanbite_load_team_action_template',
						clanbite_locate_block_or_plugin_template( $located, $plugin_template, 'teams-events-single', $hierarchy ),
						$team_action,
						$team_id,
						$this
					);
				}

				$hierarchy       = array( 'teams-events.php', 'index.php' );
				$located         = locate_template( array( 'teams-events.php' ) );
				$plugin_template = clanbite()->path . 'templates/teams/teams-events.php';

				return (string) apply_filters(
					'clanbite_load_team_action_template',
					clanbite_locate_block_or_plugin_template( $located, $plugin_template, 'teams-events', $hierarchy ),
					$team_action,
					$team_id,
					$this
				);
			}

			if ( 'matches' === $team_action ) {
				if ( ! function_exists( 'clanbite_matches' ) || ! clanbite_matches() ) {
					status_header( 404 );
					nocache_headers();
					$not_found = get_404_template();
					return $not_found ? $not_found : $template;
				}
				if ( ! function_exists( 'clanbite_matches_subpage_team_enabled' ) || ! clanbite_matches_subpage_team_enabled() ) {
					status_header( 404 );
					nocache_headers();
					$not_found = get_404_template();
					return $not_found ? $not_found : $template;
				}

				set_query_var( 'clanbite_matches_team_id', $team_id );
				$this->mark_team_route_found();

				$hierarchy       = array( 'teams-matches.php', 'index.php' );
				$located         = locate_template( array( 'teams-matches.php' ) );
				$plugin_template = clanbite()->path . 'templates/teams/teams-matches.php';

				return (string) apply_filters(
					'clanbite_load_team_action_template',
					clanbite_locate_block_or_plugin_template( $located, $plugin_template, 'teams-matches', $hierarchy ),
					$team_action,
					$team_id,
					$this
				);
			}

			if ( 'manage' === $team_action ) {
				if ( ! $this->user_can_manage_team_on_frontend( $team_id ) ) {
					wp_safe_redirect( home_url( '/' ) );
					exit;
				}

				set_query_var( 'clanbite_manage_team_id', $team_id );
				$this->mark_team_route_found();

				// Hierarchy slug must match register_block_template id segment (teams-manage), not team-manage.
				$templates = array( 'teams-manage.php', 'index.php' );
				// Only the theme's own file: a classic theme always has an `index.php`, which would replace Clanbite's screen with the blog's post list.
				$located         = locate_template( array( 'teams-manage.php' ) );
				$plugin_template = clanbite()->path . 'templates/teams/teams-manage.php';

				/**
				 * Filters the template used for the team management route.
				 *
				 * @param string                               $template  Resolved template path.
				 * @param int                                  $team_id   Team post ID.
				 * @param \Kernowdev\Clanbite\Extensions\Teams $extension Teams extension.
				 */
				$loaded = apply_filters(
					'clanbite_load_team_manage_template',
					clanbite_locate_block_or_plugin_template( $located, $plugin_template, 'teams-manage', $templates ),
					$team_id,
					$this
				);

				return (string) apply_filters(
					'clanbite_load_team_action_template',
					$loaded,
					$team_action,
					$team_id,
					$this
				);
			}

			/**
			 * Filter template for custom team actions (when not handled above).
			 *
			 * @param string $template    Current template path.
			 * @param string $team_action Action slug.
			 * @param int    $team_id     Team post ID.
			 * @param Teams  $extension   Teams extension.
			 */
			return (string) apply_filters(
				'clanbite_load_team_action_template',
				$template,
				$team_action,
				$team_id,
				$this
			);
		}

		return $template;
	}

	/**
	 * Block banned members from viewing the team on the front end.
	 *
	 * @return void
	 */
	public function maybe_block_banned_team_access(): void {
		if ( ! is_singular( 'clanbite_team' ) ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return;
		}

		if ( $this->user_is_teams_site_admin( $user_id ) ) {
			return;
		}

		$team_id = (int) get_queried_object_id();
		if ( $team_id < 1 ) {
			return;
		}

		if ( self::TEAM_ROLE_BANNED !== $this->get_team_member_role( $team_id, $user_id ) ) {
			return;
		}

		wp_safe_redirect(
			add_query_arg(
				'clanbite_team_access',
				'banned',
				home_url( '/' )
			)
		);
		exit;
	}

	/**
	 * Public URL for the create-team screen.
	 *
	 * @return string
	 */
	public function get_team_create_url(): string {
		$url = \clanbite_teams_url( 'create/' );

		/**
		 * Filters the URL of the create-team page.
		 *
		 * @param string                               $url       Create-team URL.
		 * @param \Kernowdev\Clanbite\Extensions\Teams $extension Teams extension.
		 */
		return (string) apply_filters( 'clanbite_team_create_url', $url, $this );
	}

	/**
	 * Front-end URL for a team action (e.g. manage): /teams/{slug}/{action}/.
	 *
	 * @param int    $team_id Team post ID.
	 * @param string $action  Action slug (must be registered in rewrite slugs).
	 * @return string
	 */
	public function get_team_action_url( int $team_id, string $action ): string {
		$slug = (string) get_post_field( 'post_name', $team_id );
		if ( '' === $slug ) {
			return '';
		}

		$action = sanitize_key( $action );
		if ( '' === $action ) {
			return '';
		}

		$path = user_trailingslashit( \clanbite_teams_get_slug() . '/' . $slug . '/' . $action );
		$url  = home_url( $path );

		/**
		 * Filter URL for a team front action.
		 *
		 * @param string $url      Full URL.
		 * @param int    $team_id  Team post ID.
		 * @param string $action   Action slug.
		 * @param Teams  $extension Teams extension.
		 */
		return (string) apply_filters( 'clanbite_team_action_url', $url, $team_id, $action, $this );
	}

	/**
	 * Front-end manage URL for a team.
	 *
	 * @param int $team_id Team post ID.
	 * @return string
	 */
	public function get_team_manage_url( int $team_id ): string {
		$url = $this->get_team_action_url( $team_id, 'manage' );

		/**
		 * Filters the front-end management URL of a team.
		 *
		 * @param string                               $url       Management URL.
		 * @param int                                  $team_id   Team post ID.
		 * @param \Kernowdev\Clanbite\Extensions\Teams $extension Teams extension.
		 */
		return (string) apply_filters( 'clanbite_team_manage_url', $url, $team_id, $this );
	}

	/**
	 * Current request URL for redirects.
	 *
	 * @return string
	 */
	protected function get_current_url(): string {
		if ( empty( $_SERVER['HTTP_HOST'] ) ) {
			return home_url( '/' );
		}

		$scheme = is_ssl() ? 'https' : 'http';
		$host   = sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) );
		$uri    = clanbite_sanitize_request_uri( '/' );

		return esc_url_raw( $scheme . '://' . $host . $uri );
	}

	/**
	 * Sanitize a team member role slug.
	 *
	 * @param string $role Raw role.
	 * @return string
	 */
	public function sanitize_team_member_role( string $role ): string {
		$allowed = array(
			self::TEAM_ROLE_ADMIN,
			self::TEAM_ROLE_EDITOR,
			self::TEAM_ROLE_MEMBER,
			self::TEAM_ROLE_BANNED,
		);
		$role    = sanitize_key( $role );

		return in_array( $role, $allowed, true ) ? $role : self::TEAM_ROLE_MEMBER;
	}

	/**
	 * Map of user ID => role for a team (author defaults to admin when missing from meta).
	 *
	 * @param int $team_id Team post ID.
	 * @return array<int, string>
	 */
	public function get_team_member_roles_map( int $team_id ): array {
		$raw = get_post_meta( $team_id, 'clanbite_team_member_roles', true );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$out = array();
		foreach ( $raw as $uid => $role ) {
			$uid = (int) $uid;
			if ( $uid < 1 ) {
				continue;
			}
			$out[ $uid ] = $this->sanitize_team_member_role( (string) $role );
		}

		$author = (int) get_post_field( 'post_author', $team_id );
		if ( $author && ! isset( $out[ $author ] ) ) {
			$out[ $author ] = self::TEAM_ROLE_ADMIN;
		}

		/**
		 * Filter resolved team roster map.
		 *
		 * @param array $out     User ID => role.
		 * @param int   $team_id Team post ID.
		 * @param Teams $extension Teams extension.
		 */
		return (array) apply_filters( 'clanbite_team_member_roles_map', $out, $team_id, $this );
	}

	/**
	 * Number of roster members (excluding banned by default).
	 *
	 * @param int  $team_id         Team post ID.
	 * @param bool $exclude_banned When true, do not count banned users.
	 * @return int
	 */
	public function get_team_member_count( int $team_id, bool $exclude_banned = true ): int {
		$map = $this->get_team_member_roles_map( $team_id );
		if ( empty( $map ) ) {
			return 0;
		}

		// A deleted account can still be on the roster: do not count it.
		cache_users( array_map( 'intval', array_keys( $map ) ) );

		$n = 0;
		foreach ( $map as $user_id => $role ) {
			if ( ( $exclude_banned && self::TEAM_ROLE_BANNED === $role ) || ! get_userdata( (int) $user_id ) ) {
				continue;
			}
			++$n;
		}

		/**
		 * Filters the number of members counted for a team.
		 *
		 * @param int                                  $count          Member count.
		 * @param int                                  $team_id        Team post ID.
		 * @param bool                                 $exclude_banned Whether banned members were excluded.
		 * @param \Kernowdev\Clanbite\Extensions\Teams $extension      Teams extension.
		 */
		return (int) apply_filters( 'clanbite_team_member_count', $n, $team_id, $exclude_banned, $this );
	}

	/**
	 * Role for a user on a team, or null if not on roster (and not author).
	 *
	 * @param int $team_id Team post ID.
	 * @param int $user_id User ID.
	 * @return string|null
	 */
	public function get_team_member_role( int $team_id, int $user_id ): ?string {
		$map = $this->get_team_member_roles_map( $team_id );

		return $map[ $user_id ] ?? null;
	}

	/**
	 * Whether the user bypasses roster-based team permissions (site admin or multisite super admin).
	 *
	 * On a multisite network, super admins can manage teams on any site they visit. Per-site
	 * administrators use the filtered capability (default `manage_options`).
	 *
	 * @param int|null $user_id User ID or null for the current user.
	 * @return bool
	 */
	public function user_is_teams_site_admin( ?int $user_id = null ): bool {
		$user_id = (int) ( $user_id ?? get_current_user_id() );
		if ( $user_id < 1 ) {
			return false;
		}

		if ( is_multisite() && is_super_admin( $user_id ) ) {
			return true;
		}

		/**
		 * Primitive capability required to manage any team as a site administrator.
		 *
		 * @param string $cap     Capability name. Default `manage_options`.
		 * @param int    $user_id User ID.
		 */
		$cap = (string) apply_filters( 'clanbite_teams_site_admin_capability', 'manage_options', $user_id );

		return user_can( $user_id, $cap );
	}

	/**
	 * Whether the user may open the front-end manage screen (admin or editor, not banned).
	 *
	 * @param int      $team_id Team post ID.
	 * @param int|null $user_id User ID or null for current user.
	 * @return bool
	 */
	public function user_can_manage_team_on_frontend( int $team_id, ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		if ( $user_id < 1 ) {
			return false;
		}

		if ( $this->user_is_teams_site_admin( $user_id ) ) {
			return true;
		}

		if ( ! $this->can_edit_team_frontend( $team_id ) ) {
			return false;
		}

		$role = $this->get_team_member_role( $team_id, $user_id );
		if ( ! $role || self::TEAM_ROLE_BANNED === $role ) {
			return false;
		}

		return in_array( $role, array( self::TEAM_ROLE_ADMIN, self::TEAM_ROLE_EDITOR ), true );
	}

	/**
	 * Published teams the user may manage on the front end (admin or editor roster role, or site teams admin).
	 *
	 * @param int $user_id User ID.
	 * @return array<int, int> Unique `clanbite_team` post IDs.
	 */
	public function get_user_managed_team_ids( int $user_id ): array {
		if ( $user_id < 1 ) {
			return array();
		}

		$ids = array();

		$authored = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'author'                 => $user_id,
				'posts_per_page'         => 200,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
			)
		);
		foreach ( $authored as $tid ) {
			$tid = (int) $tid;
			if ( $tid > 0 && $this->user_can_manage_team_on_frontend( $tid, $user_id ) ) {
				$ids[] = $tid;
			}
		}

		$indexed = get_user_meta( $user_id, 'clanbite_team_membership_ids', true );
		if ( is_array( $indexed ) ) {
			foreach ( array_map( 'intval', $indexed ) as $tid ) {
				if ( $tid < 1 || in_array( $tid, $ids, true ) ) {
					continue;
				}
				if ( $this->user_can_manage_team_on_frontend( $tid, $user_id ) ) {
					$ids[] = $tid;
				}
			}
		}

		/**
		 * Filter resolved managed team IDs for a user.
		 *
		 * @param array $ids     Unique team post IDs.
		 * @param int   $user_id User ID.
		 * @param Teams $extension Teams extension instance.
		 */
		$ids = (array) apply_filters( 'clanbite_user_managed_team_ids', $ids, $user_id, $this );

		return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * Whether the user is a team admin on the front end.
	 *
	 * @param int      $team_id Team post ID.
	 * @param int|null $user_id User ID or null for current user.
	 * @return bool
	 */
	public function user_is_team_admin_on_frontend( int $team_id, ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		if ( $user_id < 1 ) {
			return false;
		}

		if ( $this->user_is_teams_site_admin( $user_id ) ) {
			return true;
		}

		return self::TEAM_ROLE_ADMIN === $this->get_team_member_role( $team_id, $user_id )
			&& $this->can_edit_team_frontend( $team_id );
	}

	/**
	 * Whether the user may permanently delete the team from the front-end manage screen.
	 *
	 * Default: site/network teams admin, post author, or team roster admin.
	 *
	 * @param int      $team_id Team post ID.
	 * @param int|null $user_id User ID or null for current user.
	 * @return bool
	 */
	public function user_can_delete_team_on_frontend( int $team_id, ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		if ( $user_id < 1 ) {
			return false;
		}

		$can = false;

		if ( $this->user_is_teams_site_admin( $user_id ) ) {
			$can = true;
		} else {
			$author = (int) get_post_field( 'post_author', $team_id );
			if ( $author > 0 && $author === $user_id ) {
				$can = true;
			} elseif ( $this->user_is_team_admin_on_frontend( $team_id, $user_id ) ) {
				$can = true;
			}
		}

		/**
		 * Filter whether the user may delete a team from the front-end manage UI.
		 *
		 * @param bool $can     Whether deletion is allowed.
		 * @param int  $team_id Team post ID.
		 * @param int  $user_id User ID.
		 * @param Teams $extension Teams extension instance.
		 */
		return (bool) apply_filters( 'clanbite_user_can_delete_team_on_frontend', $can, $team_id, $user_id, $this );
	}

	/**
	 * Limit a roster submitted from the manage screen to people already on it.
	 *
	 * The screen changes roles and removes members. People join by accepting an invitation (or another approved route),
	 * so a team admin cannot add someone by posting an extra user ID.
	 *
	 * @param int                $team_id  Team post ID.
	 * @param int                $actor_id User saving the roster.
	 * @param array<int, string> $new_map  Submitted user ID to role map.
	 * @return array<int, string>
	 */
	protected function restrict_roster_submission( int $team_id, int $actor_id, array $new_map ): array {
		$current    = $this->get_team_member_roles_map( $team_id );
		$site_admin = $this->user_is_teams_site_admin( $actor_id );

		foreach ( array_keys( array_diff_key( $new_map, $current ) ) as $user_id ) {
			/**
			 * Filters whether the manage screen may add someone who is not yet on the roster, without an invitation.
			 *
			 * @since 1.7.0
			 *
			 * @param bool $allow    Default true for teams site admins only.
			 * @param int  $user_id  User being added.
			 * @param int  $team_id  Team post ID.
			 * @param int  $actor_id User saving the roster.
			 */
			if ( ! apply_filters( 'clanbite_team_manage_can_add_member_directly', $site_admin, (int) $user_id, $team_id, $actor_id ) ) {
				unset( $new_map[ $user_id ] );
			}
		}

		return $new_map;
	}

	/**
	 * Persist roster and sync per-user membership index for invite limits.
	 *
	 * @param int                $team_id Team post ID.
	 * @param array<int, string> $new_map User ID => role.
	 * @return bool False when validation fails (e.g. no admin left).
	 */
	public function persist_team_roles_map( int $team_id, array $new_map ): bool {
		$author = (int) get_post_field( 'post_author', $team_id );

		$old_raw = get_post_meta( $team_id, 'clanbite_team_member_roles', true );
		if ( ! is_array( $old_raw ) ) {
			$old_raw = array();
		}
		$old_ids = array_map( 'intval', array_keys( $old_raw ) );
		if ( $author && ! in_array( $author, $old_ids, true ) ) {
			$old_ids[] = $author;
		}

		$clean = array();
		foreach ( $new_map as $uid => $role ) {
			$uid = (int) $uid;
			if ( $uid < 1 ) {
				continue;
			}
			$clean[ $uid ] = $this->sanitize_team_member_role( (string) $role );
		}

		if ( $author && ( ! isset( $clean[ $author ] ) || self::TEAM_ROLE_BANNED === $clean[ $author ] ) ) {
			$clean[ $author ] = self::TEAM_ROLE_ADMIN;
		}

		$admin_count = 0;
		foreach ( $clean as $role ) {
			if ( self::TEAM_ROLE_ADMIN === $role ) {
				++$admin_count;
			}
		}
		if ( $admin_count < 1 ) {
			return false;
		}

		$team_entity = $this->get_team( $team_id );
		if ( ! $team_entity ) {
			return false;
		}
		$team_entity->set_member_roles( $clean );
		$this->get_team_data_store()->update( $team_entity );

		$new_ids = array_map( 'intval', array_keys( $clean ) );
		foreach ( array_unique( array_merge( $old_ids, $new_ids ) ) as $uid ) {
			$role = $clean[ $uid ] ?? null;
			if ( null === $role ) {
				$this->remove_team_from_user_membership_index( $team_id, $uid );
			} else {
				$this->sync_membership_index_for_user_team( $team_id, $uid, $role );
			}
		}

		/**
		 * Fires after a team's roster has been saved.
		 *
		 * @param int                                  $team_id   Team post ID.
		 * @param array<int,                           string>    $roster Saved roster: user ID => role slug.
		 * @param \Kernowdev\Clanbite\Extensions\Teams $extension Teams extension.
		 */
		do_action( 'clanbite_team_roster_updated', $team_id, $clean, $this );

		return true;
	}

	/**
	 * Sync membership index for user team.
	 *
	 * @param int    $team_id Team post ID.
	 * @param int    $user_id User ID.
	 * @param string $role    Role slug.
	 * @return void
	 */
	protected function sync_membership_index_for_user_team( int $team_id, int $user_id, string $role ): void {
		$ids = get_user_meta( $user_id, 'clanbite_team_membership_ids', true );
		if ( ! is_array( $ids ) ) {
			$ids = array();
		}
		$ids     = array_map( 'intval', $ids );
		$team_id = (int) $team_id;
		$pos     = array_search( $team_id, $ids, true );

		if ( self::TEAM_ROLE_BANNED === $role ) {
			if ( false !== $pos ) {
				unset( $ids[ $pos ] );
			}
		} elseif ( false === $pos ) {
			$ids[] = $team_id;
		}

		$ids = array_values( array_unique( $ids ) );
		update_user_meta( $user_id, 'clanbite_team_membership_ids', $ids );
	}

	/**
	 * Remove team from user membership index.
	 *
	 * @param int $team_id Team post ID.
	 * @param int $user_id User ID.
	 * @return void
	 */
	protected function remove_team_from_user_membership_index( int $team_id, int $user_id ): void {
		$ids = get_user_meta( $user_id, 'clanbite_team_membership_ids', true );
		if ( ! is_array( $ids ) ) {
			return;
		}
		$ids     = array_map( 'intval', $ids );
		$team_id = (int) $team_id;
		$ids     = array_values(
			array_filter(
				$ids,
				static function ( int $id ) use ( $team_id ): bool {
					return $id !== $team_id;
				}
			)
		);
		update_user_meta( $user_id, 'clanbite_team_membership_ids', $ids );
	}

	/**
	 * Collect user IDs that still reference this team in their membership index (while the team post exists).
	 *
	 * @param int $team_id Team post ID.
	 * @return array<int, int>
	 */
	protected function get_user_ids_for_team_membership_cleanup( int $team_id ): array {
		$uids   = array_map( 'intval', array_keys( $this->get_team_member_roles_map( $team_id ) ) );
		$author = (int) get_post_field( 'post_author', $team_id );
		if ( $author > 0 && ! in_array( $author, $uids, true ) ) {
			$uids[] = $author;
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $uids ) ) ) );
	}

	/**
	 * Remove this team from every affected user’s membership index (call after the team post is deleted).
	 *
	 * @param int        $team_id  Team post ID (used as the key to remove from each user’s list).
	 * @param array<int> $user_ids Users to update (from {@see get_user_ids_for_team_membership_cleanup()} while the post existed).
	 * @return void
	 */
	protected function cleanup_team_membership_index_for_team_deletion( int $team_id, array $user_ids ): void {
		foreach ( $user_ids as $uid ) {
			if ( $uid > 0 ) {
				$this->remove_team_from_user_membership_index( $team_id, $uid );
			}
		}
	}

	/**
	 * Initial roster after team creation.
	 *
	 * @param int   $team_id         New team ID.
	 * @param int   $creator_id      Creator user ID.
	 * @param array $invite_user_ids Invited user IDs (added as members).
	 * @return void
	 */
	protected function initialize_team_roster( int $team_id, int $creator_id, array $invite_user_ids ): void {
		$map = array( $creator_id => self::TEAM_ROLE_ADMIN );

		// Send invites instead of directly adding members.
		foreach ( $invite_user_ids as $inv ) {
			$inv = (int) $inv;
			if ( $inv > 0 && $inv !== $creator_id ) {
				$this->send_team_invite( $team_id, $inv, $creator_id );
			}
		}

		$this->persist_team_roles_map( $team_id, $map );
	}

	/**
	 * Invitation rules and REST routes.
	 *
	 * @return \Kernowdev\Clanbite\Extensions\Teams\Team_Invites
	 */
	public function get_invites(): \Kernowdev\Clanbite\Extensions\Teams\Team_Invites {
		require_once __DIR__ . '/class-team-invites.php';
		$this->invites ??= new \Kernowdev\Clanbite\Extensions\Teams\Team_Invites( $this );

		return $this->invites;
	}

	/**
	 * Send a team invite notification to a user.
	 *
	 * @param int $team_id    Team ID.
	 * @param int $user_id    User to invite.
	 * @param int $inviter_id User sending the invite.
	 * @return int|\WP_Error Notification ID or error.
	 */
	public function send_team_invite( int $team_id, int $user_id, int $inviter_id ) {
		if ( ! function_exists( 'clanbite_notify' ) ) {
			return new \WP_Error( 'notifications_unavailable', __( 'Notifications system not available.', 'clanbite' ) );
		}

		if ( function_exists( 'clanbite_notifications_extension_active' ) && ! clanbite_notifications_extension_active() ) {
			return new \WP_Error(
				'notifications_unavailable',
				__( 'Notifications are not available. Enable the Notifications extension under Clanbite → Extensions.', 'clanbite' )
			);
		}

		if ( in_array( $user_id, $this->get_invites()->get_pending_user_ids( $team_id ), true ) ) {
			return new \WP_Error( 'duplicate', __( 'That player already has an invitation waiting.', 'clanbite' ) );
		}

		$team      = get_post( $team_id );
		$inviter   = get_userdata( $inviter_id );
		$team_name = $team ? $team->post_title : __( 'a team', 'clanbite' );
		$team_url  = $team ? get_permalink( $team ) : '';

		// Wording is customisable under Clanbite → Settings → Teams → Messages (see clanbite_register_message()).
		$title = clanbite_get_message(
			'team_invite.title',
			array(
				'inviter' => $inviter ? clanbite_get_player_name( $inviter, array( 'context' => 'team' ) ) : __( 'Someone', 'clanbite' ),
				'team'    => $team_name,
			)
		);

		/**
		 * Fires before a team invite notification is sent.
		 *
		 * @param int $team_id    Team ID.
		 * @param int $user_id    User being invited.
		 * @param int $inviter_id User sending the invite.
		 */
		do_action( 'clanbite_before_team_invite', $team_id, $user_id, $inviter_id );

		$result = clanbite_notify(
			$user_id,
			'team_invite',
			$title,
			array(
				'actor_id'    => $inviter_id,
				'object_type' => 'team',
				'object_id'   => $team_id,
				// Waiting invitations are checked above. The built-in check would also block re-inviting after a decline.
				'dedupe'      => false,
				'url'         => $team_url,
				'actions'     => array(
					array(
						'key'             => 'accept',
						'label'           => __( 'Accept', 'clanbite' ),
						'style'           => 'primary',
						'handler'         => 'team_invite_accept',
						'status'          => 'accepted',
						'success_message' => clanbite_get_message( 'team_invite.accept_success' ),
					),
					array(
						'key'             => 'decline',
						'label'           => __( 'Decline', 'clanbite' ),
						'style'           => 'secondary',
						'handler'         => 'team_invite_decline',
						'status'          => 'declined',
						'success_message' => clanbite_get_message( 'team_invite.decline_success' ),
					),
				),
			)
		);

		if ( ! is_wp_error( $result ) ) {
			/**
			 * Fires after a team invite notification is sent.
			 *
			 * @param int $notification_id Notification ID.
			 * @param int $team_id         Team ID.
			 * @param int $user_id         User being invited.
			 * @param int $inviter_id      User sending the invite.
			 */
			do_action( 'clanbite_team_invite_sent', $result, $team_id, $user_id, $inviter_id );
		}

		return $result;
	}

	/**
	 * Handle notification actions for team-related notifications.
	 *
	 * @param array|null $result       Current result (null if not handled).
	 * @param string     $handler      Handler identifier.
	 * @param object     $notification Notification object.
	 * @param array      $action       Action configuration.
	 * @param int        $user_id      User executing the action.
	 * @return array|null Result array or null to pass to next handler.
	 */
	public function handle_notification_actions( $result, string $handler, object $notification, array $action, int $user_id ) {
		// Only handle our own handlers.
		if ( null !== $result ) {
			return $result;
		}

		switch ( $handler ) {
			case 'team_invite_accept':
				return $this->handle_team_invite_accept( $notification, $user_id );

			case 'team_invite_decline':
				return $this->handle_team_invite_decline( $notification, $user_id );

			case 'team_challenge_accept':
				return Team_Challenges::handle_notification_accept( $notification, $user_id );

			case 'team_challenge_decline':
				return Team_Challenges::handle_notification_decline( $notification, $user_id );

			default:
				return null;
		}
	}

	/**
	 * Handle team invite accept action.
	 *
	 * @param object $notification Notification object.
	 * @param int    $user_id      User accepting the invite.
	 * @return array{success: bool, message: string, redirect?: string}
	 */
	private function handle_team_invite_accept( object $notification, int $user_id ) {
		$team_id = $notification->object_id ?? 0;

		if ( $team_id <= 0 ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid team.', 'clanbite' ),
			);
		}

		$team = get_post( $team_id );
		if ( ! $team || self::POST_TYPE !== $team->post_type ) {
			return array(
				'success' => false,
				'message' => __( 'Team not found.', 'clanbite' ),
			);
		}

		// Check if user is already a member.
		$roles_map = $this->get_team_member_roles_map( $team_id );
		if ( isset( $roles_map[ $user_id ] ) ) {
			return array(
				'success' => false,
				'message' => __( 'You are already a member of this team.', 'clanbite' ),
			);
		}

		if ( ! $this->get_invites()->is_still_valid( (int) $team_id, $user_id, (int) ( $notification->actor_id ?? 0 ) ) ) {
			if ( ! empty( $notification->id ) ) {
				\Kernowdev\Clanbite\Extensions\Notification\Notification_Data_Access::update_status( (int) $notification->id, 'expired' );
			}
			return new \WP_Error( 'clanbite_invite_expired', __( 'This invitation is no longer valid.', 'clanbite' ), array( 'status' => 410 ) );
		}

		// Left pending, so the player can accept after leaving their other team.
		if ( $this->user_at_team_membership_limit( $user_id ) ) {
			return new \WP_Error( 'clanbite_invite_team_limit', __( 'You can only belong to one team. Leave your current team to accept.', 'clanbite' ), array( 'status' => 409 ) );
		}

		// Add user to team as member.
		$roles_map[ $user_id ] = self::TEAM_ROLE_MEMBER;
		$this->persist_team_roles_map( $team_id, $roles_map );

		/**
		 * Fires after a user accepts a team invite.
		 *
		 * @param int    $team_id Team ID.
		 * @param int    $user_id User who accepted.
		 * @param object $notification The notification object.
		 */
		do_action( 'clanbite_team_invite_accepted', $team_id, $user_id, $notification );

		$team_url = get_permalink( $team_id );

		return array(
			'success'  => true,
			'message'  => __( 'You have joined the team!', 'clanbite' ),
			'redirect' => '' !== (string) $team_url ? $team_url : null,
		);
	}

	/**
	 * Handle team invite decline action.
	 *
	 * @param object $notification Notification object.
	 * @param int    $user_id      User declining the invite.
	 * @return array{success: bool, message: string}
	 */
	private function handle_team_invite_decline( object $notification, int $user_id ): array {
		$team_id = $notification->object_id ?? 0;

		/**
		 * Fires after a user declines a team invite.
		 *
		 * @param int    $team_id Team ID.
		 * @param int    $user_id User who declined.
		 * @param object $notification The notification object.
		 */
		do_action( 'clanbite_team_invite_declined', $team_id, $user_id, $notification );

		return array(
			'success' => true,
			'message' => __( 'Invitation declined.', 'clanbite' ),
		);
	}

	/**
	 * Default section definitions for the front-end team manage form.
	 *
	 * @return array<string, array{title: string, priority: int, callback: callable}>
	 */
	protected function get_default_team_manage_form_sections(): array {
		return array(
			'profile'      => array(
				'title'    => __( 'Team profile', 'clanbite' ),
				'priority' => 10,
				'callback' => array( $this, 'render_team_manage_section_profile' ),
			),
			'media'        => array(
				'title'    => __( 'Team images', 'clanbite' ),
				'priority' => 15,
				'callback' => array( $this, 'render_team_manage_section_media' ),
			),
			'team_options' => array(
				'title'    => __( 'Membership & options', 'clanbite' ),
				'priority' => 20,
				'callback' => array( $this, 'render_team_manage_section_team_options' ),
			),
			'roster'       => array(
				'title'    => __( 'Members & roles', 'clanbite' ),
				'priority' => 40,
				'callback' => array( $this, 'render_team_manage_section_roster' ),
			),
		);
	}

	/**
	 * Register the team's settings screen with the shared settings component (`clanbite_register_settings_screen()`).
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function register_team_settings_screen(): void {
		\clanbite_register_settings_screen(
			'team',
			array(
				'label'      => __( 'Team settings', 'clanbite' ),
				'can_access' => fn( int $team_id, int $user_id ): bool => 'clanbite_team' === get_post_type( $team_id ) && $this->user_can_manage_team_on_frontend( $team_id, $user_id ),
				'url'        => fn( int $team_id ): string => $this->get_team_manage_url( $team_id ),
				'title'      => static fn(): string => __( 'Edit team sections', 'clanbite' ),
				'groups'     => array(
					'team'     => __( 'Team', 'clanbite' ),
					'people'   => __( 'People', 'clanbite' ),
					'settings' => __( 'Settings', 'clanbite' ),
				),
			)
		);
	}

	/**
	 * The team's sections from the older registry (`clanbite_team_manage_form_sections`, the tab and render filters), as settings sections.
	 * Anything an extension added there keeps working; sections added with `clanbite_register_settings_section( 'team', … )` win on a clash.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed  $sections Sections registered with the settings component.
	 * @param string $screen   Screen ID.
	 * @param int    $team_id  Team post ID.
	 * @param int    $user_id  Person looking.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_manage_sections_to_settings_screen( $sections, $screen = 'team', $team_id = 0, $user_id = 0 ): array {
		$sections = is_array( $sections ) ? $sections : array();
		$team_id  = (int) $team_id;
		if ( $team_id < 1 ) {
			return $sections;
		}
		$legacy       = $this->get_team_manage_form_sections( $team_id );
		$descriptions = $this->get_team_manage_tab_descriptions();
		$tabs         = array();
		foreach ( $legacy as $section_id => $section ) {
			if ( empty( $section['callback'] ) || ! is_callable( $section['callback'] ) ) {
				continue;
			}
			/** This filter is documented in inc/extensions/teams/class-extension-teams.php */
			if ( ! apply_filters( 'clanbite_team_manage_should_render_section', true, (string) $section_id, $team_id, $this ) ) {
				continue;
			}
			$tabs[] = array(
				'id'          => (string) $section_id,
				'title'       => (string) ( $section['title'] ?? '' ),
				'description' => (string) ( $descriptions[ $section_id ] ?? '' ),
			);
		}
		/**
		 * Filter tab definitions for the team settings (order and labels).
		 *
		 * Each item: `id` (section id), `title`, `description` (optional).
		 *
		 * @param array<int, array{id: string, title: string, description: string}> $tabs
		 * @param int   $team_id
		 * @param Teams $extension
		 */
		$tabs = (array) apply_filters( 'clanbite_team_manage_form_tabs', $tabs, $team_id, $this );

		$converted = array();
		$order     = 0;
		foreach ( $tabs as $tab ) {
			$id = sanitize_key( (string) ( $tab['id'] ?? '' ) );
			if ( '' === $id || empty( $legacy[ $id ]['callback'] ) || ! is_callable( $legacy[ $id ]['callback'] ) ) {
				continue;
			}
			$callback         = $legacy[ $id ]['callback'];
			$converted[ $id ] = array(
				'title'       => (string) ( $tab['title'] ?? $legacy[ $id ]['title'] ?? $id ),
				'description' => (string) ( $tab['description'] ?? '' ),
				'priority'    => ( ++$order ) * 10,
				'render'      => function ( int $id ) use ( $callback ): void {
					call_user_func( $callback, $id, $this );
				},
				'save'        => null,
				'can'         => null,
				'uploads'     => false,
				'save_label'  => '',
				'class'       => 'clanbite-team-manage-form__section clanbite-team-manage-form__section--' . sanitize_html_class( $id ),
				'group'       => array(
					'profile'      => 'team',
					'media'        => 'team',
					'roster'       => 'people',
					'team_options' => 'settings',
					'delete'       => 'settings',
				)[ $id ] ?? '',
			);
		}
		$savers = array(
			'profile'      => 'save_manage_profile',
			'media'        => 'save_manage_media',
			'team_options' => 'save_manage_options',
			'roster'       => 'save_manage_roster',
		);
		foreach ( $savers as $id => $method ) {
			if ( ! isset( $converted[ $id ] ) ) {
				continue;
			}
			$converted[ $id ]['save'] = fn( int $team_id ) => $this->{$method}( $team_id );
		}
		if ( isset( $converted['media'] ) ) {
			$converted['media']['uploads'] = true;
			$inner                         = $converted['media']['render'];
			$converted['media']['render']  = static function ( int $team_id ) use ( $inner ): void {
				// The upload helper checks this nonce (the same one the old single form carried).
				wp_nonce_field( 'clanbite_team_manage_' . $team_id, '_clanbite_team_manage_nonce' );
				$inner( $team_id );
			};
		}
		if ( isset( $converted['roster'] ) ) {
			$converted['roster']['can'] = fn( int $team_id, int $user_id ): bool => $this->user_is_team_admin_on_frontend( $team_id, $user_id );
		}

		return array_merge( $converted, $sections );
	}

	/**
	 * Keep the older "after a section" action working on the team's settings.
	 *
	 * @since 1.15.0
	 *
	 * @param string $screen    Screen ID.
	 * @param string $section   Section ID.
	 * @param int    $object_id Team post ID.
	 * @return void
	 */
	public function relay_manage_after_section( $screen, $section, $object_id ): void {
		if ( 'team' !== $screen ) {
			return;
		}
		/**
		 * Fires after a manage form section’s inner markup.
		 *
		 * @param string $section_id Section key (e.g. profile, team_options).
		 * @param int    $team_id    Team post ID.
		 * @param Teams  $extension  Teams extension instance.
		 */
		do_action( 'clanbite_team_manage_after_section', (string) $section, (int) $object_id, $this );
	}

	/**
	 * Whether the settings offer deleting the team to this person.
	 *
	 * @param int $team_id Team post ID.
	 * @return bool
	 */
	private function should_offer_team_delete( int $team_id ): bool {
		/**
		 * Filters whether the delete-team form is shown on the front-end management screen.
		 *
		 * @param bool                                 $show      Whether to show the form (defaults to the current user's delete capability).
		 * @param int                                  $team_id   Team post ID.
		 * @param \Kernowdev\Clanbite\Extensions\Teams $extension Teams extension.
		 */
		return (bool) apply_filters(
			'clanbite_team_manage_should_render_delete_form',
			$this->user_can_delete_team_on_frontend( $team_id ),
			$team_id,
			$this
		);
	}

	/**
	 * Sections for the front-end team manage form (filterable).
	 *
	 * Each section: `title` (string), `priority` (int), `callback` (callable( int $team_id, Teams $extension ): void).
	 *
	 * @param int $team_id Team post ID.
	 * @return array<string, array{title: string, priority: int, callback: callable}>
	 */
	public function get_team_manage_form_sections( int $team_id ): array {
		$sections = $this->get_default_team_manage_form_sections();
		if ( $team_id > 0 && $this->should_offer_team_delete( $team_id ) ) {
			$sections['delete_team'] = array(
				'title'    => __( 'Delete team', 'clanbite' ),
				'priority' => 90,
				'callback' => array( $this, 'render_team_manage_section_delete' ),
			);
		}

		/**
		 * Filter registered sections for the front-end team manage form.
		 *
		 * Add, remove, or reorder sections. Third-party sections should use a unique string key.
		 *
		 * @param array<string, array{title: string, priority: int, callback: callable}> $sections Section key => config.
		 * @param int                                                                      $team_id  Team post ID.
		 * @param Teams                                                                    $extension Teams extension instance.
		 */
		$sections = (array) apply_filters( 'clanbite_team_manage_form_sections', $sections, $team_id, $this );

		uasort(
			$sections,
			static function ( $a, $b ) {
				return (int) ( $a['priority'] ?? 10 ) <=> (int) ( $b['priority'] ?? 10 );
			}
		);

		return $sections;
	}

	/**
	 * Plain text for the description textarea.
	 *
	 * Descriptions saved from the block editor carry block comments and paragraph tags; showing those raw in a textarea
	 * looks broken, so they are reduced to paragraphs separated by blank lines. Other markup is left as stored.
	 *
	 * @param string $content Stored post content.
	 * @return string
	 */
	protected function get_team_description_for_form( string $content ): string {
		$content = trim( (string) preg_replace( '/<!--.*?-->/s', '', $content ) );
		if ( preg_match( '/^(?:<p>.*?<\/p>\s*)+$/s', $content ) ) {
			$content = (string) preg_replace( '/<\/p>\s*<p>/', "\n\n", $content );
			$content = (string) preg_replace( '/^<p>|<\/p>$/', '', $content );
			$content = (string) preg_replace( '/<br\s*\/?>/i', "\n", $content );
		}

		return trim( $content );
	}

	/**
	 * Team profile fields (name, code, motto, description, country, record).
	 *
	 * @param int   $team_id Team post ID.
	 * @param Teams $extension Teams extension instance.
	 * @return void
	 */
	public function render_team_manage_section_profile( int $team_id, Teams $extension ): void {
		unset( $extension );

		$post = get_post( $team_id );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$team_profile = $this->get_team( $team_id );
		$country_val  = $team_profile ? $team_profile->get_country() : '';
		?>
		<div class="clanbite-team-manage-form__fields-inner">
			<p>
				<label for="clanbite-manage-team-name"><?php esc_html_e( 'Team name', 'clanbite' ); ?></label><br />
				<input type="text" id="clanbite-manage-team-name" name="team_name" class="widefat" required value="<?php echo esc_attr( get_the_title( $team_id ) ); ?>" />
			</p>
			<p>
				<label for="clanbite-manage-team-code"><?php esc_html_e( 'Team code', 'clanbite' ); ?></label><br />
				<input type="text" id="clanbite-manage-team-code" name="team_code" class="widefat" value="<?php echo esc_attr( (string) get_post_meta( $team_id, 'clanbite_team_code', true ) ); ?>" />
			</p>
			<p>
				<label for="clanbite-manage-team-motto"><?php esc_html_e( 'Team motto', 'clanbite' ); ?></label><br />
				<input type="text" id="clanbite-manage-team-motto" name="team_motto" class="widefat" value="<?php echo esc_attr( (string) get_post_meta( $team_id, 'clanbite_team_motto', true ) ); ?>" />
			</p>
			<p>
				<label for="clanbite-manage-team-description"><?php esc_html_e( 'Description', 'clanbite' ); ?></label><br />
				<textarea id="clanbite-manage-team-description" name="team_description" class="widefat" rows="6"><?php echo esc_textarea( $this->get_team_description_for_form( (string) $post->post_content ) ); ?></textarea>
			</p>
			<p>
				<label for="clanbite-manage-team-country"><?php esc_html_e( 'Country', 'clanbite' ); ?></label><br />
				<select id="clanbite-manage-team-country" name="team_country" class="widefat">
					<option value=""><?php esc_html_e( '— Select —', 'clanbite' ); ?></option>
					<?php
					if ( function_exists( 'clanbite_players_get_countries' ) ) :
						foreach ( clanbite_players_get_countries() as $cc => $cname ) :
							?>
							<option value="<?php echo esc_attr( $cc ); ?>" <?php selected( $country_val, $cc ); ?>><?php echo esc_html( $cname ); ?></option>
							<?php
						endforeach;
					endif;
					?>
				</select>
			</p>
			<p class="clanbite-team-manage-form__record">
				<label for="clanbite-manage-team-wins"><?php esc_html_e( 'Record (wins / losses / draws)', 'clanbite' ); ?></label><br />
				<input type="number" min="0" step="1" id="clanbite-manage-team-wins" name="team_wins" class="small-text" aria-label="<?php esc_attr_e( 'Wins', 'clanbite' ); ?>" value="<?php echo esc_attr( (string) ( $team_profile ? $team_profile->get_wins() : 0 ) ); ?>" />
				<span class="description" aria-hidden="true"> / </span>
				<input type="number" min="0" step="1" id="clanbite-manage-team-losses" name="team_losses" class="small-text" aria-label="<?php esc_attr_e( 'Losses', 'clanbite' ); ?>" value="<?php echo esc_attr( (string) ( $team_profile ? $team_profile->get_losses() : 0 ) ); ?>" />
				<span class="description" aria-hidden="true"> / </span>
				<input type="number" min="0" step="1" id="clanbite-manage-team-draws" name="team_draws" class="small-text" aria-label="<?php esc_attr_e( 'Draws', 'clanbite' ); ?>" value="<?php echo esc_attr( (string) ( $team_profile ? $team_profile->get_draws() : 0 ) ); ?>" />
			</p>
			<?php if ( function_exists( 'clanbite_matches' ) && clanbite_matches() ) : ?>
				<p class="clanbite-team-manage-form__record-actions">
					<button
						type="button"
						class="wp-element-button clanbite-button clanbite-button--ghost"
						data-clanbite-action-url="<?php echo esc_url( rest_url( 'clanbite/v1/teams/' . $team_id . '/recalculate-record' ) ); ?>"
						data-clanbite-action-method="POST"
						data-clanbite-action-confirm="<?php esc_attr_e( 'Replace these numbers with the record counted from this team’s finished matches? Numbers you typed in are lost.', 'clanbite' ); ?>"
						data-clanbite-action-reload="1"
						data-clanbite-action-success-message="<?php esc_attr_e( 'Record counted from finished matches.', 'clanbite' ); ?>"
					><?php esc_html_e( 'Recalculate from matches', 'clanbite' ); ?></button>
					<span class="description"><?php esc_html_e( 'The record follows each finished match by itself. Use this to count the matches played before, or to start again.', 'clanbite' ); ?></span>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Team avatar and cover image uploads (same field names as the create-team flow).
	 *
	 * @param int   $team_id Team post ID.
	 * @param Teams $extension Teams extension instance.
	 * @return void
	 */
	public function render_team_manage_section_media( int $team_id, Teams $extension ): void {
		unset( $extension );

		// The same editor players use: choose a picture, then drag the focal point and zoom.
		\Kernowdev\Clanbite\Entity_Media::render_editor( 'team', $team_id );
	}

	/**
	 * Membership and team flags (join mode, invites, editing, bans, match challenges).
	 *
	 * @param int   $team_id Team post ID.
	 * @param Teams $extension Teams extension instance.
	 * @return void
	 */
	public function render_team_manage_section_team_options( int $team_id, Teams $extension ): void {
		unset( $extension );

		$team = $this->get_team( $team_id );
		if ( ! $team ) {
			return;
		}

		$join_modes = $this->get_team_join_modes();
		$join_value = $this->sanitize_team_join_mode( $team->get_join_mode() );
		?>
		<div class="clanbite-team-manage-form__team-options-inner">
			<p>
				<label for="clanbite-manage-team-join-mode"><?php esc_html_e( 'Join mode', 'clanbite' ); ?></label><br />
				<select id="clanbite-manage-team-join-mode" name="team_join_mode" class="widefat">
					<?php foreach ( $join_modes as $mode => $label ) : ?>
						<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $join_value, $mode ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="description"><?php esc_html_e( 'Controls how new members can join this team.', 'clanbite' ); ?></p>

			<p>
				<input type="hidden" name="team_allow_invites" value="0" />
				<label for="clanbite-manage-team-allow-invites">
					<input
						type="checkbox"
						id="clanbite-manage-team-allow-invites"
						name="team_allow_invites"
						value="1"
						<?php checked( $team->get_allow_invites() ); ?>
					/>
					<?php esc_html_e( 'Allow member invitations', 'clanbite' ); ?>
				</label>
			</p>

			<p>
				<input type="hidden" name="team_allow_frontend_edit" value="0" />
				<label for="clanbite-manage-team-allow-frontend-edit">
					<input
						type="checkbox"
						id="clanbite-manage-team-allow-frontend-edit"
						name="team_allow_frontend_edit"
						value="1"
						<?php checked( $team->get_allow_frontend_edit() ); ?>
					/>
					<?php esc_html_e( 'Allow editing this team from the front end', 'clanbite' ); ?>
				</label>
			</p>

			<p>
				<input type="hidden" name="team_allow_ban_players" value="0" />
				<label for="clanbite-manage-team-allow-ban-players">
					<input
						type="checkbox"
						id="clanbite-manage-team-allow-ban-players"
						name="team_allow_ban_players"
						value="1"
						<?php checked( $team->get_allow_ban_players() ); ?>
					/>
					<?php esc_html_e( 'Allow banning players from the roster', 'clanbite' ); ?>
				</label>
			</p>

			<p>
				<input type="hidden" name="team_accept_challenges" value="0" />
				<label for="clanbite-manage-team-accept-challenges">
					<input
						type="checkbox"
						id="clanbite-manage-team-accept-challenges"
						name="team_accept_challenges"
						value="1"
						<?php checked( $team->get_accept_challenges() ); ?>
					/>
					<?php esc_html_e( 'Allow other teams to challenge this team', 'clanbite' ); ?>
				</label>
			</p>
			<p class="description"><?php esc_html_e( 'When off, other teams can’t arrange matches with yours. Needs Matches.', 'clanbite' ); ?></p>

			<p>
				<input type="hidden" name="team_accept_guest_challenges" value="0" />
				<label for="clanbite-manage-team-accept-guest-challenges">
					<input
						type="checkbox"
						id="clanbite-manage-team-accept-guest-challenges"
						name="team_accept_guest_challenges"
						value="1"
						<?php checked( $team->get_accept_guest_challenges() ); ?>
					/>
					<?php esc_html_e( 'Allow visitors who are not signed in to challenge this team', 'clanbite' ); ?>
				</label>
			</p>
			<p class="description"><?php esc_html_e( 'Turn this off if you get unwanted challenges. People must then sign in to challenge you.', 'clanbite' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Roster table (team admins only).
	 *
	 * @param int   $team_id Team post ID.
	 * @param Teams $extension Teams extension instance.
	 * @return void
	 */
	public function render_team_manage_section_roster( int $team_id, Teams $extension ): void {
		unset( $extension );

		if ( ! $this->user_is_team_admin_on_frontend( $team_id ) ) {
			return;
		}

		$map   = $this->get_team_member_roles_map( $team_id );
		$roles = array(
			self::TEAM_ROLE_ADMIN  => __( 'Admin', 'clanbite' ),
			self::TEAM_ROLE_EDITOR => __( 'Editor', 'clanbite' ),
			self::TEAM_ROLE_MEMBER => __( 'Member', 'clanbite' ),
			self::TEAM_ROLE_BANNED => __( 'Banned', 'clanbite' ),
		);
		?>
		<div class="clanbite-team-manage-form__roster-inner">
			<table class="clanbite-team-manage-roster">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Player', 'clanbite' ); ?></th>
						<th><?php esc_html_e( 'Role', 'clanbite' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $map as $member_id => $member_role ) :
						$member = get_userdata( $member_id );
						if ( ! $member ) {
							continue;
						}
						?>
						<tr>
							<td><?php echo esc_html( clanbite_get_player_name( $member, array( 'context' => 'team' ) ) ); ?> <span class="description">(<?php echo esc_html( $member->user_login ); ?>)</span></td>
							<td>
								<?php /* translators: %s: member name. */ ?>
								<select name="member_roles[<?php echo esc_attr( (string) $member_id ); ?>]" aria-label="<?php echo esc_attr( sprintf( __( 'Role for %s', 'clanbite' ), clanbite_get_player_name( $member, array( 'context' => 'team' ) ) ) ); ?>">
									<?php foreach ( $roles as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $member_role, $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Banned members can’t view this team. A team needs at least one admin.', 'clanbite' ); ?></p>
			<?php $this->render_team_manage_invite_box( $team_id ); ?>
		</div>
		<?php
	}

	/**
	 * The invite box under the roster: player search and the invitations still waiting for a reply.
	 *
	 * Its fields have no `name` and its buttons are not submit buttons, so it never saves the surrounding manage form.
	 *
	 * @param int $team_id Team post ID.
	 * @return void
	 */
	protected function render_team_manage_invite_box( int $team_id ): void {
		$invites = $this->get_invites();
		$allowed = $invites->check_can_invite( $team_id, get_current_user_id() );
		if ( is_wp_error( $allowed ) ) {
			echo '<p class="description clanbite-team-invite__unavailable">' . esc_html( $allowed->get_error_message() ) . '</p>';
			return;
		}

		$pending = array_filter( array_map( 'get_userdata', $invites->get_pending_user_ids( $team_id ) ) );
		$context = array(
			'searchUrl' => rest_url( "clanbite/v1/teams/{$team_id}/invite-search" ),
			'inviteUrl' => rest_url( "clanbite/v1/teams/{$team_id}/invites" ),
			'restNonce' => wp_create_nonce( 'wp_rest' ),
			'i18n'      => array(
				'invite'      => __( 'Invite', 'clanbite' ),
				/* translators: %s: player name. */
				'inviteLabel' => __( 'Invite %s', 'clanbite' ),
				/* translators: %s: player name. */
				'sent'        => __( 'Invitation sent to %s.', 'clanbite' ),
				/* translators: %d: number of players. */
				'found'       => __( 'Players found: %d', 'clanbite' ),
				'none'        => __( 'No players found. Players who are already on the roster, already invited or not accepting invitations are not listed.', 'clanbite' ),
				'failed'      => __( 'Something went wrong. Please try again.', 'clanbite' ),
			),
		);
		$input   = 'clanbite-team-invite-' . $team_id;
		?>
		<div class="clanbite-team-invite" data-wp-interactive="clanbite-team-manage-form" data-wp-context="<?php echo esc_attr( (string) wp_json_encode( $context ) ); ?>">
			<h3 class="clanbite-team-invite__title"><?php esc_html_e( 'Invite players', 'clanbite' ); ?></h3>
			<label for="<?php echo esc_attr( $input ); ?>"><?php esc_html_e( 'Search by name or username', 'clanbite' ); ?></label>
			<input
				type="search"
				id="<?php echo esc_attr( $input ); ?>"
				class="clanbite-team-invite__search"
				autocomplete="off"
				aria-describedby="<?php echo esc_attr( $input ); ?>-status"
				data-wp-on--input="actions.onInviteSearch"
				data-wp-on--keydown="actions.onInviteSearchKeydown"
			/>
			<p class="clanbite-team-invite__status" id="<?php echo esc_attr( $input ); ?>-status" role="status" data-invite-status></p>
			<ul class="clanbite-team-invite__results clanbite-team-create-form__invite-suggestions" data-invite-results data-wp-on--click="actions.sendInvite" data-wp-on--keydown="actions.onInviteResultsKeydown"></ul>
			<div class="clanbite-team-invite__pending" data-invite-pending<?php echo $pending ? '' : ' hidden'; ?>>
				<h4><?php esc_html_e( 'Waiting for a reply', 'clanbite' ); ?></h4>
				<ul data-invite-pending-list>
					<?php foreach ( $pending as $user ) : ?>
						<li><?php echo esc_html( sprintf( '%1$s (%2$s)', clanbite_get_player_name( $user, array( 'context' => 'team' ) ), $user->user_login ) ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Enqueue styles and the Interactivity module for the tabbed team manage screen.
	 *
	 * Hooked to `wp_enqueue_scripts`, where the manage query var may not be set yet on block themes, so the render
	 * callback also calls it with `$force` (late-enqueued styles are printed in the footer).
	 *
	 * @param bool $force Skip the query-var check (called from the render callback).
	 * @return void
	 */
	public function maybe_enqueue_team_manage_form_assets( bool $force = false ): void {
		if ( ! $force && (int) get_query_var( 'clanbite_manage_team_id' ) < 1 ) {
			return;
		}

		$create_form_style_path = clanbite()->path . 'build/teams/team-create-form/style-index.css';
		$create_form_style_url  = clanbite()->url . 'build/teams/team-create-form/style-index.css';

		wp_enqueue_style(
			'clanbite-team-create-form-style',
			$create_form_style_url,
			array( 'clanbite-buttons', 'clanbite-forms' ),
			Main::VERSION
		);

		if ( is_readable( $create_form_style_path ) ) {
			wp_style_add_data( 'clanbite-team-create-form-style', 'path', $create_form_style_path );

			$rtl_path = str_replace( '.css', '-rtl.css', $create_form_style_path );
			if ( is_readable( $rtl_path ) ) {
				wp_style_add_data( 'clanbite-team-create-form-style', 'rtl', 'replace' );
				if ( is_rtl() ) {
					wp_style_add_data( 'clanbite-team-create-form-style', 'path', $rtl_path );
				}
			}
		}

		wp_enqueue_script_module(
			'clanbite-team-manage-form-view',
			clanbite()->url . 'build/teams/team-manage-form/view.js',
			array( '@wordpress/interactivity' ),
			Main::VERSION
		);
	}

	/**
	 * Short tab descriptions for the manage form (keyed by section id).
	 *
	 * @return array<string, string>
	 */
	protected function get_team_manage_tab_descriptions(): array {
		/**
		 * Filters the short description under each tab of the team manage form.
		 *
		 * @param array<string, string> $descriptions Section key => description.
		 */
		return (array) apply_filters(
			'clanbite_team_manage_tab_descriptions',
			array(
				'profile'      => __( 'Name, description, record', 'clanbite' ),
				'media'        => __( 'Avatar and cover images', 'clanbite' ),
				'team_options' => __( 'Join mode and permissions', 'clanbite' ),
				'roster'       => __( 'Member roles', 'clanbite' ),
				'delete_team'  => __( 'Remove this team for good', 'clanbite' ),
			)
		);
	}

	/**
	 * Render the front-end team manage UI (included from template): the shared settings screen for a team.
	 *
	 * @param int $team_id Team post ID.
	 * @return void
	 */
	public function render_frontend_team_manage( int $team_id ): void {
		if ( $team_id < 1 ) {
			return;
		}

		$post = get_post( $team_id );
		if ( ! $post || 'clanbite_team' !== $post->post_type || ! $this->user_can_manage_team_on_frontend( $team_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only status query arg after a redirect; value is `sanitize_key()`-ed.
		$manage_status = isset( $_GET['clanbite_team_manage_status'] )
			? sanitize_key( wp_unslash( $_GET['clanbite_team_manage_status'] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		/**
		 * Fires before the team manage form markup (after capability checks).
		 *
		 * @param int   $team_id Team post ID.
		 * @param Teams $extension Teams extension instance.
		 */
		do_action( 'clanbite_team_manage_form_before', $team_id, $this );

		$notices = array(
			'saved'          => array( 'is-success', __( 'Changes saved.', 'clanbite' ) ),
			'missing_name'   => array( 'is-error', __( 'Team name is required.', 'clanbite' ) ),
			'wordban'        => array( 'is-error', __( 'That text is not allowed.', 'clanbite' ) ),
			'roster_invalid' => array( 'is-error', __( 'Roster must include at least one admin.', 'clanbite' ) ),
			'delete_failed'  => array( 'is-error', __( 'Could not delete the team. Please try again.', 'clanbite' ) ),
		);
		if ( isset( $notices[ $manage_status ] ) ) {
			wp_enqueue_style( 'clanbite-forms' );
			echo '<p id="clanbite-team-manage-notice" class="clanbite-team-manage-form__notice ' . esc_attr( $notices[ $manage_status ][0] ) . '" role="' . ( 'saved' === $manage_status ? 'status' : 'alert' ) . '" tabindex="-1">' . esc_html( $notices[ $manage_status ][1] ) . '</p>';
		}

		\clanbite_render_settings_screen( 'team', $team_id );

		/**
		 * Fires after the team manage screen.
		 *
		 * @param int   $team_id Team post ID.
		 * @param Teams $extension Teams extension instance.
		 */
		do_action( 'clanbite_team_manage_form_after', $team_id, $this );
	}

	/**
	 * The "Delete team" section of the settings: its own form, because this section has no Save button.
	 *
	 * @since 1.15.0
	 *
	 * @param int $team_id Team post ID.
	 * @return void
	 */
	public function render_team_manage_section_delete( int $team_id ): void {
		?>
		<div class="clanbite-team-manage-form__danger-zone">
			<p class="description"><?php esc_html_e( 'Permanently delete this team and its settings. This cannot be undone.', 'clanbite' ); ?></p>
			<form class="clanbite-team-manage-form--delete" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'clanbite_delete_team_' . $team_id, '_clanbite_delete_team_nonce' ); ?>
				<input type="hidden" name="action" value="clanbite_delete_team" />
				<input type="hidden" name="clanbite_team_id" value="<?php echo esc_attr( (string) $team_id ); ?>" />
				<p>
					<label for="clanbite-delete-team-confirm">
						<input type="checkbox" id="clanbite-delete-team-confirm" name="clanbite_delete_team_confirm" value="1" required />
						<?php esc_html_e( 'I understand this team will be permanently deleted.', 'clanbite' ); ?>
					</label>
				</p>
				<p>
					<button type="submit" class="wp-element-button clanbite-button clanbite-button--danger clanbite-team-manage-form__delete-submit">
						<?php esc_html_e( 'Delete team permanently', 'clanbite' ); ?>
					</button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Logged-out save handler.
	 *
	 * @return void
	 */
	public function handle_save_team_manage_nopriv(): void {
		wp_safe_redirect( wp_login_url( $this->get_current_url() ) );
		exit;
	}

	/**
	 * Save the "Team profile" section: name, code, motto, description, country and record.
	 *
	 * @since 1.15.0
	 *
	 * @param int $team_id Team post ID.
	 * @return true|\WP_Error `missing_name` or `wordban` when the text is refused.
	 */
	public function save_manage_profile( int $team_id ) {
		$team_name        = clanbite_request_post_text( 'team_name' );
		$team_code        = clanbite_request_post_text( 'team_code' );
		$team_motto       = clanbite_request_post_text( 'team_motto' );
		$team_description = clanbite_request_post_html( 'team_description' );

		if ( '' === $team_name ) {
			return new \WP_Error( 'missing_name', __( 'Team name is required.', 'clanbite' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'clanbite_wordban_validate_strict_text' ) ) {
			foreach ( array_filter( array( $team_name, $team_code ), 'strlen' ) as $text ) {
				if ( clanbite_wordban_validate_strict_text( $text ) instanceof \WP_Error ) {
					return new \WP_Error( 'wordban', __( 'That text is not allowed.', 'clanbite' ), array( 'status' => 400 ) );
				}
			}
		}
		if ( function_exists( 'clanbite_wordban_mask_plain_text' ) ) {
			$team_motto = clanbite_wordban_mask_plain_text( $team_motto );
		}
		if ( function_exists( 'clanbite_wordban_mask_html_content' ) ) {
			$team_description = clanbite_wordban_mask_html_content( $team_description );
		}

		$team_entity = $this->get_team( $team_id );
		if ( ! $team_entity ) {
			return new \WP_Error( 'invalid_team', __( 'Invalid team.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$team_entity->set_name( $team_name );
		$team_entity->set_description( $team_description );
		$team_entity->set_code( $team_code );
		$team_entity->set_motto( $team_motto );
		$team_entity->set_country( $this->sanitize_team_country_input( clanbite_request_post_text( 'team_country' ) ) );
		$team_entity->set_wins( clanbite_request_post_absint( 'team_wins', 0 ) );
		$team_entity->set_losses( clanbite_request_post_absint( 'team_losses', 0 ) );
		$team_entity->set_draws( clanbite_request_post_absint( 'team_draws', 0 ) );

		/** This action is documented in this file (`clanbite_team_manage_before_save`). */
		do_action( 'clanbite_team_manage_before_save', $team_id, $team_entity, $this );
		$this->get_team_data_store()->update( $team_entity );

		return true;
	}

	/**
	 * Save the "Membership & options" section: join mode and what members and visitors may do.
	 *
	 * @since 1.15.0
	 *
	 * @param int $team_id Team post ID.
	 * @return true|\WP_Error
	 */
	public function save_manage_options( int $team_id ) {
		$team_entity = $this->get_team( $team_id );
		if ( ! $team_entity ) {
			return new \WP_Error( 'invalid_team', __( 'Invalid team.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$team_entity->set_join_mode( $this->sanitize_team_join_mode( clanbite_request_post_text( 'team_join_mode', 'open_join' ) ) );
		$team_entity->set_allow_invites( clanbite_request_post_flag( 'team_allow_invites' ) );
		$team_entity->set_allow_frontend_edit( clanbite_request_post_flag( 'team_allow_frontend_edit' ) );
		$team_entity->set_allow_ban_players( clanbite_request_post_flag( 'team_allow_ban_players' ) );
		$team_entity->set_accept_challenges( clanbite_request_post_flag( 'team_accept_challenges' ) );
		if ( clanbite_request_post_has_key( 'team_accept_guest_challenges' ) ) {
			$team_entity->set_accept_guest_challenges( clanbite_request_post_flag( 'team_accept_guest_challenges' ) );
		}

		/** This action is documented in this file (`clanbite_team_manage_before_save`). */
		do_action( 'clanbite_team_manage_before_save', $team_id, $team_entity, $this );
		$this->get_team_data_store()->update( $team_entity );

		return true;
	}

	/**
	 * Save the "Team images" section: remove or replace the avatar and the cover.
	 *
	 * @since 1.15.0
	 *
	 * @param int $team_id Team post ID.
	 * @return true
	 */
	public function save_manage_media( int $team_id ) {
		// A section saved from the settings screen carries that screen's nonce; the older all-in-one form carries the team form's.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only picks which nonce the upload helper verifies.
		if ( isset( $_POST['_clanbite_settings_nonce'] ) ) {
			return \Kernowdev\Clanbite\Entity_Media::save( 'team', $team_id, \Kernowdev\Clanbite\Settings_Screens\Renderer::nonce_action( 'team', 'media', $team_id ), '_clanbite_settings_nonce' );
		}

		return \Kernowdev\Clanbite\Entity_Media::save( 'team', $team_id, 'clanbite_team_manage_' . $team_id, '_clanbite_team_manage_nonce' );
	}

	/**
	 * Save the "Members & roles" section: who is an admin, editor or member.
	 *
	 * @since 1.15.0
	 *
	 * @param int $team_id Team post ID.
	 * @return true|\WP_Error `roster_invalid` when the team would be left without an admin.
	 */
	public function save_manage_roster( int $team_id ) {
		$user_id = get_current_user_id();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller verified the nonce (admin-post) or the REST cookie nonce.
		if ( ! $this->user_is_team_admin_on_frontend( $team_id, $user_id ) || ! isset( $_POST['member_roles'] ) || ! is_array( $_POST['member_roles'] ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed map; each role string is sanitized in the loop.
		$member_roles = wp_unslash( $_POST['member_roles'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$new_map = array();
		foreach ( $member_roles as $mid => $role ) {
			$new_map[ absint( $mid ) ] = $this->sanitize_team_member_role( sanitize_text_field( (string) $role ) );
		}
		$new_map = $this->restrict_roster_submission( $team_id, $user_id, $new_map );
		if ( ! $this->persist_team_roles_map( $team_id, $new_map ) ) {
			return new \WP_Error( 'roster_invalid', __( 'Roster must include at least one admin.', 'clanbite' ), array( 'status' => 400 ) );
		}

		return true;
	}

	/**
	 * Save team from front-end manage form.
	 *
	 * @return void
	 */
	public function handle_save_team_manage(): void {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Team ID seeds the scoped nonce action; verified immediately below via `check_admin_referer()`.
		$team_id = isset( $_POST['clanbite_team_id'] ) ? absint( wp_unslash( $_POST['clanbite_team_id'] ) ) : 0;
		if ( $team_id < 1 ) {
			wp_die( esc_html__( 'Invalid team.', 'clanbite' ), '', array( 'response' => 400 ) );
		}

		check_admin_referer( 'clanbite_team_manage_' . $team_id, '_clanbite_team_manage_nonce' );

		$user_id = get_current_user_id();
		if ( ! $this->user_can_manage_team_on_frontend( $team_id, $user_id ) ) {
			wp_die( esc_html__( 'You cannot edit this team.', 'clanbite' ), '', array( 'response' => 403 ) );
		}

		$post = get_post( $team_id );
		if ( ! $post || 'clanbite_team' !== $post->post_type ) {
			wp_die( esc_html__( 'Invalid team.', 'clanbite' ), '', array( 'response' => 400 ) );
		}

		// The same savers the settings screen uses, one per section. This handler stays for forms that still post everything at once.
		$savers = array(
			array( $this, 'save_manage_profile' ),
			array( $this, 'save_manage_options' ),
			array( $this, 'save_manage_media' ),
			array( $this, 'save_manage_roster' ),
		);
		foreach ( $savers as $saver ) {
			$result = call_user_func( $saver, $team_id );
			if ( is_wp_error( $result ) ) {
				if ( in_array( $result->get_error_code(), array( 'missing_name', 'wordban', 'roster_invalid' ), true ) ) {
					wp_safe_redirect( add_query_arg( 'clanbite_team_manage_status', $result->get_error_code(), $this->get_team_manage_url( $team_id ) ) );
					exit;
				}
				wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400 ) );
			}
		}

		wp_safe_redirect(
			add_query_arg(
				'clanbite_team_manage_status',
				'saved',
				$this->get_team_manage_url( $team_id )
			)
		);
		exit;
	}

	/**
	 * Logged-out delete handler.
	 *
	 * @return void
	 */
	public function handle_delete_team_nopriv(): void {
		wp_safe_redirect( wp_login_url( $this->get_current_url() ) );
		exit;
	}

	/**
	 * Permanently delete a team from the front-end manage form.
	 *
	 * @return void
	 */
	public function handle_delete_team(): void {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Team ID seeds the scoped delete nonce; verified on the next line.
		$team_id = isset( $_POST['clanbite_team_id'] ) ? absint( wp_unslash( $_POST['clanbite_team_id'] ) ) : 0;
		if ( $team_id < 1 ) {
			wp_die( esc_html__( 'Invalid team.', 'clanbite' ), '', array( 'response' => 400 ) );
		}

		check_admin_referer( 'clanbite_delete_team_' . $team_id, '_clanbite_delete_team_nonce' );

		$user_id = get_current_user_id();
		if ( ! $this->user_can_delete_team_on_frontend( $team_id, $user_id ) ) {
			wp_die( esc_html__( 'You cannot delete this team.', 'clanbite' ), '', array( 'response' => 403 ) );
		}

		if ( empty( $_POST['clanbite_delete_team_confirm'] ) ) {
			wp_safe_redirect(
				add_query_arg(
					'clanbite_team_manage_status',
					'delete_confirm',
					$this->get_team_manage_url( $team_id )
				)
			);
			exit;
		}

		$post = get_post( $team_id );
		if ( ! $post instanceof \WP_Post || 'clanbite_team' !== $post->post_type ) {
			wp_die( esc_html__( 'Invalid team.', 'clanbite' ), '', array( 'response' => 400 ) );
		}

		$team = $this->get_team( $team_id );
		if ( ! $team ) {
			wp_die( esc_html__( 'Invalid team.', 'clanbite' ), '', array( 'response' => 400 ) );
		}

		$membership_cleanup_user_ids = $this->get_user_ids_for_team_membership_cleanup( $team_id );

		/**
		 * Fires before a team is permanently deleted from the front-end manage UI.
		 *
		 * @param int   $team_id Team post ID.
		 * @param Teams $extension Teams extension instance.
		 */
		do_action( 'clanbite_team_before_delete', $team_id, $this );

		$deleted = $this->get_team_data_store()->delete( $team, true );

		if ( ! $deleted ) {
			wp_safe_redirect(
				add_query_arg(
					'clanbite_team_manage_status',
					'delete_failed',
					$this->get_team_manage_url( $team_id )
				)
			);
			exit;
		}

		$this->cleanup_team_membership_index_for_team_deletion( $team_id, $membership_cleanup_user_ids );

		/**
		 * Fires after a team has been permanently deleted from the front-end manage UI.
		 *
		 * @param int   $team_id Team post ID (no longer exists as a post).
		 * @param int   $user_id User who performed the deletion.
		 * @param Teams $extension Teams extension instance.
		 */
		do_action( 'clanbite_team_deleted', $team_id, $user_id, $this );

		$archive = get_post_type_archive_link( 'clanbite_team' );
		$target  = is_string( $archive ) && '' !== $archive ? $archive : home_url( '/' );

		/**
		 * Redirect URL after a successful front-end team deletion.
		 *
		 * @param string $url     Destination URL.
		 * @param int    $team_id Deleted team post ID.
		 * @param Teams  $extension Teams extension instance.
		 */
		$redirect = (string) apply_filters( 'clanbite_team_manage_after_delete_redirect', $target, $team_id, $this );

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Labels for the `clanbite_team` post type (admin list, editor chrome, admin bar, REST).
	 *
	 * @return array<string, string>
	 */
	protected function get_team_post_type_labels(): array {
		return array(
			'name'                     => _x( 'Teams', 'post type general name', 'clanbite' ),
			'singular_name'            => _x( 'Team', 'post type singular name', 'clanbite' ),
			'menu_name'                => _x( 'Teams', 'admin menu', 'clanbite' ),
			'name_admin_bar'           => _x( 'Team', 'add new on admin bar', 'clanbite' ),
			'add_new'                  => _x( 'Add New', 'team', 'clanbite' ),
			'add_new_item'             => __( 'Add New Team', 'clanbite' ),
			'new_item'                 => __( 'New Team', 'clanbite' ),
			'edit_item'                => __( 'Edit Team', 'clanbite' ),
			'view_item'                => __( 'View Team', 'clanbite' ),
			'view_items'               => __( 'View Teams', 'clanbite' ),
			'all_items'                => __( 'All Teams', 'clanbite' ),
			'search_items'             => __( 'Search Teams', 'clanbite' ),
			'not_found'                => __( 'No teams found.', 'clanbite' ),
			'not_found_in_trash'       => __( 'No teams found in Trash.', 'clanbite' ),
			'parent_item_colon'        => __( 'Parent Team:', 'clanbite' ),
			'archives'                 => __( 'Team Archives', 'clanbite' ),
			'attributes'               => __( 'Team Attributes', 'clanbite' ),
			'insert_into_item'         => __( 'Insert into team', 'clanbite' ),
			'uploaded_to_this_item'    => __( 'Uploaded to this team', 'clanbite' ),
			'featured_image'           => __( 'Team image', 'clanbite' ),
			'set_featured_image'       => __( 'Set team image', 'clanbite' ),
			'remove_featured_image'    => __( 'Remove team image', 'clanbite' ),
			'use_featured_image'       => __( 'Use as team image', 'clanbite' ),
			'filter_items_list'        => __( 'Filter teams list', 'clanbite' ),
			'filter_by_date'           => __( 'Filter teams by date', 'clanbite' ),
			'items_list_navigation'    => __( 'Teams list navigation', 'clanbite' ),
			'items_list'               => __( 'Teams list', 'clanbite' ),
			'item_published'           => __( 'Team published.', 'clanbite' ),
			'item_published_privately' => __( 'Team published privately.', 'clanbite' ),
			'item_reverted_to_draft'   => __( 'Team reverted to draft.', 'clanbite' ),
			'item_trashed'             => __( 'Team trashed.', 'clanbite' ),
			'item_scheduled'           => __( 'Team scheduled.', 'clanbite' ),
			'item_updated'             => __( 'Team updated.', 'clanbite' ),
			'item_link'                => __( 'Team Link', 'clanbite' ),
			'item_link_description'    => __( 'A link to a team.', 'clanbite' ),
		);
	}

	/**
	 * Register team post type used by team modes.
	 *
	 * @return void
	 */
	public function register_team_post_type(): void {
		$labels = $this->get_team_post_type_labels();

		register_post_type(
			'clanbite_team',
			array(
				'label'           => $labels['name'],
				'labels'          => $labels,
				'description'     => __( 'Gaming or sports teams managed by Clanbite.', 'clanbite' ),
				'public'          => true,
				'show_in_rest'    => true,
				'show_in_menu'    => 'clanbite',
				'has_archive'     => true,
				'rewrite'         => array(
					// The site owner chooses the word (Teams → Team address slug).
					'slug' => \clanbite_teams_get_slug(),
				),
				// `custom-fields` is what puts the team's meta (code, motto, country, record, options) in REST: without it the editor's Team options panel shows and edits values that are never saved.
				'supports'        => array( 'title', 'editor', 'thumbnail', 'author', 'custom-fields' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Register team option meta keys.
	 *
	 * @return void
	 */
	public function register_team_meta(): void {
		$this->register_clanbite_team_meta_key(
			'clanbite_team_join_mode',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => 'open_join',
				'sanitize_callback' => array( $this, 'sanitize_team_join_mode' ),
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_allow_invites',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_allow_frontend_edit',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_allow_ban_players',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_code',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_motto',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_avatar_id',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_cover_id',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_member_roles',
			array(
				'type'         => 'array',
				'single'       => true,
				'default'      => array(),
				'show_in_rest' => false,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_accept_challenges',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_accept_guest_challenges',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_country',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_wins',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_losses',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_draws',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
			)
		);

		$this->register_clanbite_team_meta_key(
			'clanbite_team_events_enabled',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
			)
		);
	}

	/**
	 * Meta box: per-team events toggle (requires global events enabled).
	 *
	 * @return void
	 */
	public function add_team_events_meta_box(): void {
		if ( ! function_exists( 'clanbite_events_extension_active' ) || ! clanbite_events_extension_active() ) {
			return;
		}
		if ( ! function_exists( 'clanbite_events_are_globally_enabled' ) || ! clanbite_events_are_globally_enabled() ) {
			return;
		}

		add_meta_box(
			'clanbite_team_events',
			__( 'Events', 'clanbite' ),
			array( $this, 'render_team_events_meta_box' ),
			'clanbite_team',
			'side',
			'default'
		);
	}

	/**
	 * Output the team events meta box.
	 *
	 * @param \WP_Post $post Team post.
	 * @return void
	 */
	public function render_team_events_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'clanbite_team_events_meta', 'clanbite_team_events_meta_nonce' );
		$checked = clanbite_events_entity_switch_is_on( $post->ID, 'clanbite_team_events_enabled' );
		?>
		<p>
			<label>
				<input type="checkbox" name="clanbite_team_events_enabled" value="1" <?php checked( $checked ); ?> />
				<?php esc_html_e( 'Enable scheduled events for this team', 'clanbite' ); ?>
			</label>
		</p>
		<p class="description">
			<?php esc_html_e( 'Untick to hide this team’s events and stop new ones being added.', 'clanbite' ); ?>
		</p>
		<?php
	}

	/**
	 * Save the team events meta box.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function save_team_events_meta_box( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['clanbite_team_events_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['clanbite_team_events_meta_nonce'] ) ), 'clanbite_team_events_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( 'clanbite_team' !== $post->post_type ) {
			return;
		}

		$enabled = clanbite_request_post_flag( 'clanbite_team_events_enabled' );
		update_post_meta( $post_id, 'clanbite_team_events_enabled', $enabled );
	}

	/**
	 * Register one `clanbite_team` meta key with a consistent auth callback for REST.
	 *
	 * @param string              $meta_key Meta key (e.g. clanbite_team_code).
	 * @param array<string,mixed> $args     Arguments for {@see register_post_meta()}.
	 * @return void
	 */
	protected function register_clanbite_team_meta_key( string $meta_key, array $args ): void {
		$args['auth_callback'] = array( $this, 'team_meta_auth_callback' );
		register_post_meta( 'clanbite_team', $meta_key, $args );
	}

	/**
	 * Allow reading/updating registered team meta when the user can edit the team post.
	 *
	 * {@see register_meta()} passes: `$allowed`, `$meta_key`, `$object_id`, `$user_id`, `$cap`, `$caps`.
	 *
	 * @param mixed ...$args Filter arguments from `auth_post_meta_*`.
	 * @return bool
	 */
	public function team_meta_auth_callback( ...$args ): bool {
		$object_id = isset( $args[2] ) ? (int) $args[2] : 0;

		if ( $object_id < 1 || 'clanbite_team' !== get_post_type( $object_id ) ) {
			return false;
		}

		// Full `register_meta` callback (6 args): check the target user when provided.
		if ( isset( $args[3] ) ) {
			$uid = (int) $args[3];
			if ( $uid > 0 ) {
				return user_can( $uid, 'edit_post', $object_id );
			}
		}

		return current_user_can( 'edit_post', $object_id );
	}

	/**
	 * Ensure team `meta` in REST responses includes all registered keys (helps block editor hydration).
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post     Post object.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public function rest_prepare_clanbite_team_merge_meta( $response, $post, $request ) {
		unset( $request );

		if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post || 'clanbite_team' !== $post->post_type ) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! isset( $data['meta'] ) || ! is_array( $data['meta'] ) ) {
			$data['meta'] = array();
		}

		$rest_keys = array(
			'clanbite_team_join_mode',
			'clanbite_team_allow_invites',
			'clanbite_team_allow_frontend_edit',
			'clanbite_team_allow_ban_players',
			'clanbite_team_code',
			'clanbite_team_motto',
			'clanbite_team_avatar_id',
			'clanbite_team_cover_id',
			'clanbite_team_accept_challenges',
			'clanbite_team_accept_guest_challenges',
			'clanbite_team_country',
			'clanbite_team_wins',
			'clanbite_team_losses',
			'clanbite_team_draws',
		);

		foreach ( $rest_keys as $key ) {
			if ( array_key_exists( $key, $data['meta'] ) ) {
				continue;
			}
			$raw = get_post_meta( $post->ID, $key, true );
			if ( 'clanbite_team_join_mode' === $key ) {
				$data['meta'][ $key ] = $this->sanitize_team_join_mode( $raw );
				continue;
			}
			if ( in_array( $key, array( 'clanbite_team_allow_invites', 'clanbite_team_allow_frontend_edit', 'clanbite_team_allow_ban_players', 'clanbite_team_accept_challenges', 'clanbite_team_accept_guest_challenges' ), true ) ) {
				$data['meta'][ $key ] = ( '' === $raw || null === $raw ) ? true : rest_sanitize_boolean( $raw );
				continue;
			}
			if ( in_array( $key, array( 'clanbite_team_avatar_id', 'clanbite_team_wins', 'clanbite_team_losses', 'clanbite_team_draws' ), true ) ) {
				$data['meta'][ $key ] = (int) $raw;
				continue;
			}
			$data['meta'][ $key ] = is_string( $raw ) ? $raw : (string) $raw;
		}

		$response->set_data( $data );

		return $response;
	}

	/**
	 * Re-write team meta after front-end create so DB + REST match the submitted wizard (and uploads).
	 *
	 * The data store skips empty strings; direct updates here guarantee keys exist for the editor.
	 *
	 * @param int   $team_id New team post ID.
	 * @param array $fields  Keys: code, motto, country (sanitized ISO or '').
	 * @return void
	 */
	protected function sync_team_meta_after_front_end_create( int $team_id, array $fields ): void {
		if ( $team_id < 1 ) {
			return;
		}

		update_post_meta( $team_id, 'clanbite_team_code', sanitize_text_field( (string) ( $fields['code'] ?? '' ) ) );
		update_post_meta( $team_id, 'clanbite_team_motto', sanitize_text_field( (string) ( $fields['motto'] ?? '' ) ) );

		$country = isset( $fields['country'] ) ? sanitize_text_field( (string) $fields['country'] ) : '';
		if ( '' === $country ) {
			delete_post_meta( $team_id, 'clanbite_team_country' );
		} else {
			update_post_meta( $team_id, 'clanbite_team_country', $country );
		}

		update_post_meta( $team_id, 'clanbite_team_wins', 0 );
		update_post_meta( $team_id, 'clanbite_team_losses', 0 );
		update_post_meta( $team_id, 'clanbite_team_draws', 0 );

		$team = $this->get_team( $team_id );
		if ( ! $team ) {
			return;
		}

		update_post_meta( $team_id, 'clanbite_team_join_mode', $this->sanitize_team_join_mode( $team->get_join_mode() ) );
		update_post_meta( $team_id, 'clanbite_team_allow_invites', $team->get_allow_invites() );
		update_post_meta( $team_id, 'clanbite_team_allow_frontend_edit', $team->get_allow_frontend_edit() );
		update_post_meta( $team_id, 'clanbite_team_allow_ban_players', $team->get_allow_ban_players() );
		update_post_meta( $team_id, 'clanbite_team_accept_challenges', $team->get_accept_challenges() );
		update_post_meta( $team_id, 'clanbite_team_accept_guest_challenges', $team->get_accept_guest_challenges() );
		update_post_meta( $team_id, 'clanbite_team_avatar_id', $team->get_avatar_id() );
		update_post_meta( $team_id, 'clanbite_team_cover_id', $team->get_cover_id() );
	}

	/**
	 * Enqueue block editor assets for team options panel.
	 *
	 * @return void
	 */
	public function enqueue_team_editor_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'clanbite_team' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_script(
			'clanbite-team-options-editor',
			clanbite()->url . 'assets/dist/js/admin/team-options-editor.js',
			array(
				'wp-plugins',
				'wp-editor',
				'wp-element',
				'wp-components',
				'wp-data',
				'wp-core-data',
				'wp-block-editor',
				'wp-i18n',
				'wp-hooks',
			),
			clanbite()->get_version(),
			true
		);

		$country_options = array(
			array(
				'value' => '',
				'label' => __( '— Select —', 'clanbite' ),
			),
		);
		if ( function_exists( 'clanbite_players_get_countries' ) ) {
			foreach ( clanbite_players_get_countries() as $code => $name ) {
				$country_options[] = array(
					'value' => (string) $code,
					'label' => (string) $name,
				);
			}
		}

		$defaults = array(
			'avatarUrl' => '',
			'coverUrl'  => '',
		);
		if ( function_exists( 'clanbite_teams_get_default_avatar_url' ) ) {
			$defaults['avatarUrl'] = clanbite_teams_get_default_avatar_url( 0 );
		}
		if ( function_exists( 'clanbite_teams_get_default_cover_url' ) ) {
			$defaults['coverUrl'] = clanbite_teams_get_default_cover_url( 0 );
		}

		wp_localize_script(
			'clanbite-team-options-editor',
			'clanbiteTeamEditor',
			array(
				'countries' => $country_options,
				'defaults'  => $defaults,
			)
		);
	}

	/**
	 * Validate a country code against the Players country list.
	 *
	 * @param string $raw Submitted value.
	 * @return string ISO code or empty.
	 */
	protected function sanitize_team_country_input( string $raw ): string {
		$raw = sanitize_text_field( $raw );
		if ( '' === $raw ) {
			return '';
		}

		if ( ! function_exists( 'clanbite_players_get_countries' ) ) {
			return '';
		}

		$countries = clanbite_players_get_countries();

		return isset( $countries[ $raw ] ) ? $raw : '';
	}

	/**
	 * Get allowed team join modes.
	 *
	 * @return array<string, string>
	 */
	public function get_team_join_modes(): array {
		$modes = array(
			'open_join'            => __( 'Open join', 'clanbite' ),
			'join_with_permission' => __( 'Join with permission', 'clanbite' ),
			'invite_only'          => __( 'Invite only', 'clanbite' ),
		);

		/**
		 * Filter available team join modes.
		 *
		 * @param array $modes Team join modes.
		 * @param Teams $extension Teams extension instance.
		 */
		return (array) apply_filters( 'clanbite_team_join_modes', $modes, $this );
	}

	/**
	 * Sanitize team join mode.
	 *
	 * @param mixed $value Join mode value.
	 * @return string
	 */
	public function sanitize_team_join_mode( $value ): string {
		$value = sanitize_key( (string) $value );
		$modes = array_keys( $this->get_team_join_modes() );

		if ( ! in_array( $value, $modes, true ) ) {
			return 'open_join';
		}

		return $value;
	}

	/**
	 * Get per-team option state.
	 *
	 * @param int $team_id Team post ID.
	 * @return array<string, mixed>
	 */
	public function get_team_options( int $team_id ): array {
		// A saved "no" is stored as an empty string, so only a setting that was never saved means "yes".
		$accept_challenges = ! metadata_exists( 'post', $team_id, 'clanbite_team_accept_challenges' )
			|| rest_sanitize_boolean( get_post_meta( $team_id, 'clanbite_team_accept_challenges', true ) );

		$accept_guest_challenges = ! metadata_exists( 'post', $team_id, 'clanbite_team_accept_guest_challenges' )
			|| rest_sanitize_boolean( get_post_meta( $team_id, 'clanbite_team_accept_guest_challenges', true ) );

		$team_obj = $this->get_team( $team_id );

		$options = array(
			'join_mode'               => $this->sanitize_team_join_mode( get_post_meta( $team_id, 'clanbite_team_join_mode', true ) ),
			'allow_invites'           => rest_sanitize_boolean( get_post_meta( $team_id, 'clanbite_team_allow_invites', true ) ),
			'allow_frontend_edit'     => rest_sanitize_boolean( get_post_meta( $team_id, 'clanbite_team_allow_frontend_edit', true ) ),
			'allow_ban_players'       => rest_sanitize_boolean( get_post_meta( $team_id, 'clanbite_team_allow_ban_players', true ) ),
			'accept_challenges'       => $accept_challenges,
			'accept_guest_challenges' => $accept_guest_challenges,
			'country'                 => $team_obj ? $team_obj->get_country() : '',
			'wins'                    => $team_obj ? $team_obj->get_wins() : 0,
			'losses'                  => $team_obj ? $team_obj->get_losses() : 0,
			'draws'                   => $team_obj ? $team_obj->get_draws() : 0,
		);

		/**
		 * Filter resolved team options.
		 *
		 * @param array $options Team options map.
		 * @param int   $team_id Team post ID.
		 * @param Teams $extension Teams extension instance.
		 */
		return (array) apply_filters( 'clanbite_team_options', $options, $team_id, $this );
	}

	/**
	 * Update per-team options.
	 *
	 * @param int   $team_id Team post ID.
	 * @param array $options Options map.
	 * @return void
	 */
	public function update_team_options( int $team_id, array $options ): void {
		$sanitized = array(
			'join_mode'               => $this->sanitize_team_join_mode( $options['join_mode'] ?? 'open_join' ),
			'allow_invites'           => rest_sanitize_boolean( $options['allow_invites'] ?? true ),
			'allow_frontend_edit'     => rest_sanitize_boolean( $options['allow_frontend_edit'] ?? true ),
			'allow_ban_players'       => rest_sanitize_boolean( $options['allow_ban_players'] ?? true ),
			'accept_challenges'       => rest_sanitize_boolean( $options['accept_challenges'] ?? true ),
			'accept_guest_challenges' => rest_sanitize_boolean( $options['accept_guest_challenges'] ?? true ),
		);

		$team_entity = $this->get_team( $team_id );
		if ( $team_entity ) {
			$team_entity->set_join_mode( $sanitized['join_mode'] );
			$team_entity->set_allow_invites( $sanitized['allow_invites'] );
			$team_entity->set_allow_frontend_edit( $sanitized['allow_frontend_edit'] );
			$team_entity->set_allow_ban_players( $sanitized['allow_ban_players'] );
			$team_entity->set_accept_challenges( $sanitized['accept_challenges'] );
			$team_entity->set_accept_guest_challenges( $sanitized['accept_guest_challenges'] );
			$this->get_team_data_store()->update( $team_entity );
		}

		/**
		 * Fires after team options are updated.
		 *
		 * @param int   $team_id Team post ID.
		 * @param array $sanitized Sanitized options map.
		 * @param Teams $extension Teams extension instance.
		 */
		do_action( 'clanbite_team_options_updated', $team_id, $sanitized, $this );
	}

	/**
	 * Check whether a user can join a team based on join mode.
	 *
	 * @param int $team_id Team post ID.
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function can_user_join_team( int $team_id, int $user_id ): bool {
		$options  = $this->get_team_options( $team_id );
		$can_join = 'open_join' === $options['join_mode'];

		/**
		 * Filter team join permission.
		 *
		 * @param bool  $can_join Whether user can join.
		 * @param int   $team_id Team post ID.
		 * @param int   $user_id User ID.
		 * @param array $options Team options.
		 * @param Teams $extension Teams extension instance.
		 */
		return (bool) apply_filters( 'clanbite_can_user_join_team', $can_join, $team_id, $user_id, $options, $this );
	}

	/**
	 * Check if invites are enabled for a team.
	 *
	 * @param int $team_id Team post ID.
	 * @return bool
	 */
	public function can_invite_players( int $team_id ): bool {
		$options = $this->get_team_options( $team_id );
		$allowed = (bool) $options['allow_invites'];

		/**
		 * Filters whether players can be invited to a team (defaults to the team's `allow_invites` option).
		 *
		 * @param bool                                 $allowed   Whether inviting is allowed.
		 * @param int                                  $team_id   Team post ID.
		 * @param array<string,                        mixed>     $options Team options.
		 * @param \Kernowdev\Clanbite\Extensions\Teams $extension Teams extension.
		 */
		return (bool) apply_filters( 'clanbite_team_can_invite_players', $allowed, $team_id, $options, $this );
	}

	/**
	 * Check if team can be edited from front-end.
	 *
	 * @param int $team_id Team post ID.
	 * @return bool
	 */
	public function can_edit_team_frontend( int $team_id ): bool {
		$options = $this->get_team_options( $team_id );
		$allowed = (bool) $options['allow_frontend_edit'];

		/**
		 * Filters whether a team may be edited on the front end (defaults to the team's `allow_frontend_edit` option).
		 *
		 * @param bool                                 $allowed   Whether front-end editing is allowed.
		 * @param int                                  $team_id   Team post ID.
		 * @param array<string,                        mixed>     $options Team options.
		 * @param \Kernowdev\Clanbite\Extensions\Teams $extension Teams extension.
		 */
		return (bool) apply_filters( 'clanbite_team_can_edit_frontend', $allowed, $team_id, $options, $this );
	}

	/**
	 * Check if banning players is enabled for a team.
	 *
	 * @param int $team_id Team post ID.
	 * @return bool
	 */
	public function can_ban_players( int $team_id ): bool {
		$options = $this->get_team_options( $team_id );
		$allowed = (bool) $options['allow_ban_players'];

		/**
		 * Filters whether players can be banned from a team (defaults to the team's `allow_ban_players` option).
		 *
		 * @param bool                                 $allowed   Whether banning is allowed.
		 * @param int                                  $team_id   Team post ID.
		 * @param array<string,                        mixed>     $options Team options.
		 * @param \Kernowdev\Clanbite\Extensions\Teams $extension Teams extension.
		 */
		return (bool) apply_filters( 'clanbite_team_can_ban_players', $allowed, $team_id, $options, $this );
	}

	/**
	 * Handle front-end team creation post request.
	 *
	 * @return void
	 */
	public function handle_create_team(): void {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( wp_get_referer() ? wp_get_referer() : home_url( '/' ) ) );
			exit;
		}

		check_admin_referer( 'clanbite_create_team_action', '_clanbite_create_team_nonce' );

		$user_id          = get_current_user_id();
		$team_name        = clanbite_request_post_text( 'team_name' );
		$team_code        = clanbite_request_post_text( 'team_code' );
		$team_motto       = clanbite_request_post_text( 'team_motto' );
		$team_description = clanbite_request_post_html( 'team_description' );
		$team_invites_raw = clanbite_request_post_text( 'team_invites' );
		$team_country     = $this->sanitize_team_country_input( clanbite_request_post_text( 'team_country' ) );

		if ( '' === $team_name ) {
			$this->redirect_after_team_create( false, 'missing_name' );
		}

		if ( function_exists( 'clanbite_wordban_validate_strict_text' ) ) {
			$wb = clanbite_wordban_validate_strict_text( $team_name );
			if ( $wb instanceof \WP_Error ) {
				$this->redirect_after_team_create( false, 'wordban' );
			}
			if ( '' !== $team_code ) {
				$wb = clanbite_wordban_validate_strict_text( $team_code );
				if ( $wb instanceof \WP_Error ) {
					$this->redirect_after_team_create( false, 'wordban' );
				}
			}
		}
		if ( function_exists( 'clanbite_wordban_mask_plain_text' ) ) {
			$team_motto = clanbite_wordban_mask_plain_text( $team_motto );
		}
		if ( function_exists( 'clanbite_wordban_mask_html_content' ) ) {
			$team_description = clanbite_wordban_mask_html_content( $team_description );
		}

		$team_slug = sanitize_title( $team_name );
		/**
		 * Filters the slug of a team that is about to be created.
		 *
		 * @param string $slug      Sanitized slug derived from the name.
		 * @param string $team_name Submitted team name.
		 * @param int    $user_id   Creating user ID.
		 */
		$team_slug = (string) apply_filters( 'clanbite_pre_insert_team_slug', $team_slug, $team_name, $user_id );

		/**
		 * Filters the post status of a newly created team (for example `pending` to require moderation).
		 *
		 * @param string $post_status Post status (default `publish`).
		 * @param int    $user_id     Creating user ID.
		 */
		$post_status = (string) apply_filters( 'clanbite_create_team_post_status', 'publish', $user_id );

		$team = new Team();
		$team->set_name( $team_name );
		$team->set_slug( $team_slug );
		$team->set_description( $team_description );
		$team->set_status( $post_status );
		$team->set_author_id( $user_id );
		$team->set_code( $team_code );
		$team->set_motto( $team_motto );
		$team->set_country( $team_country );
		$team->set_wins( 0 );
		$team->set_losses( 0 );
		$team->set_draws( 0 );

		if ( function_exists( 'clanbite_matches' ) && clanbite_matches() ) {
			if ( clanbite_request_post_has_key( 'team_accept_challenges' ) ) {
				$team->set_accept_challenges( clanbite_request_post_flag( 'team_accept_challenges' ) );
			} else {
				$team->set_accept_challenges( true );
			}
		} else {
			$team->set_accept_challenges( true );
		}

		$this->get_team_data_store()->create( $team );
		$new_team_id = $team->get_id();

		if ( $new_team_id < 1 ) {
			$this->redirect_after_team_create( false, 'insert_failed' );
		}

		$this->maybe_handle_team_media_upload(
			(int) $new_team_id,
			'team_avatar',
			'clanbite_team_avatar_id',
			'clanbite_create_team_action',
			'_clanbite_create_team_nonce'
		);
		$this->maybe_handle_team_media_upload(
			(int) $new_team_id,
			'team_cover',
			'clanbite_team_cover_id',
			'clanbite_create_team_action',
			'_clanbite_create_team_nonce'
		);

		$invite_tokens = array();

		if ( '' !== $team_invites_raw && $this->can_invite_players( (int) $new_team_id ) ) {
			$invite_tokens = array_filter(
				array_map(
					'absint',
					explode( ',', $team_invites_raw )
				)
			);

			/**
			 * Filter pending invite tokens parsed from create-team flow.
			 *
			 * @param array $invite_tokens Parsed invite values.
			 * @param int   $new_team_id Team post ID.
			 * @param int   $user_id Creator ID.
			 */
			$invite_tokens = (array) apply_filters( 'clanbite_team_create_invite_tokens', $invite_tokens, (int) $new_team_id, $user_id );

			$invite_tokens = array_values(
				array_filter(
					array_map( 'absint', $invite_tokens ),
					function ( int $uid ): bool {
						return $uid > 0 && $this->user_can_appear_in_team_invite_search( $uid );
					}
				)
			);
		}

		$this->initialize_team_roster( (int) $new_team_id, $user_id, $invite_tokens );
		delete_post_meta( (int) $new_team_id, 'clanbite_team_pending_invites' );

		$this->sync_team_meta_after_front_end_create(
			(int) $new_team_id,
			array(
				'code'    => $team_code,
				'motto'   => $team_motto,
				'country' => $team_country,
			)
		);

		$team_create_request = clanbite_sanitize_team_create_post_array();

		/**
		 * Fires after a team is created via the block-based create team form.
		 *
		 * @param int   $new_team_id Team post ID.
		 * @param int   $user_id     Creator user ID.
		 * @param array $request     Sanitized POST-shaped map (see {@see clanbite_sanitize_team_create_post_array()}), including custom form fields.
		 */
		do_action( 'clanbite_team_created', (int) $new_team_id, $user_id, $team_create_request );

		$this->redirect_after_team_create( true, 'created', (int) $new_team_id );
	}

	/**
	 * Ajax search endpoint for invite-able users.
	 *
	 * @return void
	 */
	public function ajax_team_invite_search(): void {
		check_ajax_referer( 'clanbite_team_invite_search', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array(), 403 );
		}

		$query = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
		if ( '' === $query || strlen( $query ) < 2 ) {
			wp_send_json_success( array() );
		}

		$current_id = get_current_user_id();

		$users = get_users(
			array_merge(
				clanbite_player_search_args( (string) esc_attr( $query ), array( 'user_login', 'display_name', 'user_email' ) ),
				array(
					'number'  => 15,
					'fields'  => array( 'ID', 'display_name', 'user_login', 'user_email' ),
					'exclude' => $current_id ? array( $current_id ) : array(),
				)
			)
		);

		$site_admin_search = $this->user_is_teams_site_admin( $current_id );

		$users = array_values(
			array_filter(
				$users,
				function ( $user ) use ( $site_admin_search ): bool {
					if ( ! $user instanceof \WP_User ) {
						return false;
					}
					if ( $site_admin_search ) {
						return true;
					}
					return $this->user_can_appear_in_team_invite_search( (int) $user->ID );
				}
			)
		);

		$users = array_slice( $users, 0, 10 );

		$results = array_map(
			static function ( \WP_User $user ): array {
				return array(
					'id'    => (int) $user->ID,
					'label' => sprintf( '%1$s (%2$s)', clanbite_get_player_name( $user, array( 'context' => 'team' ) ), $user->user_login ),
				);
			},
			$users
		);

		wp_send_json_success( $results );
	}

	/**
	 * Ajax: save team avatar and/or cover from front-end blocks (multipart POST).
	 *
	 * Expects `clanbite_team_id`, `_clanbite_team_media_nonce` (action `clanbite_team_media`), and optional `team_avatar` / `team_cover` files.
	 *
	 * @return void
	 */
	public function ajax_save_team_media(): void {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error(
				array( 'message' => __( 'You must be logged in.', 'clanbite' ) ),
				403
			);
		}

		$ajax_nonce = clanbite_request_post_nonce_string( '_clanbite_team_media_nonce' );
		if ( '' === $ajax_nonce ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid security token.', 'clanbite' ) ),
				403
			);
		}
		$media_action = 'clanbite_team_media';
		if ( ! wp_verify_nonce( $ajax_nonce, $media_action ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid security token.', 'clanbite' ) ),
				403
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above before reading request data.
		$team_id = isset( $_POST['clanbite_team_id'] ) ? absint( wp_unslash( $_POST['clanbite_team_id'] ) ) : 0;
		if ( $team_id < 1 ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid team.', 'clanbite' ) ),
				400
			);
		}

		$user_id = get_current_user_id();
		if ( ! $this->user_can_manage_team_on_frontend( $team_id, $user_id ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You cannot edit this team.', 'clanbite' ) ),
				403
			);
		}

		$post = get_post( $team_id );
		if ( ! $post instanceof \WP_Post || 'clanbite_team' !== $post->post_type ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid team.', 'clanbite' ) ),
				400
			);
		}

		$had_avatar = $this->team_manage_form_has_image_upload( 'team_avatar' );
		$had_cover  = $this->team_manage_form_has_image_upload( 'team_cover' );

		if ( ! $had_avatar && ! $had_cover ) {
			wp_send_json_error(
				array( 'message' => __( 'No image was uploaded.', 'clanbite' ) ),
				400
			);
		}

		if ( $had_avatar ) {
			$this->maybe_handle_team_media_upload(
				$team_id,
				'team_avatar',
				'clanbite_team_avatar_id',
				$media_action,
				'_clanbite_team_media_nonce'
			);
		}
		if ( $had_cover ) {
			$this->maybe_handle_team_media_upload(
				$team_id,
				'team_cover',
				'clanbite_team_cover_id',
				$media_action,
				'_clanbite_team_media_nonce'
			);
		}

		/**
		 * Fires after team avatar/cover media was saved via Ajax from front-end blocks.
		 *
		 * @param int   $team_id   Team post ID.
		 * @param Teams $extension Teams extension instance.
		 */
		do_action( 'clanbite_team_media_ajax_saved', $team_id, $this );

		$cover_id = (int) get_post_meta( $team_id, 'clanbite_team_cover_id', true );

		$avatar_url = function_exists( 'clanbite_teams_get_display_team_avatar' )
			? clanbite_teams_get_display_team_avatar( $team_id, false, '', 'team_media_ajax', 'large' )
			: '';

		$cover_url = $cover_id ? (string) wp_get_attachment_image_url( $cover_id, 'full' ) : '';
		if ( '' === $cover_url && function_exists( 'clanbite_teams_get_default_cover_url' ) ) {
			$cover_url = clanbite_teams_get_default_cover_url( $team_id );
		}

		wp_send_json_success(
			array(
				'avatarUrl' => $avatar_url,
				'coverUrl'  => $cover_url,
			)
		);
	}

	/**
	 * Whether the manage form submitted a new image file for a field.
	 *
	 * @param string $field_name `$_FILES` key (e.g. team_avatar).
	 * @return bool
	 */
	protected function team_manage_form_has_image_upload( string $field_name ): bool {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- `$_FILES` checked here; nonce verified in `handle_save_team_manage()`.
		try {
			if ( empty( $_FILES[ $field_name ] ) || ! is_array( $_FILES[ $field_name ] ) ) {
				return false;
			}

			$err = isset( $_FILES[ $field_name ]['error'] ) ? (int) $_FILES[ $field_name ]['error'] : UPLOAD_ERR_NO_FILE;

			return UPLOAD_ERR_OK === $err
				&& ! empty( $_FILES[ $field_name ]['size'] );
		} finally {
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing
		}
	}

	/**
	 * Remove a team avatar or cover attachment and meta (manage form).
	 *
	 * @param int    $team_id Team post ID.
	 * @param string $meta_key `clanbite_team_avatar_id` or `clanbite_team_cover_id`.
	 * @return void
	 */
	protected function maybe_remove_team_manage_image( int $team_id, string $meta_key ): void {
		if ( ! in_array( $meta_key, array( 'clanbite_team_avatar_id', 'clanbite_team_cover_id' ), true ) ) {
			return;
		}

		$old_id = (int) get_post_meta( $team_id, $meta_key, true );
		if ( $old_id > 0 ) {
			wp_delete_attachment( $old_id, true );
		}

		delete_post_meta( $team_id, $meta_key );
	}

	/**
	 * Handle optional media upload for team create flow.
	 *
	 * @param int    $team_id           Team post ID.
	 * @param string $field_name        Form file input name.
	 * @param string $meta_key          Meta key to store attachment ID.
	 * @param string $nonce_action      Nonce action for the current request (see {@see wp_verify_nonce()}).
	 * @param string $nonce_request_key `$_POST` key holding the nonce value.
	 * @return void
	 */
	protected function maybe_handle_team_media_upload( int $team_id, string $field_name, string $meta_key, string $nonce_action, string $nonce_request_key ): void {
		if ( ! function_exists( 'clanbite_handle_isolated_image_upload' ) ) {
			return;
		}

		// Empty file inputs still populate $_FILES with UPLOAD_ERR_NO_FILE; never delete existing media in that case.
		if ( ! $this->team_manage_form_has_image_upload( $field_name ) ) {
			return;
		}

		$subdir = 'clanbite/teams/' . $team_id;
		$base   = 'clanbite_team_avatar_id' === $meta_key ? 'avatar' : 'cover';

		$old_id = (int) get_post_meta( $team_id, $meta_key, true );

		$attachment_id = clanbite_handle_isolated_image_upload( $field_name, $team_id, $subdir, $base, $nonce_action, $nonce_request_key );
		if ( is_wp_error( $attachment_id ) ) {
			return;
		}

		$new_id = (int) $attachment_id;
		update_post_meta( $team_id, $meta_key, $new_id );

		if ( $old_id > 0 && $old_id !== $new_id ) {
			wp_delete_attachment( $old_id, true );
		}
	}

	/**
	 * Use the plugin Single Team block template when the theme also defines single-clanbite_team (often Post Content only).
	 *
	 * @param \WP_Block_Template[] $query_result Block templates.
	 * @param array<string, mixed> $query        Query args.
	 * @param string               $template_type Template type.
	 * @return \WP_Block_Template[]
	 */
	public function prefer_plugin_single_clanbite_team_block_template( $query_result, $query, $template_type ) {
		if ( 'wp_template' !== $template_type || empty( $query['slug__in'] ) || ! in_array( 'single-clanbite_team', $query['slug__in'], true ) ) {
			return $query_result;
		}

		if ( ! is_singular( 'clanbite_team' ) ) {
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
			if ( 'single-clanbite_team' !== $t->slug ) {
				$filtered[] = $t;
				continue;
			}
			if ( ! empty( $t->is_custom ) ) {
				$filtered[] = $t;
				continue;
			}
			if ( isset( $t->id ) && 'clanbite//single-clanbite_team' === $t->id ) {
				$filtered[] = $t;
			}
		}

		foreach ( $filtered as $t ) {
			if ( $t instanceof \WP_Block_Template && 'single-clanbite_team' === $t->slug ) {
				return $filtered;
			}
		}

		$plugin = \get_block_template( 'clanbite//single-clanbite_team' );
		if ( $plugin instanceof \WP_Block_Template ) {
			$filtered[] = $plugin;
		}

		return $filtered;
	}

	/**
	 * Redirect helper for create team flow.
	 *
	 * @param bool   $success Whether request succeeded.
	 * @param string $code Status code.
	 * @param int    $team_id Optional team post ID.
	 * @return void
	 */
	protected function redirect_after_team_create( bool $success, string $code, int $team_id = 0 ): void {
		$fallback = wp_get_referer() ? wp_get_referer() : $this->get_team_create_url();

		if ( $success && $team_id > 0 ) {
			$post = get_post( $team_id );
			if ( ! $post instanceof \WP_Post || 'clanbite_team' !== $post->post_type ) {
				$success = false;
				$code    = 'missing_post';
				$team_id = 0;
			} else {
				$redirect = get_permalink( $post );
				if ( ! is_string( $redirect ) || '' === $redirect ) {
					$redirect = '';
				}

				$archive = get_post_type_archive_link( 'clanbite_team' );
				$slug    = (string) $post->post_name;

				// Avoid the teams archive or empty permalinks: single-team URL only.
				if ( '' === $redirect
					|| ( is_string( $archive ) && '' !== $archive
						&& untrailingslashit( $redirect ) === untrailingslashit( $archive ) ) ) {
					$redirect = '' !== $slug
						? \clanbite_teams_url( user_trailingslashit( $slug ) )
						: (string) get_permalink( $team_id );
				}

				if ( ! is_string( $redirect ) || '' === $redirect ) {
					$redirect = $fallback;
				}

				/**
				 * Filter redirect URL after successful team creation.
				 *
				 * Default: the new team’s permalink (`/teams/{slug}/`), not the archive with query args.
				 *
				 * @param string $redirect Redirect URL.
				 * @param int    $team_id  New team post ID.
				 * @param Teams  $extension Teams extension instance.
				 */
				$redirect = (string) apply_filters( 'clanbite_teams_after_create_redirect', $redirect, $team_id, $this );

				wp_safe_redirect( $redirect );
				exit;
			}
		}

		$args = array(
			'clanbite_team_status'  => 'error',
			'clanbite_team_code'    => $code,
			'_clanbite_team_notice' => wp_create_nonce( 'clanbite_team_create_notice' ),
		);

		wp_safe_redirect( add_query_arg( $args, $fallback ) );
		exit;
	}

	/**
	 * Get a teams extension setting value.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $fallback Fallback value.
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
	 * Get current teams mode.
	 *
	 * @return string
	 */
	public function get_team_mode(): string {
		$allowed_modes = array(
			'single_team',
			'multiple_teams',
			'team_directories',
		);

		$team_mode = sanitize_key( (string) $this->get_setting( 'team_mode', 'single_team' ) );

		if ( ! in_array( $team_mode, $allowed_modes, true ) ) {
			$team_mode = 'single_team';
		}

		/**
		 * Filter resolved teams mode.
		 *
		 * @param string $team_mode Resolved teams mode.
		 * @param Teams  $extension Teams extension instance.
		 */
		return (string) apply_filters( 'clanbite_teams_mode', $team_mode, $this );
	}

	/**
	 * Whether teams mode is "single_team".
	 *
	 * @return bool
	 */
	public function is_single_team_mode(): bool {
		return 'single_team' === $this->get_team_mode();
	}

	/**
	 * Whether teams mode is "multiple_teams".
	 *
	 * @return bool
	 */
	public function is_multiple_teams_mode(): bool {
		return 'multiple_teams' === $this->get_team_mode();
	}

	/**
	 * Whether teams mode is "team_directories".
	 *
	 * @return bool
	 */
	public function is_team_directories_mode(): bool {
		return 'team_directories' === $this->get_team_mode();
	}

	/**
	 * Register intermediate sizes for team avatars (mapped from Teams settings presets).
	 *
	 * @return void
	 */
	public function register_team_image_sizes(): void {
		add_image_size( 'clanbite-team-avatar-large', 512, 512, true );
		add_image_size( 'clanbite-team-avatar-medium', 256, 256, true );
		add_image_size( 'clanbite-team-avatar-small', 96, 96, true );
	}

	/**
	 * Register all blocks owned by the Teams extension.
	 *
	 * @return void
	 */
	public function register_team_blocks(): void {
		// Collection path must be the parent of each block folder (see WP_Block_Metadata_Registry::get_collection_block_metadata_files()).
		add_filter( 'register_block_type_args', array( $this, 'filter_team_create_form_block_args' ), 10, 2 );
		$this->register_extension_block_types_from_metadata_collection( 'build/teams' );

		register_block_type(
			'clanbite/team-manage',
			array(
				'api_version'     => '3',
				'render_callback' => array( $this, 'render_team_manage_block' ),
				'supports'        => array(
					'inserter' => false,
					'html'     => false,
				),
			)
		);
	}

	/**
	 * Hide the team create form from the block inserter when directory mode is off.
	 *
	 * @param array<string, mixed> $args Block type args.
	 * @param string               $name Block name.
	 * @return array<string, mixed>
	 */
	public function filter_team_create_form_block_args( array $args, string $name ): array {
		if ( 'clanbite/team-create-form' !== $name ) {
			return $args;
		}

		if ( ! $this->is_team_directories_mode() ) {
			$supports         = isset( $args['supports'] ) && is_array( $args['supports'] ) ? $args['supports'] : array();
			$args['supports'] = array_merge( $supports, array( 'inserter' => false ) );
		}

		return $args;
	}

	/**
	 * Plugin block templates never call the_post(); prime the main query so team blocks and get_the_ID() work on the front end.
	 *
	 * @param mixed|null           $pre_render   Short-circuit value.
	 * @param array<string, mixed> $parsed_block Parsed block.
	 * @param \WP_Block|null       $parent_block Parent block.
	 * @return mixed|null
	 */
	public function prime_clanbite_team_single_loop_for_plugin_template( $pre_render, $parsed_block, $parent_block ) {
		unset( $parsed_block, $parent_block );

		static $done = false;
		if ( $done || null !== $pre_render ) {
			return $pre_render;
		}

		$wp_query = $GLOBALS['wp_query'] ?? null;
		if ( ! $wp_query instanceof \WP_Query || ! $wp_query->is_singular( 'clanbite_team' ) || in_the_loop() ) {
			return null;
		}

		$tpl_id = ( isset( $GLOBALS['_wp_current_template_id'] ) && is_string( $GLOBALS['_wp_current_template_id'] ) ) ? $GLOBALS['_wp_current_template_id'] : '';
		if ( '' === $tpl_id || ! str_starts_with( $tpl_id, 'clanbite//' ) ) {
			return null;
		}

		if ( $wp_query->have_posts() ) {
			$wp_query->the_post();
			$done = true;
		}

		return null;
	}

	/**
	 * Pass the current team post into block context on singular templates (nested blocks often lack postId on the front end).
	 *
	 * @param array<string, mixed> $context      Block context.
	 * @param array<string, mixed> $parsed_block Parsed block.
	 * @param \WP_Block|null       $parent_block Parent block.
	 * @return array<string, mixed>
	 */
	public function filter_team_singular_block_context( $context, $parsed_block, $parent_block ) {
		unset( $parent_block );

		if ( ! is_array( $context ) ) {
			$context = array();
		}

		$block_name           = isset( $parsed_block['blockName'] ) ? (string) $parsed_block['blockName'] : '';
		$is_team_block_family = ( '' !== $block_name && strpos( $block_name, 'clanbite/team-' ) === 0 );
		$is_player_query      = ( 'clanbite/player-query' === $block_name );
		$is_player_template   = ( 'clanbite/player-template' === $block_name );
		if ( ! $is_team_block_family && ! $is_player_query && ! $is_player_template ) {
			return $context;
		}

		// Preserve Query Loop / parent-provided context.
		if ( ! empty( $context['postId'] ) ) {
			$pid = (int) $context['postId'];
			if ( $pid > 0 ) {
				$ptype = isset( $context['postType'] ) ? (string) $context['postType'] : '';
				if ( 'clanbite_team' === $ptype || 'clanbite_team' === get_post_type( $pid ) ) {
					return $context;
				}
			}
		}

		$team_id = function_exists( 'clanbite_team_block_resolve_team_id' )
			? clanbite_team_block_resolve_team_id( $context )
			: 0;

		if ( $team_id > 0 ) {
			$context['postId']   = $team_id;
			$context['postType'] = 'clanbite_team';
		}

		return $context;
	}

	/**
	 * Server render for team manage FSE template (block templates do not run PHP from file content).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Inner content.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_team_manage_block( array $attributes, string $content, \WP_Block $block ): string {
		unset( $attributes, $content, $block );

		$team_id = (int) get_query_var( 'clanbite_manage_team_id' );

		// In Site Editor previews the manage route query var is usually missing; show a safe placeholder.
		if ( $team_id < 1 ) {
			return sprintf(
				'<div class="clanbite-team-manage--placeholder"><p>%s</p></div>',
				esc_html__( 'Select a team to manage.', 'clanbite' )
			);
		}

		ob_start();
		$this->render_frontend_team_manage( $team_id );

		return (string) ob_get_clean();
	}

	/**
	 * Register all FSE templates owned by the Teams extension.
	 *
	 * @return void
	 */
	public function register_team_templates(): void {
		$this->register_extension_templates( $this->get_team_templates() );
	}

	/**
	 * Add the Teams tab to player profiles (`/players/{nicename}/teams/`), when the Teams setting is on.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public function register_player_teams_tab(): void {
		$settings = get_option( 'clanbite_teams_settings', array() );
		if ( ! function_exists( 'clanbite_register_player_subpage' ) || ( is_array( $settings ) && array_key_exists( 'subpage_player_teams', $settings ) && ! $settings['subpage_player_teams'] ) ) {
			return;
		}

		clanbite_register_player_subpage(
			'teams',
			array(
				'label'          => __( 'Teams', 'clanbite' ),
				'position'       => 18,
				'capability'     => 'exist',
				'public'         => true,
				'player_choice'  => true,
				'default_blocks' => '<!-- wp:clanbite/team-list {"source":"player-teams","layout":"cards","columns":3,"showCount":true,"showMemberCount":true,"perPage":24,"pagination":"load-more"} /-->',
			)
		);
	}

	/**
	 * Load the team block template on classic themes (block markup is not in post_content).
	 *
	 * Block themes resolve `clanbite//single-clanbite_team` via {@see register_block_template()} when
	 * `post_types` includes `clanbite_team`. PHP themes need `do_blocks()` here.
	 *
	 * @param string $template Path from {@see locate_template()}.
	 * @return string
	 */
	public function maybe_single_team_template( string $template ): string {
		if ( ! is_singular( 'clanbite_team' ) ) {
			return $template;
		}

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return $template;
		}

		$plugin = clanbite()->path . 'templates/teams/single-clanbite_team-classic.php';

		return is_readable( $plugin ) ? $plugin : $template;
	}

	/**
	 * A classic theme without its own teams archive uses Clanbite's.
	 *
	 * @since 1.15.0
	 *
	 * @param string $template Template path so far.
	 * @return string
	 */
	public function maybe_archive_team_template( string $template ): string {
		if ( ! is_post_type_archive( 'clanbite_team' ) || str_ends_with( $template, 'template-canvas.php' ) ) {
			return $template;
		}
		if ( str_starts_with( $template, get_stylesheet_directory() ) || str_starts_with( $template, get_template_directory() ) ) {
			return $template;
		}

		$plugin = clanbite()->path . 'templates/teams/archive-clanbite_team.php';

		return is_readable( $plugin ) ? $plugin : $template;
	}

	/**
	 * Get all FSE templates owned by the Teams extension.
	 *
	 * @return array<string, array<string, string>>
	 */
	protected function get_team_templates(): array {
		// Slug must be `single-clanbite_team` so it matches the singular template hierarchy for this CPT.
		$templates = array(
			'single-clanbite_team'  => array(
				'title'       => __( 'Single Team', 'clanbite' ),
				'description' => __( 'A team’s page, with its cover, avatar, record, motto and description.', 'clanbite' ),
				'path'        => clanbite()->path . 'templates/teams/single-clanbite_team.html',
				// WP 6.7+: tie the plugin template to this CPT so singular views use it in the Site Editor hierarchy.
				'post_types'  => array( 'clanbite_team' ),
			),
			'archive-clanbite_team' => array(
				'title'       => __( 'Teams', 'clanbite' ),
				'description' => __( 'The list of teams, with a button to create one when that is allowed.', 'clanbite' ),
				'path'        => clanbite()->path . 'templates/teams/archive-clanbite_team.html',
			),
			// Virtual routes (create / manage / events) stay gated by `is_team_directories_mode()` in rewrites
			// and template loaders; templates are always registered so they remain editable in the Site Editor.
			'teams-create'          => array(
				'title'       => __( 'Create a team', 'clanbite' ),
				'description' => __( 'The page for creating a team, when teams have their own pages.', 'clanbite' ),
				'path'        => clanbite()->path . 'templates/teams/teams-create.html',
			),
			'teams-manage'          => array(
				'title'       => __( 'Manage a team', 'clanbite' ),
				'description' => __( 'The page for managing a team, when teams have their own pages.', 'clanbite' ),
				'path'        => clanbite()->path . 'templates/teams/teams-manage.html',
			),
			'teams-messages'        => array(
				'title'       => __( 'Team messages', 'clanbite' ),
				'description' => __( 'A team’s conversations with the teams it plays.', 'clanbite' ),
				'path'        => clanbite()->path . 'templates/teams/teams-messages.html',
			),
			'teams-players'         => array(
				'title'       => __( 'Team players', 'clanbite' ),
				'description' => __( 'A team’s members.', 'clanbite' ),
				'path'        => clanbite()->path . 'templates/teams/teams-players.html',
			),
			'teams-events'          => array(
				'title'       => __( 'Team events', 'clanbite' ),
				'description' => __( 'A team’s list of events.', 'clanbite' ),
				'path'        => clanbite()->path . 'templates/teams/teams-events.html',
			),
			'teams-events-single'   => array(
				'title'       => __( 'Team event', 'clanbite' ),
				'description' => __( 'One of a team’s events.', 'clanbite' ),
				'path'        => clanbite()->path . 'templates/teams/teams-events-single.html',
			),
			'teams-events-create'   => array(
				'title'       => __( 'Create a team event', 'clanbite' ),
				'description' => __( 'The page where team managers create an event.', 'clanbite' ),
				'path'        => clanbite()->path . 'templates/teams/teams-events-create.html',
			),
			'teams-matches'         => array(
				'title'       => __( 'Team matches', 'clanbite' ),
				'description' => __( 'A team’s matches, when team match pages are turned on.', 'clanbite' ),
				'path'        => clanbite()->path . 'templates/teams/teams-matches.html',
			),
		);

		return $templates;
	}

	/**
	 * Resolves the shared team profile header as a theme-scoped template part for `core/template-part`.
	 *
	 * @param \WP_Block_Template|null $block_template Short-circuit return value.
	 * @param string                  $id             Template id (`theme_slug//slug`).
	 * @param string                  $template_type  `wp_template` or `wp_template_part`.
	 * @return \WP_Block_Template|null
	 */
	public function filter_pre_get_block_file_template_team_profile_header( $block_template, string $id, string $template_type ) {
		if ( null !== $block_template || 'wp_template_part' !== $template_type ) {
			return $block_template;
		}

		$parts = explode( '//', $id, 2 );
		if ( count( $parts ) < 2 ) {
			return $block_template;
		}

		list( $theme, $slug ) = $parts;

		if ( get_stylesheet() !== $theme || self::TEAM_PROFILE_HEADER_TEMPLATE_PART_SLUG !== $slug ) {
			return $block_template;
		}

		return $this->get_team_profile_header_template_part();
	}

	/**
	 * Lists the virtual team profile header with other template parts (Site Editor, inserter).
	 *
	 * @param mixed  $query_result Found templates (expected array of {@see \WP_Block_Template}).
	 * @param mixed  $query        Query arguments (expected array).
	 * @param string $template_type Template type.
	 * @return mixed
	 */
	public function filter_get_block_templates_include_team_profile_header( $query_result, $query, $template_type ) {
		if ( 'wp_template_part' !== $template_type || ! is_array( $query_result ) ) {
			return $query_result;
		}

		$query = is_array( $query ) ? $query : array();

		$part = $this->get_team_profile_header_template_part();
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
	 * Returns a cached {@see \WP_Block_Template} for the team profile header markup file.
	 *
	 * @return \WP_Block_Template|null
	 */
	protected function get_team_profile_header_template_part(): ?\WP_Block_Template {
		if ( null !== self::$team_profile_header_template_part_cache ) {
			return self::$team_profile_header_template_part_cache;
		}

		self::$team_profile_header_template_part_cache = $this->create_team_profile_header_template_part_object();

		return self::$team_profile_header_template_part_cache;
	}

	/**
	 * Builds the virtual template part from `templates/teams/parts/team-profile-header.html`.
	 *
	 * Mirrors {@see _build_block_template_result_from_file()} for `wp_template_part` (hooked blocks).
	 *
	 * @return \WP_Block_Template|null
	 */
	protected function create_team_profile_header_template_part_object(): ?\WP_Block_Template {
		$path = clanbite()->path . 'templates/teams/parts/team-profile-header.html';

		if ( ! is_readable( $path ) ) {
			return null;
		}

		$raw = file_get_contents( $path );
		if ( false === $raw || '' === trim( $raw ) ) {
			return null;
		}

		$theme = get_stylesheet();
		$slug  = self::TEAM_PROFILE_HEADER_TEMPLATE_PART_SLUG;

		$template                 = new \WP_Block_Template();
		$template->id             = $theme . '//' . $slug;
		$template->theme          = $theme;
		$template->slug           = $slug;
		$template->type           = 'wp_template_part';
		$template->title          = __( 'Team profile header', 'clanbite' );
		$template->description    = __( 'The cover, record and menu at the top of team pages.', 'clanbite' );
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
