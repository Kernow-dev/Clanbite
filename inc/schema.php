<?php
/**
 * Structured data helpers for every Clanbite plugin. The work is done by {@see \Kernowdev\Clanbite\Schema}.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'clanbite_schema_add' ) ) {
	/**
	 * Queue schema.org nodes for the page being served.
	 *
	 * Call it from the `clanbite_schema_collect` action. Clanbite prints the nodes as one graph, or merges them into the graph of Yoast SEO,
	 * Rank Math or All in One SEO, so never print JSON-LD yourself. Give every node an `@id` (the page address plus a fragment such as
	 * `#product`) so other nodes can point to it.
	 *
	 * @since 1.15.2
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes, each an associative array with at least `@type`.
	 * @return void
	 */
	function clanbite_schema_add( array $nodes ): void {
		\Kernowdev\Clanbite\Schema::add( $nodes );
	}
}

if ( ! function_exists( 'clanbite_schema_site_id' ) ) {
	/**
	 * The `@id` of the site's `WebSite` or `Organization` node (shared with Yoast SEO, Rank Math and All in One SEO).
	 *
	 * @since 1.15.2
	 *
	 * @param string $which `website` or `organization`.
	 * @return string
	 */
	function clanbite_schema_site_id( string $which = 'website' ): string {
		return \Kernowdev\Clanbite\Schema::site_id( $which );
	}
}

if ( ! function_exists( 'clanbite_seo_plugin_active' ) ) {
	/**
	 * Whether a well-known SEO plugin is active (it writes titles, descriptions and social tags itself).
	 *
	 * @since 1.15.2
	 *
	 * @return bool
	 */
	function clanbite_seo_plugin_active(): bool {
		return \Kernowdev\Clanbite\Schema::seo_plugin_active();
	}
}

if ( ! function_exists( 'clanbite_schema_page_nodes' ) ) {
	/**
	 * The nodes every page has: a `WebPage` (or a more specific page type) and, when given trail items, its `BreadcrumbList`.
	 *
	 * An SEO plugin prints its own `WebPage` with the same `@id` (`{url}#webpage`); Clanbite combines the two, so the page type and
	 * main entity are added to it instead of a second page node appearing.
	 *
	 * @since 1.15.2
	 *
	 * @param array<string, mixed> $args {
	 *     The page.
	 *
	 *     @type string                          $url         Canonical address.
	 *     @type string                          $name        Page title.
	 *     @type string                          $description Description.
	 *     @type string|string[]                 $type        Page type or types, default `WebPage` (`CollectionPage`, `ProfilePage`, `ItemPage`…).
	 *     @type string                          $main        `@id` of the main entity on the page.
	 *     @type string                          $image       Main image address.
	 *     @type array<int, array{0:string,1:string}> $trail  Breadcrumb trail: `[ name, url ]` pairs from the home page to the current page.
	 * }
	 * @return array<int, array<string, mixed>>
	 */
	function clanbite_schema_page_nodes( array $args ): array {
		$url   = (string) ( $args['url'] ?? '' );
		$base  = '' !== $url ? $url : home_url( '/' );
		$types = (array) ( $args['type'] ?? 'WebPage' );
		if ( ! in_array( 'WebPage', $types, true ) && ! preg_grep( '/Page$/', $types ) ) {
			array_unshift( $types, 'WebPage' );
		}
		$page = array(
			'@type'       => 1 === count( $types ) ? $types[0] : array_values( $types ),
			'@id'         => $base . '#webpage',
			'url'         => $url,
			'name'        => (string) ( $args['name'] ?? '' ),
			'description' => (string) ( $args['description'] ?? '' ),
			'isPartOf'    => array( '@id' => clanbite_schema_site_id( 'website' ) ),
			'mainEntity'  => ! empty( $args['main'] ) ? array( '@id' => (string) $args['main'] ) : null,
		);
		if ( ! empty( $args['image'] ) ) {
			$page['primaryImageOfPage'] = array(
				'@type' => 'ImageObject',
				'url'   => (string) $args['image'],
			);
		}
		$nodes = array( $page );

		$trail = array_values( array_filter( (array) ( $args['trail'] ?? array() ), static fn( $i ) => is_array( $i ) && isset( $i[0], $i[1] ) ) );
		if ( count( $trail ) > 1 ) {
			$items = array();
			foreach ( $trail as $position => $item ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $position + 1,
					'name'     => wp_strip_all_tags( (string) $item[0] ),
					'item'     => (string) $item[1],
				);
			}
			$nodes[]                = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $base . '#breadcrumb',
				'itemListElement' => $items,
			);
			$nodes[0]['breadcrumb'] = array( '@id' => $base . '#breadcrumb' );
		}

		/**
		 * Filters the page and breadcrumb nodes built for a Clanbite page.
		 *
		 * @since 1.15.2
		 *
		 * @param array<int, array<string, mixed>> $nodes The `WebPage` (first) and, when a trail was given, the `BreadcrumbList`.
		 * @param array<string, mixed>             $args  The page description passed to the helper.
		 */
		return (array) apply_filters( 'clanbite_schema_page_nodes', $nodes, $args );
	}
}

if ( ! function_exists( 'clanbite_seo_filter' ) ) {
	/**
	 * Change what an SEO plugin (Yoast SEO, Rank Math, All in One SEO) prints for a page it cannot know about, such as a forum topic.
	 *
	 * @since 1.15.2
	 *
	 * @param string   $field    `title`, `description`, `canonical`, `og_title`, `og_description`, `og_url` or `og_image`.
	 * @param callable $callback Receives the plugin's value, returns the value for this page (the value it was given when the page is not yours).
	 * @return void
	 */
	function clanbite_seo_filter( string $field, callable $callback ): void {
		\Kernowdev\Clanbite\Seo_Bridge::filter( $field, $callback );
	}
}

if ( ! function_exists( 'clanbite_seo_robots' ) ) {
	/**
	 * Change the robots directives of a page for WordPress and for All in One SEO (which does not read WordPress's `wp_robots`).
	 *
	 * @since 1.15.2
	 *
	 * @param callable $callback Receives the directives array (`'noindex' => true` style, as `wp_robots` has it) and returns it.
	 * @return void
	 */
	function clanbite_seo_robots( callable $callback ): void {
		\Kernowdev\Clanbite\Seo_Bridge::robots( $callback );
	}
}

if ( ! function_exists( 'clanbite_social_tags' ) ) {
	/**
	 * The Open Graph and X card tags that give a shared link its preview (title, description, picture) on Facebook, X, LinkedIn, WhatsApp, Discord, Slack and Telegram.
	 *
	 * Returns nothing when an SEO plugin is active (it writes the tags itself) unless `force` is set. Print the result in `wp_head`; never write `og:` tags by hand.
	 * Pass the picture as an address, an attachment ID or `array( url, width, height, alt )`; the site icon is used when there is none.
	 *
	 * @since 1.15.2
	 *
	 * @param array<string, mixed> $args `title`, `description`, `url`, `type` (`website`, `article`, `profile`, `product`), `image`, `published_time`, `modified_time`, `author`, `extra`, `force`.
	 * @return string The tags (already escaped), one per line.
	 */
	function clanbite_social_tags( array $args ): string {
		return \Kernowdev\Clanbite\Social_Tags::html( $args );
	}
}
