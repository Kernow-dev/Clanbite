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
				'subpage_player_teams'          => true,
				'subpage_team_players'          => true,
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
							'description' => __( 'Single team: one club or squad with its own page (a sports team, a school society). Multiple teams: several teams you set up yourself (a clan with squads for each game). Team directories: members can create their own teams, so the site grows by itself. Matches, events and the feed work in all three.', 'clanbite' ),
							'default'     => 'single_team',
							'options'     => $this->get_team_mode_options(),
							'sanitize'    => array( $this, 'sanitize_team_mode' ),
						),
						'team_name_singular'            => array(
							'label'       => __( 'Name for one team', 'clanbite' ),
							'type'        => 'text',
							'placeholder' => 'Team',
							'description' => __( 'What your community calls a team, such as “Clan”. Your word replaces “Team” in what members see in all Clanbite plugins. The admin area still says “Team”. Leave empty to keep it. This doesn’t change web addresses.', 'clanbite' ),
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
							'label'       => __( 'Word in team web addresses', 'clanbite' ),
							'type'        => 'text',
							'placeholder' => \CLANBITE_TEAMS_DEFAULT_SLUG,
							'description' => __( 'The word used in team web addresses, such as “clans” in /clans/alpha/. Leave empty to use “teams”. Old links still work. This only changes addresses.', 'clanbite' ),
							'default'     => '',
							'sanitize'    => array( $this, 'sanitize_team_url_slug' ),
						),
						'player_team_membership'        => array(
							'label'       => __( 'Player team membership', 'clanbite' ),
							'type'        => 'select',
							'description' => __( 'Single: each player can be in one team, and team leaders can’t be invited to another. Multiple: players can join as many as they like.', 'clanbite' ),
							'default'     => 'multiple',
							'options'     => $this->get_player_team_membership_options(),
							'sanitize'    => array( $this, 'sanitize_player_team_membership' ),
						),
						'allow_self_join'               => array(
							'label'       => __( 'Let players join open teams', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'Adds a “Join team” button to teams set to “Open join”. Teams that haven’t chosen how people join stay closed.', 'clanbite' ),
							'default'     => false,
							'sanitize'    => 'rest_sanitize_boolean',
						),
						'subpage_player_teams'          => array(
							'label'       => __( 'Teams tab on player profiles', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'Adds a tab listing a player’s teams. Each player can choose who sees it.', 'clanbite' ),
							'default'     => true,
							'sanitize'    => 'rest_sanitize_boolean',
						),
						'subpage_team_players'          => array(
							'label'       => __( 'Players tab on team pages', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'Adds a tab listing the team’s members and their roles.', 'clanbite' ),
							'default'     => true,
							'sanitize'    => 'rest_sanitize_boolean',
						),
						'global_auto_join_team_ids'     => array(
							'label'            => __( 'Default team joins', 'clanbite' ),
							'type'             => 'post_id_list',
							'post_search_path' => 'wp/v2/clanbite_team',
							'description'      => __( 'Adds every player to these teams when they register or sign in.', 'clanbite' ),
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
							'description' => __( 'Extra words that can’t be used in team names. Separate them with commas or new lines. These apply even if the site-wide word filter is off.', 'clanbite' ),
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
							'description' => __( 'The shape of all team avatars. Progress rings and rank icons change to match.', 'clanbite' ),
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
							'label'       => __( 'Large: team pages', 'clanbite' ),
							'type'        => 'select',
							'description' => __( 'For team pages and the Team avatar block.', 'clanbite' ),
							'default'     => 'clanbite-team-avatar-large',
							'options'     => $this->get_team_avatar_image_size_options(),
							'sanitize'    => array( $this, 'sanitize_team_avatar_size_large' ),
						),
						'team_avatar_image_size_medium' => array(
							'label'       => __( 'Medium: forums and activity feeds', 'clanbite' ),
							'type'        => 'select',
							'description' => __( 'For team lists, cards and posts.', 'clanbite' ),
							'default'     => 'clanbite-team-avatar-medium',
							'options'     => $this->get_team_avatar_image_size_options(),
							'sanitize'    => array( $this, 'sanitize_team_avatar_size_medium' ),
						),
						'team_avatar_image_size_small'  => array(
							'label'       => __( 'Small: tight spaces', 'clanbite' ),
							'type'        => 'select',
							'description' => __( 'For small spaces.', 'clanbite' ),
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
							'description'  => __( 'Used when a team has no avatar. Leave empty to use the standard one.', 'clanbite' ),
							'default'      => '',
							'fallback_url' => \clanbite_teams_get_default_avatar_url( 0 ),
							'sanitize'     => 'esc_url_raw',
						),
						'default_team_cover'  => array(
							'label'        => __( 'Default team cover image', 'clanbite' ),
							'type'         => 'image',
							'description'  => __( 'Used when a team has no cover image. Leave empty to use the standard one.', 'clanbite' ),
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
			'single_team'      => __( 'Single team (a club or squad)', 'clanbite' ),
			'multiple_teams'   => __( 'Multiple teams (you add them)', 'clanbite' ),
			'team_directories' => __( 'Team directories (members create teams)', 'clanbite' ),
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
	 * Sanitize team avatar size large.
	 *
	 * @param mixed $value Raw setting.
	 * @return string
	 */
	public function sanitize_team_avatar_size_large( $value ): string {
		return function_exists( 'clanbite_players_sanitize_image_size_setting_value' )
			? clanbite_players_sanitize_image_size_setting_value( (string) $value, 'clanbite-team-avatar-large' )
			: 'clanbite-team-avatar-large';
	}

	/**
	 * Sanitize team avatar size medium.
	 *
	 * @param mixed $value Raw setting.
	 * @return string
	 */
	public function sanitize_team_avatar_size_medium( $value ): string {
		return function_exists( 'clanbite_players_sanitize_image_size_setting_value' )
			? clanbite_players_sanitize_image_size_setting_value( (string) $value, 'clanbite-team-avatar-medium' )
			: 'clanbite-team-avatar-medium';
	}

	/**
	 * Sanitize team avatar size small.
	 *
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
