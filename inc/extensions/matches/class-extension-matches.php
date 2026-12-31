<?php
/**
 * Matches extension: schedule and track matches between teams.
 *
 * Depends on Teams (`clanbite_teams`) via {@see Skeleton::$requires} only; this is a top-level
 * extension (`parent_slug` empty). Blocks are registered from the root `build/matches` metadata collection.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions;
defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Abstract_Settings;
use Kernowdev\Clanbite\Extensions\Matches\Admin as Matches_Settings_Admin;
use Kernowdev\Clanbite\Extensions\Matches\Rest_Controller;
use WP_Post;

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/class-extension-matches-admin.php';
require_once __DIR__ . '/class-matches-rest.php';

/**
 * Registers the `clanbite_match` post type, REST routes, block libraries, and editor meta UI hooks.
 */
class Matches extends Skeleton {


	/**
	 * Match post type slug.
	 *
	 * @var string
	 */
	public const POST_TYPE = 'clanbite_match';

	public const STATUS_SCHEDULED = 'scheduled';
	public const STATUS_LIVE      = 'live';
	public const STATUS_FINISHED  = 'finished';
	public const STATUS_CANCELLED = 'cancelled';

	/**
	 * Visibility levels for matches (and match-backed schedule events).
	 */
	public const VISIBILITY_PUBLIC       = 'public';
	public const VISIBILITY_MEMBERS      = 'members';
	public const VISIBILITY_TEAM_MEMBERS = 'team_members';
	public const VISIBILITY_TEAM_ADMINS  = 'team_admins';

	/**
	 * Option-backed settings surfaced in the unified Clanbite React admin.
	 *
	 * @var Matches_Settings_Admin
	 */
	protected Matches_Settings_Admin $admin;

	/**
	 * REST controller for public match queries.
	 *
	 * @var Rest_Controller
	 */
	protected Rest_Controller $matches_rest;

	/**
	 * Construct extension metadata and register on the official extensions filter.
	 */
	public function __construct() {
		parent::__construct(
			__( 'Matches', 'clanbite' ),
			'clanbite_matches',
			__( 'Record matches between teams, keep track of results and scores, and show them with blocks.', 'clanbite' ),
			'',
			'1.0.0',
			array( 'clanbite_teams' )
		);
	}

	/**
	 * Register as a first-party (whitelisted) extension instead of a third-party filter entry.
	 *
	 * @param  string $name              Human-readable name.
	 * @param  string $slug              Unique slug.
	 * @param  string $description       Short description.
	 * @param  string $parent_slug       Parent extension slug, or empty string for a root extension.
	 * @param  string $version           Semantic version `x.y.z`.
	 * @param  array  $requires          Required extension slugs.
	 * @param  string $requires_clanbite Minimum Clanbite core version (`x.y.z`).
	 * @return void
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

		remove_filter( 'clanbite_registered_extensions', array( $this, 'register_extension' ) );
		add_filter( 'clanbite_official_registered_extensions', array( $this, 'register_extension' ) );
	}

	/**
	 * Ensure rewrite rules exist after the extension is first enabled.
	 *
	 * @return void
	 */
	public function run_installer(): void {
		\Kernowdev\Clanbite\Extensions\Matches\Result_Log::create_table();
		\Kernowdev\Clanbite\Extensions\Matches\Match_Events::create_table();
		\Kernowdev\Clanbite\Extensions\Matches\Result_Disputes::add_role();
		flush_rewrite_rules( false );
	}

	/**
	 * Remove all match posts and flush rewrites when the extension is disabled.
	 *
	 * @return void
	 */
	public function run_uninstaller(): void {
		$finished = \Kernowdev\Clanbite\Maintenance::delete_posts_in_batches(
			'clanbite_match',
			static function ( int $post_id ): void {
				\Kernowdev\Clanbite\Extensions\Matches\Result_Log::delete_match( $post_id );
				\Kernowdev\Clanbite\Extensions\Matches\Match_Events::delete_match( $post_id );
			}
		);
		if ( ! $finished ) {
			// A very large site: carry on in the background instead of running out of time here.
			\Kernowdev\Clanbite\Maintenance::continue_uninstall_later( $this->slug );

			return;
		}
		delete_option( \Kernowdev\Clanbite\Extensions\Matches\Report_Sources::OPTION );
		remove_role( \Kernowdev\Clanbite\Extensions\Matches\Result_Disputes::REFEREE_ROLE );
		flush_rewrite_rules( false );
	}

	/**
	 * Run migrations when the bundled extension version increases.
	 *
	 * @return void
	 */
	public function run_updater(): void {
	}

