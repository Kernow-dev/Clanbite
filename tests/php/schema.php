<?php
/**
 * Structured data engine: nodes from every plugin become one graph, nodes with the same `@id` are combined, the graph is merged into
 * Yoast SEO, Rank Math or All in One SEO instead of printing a second one, and every step has a filter. Run: `php tests/php/schema.php`
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Schema;

do_action( 'init' );

$t->ok( 'the helpers exist', function_exists( 'clanbite_schema_add' ) && function_exists( 'clanbite_schema_page_nodes' ) && function_exists( 'clanbite_schema_site_id' ) && function_exists( 'clanbite_seo_plugin_active' ) );
$t->ok( 'the site ids are the ones SEO plugins use', home_url( '/' ) . '#website' === clanbite_schema_site_id() && home_url( '/' ) . '#organization' === clanbite_schema_site_id( 'organization' ) );

// Nodes combine by @id: types join, existing values win, gaps are filled.
$merged = Schema::merge_node(
	array( '@type' => 'WebPage', '@id' => 'u#webpage', 'name' => 'Theirs' ),
	array( '@type' => 'ProfilePage', '@id' => 'u#webpage', 'name' => 'Ours', 'mainEntity' => array( '@id' => 'u#person' ) )
);
$t->ok( 'two nodes with one @id become one, with both types', array( 'WebPage', 'ProfilePage' ) === $merged['@type'] );
$t->ok( 'the first name wins and missing properties are added', 'Theirs' === $merged['name'] && 'u#person' === $merged['mainEntity']['@id'] );
$t->ok( 'the same type is not repeated', 'WebPage' === Schema::merge_node( array( '@type' => 'WebPage' ), array( '@type' => 'WebPage' ) )['@type'] );

// Empty values go, zero stays.
$clean = Schema::strip_empty( array( 'a' => '', 'b' => null, 'c' => array(), 'd' => 0, 'e' => array( 'f' => '', 'g' => 'x' ), 'h' => false ) );
$t->ok( 'empty values are removed at every depth but 0 and false stay', array( 'd' => 0, 'e' => array( 'g' => 'x' ), 'h' => false ) === $clean, $clean );

// Page helper: page node, breadcrumbs and the filter.
$nodes = clanbite_schema_page_nodes(
	array(
		'url'         => 'https://example.test/x/',
		'name'        => 'X',
		'description' => 'About X',
		'type'        => 'CollectionPage',
		'main'        => 'https://example.test/x/#list',
		'trail'       => array( array( 'Home', 'https://example.test/' ), array( 'X', 'https://example.test/x/' ) ),
	)
);
$t->ok( 'the page node has the shared #webpage id and points at the site', 'https://example.test/x/#webpage' === $nodes[0]['@id'] && clanbite_schema_site_id() === $nodes[0]['isPartOf']['@id'] && 'CollectionPage' === $nodes[0]['@type'] );
$t->ok( 'a trail becomes a BreadcrumbList linked from the page', 'BreadcrumbList' === $nodes[1]['@type'] && 2 === count( $nodes[1]['itemListElement'] ) && 1 === $nodes[1]['itemListElement'][0]['position'] && ( $nodes[1]['@id'] ?? 'x' ) === ( $nodes[0]['breadcrumb']['@id'] ?? 'y' ) );
$t->ok( 'one crumb is not a trail', 1 === count( clanbite_schema_page_nodes( array( 'url' => 'u', 'trail' => array( array( 'Home', 'h' ) ) ) ) ) );
$t->ok( 'a plain page gets the WebPage type', 'WebPage' === clanbite_schema_page_nodes( array( 'url' => 'u' ) )[0]['@type'] );
add_filter( 'clanbite_schema_page_nodes', static fn( array $n ) => array_merge( $n, array( array( '@type' => 'Thing', '@id' => 'extra' ) ) ) );
$t->ok( 'the page nodes can be changed by a filter', 'Thing' === end( clanbite_schema_page_nodes( array( 'url' => 'u' ) ) )['@type'] );
remove_all_filters( 'clanbite_schema_page_nodes' );

// The queue and the final graph.
$queue = new ReflectionProperty( Schema::class, 'queue' );
$queue->setAccessible( true );
$collected = new ReflectionProperty( Schema::class, 'collected' );
$collected->setAccessible( true );
$reset = static function () use ( $queue, $collected ): void {
	$queue->setValue( null, array() );
	$collected->setValue( null, true ); // The collect action is not what is under test here.
};
$reset();
clanbite_schema_add( array( array( '@type' => 'Product', '@id' => 'p#product', 'name' => 'P', 'description' => '' ), array( 'no' => 'type' ), 'junk' ) );
clanbite_schema_add( array( array( '@type' => 'Product', '@id' => 'p#product', 'sku' => 'S1' ) ) );
$graph = Schema::graph();
$t->ok( 'only real nodes are kept', 1 === count( $graph ), $graph );
$t->ok( 'the same node queued twice is combined and empty values are dropped', 'S1' === $graph[0]['sku'] && 'P' === $graph[0]['name'] && ! isset( $graph[0]['description'] ) );
add_filter( 'clanbite_schema_graph', static fn( array $n ) => array_merge( $n, array( array( '@type' => 'Brand', '@id' => 'b', 'name' => 'B' ) ) ) );
$t->ok( 'the whole graph can be filtered', 2 === count( Schema::graph() ) );
remove_all_filters( 'clanbite_schema_graph' );

// Merging into an SEO plugin's graph (Yoast and All in One SEO give a list, Rank Math an array keyed by name).
add_filter( 'clanbite_schema_bridge', static fn() => 'yoast' );
$queue->setValue( null, array() );
clanbite_schema_add( array( array( '@type' => 'ProfilePage', '@id' => 'u#webpage', 'mainEntity' => array( '@id' => 'u#person' ) ), array( '@type' => 'Person', '@id' => 'u#person', 'name' => 'Rook' ) ) );
$yoast = array(
	array( '@type' => 'WebSite', '@id' => clanbite_schema_site_id() ),
	array( '@type' => 'WebPage', '@id' => 'u#webpage', 'name' => 'Rook page' ),
);
$out = Schema::merge_yoast( $yoast );
$t->ok( 'with Yoast the page node is combined, not repeated', 3 === count( $out ) && array( 'WebPage', 'ProfilePage' ) === $out[1]['@type'] && 'Rook page' === $out[1]['name'] && 'u#person' === $out[1]['mainEntity']['@id'], $out );
$t->ok( 'and the new entity is added to the same graph', 'Person' === $out[2]['@type'] );
remove_all_filters( 'clanbite_schema_bridge' );
add_filter( 'clanbite_schema_bridge', static fn() => 'rankmath' );
$rm  = Schema::merge_rank_math( array( 'WebPage' => array( '@type' => 'WebPage', '@id' => 'u#webpage' ), 'website' => array( '@type' => 'WebSite', '@id' => 'w' ) ) );
$t->ok( 'with Rank Math the page is combined and others are added by key', array( 'WebPage', 'ProfilePage' ) === $rm['WebPage']['@type'] && in_array( 'Person', array_column( $rm, '@type' ), true ), array_keys( $rm ) );
$t->ok( 'Rank Math with no schema of its own is left alone', array() === Schema::merge_rank_math( array() ) );
remove_all_filters( 'clanbite_schema_bridge' );
add_filter( 'clanbite_schema_bridge', static fn() => 'aioseo' );
$t->ok( 'with All in One SEO the nodes join its list', 3 === count( Schema::merge_aioseo( array( array( '@type' => 'WebSite' ), array( '@type' => 'WebPage', '@id' => 'u#webpage' ) ) ) ) );
$t->ok( 'an SEO plugin that is not the bridge is not touched', array( 'x' ) === Schema::merge_yoast( array( 'x' ) ) );
remove_all_filters( 'clanbite_schema_bridge' );

// A virtual page (a forum topic or a player under the Forums or Players page): the SEO plugin describes the real page, Clanbite's page
// node is folded into it, the breadcrumbs are replaced and the site references follow the plugin's own ids (Yoast's organisation id differs).
add_filter( 'clanbite_schema_bridge', static fn() => 'yoast' );
$queue->setValue( null, array() );
$base = 'https://example.test/forums/';
$url  = 'https://example.test/forums/zz/topic/';
clanbite_schema_add(
	array_merge(
		clanbite_schema_page_nodes(
			array(
				'url'   => $url,
				'name'  => 'The topic',
				'type'  => 'WebPage',
				'main'  => $url . '#discussion',
				'trail' => array( array( 'Home', 'https://example.test/' ), array( 'Forums', $base ), array( 'The topic', $url ) ),
			)
		),
		array( array( '@type' => 'DiscussionForumPosting', '@id' => $url . '#discussion', 'headline' => 'The topic', 'publisher' => array( '@id' => clanbite_schema_site_id( 'organization' ) ) ) )
	)
);
$org  = 'https://example.test/#/schema/organization/abc123';
$yoast = array(
	array( '@type' => 'WebPage', '@id' => $base, 'url' => $base, 'name' => 'Forums', 'isPartOf' => array( '@id' => 'https://example.test/#website' ), 'breadcrumb' => array( '@id' => $base . '#breadcrumb' ) ),
	array( '@type' => 'BreadcrumbList', '@id' => $base . '#breadcrumb', 'itemListElement' => array( array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Forums' ) ) ),
	array( '@type' => 'WebSite', '@id' => 'https://example.test/#website', 'publisher' => array( '@id' => $org ) ),
	array( '@type' => 'Organization', '@id' => $org, 'name' => 'Site' ),
);
$out   = Schema::merge_yoast( $yoast );
$pages = array_values( array_filter( $out, static fn( $n ) => in_array( 'WebPage', (array) $n['@type'], true ) ) );
$crumbs = array_values( array_filter( $out, static fn( $n ) => 'BreadcrumbList' === $n['@type'] ) );
$post  = array_values( array_filter( $out, static fn( $n ) => 'DiscussionForumPosting' === $n['@type'] ) )[0] ?? array();
$t->ok( 'a virtual page is folded into the plugin\'s one page node (no second WebPage)', 1 === count( $pages ) && $base === $pages[0]['@id'], array_column( $out, '@type' ) );
$t->ok( 'which now describes the topic, not the Forums page', $url === $pages[0]['url'] && 'The topic' === $pages[0]['name'] && $url . '#discussion' === $pages[0]['mainEntity']['@id'] );
$t->ok( 'there is still one BreadcrumbList, with the topic trail', 1 === count( $crumbs ) && 3 === count( $crumbs[0]['itemListElement'] ) && $base . '#breadcrumb' === $crumbs[0]['@id'], $crumbs );
$t->ok( 'references to the site follow the plugin\'s own organisation id', $org === ( $post['publisher']['@id'] ?? '' ), $post );
$t->ok( 'the topic points at the plugin\'s page id', $base === ( $post['mainEntityOfPage']['@id'] ?? $base ) );

// Yoast on a site with no organisation set (a fresh install): there is no publisher to point at, so the reference is dropped, not left dangling.
$queue->setValue( null, array() );
clanbite_schema_add(
	array_merge(
		clanbite_schema_page_nodes( array( 'url' => 'https://example.test/product/x/', 'name' => 'X', 'type' => 'ItemPage', 'main' => 'https://example.test/product/x/#product' ) ),
		array( array( '@type' => 'Product', '@id' => 'https://example.test/product/x/#product', 'name' => 'X', 'mainEntityOfPage' => array( '@id' => 'https://example.test/product/x/#webpage' ), 'offers' => array( '@type' => 'Offer', 'seller' => array( '@id' => clanbite_schema_site_id( 'organization' ) ) ) ) )
	)
);
$bare = array(
	array( '@type' => 'WebPage', '@id' => 'https://example.test/product/x/', 'url' => 'https://example.test/product/x/', 'isPartOf' => array( '@id' => 'https://example.test/#website' ) ),
	array( '@type' => 'WebSite', '@id' => 'https://example.test/#website' ),
);
$out  = Schema::merge_yoast( $bare );
$prod = array_values( array_filter( $out, static fn( $n ) => 'Product' === $n['@type'] ) )[0] ?? array();
$page = $out[0];
$t->ok( 'a real page the plugin already described gets the item page type and main entity', array( 'WebPage', 'ItemPage' ) === $page['@type'] && 'https://example.test/product/x/#product' === $page['mainEntity']['@id'], $page );
$t->ok( 'the product points at the plugin\'s page id', 'https://example.test/product/x/' === ( $prod['mainEntityOfPage']['@id'] ?? '' ), $prod );
$t->ok( 'and a reference to an organisation that does not exist is dropped', ! isset( $prod['offers']['seller'] ), $prod['offers'] ?? null );
$t->ok( 'no WebPage was added beside the plugin\'s', 1 === count( array_filter( $out, static fn( $n ) => in_array( 'WebPage', (array) $n['@type'], true ) ) ) );
remove_all_filters( 'clanbite_schema_bridge' );

// Output: one script, with the site and organisation added when nothing else has them.
$reset();
clanbite_schema_add( array( array( '@type' => 'Product', '@id' => 'p#product', 'name' => 'P' ) ) );
$printed = new ReflectionProperty( Schema::class, 'printed' );
$printed->setAccessible( true );
$printed->setValue( null, false );
add_filter( 'clanbite_schema_bridge', '__return_empty_string' );
ob_start();
Schema::print_standalone();
$html = (string) ob_get_clean();
$t->ok( 'without a bridge it prints one JSON-LD script', 1 === substr_count( $html, 'application/ld+json' ) && str_contains( $html, '"@type":"Product"' ), $html );
preg_match( '#<script[^>]*>(.*)</script>#s', $html, $m );
$json = json_decode( (string) ( $m[1] ?? '' ), true );
$types = array_map( static fn( $n ) => $n['@type'], (array) ( $json['@graph'] ?? array() ) );
$t->ok( 'the script is valid JSON with the site and organisation nodes first', 'https://schema.org' === ( $json['@context'] ?? '' ) && array( 'WebSite', 'Organization', 'Product' ) === $types, $types );
$printed->setValue( null, false );
add_filter( 'clanbite_seo_output_site_graph', '__return_false' );
ob_start();
Schema::print_standalone();
$html = (string) ob_get_clean();
$t->ok( 'the site nodes can be left out', ! str_contains( $html, '"WebSite"' ) );
remove_filter( 'clanbite_seo_output_site_graph', '__return_false' );
$printed->setValue( null, false );
add_filter( 'clanbite_schema_enabled', '__return_false' );
ob_start();
Schema::print_standalone();
$t->ok( 'the master switch stops all output', '' === (string) ob_get_clean() );
remove_filter( 'clanbite_schema_enabled', '__return_false' );
remove_all_filters( 'clanbite_schema_bridge' );

// An SEO plugin that was meant to take the graph but printed none: it is printed in the footer.
$printed->setValue( null, false );
$merged = new ReflectionProperty( Schema::class, 'merged' );
$merged->setAccessible( true );
$merged->setValue( null, false );
add_filter( 'clanbite_schema_bridge', static fn() => 'yoast' );
ob_start();
Schema::print_standalone();
$t->ok( 'with a bridge nothing is printed in the head', '' === (string) ob_get_clean() );
ob_start();
Schema::print_fallback();
$t->ok( 'but if the plugin printed none the footer carries the graph', str_contains( (string) ob_get_clean(), '"Product"' ) );
$printed->setValue( null, false );
$merged->setValue( null, true );
ob_start();
Schema::print_fallback();
$t->ok( 'and not when the plugin took it', '' === (string) ob_get_clean() );
remove_all_filters( 'clanbite_schema_bridge' );

// Link preview tags: the complete set, a description whenever there is none, the site icon as the fallback picture.
$tags = clanbite_social_tags( array( 'title' => 'Rook', 'url' => 'https://example.test/players/rook/', 'type' => 'profile', 'force' => true ) );
$t->ok( 'the preview has Open Graph and an X card with title and address', str_contains( $tags, 'property="og:title" content="Rook"' ) && str_contains( $tags, 'property="og:url"' ) && str_contains( $tags, 'name="twitter:card"' ) && str_contains( $tags, 'name="twitter:title" content="Rook"' ), $tags );
$t->ok( 'a page with no description still gets one', str_contains( $tags, 'property="og:description"' ) && str_contains( $tags, 'name="twitter:description"' ), $tags );
$tags = clanbite_social_tags( array( 'title' => 'Cup final', 'description' => '<p>We won</p>', 'url' => 'https://example.test/x/', 'type' => 'article', 'image' => array( 'url' => 'https://example.test/a.jpg', 'width' => 1200, 'height' => 630, 'alt' => 'The trophy' ), 'published_time' => '2026-12-01T10:00:00+00:00', 'extra' => array( 'product:price:amount' => '9.99' ), 'force' => true ) );
$t->ok( 'a picture gives og:image with its size and description, and a large X card', str_contains( $tags, 'og:image" content="https://example.test/a.jpg"' ) && str_contains( $tags, 'og:image:width" content="1200"' ) && str_contains( $tags, 'og:image:height" content="630"' ) && str_contains( $tags, 'og:image:alt" content="The trophy"' ) && str_contains( $tags, 'twitter:card" content="summary_large_image"' ) && str_contains( $tags, 'twitter:image" content="https://example.test/a.jpg"' ), $tags );
$t->ok( 'the description is plain text and an article has its date', str_contains( $tags, 'og:description" content="We won"' ) && str_contains( $tags, 'article:published_time' ) );
$t->ok( 'extra tags are added', str_contains( $tags, 'property="product:price:amount" content="9.99"' ) );
$t->ok( 'nothing is printed without a title or address', '' === clanbite_social_tags( array( 'title' => '', 'url' => 'u', 'force' => true ) ) && '' === clanbite_social_tags( array( 'title' => 'T', 'url' => '', 'force' => true ) ) );
add_filter( 'clanbite_seo_twitter_site', static fn() => 'clanbite' );
$t->ok( 'the site\'s X handle can be added', str_contains( clanbite_social_tags( array( 'title' => 'T', 'url' => 'https://example.test/', 'force' => true ) ), 'twitter:site" content="@clanbite"' ) );
remove_all_filters( 'clanbite_seo_twitter_site' );
add_filter( 'clanbite_social_tags', static fn( array $t ) => array_merge( $t, array( '<meta name="x-test" content="1" />' ) ) );
$t->ok( 'and the finished tags can be filtered', str_contains( clanbite_social_tags( array( 'title' => 'T', 'url' => 'https://example.test/', 'force' => true ) ), 'x-test' ) );
remove_all_filters( 'clanbite_social_tags' );
$t->ok( 'with an SEO plugin active and no force, nothing is printed beside it', true === Schema::seo_plugin_active() ? '' === clanbite_social_tags( array( 'title' => 'T', 'url' => 'https://example.test/' ) ) : str_contains( clanbite_social_tags( array( 'title' => 'T', 'url' => 'https://example.test/' ) ), 'og:title' ) );

exit( $t->finish() );
