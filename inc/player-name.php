<?php
/**
 * The player name: one place that decides what a person is called, wherever Clanbite or an add-on shows them.
 *
 * Every name Clanbite prints, sends in a notification or puts in a REST answer comes from {@see clanbite_get_player_name()} (plain text)
 * or {@see clanbite_render_player_name()} (markup, optionally linked to the profile). A developer who wants to change how players are
 * named (a clan tag in front, a nickname, a different name in some places, a hidden name for someone who asked to be anonymous)
 * hooks the filters below once and it applies to the avatar's alt text, the profile, forums, the feed, notifications, mails and lists.
 *
 * Add-ons call these functions rather than reading `$user->display_name`. Add-ons that must also run on an older Clanbite wrap the call
 * (see `clanbite_forums_player_name()` and `clanbite_social_kit_player_name()`).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'clanbite_get_player_name' ) ) {
	/**
	 * What a player is called, as plain text.
	 *
	 * Filters, in order: `clanbite_players_get_display_name` (the older filter, still applied), `clanbite_player_name` and
	 * `clanbite_player_name_{context}`.
	 *
	 * @since 1.15.0
	 *
	 * @param \WP_User|int|string|null $user The player: a user object, an ID, or 0 / null for the signed-in person.
	 * @param array<string, mixed>     $args {
	 *     Optional.
	 *
	 *     @type string $context     Where the name is shown, for filters: `profile`, `feed`, `forum`, `notification`, `mail`, `list`,
	 *                               `rest`, `seo`, `admin`… Free text; use a short slug. Default empty.
	 *     @type int    $viewer_id   Who is looking (default: the signed-in person), so a name can differ per viewer.
	 *     @type string $fallback    Returned when there is no such player. Default empty.
	 *     @type bool   $raw         True to skip every filter and return the stored display name (use it for matching, never for showing).
	 * }
	 * @return string The name. Never HTML: escape it when you print it.
	 */
	function clanbite_get_player_name( $user = 0, array $args = array() ): string {
		$args = array_merge(
			array(
				'context'   => '',
				'viewer_id' => get_current_user_id(),
				'fallback'  => '',
				'raw'       => false,
			),
			$args
		);
		if ( is_object( $user ) && ! $user instanceof \WP_User && isset( $user->ID ) ) {
			$user = (int) $user->ID;
		}
		if ( ! $user instanceof \WP_User ) {
			$user = (int) $user > 0 ? get_userdata( (int) $user ) : ( 0 === (int) $user ? wp_get_current_user() : false );
		}
		if ( ! $user instanceof \WP_User || ! $user->exists() ) {
			return (string) $args['fallback'];
		}

		$name = '' !== (string) $user->display_name ? (string) $user->display_name : ( '' !== (string) $user->user_nicename ? (string) $user->user_nicename : (string) $user->user_login );
		if ( ! empty( $args['raw'] ) ) {
			return $name;
		}

		/**
		 * Filters a player's display name. Older name; kept so existing code keeps working. Prefer `clanbite_player_name`.
		 *
		 * @param string   $display_name Name.
		 * @param int      $player_id    Player (user) ID.
		 * @param \WP_User $player       Player user object.
		 */
		$name = (string) apply_filters( 'clanbite_players_get_display_name', $name, (int) $user->ID, $user );

		/**
		 * Filters what a player is called, everywhere Clanbite shows or sends a name.
		 *
		 * Return plain text (it is escaped where it is printed). Use `$args['context']` to change a name only in some places and
		 * `$args['viewer_id']` to change it for some viewers.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $name Name.
		 * @param int                  $user_id Player (user) ID.
		 * @param array<string, mixed> $args    `context`, `viewer_id`, `fallback`.
		 * @param \WP_User             $user    Player.
		 */
		$name = (string) apply_filters( 'clanbite_player_name', $name, (int) $user->ID, $args, $user );

		$context = sanitize_key( (string) $args['context'] );
		if ( '' !== $context ) {
			/**
			 * Filters what a player is called in one place. The dynamic part is the context (`feed`, `forum`, `notification`…).
			 *
			 * @since 1.15.0
			 *
			 * @param string               $name    Name.
			 * @param int                  $user_id Player (user) ID.
			 * @param array<string, mixed> $args    `context`, `viewer_id`, `fallback`.
			 * @param \WP_User             $user    Player.
			 */
			$name = (string) apply_filters( "clanbite_player_name_{$context}", $name, (int) $user->ID, $args, $user );
		}

		return '' !== $name ? $name : (string) $args['fallback'];
	}
}

