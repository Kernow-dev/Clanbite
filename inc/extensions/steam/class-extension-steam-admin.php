<?php
/**
 * Option-backed settings for the Steam extension (unified React admin tab).
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Steam\Crypto;

/**
 * Steam settings (`clanbite_steam_settings`). Read them with `clanbite_steam_setting()`, never the option directly.
 *
 * @since 1.15.0
 */
class Steam_Admin extends Abstract_Settings {

	/**
	 * Option that stores these settings.
	 */
	public const OPTION_KEY = 'clanbite_steam_settings';

	/**
	 * Option name storing this settings bucket.
	 *
	 * @var string
	 */
	protected string $option_key = self::OPTION_KEY;

	/**
	 * Settings API group.
	 *
	 * @var string
	 */
	protected string $settings_group = 'clanbite_steam';

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	protected string $page_slug = 'clanbite-steam';

	/**
	 * Browser title for the legacy standalone settings page.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	protected function get_page_title(): string {
		return __( 'Steam', 'clanbite' );
	}

	/**
	 * Menu title for the legacy standalone settings page.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	protected function get_menu_title(): string {
		return __( 'Steam', 'clanbite' );
	}

	/**
	 * Default option values.
	 *
	 * @since 1.15.0
	 *
	 * @return array<string, mixed>
	 */
	protected function get_defaults(): array {
		return \clanbite_steam_settings_defaults();
	}

