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
	 * JSON encode flags for inline `application/ld+json` (mitigate `</script>` breakouts).
	 */
	private const JSON_LD_FLAGS = \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT;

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

		add_action( 'wp_head', array( self::class, 'output_head' ), 4 );
		add_filter( 'document_title_parts', array( self::class, 'filter_document_title_parts' ), 15, 1 );
		// SEO plugins write their own titles ("Name, Author at Site" for a profile), so player pages are set after theirs.
		add_filter( 'pre_get_document_title', array( self::class, 'filter_player_full_title' ), 100 );
		foreach ( array( 'wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title', 'rank_math/frontend/title', 'rank_math/opengraph/facebook/title', 'rank_math/opengraph/twitter/title', 'aioseo_title', 'the_seo_framework_title_from_generation' ) as $hook ) {
			add_filter( $hook, array( self::class, 'filter_player_full_title' ), 100 );
		}
		add_filter( 'wp_robots', array( self::class, 'filter_wp_robots' ), 10, 1 );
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
	 * Output site graph.
	 *
	 * @return bool
	 */
	private static function output_site_graph(): bool {
		if ( self::major_seo_plugin_active() ) {
			return false;
		}
		/**
		 * Whether to print WebSite + Organization JSON-LD on the front page.
		 *
		 * @param bool $enabled Default true when no major SEO plugin is active.
		 */
		return (bool) apply_filters( 'clanbite_seo_output_site_graph', true );
	}

	/**
	 * Major seo plugin active.
	 *
	 * @return bool
	 */
	private static function major_seo_plugin_active(): bool {
		return defined( 'WPSEO_VERSION' )
			|| defined( 'RANK_MATH_VERSION' )
			|| defined( 'AIOSEO_VERSION' )
			|| class_exists( '\The_SEO_Framework\Load', false );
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

		if ( self::output_site_graph() && ( is_front_page() || is_home() ) ) {
			self::print_site_json_ld();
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
	 * Print site json ld.
	 *
	 * @return void
	 */
	private static function print_site_json_ld(): void {
		if ( ! self::output_json_ld() ) {
			return;
		}

		$url  = home_url( '/' );
		$name = get_bloginfo( 'name', 'display' );
		$desc = get_bloginfo( 'description', 'display' );

		$graph = array(
			array(
				'@type' => 'WebSite',
				'@id'   => trailingslashit( $url ) . '#website',
				'url'   => $url,
				'name'  => $name,
			),
			array(
				'@type'       => 'Organization',
				'@id'         => trailingslashit( $url ) . '#organization',
				'name'        => $name,
				'url'         => $url,
				'description' => '' !== $desc ? wp_strip_all_tags( $desc ) : null,
			),
		);

		$graph[0]['publisher'] = array( '@id' => trailingslashit( $url ) . '#organization' );
		if ( has_custom_logo() ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( $logo_id > 0 ) {
				$logo_url = wp_get_attachment_image_url( $logo_id, 'full' );
				if ( is_string( $logo_url ) && '' !== $logo_url ) {
					$graph[1]['logo'] = array(
						'@type' => 'ImageObject',
						'url'   => $logo_url,
					);
				}
			}
		}

		$graph = array_values(
			array_filter(
				$graph,
				static function ( $node ) {
					return is_array( $node );
				}
			)
		);

		self::print_json_ld_script(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => self::strip_nulls_deep( $graph ),
			)
		);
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
		if ( '' === $url || ! self::output_open_graph() ) {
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

		self::print_og_and_twitter( $label . ' &mdash; ' . $site, $description, $url, 'website', '' );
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

		$url         = get_author_posts_url( $user_id );
		$display     = clanbite_get_player_name( $user, array( 'context' => 'seo' ) );
		$description = '';
		if ( function_exists( 'clanbite_players_get_display_bio' ) ) {
			$description = wp_strip_all_tags( (string) clanbite_players_get_display_bio( $user_id, true ) );
		}
		if ( '' === $description && function_exists( 'clanbite_players_get_display_tagline' ) ) {
			$description = wp_strip_all_tags( (string) clanbite_players_get_display_tagline( $user_id, true ) );
		}
		$description = self::trim_description( $description );

		$image = '';
		if ( function_exists( 'clanbite_players_get_display_cover' ) ) {
			$image = (string) clanbite_players_get_display_cover( $user_id, true );
		}
		if ( '' === $image && function_exists( 'clanbite_players_get_display_avatar' ) ) {
			$image = (string) clanbite_players_get_display_avatar( $user_id, true, '', 'clanbite_seo', 'large' );
		}

		if ( self::output_open_graph() ) {
			self::print_og_and_twitter( self::player_page_title( $user_id ), $description, $url, 'profile', $image );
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

		$graph = array( $webpage, $profile_page, $person );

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

		$graph = array( $webpage, $team_node );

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

		$graph = array(
			self::strip_nulls_deep( $webpage ),
			self::strip_nulls_deep( $org ),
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

		$graph = array( $webpage, $event );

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
	 * @return void
	 */
	private static function print_og_and_twitter( string $title, string $description, string $url, string $type, string $image ): void {
		$site_name = get_bloginfo( 'name', 'display' );

		if ( '' !== $description && ! self::major_seo_plugin_active() ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}

		echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
		if ( '' !== $description ) {
			echo '<meta property="og:description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
		echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
		echo '<meta property="og:type" content="' . esc_attr( $type ) . '" />' . "\n";
		echo '<meta property="og:site_name" content="' . esc_attr( $site_name ) . '" />' . "\n";
		if ( '' !== $image ) {
			echo '<meta property="og:image" content="' . esc_url( $image ) . '" />' . "\n";
		}

		echo '<meta name="twitter:card" content="' . esc_attr( '' !== $image ? 'summary_large_image' : 'summary' ) . '" />' . "\n";
		echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . "\n";
		if ( '' !== $description ) {
			echo '<meta name="twitter:description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
		if ( '' !== $image ) {
			echo '<meta name="twitter:image" content="' . esc_url( $image ) . '" />' . "\n";
		}
	}

	/**
	 * Print json ld script.
	 *
	 * @param array<string, mixed> $data Schema payload.
	 * @return void
	 */
	private static function print_json_ld_script( array $data ): void {
		// JSON_HEX_* flags mitigate closing-script breakouts; wp_json_encode is the correct API for inline JSON-LD.
		$json = wp_json_encode( $data, self::JSON_LD_FLAGS );
		if ( false === $json || '' === $json ) {
			return;
		}

		/*
		 * Do not use wp_add_inline_script(): WordPress wraps that payload as executable JS. A JSON object
		 * beginning with `{` is parsed as a JS block → `Uncaught SyntaxError: Unexpected token ':'`.
		 *
		 * Use wp_print_inline_script_tag() so the tag gets wp_sanitize_script_attributes(), the
		 * wp_inline_script_attributes filter, and consistent formatting while the body stays non-executable JSON.
		 */
		$element_id = 'clanbite-json-ld-' . self::$json_ld_sequence++;

		wp_print_inline_script_tag(
			$json,
			array(
				'type' => 'application/ld+json',
				'id'   => $element_id,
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
