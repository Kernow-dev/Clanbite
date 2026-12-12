<?php
/**
 * Privacy policy text, personal data export and erasure for Steam data.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Plugs the Steam link into WordPress's privacy tools.
 *
 * @since 1.15.0
 */
final class Privacy {

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'policy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'eraser' ) );
	}

	/**
	 * Suggested wording for the site's privacy policy.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! \clanbite_steam_connected() ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Clanbite: Steam', 'clanbite' ),
			wp_kses_post(
				'<p class="privacy-policy-tutorial">' . __( 'Clanbite can let members sign in with Steam and show their games. Only a member who links Steam is affected.', 'clanbite' ) . '</p>'
				. '<h2>' . __( 'Steam', 'clanbite' ) . '</h2>'
				. '<p>' . __( 'When you sign in or link with Steam you are sent to Steam (Valve Corporation), which tells us your public Steam ID. We store that ID and, if you choose to show them, your public Steam profile name, games, playtime and achievements, received from Steam. We keep them on this site until you unlink Steam, which deletes them. Steam’s own privacy policy applies to what Steam holds.', 'clanbite' ) . '</p>'
			)
		);
	}

	/**
	 * Register the exporter.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $exporters Registered exporters.
	 * @return array<string, mixed>
	 */
	public static function exporter( $exporters ): array {
		$exporters                   = is_array( $exporters ) ? $exporters : array();
		$exporters['clanbite-steam'] = array(
			'exporter_friendly_name' => __( 'Steam link', 'clanbite' ),
			'callback'               => array( self::class, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Export what is stored for the person with this email.
	 *
	 * @since 1.15.0
	 *
	 * @param string $email Email address.
	 * @return array<string, mixed>
	 */
	public static function export( $email ): array {
		$user = get_user_by( 'email', (string) $email );
		$data = array();
		if ( $user && '' !== \clanbite_steam_get_steam_id( $user->ID ) ) {
			global $wpdb;
			$games  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . esc_sql( Schema::games_table() ) . ' WHERE user_id = %d', $user->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Our own table.
			$data[] = array(
				'group_id'    => 'clanbite-steam',
				'group_label' => __( 'Steam', 'clanbite' ),
				'item_id'     => 'clanbite-steam-' . $user->ID,
				'data'        => array(
					array(
						'name'  => __( 'Steam ID', 'clanbite' ),
						'value' => \clanbite_steam_get_steam_id( $user->ID ),
					),
					array(
						'name'  => __( 'Games stored', 'clanbite' ),
						'value' => (string) $games,
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Register the eraser.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $erasers Registered erasers.
	 * @return array<string, mixed>
	 */
	public static function eraser( $erasers ): array {
		$erasers                   = is_array( $erasers ) ? $erasers : array();
		$erasers['clanbite-steam'] = array(
			'eraser_friendly_name' => __( 'Steam link', 'clanbite' ),
			'callback'             => array( self::class, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Delete what is stored for the person with this email.
	 *
	 * @since 1.15.0
	 *
	 * @param string $email Email address.
	 * @return array<string, mixed>
	 */
	public static function erase( $email ): array {
		$user    = get_user_by( 'email', (string) $email );
		$removed = false;
		if ( $user && '' !== \clanbite_steam_get_steam_id( $user->ID ) ) {
			Accounts::unlink( $user->ID );
			$removed = true;
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
