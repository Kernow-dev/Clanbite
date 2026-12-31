<?php
/**
 * Front-end SEO: document titles, robots, Open Graph, Twitter Card tags, and JSON-LD for Clanbite routes.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

/**
 * Registers head output for player profiles, team profiles, players directory, and public match pages.
 *
 * Extensions (for example Clanbite Forums) may attach additional filters and head callbacks.
 * Use {@see 'clanbite_seo_enabled'} to disable all core output, or granular filters below.
 *
 * Filters:
 * - `clanbite_seo_enabled` (bool) — master switch.
 * - `clanbite_seo_output_open_graph` (bool) — OG / Twitter meta tags.
 * - `clanbite_seo_output_json_ld` (bool) — JSON-LD script blocks.
 * - `clanbite_seo_output_site_graph` (bool) — WebSite + Organization on the home/front page when no major SEO plugin is detected.
 * - `clanbite_seo_player_graph` (array) — merge extra `@graph` nodes for player profiles.
 * - `clanbite_seo_team_graph` (array) — merge extra `@graph` nodes for team profiles.
 * - `clanbite_seo_match_graph` (array) — merge extra `@graph` nodes for single matches.
 * - `clanbite_seo_group_graph` (array) — merge extra `@graph` nodes for Social Kit `clanbite_group` singular views.
 */
final class Front_Seo {

	/**
	 * Sequence for unique JSON-LD `<script>` element ids when multiple graphs print on one response.
	 *
	 * @var int
	 */
	private static int $json_ld_sequence = 0;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( wp_installing() ) {
			return;
		}

		// Priority 0, before every SEO plugin prints its head (they use 1), so their schema graphs can take Clanbite's nodes (see Schema).
		add_action( 'wp_head', array( self::class, 'output_head' ), 0 );
		add_filter( 'document_title_parts', array( self::class, 'filter_document_title_parts' ), 15, 1 );
		// SEO plugins write their own titles ("Name, Author at Site" for a profile), so player pages are set after theirs.
		add_filter( 'pre_get_document_title', array( self::class, 'filter_player_full_title' ), 100 );
		foreach ( array( 'wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title', 'rank_math/frontend/title', 'rank_math/opengraph/facebook/title', 'rank_math/opengraph/twitter/title', 'aioseo_title', 'the_seo_framework_title_from_generation' ) as $hook ) {
			add_filter( $hook, array( self::class, 'filter_player_full_title' ), 100 );
		}
		Seo_Bridge::robots( array( self::class, 'filter_wp_robots' ) );

		// Yoast SEO has no picture for an author archive, so there is nothing for the picture filter below to replace: give it the player's.
		add_filter(
			'wpseo_add_opengraph_images',
			static function ( $container ) {
				$player_id = self::viewed_player_id();
				$image     = $player_id > 0 ? self::player_preview( $player_id )['image'] : '';
				if ( '' !== $image && is_object( $container ) && method_exists( $container, 'add_image_by_url' ) ) {
					$container->add_image_by_url( $image );
				}

				return $container;
			}
		);

