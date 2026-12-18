<?php
/**
 * One place to change an SEO plugin's title, description, canonical address and social tags for a page the plugin cannot know about.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

/**
 * A forum topic or a player profile is not a WordPress page of its own: it is shown by the Forums or Players page. Yoast SEO, Rank Math
 * and All in One SEO therefore describe the wrong page (the same title and canonical address for every topic) unless they are told.
 *
 * Add-ons call {@see clanbite_seo_filter()} once per field with a callback that returns the right value for the current page (or the
 * value it was given, for a page that is not theirs). This class attaches the callback to each plugin's own filter, so no add-on needs to
 * know their names. Without an SEO plugin nothing is attached; Clanbite prints these tags itself.
 *
 * Fields: `title`, `description`, `canonical`, `og_title`, `og_description`, `og_url`.
 */
final class Seo_Bridge {

	/**
	 * The filter each SEO plugin offers for a field.
	 *
	 * @return array<string, string[]>
	 */
	public static function hooks(): array {
		$hooks = array(
			'title'          => array( 'wpseo_title', 'wpseo_twitter_title', 'rank_math/frontend/title', 'aioseo_title' ),
			'description'    => array( 'wpseo_metadesc', 'wpseo_twitter_description', 'rank_math/frontend/description', 'aioseo_description' ),
			'canonical'      => array( 'wpseo_canonical', 'rank_math/frontend/canonical', 'aioseo_canonical_url' ),
			'og_title'       => array( 'wpseo_opengraph_title', 'rank_math/opengraph/facebook/og_title', 'rank_math/opengraph/twitter/twitter_title', 'aioseo_facebook_title', 'aioseo_twitter_title' ),
			'og_description' => array( 'wpseo_opengraph_desc', 'rank_math/opengraph/facebook/og_description', 'rank_math/opengraph/twitter/twitter_description', 'aioseo_facebook_description', 'aioseo_twitter_description' ),
			'og_url'         => array( 'wpseo_opengraph_url', 'rank_math/opengraph/facebook/og_url', 'aioseo_facebook_url' ),
		);

		/**
		 * Filters the names of the SEO plugin filters Clanbite attaches page values to.
		 *
		 * @param array<string, string[]> $hooks Field (`title`, `description`, `canonical`, `og_title`, `og_description`, `og_url`) to filter names.
		 */
		return (array) apply_filters( 'clanbite_seo_bridge_hooks', $hooks );
	}

	/**
	 * Attach a callback to every SEO plugin's filter for a field.
	 *
	 * @param string   $field    One of the fields above.
	 * @param callable $callback Receives the plugin's value and returns the value for this page.
	 * @param int      $priority Priority (late, so it runs after the plugin's own work).
	 * @return void
	 */
	public static function filter( string $field, callable $callback, int $priority = 100 ): void {
		foreach ( self::hooks()[ $field ] ?? array() as $hook ) {
			add_filter( $hook, $callback, $priority, 1 );
		}
	}

	/**
	 * Attach a callback to the robots filter of every SEO plugin (WordPress's own `wp_robots` is not read by All in One SEO).
	 *
	 * @param callable $callback Receives the directives array and returns it.
	 * @return void
	 */
	public static function robots( callable $callback ): void {
		add_filter( 'wp_robots', $callback, 20, 1 );
		// All in One SEO joins the values of its array, so a directive is the string itself (`noindex`), not `true`.
		add_filter(
			'aioseo_robots_meta',
			static function ( $robots ) use ( $callback ) {
				if ( ! is_array( $robots ) ) {
					return $robots;
				}
				$changed = (array) $callback( $robots );
				foreach ( $changed as $key => $value ) {
					if ( true === $value ) {
						$changed[ $key ] = (string) $key;
					}
				}

				return $changed;
			},
			20,
			1
		);
	}
}
