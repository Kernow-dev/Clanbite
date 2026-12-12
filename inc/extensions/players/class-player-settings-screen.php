<?php
/**
 * The player settings on Clanbite's shared settings screen.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Players;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Players;

/**
 * Registers the `player` screen and turns the existing player settings navigation into its sections, so everything an extension has
 * already added keeps working: `clanbite_players_settings_nav_items` (the groups), `clanbite_players_settings_nav_{group}_sub_items`
 * (the sections), `clanbite_player_settings_panel_{section}` (what is in each) and `clanbite_save_player_settings` (what saves). New
 * code can use `clanbite_register_settings_section( 'player', … )` instead.
 *
 * Each section saves on its own. The save handlers only touch the fields they find, so saving one section leaves the others as they were.
 *
 * @since 1.15.0
 */
final class Player_Settings_Screen {

	/**
	 * The Players extension.
	 *
	 * @var Players
	 */
	private static Players $players;

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @param Players $players The Players extension.
	 * @return void
	 */
	public static function register( Players $players ): void {
		self::$players = $players;
		add_action( 'clanbite_register_settings_screens', array( self::class, 'register_screen' ) );
		add_filter( 'clanbite_settings_sections_player', array( self::class, 'sections_from_navigation' ), 5, 4 );
	}

	/**
	 * Register the screen.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register_screen(): void {
		clanbite_register_settings_screen(
			'player',
			array(
				'label'           => __( 'Player settings', 'clanbite' ),
				'can_access'      => static fn( int $object_id, int $user_id ): bool => $user_id > 0 && $user_id === $object_id,
				'url'             => static fn(): string => trailingslashit( clanbite_players_url( 'settings' ) ),
				'title'           => static fn(): string => __( 'Player settings', 'clanbite' ),
				'groups'          => static function (): array {
					$groups = array();
					foreach ( self::navigation() as $slug => $item ) {
						$groups[ $slug ] = (string) ( $item['label'] ?? $slug );
					}

					return $groups;
				},
				// The addresses people already use: /players/settings/{group}/{section}/.
				'section_url'     => static function ( int $object_id, string $section, string $group ): string {
					$base = trailingslashit( clanbite_players_url( 'settings' ) );

					return '' !== $group ? $base . $group . '/' . $section . '/' : add_query_arg( 'section', $section, $base );
				},
				'current_section' => static fn(): string => (string) ( self::$players->get_resolved_player_settings_route()[1] ?? '' ),
			)
		);
	}

	/**
	 * The navigation groups (`clanbite_players_settings_nav_items`).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function navigation(): array {
		/** This filter is documented in inc/extensions/players/class-extension-players.php */
		return (array) apply_filters( 'clanbite_players_settings_nav_items', array() );
	}

	/**
	 * The sections the older navigation filters describe.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed  $sections  Sections registered with the settings component.
	 * @param string $screen    Screen ID.
	 * @param int    $object_id The player.
	 * @param int    $user_id   Person looking.
	 * @return array<string, array<string, mixed>>
	 */
	public static function sections_from_navigation( $sections, $screen = 'player', $object_id = 0, $user_id = 0 ): array {
		$sections = is_array( $sections ) ? $sections : array();
		$built    = array();
		$order    = 0;
		foreach ( array_keys( self::navigation() ) as $group ) {
			$group = sanitize_key( (string) $group );
			/** This filter is documented in src/blocks/players/player-settings/render.php */
			$items = (array) apply_filters( "clanbite_players_settings_nav_{$group}_sub_items", array() );
			foreach ( $items as $slug => $item ) {
				$id   = sanitize_key( (string) $slug );
				$item = is_array( $item ) ? $item : array();
				if ( '' === $id ) {
					continue;
				}
				$built[ $id ] = array(
					'title'         => (string) ( $item['label'] ?? $id ),
					'description'   => (string) ( $item['description'] ?? '' ),
					'group'         => $group,
					'priority'      => ( ++$order ) * 10,
					'class'         => 'settings-panel ' . $id . '-panel',
					'uploads'       => true,
					'checkbox_zero' => true,
					'can'           => null,
					'save'          => ! empty( $item['self_saving'] ) ? null : static fn( int $user, array $data, array $files ) => self::save_section( $user, $data ),
					'render'        => static function () use ( $id ): void {
						// The upload helpers check this nonce: the same one the page's old single Save button carried.
						echo '<input type="hidden" name="nonce" value="' . esc_attr( wp_create_nonce( 'clanbite_profile_settings_save_action' ) ) . '" />';
						echo '<div class="panel-content">';
						/**
						 * Renders the content of one player settings sub-panel.
						 *
						 * The dynamic portion is the sub-navigation slug (for example `profile-info`, `account-info`).
						 *
						 * @since 1.15.0
						 */
						do_action( "clanbite_player_settings_panel_{$id}" );
						echo '</div>';
					},
				);
			}
		}

		return array_merge( $built, $sections );
	}

	/**
	 * Save one section.
	 *
	 * @param int                  $user_id The player.
	 * @param array<string, mixed> $data    The submitted fields (unslashed).
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function save_section( int $user_id, array $data ) {
		$result = self::$players->run_settings_save( $user_id, $data );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// What the header shows (name, tagline, pictures…) changed: load the page again so it is current.
		$reload = ! empty( $_FILES['profile_avatar']['name'] ) || ! empty( $_FILES['profile_cover']['name'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The settings component verified the request.
		foreach ( array_keys( $data ) as $key ) {
			if ( 0 === strpos( (string) $key, 'profile_' ) || 'display_name' === $key ) {
				$reload = true;
				break;
			}
		}

		return array(
			'message' => clanbite_get_message( 'player_settings.saved' ),
			'reload'  => $reload,
			'data'    => $result,
		);
	}
}