		// Yoast SEO, Rank Math and All in One SEO describe a player's page as the author archive it is shown by: give them the player's own
		// description, address and picture (the title is handled above).
		foreach ( array(
			'description'    => 'description',
			'og_description' => 'description',
			'og_url'         => 'url',
			'og_image'       => 'image',
		) as $field => $key ) {
			clanbite_seo_filter(
				$field,
				static function ( $value ) use ( $key ) {
					$player_id = self::viewed_player_id();
					if ( $player_id < 1 ) {
						return $value;
					}
					$ours = self::player_preview( $player_id )[ $key ];

					return '' !== $ours ? $ours : $value;
				}
			);
		}
	}

	/**
	 * Whether core Clanbite SEO runs on this request.
	 *
	 * @return bool
	 */
	private static function is_request_supported(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_is_json_request() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		if ( is_feed() || is_embed() ) {
			return false;
		}

		/**
		 * Master switch for Clanbite front SEO (titles, robots, OG, JSON-LD).
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'clanbite_seo_enabled', true );
	}

	/**
	 * Output open graph.
	 *
	 * @return bool
	 */
	private static function output_open_graph(): bool {
		/**
		 * Whether to print Open Graph and Twitter Card meta tags.
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'clanbite_seo_output_open_graph', true );
	}

	/**
	 * Output json ld.
	 *
	 * @return bool
	 */
	private static function output_json_ld(): bool {
		/**
		 * Whether to print JSON-LD script tags.
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'clanbite_seo_output_json_ld', true );
	}

	/**
	 * Major seo plugin active.
	 *
	 * @return bool
	 */
	private static function major_seo_plugin_active(): bool {
		return Schema::seo_plugin_active();
	}

	/**
	 * Filter wp robots.
	 *
	 * @param array<string, string> $robots Robots directives.
	 * @return array<string, string>
	 */
	public static function filter_wp_robots( array $robots ): array {
		if ( ! self::is_request_supported() ) {
			return $robots;
		}

		if ( (int) get_query_var( 'players_settings' ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}

		if ( function_exists( 'clanbite_team_profile_route_current_slug' ) && 'settings' === clanbite_team_profile_route_current_slug() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}

		return $robots;
	}

	/**
	 * The whole title of a player's page, for example "BettyBlue, Player on My Clan", or with the site's own word for a player.
	 *
	 * A subpage starts with its name: "Events: BettyBlue, Player on My Clan".
	 *
	 * @since 1.11.0
	 *
	 * @param int $player_id Player.
	 * @return string Plain text; empty when the player does not exist.
	 */
	public static function player_page_title( int $player_id ): string {
		$user = get_userdata( $player_id );
		if ( ! $user instanceof \WP_User ) {
			return '';
		}

		$title = sprintf(
			/* translators: 1: player name, 2: the word for a player, 3: site name. */
			__( '%1$s, %2$s on %3$s', 'clanbite' ),
			clanbite_get_player_name( $user, array( 'context' => 'seo' ) ),
			// The site's own word is used here when one is set.
			__( 'Player', 'clanbite' ),
			wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES )
		);
		$section = self::player_subpage_title_fragment( $player_id );
		if ( '' !== $section ) {
			/* translators: 1: page name such as Events, 2: the player page title. */
			$title = sprintf( __( '%1$s: %2$s', 'clanbite' ), $section, $title );
		}

		/**
		 * Filters the title of a player's page, as used for the browser tab and shared links.
		 *
		 * @since 1.11.0
		 *
		 * @param string $title     Title.
		 * @param int    $player_id Player.
		 */
		return (string) apply_filters( 'clanbite_player_page_title', $title, $player_id );
	}

	/**
	 * Use the player page title in place of the one WordPress or an SEO plugin made.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $title Title so far.
	 * @return mixed
	 */
	public static function filter_player_full_title( $title ) {
		$player_id = self::viewed_player_id();
		if ( $player_id < 1 ) {
			return $title;
		}
		$ours = self::player_page_title( $player_id );

		return '' !== $ours ? $ours : $title;
	}

	/**
	 * The player whose public page is being viewed (not account settings).
	 *
	 * @return int 0 on any other request.
	 */
	private static function viewed_player_id(): int {
		if ( ! self::is_request_supported() || ! did_action( 'wp' ) || (int) get_query_var( 'players_settings' ) || (int) get_query_var( 'clanbite_players_directory' ) ) {
			return 0;
		}
		if ( ! get_queried_object() instanceof \WP_User || ! function_exists( 'clanbite_player_profile_context_user_id' ) ) {
			return 0;
		}

		return (int) clanbite_player_profile_context_user_id();
	}

	/**
	 * Filter document title parts.
	 *
	 * @param array<string, string> $title Document title parts.
	 * @return array<string, string>
	 */
	public static function filter_document_title_parts( array $title ): array {
		if ( ! self::is_request_supported() ) {
			return $title;
		}

		if ( (int) get_query_var( 'clanbite_players_directory' ) ) {
			$title['title'] = __( 'Players', 'clanbite' );
			return $title;
		}

		$player_id = function_exists( 'clanbite_player_profile_context_user_id' ) ? (int) clanbite_player_profile_context_user_id() : 0;
		if ( $player_id > 0 && ! (int) get_query_var( 'players_settings' ) && get_queried_object() instanceof \WP_User ) {
			$user  = get_queried_object();
			$label = self::player_subpage_title_fragment( $player_id );
			$base  = clanbite_get_player_name( $user, array( 'context' => 'seo' ) );
			if ( '' !== $label ) {
				$base = $label . ' &mdash; ' . $base;
			}
			$title['title'] = $base;
			return $title;
		}

		$team_id = function_exists( 'clanbite_team_profile_context_team_id' ) ? (int) clanbite_team_profile_context_team_id() : 0;
		if ( $team_id > 0 ) {
			$post = get_post( $team_id );
			if ( $post instanceof \WP_Post && 'clanbite_team' === $post->post_type ) {
				$base = get_the_title( $post );
				$sub  = function_exists( 'clanbite_team_profile_route_current_slug' ) ? clanbite_team_profile_route_current_slug() : '';
				if ( 'events' === $sub ) {
					$base = __( 'Events', 'clanbite' ) . ' &mdash; ' . $base;
				}
				$title['title'] = $base;
			}
			return $title;
		}

		if ( is_singular( 'clanbite_group' ) ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$base = get_the_title( $post );
				$sub  = sanitize_key( (string) get_query_var( 'clanbite_group_subpage' ) );
				if ( '' !== $sub && function_exists( 'clanbite_social_kit_get_group_subpages' ) ) {
					$subs = clanbite_social_kit_get_group_subpages();
					if ( isset( $subs[ $sub ] ) && is_array( $subs[ $sub ] ) && isset( $subs[ $sub ]['label'] ) ) {
						$base = (string) $subs[ $sub ]['label'] . ' &mdash; ' . $base;
					}
				}
				$title['title'] = $base;
			}
			return $title;
		}

		return $title;
	}

	/**
	 * Player subpage title fragment.
	 *
	 * @param int $player_id Profile owner user ID.
	 * @return string Fragment or empty when on main profile.
	 */
	private static function player_subpage_title_fragment( int $player_id ): string {
		$slug = function_exists( 'clanbite_player_profile_route_current_slug' ) ? clanbite_player_profile_route_current_slug() : '';
		if ( '' === $slug ) {
			return '';
		}

		$cfg = function_exists( 'clanbite_get_profile_subpage' ) ? clanbite_get_profile_subpage( 'player', $slug ) : null;
		if ( is_array( $cfg ) && isset( $cfg['label'] ) && '' !== (string) $cfg['label'] ) {
			return (string) $cfg['label'];
		}

		return ucwords( str_replace( '-', ' ', $slug ) );
	}

	/**
	 * Output head.
	 *
	 * @return void
	 */
	public static function output_head(): void {
		if ( ! self::is_request_supported() ) {
			return;
		}

		if ( (int) get_query_var( 'clanbite_players_directory' ) ) {
			self::print_players_directory_seo();
			return;
		}

		if ( (int) get_query_var( 'players_settings' ) ) {
			return;
		}

		$player_id = function_exists( 'clanbite_player_profile_context_user_id' ) ? (int) clanbite_player_profile_context_user_id() : 0;
		if ( $player_id > 0 && get_queried_object() instanceof \WP_User ) {
			self::print_player_seo( $player_id );
			return;
		}

		$team_id = function_exists( 'clanbite_team_profile_context_team_id' ) ? (int) clanbite_team_profile_context_team_id() : 0;
		if ( $team_id > 0 ) {
			$post = get_post( $team_id );
			if ( $post instanceof \WP_Post && 'clanbite_team' === $post->post_type ) {
				if ( 'settings' === ( function_exists( 'clanbite_team_profile_route_current_slug' ) ? clanbite_team_profile_route_current_slug() : '' ) ) {
					return;
				}
				self::print_team_seo( $post );
			}
			return;
		}

		if ( is_post_type_archive( array( 'clanbite_team', 'clanbite_match' ) ) ) {
			self::print_archive_seo();
			return;
		}

		if ( is_singular( 'clanbite_match' ) ) {
			self::print_match_seo();
			return;
		}

		if ( is_singular( 'clanbite_group' ) ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				self::print_group_seo( $post );
			}
		}
	}

	/**
	 * Print players directory seo.
	 *
	 * @return void
	 */
	private static function print_players_directory_seo(): void {
		$url = clanbite_players_url();

		if ( self::output_open_graph() ) {
			$title = __( 'Players', 'clanbite' ) . ' &mdash; ' . get_bloginfo( 'name', 'display' );
			self::print_og_and_twitter( $title, __( 'Member directory', 'clanbite' ), $url, 'website', '' );
		}

		if ( self::output_json_ld() ) {
			$graph = array(
				array(
					'@type'       => 'CollectionPage',
					'@id'         => trailingslashit( $url ) . '#webpage',
					'url'         => $url,
					'name'        => __( 'Players', 'clanbite' ),
					'description' => __( 'Community member profiles.', 'clanbite' ),
					'isPartOf'    => array( '@id' => trailingslashit( home_url( '/' ) ) . '#website' ),
				),
			);
			$graph = array_merge( $graph, self::trail_nodes( $url, __( 'Players', 'clanbite' ), '', '' ) );
			self::print_json_ld_script(
				array(
					'@context' => 'https://schema.org',
					'@graph'   => self::strip_nulls_deep( $graph ),
				)
			);
		}
	}

	/**
	 * The teams and matches lists: a title, a description and the social cards.
	 *
	 * Without a description a search result shows whatever text it finds first on the page, and Lighthouse flags the page.
	 *
	 * @return void
	 */
	private static function print_archive_seo(): void {
		$type = (string) get_query_var( 'post_type' );
		$url  = (string) get_post_type_archive_link( $type );
		if ( '' === $url ) {
			return;
		}
		$object = get_queried_object();
		$label  = $object instanceof \WP_Post_Type ? (string) $object->labels->name : '';
		$site   = get_bloginfo( 'name', 'display' );
		if ( 'clanbite_team' === $type ) {
			/* translators: %s: site name. */
			$description = sprintf( __( 'The teams of %s: who they are, who plays for them and how they are doing.', 'clanbite' ), $site );
		} else {
			/* translators: %s: site name. */
			$description = sprintf( __( 'Matches played and coming up at %s: scores, opponents and dates.', 'clanbite' ), $site );
		}

		/**
		 * Filters the description printed for the teams and matches lists.
		 *
		 * @since 1.11.0
		 *
		 * @param string $description Meta description.
		 * @param string $type        `clanbite_team` or `clanbite_match`.
		 */
		$description = self::trim_description( (string) apply_filters( 'clanbite_seo_archive_description', $description, $type ) );

		if ( self::output_open_graph() ) {
			self::print_og_and_twitter( $label . ' &mdash; ' . $site, $description, $url, 'website', '' );
		}

		if ( self::output_json_ld() ) {
			Schema::add(
				clanbite_schema_page_nodes(
					array(
						'url'         => $url,
						'name'        => $label,
						'description' => $description,
						'type'        => 'CollectionPage',
						'trail'       => array(
							array( $site, home_url( '/' ) ),
							array( $label, $url ),
						),
					)
				)
			);
		}
	}

	/**
	 * What a player's profile is described by in a link preview and in search results: the bio (else the tagline) and the cover (else the avatar).
	 *
	 * @param int $user_id Player.
	 * @return array{description: string, image: string, url: string}
	 */
	private static function player_preview( int $user_id ): array {
		static $cache = array();
		if ( isset( $cache[ $user_id ] ) ) {
			return $cache[ $user_id ];
		}
		$description = '';
		if ( function_exists( 'clanbite_players_get_display_bio' ) ) {
			$description = wp_strip_all_tags( (string) clanbite_players_get_display_bio( $user_id, true ) );
		}
		if ( '' === $description && function_exists( 'clanbite_players_get_display_tagline' ) ) {
			$description = wp_strip_all_tags( (string) clanbite_players_get_display_tagline( $user_id, true ) );
		}
		$image = '';
		if ( function_exists( 'clanbite_players_get_display_cover' ) ) {
			$image = (string) clanbite_players_get_display_cover( $user_id, true );
		}
		if ( '' === $image && function_exists( 'clanbite_players_get_display_avatar' ) ) {
			$image = (string) clanbite_players_get_display_avatar( $user_id, true, '', 'clanbite_seo', 'large' );
		}
		$description = self::trim_description( $description );
		if ( '' === $description ) {
			// A profile with no bio or tagline still gets a sentence in the preview, as every other shared page does.
			/* translators: 1: Title of the player's page, 2: Site name. */
			$description = sprintf( __( '%1$s on %2$s.', 'clanbite' ), self::player_page_title( $user_id ), wp_strip_all_tags( (string) get_bloginfo( 'name', 'display' ) ) );
		}
		$cache[ $user_id ] = array(
			'description' => $description,
			'image'       => $image,
			'url'         => (string) get_author_posts_url( $user_id ),
		);

		return $cache[ $user_id ];
	}

	/**
	 * Print player seo.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	private static function print_player_seo( int $user_id ): void {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return;
		}

		$preview     = self::player_preview( $user_id );
		$url         = $preview['url'];
		$display     = clanbite_get_player_name( $user, array( 'context' => 'seo' ) );
		$description = $preview['description'];
		$image       = $preview['image'];

		if ( self::output_open_graph() ) {
			self::print_og_and_twitter( self::player_page_title( $user_id ), $description, $url, 'profile', $image, true );
		}

		if ( ! self::output_json_ld() ) {
			return;
		}

		$same_as = self::collect_player_same_as( $user_id );

		$person = array(
			'@type'       => 'Person',
			'@id'         => trailingslashit( $url ) . '#person',
			'name'        => $display,
			'url'         => $url,
			'description' => '' !== $description ? $description : null,
			'image'       => '' !== $image ? $image : null,
			'sameAs'      => ! empty( $same_as ) ? array_values( $same_as ) : null,
		);

		$profile_page = array(
			'@type'       => 'ProfilePage',
			'@id'         => trailingslashit( $url ) . '#profile',
			'url'         => $url,
			'name'        => $display,
			'description' => '' !== $description ? $description : null,
			'isPartOf'    => array( '@id' => trailingslashit( home_url( '/' ) ) . '#website' ),
			'mainEntity'  => array( '@id' => trailingslashit( $url ) . '#person' ),
		);

		$webpage = array(
			'@type'              => 'WebPage',
			'@id'                => trailingslashit( $url ) . '#webpage',
			'url'                => $url,
			'name'               => $display,
			'isPartOf'           => array( '@id' => trailingslashit( home_url( '/' ) ) . '#website' ),
			'about'              => array( '@id' => trailingslashit( $url ) . '#person' ),
			'primaryImageOfPage' => '' !== $image ? array(
				'@type' => 'ImageObject',
				'url'   => $image,
			) : null,
		);

		$graph = array_merge( array( $webpage, $profile_page, $person ), self::trail_nodes( $url, $display, __( 'Players', 'clanbite' ), clanbite_players_url() ) );

		/**
		 * Extra JSON-LD @graph nodes for a player profile (merged after core nodes).
		 *
		 * @param array<int, array<string, mixed>> $extra_graph Nodes.
		 * @param int                               $user_id     User ID.
		 */
		$extra = (array) apply_filters( 'clanbite_seo_player_graph', array(), $user_id );
		if ( ! empty( $extra ) ) {
			$graph = array_merge( $graph, $extra );
		}

		self::print_json_ld_script(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => self::strip_nulls_deep( $graph ),
			)
		);
	}

	/**
	 * Collect player same as.
	 *
	 * @param int $user_id User ID.
	 * @return list<string>
	 */
	private static function collect_player_same_as( int $user_id ): array {
		$out = array();
		if ( ! function_exists( 'clanbite_players_get_social_profile_field_definitions' )
			|| ! function_exists( 'clanbite_players_get_social_profile_link_url' ) ) {
			return $out;
		}

		foreach ( array_keys( clanbite_players_get_social_profile_field_definitions() ) as $slug ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' === $slug ) {
				continue;
			}
			$link = clanbite_players_get_social_profile_link_url( $slug, $user_id );
			$link = esc_url_raw( $link );
			if ( '' !== $link && str_starts_with( $link, 'http' ) ) {
				$out[] = $link;
			}
		}

		$website = '';
		if ( function_exists( 'clanbite_players_get_display_website' ) ) {
			$website = esc_url_raw( (string) clanbite_players_get_display_website( $user_id, true ) );
		}
		if ( '' !== $website && str_starts_with( $website, 'http' ) ) {
			$out[] = $website;
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Print team seo.
	 *
	 * @param \WP_Post $post Team post.
	 * @return void
	 */
	private static function print_team_seo( \WP_Post $post ): void {
		$url         = get_permalink( $post );
		$title       = get_the_title( $post );
		$description = self::trim_description( wp_strip_all_tags( get_the_excerpt( $post ) ) );
		if ( '' === $description ) {
			$description = self::trim_description( wp_strip_all_tags( (string) $post->post_content ) );
		}

		$image = '';
		$cover = (int) get_post_meta( $post->ID, 'clanbite_team_cover_id', true );
		if ( $cover > 0 ) {
			$image = (string) wp_get_attachment_image_url( $cover, 'large' );
		}
		if ( '' === $image && has_post_thumbnail( $post ) ) {
			$image = (string) get_the_post_thumbnail_url( $post, 'large' );
		}
		if ( '' === $image ) {
			$avatar = (int) get_post_meta( $post->ID, 'clanbite_team_avatar_id', true );
			if ( $avatar > 0 ) {
				$image = (string) wp_get_attachment_image_url( $avatar, 'large' );
			}
		}

		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}

		if ( self::output_open_graph() ) {
			self::print_og_and_twitter( $title, $description, $url, 'article', $image );
		}

		if ( ! self::output_json_ld() ) {
			return;
		}

		$team_node = array(
			'@type'       => 'SportsTeam',
			'@id'         => trailingslashit( $url ) . '#team',
			'name'        => $title,
			'url'         => $url,
			'description' => '' !== $description ? $description : null,
			'image'       => '' !== $image ? $image : null,
		);

		$webpage = array(
			'@type'              => 'WebPage',
			'@id'                => trailingslashit( $url ) . '#webpage',
			'url'                => $url,
			'name'               => $title,
			'isPartOf'           => array( '@id' => trailingslashit( home_url( '/' ) ) . '#website' ),
			'about'              => array( '@id' => trailingslashit( $url ) . '#team' ),
			'primaryImageOfPage' => '' !== $image ? array(
				'@type' => 'ImageObject',
				'url'   => $image,
			) : null,
		);

		$graph = array_merge( array( $webpage, $team_node ), self::trail_nodes( $url, $title, __( 'Teams', 'clanbite' ), clanbite_teams_url() ) );

		/**
		 * Extra JSON-LD @graph nodes for a team profile.
		 *
		 * @param array<int, array<string, mixed>> $extra_graph Nodes.
		 * @param int                                 $team_id     Team post ID.
		 */
		$extra = (array) apply_filters( 'clanbite_seo_team_graph', array(), (int) $post->ID );
		if ( ! empty( $extra ) ) {
			$graph = array_merge( $graph, $extra );
		}

		self::print_json_ld_script(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => self::strip_nulls_deep( $graph ),
			)
		);
	}

	/**
	 * Print group seo.
	 *
	 * @param \WP_Post $post Group post (`clanbite_group`).
	 * @return void
	 */
	private static function print_group_seo( \WP_Post $post ): void {
		if ( 'clanbite_group' !== $post->post_type ) {
			return;
		}

		$url = get_permalink( $post );
		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}

		$title       = get_the_title( $post );
		$description = self::trim_description( wp_strip_all_tags( get_the_excerpt( $post ) ) );
		if ( '' === $description ) {
			$description = self::trim_description( wp_strip_all_tags( (string) $post->post_content ) );
		}

		$image = '';
		if ( function_exists( 'clanbite_social_kit_get_group_cover_url' ) ) {
			$image = (string) clanbite_social_kit_get_group_cover_url( $post );
		}
		if ( '' === $image && function_exists( 'clanbite_social_kit_get_group_avatar_url' ) ) {
			$image = (string) clanbite_social_kit_get_group_avatar_url( $post );
		}
		if ( '' === $image && has_post_thumbnail( $post ) ) {
			$image = (string) get_the_post_thumbnail_url( $post, 'large' );
		}

		if ( self::output_open_graph() ) {
			self::print_og_and_twitter( $title, $description, $url, 'article', $image );
		}

		if ( ! self::output_json_ld() ) {
			return;
		}

		$org = array(
			'@type'       => 'Organization',
			'@id'         => trailingslashit( $url ) . '#group',
			'name'        => $title,
			'url'         => $url,
			'description' => '' !== $description ? $description : null,
		);
		if ( '' !== $image ) {
			$org['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $image,
			);
		}

		$webpage = array(
			'@type'              => 'WebPage',
			'@id'                => trailingslashit( $url ) . '#webpage',
			'url'                => $url,
			'name'               => $title,
			'isPartOf'           => array( '@id' => trailingslashit( home_url( '/' ) ) . '#website' ),
			'about'              => array( '@id' => trailingslashit( $url ) . '#group' ),
			'primaryImageOfPage' => '' !== $image ? array(
				'@type' => 'ImageObject',
				'url'   => $image,
			) : null,
		);

		$graph = array_merge(
			array(
				self::strip_nulls_deep( $webpage ),
				self::strip_nulls_deep( $org ),
			),
			self::trail_nodes( $url, $title, '', '' )
		);

		/**
		 * Extra JSON-LD @graph nodes for a Social Kit group (`clanbite_group`).
		 *
		 * @param array<int, array<string, mixed>> $extra_graph Nodes.
		 * @param int                               $post_id     Group post ID.
		 */
		$extra = (array) apply_filters( 'clanbite_seo_group_graph', array(), (int) $post->ID );
		if ( ! empty( $extra ) ) {
			$graph = array_merge( $graph, $extra );
		}

		self::print_json_ld_script(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			)
		);
	}

	/**
	 * Print Open Graph, Twitter and JSON-LD output for a single match.
	 *
	 * Does nothing outside singular `clanbite_match` requests.
	 *
	 * @return void
	 */
	private static function print_match_seo(): void {
		if ( ! is_singular( 'clanbite_match' ) ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		// A match restricted to members or to the teams involved is not described, in tags or schema (its title, venue and teams), to someone who may not see it.
		$matches = function_exists( 'clanbite_matches' ) ? clanbite_matches() : null;
		if ( $matches && ! $matches->viewer_can_see_match( $post, get_current_user_id() ) ) {
			return;
		}

		$url         = get_permalink( $post );
		$title       = get_the_title( $post );
		$description = self::trim_description( wp_strip_all_tags( get_the_excerpt( $post ) ) );
		if ( '' === $description ) {
			$description = self::trim_description( wp_strip_all_tags( (string) $post->post_content ) );
		}
		$image = has_post_thumbnail( $post ) ? (string) get_the_post_thumbnail_url( $post, 'large' ) : '';

		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}

		if ( self::output_open_graph() ) {
			self::print_og_and_twitter( $title, $description, $url, 'article', $image );
		}

		if ( ! self::output_json_ld() ) {
			return;
		}

		$start = (string) get_post_meta( $post->ID, 'clanbite_match_scheduled_at', true );
		$iso   = '';
		if ( '' !== $start ) {
			$ts = strtotime( $start . ' GMT' );
			if ( false !== $ts ) {
				$iso = gmdate( 'c', $ts );
			}
		}

		$match_status = sanitize_key( (string) get_post_meta( $post->ID, 'clanbite_match_status', true ) );
		$event_status = null;
		if ( 'cancelled' === $match_status ) {
			$event_status = 'https://schema.org/EventCancelled';
		} elseif ( in_array( $match_status, array( 'scheduled', 'live', 'finished' ), true ) ) {
			$event_status = 'https://schema.org/EventScheduled';
		}

		$event = array(
			'@type'               => 'SportsEvent',
			'@id'                 => trailingslashit( $url ) . '#match',
			'name'                => $title,
			'url'                 => $url,
			'description'         => '' !== $description ? $description : null,
			'image'               => '' !== $image ? $image : null,
			'startDate'           => '' !== $iso ? $iso : null,
			'eventStatus'         => $event_status,
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
		);
		$venue = trim( (string) get_post_meta( $post->ID, 'clanbite_match_venue', true ) );
		if ( '' !== $venue ) {
			$event['location'] = array(
				'@type' => 'Place',
				'name'  => $venue,
			);
		} else {
			// No venue means it is played online: Google needs a location, and a virtual one is the honest answer.
			$event['eventAttendanceMode'] = 'https://schema.org/OnlineEventAttendanceMode';
			$event['location']            = array(
				'@type' => 'VirtualLocation',
				'url'   => $url,
			);
		}
		foreach ( array(
			'homeTeam' => 'clanbite_match_home_team_id',
			'awayTeam' => 'clanbite_match_away_team_id',
		) as $property => $meta_key ) {
			$team_id   = (int) get_post_meta( $post->ID, $meta_key, true );
			$team_post = $team_id > 0 ? get_post( $team_id ) : null;
			if ( $team_post instanceof \WP_Post && 'publish' === $team_post->post_status ) {
				$event[ $property ] = array(
					'@type' => 'SportsTeam',
					'name'  => wp_strip_all_tags( get_the_title( $team_post ) ),
					'url'   => (string) get_permalink( $team_post ),
				);
			}
		}
		$event['organizer'] = array( '@id' => Schema::site_id( 'organization' ) );

		/**
		 * Filters the `SportsEvent` node of a match (location, teams, status…).
		 *
		 * @since 1.15.2
		 *
		 * @param array<string, mixed> $event   The node.
		 * @param int                  $post_id Match post ID.
		 */
		$event = (array) apply_filters( 'clanbite_seo_match_event', $event, (int) $post->ID );

		$webpage = array(
			'@type'              => 'WebPage',
			'@id'                => trailingslashit( $url ) . '#webpage',
			'url'                => $url,
			'name'               => $title,
			'isPartOf'           => array( '@id' => trailingslashit( home_url( '/' ) ) . '#website' ),
			'about'              => array( '@id' => trailingslashit( $url ) . '#match' ),
			'primaryImageOfPage' => '' !== $image ? array(
				'@type' => 'ImageObject',
				'url'   => $image,
			) : null,
		);

		$graph = array_merge( array( $webpage, $event ), self::trail_nodes( $url, $title, (string) get_post_type_object( 'clanbite_match' )->labels->name, (string) get_post_type_archive_link( 'clanbite_match' ) ) );

		/**
		 * Extra JSON-LD @graph nodes for a match (single `clanbite_match`).
		 *
		 * @param array<int, array<string, mixed>> $extra_graph Nodes.
		 * @param int                               $post_id     Post ID.
		 */
		$extra = (array) apply_filters( 'clanbite_seo_match_graph', array(), (int) $post->ID );
		if ( ! empty( $extra ) ) {
			$graph = array_merge( $graph, $extra );
		}

		self::print_json_ld_script(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => self::strip_nulls_deep( $graph ),
			)
		);
	}

	/**
	 * Print og and twitter.
	 *
	 * @param string $title OG title.
	 * @param string $description Plain text description.
	 * @param string $url Canonical URL.
	 * @param string $type OG type (profile, article, website).
	 * @param string $image Image URL or empty.
	 * @param bool   $virtual     The page is shown by another page (a player under the Players page).
	 * @return void
	 */
	private static function print_og_and_twitter( string $title, string $description, string $url, string $type, string $image, bool $virtual = false ): void {
		// An SEO plugin writes the tags itself (clanbite_social_tags() prints nothing then); otherwise the shared component prints them.
		echo clanbite_social_tags( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each tag is escaped where it is built.
			array(
				'title'       => $title,
				'description' => $description,
				'url'         => $url,
				'type'        => $type,
				'image'       => $image,
				'virtual'     => $virtual,
			)
		);
	}

	/**
	 * Queue a graph for the page (Schema prints it, or merges it into the SEO plugin's graph).
	 *
	 * @param array<string, mixed> $data Schema payload with an `@graph` list.
	 * @return void
	 */
	private static function print_json_ld_script( array $data ): void {
		Schema::add( (array) ( $data['@graph'] ?? array() ) );
	}

	/**
	 * The breadcrumb nodes for a page: Home, the list it belongs to, and the page.
	 *
	 * @param string $url         Page address.
	 * @param string $name        Page name.
	 * @param string $parent_name Name of the list (Players, Teams…).
	 * @param string $parent_url  Address of the list.
	 * @return array<int, array<string, mixed>> A page stub (combined with the page's own node by `@id`) and the `BreadcrumbList`.
	 */
	private static function trail_nodes( string $url, string $name, string $parent_name, string $parent_url ): array {
		$trail = array( array( get_bloginfo( 'name', 'display' ), home_url( '/' ) ) );
		if ( '' !== $parent_url && '' !== $parent_name ) {
			$trail[] = array( $parent_name, $parent_url );
		}
		$trail[] = array( $name, $url );

		return clanbite_schema_page_nodes(
			array(
				'url'   => trailingslashit( $url ),
				'trail' => $trail,
			)
		);
	}

	/**
	 * Trim description.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	private static function trim_description( string $text ): string {
		$t = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( '' === $t ) {
			return '';
		}
		return wp_html_excerpt( $t, 300, '…' );
	}

	/**
	 * Strip nulls deep.
	 *
	 * @param array<int|string, mixed> $data Data.
	 * @return array<int|string, mixed>
	 */
	private static function strip_nulls_deep( array $data ): array {
		foreach ( $data as $k => $v ) {
			if ( is_array( $v ) ) {
				$data[ $k ] = self::strip_nulls_deep( $v );
				if ( array() === $data[ $k ] ) {
					unset( $data[ $k ] );
				}
				continue;
			}
			if ( null === $v || '' === $v ) {
				unset( $data[ $k ] );
			}
		}
		return $data;
	}
}
