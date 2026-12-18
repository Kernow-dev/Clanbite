<?php
/**
 * Open Graph and X (Twitter) card tags: the preview a link gets on Facebook, X, LinkedIn, WhatsApp, Discord, Slack, Telegram and more.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

/**
 * One implementation of the tags every Clanbite plugin prints for a shareable page (a profile, a team, a match, a forum topic, a product,
 * a help article, a feed post), so each gets the same complete set and a third party changes them in one place.
 *
 * Facebook, LinkedIn, WhatsApp, Discord, Slack and Telegram read Open Graph (`og:`). X reads its own `twitter:` tags and falls back to `og:`.
 * Instagram does not preview links in posts or comments (a link sticker in a story uses the same Open Graph tags).
 *
 * When Yoast SEO, Rank Math, All in One SEO or SEOPress is active it writes these tags for the pages it knows about, so nothing is printed
 * beside it; {@see \clanbite_seo_filter()} gives it the right values for a page it does not know (a forum topic). A page that is not a
 * WordPress page at all (the feed post share address) passes `force`.
 *
 * Filters: `clanbite_social_tags_args` (the values), `clanbite_social_tags` (the finished tags), `clanbite_seo_default_image` (the picture
 * used when a page has none), `clanbite_seo_twitter_site` (the site's X handle, for `twitter:site`).
 */
final class Social_Tags {

	/**
	 * The picture used when a page has none of its own: the site icon, else the custom logo.
	 *
	 * @since 1.15.2
	 *
	 * @return array{url: string, width: int, height: int, alt: string}|null
	 */
	public static function default_image(): ?array {
		$image = null;
		$icon  = (int) get_option( 'site_icon' );
		$logo  = (int) get_theme_mod( 'custom_logo' );
		foreach ( array( $icon, $logo ) as $id ) {
			if ( $id > 0 ) {
				$src = wp_get_attachment_image_src( $id, 'full' );
				if ( is_array( $src ) && '' !== (string) $src[0] ) {
					$image = array(
						'url'    => (string) $src[0],
						'width'  => (int) $src[1],
						'height' => (int) $src[2],
						'alt'    => (string) get_bloginfo( 'name', 'display' ),
					);
					break;
				}
			}
		}

		/**
		 * Filters the picture used in a link preview when the page has none of its own.
		 *
		 * @since 1.15.2
		 *
		 * @param array{url: string, width: int, height: int, alt: string}|null $image Picture (null for none).
		 */
		$image = apply_filters( 'clanbite_seo_default_image', $image );

		return is_array( $image ) && ! empty( $image['url'] ) ? $image : null;
	}

	/**
	 * Normalise a picture given as an address, an attachment ID or an array.
	 *
	 * @since 1.15.2
	 *
	 * @param mixed $image Address, attachment ID or `array( url, width, height, alt )`.
	 * @return array{url: string, width: int, height: int, alt: string}|null
	 */
	public static function image( $image ): ?array {
		if ( is_int( $image ) || ( is_string( $image ) && ctype_digit( $image ) ) ) {
			$src = wp_get_attachment_image_src( (int) $image, 'large' );
			if ( ! is_array( $src ) ) {
				return null;
			}

			return array(
				'url'    => (string) $src[0],
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
				'alt'    => trim( (string) get_post_meta( (int) $image, '_wp_attachment_image_alt', true ) ),
			);
		}
		if ( is_string( $image ) && '' !== $image ) {
			return array(
				'url'    => $image,
				'width'  => 0,
				'height' => 0,
				'alt'    => '',
			);
		}
		if ( is_array( $image ) && ! empty( $image['url'] ) ) {
			return array(
				'url'    => (string) $image['url'],
				'width'  => (int) ( $image['width'] ?? 0 ),
				'height' => (int) ( $image['height'] ?? 0 ),
				'alt'    => (string) ( $image['alt'] ?? '' ),
			);
		}

		return null;
	}