	/**
	 * Wire WordPress hooks for CPT, meta, blocks, REST, admin list columns, and editor assets.
	 *
	 * @return void
	 */
	public function run(): void {
		$this->admin        = new Matches_Settings_Admin();
		$this->matches_rest = new Rest_Controller( $this );

		add_action( 'init', array( $this, 'register_match_post_type' ), 11 );
		add_action( 'init', array( $this, 'register_match_templates' ), 12 );
		add_action( 'init', array( $this, 'register_match_meta' ), 11 );
		add_action( 'init', array( $this, 'register_match_block_libraries' ), 11 );
		add_action( 'rest_api_init', array( $this->matches_rest, 'register_routes' ) );
		add_filter( 'clanbite_event_can_view_attendees', array( $this, 'events_can_view_match_attendees' ), 10, 4 );
		add_filter( 'clanbite_team_front_action_rewrite_slugs', array( $this, 'filter_team_front_action_matches_slug' ), 20, 2 );
		add_action( 'init', array( $this, 'register_team_matches_subpage' ), 15 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_match_editor' ) );
		add_filter( 'manage_clanbite_match_posts_columns', array( $this, 'match_admin_columns' ) );
		add_action( 'manage_clanbite_match_posts_custom_column', array( $this, 'render_match_admin_column' ), 10, 2 );
		add_action( 'save_post_clanbite_match', array( $this, 'validate_match_on_save' ), 10, 2 );
		add_action( 'added_post_meta', array( $this, 'queue_result_check' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'queue_result_check' ), 10, 3 );
		add_action( 'rest_after_insert_clanbite_match', array( $this, 'store_sent_scores' ), 10, 2 );
		add_action( 'added_post_meta', array( $this, 'keep_one_opponent' ), 5, 3 );
		add_action( 'updated_post_meta', array( $this, 'keep_one_opponent' ), 5, 3 );
		add_action( 'clanbite_match_result_retry', array( $this, 'record_result_if_finished' ) );
		add_filter( 'single_template', array( $this, 'maybe_single_match_template' ) );
		add_filter( 'archive_template', array( $this, 'maybe_archive_match_template' ) );
		include_once __DIR__ . '/class-match-privacy.php';
		( new \Kernowdev\Clanbite\Extensions\Matches\Match_Privacy( $this ) )->register();
		$disputes = new \Kernowdev\Clanbite\Extensions\Matches\Result_Disputes( $this );
		$disputes->register();
		add_action( 'rest_api_init', array( new \Kernowdev\Clanbite\Extensions\Matches\Result_Rest( $this, $disputes ), 'register_routes' ) );
		\Kernowdev\Clanbite\Extensions\Matches\Result_Privacy::register();
		add_action( 'rest_api_init', array( new \Kernowdev\Clanbite\Extensions\Matches\Match_Events_Rest( $this ), 'register_routes' ) );
		add_action( 'rest_api_init', array( new \Kernowdev\Clanbite\Extensions\Matches\Report_Webhook(), 'register_routes' ) );
		( new \Kernowdev\Clanbite\Extensions\Matches\Report_Sources_Admin() )->register();
		( new \Kernowdev\Clanbite\Extensions\Matches\Team_Feed( $this ) )->register();
		( new \Kernowdev\Clanbite\Extensions\Matches\Team_Report_Sources() )->register();
		( new \Kernowdev\Clanbite\Extensions\Matches\Referee_Desk() )->register();
		( new \Kernowdev\Clanbite\Extensions\Matches\Games() )->register();
		( new \Kernowdev\Clanbite\Extensions\Matches\Games_Admin() )->register();
		\Kernowdev\Clanbite\Extensions\Matches\Evidence_Files::register();
		( new \Kernowdev\Clanbite\Extensions\Matches\Team_Feed_Push( $this ) )->register();
		add_action( 'clanbite_match_result_recorded', array( \Kernowdev\Clanbite\Extensions\Matches\Match_Events::class, 'record_result' ), 2, 2 );
		( new \Kernowdev\Clanbite\Extensions\Matches\Team_Records( $this ) )->register();
		// Competitions and their seasons: which league or cup a match belongs to.
		\Kernowdev\Clanbite\Extensions\Matches\Competitions::register();
		// Shirt numbers and positions, and the squad picked for each match.
		\Kernowdev\Clanbite\Extensions\Matches\Squad::register();
		\Kernowdev\Clanbite\Extensions\Matches\Match_Squad::register();
		\Kernowdev\Clanbite\Extensions\Matches\Match_Squad_Rest::register();
		add_filter( 'clanbite_team_create_form_steps', array( $this, 'register_team_create_matches_step' ), 25 );
	}

	/**
	 * Allow team members/admins to view match attendee lists when hidden.
	 *
	 * @param  bool   $can_view_attendees Whether attendees are visible per settings.
	 * @param  string $event_type         Event type.
	 * @param  int    $event_id           Event ID.
	 * @param  int    $viewer_id          Viewer user ID (0 for anon).
	 * @return bool
	 */
	public function events_can_view_match_attendees( bool $can_view_attendees, string $event_type, int $event_id, int $viewer_id ): bool {
		if ( 'match' !== $event_type ) {
			return $can_view_attendees;
		}
		if ( $can_view_attendees ) {
			return true;
		}
		if ( $viewer_id <= 0 ) {
			return false;
		}

		$post = get_post( $event_id );
		if ( ! ( $post instanceof \WP_Post ) || self::POST_TYPE !== $post->post_type ) {
			return false;
		}

		if ( $this->viewer_is_team_admin( $post, $viewer_id ) ) {
			return true;
		}

		return $this->viewer_is_team_member( $post, $viewer_id );
	}

	/**
	 * Append the Matches step to the front-end team registration wizard when this extension is active.
	 *
	 * @param  array<string, array<string, string>> $steps Step map.
	 * @return array<string, array<string, string>>
	 */
	public function register_team_create_matches_step( $steps ): array {
		if ( ! is_array( $steps ) ) {
			return array();
		}

		$steps['matches'] = array(
			'label'       => __( 'Matches', 'clanbite' ),
			'title'       => __( 'Matches', 'clanbite' ),
			'description' => __( 'Control whether other teams can challenge yours.', 'clanbite' ),
		);

		return $steps;
	}

	/**
	 * Settings handler for the unified React admin (own tab: root extension).
	 *
	 * @return Abstract_Settings|null
	 */
	public function get_settings_admin(): ?Abstract_Settings {
		return isset( $this->admin ) ? $this->admin : null;
	}

	/**
	 * Add the `matches` segment to team directory rewrites when the team Matches subpage is enabled.
	 *
	 * @param  array<string, string>                $actions Slug => label.
	 * @param  \Kernowdev\Clanbite\Extensions\Teams $teams   Teams extension instance.
	 * @return array<string, string>
	 */
	public function filter_team_front_action_matches_slug( array $actions, $teams ): array {
		unset( $teams );
		if ( ! function_exists( 'clanbite_matches_subpage_team_enabled' ) || ! clanbite_matches_subpage_team_enabled() ) {
			return $actions;
		}

		$actions['matches'] = __( 'Matches', 'clanbite' );

		return $actions;
	}

	/**
	 * Register the team profile Matches tab (`/teams/{slug}/matches/`), in every teams mode.
	 *
	 * @return void
	 */
	public function register_team_matches_subpage(): void {
		if ( ! function_exists( 'clanbite_register_team_subpage' ) ) {
			return;
		}

		// The page's address is a rewrite that exists in every teams mode, so the tab is offered in every mode.
		if ( ! function_exists( 'clanbite_matches_subpage_team_enabled' ) || ! clanbite_matches_subpage_team_enabled() ) {
			return;
		}

		clanbite_register_team_subpage(
			'matches',
			array(
				'label'      => __( 'Matches', 'clanbite' ),
				'position'   => 18,
				// The page is public, so signed-out visitors see its tab.
				'capability' => 'exist',
			)
		);
	}

	/**
	 * Shape a match post for REST consumers and internal use.
	 *
	 * @param  WP_Post $post Match post object.
	 * @return array<string, mixed>
	 */
	public function match_to_rest_array( WP_Post $post ): array {
		$home_id    = (int) get_post_meta( $post->ID, 'clanbite_match_home_team_id', true );
		$away_id    = (int) get_post_meta( $post->ID, 'clanbite_match_away_team_id', true );
		$fmt        = $this->admin->get( 'datetime_format', 'M j, Y g:i a' );
		$visibility = (string) get_post_meta( $post->ID, 'clanbite_match_visibility', true );

		$away_title = function_exists( 'clanbite_matches_resolve_away_team_title' )
		? clanbite_matches_resolve_away_team_title( $post->ID )
		: clanbite_matches_team_title( $away_id );

		$away_ext = array(
			'label'      => (string) get_post_meta( $post->ID, 'clanbite_match_away_external_label', true ),
			'logoUrl'    => clanbite_allowed_remote_image_url( (string) get_post_meta( $post->ID, 'clanbite_match_away_external_logo_url', true ) ),
			'profileUrl' => (string) get_post_meta( $post->ID, 'clanbite_match_away_external_profile_url', true ),
		);
		if ( $away_id > 0 ) {
			$away_ext = array(
				'label'      => '',
				'logoUrl'    => '',
				'profileUrl' => '',
			);
		}

		return array(
			'id'             => $post->ID,
			'title'          => get_the_title( $post ),
			'slug'           => $post->post_name,
			'link'           => get_permalink( $post ),
			'status'         => (string) get_post_meta( $post->ID, 'clanbite_match_status', true ),
			'scheduledAt'    => (string) get_post_meta( $post->ID, 'clanbite_match_scheduled_at', true ),
			'scheduledLabel' => clanbite_matches_format_datetime_local(
				(string) get_post_meta( $post->ID, 'clanbite_match_scheduled_at', true ),
				(string) $fmt
			),
			'homeTeamId'     => $home_id,
			'awayTeamId'     => $away_id,
			'homeTeamTitle'  => clanbite_matches_team_title( $home_id ),
			'awayTeamTitle'  => $away_title,
			'awayExternal'   => $away_ext,
			'homeScore'      => (int) get_post_meta( $post->ID, 'clanbite_match_home_score', true ),
			'awayScore'      => (int) get_post_meta( $post->ID, 'clanbite_match_away_score', true ),
			'venue'          => (string) get_post_meta( $post->ID, 'clanbite_match_venue', true ),
			'visibility'     => $this->sanitize_match_visibility( $visibility ),
			'postStatus'     => $post->post_status,
		);
	}

	/**
	 * Whether the current viewer may see a match.
	 *
	 * @param  WP_Post $post      Match post.
	 * @param  int     $viewer_id Viewer user ID (0 for guests).
	 * @return bool
	 */
	public function viewer_can_see_match( WP_Post $post, int $viewer_id = 0 ): bool {
		$can = $this->resolve_viewer_can_see_match( $post, $viewer_id );

		/**
		 * Filter whether a viewer may see a match (REST, blocks, templates).
		 *
		 * @param bool    $can       Default decision from Clanbite visibility rules.
		 * @param WP_Post $post      Match post.
		 * @param int     $viewer_id Viewer user ID (0 for guests).
		 */
		return (bool) apply_filters( 'clanbite_viewer_can_see_match', $can, $post, $viewer_id );
	}

	/**
	 * Core visibility logic before {@see clanbite_viewer_can_see_match}.
	 *
	 * @param  WP_Post $post      Match post.
	 * @param  int     $viewer_id Viewer user ID (0 for guests).
	 * @return bool
	 */
	private function resolve_viewer_can_see_match( WP_Post $post, int $viewer_id = 0 ): bool {
		// Draft/pending/private matches are admin-only unless the viewer can read the post.
		if ( 'publish' !== $post->post_status ) {
			return $viewer_id > 0 && current_user_can( 'read_post', (int) $post->ID );
		}

		$vis = $this->sanitize_match_visibility( (string) get_post_meta( $post->ID, 'clanbite_match_visibility', true ) );

		if ( self::VISIBILITY_PUBLIC === $vis ) {
			return true;
		}

		if ( self::VISIBILITY_MEMBERS === $vis ) {
			return $viewer_id > 0;
		}

		$home_id = (int) get_post_meta( $post->ID, 'clanbite_match_home_team_id', true );
		$away_id = (int) get_post_meta( $post->ID, 'clanbite_match_away_team_id', true );

		if ( self::VISIBILITY_TEAM_ADMINS === $vis ) {
			if ( $viewer_id <= 0 || ! function_exists( 'clanbite_teams_user_can_manage' ) ) {
				return false;
			}
			return ( $home_id > 0 && clanbite_teams_user_can_manage( $home_id, $viewer_id ) )
			|| ( $away_id > 0 && clanbite_teams_user_can_manage( $away_id, $viewer_id ) )
			|| current_user_can( 'manage_options' );
		}

		// team_members.
		if ( $viewer_id <= 0 ) {
			return false;
		}

		if ( function_exists( 'clanbite_teams_get_member_role' ) ) {
			return ( $home_id > 0 && null !== clanbite_teams_get_member_role( $home_id, $viewer_id ) )
			|| ( $away_id > 0 && null !== clanbite_teams_get_member_role( $away_id, $viewer_id ) );
		}

		// Conservative fallback when membership helper isn't available.
		return false;
	}

	/**
	 * Localized labels for match status keys.
	 *
	 * @return array<string, string> Status slug => label.
	 */
	public function get_status_choices(): array {
		return array(
			self::STATUS_SCHEDULED => __( 'Scheduled', 'clanbite' ),
			self::STATUS_LIVE      => __( 'Live', 'clanbite' ),
			self::STATUS_FINISHED  => __( 'Finished', 'clanbite' ),
			self::STATUS_CANCELLED => __( 'Cancelled', 'clanbite' ),
		);
	}

	/**
	 * Register the public `clanbite_match` post type.
	 *
	 * @return void
	 */
	public function register_match_post_type(): void {
		$labels = array(
			'name'               => _x( 'Matches', 'post type general name', 'clanbite' ),
			'singular_name'      => _x( 'Match', 'post type singular name', 'clanbite' ),
			'menu_name'          => _x( 'Matches', 'admin menu', 'clanbite' ),
			'name_admin_bar'     => _x( 'Match', 'add new on admin bar', 'clanbite' ),
			'add_new'            => _x( 'Add New', 'match', 'clanbite' ),
			'add_new_item'       => __( 'Add New Match', 'clanbite' ),
			'new_item'           => __( 'New Match', 'clanbite' ),
			'edit_item'          => __( 'Edit Match', 'clanbite' ),
			'view_item'          => __( 'View Match', 'clanbite' ),
			'all_items'          => __( 'All Matches', 'clanbite' ),
			'search_items'       => __( 'Search Matches', 'clanbite' ),
			'parent_item_colon'  => __( 'Parent Match:', 'clanbite' ),
			'not_found'          => __( 'No matches found.', 'clanbite' ),
			'not_found_in_trash' => __( 'No matches found in Trash.', 'clanbite' ),
		);

		register_post_type(
			'clanbite_match',
			array(
				'labels'          => $labels,
				'description'     => __( 'Scheduled or completed matches between teams.', 'clanbite' ),
				'public'          => true,
				'show_ui'         => true,
				'show_in_menu'    => 'clanbite',
				'show_in_rest'    => true,
				'has_archive'     => true,
				// WordPress 7.2 adds /random/{type}/, which redirects to any published post of a type. A match can be
				// restricted to team members, and even the redirect's address names both teams, so matches stay out of it.
				'randomable'      => false,
				'rewrite'         => array( 'slug' => 'matches' ),
				// `custom-fields` is what puts the match details in REST: without it the editor's Match details panel loads blank.
				'supports'        => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'custom-fields' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'menu_icon'       => 'dashicons-calendar-alt',
			)
		);
	}

	/**
	 * Register post meta with REST exposure; editor fields are rendered in JS (see `enqueue_match_editor`).
	 *
	 * @return void
	 */
	public function register_match_meta(): void {
		$status_schema = array(
			'type' => 'string',
			'enum' => array(
				self::STATUS_SCHEDULED,
				self::STATUS_LIVE,
				self::STATUS_FINISHED,
				self::STATUS_CANCELLED,
			),
		);

		$visibility_schema = array(
			'type' => 'string',
			'enum' => array(
				self::VISIBILITY_PUBLIC,
				self::VISIBILITY_MEMBERS,
				self::VISIBILITY_TEAM_MEMBERS,
				self::VISIBILITY_TEAM_ADMINS,
			),
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_home_team_id',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_away_team_id',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_away_external_label',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_away_external_logo_url',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => 'esc_url_raw',
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_away_external_profile_url',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => 'esc_url_raw',
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_scheduled_at',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => array( $this, 'sanitize_scheduled_at' ),
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_status',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => self::STATUS_SCHEDULED,
				'sanitize_callback' => array( $this, 'sanitize_match_status' ),
				'show_in_rest'      => array(
					'schema' => $status_schema,
				),
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		// How a match was decided, and the shootout goals when it went to one.
		register_post_meta(
			'clanbite_match',
			'clanbite_match_decided',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => static fn( $value ): string => in_array( (string) $value, array( 'overtime', 'shootout' ), true ) ? (string) $value : '',
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);
		foreach ( array( 'clanbite_match_shootout_home', 'clanbite_match_shootout_away' ) as $shootout_key ) {
			register_post_meta(
				'clanbite_match',
				$shootout_key,
				array(
					'type'              => 'integer',
					'single'            => true,
					'default'           => 0,
					'sanitize_callback' => static fn( $value ): int => max( 0, min( 99, (int) $value ) ),
					'show_in_rest'      => true,
					'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
				)
			);
		}

		// The points of each set, for a sport played as sets: a JSON list of home and away pairs. The match's score is the sets won.
		register_post_meta(
			'clanbite_match',
			'clanbite_match_sets',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => array( $this, 'sanitize_match_sets' ),
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_home_score',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_away_score',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		// Which game a match is, and the mode and map it is played on. The owner's catalogue decides what is on offer ({@see Games}).
		foreach ( array( 'clanbite_match_game', 'clanbite_match_mode', 'clanbite_match_map', 'clanbite_match_sport' ) as $game_key ) {
			register_post_meta(
				'clanbite_match',
				$game_key,
				array(
					'type'              => 'clanbite_match_game' === $game_key ? 'integer' : 'string',
					'single'            => true,
					'default'           => 'clanbite_match_game' === $game_key ? 0 : '',
					'sanitize_callback' => 'clanbite_match_game' === $game_key ? 'absint' : ( 'clanbite_match_sport' === $game_key ? 'sanitize_key' : 'sanitize_text_field' ),
					'show_in_rest'      => true,
					'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
				)
			);
		}

		register_post_meta(
			'clanbite_match',
			'clanbite_match_venue',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_visibility',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => self::VISIBILITY_PUBLIC,
				'sanitize_callback' => array( $this, 'sanitize_match_visibility' ),
				'show_in_rest'      => array(
					'schema' => $visibility_schema,
				),
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);

		// Which reporting server a match was given to: the site owner's choice, as a trusted server can settle the result.
		register_post_meta(
			'clanbite_match',
			\Kernowdev\Clanbite\Extensions\Matches\Report_Sources::MATCH_META,
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
				'auth_callback'     => static fn( $allowed, $meta_key, $post_id, $user_id ): bool => user_can( (int) $user_id, 'manage_options' ),
			)
		);

		$attendees_visibility_schema = array(
			'type' => 'string',
			'enum' => array( 'public', 'hidden' ),
		);

		register_post_meta(
			'clanbite_match',
			'clanbite_match_attendees_visibility',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => 'hidden',
				'sanitize_callback' => array( $this, 'sanitize_match_attendees_visibility' ),
				'show_in_rest'      => array(
					'schema' => $attendees_visibility_schema,
				),
				'auth_callback'     => array( $this, 'meta_auth_edit_post' ),
			)
		);
	}

	/**
	 * Limit meta writes in REST/editor to users who can edit the post.
	 *
	 * @param  mixed $allowed  Prior decision (unused).
	 * @param  mixed $meta_key Meta key (unused).
	 * @param  mixed $post_id  Post ID the meta belongs to.
	 * @return bool
	 */
	public function meta_auth_edit_post( $allowed, $meta_key, $post_id ): bool {
		unset( $allowed );
		// With results confirmed by both teams, a team manager cannot write one past the other team.
		if ( \Kernowdev\Clanbite\Extensions\Matches\Result_Disputes::locks_detail( (int) $post_id, (string) $meta_key, get_current_user_id() ) ) {
			return false;
		}
		return current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * Normalize scheduled datetime meta to GMT MySQL format.
	 *
	 * @param  mixed $value Raw meta from REST or classic save.
	 * @return string Empty string or `Y-m-d H:i:s` in GMT.
	 */
	public function sanitize_scheduled_at( $value ): string {
		if ( null === $value || '' === $value ) {
			return '';
		}
		if ( is_numeric( $value ) ) {
			return gmdate( 'Y-m-d H:i:s', (int) $value );
		}
		$str = sanitize_text_field( (string) $value );
		$ts  = strtotime( $str );
		if ( false === $ts ) {
			return '';
		}

		return gmdate( 'Y-m-d H:i:s', $ts );
	}

	/**
	 * Restrict status meta to known slugs.
	 *
	 * @param  mixed $value Raw status value.
	 * @return string One of the {@see STATUS_*} constants.
	 */
	public function sanitize_match_status( $value ): string {
		$value = sanitize_key( (string) $value );
		$keys  = array_keys( $this->get_status_choices() );

		return in_array( $value, $keys, true ) ? $value : self::STATUS_SCHEDULED;
	}

	/**
	 * Restrict visibility meta to known slugs.
	 *
	 * @param  mixed $value Raw visibility value.
	 * @return string One of the {@see VISIBILITY_*} constants.
	 */
	public function sanitize_match_visibility( $value ): string {
		$value   = sanitize_key( (string) $value );
		$allowed = array(
			self::VISIBILITY_PUBLIC,
			self::VISIBILITY_MEMBERS,
			self::VISIBILITY_TEAM_MEMBERS,
			self::VISIBILITY_TEAM_ADMINS,
		);

		return in_array( $value, $allowed, true ) ? $value : self::VISIBILITY_PUBLIC;
	}

	/**
	 * Restrict attendees visibility meta to known slugs.
	 *
	 * @param  mixed $value Raw visibility value.
	 * @return string `public` or `hidden`.
	 */
	public function sanitize_match_attendees_visibility( $value ): string {
		$value   = sanitize_key( (string) $value );
		$allowed = array( 'public', 'hidden' );

		return in_array( $value, $allowed, true ) ? $value : 'hidden';
	}

	/**
	 * Insert custom columns after the title on the match list screen.
	 *
	 * @param  array<string, string> $columns Default columns.
	 * @return array<string, string>
	 */
	public function match_admin_columns( array $columns ): array {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['clanbite_match_teams']  = __( 'Teams', 'clanbite' );
				$new['clanbite_match_when']   = __( 'Scheduled', 'clanbite' );
				$new['clanbite_match_status'] = __( 'Match status', 'clanbite' );
				$new['clanbite_match_score']  = __( 'Score', 'clanbite' );
			}
		}

		return $new;
	}

