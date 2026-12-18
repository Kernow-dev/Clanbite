<?php
/**
 * Structured data (JSON-LD) for every Clanbite page, printed once and merged into the site's SEO plugin when there is one.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

/**
 * The one place every Clanbite plugin sends its schema.org nodes to.
 *
 * **Extension authors never print JSON-LD.** Hook `clanbite_schema_collect` and call {@see clanbite_schema_add()} with `@graph` nodes
 * (a Product, a DiscussionForumPosting, a CollectionPage…); this class does the rest:
 *
 * - **No SEO plugin:** all nodes are printed as one `@graph` in the head, with the site's `WebSite` and `Organization` added (references to them
 *   are removed when the `clanbite_seo_output_site_graph` filter leaves them out) and, when no page node was queued, a `WebPage` for the current
 *   address, so every `@id` a node points to exists. A page with no Clanbite nodes prints nothing (the home page prints the site nodes).
 * - **Yoast SEO, Rank Math or All in One SEO:** nothing is printed separately. The nodes are merged into the plugin's own graph (a node with
 *   an `@id` the plugin already has, such as the page's `#webpage`, is combined with it), so a page has one graph, not two. If the plugin
 *   prints no schema on that page, the nodes are printed in the footer instead.
 *
 * Other SEO plugins (SEOPress, The SEO Framework) have no hook for adding to their graph, so Clanbite prints its own graph beside
 * theirs; the shared `@id`s (`#website`, `#organization`, `{url}#webpage`) keep the two consistent.
 *
 * Filters (all since 1.15.2):
 * - `clanbite_schema_enabled` (bool) — master switch for all schema output (`clanbite_seo_enabled` and `clanbite_seo_output_json_ld` also apply).
 * - `clanbite_schema_bridge` (string) — which SEO plugin to merge into (`yoast`, `rankmath`, `aioseo`) or `''` to always print separately.
 * - `clanbite_schema_graph` (array) — the final list of nodes before output.
 * - `clanbite_schema_fallback_output` (bool) — print in the footer when the SEO plugin printed no schema.
 * - `clanbite_schema_site_nodes` (array) — the `WebSite` and `Organization` nodes added when no SEO plugin supplies them.
 */
final class Schema {

	/**
	 * JSON encode flags for inline `application/ld+json` (mitigate `</script>` breakouts).
	 */
	private const JSON_LD_FLAGS = \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT;

	/**
	 * Nodes queued for this request.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $queue = array();

	/**
	 * Whether the collect action already ran.
	 *
	 * @var bool
	 */
	private static bool $collected = false;

	/**
	 * Whether the nodes were handed to an SEO plugin's graph.
	 *
	 * @var bool
	 */
	private static bool $merged = false;

	/**
	 * Whether the standalone script was printed.
	 *
	 * @var bool
	 */
	private static bool $printed = false;

	/**
	 * Register hooks.
	 *
	 * @since 1.15.2
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( wp_installing() ) {
			return;
		}
		// Priority 0: before every SEO plugin prints its head (they use 1), so their graph filters see our nodes.
		add_action( 'wp_head', array( self::class, 'collect' ), 0 );
		add_action( 'wp_head', array( self::class, 'print_standalone' ), 3 );
		add_action( 'wp_footer', array( self::class, 'print_fallback' ), 99 );

		add_filter( 'wpseo_schema_graph', array( self::class, 'merge_yoast' ), 20, 1 );
		add_filter( 'rank_math/json_ld', array( self::class, 'merge_rank_math' ), 99, 1 );
		add_filter( 'aioseo_schema_output', array( self::class, 'merge_aioseo' ), 20, 1 );
	}

	/**
	 * Whether schema output is on for this request.
	 *
	 * @since 1.15.2
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_is_json_request() || is_feed() || is_embed() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}

		/**
		 * Master switch for every Clanbite schema.org output (all plugins).
		 *
		 * @since 1.15.2
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'clanbite_schema_enabled', true ) ) {
			return false;
		}

		/**
		 * Master switch for Clanbite's front-end SEO output (titles, robots, social tags and schema).
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'clanbite_seo_enabled', true ) ) {
			return false;
		}

		/**
		 * Whether to print JSON-LD script tags.
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'clanbite_seo_output_json_ld', true );
	}

	/**
	 * The SEO plugin whose schema graph Clanbite merges into.
	 *
	 * @since 1.15.2
	 *
	 * @return string `yoast`, `rankmath`, `aioseo` or an empty string when Clanbite prints its own graph.
	 */
	public static function bridge(): string {
		$plugin = '';
		if ( defined( 'WPSEO_VERSION' ) ) {
			$plugin = 'yoast';
		} elseif ( defined( 'RANK_MATH_VERSION' ) ) {
			$plugin = 'rankmath';
		} elseif ( defined( 'AIOSEO_VERSION' ) ) {
			$plugin = 'aioseo';
		}

		/**
		 * Which SEO plugin Clanbite merges its schema into.
		 *
		 * Return an empty string to always print Clanbite's own graph (for example when the SEO plugin's schema is switched off).
		 *
		 * @since 1.15.2
		 *
		 * @param string $plugin `yoast`, `rankmath`, `aioseo` or an empty string.
		 */
		return (string) apply_filters( 'clanbite_schema_bridge', $plugin );
	}