	/**
	 * Section and field definitions.
	 *
	 * @since 1.15.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function get_sections(): array {
		$bool = 'rest_sanitize_boolean';

		$audience = function_exists( 'clanbite_players_audience_choices' ) ? \clanbite_players_audience_choices() : array(
			'everyone' => __( 'Everyone', 'clanbite' ),
			'members'  => __( 'Signed-in members', 'clanbite' ),
			'only_me'  => __( 'Only me', 'clanbite' ),
		);

		return array(
			'connection' => array(
				'title'  => __( 'Connect to Steam', 'clanbite' ),
				'fields' => array(
					'connected' => array(
						'label'       => __( 'Allow this site to contact Steam', 'clanbite' ),
						'type'        => 'checkbox',
						'description' => __( 'Off until you agree. When on, visitors who choose to sign in with Steam are sent to steamcommunity.com, and this site asks api.steampowered.com (run by Valve) for the public profile, games and achievements of members who link Steam, sending their Steam ID and your Steam Web API key. Nothing is sent about members who do not link Steam. Steam’s Web API terms are at steamcommunity.com/dev/apiterms and its privacy policy is at store.steampowered.com/privacy_agreement. This site is not endorsed by or affiliated with Valve; Steam and the Steam logo are trademarks of Valve Corporation.', 'clanbite' ),
						'default'     => false,
						'sanitize'    => $bool,
					),
					'api_key'   => array(
						'label'       => __( 'Steam Web API key', 'clanbite' ),
						'type'        => 'password',
						'description' => __( 'Your own key, from steamcommunity.com/dev/apikey (each site uses its own, as Steam’s terms require). Stored encrypted. Signing in works without it; games, achievements and the profile picture copy need it. You can also set it in wp-config.php with define( \'CLANBITE_STEAM_API_KEY\', \'…\' ).', 'clanbite' ),
						'default'     => '',
						'sanitize'    => array( Crypto::class, 'sanitize_setting' ),
						'depends_on'  => array(
							'field' => 'connected',
							'value' => true,
						),
					),
				),
			),
			'signin'     => array(
				'title'  => __( 'Signing in', 'clanbite' ),
				'fields' => array(
					'login_enabled' => array(
						'label'       => __( 'Let members sign in and link with Steam', 'clanbite' ),
						'type'        => 'checkbox',
						'description' => __( 'Adds “Sign in with Steam” to the login and registration forms and a Steam panel under Account in player settings.', 'clanbite' ),
						'default'     => true,
						'sanitize'    => $bool,
					),
					'registration'  => array(
						'label'       => __( 'New accounts', 'clanbite' ),
						'type'        => 'select',
						'description' => __( 'Whether someone with no account here can create one by signing in with Steam. Accounts are matched by Steam ID only, never by name.', 'clanbite' ),
						'default'     => 'wordpress',
						'options'     => array(
							'wordpress' => __( 'Follow WordPress “Anyone can register”', 'clanbite' ),
							'always'    => __( 'Always allow', 'clanbite' ),
							'never'     => __( 'Never: Steam only signs in existing members', 'clanbite' ),
						),
						'sanitize'    => static fn( $v ): string => in_array( $v, array( 'wordpress', 'always', 'never' ), true ) ? (string) $v : 'wordpress',
					),
					'require_email' => array(
						'label'       => __( 'Make a new member add an email', 'clanbite' ),
						'type'        => 'checkbox',
						'description' => __( 'Steam gives no email address. A member who registers through Steam is signed in straight away with a placeholder address and asked to add a real one. When on, they are taken to that step until it is done.', 'clanbite' ),
						'default'     => false,
						'sanitize'    => $bool,
					),
					'import_avatar' => array(
						'label'       => __( 'Copy the Steam picture when a member registers', 'clanbite' ),
						'type'        => 'checkbox',
						'description' => __( 'Once, for a member created by signing in with Steam: their Steam profile picture becomes their avatar here. It is never repeated, never on later sign-ins, and never replaces a picture they chose. Needs the API key.', 'clanbite' ),
						'default'     => true,
						'sanitize'    => $bool,
					),
				),
			),
			'games'      => array(
				'title'  => __( 'Games', 'clanbite' ),
				'fields' => array(
					'image_fallback'  => array(
						'label'       => __( 'Picture for a game with no page here', 'clanbite' ),
						'type'        => 'select',
						'description' => __( 'When a member’s Steam game has a game page on this site (give the page the game’s Steam app number), its picture is always used. For other games: a plain placeholder never contacts Steam’s image servers; “Steam’s picture” loads Steam’s own artwork from Steam’s servers, which Steam gives no explicit permission to reuse, so you choose it at your own responsibility.', 'clanbite' ),
						'default'     => 'placeholder',
						'options'     => array(
							'placeholder' => __( 'A plain placeholder (no Steam images)', 'clanbite' ),
							'steam'       => __( 'Steam’s picture (loaded from Steam)', 'clanbite' ),
							'none'        => __( 'No picture, just the name', 'clanbite' ),
						),
						'sanitize'    => static fn( $v ): string => in_array( $v, array( 'placeholder', 'steam', 'none' ), true ) ? (string) $v : 'placeholder',
					),
					'default_privacy' => array(
						'label'       => __( 'Who can see a member’s Steam information until they choose', 'clanbite' ),
						'type'        => 'select',
						'description' => __( 'Each member chooses their own audience under Privacy → Steam. Until they do, this applies. “Only me” means linking Steam shows nothing publicly by itself.', 'clanbite' ),
						'default'     => 'only_me',
						'options'     => $audience,
						'sanitize'    => static fn( $v ): string => array_key_exists( (string) $v, $audience ) ? (string) $v : 'only_me',
					),
				),
			),
			'profile'    => array(
				'title'  => __( 'Profiles', 'clanbite' ),
				'fields' => array(
					'profile_tab' => array(
						'label'       => __( 'Add a Steam tab to player profiles', 'clanbite' ),
						'type'        => 'checkbox',
						'description' => __( 'A tab showing a member’s Steam name and level, games and achievements. Each member chooses who sees it under Privacy → Steam, and the tab only shows what they allow.', 'clanbite' ),
						'default'     => true,
						'sanitize'    => $bool,
					),
				),
			),
			'sync'       => array(
				'title'  => __( 'Keeping data up to date', 'clanbite' ),
				'fields' => array(
					'sync_hours'       => array(
						'label'       => __( 'Refresh each member’s games every (hours)', 'clanbite' ),
						'type'        => 'number',
						'description' => __( 'Members who are on the site also get a quick refresh of what they are playing every few minutes. Nothing is fetched while a page loads.', 'clanbite' ),
						'default'     => 6,
						'sanitize'    => static fn( $v ): int => max( 1, min( 168, absint( $v ) ) ),
					),
					'games_cap'        => array(
						'label'       => __( 'Fetch achievements for each member’s top games', 'clanbite' ),
						'type'        => 'number',
						'description' => __( 'How many of their most played games get their achievements fetched (0 for none). Each game is one call to Steam.', 'clanbite' ),
						'default'     => 20,
						'sanitize'    => static fn( $v ): int => max( 0, min( 100, absint( $v ) ) ),
					),
					'stats_cap'        => array(
						'label'       => __( 'Fetch game statistics for each member’s top games', 'clanbite' ),
						'type'        => 'number',
						'description' => __( 'How many of their most played games also get their own statistics (kills, wins and so on). Each is one more call to Steam; 0 for none.', 'clanbite' ),
						'default'     => 3,
						'sanitize'    => static fn( $v ): int => max( 0, min( 20, absint( $v ) ) ),
					),
					'daily_call_limit' => array(
						'label'       => __( 'Most calls to Steam per day', 'clanbite' ),
						'type'        => 'number',
						'description' => __( 'Steam allows 100,000 a day per key. Clanbite stops asking when this many have been made (UTC day).', 'clanbite' ),
						'default'     => 80000,
						'sanitize'    => static fn( $v ): int => max( 100, min( 100000, absint( $v ) ) ),
					),
				),
			),
		);
	}

	/**
	 * Settings live in the unified Clanbite screen; there is no separate page.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public function render_page(): void {
		echo '<p>' . esc_html__( 'These settings are edited under Clanbite → Steam.', 'clanbite' ) . '</p>';
	}
}
