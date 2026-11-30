<?php
/**
 * Teams extension admin settings tab.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Teams;

defined( 'ABSPATH' ) || exit;


use Kernowdev\Clanbite\Extensions\Abstract_Settings;

/**
 * Teams admin settings and functionality.
 */
class Admin extends Abstract_Settings {
	/**
	 * Option name storing this settings bucket.
	 *
	 * @var string
	 */
	protected string $option_key = 'clanbite_teams_settings';

	/**
	 * Settings API group for `register_setting()`.
	 *
	 * @var string
	 */
	protected string $settings_group = 'clanbite_teams';

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	protected string $page_slug = 'clanbite-teams';

	/**
	 * {@inheritDoc}
	 */
	protected function get_page_title(): string {
		return __( 'Teams', 'clanbite' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_menu_title(): string {
		return __( 'Teams', 'clanbite' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_defaults(): array {
		/**
		 * Filters the default Teams settings.
		 *
		 * @param array<string, mixed> $defaults Defaults keyed by setting.
		 */
		return apply_filters(
			'clanbite_teams_defaults',
			array(
				'team_mode'                     => 'single_team',
				'team_url_slug'                 => '',
				'team_name_singular'            => '',
				'team_name_plural'              => '',
				'player_team_membership'        => 'multiple',
				'default_team_avatar'           => '',
				'default_team_cover'            => '',
				'team_name_wordban_custom_list' => '',
				'global_auto_join_team_ids'     => \clanbite_teams_global_auto_join_team_ids(),
				'allow_self_join'               => false,
				'team_avatar_image_size_large'  => 'clanbite-team-avatar-large',
				'team_avatar_image_size_medium' => 'clanbite-team-avatar-medium',
				'team_avatar_image_size_small'  => 'clanbite-team-avatar-small',
				'team_avatar_shape'             => 'circle',
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_sections(): array {
		/**
		 * Filters the Teams settings sections and fields shown in the admin.
		 *
		 * @param array<string, array<string, mixed>> $sections Sections keyed by id.
		 */
		return apply_filters(
			'clanbite_teams_sections',
			array(
				'general'                => array(
					'title'  => __( 'General', 'clanbite' ),
					'fields' => array(
						'team_mode'                     => array(
							'label'       => __( 'Team mode', 'clanbite' ),
							'type'        => 'select',
							'description' => __( 'Choose how teams should behave for your community.', 'clanbite' ),
							'default'     => 'single_team',
							'options'     => $this->get_team_mode_options(),
							'sanitize'    => array( $this, 'sanitize_team_mode' ),
						),
						'team_name_singular'            => array(
							'label'       => __( 'Name for one team', 'clanbite' ),
							'type'        => 'text',
							'placeholder' => 'Team',
							'description' => __( 'What your community calls a team, for example “Clan”. Replaces the word in everything members see, across all Clanbite plugins; the admin keeps the standard word. Leave empty for “Team”. Addresses are set separately below.', 'clanbite' ),
							'default'     => '',
							'sanitize'    => 'clanbite_sanitize_custom_name',
						),
						'team_name_plural'              => array(
							'label'       => __( 'Name for several teams', 'clanbite' ),
							'type'        => 'text',
							'placeholder' => 'Teams',
							'description' => __( 'Leave empty to add an “s” to the name above.', 'clanbite' ),
							'default'     => '',
							'sanitize'    => 'clanbite_sanitize_custom_name',
						),
						'team_url_slug'                 => array(
							'label'       => __( 'Team address slug', 'clanbite' ),
							'type'        => 'text',
							'placeholder' => \CLANBITE_TEAMS_DEFAULT_SLUG,
							'description' => __( 'The word in team addresses, for example “clans” for /clans/alpha/. Leave empty for “teams”. Old addresses are sent to the new ones. This changes addresses only; the names above change the wording.', 'clanbite' ),
							'default'     => '',
							'sanitize'    => array( $this, 'sanitize_team_url_slug' ),
						),
						'player_team_membership'        => array(
							'label'       => __( 'Player team membership', 'clanbite' ),
							'type'        => 'select',
							'description' => __( 'Single: a player may only belong to one team (invite search hides anyone who already leads a team). Multiple: no limit from this setting.', 'clanbite' ),
							'default'     => 'multiple',
							'options'     => $this->get_player_team_membership_options(),
							'sanitize'    => array( $this, 'sanitize_player_team_membership' ),
						),
						'allow_self_join'               => array(
							'label'       => __( 'Let players join open teams', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'Adds a “Join team” button for teams that have saved “Open join” as their join mode. Teams that never chose a join mode stay closed. Off by default.', 'clanbite' ),
							'default'     => false,
							'sanitize'    => 'rest_sanitize_boolean',
						),
						'global_auto_join_team_ids'     => array(
							'label'            => __( 'Default team joins', 'clanbite' ),
							'type'             => 'post_id_list',
							'post_search_path' => 'wp/v2/clanbite_team',
							'description'      => __( 'Every player is added to these team rosters as a member when they register or log in.', 'clanbite' ),
							'default'          => array(),
							'sanitize'         => static function ( $value ): array {
								if ( ! is_array( $value ) ) {
									return array();
								}
								return array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
							},
						),
						'team_name_wordban_custom_list' => array(
							'label'       => __( 'Additional banned words for team names', 'clanbite' ),
							'type'        => 'textarea',
							'description' => __( 'Comma- or line-separated. These are enforced only for team names. When the global word filter is enabled, this list is added on top of it; when global is off, this list still applies to team names.', 'clanbite' ),
							'default'     => '',
							'sanitize'    => 'sanitize_textarea_field',
						),
					),
				),
				'team_avatar_appearance' => array(
					'title'  => __( 'Team avatar appearance', 'clanbite' ),
					'fields' => array(
						'team_avatar_shape' => array(
							'label'       => __( 'Avatar shape', 'clanbite' ),
							'type'        => 'avatar_shape_radio',
							'description' => __( 'Controls the shape of team avatars site-wide. The progress bar and rank icon will adapt to the selected shape.', 'clanbite' ),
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
							'sanitize'    => array( $this, 'sanitize_team_avatar_shape' ),
						),
					),
				),
				'team_avatar_sizes'      => array(
					'title'  => __( 'Team avatar image sizes', 'clanbite' ),
					'fields' => array(
						'team_avatar_image_size_large'  => array(
							'label'       => __( 'Large — team profiles', 'clanbite' ),
							'type'        => 'select',
							'description' => __( 'Team profile pages and the team avatar block. Preset “large” in code.', 'clanbite' ),
							'default'     => 'clanbite-team-avatar-large',
							'options'     => $this->get_team_avatar_image_size_options(),
							'sanitize'    => array( $this, 'sanitize_team_avatar_size_large' ),
						),
						'team_avatar_image_size_medium' => array(
							'label'       => __( 'Medium — forums and social-style feeds', 'clanbite' ),
							'type'        => 'select',
							'description' => __( 'Lists, cards, and feed-style team logos. Preset “medium”.', 'clanbite' ),
							'default'     => 'clanbite-team-avatar-medium',
							'options'     => $this->get_team_avatar_image_size_options(),
							'sanitize'    => array( $this, 'sanitize_team_avatar_size_medium' ),
						),
						'team_avatar_image_size_small'  => array(
							'label'       => __( 'Small — compact UI', 'clanbite' ),
							'type'        => 'select',
							'description' => __( 'Small team marks in tight layouts. Preset “small”.', 'clanbite' ),
							'default'     => 'clanbite-team-avatar-small',
							'options'     => $this->get_team_avatar_image_size_options(),
							'sanitize'    => array( $this, 'sanitize_team_avatar_size_small' ),
						),
					),
				),
				'branding'               => array(
					'title'  => __( 'Branding defaults', 'clanbite' ),
					'fields' => array(
						'default_team_avatar' => array(
							'label'        => __( 'Default team avatar image', 'clanbite' ),
							'type'         => 'image',
							'description'  => __( 'Shown when a team has no avatar set. Leave empty to use the plugin bundled image.', 'clanbite' ),
							'default'      => '',
							'fallback_url' => \clanbite_teams_get_default_avatar_url( 0 ),
							'sanitize'     => 'esc_url_raw',
						),
						'default_team_cover'  => array(
							'label'        => __( 'Default team cover image', 'clanbite' ),
							'type'         => 'image',
							'description'  => __( 'Shown when a team has no cover image set. Leave empty to use the plugin bundled image.', 'clanbite' ),
							'default'      => '',
							'fallback_url' => \clanbite_teams_get_default_cover_url( 0 ),
							'sanitize'     => 'esc_url_raw',
						),
					),
				),
			)
		);
	}

	/**
	 * Check the team address slug. A slug that cannot be used keeps the saved one and says why.
	 *
	 * @since 1.9.0
	 *
	 * @param mixed $value Submitted value.
	 * @return string The slug to save; empty for the default.
	 */
	public function sanitize_team_url_slug( $value ): string {
		$saved  = get_option( $this->option_key, array() );
		$result = \clanbite_url_slug_submitted( $value, is_array( $saved ) ? (string) ( $saved['team_url_slug'] ?? '' ) : '', 'teams' );
		if ( '' !== $result['problem'] ) {
			$this->add_save_warning( $result['problem'] );
		}

		return $result['value'];
	}

	/**
	 * Sanitize teams mode setting.
	 *
	 * @param mixed $value Raw setting value.
	 * @return string
	 */
	public function sanitize_team_mode( $value ): string {
		$allowed_modes = array_keys( $this->get_team_mode_options() );
		$value         = sanitize_key( (string) $value );

		if ( ! in_array( $value, $allowed_modes, true ) ) {
			return 'single_team';
		}

		return $value;
	}

	/**
	 * Sanitize player team membership setting.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_player_team_membership( $value ): string {
		$allowed = array_keys( $this->get_player_team_membership_options() );
		$value   = sanitize_key( (string) $value );

		if ( ! in_array( $value, $allowed, true ) ) {
			return 'multiple';
		}

		return $value;
	}

	/**
	 * Options for how many teams a player may belong to (global).
	 *
	 * @return array<string, string>
	 */
	public function get_player_team_membership_options(): array {
		$options = array(
			'multiple' => __( 'Multiple teams', 'clanbite' ),
			'single'   => __( 'Single team only', 'clanbite' ),
		);

		/**
		 * Filter global player team membership options (Teams settings UI).
		 *
		 * @param array $options Key-value map.
		 * @param Admin $admin   Teams admin instance.
		 */
		return (array) apply_filters( 'clanbite_teams_player_team_membership_options', $options, $this );
	}

	/**
	 * Get available teams mode options.
	 *
	 * @return array<string, string>
	 */
	public function get_team_mode_options(): array {
		$options = array(
			'single_team'      => __( 'Single team (sports team style)', 'clanbite' ),
			'multiple_teams'   => __( 'Multiple teams (clan style)', 'clanbite' ),
			'team_directories' => __( 'Team directories (users create teams)', 'clanbite' ),
		);

		/**
		 * Filter teams mode options.
		 *
		 * @param array $options Mode options keyed by mode slug.
		 * @param Admin $admin   Teams admin settings instance.
		 */
		return (array) apply_filters( 'clanbite_teams_mode_options', $options, $this );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_page(): void {
		$this->render_settings_page( __( 'Teams', 'clanbite' ) );
	}

	/**
	 * Options for team avatar image size dropdowns.
	 *
	 * @return array<string, string>
	 */
	protected function get_team_avatar_image_size_options(): array {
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
	 * @param mixed $value Raw setting.
	 * @return string
	 */
	public function sanitize_team_avatar_size_large( $value ): string {
		return function_exists( 'clanbite_players_sanitize_image_size_setting_value' )
			? clanbite_players_sanitize_image_size_setting_value( (string) $value, 'clanbite-team-avatar-large' )
			: 'clanbite-team-avatar-large';
	}

	/**
	 * @param mixed $value Raw setting.
	 * @return string
	 */
	public function sanitize_team_avatar_size_medium( $value ): string {
		return function_exists( 'clanbite_players_sanitize_image_size_setting_value' )
			? clanbite_players_sanitize_image_size_setting_value( (string) $value, 'clanbite-team-avatar-medium' )
			: 'clanbite-team-avatar-medium';
	}

	/**
	 * @param mixed $value Raw setting.
	 * @return string
	 */
	public function sanitize_team_avatar_size_small( $value ): string {
		return function_exists( 'clanbite_players_sanitize_image_size_setting_value' )
			? clanbite_players_sanitize_image_size_setting_value( (string) $value, 'clanbite-team-avatar-small' )
			: 'clanbite-team-avatar-small';
	}

	/**
	 * Sanitize team avatar shape setting.
	 *
	 * @param mixed $value Raw setting value.
	 * @return string
	 */
	public function sanitize_team_avatar_shape( $value ): string {
		$value = sanitize_key( (string) $value );
		if ( ! in_array( $value, array( 'circle', 'square', 'hexagon' ), true ) ) {
			return 'circle';
		}
		return $value;
	}
}