if ( ! function_exists( 'clanbite_render_player_name' ) ) {
	/**
	 * A player's name as markup, optionally linked to their profile.
	 *
	 * Filters: `clanbite_player_name_args`, `clanbite_player_name_classes`, `clanbite_player_name_html`, `clanbite_player_name_html_{context}`.
	 * Actions: `clanbite_before_player_name`, `clanbite_after_player_name` (print badges, ranks or tags beside the name).
	 *
	 * @since 1.15.0
	 *
	 * @param \WP_User|int|string|null $user The player.
	 * @param array<string, mixed>     $args {
	 *     Optional. Everything {@see clanbite_get_player_name()} takes, and these.
	 *
	 *     @type bool|null $link  Link to the player's profile (null, the default, links when profiles are on).
	 *     @type string    $tag   Element: `span` (default), `strong`, `div`, `p`, `h1`…`h6`, or `a` to force a link.
	 *     @type string    $class Extra CSS classes.
	 * }
	 * @return string Escaped HTML. Empty when there is no such player.
	 */
	function clanbite_render_player_name( $user = 0, array $args = array() ): string {
		$args = array_merge(
			array(
				'context' => '',
				'link'    => null,
				'tag'     => 'span',
				'class'   => '',
			),
			$args
		);

		/**
		 * Filters the arguments of a player name before it is built.
		 *
		 * @since 1.15.0
		 *
		 * @param array<string, mixed> $args Arguments.
		 */
		$args = (array) apply_filters( 'clanbite_player_name_args', $args );

		if ( is_object( $user ) && ! $user instanceof \WP_User && isset( $user->ID ) ) {
			$user = (int) $user->ID;
		}
		if ( ! $user instanceof \WP_User ) {
			$user = (int) $user > 0 ? get_userdata( (int) $user ) : ( 0 === (int) $user ? wp_get_current_user() : false );
		}
		if ( ! $user instanceof \WP_User || ! $user->exists() ) {
			return '';
		}
		$name = clanbite_get_player_name( $user, $args );
		if ( '' === $name ) {
			return '';
		}

		$url = '';
		if ( false !== $args['link'] && function_exists( 'clanbite_get_player_profile_url' ) ) {
			$url = (string) clanbite_get_player_profile_url( (int) $user->ID );
		}
		$tag = in_array( (string) $args['tag'], array( 'span', 'strong', 'div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'a' ), true ) ? (string) $args['tag'] : 'span';
		if ( 'a' === $tag && '' === $url ) {
			$tag = 'span';
		}
		$context = sanitize_key( (string) $args['context'] );

		$classes = array( 'clanbite-player-name' );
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
		 * Filters the CSS classes of a player name.
		 *
		 * @since 1.15.0
		 *
		 * @param array<int, string>   $classes Classes.
		 * @param array<string, mixed> $args    Arguments.
		 * @param \WP_User             $user    Player.
		 */
		$classes = array_values( array_unique( array_filter( (array) apply_filters( 'clanbite_player_name_classes', $classes, $args, $user ) ) ) );

		ob_start();
		/**
		 * Fires before a player's name (print something that belongs in front of it, such as a clan tag).
		 *
		 * @since 1.15.0
		 *
		 * @param \WP_User             $user Player.
		 * @param array<string, mixed> $args Arguments.
		 */
		do_action( 'clanbite_before_player_name', $user, $args );
		$before = (string) ob_get_clean();
		ob_start();
		/**
		 * Fires after a player's name (print a badge, rank or tag beside it).
		 *
		 * @since 1.15.0
		 *
		 * @param \WP_User             $user Player.
		 * @param array<string, mixed> $args Arguments.
		 */
		do_action( 'clanbite_after_player_name', $user, $args );
		$after = (string) ob_get_clean();

		$class_attr = esc_attr( implode( ' ', $classes ) );
		if ( 'a' === $tag || ( '' !== $url && 'span' === $tag && null === $args['link'] ) || ( '' !== $url && true === $args['link'] ) ) {
			$html = '<a class="' . $class_attr . '" data-clanbite-player-id="' . (int) $user->ID . '" href="' . esc_url( $url ) . '">' . $before . esc_html( $name ) . $after . '</a>';
		} else {
			$html = '<' . $tag . ' class="' . $class_attr . '" data-clanbite-player-id="' . (int) $user->ID . '">' . $before . esc_html( $name ) . $after . '</' . $tag . '>';
		}

		/**
		 * Filters a player name's markup.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $html Escaped markup.
		 * @param \WP_User             $user Player.
		 * @param array<string, mixed> $args Arguments.
		 */
		$html = (string) apply_filters( 'clanbite_player_name_html', $html, $user, $args );
		if ( '' !== $context ) {
			/**
			 * Filters a player name's markup in one place. The dynamic part is the context.
			 *
			 * @since 1.15.0
			 *
			 * @param string               $html Escaped markup.
			 * @param \WP_User             $user Player.
			 * @param array<string, mixed> $args Arguments.
			 */
			$html = (string) apply_filters( "clanbite_player_name_html_{$context}", $html, $user, $args );
		}

		return $html;
	}
}