	/**
	 * The tags for a page, as HTML.
	 *
	 * @since 1.15.2
	 *
	 * @param array<string, mixed> $args {
	 *     The page.
	 *
	 *     @type string $title          Title.
	 *     @type string $description    Description (plain text).
	 *     @type string $url            Canonical address.
	 *     @type string $type           `website`, `article`, `profile` or `product`.
	 *     @type mixed  $image          Address, attachment ID or `array( url, width, height, alt )`.
	 *     @type string $published_time ISO 8601 date (articles).
	 *     @type string $modified_time  ISO 8601 date (articles).
	 *     @type string $author         Author's name (articles).
	 *     @type array  $extra          More tags: `property` => `content` (for example `product:price:amount`).
	 *     @type bool   $force          Print even when an SEO plugin is active (the page is not one it knows).
	 *     @type bool   $virtual        The page is shown by another page (a forum topic, a player): print beside an SEO plugin that cannot be given its values.
	 *     @type bool   $description_tag Also print `<meta name="description">` (default true when no SEO plugin is active).
	 * }
	 * @return string
	 */
	public static function html( array $args ): string {
		// An SEO plugin writes the tags for the pages it knows. A virtual page (a forum topic or a player under the Forums or Players page) is one
		// it describes as the page that shows it: Yoast SEO, Rank Math and All in One SEO are given the right values (see Seo_Bridge), so nothing is
		// printed beside them. Any other SEO plugin cannot be told, so Clanbite's own tags are printed for such a page (they come first in the head).
		if ( empty( $args['force'] ) && Schema::seo_plugin_active() && ( empty( $args['virtual'] ) || Schema::seo_plugin_bridged() ) ) {
			return '';
		}

		/**
		 * Filters the values the link preview tags are built from.
		 *
		 * @since 1.15.2
		 *
		 * @param array<string, mixed> $args The page (see {@see Social_Tags::html()}).
		 */
		$args  = (array) apply_filters( 'clanbite_social_tags_args', $args );
		$title = wp_strip_all_tags( html_entity_decode( (string) ( $args['title'] ?? '' ), ENT_QUOTES, 'UTF-8' ) );
		$url   = (string) ( $args['url'] ?? '' );
		if ( '' === $title || '' === $url ) {
			return '';
		}
		$desc = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $args['description'] ?? '' ) ) ) );
		// A preview with no description is a bare title; the site's tagline is better than nothing.
		if ( '' === $desc ) {
			$desc = trim( wp_strip_all_tags( (string) get_bloginfo( 'description', 'display' ) ) );
		}
		if ( '' === $desc ) {
			/* translators: 1: Title of the page, 2: Site name. */
			$desc = sprintf( __( '%1$s on %2$s.', 'clanbite' ), $title, wp_strip_all_tags( (string) get_bloginfo( 'name', 'display' ) ) );
		}
		$desc  = wp_html_excerpt( $desc, 200, '…' );
		$type  = in_array( (string) ( $args['type'] ?? 'website' ), array( 'website', 'article', 'profile', 'product' ), true ) ? (string) $args['type'] : 'website';
		$image = self::image( $args['image'] ?? null ) ?? self::default_image();

		$tags = array();
		$meta = static function ( string $attr, string $name, string $content ) use ( &$tags ): void {
			if ( '' !== $content ) {
				$tags[] = '<meta ' . $attr . '="' . esc_attr( $name ) . '" content="' . esc_attr( $content ) . '" />';
			}
		};
		if ( '' !== $desc && ( ! isset( $args['description_tag'] ) || $args['description_tag'] ) ) {
			$meta( 'name', 'description', $desc );
		}
		$meta( 'property', 'og:type', $type );
		$meta( 'property', 'og:title', $title );
		$meta( 'property', 'og:description', $desc );
		$tags[] = '<meta property="og:url" content="' . esc_url( $url ) . '" />';
		$meta( 'property', 'og:site_name', (string) get_bloginfo( 'name', 'display' ) );
		$meta( 'property', 'og:locale', str_replace( '-', '_', (string) get_locale() ) );
		if ( null !== $image ) {
			$tags[] = '<meta property="og:image" content="' . esc_url( $image['url'] ) . '" />';
			if ( $image['width'] > 0 && $image['height'] > 0 ) {
				$meta( 'property', 'og:image:width', (string) $image['width'] );
				$meta( 'property', 'og:image:height', (string) $image['height'] );
			}
			$meta( 'property', 'og:image:alt', '' !== $image['alt'] ? $image['alt'] : $title );
		}
		if ( 'article' === $type ) {
			$meta( 'property', 'article:published_time', (string) ( $args['published_time'] ?? '' ) );
			$meta( 'property', 'article:modified_time', (string) ( $args['modified_time'] ?? '' ) );
			$meta( 'property', 'article:author', (string) ( $args['author'] ?? '' ) );
		}
		foreach ( (array) ( $args['extra'] ?? array() ) as $property => $content ) {
			$meta( 'property', (string) $property, (string) $content );
		}

		// X: a large card when there is a picture. It would fall back to og:, but its own tags are what it reads first.
		$meta( 'name', 'twitter:card', null !== $image ? 'summary_large_image' : 'summary' );
		$meta( 'name', 'twitter:title', $title );
		$meta( 'name', 'twitter:description', $desc );
		if ( null !== $image ) {
			$tags[] = '<meta name="twitter:image" content="' . esc_url( $image['url'] ) . '" />';
			$meta( 'name', 'twitter:image:alt', '' !== $image['alt'] ? $image['alt'] : $title );
		}

		/**
		 * Filters the handle of the site's X (Twitter) account, printed as `twitter:site` (for example `@clanbite`).
		 *
		 * @since 1.15.2
		 *
		 * @param string $handle Default empty (nothing printed).
		 */
		$site = (string) apply_filters( 'clanbite_seo_twitter_site', '' );
		if ( '' !== $site ) {
			$meta( 'name', 'twitter:site', '@' . ltrim( $site, '@' ) );
		}

		/**
		 * Filters the finished link preview tags.
		 *
		 * @since 1.15.2
		 *
		 * @param string[]             $tags One tag per entry (complete `<meta … />` elements).
		 * @param array<string, mixed> $args The page.
		 */
		$tags = (array) apply_filters( 'clanbite_social_tags', $tags, $args );

		return implode( "\n", array_filter( array_map( 'strval', $tags ) ) ) . "\n";
	}
}
