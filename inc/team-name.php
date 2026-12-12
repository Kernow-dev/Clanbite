<?php
/**
 * The team name and address: one place that decides what a team is called and where it lives, wherever Clanbite or an add-on shows it.
 *
 * {@see clanbite_get_team_name()} (text), {@see clanbite_get_team_url()} (address) and {@see clanbite_render_team_name()} (markup, optionally
 * linked) are what every Clanbite screen, notification, REST answer and match uses. A developer who wants to change how teams are shown
 * (a tag, a different name for opponents, another address) hooks `clanbite_team_name` or `clanbite_team_url` once.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'clanbite_get_team_name' ) ) {
	/**
	 * What a team is called.
	 *
	 * Like `get_the_title()`, the result is safe to print inside HTML text (tags are removed and entities stay encoded). Pass `plain`
	 * for a message, a JSON field or an attribute you escape yourself.
	 *
	 * @since 1.15.0
	 *
	 * @param \WP_Post|int|null    $team The team (a post object or ID).
	 * @param array<string, mixed> $args {
	 *     Optional.
	 *
	 *     @type string $context   Where the name is shown (`feed`, `match`, `notification`, `challenge`…), for the filters.
	 *     @type int    $viewer_id Who is looking (default: the signed-in person).
	 *     @type bool   $plain     True for text with the entities decoded (`&amp;` becomes `&`). Escape it where you print it.
	 *     @type string $fallback  Returned when there is no such team. Default empty.
	 *     @type bool   $raw       True to skip the filters and return the stored title (use it for matching, never for showing).
	 * }
	 * @return string The name.
	 */
	function clanbite_get_team_name( $team = 0, array $args = array() ): string {
		$args = array_merge(
			array(
				'context'   => '',
				'viewer_id' => get_current_user_id(),
				'plain'     => false,
				'fallback'  => '',
				'raw'       => false,
			),
			$args
		);
		$post = $team instanceof \WP_Post ? $team : get_post( (int) $team );
		if ( ! $post instanceof \WP_Post || 'clanbite_team' !== $post->post_type ) {
			return (string) $args['fallback'];
		}
		$name = (string) get_the_title( $post );
		if ( empty( $args['raw'] ) ) {
			/**
			 * Filters what a team is called, everywhere Clanbite shows or sends a team name.
			 *
			 * Return plain text; tags are removed afterwards.
			 *
			 * @since 1.15.0
			 *
			 * @param string               $name    The name (as `get_the_title()` gives it).
			 * @param int                  $team_id Team post ID.
			 * @param array<string, mixed> $args    `context`, `viewer_id`, `plain`, `fallback`.
			 * @param \WP_Post             $post    The team.
			 */
			$name    = (string) apply_filters( 'clanbite_team_name', $name, (int) $post->ID, $args, $post );
			$context = sanitize_key( (string) $args['context'] );
			if ( '' !== $context ) {
				/**
				 * Filters what a team is called in one place. The dynamic part is the context.
				 *
				 * @since 1.15.0
				 *
				 * @param string               $name    The name.
				 * @param int                  $team_id Team post ID.
				 * @param array<string, mixed> $args    `context`, `viewer_id`, `plain`, `fallback`.
				 * @param \WP_Post             $post    The team.
				 */
				$name = (string) apply_filters( "clanbite_team_name_{$context}", $name, (int) $post->ID, $args, $post );
			}
			$name = wp_kses( $name, array() );
		}
		if ( ! empty( $args['plain'] ) ) {
			$name = wp_specialchars_decode( $name, ENT_QUOTES );
		}

		return '' !== $name ? $name : (string) $args['fallback'];
	}
}

if ( ! function_exists( 'clanbite_get_team_url' ) ) {
	/**
	 * A team's address.
	 *
	 * @since 1.15.0
	 *
	 * @param \WP_Post|int|null    $team The team.
	 * @param array<string, mixed> $args `context` (where the link is shown) and `viewer_id`.
	 * @return string The address, empty when there is no such team.
	 */
	function clanbite_get_team_url( $team = 0, array $args = array() ): string {
		$post = $team instanceof \WP_Post ? $team : get_post( (int) $team );
		if ( ! $post instanceof \WP_Post || 'clanbite_team' !== $post->post_type ) {
			return '';
		}
		$url = (string) get_permalink( $post );

		/**
		 * Filters a team's address, everywhere Clanbite links to it.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $url     The address.
		 * @param int                  $team_id Team post ID.
		 * @param array<string, mixed> $args    `context`, `viewer_id`.
		 */
		return (string) apply_filters( 'clanbite_team_url', $url, (int) $post->ID, $args );
	}
}

