<?php
/**
 * Players extension admin settings tab.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Players;
defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Abstract_Settings;

/**
 * Players admin settings and functionality.
 */
class Admin extends Abstract_Settings {
	/**
	 * Option name storing this settings bucket.
	 *
	 * @var string
	 */
	protected string $option_key = 'clanbite_players_settings';

	/**
	 * Settings API group for `register_setting()`.
	 *
	 * @var string
	 */
	protected string $settings_group = 'clanbite_players';

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	protected string $page_slug = 'clanbite-players';

	/**
	 * Clean the player address slug. A slug that cannot be used leaves the saved one in place and says why.
	 *
	 * @since 1.9.0
	 *
	 * @param mixed $value Submitted slug; null when the request did not include the field.
	 * @return string The slug to store (empty for the default).
	 */
	public function sanitize_player_url_slug( $value ): string {
		$saved  = get_option( $this->option_key, array() );
		$result = \clanbite_url_slug_submitted( $value, is_array( $saved ) ? (string) ( $saved['player_url_slug'] ?? '' ) : '', 'players' );
		if ( '' !== $result['problem'] ) {
			$this->add_save_warning( $result['problem'] );
		}

		return $result['value'];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_page_title(): string {
		return __( 'Players', 'clanbite' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_menu_title(): string {
		return __( 'Players', 'clanbite' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_defaults(): array {
		/**
		 * Filters the default Players settings.
		 *
		 * @param array<string, mixed> $defaults Defaults keyed by setting.
		 */
		return apply_filters(
			'clanbite_players_defaults',
			array(
				'enable_profiles'                 => true,
				'player_url_slug'                 => '',
				'player_name_singular'            => '',
				'player_name_plural'              => '',
				'enable_avatars'                  => true,
				'enable_covers'                   => true,
				'default_avatar'                  => '',
				'default_cover'                   => '',
				'player_avatar_image_size_large'  => 'clanbite-avatar-large',
				'player_avatar_image_size_medium' => 'clanbite-avatar-medium',
				'player_avatar_image_size_small'  => 'clanbite-avatar-small',
				'player_avatar_shape'             => 'circle',
				'player_online_indicator'         => 'dot',
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_sections(): array {
		$sections = array(
			'general'           => array(
				'title'  => __( 'General', 'clanbite' ),
				'fields' => array(
					'enable_profiles'      => array(
						'label'       => __( 'Enable profiles', 'clanbite' ),
						'type'        => 'checkbox',
						'description' => __( 'Gives every player a public profile and shows the player directory. When off, those pages are removed and names and avatars don’t link anywhere. Account settings, avatars and player blocks still work, and signed-in players can still see their notifications and events.', 'clanbite' ),
						'default'     => true,
						'sanitize'    => 'rest_sanitize_boolean',
					),
					'player_name_singular' => array(
						'label'       => __( 'Name for one player', 'clanbite' ),
						'type'        => 'text',
						'placeholder' => 'Player',
						'description' => __( 'What your community calls a player, such as “Warrior”. Your word replaces “Player” in what members see in all Clanbite plugins. The admin area still says “Player”. Leave empty to keep it. This doesn’t change web addresses.', 'clanbite' ),
						'default'     => '',
						'sanitize'    => 'clanbite_sanitize_custom_name',
					),
					'player_name_plural'   => array(
						'label'       => __( 'Name for several players', 'clanbite' ),
						'type'        => 'text',
						'placeholder' => 'Players',
						'description' => __( 'Leave empty to add an “s” to the name above.', 'clanbite' ),
						'default'     => '',
						'sanitize'    => 'clanbite_sanitize_custom_name',
					),
					'player_url_slug'      => array(
						'label'       => __( 'Word in player web addresses', 'clanbite' ),
						'type'        => 'text',
						'description' => sprintf(
							/* translators: %s: example address. */
							__( 'The word used in player web addresses, such as “members”. Your player directory is currently at %s. Leave empty to use “players”. Old links still work.', 'clanbite' ),
							\clanbite_players_url()
						),
						'placeholder' => 'players',
						'default'     => '',
						'sanitize'    => array( $this, 'sanitize_player_url_slug' ),
					),
					'enable_avatars'       => array(
						'label'       => __( 'Enable avatars', 'clanbite' ),
						'type'        => 'checkbox',
						'description' => __( 'Enable player custom avatars.', 'clanbite' ),
						'default'     => true,
						'sanitize'    => 'rest_sanitize_boolean',
					),
					'enable_covers'        => array(
						'label'       => __( 'Enable cover images', 'clanbite' ),
						'type'        => 'checkbox',
						'description' => __( 'Enable player custom cover images.', 'clanbite' ),
						'default'     => true,
						'sanitize'    => 'rest_sanitize_boolean',
					),
				),
			),
			'avatar_appearance' => array(
				'title'  => __( 'Player avatar appearance', 'clanbite' ),
				'fields' => array(
					'player_avatar_shape'     => array(
						'label'       => __( 'Avatar shape', 'clanbite' ),
						'type'        => 'avatar_shape_radio',
						'description' => __( 'The shape of all player avatars. Progress rings and rank icons change to match.', 'clanbite' ),
						'default'     => 'circle',
						'options'     => array(
							array(
								'label' => __( 'Circle', 'clanbite' ),
								'value' => 'circle',
							),
							array(
								'label' => __( 'Square', 'clanbite' ),
								'value' => 'square',
							),
							array(
								'label' => __( 'Hexagon', 'clanbite' ),
								'value' => 'hexagon',
							),
						),
						'sanitize'    => array( $this, 'sanitize_player_avatar_shape' ),
					),
					'player_online_indicator' => array(
						'label'       => __( 'Show who’s online', 'clanbite' ),
						'type'        => 'select',
						'description' => __( 'Marks the avatars of players seen in the last 15 minutes. Each player chooses who can see this under Privacy in their settings, or chooses “Only me” to hide it.', 'clanbite' ),
						'default'     => 'dot',
						'options'     => array(
							'dot'   => __( 'Green dot, top right', 'clanbite' ),
							'ring'  => __( 'Green ring inside the avatar', 'clanbite' ),
							'outer' => __( 'Green ring around the outside of the avatar', 'clanbite' ),
							'off'   => __( 'Don’t show it on avatars', 'clanbite' ),
						),
						'sanitize'    => array( $this, 'sanitize_player_online_indicator' ),
					),
				),
			),
			'avatar_sizes'      => array(
				'title'  => __( 'Player avatar image sizes', 'clanbite' ),
				'fields' => array(
					'player_avatar_image_size_large'  => array(
						'label'       => __( 'Large: player profiles', 'clanbite' ),
						'type'        => 'select',
						'description' => __( 'For profile pages, the Player avatar block and other large avatars.', 'clanbite' ),
						'default'     => 'clanbite-avatar-large',
						'options'     => $this->get_avatar_image_size_options(),
						'sanitize'    => array( $this, 'sanitize_player_avatar_size_large' ),
					),
					'player_avatar_image_size_medium' => array(
						'label'       => __( 'Medium: forums and activity feeds', 'clanbite' ),
						'type'        => 'select',
						'description' => __( 'For post authors in forums, the activity feed and similar places.', 'clanbite' ),
						'default'     => 'clanbite-avatar-medium',
						'options'     => $this->get_avatar_image_size_options(),
						'sanitize'    => array( $this, 'sanitize_player_avatar_size_medium' ),
					),
					'player_avatar_image_size_small'  => array(
						'label'       => __( 'Small: comments and replies', 'clanbite' ),
						'type'        => 'select',
						'description' => __( 'For small spaces, such as comments, notifications and menus.', 'clanbite' ),
						'default'     => 'clanbite-avatar-small',
						'options'     => $this->get_avatar_image_size_options(),
						'sanitize'    => array( $this, 'sanitize_player_avatar_size_small' ),
					),
				),
			),
			'branding'          => array(
				'title'  => __( 'Branding defaults', 'clanbite' ),
				'fields' => array(
					'default_avatar' => array(
						'label'        => __( 'Default player avatar image', 'clanbite' ),
						'type'         => 'image',
						'description'  => __( 'Used when a player has no avatar. Leave empty to use the standard one.', 'clanbite' ),
						'default'      => '',
						'fallback_url' => \clanbite_players_get_bundled_default_avatar_url(),
						'sanitize'     => 'esc_url_raw',
					),
					'default_cover'  => array(
						'label'        => __( 'Default player cover image', 'clanbite' ),
						'type'         => 'image',
						'description'  => __( 'Used when a player has no cover image. Leave empty to use the standard one.', 'clanbite' ),
						'default'      => '',
						'fallback_url' => \clanbite_players_get_bundled_default_cover_url(),
						'sanitize'     => 'esc_url_raw',
					),
				),
			),
		);

		/**
		 * Filters the Players settings sections and fields shown in the admin.
		 *
		 * @param array<string, array<string, mixed>> $sections Sections keyed by id.
		 */
		return apply_filters( 'clanbite_players_sections', $sections );
	}

	/**
	 * Whether the Ranks extension is currently installed in Clanbite.
	 *
	 * @return bool
	 */
	protected function is_ranks_extension_available(): bool {
		if ( ! class_exists( \Kernowdev\Clanbite\Extensions\Loader::class ) ) {
			return false;
		}

		$installed = \Kernowdev\Clanbite\Extensions\Loader::instance()->get_installed_extensions();

		return is_array( $installed ) && array_key_exists( 'clanbite_ranks', $installed );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_page(): void {
		$this->render_settings_page( __( 'Players', 'clanbite' ) );
	}

	/**
	 * Options for avatar image size dropdowns (registered sizes + full).
	 *
	 * @return array<string, string>
	 */
	protected function get_avatar_image_size_options(): array {
		return function_exists( 'clanbite_players_get_image_size_choices_for_settings' )
			? clanbite_players_get_image_size_choices_for_settings()
			: array(
				'thumbnail' => __( 'Thumbnail', 'clanbite' ),
				'medium'    => __( 'Medium', 'clanbite' ),
				'large'     => __( 'Large', 'clanbite' ),
				'full'      => __( 'Full size', 'clanbite' ),
			);
	}

	/**
	 * Sanitize player avatar size large.
	 *
	 * @param mixed $value Raw setting.
	 * @return string
	 */
	public function sanitize_player_avatar_size_large( $value ): string {
		return function_exists( 'clanbite_players_sanitize_image_size_setting_value' )
			? clanbite_players_sanitize_image_size_setting_value( (string) $value, 'clanbite-avatar-large' )
			: 'clanbite-avatar-large';
	}

	/**
	 * Sanitize player avatar size medium.
	 *
	 * @param mixed $value Raw setting.
	 * @return string
	 */
	public function sanitize_player_avatar_size_medium( $value ): string {
		return function_exists( 'clanbite_players_sanitize_image_size_setting_value' )
			? clanbite_players_sanitize_image_size_setting_value( (string) $value, 'clanbite-avatar-medium' )
			: 'clanbite-avatar-medium';
	}

	/**
	 * Sanitize player avatar size small.
	 *
	 * @param mixed $value Raw setting.
	 * @return string
	 */
	public function sanitize_player_avatar_size_small( $value ): string {
		return function_exists( 'clanbite_players_sanitize_image_size_setting_value' )
			? clanbite_players_sanitize_image_size_setting_value( (string) $value, 'clanbite-avatar-small' )
			: 'clanbite-avatar-small';
	}

	/**
	 * Sanitize player avatar shape setting.
	 *
	 * @param mixed $value Raw setting value.
	 * @return string
	 */
	public function sanitize_player_avatar_shape( $value ): string {
		$value = sanitize_key( (string) $value );
		if ( ! in_array( $value, array( 'circle', 'square', 'hexagon' ), true ) ) {
			return 'circle';
		}
		return $value;
	}

	/**
	 * Sanitise the online indicator choice.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $value User input.
	 * @return string `dot`, `ring`, `outer` or `off`.
	 */
	public function sanitize_player_online_indicator( $value ): string {
		$value = sanitize_key( (string) $value );

		return in_array( $value, array( 'dot', 'ring', 'outer', 'off' ), true ) ? $value : 'dot';
	}

	/**
	 * If player profiles setting is on, enable them.
	 *
	 * @return void
	 */
	public function maybe_enable_profiles(): void {
		if ( ! $this->get( 'enable_profiles' ) ) {
			return;
		}

		// Filter author links.
		add_filter(
			'author_link',
			function ( $link, $author_id, $author_nicename ) {
				return \clanbite_players_url( $author_nicename );
			},
			10,
			3
		);

		// Add rewrite rules.
		add_action(
			'init',
			function () {
				// Author pagination.
				add_rewrite_rule(
					'^players/([^/]+)/page/([0-9]+)/?$',
					'index.php?author_name=$matches[1]&paged=$matches[2]',
					'top'
				);

				// Author first page.
				add_rewrite_rule(
					'^players/([^/]+)/?$',
					'index.php?author_name=$matches[1]',
					'top'
				);

				// All players listing.
				add_rewrite_rule(
					'^players/?$',
					'index.php?post_type=player_list',
					// dummy query var we'll handle.
						'top'
				);
			}
		);

		// Handle /players to show all users.
		add_action(
			'pre_get_posts',
			function ( $query ) {
				if ( ! is_admin() && $query->is_main_query()
					&& get_query_var( 'post_type' ) === 'player_list'
				) {
					// Modify main query to return all users.
					$query->set( 'author', '' ); // all authors.
					$query->set(
						'post_type',
						'post'
					); // or a custom post type if you want.
					$query->set( 'orderby', 'display_name' );
					$query->set( 'order', 'ASC' );
					$query->set( 'posts_per_page', 20 ); // pagination.
				}
			}
		);

		// Register custom query var for /players.
		add_filter(
			'query_vars',
			function ( $vars ) {
				$vars[] = 'post_type'; // required for dummy var.

				return $vars;
			}
		);
	}
}
