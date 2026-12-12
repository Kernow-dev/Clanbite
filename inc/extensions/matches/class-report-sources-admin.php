<?php
/**
 * The Reporting servers view under Clanbite → Settings → Matches.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the sub-tab and loads its script. The screen talks to `clanbite/v1/admin/match-sources`.
 *
 * @since 1.13.0
 */
final class Report_Sources_Admin {

	private const SLOT = 'clanbite-match-sources';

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
	 * Add the sub-tab to the Matches tab.
	 *
	 * @param mixed  $sub_tabs Sub-tabs.
	 * @param string $tab_id   Tab.
	 * @return mixed
	 */
	public function sub_tab( $sub_tabs, $tab_id ) {
		if ( 'ext-clanbite_matches' === $tab_id ) {
			$sub_tabs   = is_array( $sub_tabs ) ? $sub_tabs : array();
			$sub_tabs[] = array(
				'id'     => 'reporting',
				'label'  => __( 'Reporting servers', 'clanbite' ),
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
		$path  = clanbite()->path . 'assets/dist/js/admin/match-sources';
		$asset = is_readable( $path . '.asset.php' ) ? include $path . '.asset.php' : array();
		wp_enqueue_script(
			'clanbite-match-sources',
			clanbite()->url . 'assets/dist/js/admin/match-sources.js',
			array_values( array_unique( array_merge( (array) ( $asset['dependencies'] ?? array() ), array( 'wp-api-fetch', 'wp-element', 'wp-components', 'wp-i18n', 'wp-hooks', 'clanbite-time' ) ) ) ),
			(string) ( $asset['version'] ?? '1.13.0' ),
			true
		);
		wp_set_script_translations( 'clanbite-match-sources', 'clanbite', clanbite()->path . 'languages' );
	}
}
