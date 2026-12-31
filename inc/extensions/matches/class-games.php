<?php
/**
 * Games: a post type edited in the block editor, with game modes, maps, a sport profile and optional pages.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Server;

/**
 * A game is a `clanbite_game` post, so everything a post has works without custom code: title, featured image (its logo), excerpt
 * (its summary), content (its page), revisions and the Site Editor. Its Clanbite details are post meta, edited in a panel of the
 * block editor: `clanbite_game_sport` (a sport profile slug), `clanbite_game_modes`, `clanbite_game_maps` and `clanbite_game_public`.
 * A published game can be chosen for a team, a player or a match. Only a **public** game has a page, an archive entry or a sitemap
 * entry; any other is used only to describe teams, players and matches, and its address answers 404.
 *
 * There may be thousands of games, so nothing here loads them all: people find one with {@see Games::search()}.
 *
 * Only site administrators manage games. Team captains and players cannot create one: they **request** it, and the owner approves.
 *
 * @since 1.14.0
 */
final class Games {

	public const POST_TYPE      = 'clanbite_game';
	public const META_SPORT     = 'clanbite_game_sport';
	public const META_MODES     = 'clanbite_game_modes';
	public const META_MAPS      = 'clanbite_game_maps';
	public const META_PUBLIC    = 'clanbite_game_public';
	public const META_STEAM_APP = 'clanbite_game_steam_appid';
	public const REQUEST_OPTION = 'clanbite_game_requests';
	public const META_GAME      = 'clanbite_match_game';
	public const META_MODE      = 'clanbite_match_mode';
	public const META_MAP       = 'clanbite_match_map';
	public const TEAM_META      = 'clanbite_team_game';
	public const PLAYER_META    = 'clanbite_player_game';
	public const MAX_LIST       = 200;
	public const MAX_OWN        = 30;
	public const MAX_PENDING    = 5;
	public const MAX_REQUESTS   = 300;
	public const REWRITE_OPTION = 'clanbite_games_rewrite';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ), 11 );
		add_action( 'init', array( $this, 'maybe_flush_rewrites' ), 99 );
		add_filter( 'user_has_cap', array( $this, 'grant_to_owners' ) );
		add_filter( 'clanbite_url_slug_areas', array( $this, 'slug_area' ) );
		add_filter( 'clanbite_notification_types', array( $this, 'notification_types' ) );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'template_redirect', array( $this, 'hide_private_game' ), 1 );
		add_action( 'pre_get_posts', array( $this, 'only_public_in_lists' ) );
		add_filter( 'rest_clanbite_game_query', array( $this, 'rest_only_public' ), 10, 2 );
		add_filter( 'rest_post_search_query', array( $this, 'rest_search_only_public' ) );
		add_filter( 'rest_dispatch_request', array( $this, 'rest_guard_single' ), 10, 3 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'sitemap_only_public' ), 10, 2 );
		add_action( 'before_delete_post', array( $this, 'forget_game' ) );
		add_action( 'deleted_user', array( $this, 'forget_player' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_game_editor' ) );
		add_filter( 'single_template', array( $this, 'classic_single' ) );
		add_filter( 'archive_template', array( $this, 'classic_archive' ) );
		( new Games_Editors() )->register();
		self::register_messages();
	}

	/**
	 * The first part of game page addresses (`/games/`). The owner can change it under Matches settings.
	 *
	 * @return string
	 */
	public static function slug(): string {
		$settings = get_option( 'clanbite_matches_settings', array() );
		$slug     = is_array( $settings ) ? (string) ( $settings['games_slug'] ?? '' ) : '';

		/**
		 * Filters the first part of game page addresses. After changing it, flush the permalinks (Settings → Permalinks → Save).
		 *
		 * @since 1.14.0
		 *
		 * @param string $slug Saved slug, or an empty string for the default.
		 */
		return clanbite_url_slug_clean( (string) apply_filters( 'clanbite_games_slug', $slug ), 'games' );
	}

	/**
	 * Let the address word be chosen like the players and teams words, so no other area can take it.
	 *
	 * @param mixed $areas Areas.
	 * @return array<string, mixed>
	 */
	public function slug_area( $areas ): array {
		$areas          = is_array( $areas ) ? $areas : array();
		$areas['games'] = array(
			'default'   => 'games',
			'post_type' => self::POST_TYPE,
			'current'   => array( self::class, 'slug' ),
		);

		return $areas;
	}

	/**
	 * Register the post type and its details.
	 *
	 * @return void
	 */
	public function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => _x( 'Games', 'post type general name', 'clanbite' ),
					'singular_name' => _x( 'Game', 'post type singular name', 'clanbite' ),
					'add_new_item'  => __( 'Add a game', 'clanbite' ),
					'edit_item'     => __( 'Edit game', 'clanbite' ),
					'all_items'     => __( 'Games', 'clanbite' ),
					'search_items'  => __( 'Search games', 'clanbite' ),
					'not_found'     => __( 'No games found.', 'clanbite' ),
				),
				'public'              => true,
				'publicly_queryable'  => true,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'clanbite',
				'show_in_rest'        => true,
				'has_archive'         => self::slug(),
				'rewrite'             => array(
					'slug'       => self::slug(),
					'with_front' => false,
				),
				'menu_icon'           => 'dashicons-games',
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields' ),
				'map_meta_cap'        => true,
				// The post type's own capability names, never `manage_options` itself: WordPress treats whatever `edit_post` maps to as a
				// meta capability. {@see Games::grant_to_owners()} gives them to anyone who can manage the site.
				'capabilities'        => array(
					'edit_post'              => 'edit_clanbite_game',
					'read_post'              => 'read_clanbite_game',
					'delete_post'            => 'delete_clanbite_game',
					'edit_posts'             => 'edit_clanbite_games',
					'edit_others_posts'      => 'edit_others_clanbite_games',
					'delete_posts'           => 'delete_clanbite_games',
					'delete_others_posts'    => 'delete_others_clanbite_games',
					'publish_posts'          => 'publish_clanbite_games',
					'read_private_posts'     => 'read_private_clanbite_games',
					'edit_private_posts'     => 'edit_private_clanbite_games',
					'edit_published_posts'   => 'edit_published_clanbite_games',
					'delete_private_posts'   => 'delete_private_clanbite_games',
					'delete_published_posts' => 'delete_published_clanbite_games',
					'create_posts'           => 'create_clanbite_games',
				),
			)
		);
		$auth = static fn(): bool => current_user_can( 'edit_clanbite_games' );
		register_post_meta(
			self::POST_TYPE,
			self::META_SPORT,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => 'sanitize_key',
				'show_in_rest'      => true,
				'auth_callback'     => $auth,
			)
		);
		register_post_meta(
			self::POST_TYPE,
			self::META_PUBLIC,
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
				'auth_callback'     => $auth,
			)
		);
		register_post_meta(
			self::POST_TYPE,
			self::META_STEAM_APP,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => static fn( $value ): string => preg_replace( '/\D/', '', (string) $value ),
				'show_in_rest'      => true,
				'auth_callback'     => $auth,
			)
		);
		foreach ( array( self::META_MODES, self::META_MAPS ) as $key ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'array',
					'single'            => true,
					'default'           => array(),
					'sanitize_callback' => array( self::class, 'clean_list' ),
					'show_in_rest'      => array(
						'schema' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
					'auth_callback'     => $auth,
				)
			);
		}
	}

	/**
	 * Whoever can manage the site can manage games. No role is changed in the database.
	 *
	 * @param mixed $allcaps What the user can do.
	 * @return array<string, bool>
	 */
	public function grant_to_owners( $allcaps ): array {
		$allcaps = is_array( $allcaps ) ? $allcaps : array();
		$object  = get_post_type_object( self::POST_TYPE );
		if ( $object && ! empty( $allcaps['manage_options'] ) ) {
			foreach ( (array) $object->cap as $cap ) {
				$allcaps[ (string) $cap ] = true;
			}
		}

		return $allcaps;
	}

	/**
	 * Refresh the rewrite rules once when the address word changes.
	 *
	 * @return void
	 */
	public function maybe_flush_rewrites(): void {
		if ( get_option( self::REWRITE_OPTION ) !== self::slug() ) {
			update_option( self::REWRITE_OPTION, self::slug(), true );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Clean a list of modes or maps (a list, or text with one per line).
	 *
	 * @param mixed $raw Text or list.
	 * @return array<int, string>
	 */
	public static function clean_list( $raw ): array {
		$items = is_array( $raw ) ? $raw : preg_split( '/\R/', (string) $raw );
		$out   = array();
		foreach ( (array) $items as $item ) {
			$item = mb_substr( sanitize_text_field( (string) $item ), 0, 80 );
			if ( '' !== $item && '' === self::in_list( $out, $item ) ) {
				$out[] = $item;
			}
		}

		return array_slice( $out, 0, self::MAX_LIST );
	}

	/**
	 * The entry in a list that matches a name, in the case the list spells it.
	 *
	 * @param array<int, string> $names List.
	 * @param string             $name  Name.
	 * @return string Empty when it is not there.
	 */
	public static function in_list( array $names, string $name ): string {
		foreach ( $names as $entry ) {
			if ( 0 === strcasecmp( (string) $entry, trim( $name ) ) ) {
				return (string) $entry;
			}
		}

		return '';
	}

	/**
	 * A game as the rest of Clanbite uses it.
	 *
	 * @param WP_Post $post Game post.
	 * @return array<string, mixed> `id`, `slug`, `name`, `summary`, `sport`, `modes`, `maps`, `public`, `image` (attachment ID), `url` (empty without a page).
	 */
	private static function present( WP_Post $post ): array {
		$public = (bool) get_post_meta( $post->ID, self::META_PUBLIC, true );
		$modes  = get_post_meta( $post->ID, self::META_MODES, true );
		$maps   = get_post_meta( $post->ID, self::META_MAPS, true );

		return array(
			'id'      => (int) $post->ID,
			'slug'    => (string) $post->post_name,
			'name'    => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
			'summary' => (string) $post->post_excerpt,
			'sport'   => (string) get_post_meta( $post->ID, self::META_SPORT, true ),
			'modes'   => is_array( $modes ) ? array_values( $modes ) : array(),
			'maps'    => is_array( $maps ) ? array_values( $maps ) : array(),
			'public'  => $public,
			'image'   => (int) get_post_thumbnail_id( $post ),
			'url'     => $public ? (string) get_permalink( $post ) : '',
		);
	}

	/**
	 * One game.
	 *
	 * @param int|string $ref Post ID, or slug.
	 * @return array<string, mixed>|null Null when there is no such published game.
	 */
	public static function get( $ref ): ?array {
		$post = is_numeric( $ref ) ? get_post( (int) $ref ) : get_page_by_path( sanitize_title( (string) $ref ), OBJECT, self::POST_TYPE );

		return $post instanceof WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status ? self::present( $post ) : null;
	}

	/**
	 * Find games by part of their name.
	 *
	 * @param string $query       What the person typed. Empty lists the first games alphabetically.
	 * @param int    $limit       Most to return (up to 50).
	 * @param bool   $public_only Only games with a page of their own.
	 * @return array<int, array<string, mixed>>
	 */
	public static function search( string $query, int $limit = 20, bool $public_only = false ): array {
		$args  = array(
			'post_type'              => self::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => max( 1, min( 50, $limit ) ),
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'suppress_filters'       => false,
		);
		$query = trim( $query );
		if ( '' !== $query ) {
			$args['s']              = $query;
			$args['search_columns'] = array( 'post_title' );
		}
		if ( $public_only ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A single flag.
			// Games with a page are a small, flagged set: a meta query is the right tool here.
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small set of public games.
				array(
					'key'   => self::META_PUBLIC,
					'value' => '1',
				),
			);
		}

		return array_map( array( self::class, 'present' ), get_posts( $args ) );
	}

	/**
	 * A game by its name (any case), which is how a game on another site is matched.
	 *
	 * @param string $name Name.
	 * @return array<string, mixed>|null
	 */
	public static function find_by_name( string $name ): ?array {
		$name = trim( $name );
		if ( '' === $name ) {
			return null;
		}
		foreach ( self::search( $name, 20 ) as $game ) {
			if ( 0 === strcasecmp( $game['name'], $name ) ) {
				return $game;
			}
		}

		return null;
	}

	/**
	 * A published game by its Steam app number (the Steam extension's way of matching a game to a page on this site).
	 *
	 * @since 1.15.0
	 *
	 * @param int $appid Steam app ID.
	 * @return array<string, mixed>|null
	 */
	public static function find_by_steam_appid( int $appid ): ?array {
		if ( $appid < 1 ) {
			return null;
		}
		$posts = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_key'               => self::META_STEAM_APP, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One exact lookup.
				'meta_value'             => (string) $appid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One exact lookup.
			)
		);

		return $posts ? self::present( $posts[0] ) : null;
	}

	/**
	 * How many games there are to choose from.
	 *
	 * @return int
	 */
	public static function count(): int {
		return (int) ( wp_count_posts( self::POST_TYPE )->publish ?? 0 );
	}

	/**
	 * The address of a game's page.
	 *
	 * @param int $id Game ID.
	 * @return string Empty when the game has no page.
	 */
	public static function url( int $id ): string {
		$game = self::get( $id );

		return $game ? (string) $game['url'] : '';
	}

	/**
	 * What a match is played with: its game, mode and map.
	 *
	 * @param int $match_id Match post ID.
	 * @return array{game: array<string, mixed>|null, mode: string, map: string}
	 */
	public static function for_match( int $match_id ): array {
		return array(
			'game' => self::get( (int) get_post_meta( $match_id, self::META_GAME, true ) ),
			'mode' => (string) get_post_meta( $match_id, self::META_MODE, true ),
			'map'  => (string) get_post_meta( $match_id, self::META_MAP, true ),
		);
	}

	/**
	 * Set a match's game, mode and map from words (a name from another site, say), keeping only what this site has.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param array<string, mixed> $choice   `game`, `mode`, `map` (names), each optional.
	 * @return array<string, string> What could not be matched, keyed `game`, `mode`, `map`.
	 */
	public static function apply_to_match( int $match_id, array $choice ): array {
		$missed = array();
		$game   = null;
		if ( ! empty( $choice['game'] ) ) {
			$game = self::find_by_name( (string) $choice['game'] );
			if ( $game ) {
				update_post_meta( $match_id, self::META_GAME, $game['id'] );
			} else {
				$missed['game'] = (string) $choice['game'];
			}
		}
		$game = $game ?? self::for_match( $match_id )['game'];
		foreach (
			array(
				'mode' => 'modes',
				'map'  => 'maps',
			) as $key => $field
		) {
			if ( empty( $choice[ $key ] ) ) {
				continue;
			}
			$found = $game ? self::in_list( $game[ $field ], (string) $choice[ $key ] ) : '';
			if ( '' !== $found ) {
				update_post_meta( $match_id, 'mode' === $key ? self::META_MODE : self::META_MAP, $found );
			} else {
				$missed[ $key ] = (string) $choice[ $key ];
			}
		}

		return $missed;
	}

	/**
	 * The games a team plays.
	 *
	 * @param int  $team_id Team post ID.
	 * @param bool $only_public  Only games that have a page of their own.
	 * @return array<int, array<string, mixed>> Keyed by game ID, by name; a game since removed is left out.
	 */
	public static function for_team( int $team_id, bool $only_public = false ): array {
		return self::owned( array_map( 'intval', (array) get_post_meta( $team_id, self::TEAM_META, false ) ), $only_public );
	}

	/**
	 * The games a player plays.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $only_public  Only games that have a page of their own.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_player( int $user_id, bool $only_public = false ): array {
		return self::owned( array_map( 'intval', (array) get_user_meta( $user_id, self::PLAYER_META, false ) ), $only_public );
	}

	/**
	 * Turn a list of IDs into games.
	 *
	 * @param int[] $ids    Game IDs.
	 * @param bool  $only_public Only games with a page.
	 * @return array<int, array<string, mixed>>
	 */
	private static function owned( array $ids, bool $only_public ): array {
		$out = array();
		foreach ( array_slice( array_unique( array_filter( $ids ) ), 0, self::MAX_OWN ) as $id ) {
			$game = self::get( (int) $id );
			if ( $game && ( ! $only_public || $game['public'] ) ) {
				$out[ $game['id'] ] = $game;
			}
		}
		uasort( $out, static fn( array $a, array $b ): int => strcasecmp( $a['name'], $b['name'] ) );

		return $out;
	}

	/**
	 * Add a game to a team or a player.
	 *
	 * @param string $kind `team` or `player`.
	 * @param int    $id   Team post ID or user ID.
	 * @param int    $game Game ID.
	 * @return array<int, array<string, mixed>>|WP_Error The games after the change.
	 */
	public static function add_own( string $kind, int $id, int $game ) {
		if ( null === self::get( $game ) ) {
			return new WP_Error( 'unknown_game', __( 'That game does not exist.', 'clanbite' ), array( 'status' => 404 ) );
		}
		$have = 'team' === $kind ? self::for_team( $id ) : self::for_player( $id );
		if ( isset( $have[ $game ] ) ) {
			return $have;
		}
		if ( count( $have ) >= self::MAX_OWN ) {
			/* translators: %d: most games. */
			return new WP_Error( 'too_many', sprintf( __( 'You can list up to %d games.', 'clanbite' ), self::MAX_OWN ), array( 'status' => 409 ) );
		}
		'team' === $kind ? add_post_meta( $id, self::TEAM_META, $game ) : add_user_meta( $id, self::PLAYER_META, $game );

		/**
		 * Fires after a team or a player added a game they play.
		 *
		 * @since 1.14.0
		 *
		 * @param string $kind `team` or `player`.
		 * @param int    $id   Team post ID or user ID.
		 * @param int    $game Game ID.
		 */
		do_action( 'clanbite_own_game_added', $kind, $id, $game );

		return 'team' === $kind ? self::for_team( $id ) : self::for_player( $id );
	}

	/**
	 * Take a game off a team or a player.
	 *
	 * @param string $kind `team` or `player`.
	 * @param int    $id   Team post ID or user ID.
	 * @param int    $game Game ID.
	 * @return array<int, array<string, mixed>> The games after the change.
	 */
	public static function remove_own( string $kind, int $id, int $game ): array {
		'team' === $kind ? delete_post_meta( $id, self::TEAM_META, $game ) : delete_user_meta( $id, self::PLAYER_META, $game );

		/**
		 * Fires after a team or a player took a game off the games they play.
		 *
		 * @since 1.14.0
		 *
		 * @param string $kind `team` or `player`.
		 * @param int    $id   Team post ID or user ID.
		 * @param int    $game Game ID.
		 */
		do_action( 'clanbite_own_game_removed', $kind, $id, $game );

		return 'team' === $kind ? self::for_team( $id ) : self::for_player( $id );
	}

	/**
	 * Forget a deleted game: teams, players and matches that used it.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function forget_game( $post_id ): void {
		global $wpdb;

		if ( self::POST_TYPE !== get_post_type( (int) $post_id ) ) {
			return;
		}
		$id = (int) $post_id;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Removing every reference to one game.
		$wpdb->delete(
			$wpdb->postmeta,
			array(
				'meta_key'   => self::TEAM_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A one-off clean-up of one value.
				'meta_value' => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A one-off clean-up of one value.
			)
		);
		$wpdb->delete(
			$wpdb->usermeta,
			array(
				'meta_key'   => self::PLAYER_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A one-off clean-up of one value.
				'meta_value' => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A one-off clean-up of one value.
			)
		);
		$wpdb->delete(
			$wpdb->postmeta,
			array(
				'meta_key'   => self::META_GAME, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A one-off clean-up of one value.
				'meta_value' => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A one-off clean-up of one value.
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Forget a deleted team's games, and a deleted player's.
	 *
	 * @param mixed $user_id User ID.
	 * @return void
	 */
	public function forget_player( $user_id ): void {
		delete_user_meta( (int) $user_id, self::PLAYER_META );
	}

	/**
	 * Whether a game has a page.
	 *
	 * @param int $id Game ID.
	 * @return bool
	 */
	public static function is_public( int $id ): bool {
		return (bool) get_post_meta( $id, self::META_PUBLIC, true );
	}

	/**
	 * A game with no page of its own answers 404, to everyone who cannot edit it.
	 *
	 * @return void
	 */
	public function hide_private_game(): void {
		if ( ! is_singular( self::POST_TYPE ) ) {
			return;
		}
		$id = (int) get_queried_object_id();
		if ( $id > 0 && ! self::is_public( $id ) && ! current_user_can( 'edit_post', $id ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/**
	 * The games list and feeds hold only games with a page of their own.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public function only_public_in_lists( $query ): void {
		if ( is_admin() || ! $query instanceof \WP_Query || ! $query->is_main_query() || ! $query->is_post_type_archive( self::POST_TYPE ) ) {
			return;
		}
		$query->set(
			'meta_query',
			array(
				array(
					'key'   => self::META_PUBLIC,
					'value' => '1',
				),
			)
		);
	}

	/**
	 * `GET /wp/v2/clanbite_game`: only games with a page, for anyone who cannot edit.
	 *
	 * @param mixed $args    Query arguments.
	 * @param mixed $request Request.
	 * @return array<string, mixed>
	 */
	public function rest_only_public( $args, $request = null ): array {
		unset( $request );
		$args = is_array( $args ) ? $args : array();
		if ( ! current_user_can( 'edit_clanbite_games' ) ) {
			// Games with a page are a small, flagged set: a meta query is the right tool here.
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small set of public games.
				array(
					'key'   => self::META_PUBLIC,
					'value' => '1',
				),
			);
		}

		return $args;
	}

	/**
	 * The site search of the REST API leaves out games with no page.
	 *
	 * @param mixed $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function rest_search_only_public( $args ): array {
		$args = is_array( $args ) ? $args : array();
		$type = (array) ( $args['post_type'] ?? array() );
		if ( in_array( self::POST_TYPE, $type, true ) && ! current_user_can( 'edit_clanbite_games' ) ) {
			$args['post_type'] = array_values( array_diff( $type, array( self::POST_TYPE ) ) );
		}

		return $args;
	}

	/**
	 * `GET /wp/v2/clanbite_game/{id}`: a game with no page is not found, for anyone who cannot edit it.
	 *
	 * @param mixed           $result  Result so far (null to carry on).
	 * @param WP_REST_Request $request Request.
	 * @param string          $route   Route pattern.
	 * @return mixed
	 */
	public function rest_guard_single( $result, $request, $route ) {
		if ( null !== $result || ! $request instanceof WP_REST_Request || 1 !== preg_match( '#^/wp/v2/' . self::POST_TYPE . '/\(\?P<id>#i', (string) $route ) ) {
			return $result;
		}
		$id = (int) ( $request->get_url_params()['id'] ?? 0 );
		if ( $id > 0 && WP_REST_Server::READABLE === $request->get_method() && ! self::is_public( $id ) && ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'clanbite' ), array( 'status' => 404 ) );
		}

		return $result;
	}

	/**
	 * The sitemap lists only games with a page.
	 *
	 * @param mixed  $args      Query arguments.
	 * @param string $post_type Post type.
	 * @return array<string, mixed>
	 */
	public function sitemap_only_public( $args, $post_type ): array {
		$args = is_array( $args ) ? $args : array();
		if ( self::POST_TYPE === $post_type ) {
			// Games with a page are a small, flagged set: a meta query is the right tool here.
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small set of public games.
				array(
					'key'   => self::META_PUBLIC,
					'value' => '1',
				),
			);
		}

		return $args;
	}

	/**
	 * Load the Game details panel in the editor of a game.
	 *
	 * @return void
	 */
	public function enqueue_game_editor(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$path   = clanbite()->path . 'build/clanbite-game-editor/index.asset.php';
		if ( ! $screen || self::POST_TYPE !== $screen->post_type || ! is_readable( $path ) ) {
			return;
		}
		$asset = include $path;
		wp_enqueue_script(
			'clanbite-game-editor',
			clanbite()->url . 'build/clanbite-game-editor/index.js',
			array_values( array_unique( array_merge( (array) ( $asset['dependencies'] ?? array() ), array( 'wp-plugins', 'wp-editor', 'wp-core-data' ) ) ) ),
			(string) ( $asset['version'] ?? '1.13.1' ),
			true
		);
		wp_set_script_translations( 'clanbite-game-editor', 'clanbite', clanbite()->path . 'languages' );
		wp_add_inline_script(
			'clanbite-game-editor',
			'window.clanbiteGameEditor = ' . wp_json_encode(
				array(
					'sports'      => function_exists( 'clanbite_get_sports' ) ? array_map( static fn( array $sport ): string => (string) $sport['label'], clanbite_get_sports() ) : array(),
					'sportGroups' => function_exists( 'clanbite_get_sport_groups' ) ? array_values(
						array_map(
							static fn( string $value, array $group ): array => array(
								'value'   => $value,
								'label'   => $group['label'],
								'options' => array_map(
									static fn( string $slug, string $label ): array => array(
										'value' => $slug,
										'label' => $label,
									),
									array_keys( $group['options'] ),
									$group['options']
								),
							),
							array_keys( clanbite_get_sport_groups() ),
							clanbite_get_sport_groups()
						)
					) : array(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * A classic theme without its own game template uses Clanbite's.
	 *
	 * @param mixed $template Template path so far.
	 * @return string
	 */
	public function classic_single( $template ): string {
		return $this->classic( (string) $template, 'single-clanbite_game', is_singular( self::POST_TYPE ) );
	}

	/**
	 * A classic theme without its own games archive uses Clanbite's.
	 *
	 * @param mixed $template Template path so far.
	 * @return string
	 */
	public function classic_archive( $template ): string {
		return $this->classic( (string) $template, 'archive-clanbite_game', is_post_type_archive( self::POST_TYPE ) );
	}

	/**
	 * Pick the plugin's classic template, unless a block theme is drawing the page or the theme has its own file.
	 *
	 * @param string $template Template so far.
	 * @param string $name     Template name.
	 * @param bool   $matches  Whether this request is for it.
	 * @return string
	 */
	private function classic( string $template, string $name, bool $matches ): string {
		if ( ! $matches || str_ends_with( $template, 'template-canvas.php' ) || str_starts_with( $template, get_stylesheet_directory() ) || str_starts_with( $template, get_template_directory() ) ) {
			return $template;
		}

		return clanbite()->path . 'templates/games/' . $name . '.php';
	}

	/**
	 * Words the site owner can change.
	 *
	 * @return void
	 */
	private static function register_messages(): void {
		foreach (
			array(
				'game_request.new'      => array( __( 'Game request: sent to the site owner', 'clanbite' ), '{team} asked for a new {kind}: {name}' ),
				'game_request.approved' => array( __( 'Game request: approved', 'clanbite' ), 'Your request for {name} was approved' ),
				'game_request.declined' => array( __( 'Game request: declined', 'clanbite' ), 'Your request for {name} was declined' ),
			) as $key => $item
		) {
			clanbite_register_message(
				$key,
				array(
					'group'        => 'teams',
					'label'        => $item[0],
					'default'      => $item[1],
					'placeholders' => array(
						'team' => __( 'The requesting team.', 'clanbite' ),
						'kind' => __( 'game, game mode or map.', 'clanbite' ),
						'name' => __( 'What was asked for.', 'clanbite' ),
					),
				)
			);
		}
	}

	/**
	 * A notification type for requests.
	 *
	 * @param mixed $types Types.
	 * @return array<string, mixed>
	 */
	public function notification_types( $types ): array {
		$types                 = is_array( $types ) ? $types : array();
		$types['game_request'] = array(
			'label' => __( 'Game request', 'clanbite' ),
			'icon'  => 'games',
		);

		return $types;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- No custom tables here; options only.

	/**
	 * Read, change and save the requests one request at a time.
	 *
	 * @param callable $work Gets the saved array; returns `array( $new, $result )` or a WP_Error.
	 * @return mixed
	 */
	private static function change( callable $work ) {
		global $wpdb;

		$lock = 'cb_games_' . substr( md5( $wpdb->prefix . self::REQUEST_OPTION ), 0, 10 );
		if ( ! clanbite_lock_acquire( $lock, 5 ) ) {
			return new WP_Error( 'busy', __( 'Try again in a moment.', 'clanbite' ), array( 'status' => 409 ) );
		}
		try {
			wp_cache_delete( self::REQUEST_OPTION, 'options' );
			$saved = get_option( self::REQUEST_OPTION, array() );
			$done  = $work( is_array( $saved ) ? $saved : array() );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			update_option( self::REQUEST_OPTION, $done[0], false );

			return $done[1];
		} finally {
			clanbite_lock_release( $lock );
		}
	}

	// phpcs:enable WordPress.DB.DirectDatabaseQuery

	/**
	 * Every request, newest first.
	 *
	 * @param string $status Only this status (`pending`, `approved`, `declined`), or empty for all.
	 * @param int    $team   Only this team (0 for all).
	 * @return array<int, array<string, mixed>>
	 */
	public static function requests( string $status = '', int $team = 0 ): array {
		$saved = get_option( self::REQUEST_OPTION, array() );
		$list  = array_filter(
			is_array( $saved ) ? $saved : array(),
			static fn( $row ): bool => is_array( $row ) && ( '' === $status || $row['status'] === $status ) && ( 0 === $team || (int) $row['team_id'] === $team )
		);
		usort( $list, static fn( array $a, array $b ): int => (int) $b['id'] <=> (int) $a['id'] );

		return array_values( $list );
	}

	/**
	 * A captain (or a player, with `$team_id` 0) asks for a new game, mode or map.
	 *
	 * @param int                  $team_id Team the captain speaks for, or 0 for a player.
	 * @param int                  $user_id The person.
	 * @param array<string, mixed> $input   `kind` (`game`, `mode` or `map`), `name`, `game` (game ID, for a mode or map) and `note`.
	 * @return array<string, mixed>|WP_Error The request.
	 */
	public static function request( int $team_id, int $user_id, array $input ) {
		$kind = (string) ( $input['kind'] ?? '' );
		$name = mb_substr( sanitize_text_field( (string) ( $input['name'] ?? '' ) ), 0, 80 );
		$note = mb_substr( sanitize_textarea_field( (string) ( $input['note'] ?? '' ) ), 0, 300 );
		$game = (int) ( $input['game'] ?? 0 );
		if ( ! in_array( $kind, array( 'game', 'mode', 'map' ), true ) || '' === $name ) {
			return new WP_Error( 'bad_request', __( 'Say what you would like added.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$for = 'game' === $kind ? null : self::get( $game );
		if ( 'game' !== $kind && ! $for ) {
			return new WP_Error( 'bad_game', __( 'Choose which game it is for.', 'clanbite' ), array( 'status' => 400 ) );
		}
		// Asking for something already there is answered at once.
		$have = 'game' === $kind ? null !== self::find_by_name( $name ) : '' !== self::in_list( (array) $for[ 'mode' === $kind ? 'modes' : 'maps' ], $name );
		if ( $have ) {
			return new WP_Error( 'exists', __( 'That is already available.', 'clanbite' ), array( 'status' => 409 ) );
		}

		return self::change(
			static function ( array $all ) use ( $team_id, $user_id, $kind, $name, $note, $game ) {
				$pending = array_filter( $all, static fn( $row ): bool => 'pending' === $row['status'] && (int) $row['user_id'] === $user_id );
				if ( count( $pending ) >= self::MAX_PENDING ) {
					return new WP_Error( 'too_many', __( 'You already have several requests waiting. Wait for an answer first.', 'clanbite' ), array( 'status' => 429 ) );
				}
				foreach ( $all as $row ) {
					if ( 'pending' === $row['status'] && $row['kind'] === $kind && 0 === strcasecmp( $row['name'], $name ) && ( 'game' === $kind ? 0 : $game ) === (int) $row['game'] ) {
						return new WP_Error( 'duplicate', __( 'That has already been requested.', 'clanbite' ), array( 'status' => 409 ) );
					}
				}
				$taken      = array_map( static fn( $row ): int => (int) $row['id'], $all );
				$id         = 1 + ( array() === $taken ? 0 : max( $taken ) );
				$entry      = array(
					'id'      => $id,
					'kind'    => $kind,
					'game'    => 'game' === $kind ? 0 : $game,
					'name'    => $name,
					'note'    => $note,
					'team_id' => $team_id,
					'user_id' => $user_id,
					'status'  => 'pending',
					'created' => time(),
				);
				$all[ $id ] = $entry;
				// Keep the list from growing for ever: the oldest answered requests go first.
				if ( count( $all ) > self::MAX_REQUESTS ) {
					foreach ( $all as $key => $row ) {
						if ( 'pending' !== $row['status'] ) {
							unset( $all[ $key ] );
							break;
						}
					}
				}

				return array( $all, $entry );
			}
		);
	}

	/**
	 * Approve or decline a request.
	 *
	 * @param int    $id      Request ID.
	 * @param bool   $approve Whether to add what was asked for.
	 * @param string $note    A note to the person.
	 * @param int    $user_id Who decided.
	 * @return array<string, mixed>|WP_Error The request after the decision.
	 */
	public static function decide( int $id, bool $approve, string $note, int $user_id ) {
		$request = self::change(
			static function ( array $all ) use ( $id, $approve, $note, $user_id ) {
				if ( ! isset( $all[ $id ] ) || 'pending' !== $all[ $id ]['status'] ) {
					return new WP_Error( 'not_found', __( 'That request is not waiting for an answer.', 'clanbite' ), array( 'status' => 404 ) );
				}
				if ( $approve ) {
					$added = self::add_requested( $all[ $id ] );
					if ( is_wp_error( $added ) ) {
						return $added;
					}
				}
				$all[ $id ]['status']  = $approve ? 'approved' : 'declined';
				$all[ $id ]['note_by'] = mb_substr( sanitize_textarea_field( $note ), 0, 300 );
				$all[ $id ]['by']      = $user_id;
				$all[ $id ]['decided'] = time();

				return array( $all, $all[ $id ] );
			}
		);
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		self::tell_requester( $request );

		/**
		 * Fires after the site owner answered a request for a game, mode or map.
		 *
		 * @since 1.14.0
		 *
		 * @param array<string, mixed> $request The request, with its new `status`.
		 */
		do_action( 'clanbite_game_request_decided', $request );

		return $request;
	}

	/**
	 * Add what a request asked for.
	 *
	 * @param array<string, mixed> $row Request.
	 * @return true|WP_Error
	 */
	private static function add_requested( array $row ) {
		if ( 'game' === $row['kind'] ) {
			if ( null !== self::find_by_name( (string) $row['name'] ) ) {
				return true;
			}
			$made = wp_insert_post(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => (string) $row['name'],
				),
				true
			);

			return is_wp_error( $made ) ? $made : true;
		}
		$game = self::get( (int) $row['game'] );
		if ( ! $game ) {
			return new WP_Error( 'bad_game', __( 'That game no longer exists.', 'clanbite' ), array( 'status' => 409 ) );
		}
		$field = 'mode' === $row['kind'] ? 'modes' : 'maps';
		update_post_meta( $game['id'], 'mode' === $row['kind'] ? self::META_MODES : self::META_MAPS, self::clean_list( array_merge( $game[ $field ], array( $row['name'] ) ) ) );

		return true;
	}

	/**
	 * Tell the person what the owner decided.
	 *
	 * @param array<string, mixed> $request Request.
	 * @return void
	 */
	private static function tell_requester( array $request ): void {
		if ( ! function_exists( 'clanbite_notify' ) || ! clanbite_notifications_extension_active() || (int) $request['user_id'] < 1 ) {
			return;
		}
		clanbite_notify(
			(int) $request['user_id'],
			'game_request',
			clanbite_get_message( 'approved' === $request['status'] ? 'game_request.approved' : 'game_request.declined', array( 'name' => $request['name'] ) ),
			array(
				'message'     => (string) ( $request['note_by'] ?? '' ),
				'object_type' => 'game_request',
				'object_id'   => (int) $request['id'],
				'dedupe'      => false,
			)
		);
	}

	/**
	 * Tell the site's administrators a request is waiting.
	 *
	 * @param array<string, mixed> $request Request.
	 * @return void
	 */
	private static function tell_admins( array $request ): void {
		if ( ! function_exists( 'clanbite_notify' ) || ! clanbite_notifications_extension_active() ) {
			return;
		}
		$labels = array(
			'game' => __( 'game', 'clanbite' ),
			'mode' => __( 'game mode', 'clanbite' ),
			'map'  => __( 'map', 'clanbite' ),
		);
		$who    = (int) $request['team_id'] > 0 ? get_the_title( (int) $request['team_id'] ) : clanbite_get_player_name( (int) $request['user_id'], array( 'context' => 'games' ) );
		foreach (
			get_users(
				array(
					'role'   => 'administrator',
					'fields' => 'ID',
					'number' => 10,
				)
			) as $admin
		) {
			clanbite_notify(
				(int) $admin,
				'game_request',
				clanbite_get_message(
					'game_request.new',
					array(
						'team' => $who,
						'kind' => $labels[ $request['kind'] ],
						'name' => $request['name'],
					)
				),
				array(
					'message'     => (string) $request['note'],
					'object_type' => 'game_request',
					'object_id'   => (int) $request['id'] + 1000000,
					'url'         => admin_url( 'admin.php?page=clanbite&tab=ext-clanbite_matches&view=games' ),
					'dedupe'      => false,
				)
			);
		}
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function routes(): void {
		$admin = static fn(): bool => current_user_can( (string) apply_filters( 'clanbite_admin_rest_manage_capability', 'manage_options' ) );
		register_rest_route(
			'clanbite/v1',
			'/games/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_search' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/admin/game-requests',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'admin_index' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/admin/game-requests/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'admin_decide' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/teams/(?P<team>\d+)/game-requests',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'team_index' ),
					'permission_callback' => array( $this, 'may_manage_team' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'team_request' ),
					'permission_callback' => array( $this, 'may_manage_team' ),
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/teams/(?P<team>\d+)/games',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'team_games' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'team_add' ),
					'permission_callback' => array( $this, 'may_manage_team' ),
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/teams/(?P<team>\d+)/games/(?P<game>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'team_remove' ),
				'permission_callback' => array( $this, 'may_manage_team' ),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/players/me/game-requests',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'player_request' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/players/me/games',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'player_games' ),
					'permission_callback' => static fn(): bool => is_user_logged_in(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'player_add' ),
					'permission_callback' => static fn(): bool => is_user_logged_in(),
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			'/players/me/games/(?P<game>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'player_remove' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
			)
		);
	}

	/**
	 * Search the games a person can choose.
	 *
	 * @param WP_REST_Request $request Request: `q` (what to find) and `limit`.
	 * @return \WP_REST_Response
	 */
	public function rest_search( WP_REST_Request $request ) {
		$include = array_slice( array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'include' ) ) ) ), 0, 50 );
		if ( array() !== $include ) {
			$found = array_values( array_filter( array_map( array( self::class, 'get' ), $include ) ) );
		} else {
			$found = self::search( mb_substr( sanitize_text_field( (string) $request->get_param( 'q' ) ), 0, 60 ), ( absint( $request->get_param( 'limit' ) ) > 0 ? absint( $request->get_param( 'limit' ) ) : 20 ) );
		}

		return rest_ensure_response(
			array(
				'games' => array_map(
					static fn( array $game ): array => array(
						'id'    => $game['id'],
						'name'  => $game['name'],
						'image' => self::image_url( $game, 'thumbnail' ),
						'modes' => $game['modes'],
						'maps'  => $game['maps'],
					),
					$found
				),
			)
		);
	}

	/**
	 * A game's logo or featured image.
	 *
	 * @since 1.14.0
	 *
	 * @param array<string, mixed>|int $game Game, or its ID.
	 * @param string                   $size Image size name.
	 * @return string The address, or an empty string when the game has no image.
	 */
	public static function image_url( $game, string $size = 'medium' ): string {
		$game = is_array( $game ) ? $game : (array) self::get( (int) $game );
		$id   = (int) ( $game['image'] ?? 0 );
		$url  = $id > 0 ? wp_get_attachment_image_url( $id, $size ) : '';

		return is_string( $url ) ? $url : '';
	}

	/**
	 * What is waiting, for the admin screen.
	 *
	 * @return \WP_REST_Response
	 */
	public function admin_index() {
		$rows = array_map(
			static fn( array $row ): array => $row + array(
				'team' => (int) $row['team_id'] > 0 ? wp_specialchars_decode( get_the_title( (int) $row['team_id'] ), ENT_QUOTES ) : (string) get_the_author_meta( 'display_name', (int) $row['user_id'] ),
				'for'  => (int) $row['game'] > 0 ? (string) ( self::get( (int) $row['game'] )['name'] ?? '' ) : '',
			),
			self::requests( 'pending' )
		);

		return rest_ensure_response(
			array(
				'requests' => $rows,
				'listUrl'  => admin_url( 'edit.php?post_type=' . self::POST_TYPE ),
				'newUrl'   => admin_url( 'post-new.php?post_type=' . self::POST_TYPE ),
			)
		);
	}

	/**
	 * Answer a request.
	 *
	 * @param WP_REST_Request $request Request: `approve` (bool) and `note`.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function admin_decide( WP_REST_Request $request ) {
		$body   = (array) $request->get_json_params();
		$result = self::decide( (int) $request->get_url_params()['id'], ! empty( $body['approve'] ), (string) ( $body['note'] ?? '' ), get_current_user_id() );

		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * Who may speak for a team: its captains.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function may_manage_team( WP_REST_Request $request ) {
		$team = (int) ( $request->get_url_params()['team'] ?? 0 );
		if ( ! is_user_logged_in() || ! function_exists( 'clanbite_teams_user_can_manage' ) || 'clanbite_team' !== get_post_type( $team ) || ! clanbite_teams_user_can_manage( $team ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Only the captains of this team can do that.', 'clanbite' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return true;
	}

	/**
	 * What a team has asked for.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function team_index( WP_REST_Request $request ) {
		return rest_ensure_response(
			array(
				'requests' => self::requests( '', (int) $request->get_url_params()['team'] ),
				'hasGames' => self::count() > 0,
			)
		);
	}

	/**
	 * Ask for a game, mode or map for a team.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function team_request( WP_REST_Request $request ) {
		return $this->ask( (int) $request->get_url_params()['team'], $request );
	}

	/**
	 * A player asks for a game, mode or map.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function player_request( WP_REST_Request $request ) {
		return $this->ask( 0, $request );
	}

	/**
	 * Store a request and tell the owner.
	 *
	 * @param int             $team    Team ID, or 0 for a player.
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	private function ask( int $team, WP_REST_Request $request ) {
		$result = self::request( $team, get_current_user_id(), (array) $request->get_json_params() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::tell_admins( $result );

		/**
		 * Fires after a captain or player asked for a game, mode or map.
		 *
		 * @since 1.14.0
		 *
		 * @param array<string, mixed> $request The request.
		 */
		do_action( 'clanbite_game_requested', $result );

		return rest_ensure_response( $result );
	}

	/**
	 * The games a team plays (public, for the team's own page).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function team_games( WP_REST_Request $request ) {
		return rest_ensure_response( array( 'games' => $this->light( self::for_team( (int) $request->get_url_params()['team'] ) ) ) );
	}

	/**
	 * Add a game to a team.
	 *
	 * @param WP_REST_Request $request Request: `game` (ID).
	 * @return \WP_REST_Response|WP_Error
	 */
	public function team_add( WP_REST_Request $request ) {
		$games = self::add_own( 'team', (int) $request->get_url_params()['team'], (int) ( (array) $request->get_json_params() )['game'] );

		return is_wp_error( $games ) ? $games : rest_ensure_response( array( 'games' => $this->light( $games ) ) );
	}

	/**
	 * Take a game off a team.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function team_remove( WP_REST_Request $request ) {
		$params = $request->get_url_params();

		return rest_ensure_response( array( 'games' => $this->light( self::remove_own( 'team', (int) $params['team'], (int) $params['game'] ) ) ) );
	}

	/**
	 * The signed-in player's games.
	 *
	 * @return \WP_REST_Response
	 */
	public function player_games() {
		return rest_ensure_response( array( 'games' => $this->light( self::for_player( get_current_user_id() ) ) ) );
	}

	/**
	 * Add a game to the signed-in player.
	 *
	 * @param WP_REST_Request $request Request: `game` (ID).
	 * @return \WP_REST_Response|WP_Error
	 */
	public function player_add( WP_REST_Request $request ) {
		$games = self::add_own( 'player', get_current_user_id(), (int) ( (array) $request->get_json_params() )['game'] );

		return is_wp_error( $games ) ? $games : rest_ensure_response( array( 'games' => $this->light( $games ) ) );
	}

	/**
	 * Take a game off the signed-in player.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function player_remove( WP_REST_Request $request ) {
		return rest_ensure_response( array( 'games' => $this->light( self::remove_own( 'player', get_current_user_id(), (int) $request->get_url_params()['game'] ) ) ) );
	}

	/**
	 * Games as a browser needs them.
	 *
	 * @param array<int, array<string, mixed>> $games Games.
	 * @return array<int, array<string, mixed>>
	 */
	private function light( array $games ): array {
		return array_values(
			array_map(
				static fn( array $game ): array => array(
					'id'    => $game['id'],
					'name'  => $game['name'],
					'image' => self::image_url( $game, 'thumbnail' ),
					'url'   => $game['url'],
				),
				$games
			)
		);
	}
}