if ( ! function_exists( 'clanbite_render_team_name' ) ) {
	/**
	 * A team's name as markup, optionally linked to the team page.
	 *
	 * Filters: `clanbite_team_name_classes`, `clanbite_team_name_html`. Actions: `clanbite_before_team_name`, `clanbite_after_team_name`.
	 *
	 * @since 1.15.0
	 *
	 * @param \WP_Post|int|null    $team The team.
	 * @param array<string, mixed> $args {
	 *     Optional. Everything {@see clanbite_get_team_name()} takes, and these.
	 *
	 *     @type bool|null $link  Link to the team page (null, the default, links).
	 *     @type string    $tag   `span` (default), `strong`, `div`, `p`, `h1`…`h6` or `a`.
	 *     @type string    $class Extra CSS classes.
	 * }
	 * @return string Escaped HTML, empty when there is no such team.
	 */
	function clanbite_render_team_name( $team = 0, array $args = array() ): string {
		$args = array_merge(
			array(
				'context' => '',
				'link'    => null,
				'tag'     => 'span',
				'class'   => '',
			),
			$args
		);
		$post = $team instanceof \WP_Post ? $team : get_post( (int) $team );
		$name = clanbite_get_team_name( $post, $args );
		if ( ! $post instanceof \WP_Post || '' === $name ) {
			return '';
		}
		$url = false === $args['link'] ? '' : clanbite_get_team_url( $post, $args );
		$tag = in_array( (string) $args['tag'], array( 'span', 'strong', 'div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'a' ), true ) ? (string) $args['tag'] : 'span';
		if ( 'a' === $tag && '' === $url ) {
			$tag = 'span';
		}
		$context = sanitize_key( (string) $args['context'] );
		$classes = array( 'clanbite-team-name' );
		if ( '' !== $context ) {
			$classes[] = 'is-' . $context;
		}
		$extra_classes = preg_split( '/\s+/', trim( (string) $args['class'] ) );
		foreach ( false === $extra_classes ? array() : $extra_classes as $extra ) {
			if ( '' !== $extra ) {
				$classes[] = sanitize_html_class( $extra );
			}
		}

		/**
		 * Filters the CSS classes of a team name.
		 *
		 * @since 1.15.0
		 *
		 * @param array<int, string>   $classes Classes.
		 * @param array<string, mixed> $args    Arguments.
		 * @param \WP_Post             $post    The team.
		 */
		$classes = array_values( array_unique( array_filter( (array) apply_filters( 'clanbite_team_name_classes', $classes, $args, $post ) ) ) );

		ob_start();
		/**
		 * Fires before a team's name (print a tag or badge that belongs in front of it).
		 *
		 * @since 1.15.0
		 *
		 * @param \WP_Post             $post The team.
		 * @param array<string, mixed> $args Arguments.
		 */
		do_action( 'clanbite_before_team_name', $post, $args );
		$before = (string) ob_get_clean();
		ob_start();
		/**
		 * Fires after a team's name (print a badge or rank beside it).
		 *
		 * @since 1.15.0
		 *
		 * @param \WP_Post             $post The team.
		 * @param array<string, mixed> $args Arguments.
		 */
		do_action( 'clanbite_after_team_name', $post, $args );
		$after = (string) ob_get_clean();

		$class_attr = esc_attr( implode( ' ', $classes ) );
		$linked     = '' !== $url && ( 'a' === $tag || 'span' === $tag );
		$html       = $linked
			? '<a class="' . $class_attr . '" data-clanbite-team-id="' . (int) $post->ID . '" href="' . esc_url( $url ) . '">' . $before . $name . $after . '</a>'
			: '<' . $tag . ' class="' . $class_attr . '" data-clanbite-team-id="' . (int) $post->ID . '">' . $before . $name . $after . '</' . $tag . '>';

		/**
		 * Filters a team name's markup.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $html Markup.
		 * @param \WP_Post             $post The team.
		 * @param array<string, mixed> $args Arguments.
		 */
		return (string) apply_filters( 'clanbite_team_name_html', $html, $post, $args );
	}
}
