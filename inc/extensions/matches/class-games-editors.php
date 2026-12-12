<?php
/**
 * Where people choose their games: player settings for a player, the manage form for a team.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

/**
 * The Player games and Team games blocks only show games. Choosing them is something a person does in their own settings, so the editor
 * lives there: under **Profile → Games** for a player, and in a **Games** step of the manage form for a team's captains. Both use
 * {@see clanbite_games_editor_html()}, so there is one editor.
 *
 * @since 1.15.0
 */
final class Games_Editors {

	private const PANEL = 'profile-games';

	/**
	 * Hook the editors up.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'clanbite_players_settings_nav_profile_sub_items', array( $this, 'player_nav' ), 25 );
		add_action( 'clanbite_player_settings_panel_' . self::PANEL, array( $this, 'player_panel' ) );
		add_filter( 'clanbite_team_manage_form_sections', array( $this, 'team_section' ), 10, 2 );
	}

	/**
	 * Add Games to the Profile section of player settings.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $items Sub-navigation items.
	 * @return array<string, array<string, string>>
	 */
	public function player_nav( $items ): array {
		$items = is_array( $items ) ? $items : array();
		if ( function_exists( 'clanbite_games_editor_html' ) ) {
			// Choosing a game saves at once, so the page's Save changes button is not shown here.
			$items[ self::PANEL ] = array(
				'label'       => __( 'Games', 'clanbite' ),
				'self_saving' => true,
			);
		}

		return $items;
	}

	/**
	 * Print the player's panel.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function player_panel(): void {
		if ( ! function_exists( 'clanbite_games_editor_html' ) ) {
			return;
		}
		?>
		<div class="settings-section">
			<p class="description"><?php esc_html_e( 'Search the site’s games and add the ones you play. They show on your profile where the Player games block is, and you can take one off again at any time. Each change is saved as you make it.', 'clanbite' ); ?></p>
			<?php echo clanbite_games_editor_html( 'player' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
		</div>
		<?php
	}

	/**
	 * Add a Games step to a team's manage form.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $sections Sections keyed by ID.
	 * @param int   $team_id  Team post ID.
	 * @return array<string, mixed>
	 */
	public function team_section( $sections, $team_id = 0 ): array {
		$sections = is_array( $sections ) ? $sections : array();
		if ( function_exists( 'clanbite_games_editor_html' ) && function_exists( 'clanbite_teams_user_can_manage' ) && clanbite_teams_user_can_manage( (int) $team_id ) ) {
			$sections['games'] = array(
				'title'    => __( 'Games', 'clanbite' ),
				'priority' => 25,
				'callback' => static function ( int $team_id ): void {
					echo '<p class="description">' . esc_html__( 'The games your team plays. They show on the team page where the Team games block is. Changes save as you make them.', 'clanbite' ) . '</p>';
					echo clanbite_games_editor_html( 'team', $team_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
				},
			);
		}

		return $sections;
	}
}