	/**
	 * Whether the active SEO plugin is one Clanbite can give a page's title, description, address and picture to (Yoast SEO, Rank Math or
	 * All in One SEO), as opposed to one it can only sit beside.
	 *
	 * @since 1.15.2
	 *
	 * @return bool
	 */
	public static function seo_plugin_bridged(): bool {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' );
	}

	/**
	 * Whether any well-known SEO plugin is active (they write titles, descriptions and social tags themselves).
	 *
	 * @since 1.15.2
	 *
	 * @return bool
	 */
	public static function seo_plugin_active(): bool {
		return defined( 'WPSEO_VERSION' )
			|| defined( 'RANK_MATH_VERSION' )
			|| defined( 'AIOSEO_VERSION' )
			|| defined( 'SEOPRESS_VERSION' )
			|| class_exists( '\The_SEO_Framework\Load', false );
	}

	/**
	 * The `@id` of the site's `WebSite` or `Organization` node (the same ids Yoast, Rank Math and All in One SEO use).
	 *
	 * @since 1.15.2
	 *
	 * @param string $which `website` or `organization`.
	 * @return string
	 */
	public static function site_id( string $which = 'website' ): string {
		return trailingslashit( home_url( '/' ) ) . '#' . ( 'organization' === $which ? 'organization' : 'website' );
	}

	/**
	 * Queue nodes for the page being served.
	 *
	 * @since 1.15.2
	 *
	 * @param array<int, array<string, mixed>> $nodes `@graph` nodes (each an associative array with at least `@type`).
	 * @return void
	 */
	public static function add( array $nodes ): void {
		foreach ( $nodes as $node ) {
			if ( is_array( $node ) && isset( $node['@type'] ) ) {
				self::$queue[] = $node;
			}
		}
	}

	/**
	 * Ask every plugin for its nodes (once per request).
	 *
	 * @since 1.15.2
	 *
	 * @return void
	 */
	public static function collect(): void {
		if ( self::$collected || ! self::enabled() ) {
			return;
		}
		self::$collected = true;

		/**
		 * Collect schema nodes for the current page: call {@see clanbite_schema_add()} with `@graph` nodes.
		 *
		 * Runs once, early in `wp_head` and before any SEO plugin prints, so the queried object, `is_singular()` and the rest of the
		 * request are available. Print nothing here.
		 *
		 * @since 1.15.2
		 */
		do_action( 'clanbite_schema_collect' );
	}

	/**
	 * The final nodes for this page: queued nodes, de-duplicated by `@id`, empty values removed.
	 *
	 * @since 1.15.2
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function graph(): array {
		self::collect();

		/**
		 * Filters the schema nodes Clanbite plugins queued for this page, before they are printed or merged into an SEO plugin's graph.
		 *
		 * @since 1.15.2
		 *
		 * @param array<int, array<string, mixed>> $nodes `@graph` nodes.
		 */
		$nodes = (array) apply_filters( 'clanbite_schema_graph', self::$queue );