	/**
	 * Output HTML for a single admin list column.
	 *
	 * @param  string $column  Column key.
	 * @param  int    $post_id Match post ID.
	 * @return void
	 */
	public function render_match_admin_column( string $column, int $post_id ): void {
		if ( 'clanbite_match_teams' === $column ) {
			$h          = (int) get_post_meta( $post_id, 'clanbite_match_home_team_id', true );
			$a          = (int) get_post_meta( $post_id, 'clanbite_match_away_team_id', true );
			$away_label = $a > 0
			? clanbite_matches_team_title( $a )
			: ( function_exists( 'clanbite_matches_resolve_away_team_title' )
			? clanbite_matches_resolve_away_team_title( $post_id )
			: clanbite_matches_team_title( $a ) );
			echo esc_html( clanbite_matches_team_title( $h ) . ' vs ' . $away_label );
			return;
		}
		if ( 'clanbite_match_when' === $column ) {
			$raw = (string) get_post_meta( $post_id, 'clanbite_match_scheduled_at', true );
			echo esc_html(
				clanbite_matches_format_datetime_local( $raw, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) )
			);
			return;
		}
		if ( 'clanbite_match_status' === $column ) {
			$s       = (string) get_post_meta( $post_id, 'clanbite_match_status', true );
			$choices = $this->get_status_choices();
			echo esc_html( $choices[ $s ] ?? $s );
			$result = \Kernowdev\Clanbite\Extensions\Matches\Result_Disputes::state_label( \Kernowdev\Clanbite\Extensions\Matches\Result_Disputes::state( $post_id ) );
			if ( '' !== $result ) {
				echo '<br /><strong>' . esc_html( $result ) . '</strong>';
			}
			return;
		}
		if ( 'clanbite_match_score' === $column ) {
			$hs = (int) get_post_meta( $post_id, 'clanbite_match_home_score', true );
			$as = (int) get_post_meta( $post_id, 'clanbite_match_away_score', true );
			echo esc_html( "{$hs} – {$as}" );
		}
	}

	/**
	 * Strip invalid team IDs and ensure a default schedule time on save.
	 *
	 * @param  int     $post_id Post ID.
	 * @param  WP_Post $post    Post object.
	 * @return void
	 */
	public function validate_match_on_save( int $post_id, WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'clanbite_match' !== $post->post_type ) {
			return;
		}

		$home = (int) get_post_meta( $post_id, 'clanbite_match_home_team_id', true );
		$away = (int) get_post_meta( $post_id, 'clanbite_match_away_team_id', true );

		if ( $home > 0 ) {
			$h_post = get_post( $home );
			if ( ! $h_post || 'clanbite_team' !== $h_post->post_type ) {
				delete_post_meta( $post_id, 'clanbite_match_home_team_id' );
			}
		}
		if ( $away > 0 ) {
			$a_post = get_post( $away );
			if ( ! $a_post || 'clanbite_team' !== $a_post->post_type ) {
				delete_post_meta( $post_id, 'clanbite_match_away_team_id' );
				delete_post_meta( $post_id, 'clanbite_match_away_external_label' );
				delete_post_meta( $post_id, 'clanbite_match_away_external_logo_url' );
				delete_post_meta( $post_id, 'clanbite_match_away_external_profile_url' );
			} else {
				delete_post_meta( $post_id, 'clanbite_match_away_external_label' );
				delete_post_meta( $post_id, 'clanbite_match_away_external_logo_url' );
				delete_post_meta( $post_id, 'clanbite_match_away_external_profile_url' );
			}
		}

		$sched = (string) get_post_meta( $post_id, 'clanbite_match_scheduled_at', true );
		if ( '' === $sched ) {
			update_post_meta( $post_id, 'clanbite_match_scheduled_at', gmdate( 'Y-m-d H:i:s' ) );
		}

		/**
		 * Fires after Clanbite validates a match post on save.
		 *
		 * Use to trigger side-effects (e.g. optional activity-feed integrations) when a match is
		 * scheduled/updated and its visibility may affect who should see it.
		 *
		 * @param int     $post_id Match post ID.
		 * @param WP_Post $post    Match post object.
		 * @param Matches $extension Matches extension instance.
		 */
		do_action( 'clanbite_match_saved', $post_id, $post, $this );
	}

	/**
	 * Matches waiting for a "result recorded" check at the end of the request.
	 *
	 * @var array<int, true>
	 */
	private array $result_queue = array();

	/**
	 * Queue a result check when a match's status or score changes.
	 *
	 * The block editor saves the post first and its meta afterwards, so the check runs once at `shutdown`, when the status and both
	 * scores are final.
	 *
	 * @param  int    $meta_id  Meta row ID (unused).
	 * @param  int    $post_id  Post ID.
	 * @param  string $meta_key Meta key.
	 * @return void
	 */
	public function queue_result_check( $meta_id, $post_id, $meta_key ): void {
		unset( $meta_id );
		if ( ! in_array( $meta_key, array( 'clanbite_match_status', 'clanbite_match_home_score', 'clanbite_match_away_score' ), true ) ) {
			return;
		}
		if ( 'clanbite_match' !== get_post_type( (int) $post_id ) ) {
			return;
		}
		if ( array() === $this->result_queue ) {
			add_action( 'shutdown', array( $this, 'run_result_checks' ) );
		}
		$this->result_queue[ (int) $post_id ] = true;
	}

	/**
	 * Run the queued result checks.
	 *
	 * @return void
	 */
	public function run_result_checks(): void {
		$queue              = array_keys( $this->result_queue );
		$this->result_queue = array();
		$records            = new \Kernowdev\Clanbite\Extensions\Matches\Team_Records( $this );
		foreach ( $queue as $post_id ) {
			$this->record_result_if_finished( (int) $post_id );
			// A result edited after it was recorded moves one count to another; a match reopened takes its count back.
			$records->sync( (int) $post_id );
		}
	}

	/**
	 * Announce a finished match.
	 *
	 * The result is recorded once, when the match is finished and both scores are stored. Only one request can record a match at a
	 * time (a database lock). The match is marked as recorded only after every listener has run; if a listener fails or the request
	 * dies part way, it is tried again later (up to five times), so a listener can see the same result twice and should cope with
	 * that (for example by keying what it grants on the match).
	 *
	 * @param  int $post_id Match post ID.
	 * @return bool Whether the result was announced now.
	 */
	public function record_result_if_finished( int $post_id ): bool {
		global $wpdb;

		if ( 'clanbite_match' !== get_post_type( $post_id ) ) {
			return false;
		}
		$lock = 'cb_result_' . substr( md5( $wpdb->prefix ), 0, 8 ) . '_' . $post_id;
		if ( ! clanbite_lock_acquire( $lock ) ) {
			return false;
		}
		try {
			return $this->record_result_while_locked( $post_id );
		} finally {
			clanbite_lock_release( $lock );
		}
	}

	/**
	 * A match has one away side: a team on this site, or an outside opponent. Never both.
	 *
	 * Enforced as each detail is written, whatever the order, so a save that stops part way or an old editor tab cannot leave an
	 * outside opponent's name behind a linked team, to reappear when the team is cleared.
	 *
	 * @since 1.12.1
	 *
	 * @param  int    $meta_id  Meta row ID (unused).
	 * @param  int    $post_id  Post ID.
	 * @param  string $meta_key Meta key.
	 * @return void
	 */
	public function keep_one_opponent( $meta_id, $post_id, $meta_key ): void {
		unset( $meta_id );
		$outside = array( 'clanbite_match_away_external_label', 'clanbite_match_away_external_logo_url', 'clanbite_match_away_external_profile_url' );
		if ( 'clanbite_match_away_team_id' !== $meta_key && ! in_array( $meta_key, $outside, true ) ) {
			return;
		}
		$post_id = (int) $post_id;
		if ( 'clanbite_match' !== get_post_type( $post_id ) ) {
			return;
		}
		$away = (int) get_post_meta( $post_id, 'clanbite_match_away_team_id', true );
		if ( $away < 1 || 'clanbite_team' !== get_post_type( $away ) ) {
			return;
		}
		foreach ( $outside as $key ) {
			if ( metadata_exists( 'post', $post_id, $key ) ) {
				delete_post_meta( $post_id, $key );
			}
		}
	}

	/**
	 * Store the scores the editor sent, including zeros.
	 *
	 * WordPress does not write a REST meta value that equals its registered default, so a 0 sent by the editor would otherwise
	 * look like a score nobody entered. The editor sends only the details that changed; when it marks a match finished it also
	 * sends `clanbite_confirm_scores`, and any score never stored is then the 0 it showed. A stored score is never replaced here.
	 *
	 * @param  \WP_Post         $post    Match.
	 * @param  \WP_REST_Request $request Request.
	 * @return void
	 */
	public function store_sent_scores( $post, $request ): void {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		$meta      = is_array( $request['meta'] ) ? $request['meta'] : array();
		$finishing = ! empty( $request['clanbite_confirm_scores'] )
		&& self::STATUS_FINISHED === (string) get_post_meta( $post->ID, 'clanbite_match_status', true );
		foreach ( array( 'clanbite_match_home_score', 'clanbite_match_away_score' ) as $key ) {
			if ( ( isset( $meta[ $key ] ) || $finishing ) && ! metadata_exists( 'post', $post->ID, $key ) ) {
				add_post_meta( $post->ID, $key, absint( $meta[ $key ] ?? 0 ), true );
			}
		}
	}

	/**
	 * Keep only a clean list of set scores: `[[25,20],[22,25]]`, at most nine sets of two whole numbers each.
	 *
	 * @since 1.16.0
	 *
	 * @param mixed $value Value being saved, a JSON string.
	 * @return string The same list as JSON, or an empty string when it is not one.
	 */
	public function sanitize_match_sets( $value ): string {
		$list = is_string( $value ) ? json_decode( $value, true ) : null;
		if ( ! is_array( $list ) || array() === $list || count( $list ) > 9 ) {
			return '';
		}
		$clean = array();
		foreach ( $list as $set ) {
			if ( ! is_array( $set ) || 2 !== count( $set ) || ! is_numeric( $set[0] ?? null ) || ! is_numeric( $set[1] ?? null ) ) {
				return '';
			}
			$clean[] = array( max( 0, min( 1000, (int) $set[0] ) ), max( 0, min( 1000, (int) $set[1] ) ) );
		}

		return (string) wp_json_encode( $clean );
	}

	/**
	 * The finished result of a match as it is stored right now.
	 *
	 * @since 1.16.0
	 *
	 * @param  int $post_id Match post ID.
	 * @return array<string, int>|null Keys `home_team_id`, `away_team_id`, `home_score`, `away_score`, `winner_team_id`, `loser_team_id`; null while the match is not finished or a score is missing.
	 */
	public function current_result( int $post_id ): ?array {
		return $this->read_finished_result( $post_id );
	}

	/**
	 * The finished result as it is stored right now.
	 *
	 * @param  int $post_id Match post ID.
	 * @return array<string, int>|null Null while the match is not finished or a score is missing.
	 */
	private function read_finished_result( int $post_id ): ?array {
		// Read the database, not what this request cached before another one wrote.
		wp_cache_delete( $post_id, 'post_meta' );
		if ( self::STATUS_FINISHED !== (string) get_post_meta( $post_id, 'clanbite_match_status', true )
			|| ! metadata_exists( 'post', $post_id, 'clanbite_match_home_score' )
			|| ! metadata_exists( 'post', $post_id, 'clanbite_match_away_score' )
		) {
			return null;
		}
		$home_team  = (int) get_post_meta( $post_id, 'clanbite_match_home_team_id', true );
		$away_team  = (int) get_post_meta( $post_id, 'clanbite_match_away_team_id', true );
		$home_score = (int) get_post_meta( $post_id, 'clanbite_match_home_score', true );
		$away_score = (int) get_post_meta( $post_id, 'clanbite_match_away_score', true );
		$winner     = 0;
		$loser      = 0;
		// The higher score, or the winner of the shootout when level (see clanbite_match_winner_side()).
		$side = clanbite_match_winner_side( $post_id, $home_score, $away_score );
		if ( '' !== $side ) {
			$winner = 'home' === $side ? $home_team : $away_team;
			$loser  = 'home' === $side ? $away_team : $home_team;
		}

		return array(
			'home_team_id'   => $home_team,
			'away_team_id'   => $away_team,
			'home_score'     => $home_score,
			'away_score'     => $away_score,
			'winner_team_id' => $winner,
			'loser_team_id'  => $loser,
		);
	}

	/**
	 * Record and deliver a result. Call only while holding the match's lock.
	 *
	 * @param  int $post_id Match post ID.
	 * @return bool Whether the result was announced now.
	 */
	private function record_result_while_locked( int $post_id ): bool {
		$result = $this->read_finished_result( $post_id );
		$state  = (string) get_post_meta( $post_id, 'clanbite_match_result_recorded', true );
		if ( null === $result || '1' === $state ) {
			return false;
		}
		// A finished match keeps the sport it was played under, so a later change of the site's sport leaves its result and table points alone.
		if ( function_exists( 'clanbite_pin_match_sport' ) ) {
			clanbite_pin_match_sport( $post_id );
		}
		// An edit may land between the separate reads: carry on only with a result that reads the same twice. A check that arrived
		// while the lock was held did nothing, so the newest values are taken here rather than left to it.
		for ( $try = 0; $try < 3; $try++ ) {
			$again = $this->read_finished_result( $post_id );
			if ( $again === $result ) {
				break;
			}
			$result = $again;
		}
		if ( null === $result || $this->read_finished_result( $post_id ) !== $result ) {
			return false;
		}

		$attempts = (int) get_post_meta( $post_id, 'clanbite_match_result_attempts', true );
		if ( $attempts >= 5 ) {
			return false;
		}
		update_post_meta( $post_id, 'clanbite_match_result_attempts', $attempts + 1 );
		update_post_meta( $post_id, 'clanbite_match_result_recorded', 'pending' );
		wp_clear_scheduled_hook( 'clanbite_match_result_retry', array( $post_id ) );
		wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, 'clanbite_match_result_retry', array( $post_id ) );

		/**
		 * Fires when a match is finished and its result is final.
		 *
		 * Use it for rewards, awards and statistics. `winner_team_id` and `loser_team_id` are 0 for a draw, and also 0 for a side that
		 * is an external opponent (not a team on this site). It fires once for a match, except that a delivery interrupted by an error
		 * is repeated: make what you do safe to repeat.
		 *
		 * @since 1.11.0
		 *
		 * @param int                  $post_id Match post ID.
		 * @param array<string, mixed> $result  Keys: `home_team_id`, `away_team_id`, `home_score`, `away_score`, `winner_team_id`, `loser_team_id`.
		 * @param Matches              $extension Matches extension instance.
		 */
		do_action( 'clanbite_match_result_recorded', $post_id, $result, $this );

		update_post_meta( $post_id, 'clanbite_match_result_recorded', '1' );
		delete_post_meta( $post_id, 'clanbite_match_result_attempts' );
		wp_clear_scheduled_hook( 'clanbite_match_result_retry', array( $post_id ) );

		return true;
	}

	/**
	 * Load Match list and Match card blocks from the plugin root `build/matches` bundle (metadata collection).
	 *
	 * @return void
	 */
	public function register_match_block_libraries(): void {
		$base     = clanbite()->path . 'build/matches';
		$manifest = $base . '/blocks-manifest.php';

		if ( ! is_dir( $base ) || ! is_readable( $manifest ) ) {
			add_action( 'admin_notices', array( $this, 'render_notice_missing_match_assets' ) );
			return;
		}

		$this->register_extension_block_types_from_metadata_collection( 'build/matches' );
	}

	/**
	 * Admin notice when block build output is missing (run package `npm run build`).
	 *
	 * @return void
	 */
	public function render_notice_missing_match_assets(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		$relevant = false;
		if ( 'edit-clanbite_match' === $screen->id ) {
			$relevant = true;
		}
		if ( 'post' === $screen->base && 'clanbite_match' === $screen->post_type ) {
			$relevant = true;
		}
		if ( 'toplevel_page_clanbite' === $screen->id ) {
			$relevant = true;
		}
		if ( ! $relevant ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__(
				'Some match blocks are missing from this copy of Clanbite. Delete Clanbite, then install it again from a fresh download.',
				'clanbite'
			)
		);
	}

	/**
	 * Enqueue the block editor script that registers the Match details document sidebar.
	 *
	 * @return void
	 */
	public function enqueue_match_editor(): void {
		// The sidebar panel only renders for matches (see MatchDocumentPanel in the script), so skip every other editor screen.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$path = clanbite()->path . 'build/clanbite-match-editor/index.asset.php';
		if ( ! is_readable( $path ) ) {
			return;
		}

		$asset = include $path;
		$deps  = isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array();
		$ver   = isset( $asset['version'] ) ? (string) $asset['version'] : '1.0.0';
		// The script reads these from `window.wp`: the team picker's filter, the match time, and saving only what changed.
		$deps = array_values( array_unique( array_merge( $deps, array( 'wp-api-fetch', 'wp-date', 'wp-hooks' ) ) ) );

		wp_enqueue_script(
			'clanbite-match-editor',
			clanbite()->url . 'build/clanbite-match-editor/index.js',
			$deps,
			$ver,
			true
		);
		// Whether this match is played as sets, so the sidebar offers the points of each set beside the score.
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads which match the editor opened.
		wp_add_inline_script(
			'clanbite-match-editor',
			'window.clanbiteMatchEditor = ' . wp_json_encode(
				array(
					'usesSets'   => function_exists( 'clanbite_sport_uses_sets' ) && clanbite_sport_uses_sets( $post_id ),
					'sport'      => function_exists( 'clanbite_get_active_sport' ) ? (string) clanbite_get_active_sport( $post_id )['label'] : '',
					'sportFixed' => $post_id > 0 && '' !== (string) get_post_meta( $post_id, 'clanbite_match_sport', true ),
					// Whether the sport can be played on when level, and settled by a shootout: the sidebar then offers how it was decided.
					'playsOn'    => function_exists( 'clanbite_get_active_sport' ) && null !== ( clanbite_get_active_sport( $post_id )['overtime'] ?? null ),
					'shootout'   => function_exists( 'clanbite_get_active_sport' ) && ! empty( clanbite_get_active_sport( $post_id )['shootout'] ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Build a `meta_query` fragment for list blocks (optional team + status).
	 *
	 * @param  int    $team_id `clanbite_team` post ID or 0 for any team.
	 * @param  string $status  Status slug or empty for any status.
	 * @return array<int|string, mixed>
	 */
	protected function build_block_meta_query( int $team_id, string $status ): array {
		$parts = array();
		if ( $team_id > 0 ) {
			$parts[] = array(
				'relation' => 'OR',
				array(
					'key'   => 'clanbite_match_home_team_id',
					'value' => $team_id,
				),
				array(
					'key'   => 'clanbite_match_away_team_id',
					'value' => $team_id,
				),
			);
		}
		$allowed = array_keys( $this->get_status_choices() );
		if ( '' !== $status && in_array( $status, $allowed, true ) ) {
			$parts[] = array(
				'key'   => 'clanbite_match_status',
				'value' => $status,
			);
		}
		if ( count( $parts ) === 0 ) {
			return array();
		}
		if ( count( $parts ) === 1 ) {
			return $parts[0];
		}

		return array_merge( array( 'relation' => 'AND' ), $parts );
	}

	/**
	 * Collect referenced `clanbite_team` IDs from match posts for cache priming.
	 *
	 * @param  array<int, \WP_Post> $match_posts Match posts (any status handled by callers).
	 * @return array<int, int>
	 */
	protected function collect_team_ids_from_match_posts( array $match_posts ): array {
		$ids = array();
		foreach ( $match_posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$ids[] = (int) get_post_meta( $post->ID, 'clanbite_match_home_team_id', true );
			$ids[] = (int) get_post_meta( $post->ID, 'clanbite_match_away_team_id', true );
		}

		return $ids;
	}

	/**
	 * Prime WordPress post cache for team rows referenced by matches (reduces per-row `get_post()` overhead).
	 *
	 * @param  array<int, int|string> $team_ids Team post IDs (non-positive values ignored).
	 * @return void
	 */
	protected function prime_team_post_cache( array $team_ids ): void {
		$ids = array_values(
			array_unique(
				array_filter(
					array_map( 'absint', $team_ids ),
					static function ( int $id ): bool {
						return $id > 0;
					}
				)
			)
		);
		if ( array() === $ids ) {
			return;
		}

		get_posts(
			array(
				'post_type'              => 'clanbite_team',
				'post__in'               => $ids,
				'posts_per_page'         => count( $ids ),
				'post_status'            => 'any',
				'orderby'                => 'post__in',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);
	}

	/**
	 * Prime team post cache for all matches in a batch (SSR lists, REST collections).
	 *
	 * @param  array<int, \WP_Post> $match_posts Match posts from `WP_Query`.
	 * @return void
	 */
	public function prime_team_post_cache_for_match_posts( array $match_posts ): void {
		$this->prime_team_post_cache( $this->collect_team_ids_from_match_posts( $match_posts ) );
	}

	/**
	 * HTML for the Match list block (`render.php` entry point).
	 *
	 * @param  array<string, mixed> $attributes Block attributes (`teamId`, `limit`, `statusFilter`, `order`).
	 * @return string HTML (escaped internally).
	 */
	public function render_list_block_markup( array $attributes ): string {
		$team_id = (int) ( $attributes['teamId'] ?? 0 );
		$limit   = (int) ( $attributes['limit'] ?? 0 );
		if ( $limit < 1 ) {
			$limit = max( 1, (int) $this->admin->get( 'default_list_limit', 10 ) );
		}
		$limit = min( 50, max( 1, $limit ) );

		$status = sanitize_key( (string) ( $attributes['statusFilter'] ?? '' ) );
		$order  = strtolower( (string) ( $attributes['order'] ?? 'asc' ) ) === 'desc' ? 'DESC' : 'ASC';

		$show_scores = (bool) $this->admin->get( 'show_scores', true );
		$fmt         = (string) $this->admin->get( 'datetime_format', 'M j, Y g:i a' );

     // phpcs:disable WordPress.DB.SlowDBQuery -- Block list sorts by `clanbite_match_scheduled_at`; optional `meta_query` scopes by team/status.
		$args = array(
			'post_type'              => 'clanbite_match',
			'post_status'            => 'publish',
			'posts_per_page'         => $limit,
			'orderby'                => 'meta_value',
			'meta_key'               => 'clanbite_match_scheduled_at',
			'meta_type'              => 'DATETIME',
			'order'                  => $order,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);

		$meta_query = $this->build_block_meta_query( $team_id, $status );
		$game       = absint( $attributes['gameId'] ?? 0 );
		if ( $game > 0 ) {
			$only       = array(
				'key'   => 'clanbite_match_game',
				'value' => $game,
			);
			$meta_query = empty( $meta_query ) ? array( $only ) : array(
				'relation' => 'AND',
				$meta_query,
				$only,
			);
		}
		if ( ! empty( $meta_query ) ) {
			$args['meta_query'] = $meta_query;
		}
		// Only one competition or season, when the block names one.
		$competition = \Kernowdev\Clanbite\Extensions\Matches\Competitions::resolve( absint( $attributes['competitionId'] ?? 0 ), ! empty( $attributes['competitionCurrent'] ) );
		if ( $competition > 0 ) {
			$args['tax_query'] = \Kernowdev\Clanbite\Extensions\Matches\Competitions::tax_query( $competition ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One indexed term, with the list's own limit.
		}

		$q = new \WP_Query( $args );
     // phpcs:enable WordPress.DB.SlowDBQuery
		$viewer_id = is_user_logged_in() ? (int) get_current_user_id() : 0;

		ob_start();
		if ( ! $q->have_posts() ) {
			if ( function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview() ) {
				// Block editor preview on a site without matches: sample rows in the same markup.
				ob_end_clean();
				return $this->demo_list_markup( $show_scores );
			}
			echo '<div class="clanbite-match-list clanbite-match-list--empty">' . clanbite_render_empty_state( __( 'No matches to show.', 'clanbite' ), array( 'context' => 'matches' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
			return (string) ob_get_clean();
		}

		$this->prime_team_post_cache_for_match_posts( $q->posts );

		echo '<ul class="clanbite-match-list">';
		while ( $q->have_posts() ) {
			$q->the_post();
			$pid  = (int) get_the_ID();
			$post = get_post();
			if ( $post instanceof \WP_Post && ! $this->viewer_can_see_match( $post, $viewer_id ) ) {
				continue;
			}
			$h          = (int) get_post_meta( $pid, 'clanbite_match_home_team_id', true );
			$a          = (int) get_post_meta( $pid, 'clanbite_match_away_team_id', true );
			$away_title = function_exists( 'clanbite_matches_resolve_away_team_title' )
			? clanbite_matches_resolve_away_team_title( $pid )
			: clanbite_matches_team_title( $a );
			$st         = (string) get_post_meta( $pid, 'clanbite_match_status', true );
			$raw        = (string) get_post_meta( $pid, 'clanbite_match_scheduled_at', true );
			$hs         = (int) get_post_meta( $pid, 'clanbite_match_home_score', true );
			$as         = (int) get_post_meta( $pid, 'clanbite_match_away_score', true );

			$choices = $this->get_status_choices();
			$st_lbl  = $choices[ $st ] ?? $st;

			echo '<li class="clanbite-match-list__item is-' . esc_attr( sanitize_html_class( $st ) ) . '">';
			echo '<a class="clanbite-match-list__link" href="' . esc_url( get_permalink() ) . '">';
			echo '<span class="clanbite-match-list__teams">';
			echo esc_html( clanbite_matches_team_title( $h ) . ' vs ' . $away_title );
			echo '</span> ';
			if ( $show_scores && $this->status_has_score( $st ) ) {
				echo '<span class="clanbite-match-list__score">' . esc_html( (string) $hs . ' – ' . (string) $as ) . '</span> ';
			}
			echo '<span class="clanbite-match-list__meta">';
			echo esc_html( clanbite_matches_format_datetime_local( $raw, $fmt ) );
			echo ' · ';
			echo '<span class="clanbite-match-list__status">' . esc_html( $st_lbl ) . '</span>';
			echo '</span>';
			echo '</a>';
			echo '</li>';
		}
		echo '</ul>';
		wp_reset_postdata();

		// If everything was filtered, show the empty state.
		$out = (string) ob_get_clean();
		if ( false !== strpos( $out, '<ul class="clanbite-match-list">' )
			&& false !== strpos( $out, '</ul>' )
			&& false === strpos( $out, 'clanbite-match-list__item' )
		) {
			return '<div class="clanbite-match-list clanbite-match-list--empty">' . clanbite_render_empty_state( __( 'No matches to show.', 'clanbite' ), array( 'context' => 'matches' ) ) . '</div>';
		}

		return $out;
	}

	/**
	 * HTML for the Match card block (`render.php` entry point).
	 *
	 * @param  array<string, mixed> $attributes Block attributes (`matchId`).
	 * @return string HTML (escaped internally).
	 */
	public function render_card_block_markup( array $attributes ): string {
		$match_id = (int) ( $attributes['matchId'] ?? 0 );
		if ( $match_id <= 0 && function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview() ) {
			// Block editor preview with no match chosen: the latest published match, or a sample card.
			$latest = get_posts(
				array(
					'post_type'      => 'clanbite_match',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			if ( array() === $latest ) {
					return $this->demo_card_markup( (bool) $this->admin->get( 'show_scores', true ) );
			}
			$match_id = (int) $latest[0];
		}
		if ( $match_id <= 0 ) {
			return '<div class="clanbite-match-card clanbite-match-card--placeholder"><p>' . esc_html__( 'Select a match in the block settings.', 'clanbite' ) . '</p></div>';
		}

		$post = get_post( $match_id );
		if ( ! $post || 'clanbite_match' !== $post->post_type || ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $match_id ) ) ) {
			return '<div class="clanbite-match-card clanbite-match-card--missing"><p>' . esc_html__( 'Match not found.', 'clanbite' ) . '</p></div>';
		}

		$viewer_id = is_user_logged_in() ? (int) get_current_user_id() : 0;
		if ( ! $this->viewer_can_see_match( $post, $viewer_id ) ) {
			return '<div class="clanbite-match-card clanbite-match-card--forbidden"><p>' . esc_html__( 'This match is not available.', 'clanbite' ) . '</p></div>';
		}

		$this->prime_team_post_cache_for_match_posts( array( $post ) );

		$data        = $this->match_to_rest_array( $post );
		$show_scores = (bool) $this->admin->get( 'show_scores', true );
		$choices     = $this->get_status_choices();
		$st_lbl      = $choices[ $data['status'] ] ?? $data['status'];

		$away_team_title = isset( $data['awayTeamTitle'] ) ? trim( wp_strip_all_tags( (string) $data['awayTeamTitle'] ) ) : '';
		$away_logo_alt   = '' !== $away_team_title
		? sprintf(
		/* translators: %s: opposing team name. */
			__( 'Logo for %s', 'clanbite' ),
			$away_team_title
		)
		: __( 'Away team logo', 'clanbite' );

		ob_start();
		$home_id     = (int) ( $data['homeTeamId'] ?? 0 );
		$away_id     = (int) ( $data['awayTeamId'] ?? 0 );
		$has_score   = $show_scores && $this->status_has_score( (string) $data['status'] );
		$home_score  = (int) $data['homeScore'];
		$away_score  = (int) $data['awayScore'];
		$finished    = in_array( (string) $data['status'], array( self::STATUS_FINISHED, 'completed' ), true );
		$winner      = $has_score && $finished ? clanbite_match_winner_side( $match_id, $home_score, $away_score ) : '';
		$ext         = isset( $data['awayExternal'] ) && is_array( $data['awayExternal'] ) ? $data['awayExternal'] : array();
		$logo        = isset( $ext['logoUrl'] ) ? (string) $ext['logoUrl'] : '';
		$away_link   = isset( $ext['profileUrl'] ) ? (string) $ext['profileUrl'] : '';
		$team_avatar = static function ( int $team_id ): string {
			return $team_id > 0 && function_exists( 'clanbite_render_avatar' )
				? clanbite_render_avatar(
					array(
						'type'      => 'team',
						'id'        => $team_id,
						'size'      => 'medium',
						'context'   => 'match',
						'show_rank' => false,
					)
				)
				: '';
		};
		$team_name   = static function ( int $team_id, string $title, string $url = '' ): string {
			$url = '' !== $url ? $url : ( $team_id > 0 && function_exists( 'clanbite_get_team_url' ) ? (string) clanbite_get_team_url( $team_id ) : '' );

			return '' !== $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
		};
		?>
		<?php // `data-match-id` lets the card's script follow a live scorer or timeline on the same page. ?>
		<article class="clanbite-match-card is-<?php echo esc_attr( sanitize_html_class( (string) $data['status'] ) ); ?>" data-match-id="<?php echo esc_attr( (string) $match_id ); ?>">
		<?php if ( ! ( is_singular( 'clanbite_match' ) && get_queried_object_id() === $match_id ) ) : // The match's own page already has its title. ?>
			<h3 class="clanbite-match-card__title">
				<a href="<?php echo esc_url( $data['link'] ); ?>"><?php echo esc_html( $data['title'] ); ?></a>
			</h3>
		<?php endif; ?>
			<div class="clanbite-match-card__top">
				<span class="clanbite-match-card__status"><?php echo esc_html( $st_lbl ); ?></span>
			<?php if ( ! empty( $data['venue'] ) ) : ?>
				<span class="clanbite-match-card__venue"><?php echo esc_html( $data['venue'] ); ?></span>
			<?php endif; ?>
			</div>
			<div class="clanbite-match-card__teams">
				<div class="clanbite-match-card__team clanbite-match-card__home<?php echo 'home' === $winner ? ' is-winner' : ''; ?>">
					<?php echo $team_avatar( $home_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by the shared avatar helper. ?>
					<span class="clanbite-match-card__name"><?php echo $team_name( $home_id, (string) $data['homeTeamTitle'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?></span>
				</div>
				<div class="clanbite-match-card__center">
				<?php if ( $has_score ) : ?>
					<p class="clanbite-match-card__score">
						<span class="screen-reader-text">
							<?php
							/* translators: 1: home team, 2: home score, 3: away team, 4: away score. */
							echo esc_html( sprintf( __( '%1$s %2$d, %3$s %4$d', 'clanbite' ), (string) $data['homeTeamTitle'], $home_score, (string) $data['awayTeamTitle'], $away_score ) );
							?>
						</span>
						<span aria-hidden="true"><?php echo esc_html( (string) $home_score . ' – ' . (string) $away_score ); ?></span>
					</p>
				<?php else : ?>
					<p class="clanbite-match-card__vs"><?php esc_html_e( 'vs', 'clanbite' ); ?></p>
				<?php endif; ?>
					<?php $decided_label = $has_score && $finished ? clanbite_match_decided_label( $match_id ) : ''; ?>
					<?php if ( '' !== $decided_label ) : ?>
						<p class="clanbite-match-card__decided"><?php echo esc_html( $decided_label ); ?></p>
					<?php endif; ?>
					<p class="clanbite-match-card__when"><?php echo esc_html( $data['scheduledLabel'] ); ?></p>
				</div>
				<div class="clanbite-match-card__team clanbite-match-card__away<?php echo 'away' === $winner ? ' is-winner' : ''; ?>">
				<?php if ( '' !== $logo ) : ?>
					<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $away_logo_alt ); ?>" class="clanbite-match-card__away-logo" width="64" height="64" loading="lazy" decoding="async" />
				<?php else : ?>
					<?php echo $team_avatar( $away_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by the shared avatar helper. ?>
				<?php endif; ?>
					<span class="clanbite-match-card__name"><?php echo $team_name( $away_id, (string) $data['awayTeamTitle'], $away_link ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?></span>
				</div>
			</div>
		</article>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Whether a match has a score worth showing: one that has not started, or was called off, has none ("0 – 0" would read as
	 * a result).
	 *
	 * @param  string $status Match status.
	 * @return bool
	 */
	private function status_has_score( string $status ): bool {
		return ! in_array( $status, array( '', self::STATUS_SCHEDULED, self::STATUS_CANCELLED ), true );
	}

	/**
	 * Sample match rows for the block editor preview (same markup as the real list).
	 *
	 * @param  bool $show_scores Whether the list shows scores.
	 * @return string HTML.
	 */
	private function demo_list_markup( bool $show_scores ): string {
		$choices = $this->get_status_choices();
		$rows    = array(
			array( 'Night Owls vs Rival Squad', '+2 days', 'scheduled', '' ),
			array( 'Night Owls vs Midnight Raiders', '-3 days', 'completed', '13 – 9' ),
			array( 'Night Owls vs Pixel Pirates', '-10 days', 'completed', '7 – 13' ),
		);
		$fmt     = (string) $this->admin->get( 'datetime_format', 'M j, Y g:i a' );
		$out     = '<ul class="clanbite-match-list">';
		foreach ( $rows as $row ) {
			$status = isset( $choices[ $row[2] ] ) ? $choices[ $row[2] ] : $row[2];
			$out   .= '<li class="clanbite-match-list__item"><a class="clanbite-match-list__link" href="#"><span class="clanbite-match-list__teams">' . esc_html( $row[0] ) . '</span><span class="clanbite-match-list__meta">'
			. esc_html( wp_date( $fmt, strtotime( $row[1] ) ) ) . ' · ' . esc_html( $status ) . ( $show_scores && '' !== $row[3] ? ' · ' . esc_html( $row[3] ) : '' ) . '</span></a></li>';
		}

		return $out . '</ul>';
	}

	/**
	 * A sample match card for the block editor preview (same markup as the real card).
	 *
	 * @param  bool $show_scores Whether the card shows the score.
	 * @return string HTML.
	 */
	private function demo_card_markup( bool $show_scores ): string {
		$choices = $this->get_status_choices();
		$status  = isset( $choices['completed'] ) ? $choices['completed'] : 'completed';
		$fmt     = (string) $this->admin->get( 'datetime_format', 'M j, Y g:i a' );

		return '<article class="clanbite-match-card"><h3 class="clanbite-match-card__title"><a href="#">Night Owls vs Rival Squad</a></h3>'
		. '<p class="clanbite-match-card__teams"><span class="clanbite-match-card__home">Night Owls</span><span class="clanbite-match-card__vs"> ' . esc_html__( 'vs', 'clanbite' ) . ' </span><span class="clanbite-match-card__away">Rival Squad</span></p>'
		. '<p class="clanbite-match-card__when">' . esc_html( wp_date( $fmt, strtotime( '-2 days' ) ) ) . '</p><p class="clanbite-match-card__status">' . esc_html( $status ) . '</p>'
		. ( $show_scores ? '<p class="clanbite-match-card__score">13 – 9</p>' : '' ) . '</article>';
	}

	/**
	 * Register the single match block template, so block themes can edit it in the Site Editor.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public function register_match_templates(): void {
		$this->register_extension_templates(
			array(
				'teams-activity'         => array(
					'title'       => __( 'Team feed', 'clanbite' ),
					'description' => __( 'A team’s live matches and latest news.', 'clanbite' ),
					'path'        => clanbite()->path . 'templates/teams/teams-activity.html',
				),
				'single-clanbite_game'   => array(
					'title'       => __( 'Game', 'clanbite' ),
					'description' => __( 'The page of a game that has its own page.', 'clanbite' ),
					'path'        => clanbite()->path . 'templates/games/single-clanbite_game.html',
					'post_types'  => array( 'clanbite_game' ),
				),
				'archive-clanbite_game'  => array(
					'title'       => __( 'Games', 'clanbite' ),
					'description' => __( 'The list of games that have their own page.', 'clanbite' ),
					'path'        => clanbite()->path . 'templates/games/archive-clanbite_game.html',
				),
				'archive-clanbite_match' => array(
					'title'       => __( 'Matches', 'clanbite' ),
					'description' => __( 'The list of all matches.', 'clanbite' ),
					'path'        => clanbite()->path . 'templates/matches/archive-clanbite_match.html',
				),
				'single-clanbite_match'  => array(
					'title'       => __( 'Match', 'clanbite' ),
					'description' => __( 'One match’s page.', 'clanbite' ),
					'path'        => clanbite()->path . 'templates/matches/single-clanbite_match.html',
					'post_types'  => array( 'clanbite_match' ),
				),
			)
		);
	}

	/**
	 * Use the plugin matches archive in a classic theme that has no archive of its own.
	 *
	 * @since 1.15.0
	 *
	 * @param  string $template Path passed by WordPress.
	 * @return string Template path to load.
	 */
	public function maybe_archive_match_template( string $template ): string {
		if ( ! is_post_type_archive( 'clanbite_match' ) || wp_is_block_theme() || str_starts_with( wp_basename( $template ), 'archive-clanbite_match' ) ) {
			return $template;
		}

		$plugin = clanbite()->path . 'templates/matches/archive-clanbite_match.php';

		return is_readable( $plugin ) ? $plugin : $template;
	}

	/**
	 * Use the plugin single template for match permalinks when the theme has no override.
	 *
	 * @param  string $template Path passed by WordPress.
	 * @return string Template path to load.
	 */
	public function maybe_single_match_template( string $template ): string {
		if ( ! is_singular( 'clanbite_match' ) ) {
			return $template;
		}

		// Block themes use the block template (the Site Editor's, the theme's or ours). A theme's own PHP template also wins.
		if ( wp_is_block_theme() || str_starts_with( wp_basename( $template ), 'single-clanbite_match' ) ) {
			return $template;
		}

		$plugin = clanbite()->path . 'templates/matches/single-clanbite_match.php';
		if ( is_readable( $plugin ) ) {
			return $plugin;
		}

		return $template;
	}
}
