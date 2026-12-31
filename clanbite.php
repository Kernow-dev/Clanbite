<?php
/**
 * Plugin Name: Clanbite: Teams, Matches & Leagues for Clubs, Esports and Communities
 * Plugin URI: https://clanbite.com
 * Description: Run a club, team or league on WordPress: player profiles, team pages, matches, scores, league tables and events. For sports, esports and any group.
 * Version: 1.16.0
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * Author: kernow.dev
 * Author URI: https://kernow.dev
 * Donate link: https://kernow.dev
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: clanbite
 * Domain Path: /languages
 *
 * @link    https://clanbite.com/
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

use AllowDynamicProperties;
use Kernowdev\Clanbite\Admin\Settings;
use Kernowdev\Clanbite\Extensions\Loader as Extension_Loader;
use Kernowdev\Clanbite\Cross_Site_Match_Sync;
use Kernowdev\Clanbite\Public_Rest;
use Kernowdev\Clanbite\Wordban;

// The checks below run before anything else is loaded: the rest of the plugin uses PHP 8.2 syntax, so on an older PHP it
// must not be included at all. WordPress already refuses to activate the plugin on an old PHP; this covers a host that changes
// PHP afterwards, and an install that is missing its `vendor/` folder (the classes cannot load without it).
$clanbite_boot_error = '';
if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
	$clanbite_boot_error = 'php';
} elseif ( ! is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	$clanbite_boot_error = 'vendor';
}
if ( '' !== $clanbite_boot_error ) {
	add_action(
		'all_admin_notices',
		static function () use ( $clanbite_boot_error ): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			// Worded here, not when the file loads: translating before WordPress has loaded the text domain is logged as a mistake.
			$message = 'php' === $clanbite_boot_error
				/* translators: %s: Current PHP version */
				? sprintf( __( 'Clanbite requires PHP 8.2 or higher. You are running version %s.', 'clanbite' ), PHP_VERSION )
				: __( 'Clanbite is missing its vendor folder. Install a packaged release, or run composer install in the plugin folder.', 'clanbite' );
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	);

	return;
}

// Composer's autoloader loads every class, and every procedural file listed under `files` in composer.json (a new helper file
// goes there, then `composer dump-autoload`; the release build always runs `composer install`, and `composer check:autoload`
// tells you when a local vendor/ is out of date).
require_once __DIR__ . '/vendor/autoload.php';

/**
 * Main initiation class.
 */
#[AllowDynamicProperties]
final class Main {
	/**
	 * Current version.
	 *
	 * @var string
	 */
	public const VERSION = '1.16.0';

	/**
	 * Maintenance upgrade counter: the number of the last step in {@see Maintenance}. Raise it with each new step.
	 *
	 * @var int
	 */
	public const MAINTENANCE_VERSION = 13;

	/**
	 * Singleton instance of plugin.
	 *
	 * @var Main|null
	 */
	protected static ?Main $instance = null;

	/**
	 * The token, used to prefix values in DB.
	 *
	 * @var   string
	 */
	protected string $_token = 'clanbite_';

	/**
	 * URL of the plugin directory.
	 *
	 * @var string
	 */
	public string $url = '';

	/**
	 * Path of the plugin directory.
	 *
	 * @var string
	 */
	public string $path = '';

	/**
	 * Plugin basename.
	 *
	 * @var string
	 */
	public string $basename = '';

	/**
	 * The main plugin file.
	 *
	 * @var string
	 */
	public string $file;

	/**
	 * Detailed activation error messages.
	 *
	 * @var array
	 */
	protected array $activation_errors = array();

	/**
	 * Result of the requirements check, remembered for the request.
	 *
	 * @var bool|null
	 */
	private ?bool $requirements_met = null;

	/**
	 * Extension loader (assigned in {@see init()} after textdomain load).
	 *
	 * @var Extension_Loader|null Null until {@see init()} runs.
	 */
	public ?Extension_Loader $extensions = null;

