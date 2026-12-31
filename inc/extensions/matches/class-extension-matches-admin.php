<?php
/**
 * Option-backed settings for the Matches extension (unified React admin tab).
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;


use Kernowdev\Clanbite\Extensions\Abstract_Settings;

/**
 * Persists display-related options under `clanbite_matches_settings`.
 */
class Admin extends Abstract_Settings {
	/**
	 * Option name storing this settings bucket.
	 *
	 * @var string
	 */
	protected string $option_key = 'clanbite_matches_settings';

	/**
	 * Settings API group for `register_setting()`.
	 *
	 * @var string
	 */
	protected string $settings_group = 'clanbite_matches';

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	protected string $page_slug = 'clanbite-matches';

	/**
	 * Browser title for the legacy standalone settings page (if enabled).
	 *
	 * @return string
	 */
	protected function get_page_title(): string {
		return __( 'Matches', 'clanbite' );
	}

	/**
	 * Menu title for the legacy standalone settings page (if enabled).
	 *
	 * @return string
	 */
	protected function get_menu_title(): string {
		return __( 'Matches', 'clanbite' );
	}

	/**
	 * Default option values before registration and filters run.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_defaults(): array {
		/**
		 * Filter default Matches extension settings before they are merged with stored options.
		 *
		 * @param array<string, mixed> $defaults Keyed by option field id.
		 */
		return apply_filters(
			'clanbite_matches_defaults',
			array(
				'list_per_page'       => 10,
				'datetime_format'     => 'M j, Y g:i a',
				'show_scores'         => true,
				'default_list_limit'  => 10,
				'subpage_team'        => true,
				'confirm_results'     => false,
				'report_window_hours' => 48,
				'appeal_window_hours' => 48,
				'scorer_team_admins'  => false,
				'report_listener'     => false,
				'sport'               => 'esports',
				'games_slug'          => 'games',
				'team_report_sources' => false,
				'feed_push'           => false,
				'feed_api'            => false,
				'feed_per_page'       => 10,
				'feed_pagination'     => 'loadMore',
				'subpage_team_feed'   => true,
			)
		);
	}

	/**
	 * Section and field definitions for the settings API / REST schema export.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function get_sections(): array {
		/**
		 * Filter Matches settings sections (tabs/sections in React or classic UI).
		 *
		 * @param array<string, array<string, mixed>> $sections Section id => config with `title` and `fields`.
		 */
		return apply_filters(
			'clanbite_matches_sections',
			array(
				'profile_subpages' => array(
					'title'  => __( 'Profile subpages', 'clanbite' ),
					'fields' => array(
						'subpage_team_feed' => array(
							'label'       => __( 'Team profile: Feed tab', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'A page for each team with its live matches, what is coming up and the latest from its games.', 'clanbite' ),
							'default'     => true,
							'sanitize'    => 'rest_sanitize_boolean',
						),
						'subpage_team'      => array(
							'label'       => __( 'Team profile: Matches tab', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'When off, team pages have no Matches page, and its old address goes to the team’s page. If links don’t update, save your permalinks under Settings → Permalinks.', 'clanbite' ),
							'default'     => true,
							'sanitize'    => 'rest_sanitize_boolean',
						),
					),
				),
				'results'          => array(
					'title'  => __( 'Results and disputes', 'clanbite' ),
					'fields' => array(
						'confirm_results'     => array(
							'label'       => __( 'Both teams confirm results', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'For matches between two teams on this site: each team’s admins report the score from the match page. Matching scores are confirmed; different ones go to a referee. Give people the “Match referee” role under Users.', 'clanbite' ),
							'default'     => false,
							'sanitize'    => 'rest_sanitize_boolean',
						),
						'report_window_hours' => array(
							'label'       => __( 'Hours to reply', 'clanbite' ),
							'type'        => 'number',
							'description' => __( 'When one team has reported and the other stays silent this long, a referee decides.', 'clanbite' ),
							'default'     => 48,
							'sanitize'    => static fn( $value ): int => absint( $value ) > 0 ? absint( $value ) : 48,
						),
						'appeal_window_hours' => array(
							'label'       => __( 'Hours to appeal', 'clanbite' ),
							'type'        => 'number',
							'description' => __( 'A referee’s decision takes effect after this long unless a team appeals to the site owner. 0 for no appeals.', 'clanbite' ),
							'default'     => 48,
							'sanitize'    => static fn( $value ): int => '' === $value || null === $value ? 48 : absint( $value ),
						),
					),
				),
				'live'             => array(
					'title'  => __( 'Live scoring and server reports', 'clanbite' ),
					'fields' => array(
						'scorer_team_admins'  => array(
							'label'       => __( 'Team admins may use the live scorer', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'Referees and administrators on neither team can always score a match, and their scoring counts. With this on, a team’s own admins can score too: it shows as unofficial and never changes the result.', 'clanbite' ),
							'default'     => false,
							'sanitize'    => 'rest_sanitize_boolean',
						),
						'feed_api'            => array(
							'label'       => __( 'Let other sites read team feeds', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'Off, only a team’s own page can refresh its feed. On, other websites and apps can read it and follow it live. It holds only what anyone may already see.', 'clanbite' ),
							'default'     => false,
							'sanitize'    => 'rest_sanitize_boolean',
						),
						'feed_per_page'       => array(
							'label'       => __( 'Team feed: entries per page', 'clanbite' ),
							'type'        => 'number',
							'description' => __( 'How many entries a team’s Feed shows at a time (1 to 100). A Team feed block can use its own number.', 'clanbite' ),
							'default'     => 10,
							'sanitize'    => static fn( $value ): int => max( 1, min( 100, (int) $value ) ),
						),
						'feed_pagination'     => array(
							'label'       => __( 'Team feed: how more are loaded', 'clanbite' ),
							'type'        => 'select',
							'description' => __( 'A “Load more” button, load as you scroll, or numbered pages.', 'clanbite' ),
							'default'     => 'loadMore',
							'options'     => array(
								'loadMore' => __( '“Load more” button', 'clanbite' ),
								'scroll'   => __( 'Load as you scroll', 'clanbite' ),
								'pages'    => __( 'Numbered pages', 'clanbite' ),
							),
							'sanitize'    => static fn( $value ): string => in_array( $value, array( 'loadMore', 'scroll', 'pages' ), true ) ? (string) $value : 'loadMore',
						),
						'games_slug'          => array(
							'label'       => __( 'Address of game pages', 'clanbite' ),
							'type'        => 'text',
							'description' => __( 'The first part of the address of games that have their own page, such as yoursite.com/games/. Lowercase letters, numbers and hyphens. After changing it, save Settings → Permalinks.', 'clanbite' ),
							'default'     => 'games',
							'sanitize'    => static function ( $value ): string {
								$slug = clanbite_url_slug_clean( (string) $value, 'games' );

								return '' === clanbite_url_slug_problem( $slug, 'games' ) ? $slug : 'games';
							},
						),
						'sport'               => array(
							'label'       => __( 'Sport', 'clanbite' ),
							'type'        => 'grouped_select',
							'description' => __( 'Sets the live scorer’s buttons and wording, the points in league tables and whether a match may end level. Esports and games is the default. Choose a sport, then its variation. Changing it affects matches that have not started: a match that has started or finished keeps the sport it was played under.', 'clanbite' ),
							'default'     => 'esports',
							'groups'      => function_exists( 'clanbite_get_sport_groups' ) ? clanbite_get_sport_groups() : array(
								'esports' => array(
									'label'   => __( 'Esports and games', 'clanbite' ),
									'options' => array( 'esports' => __( 'Esports and games', 'clanbite' ) ),
								),
							),
							'sanitize'    => static fn( $value ): string => function_exists( 'clanbite_get_sports' ) && isset( clanbite_get_sports()[ sanitize_key( (string) $value ) ] ) ? sanitize_key( (string) $value ) : 'esports',
						),
						'report_listener'     => array(
							'label'       => __( 'Accept reports from game servers and bots', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'Off, the webhook address does not exist. On, only the servers you add under Reporting servers can send to it, and only about matches on this site. Adding a server shows a ready-to-run example.', 'clanbite' ),
							'default'     => false,
							'sanitize'    => 'rest_sanitize_boolean',
						),
						'feed_push'           => array(
							'label'       => __( 'Push team feed updates to other sites', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'Off by default. When on, managers of a team can give the address of another website or bot (https only) on the team’s Feed tab. Whenever the team’s feed has news, your site then sends that address a signed message within seconds, instead of waiting to be asked. It sends only what a signed-out visitor can already read in the team’s feed, and your site’s address. Addresses that fail repeatedly are switched off.', 'clanbite' ),
							'default'     => false,
							'sanitize'    => 'rest_sanitize_boolean',
						),
						'team_report_sources' => array(
							'label'       => __( 'Let team managers add their own reporting servers', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'Off by default, and only used while the setting above is on. Managers of a team can then add up to three servers or bots of their own from the team’s Feed tab. Their reports only ever count as the team’s own unofficial scoring, only for that team’s matches, and never settle a result.', 'clanbite' ),
							'default'     => false,
							'sanitize'    => 'rest_sanitize_boolean',
						),
					),
				),
				'display'          => array(
					'title'  => __( 'Display', 'clanbite' ),
					'fields' => array(
						'list_per_page'      => array(
							'label'       => __( 'Most matches loaded at once', 'clanbite' ),
							'type'        => 'text',
							'description' => __( 'The most matches loaded at once.', 'clanbite' ),
							'default'     => 10,
							'sanitize'    => 'absint',
						),
						'default_list_limit' => array(
							'label'       => __( 'Default block list limit', 'clanbite' ),
							'type'        => 'text',
							'description' => __( 'How many matches the Match list block shows unless you choose a number on the block.', 'clanbite' ),
							'default'     => 10,
							'sanitize'    => 'absint',
						),
						'datetime_format'    => array(
							'label'       => __( 'Date/time format', 'clanbite' ),
							'type'        => 'text',
							'description' => __( 'How match dates are shown, using the same codes as WordPress date settings.', 'clanbite' ),
							'default'     => 'M j, Y g:i a',
							'sanitize'    => 'sanitize_text_field',
						),
						'show_scores'        => array(
							'label'       => __( 'Show scores in blocks', 'clanbite' ),
							'type'        => 'checkbox',
							'description' => __( 'When unticked, match blocks hide scores.', 'clanbite' ),
							'default'     => true,
							'sanitize'    => 'rest_sanitize_boolean',
						),
					),
				),
			)
		);
	}

	/**
	 * Render the classic PHP settings page shell (submenu mode only).
	 *
	 * @return void
	 */
	public function render_page(): void {
		$this->render_settings_page( __( 'Matches', 'clanbite' ) );
	}
}
