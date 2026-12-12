<?php
/**
 * How the Steam extension plugs into the rest of Clanbite: numbers, lists, the profile tab, social links, Awards and Points.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Everything here uses the shared registries (stats, list sources, profile tabs) and the other extensions' own functions, each behind
 * a `function_exists()` check, so Steam never builds a second copy of a component and works with any of them missing.
 *
 * @since 1.15.0
 */
final class Integrations {

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'clanbite_register_stats', array( self::class, 'stats' ) );
		add_action( 'clanbite_register_list_sources', array( self::class, 'list_sources' ) );
		add_action( 'init', array( self::class, 'profile_tab' ), 20 );
		add_filter( 'clanbite_player_social_links_block_items', array( self::class, 'social_link' ), 20, 2 );
		add_action( 'clanbite_awards_register_triggers', array( self::class, 'award_triggers' ) );
		add_filter( 'clanbite_points_actions', array( self::class, 'points_actions' ) );
		add_action( 'clanbite_steam_linked', array( self::class, 'points_linked' ) );
		add_action( 'clanbite_steam_achievement_unlocked', array( self::class, 'points_achievement' ), 10, 3 );
		add_action( 'clanbite_steam_playtime_milestone', array( self::class, 'points_milestone' ), 10, 2 );
	}

	/**
	 * Numbers for the Community number block.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function stats(): void {
		if ( ! function_exists( 'clanbite_register_stat' ) ) {
			return;
		}
		$can = static fn( string $kind ): \Closure => static fn( int $subject, int $viewer ): bool => Visibility::can_see( $subject, $kind, $viewer );

		clanbite_register_stat(
			'steam_games',
			array(
				'label'       => __( 'Steam games owned', 'clanbite' ),
				'description' => __( 'How many games a member owns on Steam, if they show their games.', 'clanbite' ),
				'subject'     => 'player',
				'icon'        => '🎮',
				'preview'     => 120,
				'noun'        => static fn( int $n ): string => _n( 'Game', 'Games', $n, 'clanbite' ),
				'can_view'    => $can( 'games' ),
				'value'       => static fn( array $c ): ?int => self::number( 'games', 'games', (int) ( $c['subject_id'] ?? 0 ), (int) ( $c['viewer_id'] ?? 0 ) ),
			)
		);
		clanbite_register_stat(
			'steam_hours',
			array(
				'label'       => __( 'Hours played on Steam', 'clanbite' ),
				'description' => __( 'A member’s total hours across their Steam games, if they show their hours.', 'clanbite' ),
				'subject'     => 'player',
				'icon'        => '⏱',
				'preview'     => 1500,
				'noun'        => static fn( int $n ): string => _n( 'Hour', 'Hours', $n, 'clanbite' ),
				'can_view'    => $can( 'playtime' ),
				'value'       => static fn( array $c ): ?int => self::number( 'playtime', 'hours', (int) ( $c['subject_id'] ?? 0 ), (int) ( $c['viewer_id'] ?? 0 ) ),
			)
		);
		clanbite_register_stat(
			'steam_level',
			array(
				'label'       => __( 'Steam level', 'clanbite' ),
				'description' => __( 'A member’s Steam level, if they show their Steam profile.', 'clanbite' ),
				'subject'     => 'player',
				'icon'        => '⭐',
				'preview'     => 25,
				'noun'        => static fn( int $n ): string => _n( 'Level', 'Level', $n, 'clanbite' ),
				'can_view'    => $can( 'profile' ),
				'value'       => static function ( array $c ): ?int {
					$user = (int) ( $c['subject_id'] ?? 0 );
					if ( ! Visibility::can_see( $user, 'profile', (int) ( $c['viewer_id'] ?? 0 ) ) ) {
						return null;
					}
					$profile = get_user_meta( $user, 'clanbite_steam_profile', true );

					return is_array( $profile ) && isset( $profile['level'] ) ? (int) $profile['level'] : null;
				},
			)
		);
		clanbite_register_stat(
			'steam_achievements',
			array(
				'label'       => __( 'Steam achievements', 'clanbite' ),
				'description' => __( 'How many achievements a member has unlocked in the games Clanbite checks, if they show them.', 'clanbite' ),
				'subject'     => 'player',
				'icon'        => '🏅',
				'preview'     => 340,
				'noun'        => static fn( int $n ): string => _n( 'Achievement', 'Achievements', $n, 'clanbite' ),
				'can_view'    => $can( 'achievements' ),
				'value'       => static fn( array $c ): ?int => self::number( 'achievements', 'achievements', (int) ( $c['subject_id'] ?? 0 ), (int) ( $c['viewer_id'] ?? 0 ) ),
			)
		);
	}

	/**
	 * One number about a member, or null when the viewer may not see it or there is nothing to show.
	 *
	 * @param string $kind   Visibility kind.
	 * @param string $what   `games`, `hours` or `achievements`.
	 * @param int    $user   Member.
	 * @param int    $viewer Person looking.
	 * @return int|null
	 */
	private static function number( string $kind, string $what, int $user, int $viewer ): ?int {
		if ( ! Visibility::can_see( $user, $kind, $viewer ) ) {
			return null;
		}
		global $wpdb;
		$games = esc_sql( Schema::games_table() );
		$ach   = esc_sql( Schema::achievements_table() );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own tables; names come from the prefix.
		if ( 'games' === $what ) {
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$games} WHERE user_id = %d", $user ) );
		} elseif ( 'hours' === $what ) {
			$n = (int) floor( (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(playtime_forever) FROM {$games} WHERE user_id = %d", $user ) ) / 60 );
		} else {
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ach} WHERE user_id = %d", $user ) );
		}
		// phpcs:enable

		return $n > 0 ? $n : null;
	}

	/**
	 * Lists of members.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function list_sources(): void {
		if ( ! function_exists( 'clanbite_register_list_source' ) ) {
			return;
		}
		$can_view_players = static fn(): bool => function_exists( 'clanbite_list_can_view_all_players' ) ? \clanbite_list_can_view_all_players() : true;

		clanbite_register_list_source(
			'steam-friends-here',
			array(
				'type'        => 'player',
				'label'       => __( 'Steam friends who are members here', 'clanbite' ),
				'description' => __( 'The people on this site who are also a member’s Steam friends. Needs the member to show it, and a public Steam friends list.', 'clanbite' ),
				'subject'     => 'player',
				'can_view'    => static fn( int $subject, int $viewer ): bool => Visibility::can_see( $subject, 'friends', $viewer ),
				'ids'         => static fn( array $context ): array => Library::friends_here( (int) ( $context['subject_id'] ?? 0 ), (int) ( $context['viewer_id'] ?? 0 ) ),
				'variation'   => array(
					'name'        => 'steam-friends-here',
					'title'       => __( 'Steam friends here', 'clanbite' ),
					'description' => __( 'A member’s Steam friends who are also members of this site.', 'clanbite' ),
					'attributes'  => array(
						'source'  => 'steam-friends-here',
						'layout'  => 'grid',
						'columns' => 4,
						'perPage' => 12,
					),
				),
			)
		);
		clanbite_register_list_source(
			'steam-game-players',
			array(
				'type'        => 'player',
				'label'       => __( 'Members who play a Steam game', 'clanbite' ),
				'description' => __( 'Members who own one game on Steam, most hours first. Only members who show their games are listed. Give the game its Steam app number in the game editor.', 'clanbite' ),
				'ordered'     => true,
				'can_view'    => $can_view_players,
				'ids'         => static function ( array $context ): array {
					$game = (int) \clanbite_list_source_arg( $context, 'game' );
					$app  = $game > 0 ? (int) get_post_meta( $game, 'clanbite_game_steam_appid', true ) : 0;

					return Library::players_of( $app, (int) ( $context['viewer_id'] ?? 0 ) );
				},
				'controls'    => class_exists( \Kernowdev\Clanbite\Extensions\Matches\Games::class ) ? array(
					array(
						'key'     => 'game',
						'label'   => __( 'Game', 'clanbite' ),
						'type'    => 'game',
						'default' => '',
					),
				) : array(),
				'variation'   => array(
					'name'        => 'steam-game-players',
					'title'       => __( 'Steam players of a game', 'clanbite' ),
					'description' => __( 'Members who play one game on Steam.', 'clanbite' ),
					'attributes'  => array(
						'source'  => 'steam-game-players',
						'layout'  => 'grid',
						'columns' => 4,
						'perPage' => 12,
					),
				),
			)
		);
	}

	/**
	 * The Steam tab on player profiles.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function profile_tab(): void {
		if ( ! function_exists( 'clanbite_register_player_subpage' ) || ! \clanbite_steam_connected() || ! \clanbite_steam_setting( 'profile_tab', true ) ) {
			return;
		}
		\clanbite_register_player_subpage(
			'steam',
			array(
				'label'          => __( 'Steam', 'clanbite' ),
				'position'       => 19,
				'capability'     => 'exist',
				'public'         => true,
				'player_choice'  => true,
				'can_view'       => static fn( int $owner_id ): bool => '' !== \clanbite_steam_get_steam_id( $owner_id ),
				'default_blocks' => '<!-- wp:clanbite/steam-profile /-->' . "\n\n" . '<!-- wp:clanbite/steam-games {"count":12} /-->' . "\n\n" . '<!-- wp:clanbite/steam-achievements {"showStats":true} /-->',
			)
		);
	}

	/**
	 * The member's verified Steam link in the social links, instead of a typed-in one.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $items   Links to render.
	 * @param mixed $user_id Player.
	 * @return array<int, array<string, string>>
	 */
	public static function social_link( $items, $user_id ): array {
		$items   = is_array( $items ) ? $items : array();
		$user_id = (int) $user_id;
		if ( ! \clanbite_steam_connected() || ! Visibility::can_see( $user_id, 'profile', get_current_user_id() ) ) {
			return $items;
		}
		$profile = Library::profile( $user_id, get_current_user_id() );
		if ( null === $profile || '' === (string) $profile['url'] ) {
			return $items;
		}
		$items   = array_values( array_filter( $items, static fn( $row ): bool => ! is_array( $row ) || 'steam' !== ( $row['slug'] ?? '' ) ) );
		$items[] = array(
			'slug'  => 'steam',
			'url'   => (string) $profile['url'],
			'label' => __( 'Steam', 'clanbite' ),
		);

		return $items;
	}

	/**
	 * Awards quests can count Steam events.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function award_triggers(): void {
		if ( ! function_exists( 'clanbite_awards_register_trigger' ) ) {
			return;
		}
		$group = __( 'Steam', 'clanbite' );
		\clanbite_awards_register_trigger(
			'steam_linked',
			array(
				'label'   => __( 'Link a Steam account', 'clanbite' ),
				'group'   => $group,
				'hook'    => 'clanbite_steam_linked',
				'args'    => 2,
				'subject' => 1,
			)
		);
		\clanbite_awards_register_trigger(
			'steam_achievement_unlocked',
			array(
				'label'   => __( 'Unlock a Steam achievement', 'clanbite' ),
				'group'   => $group,
				'hook'    => 'clanbite_steam_achievement_unlocked',
				'args'    => 3,
				'subject' => 1,
			)
		);
		\clanbite_awards_register_trigger(
			'steam_playtime_milestone',
			array(
				'label'   => __( 'Pass a Steam playtime milestone (10, 50, 100 hours…)', 'clanbite' ),
				'group'   => $group,
				'hook'    => 'clanbite_steam_playtime_milestone',
				'args'    => 3,
				'subject' => 1,
			)
		);
	}

	/**
	 * Points actions a site owner can attach rules to.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $actions Earning actions.
	 * @return array<string, array<string, string>>
	 */
	public static function points_actions( $actions ): array {
		$actions                               = is_array( $actions ) ? $actions : array();
		$actions['steam_linked']               = array( 'label' => __( 'Linked a Steam account', 'clanbite' ) );
		$actions['steam_achievement_unlocked'] = array( 'label' => __( 'Unlocked a Steam achievement', 'clanbite' ) );
		$actions['steam_playtime_milestone']   = array( 'label' => __( 'Passed a Steam playtime milestone', 'clanbite' ) );

		return $actions;
	}

	/**
	 * Points for linking Steam (once per member, however often they re-link).
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id Member.
	 * @return void
	 */
	public static function points_linked( $user_id ): void {
		self::award( (int) $user_id, 'steam_linked', 'steam-linked-' . (int) $user_id );
	}

	/**
	 * Points for an achievement.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $user_id Member.
	 * @param int    $appid   Steam app ID.
	 * @param string $name    Achievement name.
	 * @return void
	 */
	public static function points_achievement( $user_id, $appid, $name ): void {
		self::award( (int) $user_id, 'steam_achievement_unlocked', 'steam-ach-' . (int) $user_id . '-' . (int) $appid . '-' . md5( (string) $name ) );
	}

	/**
	 * Points for a playtime milestone.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id Member.
	 * @param int $step    Milestone in hours.
	 * @return void
	 */
	public static function points_milestone( $user_id, $step ): void {
		self::award( (int) $user_id, 'steam_playtime_milestone', 'steam-hours-' . (int) $user_id . '-' . (int) $step );
	}

	/**
	 * Award points once for a reference.
	 *
	 * @param int    $user_id Member.
	 * @param string $action  Action key.
	 * @param string $ref     Reference that makes the award once only.
	 * @return void
	 */
	private static function award( int $user_id, string $action, string $ref ): void {
		if ( $user_id < 1 || ! function_exists( 'clanbite_points_award' ) ) {
			return;
		}
		$done = (array) get_user_meta( $user_id, 'clanbite_steam_points_refs', true );
		if ( in_array( $ref, $done, true ) ) {
			return;
		}
		$done[] = $ref;
		update_user_meta( $user_id, 'clanbite_steam_points_refs', array_slice( array_values( array_unique( $done ) ), -500 ) );
		\clanbite_points_award( $user_id, $action, array( 'points_ref' => $ref ) );
	}
}