		$out = array();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || empty( $node['@type'] ) ) {
				continue;
			}
			$node = self::strip_empty( $node );
			$id   = (string) ( $node['@id'] ?? '' );
			if ( '' !== $id && isset( $out[ $id ] ) ) {
				$out[ $id ] = self::merge_node( $out[ $id ], $node );
				continue;
			}
			$out[ '' !== $id ? $id : 'n' . count( $out ) . wp_rand() ] = $node;
		}

		return array_values( $out );
	}

	/**
	 * Print Clanbite's own graph when no SEO plugin is taking it.
	 *
	 * @since 1.15.2
	 *
	 * @return void
	 */
	public static function print_standalone(): void {
		if ( ! self::enabled() || '' !== self::bridge() ) {
			return;
		}
		self::print_graph();
	}

	/**
	 * Print the graph in the footer when an SEO plugin was meant to take it but printed no schema on this page.
	 *
	 * @since 1.15.2
	 *
	 * @return void
	 */
	public static function print_fallback(): void {
		if ( ! self::enabled() || '' === self::bridge() || self::$merged || self::$printed ) {
			return;
		}

		/**
		 * Whether to print Clanbite's schema in the footer when the SEO plugin printed none on this page.
		 *
		 * @since 1.15.2
		 *
		 * @param bool $print Default true.
		 */
		if ( apply_filters( 'clanbite_schema_fallback_output', true ) ) {
			self::print_graph();
		}
	}

	/**
	 * The nodes that can be written as JSON (a lost one is reported in a debug notice).
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes.
	 * @return array<int, array<string, mixed>>
	 */
	private static function encodable( array $nodes ): array {
		$good = array();
		foreach ( $nodes as $node ) {
			if ( false === wp_json_encode( $node, self::JSON_LD_FLAGS ) ) {
				wp_trigger_error( __METHOD__, 'A schema node could not be encoded as JSON and was left out: ' . (string) ( $node['@id'] ?? ( is_array( $node['@type'] ?? null ) ? implode( ',', $node['@type'] ) : (string) ( $node['@type'] ?? '' ) ) ) );
				continue;
			}
			$good[] = $node;
		}

		return $good;
	}

	/**
	 * Print the graph as one script.
	 *
	 * @return void
	 */
	private static function print_graph(): void {
		if ( self::$printed ) {
			return;
		}
		$nodes = self::graph();
		// The home page has no other schema, but the site and its organisation still belong on it.
		if ( array() === $nodes && ! is_front_page() && ! is_home() ) {
			return;
		}
		// One node that cannot be encoded (a number that is not finite, text that is not valid UTF-8) must not take the whole graph with it: keep the
		// others and say which was lost. Done before the page and site nodes are added, so nothing they point to is a node that was dropped.
		$nodes = self::encodable( $nodes );
		$good  = self::encodable( self::with_page_context( $nodes ) );
		if ( array() === $good ) {
			return;
		}
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $good,
			),
			self::JSON_LD_FLAGS
		);
		if ( false === $json || '' === $json ) {
			return;
		}
		self::$printed = true;

		// wp_print_inline_script_tag() gives the tag WordPress's script attribute filters; wp_add_inline_script() would wrap JSON as JS.
		wp_print_inline_script_tag(
			$json,
			array(
				'type' => 'application/ld+json',
				'id'   => 'clanbite-json-ld',
			)
		);
	}

	/**
	 * Add the nodes every graph needs when no SEO plugin supplies them: the site, its organisation and the current page.
	 *
	 * @param array<int, array<string, mixed>> $nodes Queued nodes.
	 * @return array<int, array<string, mixed>>
	 */
	private static function with_page_context( array $nodes ): array {
		$have    = array();
		$is_page = false;
		foreach ( $nodes as $node ) {
			if ( isset( $node['@id'] ) ) {
				$have[ (string) $node['@id'] ] = true;
			}
			if ( self::is_page_node( $node ) ) {
				$is_page = true;
			}
		}

		// A page node for the current address when none was queued, so what the entities point to (`mainEntityOfPage`) has somewhere to land.
		if ( ! $is_page ) {
			$url   = trailingslashit( home_url( isset( $GLOBALS['wp']->request ) ? (string) $GLOBALS['wp']->request : '' ) );
			$main  = null;
			$types = array( 'WebSite', 'Organization', 'BreadcrumbList', 'ItemList' );
			foreach ( $nodes as $node ) {
				if ( isset( $node['@id'] ) && ! array_intersect( (array) $node['@type'], $types ) ) {
					$main = (string) $node['@id'];
					break;
				}
			}
			$page = array(
				'@type'      => 'WebPage',
				'@id'        => $url . '#webpage',
				'url'        => $url,
				'name'       => html_entity_decode( wp_strip_all_tags( wp_get_document_title() ), ENT_QUOTES, 'UTF-8' ),
				'isPartOf'   => array( '@id' => self::site_id( 'website' ) ),
				'mainEntity' => null !== $main ? array( '@id' => $main ) : null,
			);
			if ( ! isset( $have[ $page['@id'] ] ) ) {
				array_unshift( $nodes, self::strip_empty( $page ) );
			}
		}

		/**
		 * Whether to add the `WebSite` and `Organization` nodes to Clanbite's own graph when no SEO plugin supplies them.
		 *
		 * When it is off, references to them (`isPartOf`, `publisher`, `seller`…) are removed so nothing points at a node that is not there.
		 *
		 * @since 1.15.2
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'clanbite_seo_output_site_graph', true ) ) {
			return array_map(
				fn( array $node ): array => self::remap(
					$node,
					array(
						self::site_id( 'website' )      => null,
						self::site_id( 'organization' ) => null,
					)
				),
				$nodes
			);
		}

		$site = array(
			array(
				'@type'     => 'WebSite',
				'@id'       => self::site_id( 'website' ),
				'url'       => home_url( '/' ),
				'name'      => get_bloginfo( 'name', 'display' ),
				'publisher' => array( '@id' => self::site_id( 'organization' ) ),
			),
			array(
				'@type'       => 'Organization',
				'@id'         => self::site_id( 'organization' ),
				'name'        => get_bloginfo( 'name', 'display' ),
				'url'         => home_url( '/' ),
				'description' => wp_strip_all_tags( (string) get_bloginfo( 'description', 'display' ) ),
				'logo'        => self::logo(),
			),
		);

		/**
		 * Filters the `WebSite` and `Organization` nodes added to Clanbite's own graph (used only when no SEO plugin prints them).
		 *
		 * @since 1.15.2
		 *
		 * @param array<int, array<string, mixed>> $nodes The two nodes.
		 */
		$site = (array) apply_filters( 'clanbite_schema_site_nodes', $site );

		$extra = array();
		foreach ( $site as $node ) {
			if ( is_array( $node ) && ( ! isset( $node['@id'] ) || ! isset( $have[ (string) $node['@id'] ] ) ) ) {
				$extra[] = self::strip_empty( $node );
			}
		}

		return array_merge( $extra, $nodes );
	}

	/**
	 * The site logo as an `ImageObject`, or null.
	 *
	 * @return array<string, string>|null
	 */
	private static function logo(): ?array {
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		$url     = $logo_id > 0 ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';

		return is_string( $url ) && '' !== $url
			? array(
				'@type' => 'ImageObject',
				'url'   => $url,
			)
			: null;
	}

	/**
	 * Merge into Yoast SEO's graph.
	 *
	 * @since 1.15.2
	 *
	 * @param mixed $graph Yoast's list of nodes.
	 * @return mixed
	 */
	public static function merge_yoast( $graph ) {
		return 'yoast' === self::bridge() && is_array( $graph ) ? self::merge_into_list( $graph ) : $graph;
	}

	/**
	 * Merge into All in One SEO's graphs.
	 *
	 * @since 1.15.2
	 *
	 * @param mixed $graphs AIOSEO's list of graphs.
	 * @return mixed
	 */
	public static function merge_aioseo( $graphs ) {
		return 'aioseo' === self::bridge() && is_array( $graphs ) ? self::merge_into_list( $graphs ) : $graphs;
	}

	/**
	 * Merge into Rank Math's entities (an array keyed by name).
	 *
	 * @since 1.15.2
	 *
	 * @param mixed $data Rank Math's entities.
	 * @return mixed
	 */
	public static function merge_rank_math( $data ) {
		if ( 'rankmath' !== self::bridge() || ! is_array( $data ) || array() === $data || ! self::enabled() ) {
			return $data;
		}

		return self::combine( $data );
	}

	/**
	 * Add Clanbite's nodes to a list of nodes (Yoast SEO, All in One SEO), see {@see self::combine()}.
	 *
	 * @since 1.15.2
	 *
	 * @param array<int|string, mixed> $existing The SEO plugin's nodes.
	 * @return array<int|string, mixed>
	 */
	public static function merge_into_list( array $existing ): array {
		return self::enabled() ? self::combine( $existing ) : $existing;
	}

	/**
	 * Add Clanbite's nodes to an SEO plugin's graph so the page has one graph, not two.
	 *
	 * - A node with an `@id` the plugin already printed is combined with it.
	 * - The page: an SEO plugin describes the page WordPress is showing. For a Clanbite page that is not a WordPress page (a forum topic
	 *   or a player under the Forums or Players page) that is the wrong page, so Clanbite's page node is folded into the plugin's: its
	 *   `url`, `name`, `description`, type, main entity and breadcrumbs replace what the plugin wrote, and the plugin's `@id`s stay.
	 * - References to Clanbite's `#website` and `#organization` are pointed at the plugin's own site and publisher nodes (Yoast, for
	 *   example, gives its organisation an id of its own).
	 *
	 * @param array<int|string, mixed> $existing The SEO plugin's nodes, keyed or listed.
	 * @return array<int|string, mixed>
	 */
	private static function combine( array $existing ): array {
		$ours = self::graph();
		$map  = array();

		// The plugin's own site, organisation, page and breadcrumb nodes.
		$their_site = null;
		$their_org  = null;
		$their_page = null;
		foreach ( $existing as $key => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$types = (array) ( $node['@type'] ?? array() );
			if ( null === $their_site && in_array( 'WebSite', $types, true ) ) {
				$their_site = $key;
			}
			// Only a real Organization is taken as the publisher. A Person in the graph is usually the page's author, not the site.
			if ( null === $their_org && isset( $node['@id'] ) && in_array( 'Organization', $types, true ) ) {
				$their_org = $key;
			}
			if ( null === $their_page && isset( $node['@id'] ) && self::is_page_node( $node ) ) {
				$their_page = $key;
			}
		}

		// Clanbite's `#website` and `#organization` become the plugin's own nodes; null means the plugin has none, so references are dropped
		// rather than left pointing at nothing.
		$map[ self::site_id( 'website' ) ]      = null !== $their_site ? (string) $existing[ $their_site ]['@id'] : null;
		$map[ self::site_id( 'organization' ) ] = null;
		if ( null !== $their_site && '' !== (string) ( $existing[ $their_site ]['publisher']['@id'] ?? '' ) ) {
			$map[ self::site_id( 'organization' ) ] = (string) $existing[ $their_site ]['publisher']['@id'];
		} elseif ( null !== $their_org ) {
			$map[ self::site_id( 'organization' ) ] = (string) $existing[ $their_org ]['@id'];
		}

		$rest = array();
		// First the page, so that its breadcrumbs and entities can follow it.
		foreach ( $ours as $node ) {
			$id = (string) ( $node['@id'] ?? '' );
			if ( null !== $their_page && self::is_page_node( $node ) && '' !== $id && ! self::has_id( $existing, $id ) ) {
				// A page of Clanbite's the plugin did not describe by this id: it is the same request, so fold it into the plugin's page node.
				// For a forum topic or a player the plugin's page is the Forums or Players page, so Clanbite's values replace its own.
				$theirs     = $existing[ $their_page ];
				$map[ $id ] = (string) $theirs['@id'];
				foreach ( array( 'url', 'name', 'description', 'primaryImageOfPage', 'mainEntity', 'about' ) as $field ) {
					if ( isset( $node[ $field ] ) ) {
						$theirs[ $field ] = $node[ $field ];
					}
				}
				$theirs['@type']         = array_values( array_unique( array_merge( (array) $theirs['@type'], (array) $node['@type'] ) ) );
				$existing[ $their_page ] = $theirs;
				continue;
			}
			$rest[] = $node;
		}

		// The plugin's breadcrumb of that page.
		$crumb_id  = null !== $their_page ? (string) ( $existing[ $their_page ]['breadcrumb']['@id'] ?? '' ) : '';
		$crumb_key = '' !== $crumb_id ? self::key_of( $existing, $crumb_id ) : null;

		$add = array();
		foreach ( $rest as $node ) {
			$id = (string) ( $node['@id'] ?? '' );
			// Our breadcrumbs of a page we folded replace the plugin's, which describe the page WordPress is showing.
			if ( null !== $crumb_key && '' !== $id && in_array( 'BreadcrumbList', (array) $node['@type'], true ) && ! self::has_id( $existing, $id ) && isset( $map[ preg_replace( '/#breadcrumb$/', '#webpage', $id ) ] ) ) {
				$existing[ $crumb_key ]['itemListElement'] = $node['itemListElement'];
				$map[ $id ]                                = $crumb_id;
				continue;
			}
			$add[] = $node;
		}

		foreach ( $add as $node ) {
			$node = self::remap( $node, $map );
			$id   = (string) ( $node['@id'] ?? '' );
			$key  = '' !== $id ? self::key_of( $existing, $id ) : null;
			if ( null !== $key ) {
				$existing[ $key ] = self::merge_node( (array) $existing[ $key ], $node );
			} elseif ( array_is_list( $existing ) ) {
				$existing[] = $node;
			} else {
				$existing[ 'clanbite_' . count( $existing ) ] = $node;
			}
		}
		self::$merged = true;

		return $existing;
	}

	/**
	 * Whether a node describes a web page (`WebPage` or one of its subtypes).
	 *
	 * @param array<string, mixed> $node Node.
	 * @return bool
	 */
	private static function is_page_node( array $node ): bool {
		foreach ( (array) ( $node['@type'] ?? array() ) as $type ) {
			if ( in_array( $type, array( 'WebPage', 'CollectionPage', 'ProfilePage', 'ItemPage', 'AboutPage', 'ContactPage', 'FAQPage', 'SearchResultsPage' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a list of nodes has a node with this `@id`.
	 *
	 * @param array<int|string, mixed> $nodes Nodes.
	 * @param string                   $id    `@id`.
	 * @return bool
	 */
	private static function has_id( array $nodes, string $id ): bool {
		return null !== self::key_of( $nodes, $id );
	}

	/**
	 * The key of the node with this `@id`.
	 *
	 * @param array<int|string, mixed> $nodes Nodes.
	 * @param string                   $id    `@id`.
	 * @return int|string|null
	 */
	private static function key_of( array $nodes, string $id ) {
		foreach ( $nodes as $key => $node ) {
			if ( is_array( $node ) && isset( $node['@id'] ) && (string) $node['@id'] === $id ) {
				return $key;
			}
		}

		return null;
	}

	/**
	 * Point references (`{ "@id": … }`) at other ids.
	 *
	 * @param array<int|string, mixed>   $value Node or part of one.
	 * @param array<string, string|null> $map  Old id to new id; null removes the reference.
	 * @return array<int|string, mixed>
	 */
	private static function remap( array $value, array $map ): array {
		foreach ( $value as $key => $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}
			// A reference is an array whose only key is `@id`.
			if ( 1 === count( $part ) && isset( $part['@id'] ) && is_string( $part['@id'] ) && array_key_exists( $part['@id'], $map ) ) {
				if ( null === $map[ $part['@id'] ] ) {
					unset( $value[ $key ] );
				} else {
					$value[ $key ]['@id'] = $map[ $part['@id'] ];
				}
				continue;
			}
			$value[ $key ] = self::remap( $part, $map );
		}

		return $value;
	}

	/**
	 * Combine two nodes with the same `@id`: the first node's values win, types are joined, and missing properties are filled in.
	 *
	 * @since 1.15.2
	 *
	 * @param array<string, mixed> $base  The node already in the graph.
	 * @param array<string, mixed> $extra The node to add to it.
	 * @return array<string, mixed>
	 */
	public static function merge_node( array $base, array $extra ): array {
		$types = array_values( array_unique( array_merge( (array) ( $base['@type'] ?? array() ), (array) ( $extra['@type'] ?? array() ) ) ) );
		foreach ( $extra as $key => $value ) {
			if ( '@type' === $key ) {
				continue;
			}
			if ( ! isset( $base[ $key ] ) || '' === $base[ $key ] || array() === $base[ $key ] ) {
				$base[ $key ] = $value;
			}
		}
		$base['@type'] = 1 === count( $types ) ? $types[0] : $types;

		return $base;
	}

	/**
	 * Remove null, empty-string and empty-array values, at every depth.
	 *
	 * @since 1.15.2
	 *
	 * @param array<int|string, mixed> $data Data.
	 * @return array<int|string, mixed>
	 */
	public static function strip_empty( array $data ): array {
		foreach ( $data as $k => $v ) {
			if ( is_array( $v ) ) {
				$data[ $k ] = self::strip_empty( $v );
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
