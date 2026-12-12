<?php
/**
 * Steam extension: sign in and register with Steam, linked accounts, and (in later releases of this extension) the games a member plays.
 *
 * Declares **requires** `clanbite_players`. Top-level extension (`parent_slug` empty). Optional: it is not installed by default, and
 * even when installed nothing contacts Steam until the site owner ticks "Allow this site to contact Steam" in its settings.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Steam\Accounts;
use Kernowdev\Clanbite\Steam\Admin_Screen;
use Kernowdev\Clanbite\Steam\Connected_Panel;
use Kernowdev\Clanbite\Steam\Flow;
use Kernowdev\Clanbite\Steam\Integrations;
use Kernowdev\Clanbite\Steam\Library;
use Kernowdev\Clanbite\Steam\Messages;
use Kernowdev\Clanbite\Steam\Privacy;
use Kernowdev\Clanbite\Steam\Schema;
use Kernowdev\Clanbite\Steam\Sync;
use Kernowdev\Clanbite\Steam\Visibility;

/**
 * Official extension that boots the Steam subsystem when installed.
 *
 * @since 1.15.0
 */
class Steam extends Skeleton {

	/**
	 * Settings handler (Clanbite → Steam).
	 *
	 * @var Steam_Admin
	 */
	protected Steam_Admin $admin;

	/**
	 * Registers extension metadata.
	 *
	 * @since 1.15.0
	 */
	public function __construct() {
		parent::__construct(
			__( 'Steam', 'clanbite' ),
			'clanbite_steam',
			__( 'Sign in and register with Steam, and link Steam accounts. Off until you agree to contact Steam.', 'clanbite' ),
			'',
			'1.0.0',
			array( 'clanbite_players' ),
			'1.15.0'
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name              Human-readable name.
	 * @param string $slug              Unique slug.
	 * @param string $description       Short description.
	 * @param string $parent_slug       Parent extension slug, or empty.
	 * @param string $version           Semantic version.
	 * @param array  $requires          Required extension slugs.
	 * @param string $requires_clanbite Minimum Clanbite core version (`x.y.z`).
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
		parent::setup_extension( $name, $slug, $description, $parent_slug, $version, $requires, $requires_clanbite );

		remove_filter( 'clanbite_registered_extensions', array( $this, 'register_extension' ) );
		add_filter( 'clanbite_official_registered_extensions', array( $this, 'register_extension' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run_installer(): void {
		Schema::create_tables();
	}

	/**
	 * Uninstalling the extension removes what it stored: every link, game and achievement.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function run_uninstaller(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing our own user meta in one statement.
		$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('clanbite_steam_id','clanbite_steam_profile','clanbite_steam_needs_email','clanbite_steam_synced_at','clanbite_steam_privacy','clanbite_steam_avatar_imported','clanbite_steam_presence_at','clanbite_steam_failures','clanbite_steam_next_try','clanbite_steam_ban_seen','clanbite_steam_hours_milestone','clanbite_steam_sync_asked_at','clanbite_steam_friend_users','clanbite_steam_points_refs')" );
		// phpcs:enable
		Schema::drop_tables();
		delete_option( 'clanbite_steam_calls' );

		parent::run_uninstaller();
	}

	/**
	 * {@inheritDoc}
	 */
	public function run_updater(): void {
		Schema::maybe_upgrade();
	}

	/**
	 * Boot the Steam subsystem.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function run(): void {
		parent::run();
		$this->admin = new Steam_Admin();
		Schema::maybe_upgrade();
		Messages::register();
		Accounts::register();
		Privacy::register();
		Connected_Panel::register();
		Flow::register();
		Sync::register();
		Visibility::register();
		Library::register();
		Integrations::register();
		Admin_Screen::register();
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Register the Steam blocks.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		$this->register_extension_block_types_from_metadata_collection( 'build/steam' );
	}

	/**
	 * Settings handler for the unified React admin (own tab: root extension).
	 *
	 * @since 1.15.0
	 *
	 * @return Abstract_Settings|null
	 */
	public function get_settings_admin(): ?Abstract_Settings {
		return isset( $this->admin ) ? $this->admin : null;
	}
}
