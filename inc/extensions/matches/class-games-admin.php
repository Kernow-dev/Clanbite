<?php
/**
 * The Games screen under Clanbite → Settings → Matches.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a **Games** sub-tab to the Matches tab: the site owner's list of games, game modes and maps, and the requests captains have made.
 *
 * @since 1.14.0
 */
final class Games_Admin {

	private const SLOT = 'clanbite-games';

	/**
	 * Hook the screen up.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'clanbite_admin_rest_sub_tabs', array( $this, 'sub_tab' ), 10, 2 );
	}

	/**
	 * Add the sub-tab.
	 *
	 * @param mixed  $sub_tabs Sub-tabs.
	 * @param string $tab_id   Tab.
	 * @return mixed
	 */
	public function sub_tab( $sub_tabs, $tab_id ) {
		if ( 'ext-clanbite_matches' === $tab_id ) {
			$sub_tabs   = is_array( $sub_tabs ) ? $sub_tabs : array();
			$sub_tabs[] = array(
				'id'     => 'games',
				'label'  => __( 'Games', 'clanbite' ),
				'slotId' => self::SLOT,
			);
		}

		return $sub_tabs;
	}

	/**
	 * Load the script on the Clanbite screen.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public function enqueue( $hook ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides which script to load.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'clanbite' !== $page || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$path  = clanbite()->path . 'assets/dist/js/admin/games';
		$asset = is_readable( $path . '.asset.php' ) ? include $path . '.asset.php' : array();
		wp_enqueue_script(
			'clanbite-games-admin',
			clanbite()->url . 'assets/dist/js/admin/games.js',
			array_values( array_unique( array_merge( (array) ( $asset['dependencies'] ?? array() ), array( 'wp-api-fetch', 'wp-element', 'wp-components', 'wp-i18n', 'wp-hooks' ) ) ) ),
			(string) ( $asset['version'] ?? '1.13.1' ),
			true
		);
		wp_set_script_translations( 'clanbite-games-admin', 'clanbite', clanbite()->path . 'languages' );
	}
}