	/**
	 * Creates or returns an instance of this class.
	 *
	 * @return Main A single instance of this class.
	 */
	public static function instance(): Main {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Sets up our plugin.
	 */
	protected function __construct() {
		$this->file     = basename( __FILE__ );
		$this->basename = plugin_basename( __FILE__ );
		$this->url      = plugin_dir_url( __FILE__ );
		$this->path     = plugin_dir_path( __FILE__ );
	}

	/**
	 * Activate the plugin.
	 */
	public function _activate(): void {
		// Bail early if requirements aren't met.
		if ( ! $this->check_requirements() ) {
			return;
		}

		Extension_Loader::persist_required_extensions_on_activation();
		// Regenerate on next request so extensions that register rewrites on `init` are included.
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Check if the plugin meets requirements before bootstrapping.
	 *
	 * When requirements fail, an admin notice is shown and {@see init()} does not run.
	 * The plugin file stays loaded; the site owner fixes the environment or deactivates
	 * Clanbite manually from **Plugins** (WordPress.org discourages calling `deactivate_plugins()`).
	 *
	 * @return boolean True if requirements met, false if not.
	 */
	public function check_requirements(): bool {
		if ( null !== $this->requirements_met ) {
			return $this->requirements_met;
		}
		$this->requirements_met = $this->meets_requirements();

		// Bail early if plugin meets requirements.
		if ( $this->requirements_met ) {
			return true;
		}

		// Per WordPress.org guidelines, plugins must not programmatically change activation
		// state (including self-deactivation). Surface the failure in admin and skip bootstrapping
		// until requirements are fixed or the site owner deactivates Clanbite from Plugins.
		add_action(
			'all_admin_notices',
			array( $this, 'requirements_not_met_notice' )
		);

		return false;
	}

	/**
	 * Check that all plugin requirements are met.
	 *
	 * @return boolean True if requirements are met.
	 */
	public function meets_requirements(): bool {
		// Check PHP version (as declared in plugin header: Requires PHP: 8.2).
		if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
			$this->activation_errors[] = sprintf(
				/* translators: %s: Current PHP version */
				__( 'Clanbite requires PHP 8.2 or higher. You are running version %s.', 'clanbite' ),
				PHP_VERSION
			);

			return false;
		}

		// Check WordPress version (as declared in plugin header: Requires at least: 6.9).
		global $wp_version;
		if ( version_compare( $wp_version, '6.9', '<' ) ) {
			$this->activation_errors[] = sprintf(
				/* translators: %s: Current WordPress version */
				__( 'Clanbite requires WordPress 6.9 or higher. You are running version %s.', 'clanbite' ),
				$wp_version
			);

			return false;
		}

		return true;
	}

	/**
	 * Adds a notice to the dashboard if the plugin requirements are not met.
	 */
	public function requirements_not_met_notice(): void {
		// Compile default message.
		$default_message = sprintf(
			/* translators: %s: URL to the Plugins admin screen. */
			__(
				'Clanbite cannot run until requirements are met. Fix the issues below, or deactivate Clanbite on the <a href="%s">Plugins</a> screen if you need to continue without it.',
				'clanbite'
			),
			esc_url( admin_url( 'plugins.php' ) )
		);

		// Default details to null.
		$details = null;

		// Add details if any exist.
		if ( $this->activation_errors ) {
			$details = '<small>' . implode(
				'</small><br /><small>',
				$this->activation_errors
			) . '</small>';
		}

		// Output errors.
		?>
		<div id="message" class="error">
			<p><?php echo wp_kses_post( $default_message ); ?></p>
			<?php echo wp_kses_post( $details ); ?>
		</div>
		<?php
	}

	/**
	 * Deactivate the plugin.
	 * Uninstall routines should be in uninstall.php.
	 */
	public function _deactivate(): void {
	}

	/**
	 * Hooks run at 0.
	 */
	public function early_hooks(): void {
		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ), 1 );
	}

	/**
	 * Load translations early (`plugins_loaded`, priority 1).
	 *
	 * Since WordPress 6.7, translating a string before its text domain is loaded logs a "too early" notice. Every Clanbite
	 * plugin uses this same loader; WordPress still finds language packs in `WP_LANG_DIR` on its own.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Registers the plugin's languages path.
		load_plugin_textdomain( 'clanbite', false, dirname( $this->basename ) . '/languages' );
	}

	/**
	 * Add hooks and filters.
	 * Priority needs to be
	 * < 10 for CPT_Core,
	 * < 5 for Taxonomy_Core,
	 * and 0 for Widgets because widgets_init runs at init priority 1.
	 */
	public function hooks(): void {
		add_action( 'init', array( $this, 'init' ), 0 );

		Abilities_Api::register_hooks();

		// Safety net for add-ons that cannot run on this version, and a pointer to the separate Add-on Manager.
		Compat\Compat_Monitor::register();
		Compat\Addon_Manager_Notice::register();

		add_action( 'init', array( Schema::class, 'register' ), 19 );
		add_action( 'init', array( Front_Seo::class, 'register' ), 20 );

		add_action( 'init', array( $this, 'register_shared_styles' ), 5 );
		add_filter( 'block_type_metadata', array( $this, 'version_block_assets' ) );
		add_filter( 'template_include', array( $this, 'enqueue_interactivity_for_plugin_templates' ), 9999 );
		add_action( 'init', array( $this, 'register_core_blocks' ), 20 );

		add_action( 'enqueue_block_editor_assets', array( $this, 'localize_visibility_container_block_editor' ) );

		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_icon_styles' ) );

		add_filter( 'plugin_action_links_' . $this->basename, array( $this, 'filter_plugin_action_links' ) );

		add_filter( 'block_categories_all', array( $this, 'register_block_categories' ), 5, 2 );

		// Scripts and styles.
		add_action(
			'admin_enqueue_scripts',
			array( $this, 'enqueue_admin_styles' )
		);
	}

	/**
	 * Register block editor categories (core Clanbite + per-extension groups).
	 *
	 * @param array<int, array<string, mixed>> $categories Existing categories.
	 * @param \WP_Block_Editor_Context|null    $context    Editor context (unused).
	 * @return array<int, array<string, mixed>>
	 */
	public function register_block_categories( array $categories, $context ): array {
		$ours = array(
			array(
				'slug'  => 'clanbite',
				'title' => __( 'Clanbite', 'clanbite' ),
			),
			array(
				'slug'  => 'clanbite-players',
				'title' => __( 'Clanbite Players', 'clanbite' ),
			),
			array(
				'slug'  => 'clanbite-teams',
				'title' => __( 'Clanbite Teams', 'clanbite' ),
			),
			array(
				'slug'  => 'clanbite-matches',
				'title' => __( 'Clanbite Matches', 'clanbite' ),
			),
			array(
				'slug'  => 'clanbite-groups',
				'title' => __( 'Clanbite Groups', 'clanbite' ),
			),
		);

		// Check if categories already exist to prevent duplicates.
		$existing_slugs = array_column( $categories, 'slug' );
		foreach ( $ours as $cat ) {
			if ( ! in_array( $cat['slug'], $existing_slugs, true ) ) {
				array_unshift( $categories, $cat );
			}
		}

		return $categories;
	}

	/**
	 * Prepend Settings and website links on the Plugins list screen.
	 *
	 * @param array<int, string> $links Existing action link HTML.
	 * @return array<int, string>
	 */
	public function filter_plugin_action_links( array $links ): array {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return $links;
		}

		$prepend = array();

		if ( current_user_can( 'manage_options' ) ) {
			$prepend[] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'admin.php?page=clanbite' ) ),
				esc_html__( 'Settings', 'clanbite' )
			);
		}

		$prepend[] = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( 'https://clanbite.com/' ),
			esc_html__( 'Website', 'clanbite' )
		);

		return array_merge( $prepend, $links );
	}

	/**
	 * Init hooks
	 */
	public function init(): void {
		// Bail early if requirements aren't met.
		if ( ! $this->check_requirements() ) {
			return;
		}

		// Perform maintenance.
		$this->maybe_run_maintenance();

		// Initialise plugin extensions before admin UI (settings tabs need extension metadata).
		$this->extensions = Extension_Loader::instance();

		// Must run on every request: REST (`/wp-json/...`) is not `is_admin()`, but the
		// React settings app calls `clanbite/v1/admin/*` from the browser.
		Settings::instance();
		\Kernowdev\Clanbite\Admin\Getting_Started::register();

		add_action( 'rest_api_init', array( Public_Rest::class, 'register_routes' ) );
		add_action( 'rest_api_init', array( Cross_Site_Match_Sync::class, 'register_routes' ) );

		add_action( 'init', array( Block_Patterns::class, 'register' ), 100 );
		add_action( 'init', array( $this, 'maybe_flush_rewrites_after_migration' ), 999 );

		Wordban::register_hooks();
		Editor_Preview::register();

		// Reward events: one registration that Points pays and Awards counts (see inc/rewards/functions.php).
		Rewards::register_hooks();
		Builtin_Rewards::register_hooks();

		// Reporting content: one system for every extension (see inc/reports/functions.php).
		Reports\Targets::register();
		Theme_Fit::register();
		add_action( 'clanbite_continue_extension_uninstall', array( Maintenance::class, 'continue_uninstall' ) );
		add_action( 'clanbite_pin_started_matches', array( Maintenance::class, 'continue_pinning' ) );
		Reports\Admin::register();
		Settings_Screens\Save::register();

		// Invite links: teams here, groups in Clanbite Social Kit (see inc/invites/functions.php).
		Invites\Landing::register();
		Invites\Targets::register();
		add_action( 'rest_api_init', array( Invites\Rest::class, 'register_routes' ) );
		add_action( 'init', array( Invites\Schema::class, 'maybe_upgrade' ), 5 );
		Reports\Migration::register();
		add_action( 'rest_api_init', array( Reports\Rest::class, 'register_routes' ) );
		add_action( 'init', array( Reports\Schema::class, 'maybe_upgrade' ), 5 );
	}

	/**
	 * Refresh permalinks once after the rebrand migration renamed the post types (it sets a flag; this must run after they register).
	 *
	 * @return void
	 */
	public function maybe_flush_rewrites_after_migration(): void {
		if ( '1' !== get_option( 'clanbite_pending_rewrite_flush', '' ) ) {
			return;
		}

		// The flag goes only once the flush has finished, so a request that dies part way tries again.
		flush_rewrite_rules( false );
		delete_option( 'clanbite_pending_rewrite_flush' );
	}

	/**
	 * Register plugin blocks that are not tied to a single extension bundle.
	 *
	 * @return void
	 */
	public function register_core_blocks(): void {
		if ( ! $this->check_requirements() ) {
			return;
		}

		foreach ( array( 'visibility-container', 'report-button', 'reports-queue', 'invite' ) as $name ) {
			$path = $this->path . 'build/core/' . $name;
			if ( is_dir( $path ) ) {
				register_block_type( $path );
			}
		}
	}

	/**
	 * Pass role labels into the block editor for the visibility container token fields.
	 *
	 * @return void
	 */
	public function localize_visibility_container_block_editor(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		$block    = $registry->get_registered( 'clanbite/visibility-container' );
		if ( ! $block instanceof \WP_Block_Type || empty( $block->editor_script ) ) {
			return;
		}

		$handle = $block->editor_script;
		if ( is_array( $handle ) ) {
			$handle = $handle[0];
		}
		$handle = (string) $handle;
		if ( '' === $handle || ! wp_script_is( $handle, 'registered' ) ) {
			return;
		}

		/**
		 * Filter the editor script handle used to localize visibility-container role data.
		 *
		 * Default is the handle WordPress registered for the block’s `editorScript` (from block.json).
		 *
		 * @param string $handle Editor script handle.
		 */
		$handle = (string) apply_filters( 'clanbite_visibility_container_editor_script_handle', $handle );

		if ( '' === $handle || ! wp_script_is( $handle, 'registered' ) ) {
			return;
		}

		$roles_out = array();
		foreach ( wp_roles()->roles as $slug => $details ) {
			$roles_out[] = array(
				'slug'  => $slug,
				'label' => translate_user_role( $details['name'] ),
			);
		}

		wp_localize_script(
			$handle,
			'clanbiteVisibilityContainer',
			array( 'roles' => $roles_out )
		);
	}

	/**
	 * Make the Interactivity API available to blocks rendered by a Clanbite plugin's own PHP template.
	 *
	 * Plugin PHP templates (group pages, classic-theme fallbacks) call `get_header()` first and render blocks afterwards, so
	 * script modules enqueued by those blocks come too late for the import map that `wp_head` prints. Without it the
	 * browser cannot resolve `@wordpress/interactivity` and every interactive block stays inert. Enqueuing a tiny module
	 * that depends on it before `wp_head` puts it in the import map; blocks enqueued later then resolve it.
	 *
	 * @param string $template Template file chosen for the request.
	 * @return string Unchanged template path.
	 */
	public function enqueue_interactivity_for_plugin_templates( string $template ): string {
		$plugins_dir = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) ) . 'clanbite';

		if ( str_starts_with( wp_normalize_path( $template ), $plugins_dir ) ) {
			add_action(
				'wp_enqueue_scripts',
				static function (): void {
					wp_enqueue_script_module( 'clanbite-interactivity-bootstrap' );
				},
				1
			);
		}

		$canvas = str_ends_with( wp_normalize_path( $template ), '/template-canvas.php' );

		/**
		 * Filters whether a Clanbite PHP page on a classic theme is kept to one `main` landmark.
		 *
		 * @since 1.13.0
		 *
		 * @param bool   $one      Default true.
		 * @param string $template Template file chosen for the request.
		 */
		if ( ! $canvas && ! wp_is_block_theme() && str_starts_with( wp_normalize_path( $template ), $plugins_dir ) && apply_filters( 'clanbite_single_main_landmark', true, $template ) ) {
			ob_start( 'clanbite_flatten_nested_main' );
		}
		if ( wp_is_block_theme() && ( $canvas || str_starts_with( wp_normalize_path( $template ), $plugins_dir ) ) ) {
			self::ensure_block_theme_head();
		}

		return $template;
	}

	/**
	 * Give a page the title and mobile viewport tags on block themes.
	 *
	 * WordPress adds them only when it finds a block template itself. A page served by a plugin's own template (or by the
	 * block canvas a plugin filled) gets neither, so it has no title and phones show it as a shrunken desktop page.
	 *
	 * @return void
	 */
	private static function ensure_block_theme_head(): void {
		if ( function_exists( '_block_template_viewport_meta_tag' ) && false === has_action( 'wp_head', '_block_template_viewport_meta_tag' ) ) {
			add_action( 'wp_head', '_block_template_viewport_meta_tag', 0 );
		}
		if ( function_exists( '_block_template_render_title_tag' ) && false === has_action( 'wp_head', '_block_template_render_title_tag' ) ) {
			remove_action( 'wp_head', '_wp_render_title_tag', 1 );
			add_action( 'wp_head', '_block_template_render_title_tag', 1 );
		}
	}

	/**
	 * Version the styles of every Clanbite block by its build time instead of the `version` in block.json.
	 *
	 * Every block.json says `1.0.0`, and WordPress prints that as the stylesheet's `ver=`. A browser or CDN that cached a block's CSS
	 * kept serving the old file after an update because the address never changed. The file's modification time changes with each
	 * build, so a new release always loads new CSS. Applies to blocks of this plugin and of every Clanbite add-on.
	 *
	 * @param array<string, mixed> $metadata Block metadata being registered.
	 * @return array<string, mixed>
	 */
	public function version_block_assets( $metadata ) {
		if ( ! is_array( $metadata ) || empty( $metadata['file'] ) || ! is_string( $metadata['file'] ) ) {
			return $metadata;
		}
		if ( false === strpos( wp_normalize_path( $metadata['file'] ), '/plugins/clanbite' ) ) {
			return $metadata;
		}
		$modified = @filemtime( $metadata['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing file just keeps the declared version.
		if ( $modified ) {
			$metadata['version'] = (string) $modified;
		}

		return $metadata;
	}

	/**
	 * Cache-busting version for a built file under `assets/dist/`.
	 *
	 * @param string $relative Path relative to the plugin root.
	 * @return string File modification time, or the plugin version when the file has not been built.
	 */
	private function asset_version( string $relative ): string {
		$mtime = is_readable( $this->path . $relative ) ? filemtime( $this->path . $relative ) : false;
		return false === $mtime ? self::VERSION : (string) $mtime;
	}


	/**
	 * Register stylesheets shared by Clanbite and its companion plugins.
	 *
	 * `clanbite-toasts` (style and script) is the shared popup system, see `inc/toasts.php`.
	 *
	 * `clanbite-tokens` holds the theme-adaptive colour tokens (surface, text, border, accent, danger). `clanbite-buttons`
	 * is the button contract (defaults, variants, states, focus ring on top of theme.json button styles) and depends on the
	 * tokens. List a handle in a block's `style` array in `block.json`, or call `wp_enqueue_style()` from template output.
	 *
	 * @return void
	 */
	public function register_shared_styles(): void {
		// Import-map anchor: WordPress only adds `@wordpress/interactivity` to the import map when an enqueued module declares it, so this
		// empty module (enqueued early on plugin PHP templates) lets blocks that enqueue their own view modules later resolve it.
		wp_register_script_module(
			'clanbite-interactivity-bootstrap',
			$this->url . 'assets/js/clanbite-interactivity-bootstrap.js',
			array( '@wordpress/interactivity' ),
			self::VERSION
		);

		wp_register_style(
			'clanbite-tokens',
			$this->url . 'assets/dist/css/clanbite-tokens.css',
			array(),
			self::VERSION
		);

		wp_register_style(
			'clanbite-buttons',
			$this->url . 'assets/dist/css/clanbite-buttons.css',
			array( 'clanbite-tokens' ),
			self::VERSION
		);

		wp_register_style(
			'clanbite-forms',
			$this->url . 'assets/dist/css/clanbite-forms.css',
			array( 'clanbite-tokens', 'clanbite-buttons' ),
			self::VERSION
		);

		wp_register_style(
			'clanbite-avatars',
			$this->url . 'assets/dist/css/clanbite-avatars.css',
			array( 'clanbite-tokens' ),
			self::VERSION
		);

		// Shared loading placeholders, see `inc/skeleton.php`. Depends on the avatar styles so a skeleton matches an avatar's size and shape.
		wp_register_style(
			'clanbite-skeleton',
			$this->url . 'assets/dist/css/clanbite-skeleton.css',
			array( 'clanbite-tokens', 'clanbite-avatars' ),
			self::VERSION
		);

		// Shared popups. Extensions enqueue these (or call clanbite_enqueue_toasts()), or list the handle as a dependency.
		wp_register_style(
			'clanbite-toasts',
			$this->url . 'assets/dist/css/clanbite-toasts.css',
			array( 'clanbite-tokens' ),
			self::VERSION
		);

		// The browser half of the components registry (window.clanbite.components); extension scripts list it as a dependency.
		wp_register_script(
			'clanbite-components',
			$this->url . 'assets/dist/js/clanbite-components.js',
			array( 'wp-hooks' ),
			$this->asset_version( 'assets/dist/js/clanbite-components.js' ),
			true
		);

		// Skeleton loaders (clanbite.skeletons.render), the browser twin of clanbite_render_skeleton().
		wp_register_script(
			'clanbite-skeleton',
			$this->url . 'assets/dist/js/clanbite-skeleton.js',
			array( 'wp-hooks', 'clanbite-components' ),
			$this->asset_version( 'assets/dist/js/clanbite-skeleton.js' ),
			true
		);
		// Popup lifecycle (clanbite.popup.toggled / clanbite.popup.shouldOpen) in one place; see clanbite_register_core_components().
		wp_register_script(
			'clanbite-popups',
			$this->url . 'assets/dist/js/clanbite-popups.js',
			array( 'wp-hooks', 'clanbite-components' ),
			$this->asset_version( 'assets/dist/js/clanbite-popups.js' ),
			true
		);

		// Copy-to-clipboard (clanbite.clipboard.copy) shared by every extension.
		wp_register_script(
			'clanbite-clipboard',
			$this->url . 'assets/dist/js/clanbite-copy-text.js',
			array( 'clanbite-components' ),
			$this->asset_version( 'assets/dist/js/clanbite-copy-text.js' ),
			true
		);

		// Realtime (clanbite.realtime.subscribe): the browser half of inc/realtime.php; a transport adapter supplies the connection.
		wp_register_script(
			'clanbite-realtime',
			$this->url . 'assets/dist/js/clanbite-realtime.js',
			array( 'wp-hooks' ),
			$this->asset_version( 'assets/dist/js/clanbite-realtime.js' ),
			true
		);

		// Live avatars and covers (inc/realtime-media.php): swaps a picture when its owner changes it.
		wp_register_script(
			'clanbite-live-media',
			$this->url . 'assets/dist/js/clanbite-live-media.js',
			array( 'wp-hooks', 'clanbite-realtime' ),
			$this->asset_version( 'assets/dist/js/clanbite-live-media.js' ),
			true
		);
		wp_add_inline_script( 'clanbite-live-media', 'window.clanbiteLiveMedia = ' . wp_json_encode( array( 'rest' => esc_url_raw( rest_url( 'clanbite/v1/' ) ) ) ) . ';', 'before' );

		// "Someone is typing…" for any text field (clanbite.typing.bind), through a server route so a name cannot be forged.
		wp_register_script(
			'clanbite-typing',
			$this->url . 'assets/dist/js/clanbite-typing.js',
			array( 'wp-hooks', 'wp-i18n', 'clanbite-realtime' ),
			$this->asset_version( 'assets/dist/js/clanbite-typing.js' ),
			true
		);
		wp_register_style( 'clanbite-typing', $this->url . 'assets/dist/css/clanbite-typing.css', array(), $this->asset_version( 'assets/dist/css/clanbite-typing.css' ) );
		wp_add_inline_script(
			'clanbite-typing',
			'window.clanbiteTyping = ' . wp_json_encode(
				array(
					'rest'  => esc_url_raw( rest_url( 'clanbite/v1/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				)
			) . ';',
			'before'
		);

		// The shared "nothing here yet" message (zero-specificity, so a block's own styling wins).
		wp_register_style( 'clanbite-empty', $this->url . 'assets/dist/css/clanbite-empty.css', array(), $this->asset_version( 'assets/dist/css/clanbite-empty.css' ) );

		// An apiFetch middleware, so one filter and two actions see every request the browser code makes.
		wp_register_script(
			'clanbite-api',
			$this->url . 'assets/dist/js/clanbite-api.js',
			array( 'wp-hooks', 'wp-api-fetch' ),
			$this->asset_version( 'assets/dist/js/clanbite-api.js' ),
			true
		);

		// The shared settings screen (clanbite_render_settings_screen()).
		wp_register_script(
			'clanbite-settings',
			$this->url . 'assets/dist/js/clanbite-settings.js',
			array( 'wp-hooks', 'wp-i18n', 'wp-api-fetch' ),
			$this->asset_version( 'assets/dist/js/clanbite-settings.js' ),
			true
		);
		wp_register_style( 'clanbite-settings', $this->url . 'assets/dist/css/clanbite-settings.css', array( 'clanbite-tokens' ), $this->asset_version( 'assets/dist/css/clanbite-settings.css' ) );

		// The shared "⋯" action menu (clanbite_render_action_menu(), clanbite.menus.render()).
		wp_register_script(
			'clanbite-menu',
			$this->url . 'assets/dist/js/clanbite-menu.js',
			array( 'wp-hooks', 'wp-i18n', 'clanbite-popups' ),
			$this->asset_version( 'assets/dist/js/clanbite-menu.js' ),
			true
		);
		wp_register_style( 'clanbite-menu', $this->url . 'assets/dist/css/clanbite-menu.css', array( 'clanbite-tokens' ), $this->asset_version( 'assets/dist/css/clanbite-menu.css' ) );

		// The Report button's form (clanbite_render_report_button()).
		wp_register_script(
			'clanbite-report',
			$this->url . 'assets/dist/js/clanbite-report.js',
			array( 'wp-hooks', 'wp-i18n', 'wp-api-fetch' ),
			$this->asset_version( 'assets/dist/js/clanbite-report.js' ),
			true
		);

		// The confirmation asked before something that cannot be undone (clanbite.confirm), instead of the browser's own box.
		wp_register_script(
			'clanbite-confirm',
			$this->url . 'assets/dist/js/clanbite-confirm.js',
			array( 'wp-hooks', 'wp-i18n' ),
			$this->asset_version( 'assets/dist/js/clanbite-confirm.js' ),
			true
		);
		wp_register_style( 'clanbite-confirm', $this->url . 'assets/dist/css/clanbite-confirm.css', array( 'clanbite-tokens', 'clanbite-buttons' ), $this->asset_version( 'assets/dist/css/clanbite-confirm.css' ) );

		// Dates and times drawn in the browser (clanbite.time.format), in the site's timezone like the server's.
		wp_register_script(
			'clanbite-time',
			$this->url . 'assets/dist/js/clanbite-time.js',
			array( 'wp-hooks' ),
			$this->asset_version( 'assets/dist/js/clanbite-time.js' ),
			true
		);
		wp_add_inline_script(
			'clanbite-time',
			'window.clanbiteTime = ' . wp_json_encode(
				array(
					'timezone' => wp_timezone_string(),
					'locale'   => str_replace( '_', '-', determine_locale() ),
				)
			) . ';',
			'before'
		);

		// Live counts in navigation (the team nav's Messages tab).
		wp_register_script(
			'clanbite-live-nav',
			$this->url . 'assets/dist/js/clanbite-live-nav.js',
			array( 'wp-hooks', 'clanbite-realtime' ),
			$this->asset_version( 'assets/dist/js/clanbite-live-nav.js' ),
			true
		);
		wp_add_inline_script(
			'clanbite-live-nav',
			'window.clanbiteLiveNav = ' . wp_json_encode(
				array(
					'rest'  => esc_url_raw( rest_url( 'clanbite/v1/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				)
			) . ';',
			'before'
		);

		// "Something new, refresh" prompts for feeds, topics and tickets (inc/realtime.php).
		wp_register_script(
			'clanbite-live-refresh',
			$this->url . 'assets/dist/js/clanbite-live-refresh.js',
			array( 'wp-hooks', 'wp-i18n', 'clanbite-realtime', 'clanbite-toasts' ),
			$this->asset_version( 'assets/dist/js/clanbite-live-refresh.js' ),
			true
		);

		wp_register_script(
			'clanbite-toasts',
			$this->url . 'assets/dist/js/clanbite-toasts.js',
			array( 'wp-hooks' ),
			self::VERSION,
			true
		);
		// The site's position and duration are attached just before the scripts print (see clanbite_attach_toast_config()).
	}

	/**
	 * Block inserter icon sharpening (see assets/dist/block-icons-editor.css).
	 *
	 * @return void
	 */
	public function enqueue_block_editor_icon_styles(): void {
		if ( ! $this->check_requirements() ) {
			return;
		}

		wp_enqueue_style(
			'clanbite-block-icons-editor',
			$this->url . 'assets/dist/block-icons-editor.css',
			array(),
			self::VERSION
		);
	}

	/**
	 * Enqueue admin CSS.
	 */
	public function enqueue_admin_styles(): void {
	}

	/**
	 * Check if any necessary maintenance tasks need to be run and execute them.
	 */
	public function maybe_run_maintenance(): void {
		$maintenance_version = (int) get_option(
			$this->_token . '_maint_version'
		);

		// Pre-1.0.0 installs used higher integers; normalize so the 1.0 maintenance step can run once.
		if ( $maintenance_version > self::MAINTENANCE_VERSION ) {
			$maintenance_version = 0;
		}

		if ( $maintenance_version < self::MAINTENANCE_VERSION ) {
			for (
				$version = $maintenance_version + 1;
				$version <= self::MAINTENANCE_VERSION;
				$version++
			) {
				Maintenance::run( $version );
			}

			update_option(
				$this->_token . '_maint_version',
				self::MAINTENANCE_VERSION
			);
		}
	}

	/**
	 * Returns the current version.
	 *
	 * @return string
	 */
	public function get_version(): string {
		return self::VERSION;
	}
}

// Kick it off.
add_action( 'plugins_loaded', array( clanbite(), 'early_hooks' ), 0 );
add_action( 'plugins_loaded', array( clanbite(), 'hooks' ) );

// Activation and deactivation.
register_activation_hook( __FILE__, array( clanbite(), '_activate' ) );
register_deactivation_hook( __FILE__, array( clanbite(), '_deactivate' ) );
