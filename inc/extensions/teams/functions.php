<?php
/**
 * Procedural API for the Teams extension (themes and third-party plugins).
 *
 * These functions wrap {@see \Kernowdev\Clanbite\Extensions\Teams} so callers do not need
 * to resolve the loader. When the Teams extension is not active, helpers return safe
 * defaults (`null`, empty arrays/strings, or `false`).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Teams;

const CLANBITE_TEAMS_DEFAULT_SLUG = 'teams';

/**
 * The first part of every team address, as set under Clanbite → Settings → Teams: `teams` gives `/teams/{slug}/`.
 *
 * Never write `/teams/` into a link or a route check: build links with {@see clanbite_teams_url()} and read request paths with
 * {@see clanbite_teams_route_path()}. (REST routes are not affected: they keep `teams`.)
 *
 * @since 1.9.0
 *
 * @return string Lowercase letters, numbers and hyphens.
 */
function clanbite_teams_get_slug(): string {
	$settings = get_option( 'clanbite_teams_settings', array() );
	$slug     = is_array( $settings ) ? (string) ( $settings['team_url_slug'] ?? '' ) : '';

	/**
	 * Filter the first part of team addresses. After changing what this returns, flush the permalinks (Settings → Permalinks).
	 *
	 * @since 1.9.0
	 *
	 * @param string $slug Saved slug, or an empty string for the default.
	 */
	return clanbite_url_slug_clean( (string) apply_filters( 'clanbite_teams_slug', $slug ), CLANBITE_TEAMS_DEFAULT_SLUG );
}

/**
 * A front-end address in the teams area.
 *
 * @since 1.9.0
 *
 * @param string $path Path below the teams slug, for example `alpha/events/` or `create/`. Empty for the team directory. It is
 *                     used as given, so include a trailing slash if you want one.
 * @return string Absolute URL.
 */
function clanbite_teams_url( string $path = '' ): string {
	return home_url( '/' . clanbite_teams_get_slug() . '/' . ltrim( $path, '/' ) );
}

/**
 * Express a request path with `teams` in place of the chosen slug, so that route checks can be written one way.
 *
 * @since 1.9.0
 *
 * @param string $path Request path relative to the home URL, without leading slash.
 * @return string
 */
function clanbite_teams_route_path( string $path ): string {
	return clanbite_url_slug_route_path( $path, clanbite_teams_get_slug(), CLANBITE_TEAMS_DEFAULT_SLUG );
}

/**
 * Active Teams extension instance from the loader.
 *
 * @return Teams|null Null when Teams is not registered or not the expected class.
 */
function clanbite_teams(): ?Teams {
	$loader = clanbite()->extensions;
	if ( null === $loader ) {
		return null;
	}

	$ext = $loader->get( 'clanbite_teams' );

	return $ext instanceof Teams ? $ext : null;
}

/**
 * Load a team entity by post ID (uses the active {@see Team_Data_Store}).
 *
 * @param int $id Team post ID.
 * @return \Kernowdev\Clanbite\Extensions\Teams\Team|null
 */
function clanbite_get_team( int $id ): ?\Kernowdev\Clanbite\Extensions\Teams\Team {
	$t = clanbite_teams();

	return $t ? $t->get_team( $id ) : null;
}

/**
 * Read a Teams admin setting (from the extension settings screen).
 *
 * @param string     $key      Settings key defined in Teams admin sections.
 * @param mixed|null $fallback Value when the extension is inactive or key is missing.
 * @return mixed
 */
function clanbite_teams_get_setting( string $key, $fallback = null ) {
	$t = clanbite_teams();

	return $t ? $t->get_setting( $key, $fallback ) : $fallback;
}

/**
 * `clanbite_team` post IDs every member is added to as roster member on register / login.
 *
 * Reads {@see clanbite_teams_settings} and falls back to
 * `clanbite_social_kit_global_auto_join_team_ids` when the Teams setting is unset or empty.
 *
 * @return int[]
 */
function clanbite_teams_global_auto_join_team_ids(): array {
	$settings = get_option( 'clanbite_teams_settings', array() );
	$raw      = array();
	if ( is_array( $settings ) && isset( $settings['global_auto_join_team_ids'] ) && is_array( $settings['global_auto_join_team_ids'] ) ) {
		$raw = $settings['global_auto_join_team_ids'];
	} else {
		$legacy = get_option( 'clanbite_social_kit_global_auto_join_team_ids', array() );
		if ( is_array( $legacy ) ) {
			$raw = $legacy;
		}
	}
	$ids = array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );

	/**
	 * Filter default auto-join team post IDs.
	 *
	 * @param int[] $ids Sanitized team post IDs.
	 */
	return array_values( array_unique( array_map( 'absint', (array) apply_filters( 'clanbite_teams_global_auto_join_team_ids', $ids ) ) ) );
}

/**
 * Resolved global team mode (`single_team`, `multiple_teams`, `team_directories`).
 *
 * @return string
 */
function clanbite_teams_get_team_mode(): string {
	$t = clanbite_teams();

	return $t ? $t->get_team_mode() : 'single_team';
}

/**
 * Whether a person may create a team on this site right now.
 *
 * True for a signed-in member when teams have their own pages (the team creation page only exists then). Everything that offers
 * "Create team" (the Teams archive button, menus) asks this, so the offer and the page agree. Filter it to add a rule such as a
 * limit per member.
 *
 * @since 1.15.0
 *
 * @param int $user_id User to check; 0 means the current user.
 * @return bool
 */
function clanbite_teams_user_can_create_team( int $user_id = 0 ): bool {
	$user_id = $user_id > 0 ? $user_id : get_current_user_id();
	$can     = $user_id > 0 && 'team_directories' === clanbite_teams_get_team_mode();

	/**
	 * Filters whether a person may create a team.
	 *
	 * @since 1.15.0
	 *
	 * @param bool $can     Whether they may.
	 * @param int  $user_id The person.
	 */
	return (bool) apply_filters( 'clanbite_teams_user_can_create_team', $can, $user_id );
}

/**
 * Front-end URL for the “create team” flow.
 *
 * @return string Absolute URL; falls back to `/teams/create/` on the home URL when the extension is off.
 */
function clanbite_teams_get_team_create_url(): string {
	$t = clanbite_teams();

	return $t ? $t->get_team_create_url() : clanbite_teams_url( 'create/' );
}

/**
 * Canonical front-end URL for a team profile given its `post_name` slug.
 *
 * @param string $slug Team slug (`post_name`).
 * @return string Empty when Teams is inactive or the slug is invalid.
 */
function clanbite_teams_get_team_profile_url_for_slug( string $slug ): string {
	$t = clanbite_teams();

	return $t ? $t->get_team_profile_url_for_slug( $slug ) : '';
}

/**
 * Front-end URL for the team manage screen.
 *
 * @param int $team_id Team post ID.
 * @return string Empty string when the extension is inactive.
 */
function clanbite_teams_get_team_manage_url( int $team_id ): string {
	$t = clanbite_teams();

	return $t ? $t->get_team_manage_url( $team_id ) : '';
}

/**
 * Front-end URL for a registered team action (e.g. `manage`).
 *
 * @param int    $team_id Team post ID.
 * @param string $action  Action slug registered with the Teams extension.
 * @return string Empty string when the extension is inactive.
 */
function clanbite_teams_get_team_action_url( int $team_id, string $action ): string {
	$t = clanbite_teams();

	return $t ? $t->get_team_action_url( $team_id, $action ) : '';
}

/**
 * Front-end URL to create a team event (`/teams/{slug}/events/create/`).
 *
 * @param int $team_id Team post ID (`clanbite_team`).
 * @return string Empty when the team has no slug.
 */
function clanbite_teams_get_team_events_create_url( int $team_id ): string {
	$slug = (string) get_post_field( 'post_name', $team_id );
	if ( '' === $slug ) {
		return '';
	}

	return clanbite_teams_url( user_trailingslashit( $slug . '/events/create' ) );
}

/**
 * User ID of the team owner (`post_author` of the `clanbite_team` post).
 *
 * @param int $team_id Team post ID.
 * @return int `0` if the post has no author.
 */
function clanbite_teams_get_owner_id( int $team_id ): int {
	return (int) get_post_field( 'post_author', $team_id );
}

/**
 * Whether the user is the team owner (post author).
 *
 * @param int $team_id Team post ID.
 * @param int $user_id User ID.
 * @return bool
 */
function clanbite_teams_user_is_owner( int $team_id, int $user_id ): bool {
	$owner = clanbite_teams_get_owner_id( $team_id );

	return $owner > 0 && $owner === $user_id;
}

/**
 * Whether the user bypasses roster checks as a site/network administrator.
 *
 * @param int|null $user_id User ID, or `null` for the current user.
 * @return bool False when Teams is inactive.
 */
function clanbite_teams_user_is_site_admin( ?int $user_id = null ): bool {
	$t = clanbite_teams();

	return $t ? $t->user_is_teams_site_admin( $user_id ) : false;
}

/**
 * Whether the user may use the front-end manage UI (editor/admin roster, or site admin).
 *
 * @param int      $team_id Team post ID.
 * @param int|null $user_id User ID, or `null` for the current user.
 * @return bool
 */
function clanbite_teams_user_can_manage( int $team_id, ?int $user_id = null ): bool {
	$t = clanbite_teams();

	return $t ? $t->user_can_manage_team_on_frontend( $team_id, $user_id ) : false;
}

/**
 * Whether the user may permanently delete a team from the front-end manage screen.
 *
 * @param int      $team_id Team post ID.
 * @param int|null $user_id User ID, or null for the current user.
 * @return bool False when Teams is inactive.
 */
function clanbite_teams_user_can_delete_team( int $team_id, ?int $user_id = null ): bool {
	$t = clanbite_teams();

	return $t ? $t->user_can_delete_team_on_frontend( $team_id, $user_id ) : false;
}

/**
 * Whether the user may edit the roster (team admin or site admin).
 *
 * @param int      $team_id Team post ID.
 * @param int|null $user_id User ID, or `null` for the current user.
 * @return bool
 */
function clanbite_teams_user_is_team_admin( int $team_id, ?int $user_id = null ): bool {
	$t = clanbite_teams();

	return $t ? $t->user_is_team_admin_on_frontend( $team_id, $user_id ) : false;
}

/**
 * Role slug for a member, or `null` if they are not on the roster (and not the owner fallback).
 *
 * @param int $team_id Team post ID.
 * @param int $user_id User ID.
 * @return string|null
 */
function clanbite_teams_get_member_role( int $team_id, int $user_id ): ?string {
	$t = clanbite_teams();

	return $t ? $t->get_team_member_role( $team_id, $user_id ) : null;
}

/**
 * Load several teams' posts and meta (their rosters) into the cache, and say which of them exist.
 *
 * Reading a roster costs a query per team the first time, and asking about a team that no longer exists costs more and is never
 * remembered. Call this before looping over many teams: two queries replace them, and the result leaves out missing and trashed teams.
 *
 * @since 1.11.0
 *
 * @param int[] $team_ids Team post IDs.
 * @return int[] The IDs that are teams, in the order given.
 */
function clanbite_teams_prime_caches( array $team_ids ): array {
	$team_ids = array_values( array_unique( array_filter( array_map( 'absint', $team_ids ) ) ) );
	if ( array() === $team_ids ) {
		return array();
	}
	$found = get_posts(
		array(
			'post_type'              => 'clanbite_team',
			'post_status'            => 'any',
			'post__in'               => $team_ids,
			'posts_per_page'         => count( $team_ids ),
			'orderby'                => 'post__in',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		)
	);
	// `fields => ids` skips filling the caches, and the role lookup reads each team's post (its author) and meta (its roster).
	// Terms are not needed.
	_prime_post_caches( array_map( 'intval', $found ), false, true );

	return array_map( 'intval', $found );
}

/**
 * Whether the user is on the team roster with a role other than banned.
 *
 * @param int $team_id Team post ID.
 * @param int $user_id User ID.
 * @return bool
 */
function clanbite_is_team_member( int $team_id, int $user_id ): bool {
	$role = clanbite_teams_get_member_role( $team_id, $user_id );

	return null !== $role && Teams::TEAM_ROLE_BANNED !== $role;
}

/**
 * Full roster map after extension rules (author as admin when missing from meta, filters, etc.).
 *
 * @param int $team_id Team post ID.
 * @return array<int, string> User ID => role slug.
 */
function clanbite_teams_get_member_roles_map( int $team_id ): array {
	$t = clanbite_teams();

	return $t ? $t->get_team_member_roles_map( $team_id ) : array();
}

/**
 * User IDs on a team roster for templating (e.g. Player Query loop), optionally omitting banned members.
 *
 * @param int  $team_id               Team post ID.
 * @param bool $exclude_banned        When true, skip members with the `banned` role.
 * @param bool $preserve_roster_order When true, keep member map iteration order; when false, sort by user ID (default).
 * @return list<int>
 */
function clanbite_teams_get_roster_user_ids( int $team_id, bool $exclude_banned = true, bool $preserve_roster_order = false ): array {
	if ( $team_id < 1 ) {
		return array();
	}

	$map = clanbite_teams_get_member_roles_map( $team_id );
	$ids = array();

	foreach ( $map as $uid => $role ) {
		$uid = (int) $uid;
		if ( $uid < 1 ) {
			continue;
		}
		if ( $exclude_banned && 'banned' === (string) $role ) {
			continue;
		}
		$ids[] = $uid;
	}

	if ( ! $preserve_roster_order ) {
		sort( $ids, SORT_NUMERIC );
	}

	/**
	 * Filter roster user IDs before rendering a team player loop.
	 *
	 * @param list<int> $ids             Ordered user IDs.
	 * @param int       $team_id         Team post ID.
	 * @param bool      $exclude_banned  Whether banned members were omitted.
	 */
	return array_values( array_map( 'intval', (array) apply_filters( 'clanbite_team_roster_user_ids', $ids, $team_id, $exclude_banned ) ) );
}

/**
 * Per-team options (join mode, invites, front-end edit, ban capability, match challenges).
 *
 * @param int $team_id Team post ID.
 * @return array<string, mixed> Shape matches {@see \Kernowdev\Clanbite\Extensions\Teams::get_team_options()}.
 */
function clanbite_teams_get_options( int $team_id ): array {
	$t = clanbite_teams();

	return $t ? $t->get_team_options( $team_id ) : array();
}

/**
 * Whether a team accepts match challenges from other teams (defaults true when unknown).
 *
 * @param int $team_id Team post ID.
 * @return bool
 */
function clanbite_team_accepts_challenges( int $team_id ): bool {
	if ( $team_id < 1 ) {
		return true;
	}

	$team = clanbite_get_team( $team_id );

	return $team ? $team->get_accept_challenges() : true;
}

/**
 * Whether visitors who are not signed in may challenge a team. A team that accepts no challenges accepts none from guests either.
 *
 * @since 1.15.0
 *
 * @param int $team_id Team post ID.
 * @return bool True when the team has not turned guest challenges off.
 */
function clanbite_team_accepts_guest_challenges( int $team_id ): bool {
	if ( $team_id < 1 ) {
		return true;
	}

	$team = clanbite_get_team( $team_id );

	return $team ? ( $team->get_accept_challenges() && $team->get_accept_guest_challenges() ) : true;
}

/**
 * Parse a team profile URL into origin + slug: `/teams/{slug}/` (with optional subpaths), or `/{word}/{slug}/` for a site that
 * renamed its team addresses.
 *
 * @param string $url Full HTTP(S) URL.
 * @return array{origin: string, slug: string}|null Null when the pattern does not match.
 */
function clanbite_parse_team_profile_url( string $url ): ?array {
	$url = trim( $url );
	if ( '' === $url ) {
		return null;
	}

	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
		return null;
	}

	$scheme = isset( $parts['scheme'] ) && in_array( strtolower( (string) $parts['scheme'] ), array( 'http', 'https' ), true )
		? strtolower( (string) $parts['scheme'] )
		: 'https';

	$host = strtolower( (string) $parts['host'] );
	$port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
	$path = isset( $parts['path'] ) ? '/' . ltrim( (string) $parts['path'], '/' ) : '/';

	// `teams`, or this site's own word for it. Another Clanbite site may use its own word, so an address of the form
	// `/{word}/{team}/` is accepted too: the other site is asked whether such a team exists.
	$words = preg_quote( CLANBITE_TEAMS_DEFAULT_SLUG, '#' ) . '|' . preg_quote( clanbite_teams_get_slug(), '#' );
	if ( ! preg_match( '#/(?:' . $words . ')/([^/]+)#', $path, $m ) && ! preg_match( '#^/[a-z0-9-]+/([^/.]+)/?$#', $path, $m ) ) {
		return null;
	}

	$slug = sanitize_title( (string) $m[1] );
	if ( '' === $slug || in_array( $slug, array( 'create', 'manage' ), true ) ) {
		return null;
	}

	$origin = $scheme . '://' . $host . $port;

	return array(
		'origin' => $origin,
		'slug'   => $slug,
	);
}

/**
 * Team post IDs the user may manage on the front end (admin or editor, not banned).
 *
 * @param int $user_id User ID.
 * @return array<int, int> Unique team post IDs.
 */
function clanbite_teams_get_user_managed_team_ids( int $user_id ): array {
	$t = clanbite_teams();

	return $t ? $t->get_user_managed_team_ids( $user_id ) : array();
}

/**
 * Whether the user manages at least one published team from the front end.
 *
 * @param int|null $user_id User ID or null for the current user.
 * @return bool
 */
function clanbite_teams_user_manages_any_team( ?int $user_id = null ): bool {
	$uid = (int) ( $user_id ?? get_current_user_id() );
	if ( $uid < 1 ) {
		return false;
	}

	$t = clanbite_teams();
	if ( $t && $t->user_is_teams_site_admin( $uid ) ) {
		return true;
	}

	return array() !== clanbite_teams_get_user_managed_team_ids( $uid );
}

/**
 * Register a team profile subpage (tab) for the front-end team profile.
 *
 * @param string $slug Unique slug (used in the URL).
 * @param array  $args {
 *     Arguments.
 *
 *     @type string $label          Human-readable label.
 *     @type string $template_id    FSE template identifier (defaults to "clanbite-team-{$slug}").
 *     @type string $default_blocks Optional default block markup.
 *     @type string $capability     Capability required to view (default "read").
 *     @type int    $position       Sort order (lower first).
 * }
 * @return void
 */
function clanbite_register_team_subpage( string $slug, array $args = array() ): void {
	if ( function_exists( 'clanbite_register_profile_subpage' ) ) {
		clanbite_register_profile_subpage( 'team', $slug, $args );
	}
}

/**
 * All registered team profile subpages.
 *
 * @return array<string,array>
 */
function clanbite_get_team_subpages(): array {
	return function_exists( 'clanbite_get_profile_subpages' ) ? clanbite_get_profile_subpages( 'team' ) : array();
}

/**
 * Resolve a single team subpage config by slug.
 *
 * @param string $slug Subpage slug.
 * @return array<string,mixed>|null
 */
function clanbite_get_team_subpage( string $slug ): ?array {
	return function_exists( 'clanbite_get_profile_subpage' ) ? clanbite_get_profile_subpage( 'team', $slug ) : null;
}

/**
 * Maps a semantic team avatar preset to the image size slug from Teams settings.
 *
 * @param string $preset One of `large`, `medium`, `small`.
 * @return string Registered size name or `full`.
 */
function clanbite_teams_resolve_team_avatar_image_size( string $preset ): string {
	$preset   = sanitize_key( $preset );
	$keys     = array(
		'large'  => 'team_avatar_image_size_large',
		'medium' => 'team_avatar_image_size_medium',
		'small'  => 'team_avatar_image_size_small',
	);
	$defaults = array(
		'large'  => 'clanbite-team-avatar-large',
		'medium' => 'clanbite-team-avatar-medium',
		'small'  => 'clanbite-team-avatar-small',
	);

	$setting_key = $keys[ $preset ] ?? $keys['large'];
	$fallback    = $defaults[ $preset ] ?? $defaults['large'];
	$raw         = (string) clanbite_teams_get_setting( $setting_key, $fallback );

	if ( function_exists( 'clanbite_players_sanitize_image_size_setting_value' ) ) {
		$sanitized = clanbite_players_sanitize_image_size_setting_value( $raw, $fallback );
	} else {
		$sanitized = $fallback;
	}

	/**
	 * Filters the resolved image size slug for a team avatar preset.
	 *
	 * @param string $size     Sanitized size slug.
	 * @param string $preset   `large`, `medium`, or `small`.
	 * @param string $raw      Value from settings before sanitization.
	 * @param string $fallback Default slug for this preset.
	 */
	return (string) apply_filters( 'clanbite_teams_resolve_team_avatar_image_size', $sanitized, $preset, $raw, $fallback );
}

/**
 * Resolved team avatar image URL (custom avatar, default asset, filters).
 *
 * Use {@see $avatar_preset} `large` (profiles), `medium` (feeds / forum-style surfaces), or `small` (compact UI)
 * so output follows Teams → avatar image size settings.
 *
 * @param int          $team_id          Team post ID (`clanbite_team`).
 * @param bool         $suppress_filters When true, skips {@see 'clanbite_teams_get_display_team_avatar'}.
 * @param string|array $size             Explicit WP image size; ignored when {@see $avatar_preset} is set.
 * @param string       $context          Optional surface key for filters (e.g. `team_avatar_block`, `public_rest`).
 * @param string       $avatar_preset    Optional `large`, `medium`, or `small`.
 * @return string
 */
function clanbite_teams_get_display_team_avatar( int $team_id, bool $suppress_filters = false, string|array $size = '', string $context = '', string $avatar_preset = '' ): string {
	if ( $team_id < 1 ) {
		return '';
	}

	$preset_key        = sanitize_key( $avatar_preset );
	$preset_for_filter = '';

	if ( in_array( $preset_key, array( 'large', 'medium', 'small' ), true ) ) {
		$size              = clanbite_teams_resolve_team_avatar_image_size( $preset_key );
		$preset_for_filter = $preset_key;
	} elseif ( '' === $size || ( is_array( $size ) && empty( $size ) ) ) {
		$size              = clanbite_teams_resolve_team_avatar_image_size( 'large' );
		$preset_for_filter = 'large';
	}

	$avatar_id = (int) get_post_meta( $team_id, 'clanbite_team_avatar_id', true );
	$url       = $avatar_id ? (string) wp_get_attachment_image_url( $avatar_id, $size ) : '';

	if ( '' === $url ) {
		$url = clanbite_teams_get_default_avatar_url( $team_id );
	}

	$url = trim( (string) $url );

	if ( $suppress_filters ) {
		return $url;
	}

	/**
	 * Filters the resolved team avatar image URL.
	 *
	 * @param string       $url              URL.
	 * @param int          $team_id          Team post ID.
	 * @param string|array $size             Size used for attachment resolution.
	 * @param string       $context          Surface key.
	 * @param string       $avatar_preset    `large`, `medium`, `small`, or empty when an explicit size was used.
	 */
	return (string) apply_filters( 'clanbite_teams_get_display_team_avatar', $url, $team_id, $size, $context, $preset_for_filter );
}

/**
 * URL of the plugin-bundled default team avatar (used when Teams -> default avatar is unset).
 *
 * @return string Empty when `clanbite()` is unavailable.
 */
function clanbite_teams_get_bundled_default_avatar_url(): string {
	if ( ! function_exists( 'clanbite' ) ) {
		return '';
	}

	return clanbite()->url . 'assets/img/avatars/default-team-avatar.webp';
}

/**
 * Global default team avatar image URL (Teams settings, then bundled asset).
 *
 * @param int $team_id Team post ID for filters.
 * @return string
 */
function clanbite_teams_get_default_avatar_url( int $team_id = 0 ): string {
	$t   = clanbite_teams();
	$url = $t ? (string) $t->get_setting( 'default_team_avatar', '' ) : '';
	$url = trim( $url );

	if ( '' === $url ) {
		$url = clanbite_teams_get_bundled_default_avatar_url();
	}

	/**
	 * Filter default team avatar URL when the team has no custom avatar.
	 *
	 * @param string $url     Resolved URL.
	 * @param int    $team_id Team post ID (0 if unknown).
	 */
	return (string) apply_filters( 'clanbite_teams_default_avatar_url', $url, $team_id );
}

/**
 * URL of the plugin-bundled default team cover (used when Teams → default cover is unset).
 *
 * @return string Empty when `clanbite()` is unavailable.
 */
function clanbite_teams_get_bundled_default_cover_url(): string {
	if ( ! function_exists( 'clanbite' ) ) {
		return '';
	}

	return clanbite()->url . 'assets/img/covers/default-team-cover-image.webp';
}

/**
 * Global default team cover image URL (Teams settings, then bundled asset).
 *
 * @param int $team_id Team post ID for filters.
 * @return string
 */
function clanbite_teams_get_default_cover_url( int $team_id = 0 ): string {
	$t   = clanbite_teams();
	$url = $t ? (string) $t->get_setting( 'default_team_cover', '' ) : '';
	$url = trim( $url );

	if ( '' === $url ) {
		$url = clanbite_teams_get_bundled_default_cover_url();
	}

	/**
	 * Filter default team cover URL when the team has no custom cover.
	 *
	 * @param string $url     Resolved URL.
	 * @param int    $team_id Team post ID (0 if unknown).
	 */
	return (string) apply_filters( 'clanbite_teams_default_cover_url', $url, $team_id );
}

/**
 * Resolve the current `clanbite_team` post ID for team blocks.
 *
 * Order: block context (`postId` / `postType`, e.g. Query Loop) → main-query singular `clanbite_team`
 * (covers plugin block templates before `the_post()`) → `get_the_ID()` → global `$post` → queried object.
 *
 * @param array<string, mixed> $block_context Block context (`$block->context`).
 * @return int Team post ID or 0 when none applies.
 */
function clanbite_team_block_resolve_team_id( array $block_context = array() ): int {
	// 1. Block context: Query Loop and parents pass `postId` (and often `postType`).
	if ( ! empty( $block_context['postId'] ) ) {
		$pid = (int) $block_context['postId'];
		if ( $pid > 0 ) {
			$ptype = isset( $block_context['postType'] ) ? (string) $block_context['postType'] : '';
			if ( 'clanbite_team' === $ptype || 'clanbite_team' === get_post_type( $pid ) ) {
				return $pid;
			}
		}
	}

	// 2. Main query singular team (plugin block templates may skip the_post(); queried object / posts[0] still valid).
	global $wp_query;
	if ( empty( $block_context['postId'] ) && $wp_query instanceof \WP_Query && $wp_query->is_singular( 'clanbite_team' ) ) {
		$qid = (int) $wp_query->get_queried_object_id();
		if ( $qid > 0 ) {
			return $qid;
		}
		if ( isset( $wp_query->posts[0] ) && $wp_query->posts[0] instanceof \WP_Post && 'clanbite_team' === $wp_query->posts[0]->post_type ) {
			return (int) $wp_query->posts[0]->ID;
		}
	}

	// 3. Current post in the main loop or a Query Loop (`the_post` / iteration).
	$current_id = (int) get_the_ID();
	if ( $current_id > 0 && 'clanbite_team' === get_post_type( $current_id ) ) {
		return $current_id;
	}

	// 4. Global post (set during template / before inner blocks run).
	global $post;
	if ( $post instanceof \WP_Post && 'clanbite_team' === $post->post_type ) {
		return (int) $post->ID;
	}

	// 5. Singular team views (block themes may render before the loop in edge cases).
	if ( is_singular( 'clanbite_team' ) ) {
		$qid = (int) get_queried_object_id();
		if ( $qid > 0 ) {
			return $qid;
		}
	}

	$qo = get_queried_object();
	if ( $qo instanceof \WP_Post && 'clanbite_team' === $qo->post_type ) {
		return (int) $qo->ID;
	}

	$virtual_id = clanbite_team_virtual_route_team_id();
	if ( $virtual_id > 0 ) {
		return $virtual_id;
	}

	// Block editor previews show a real team, or the demo team, so team blocks look like the front end on an empty site.
	if ( function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview() ) {
		return \Kernowdev\Clanbite\Editor_Preview::team_id();
	}

	return 0;
}

/**
 * Team post ID from virtual team URLs (`/teams/{slug}/events/`, `/teams/{slug}/manage/`, `/teams/{slug}/matches/`), or 0.
 *
 * @return int
 */
function clanbite_team_virtual_route_team_id(): int {
	$action = sanitize_key( (string) get_query_var( 'clanbite_team_action' ) );
	if ( (int) get_query_var( 'clanbite_events_team_id' ) > 0 && 'events' === $action ) {
		return (int) get_query_var( 'clanbite_events_team_id' );
	}
	if ( (int) get_query_var( 'clanbite_manage_team_id' ) > 0 && 'manage' === $action ) {
		return (int) get_query_var( 'clanbite_manage_team_id' );
	}
	if ( (int) get_query_var( 'clanbite_matches_team_id' ) > 0 && 'matches' === $action ) {
		return (int) get_query_var( 'clanbite_matches_team_id' );
	}

	/**
	 * Filters the team of a team page added by an add-on (a front action registered with `clanbite_team_front_action_rewrite_slugs`).
	 *
	 * The team profile header and menu ask this to know whose page they are on. Return the team post ID when `$action` is yours,
	 * otherwise return the value unchanged.
	 *
	 * @since 1.12.0
	 *
	 * @param int    $team_id Team post ID (0 when none of the built-in routes matched).
	 * @param string $action  The `clanbite_team_action` of the request, such as `awards`.
	 */
	return (int) apply_filters( 'clanbite_team_virtual_route_team_id', 0, $action );
}

/**
 * Team ID for profile header/nav: singular `clanbite_team` or virtual team routes.
 *
 * @return int
 */
function clanbite_team_profile_context_team_id(): int {
	if ( is_singular( 'clanbite_team' ) ) {
		$qid = (int) get_queried_object_id();
		if ( $qid > 0 ) {
			return $qid;
		}
	}

	$virtual = clanbite_team_virtual_route_team_id();
	if ( $virtual < 1 && function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview() ) {
		// The block editor's server render previews the first team.
		return \Kernowdev\Clanbite\Editor_Preview::team_id();
	}

	return $virtual;
}

/**
 * Active profile sub-route slug for team nav (e.g. `events`, `settings` for manage, or registered subpage).
 *
 * @return string
 */
function clanbite_team_profile_route_current_slug(): string {
	if ( is_singular( 'clanbite_team' ) ) {
		return sanitize_key( (string) get_query_var( 'clanbite_team_subpage' ) );
	}

	$action = sanitize_key( (string) get_query_var( 'clanbite_team_action' ) );
	if ( 'events' === $action ) {
		return 'events';
	}
	if ( 'manage' === $action ) {
		return 'settings';
	}

	/**
	 * Filters which team menu entry is highlighted on a team page added by an add-on.
	 *
	 * @since 1.12.0
	 *
	 * @param string $slug   Menu entry slug (empty for none).
	 * @param string $action The `clanbite_team_action` of the request, such as `awards`.
	 */
	return (string) apply_filters( 'clanbite_team_profile_route_current_slug', '', $action );
}

/**
 * Resolve the team post ID for team block `render.php` callbacks.
 *
 * @param \WP_Block $block Current block instance.
 * @return int Team post ID or 0 when unknown.
 */
function clanbite_team_single_block_team_id( \WP_Block $block ): int {
	return clanbite_team_block_resolve_team_id( isset( $block->context ) ? (array) $block->context : array() );
}

/**
 * Human-readable country name for a stored ISO code (uses Players country list when available).
 *
 * @param string $code ISO code or empty.
 * @return string
 */
function clanbite_team_country_label( string $code ): string {
	$code = sanitize_text_field( $code );
	if ( '' === $code ) {
		return '';
	}

	if ( function_exists( 'clanbite_players_get_countries' ) ) {
		$countries = clanbite_players_get_countries();
		if ( isset( $countries[ $code ] ) ) {
			return (string) $countries[ $code ];
		}
	}

	return $code;
}

/**
 * Member count for a team (non-banned roster by default).
 *
 * @param int $team_id Team post ID.
 * @return int
 */
function clanbite_team_get_member_count( int $team_id ): int {
	$t = clanbite_teams();

	return $t ? $t->get_team_member_count( $team_id ) : 0;
}

/**
 * Get the configured team avatar shape from settings.
 *
 * @return string Avatar shape: 'circle', 'square', or 'hexagon'. Default 'circle'.
 */
function clanbite_teams_get_avatar_shape(): string {
	// Get directly from the database to avoid caching issues.
	$all_settings = get_option( 'clanbite_teams_settings', array() );
	$shape        = isset( $all_settings['team_avatar_shape'] ) ? $all_settings['team_avatar_shape'] : 'circle';

	// Sanitize and validate.
	$shape = sanitize_key( $shape );
	if ( ! in_array( $shape, array( 'circle', 'square', 'hexagon' ), true ) ) {
		$shape = 'circle';
	}

	/**
	 * Filter the team avatar shape.
	 *
	 * @param string $shape Avatar shape.
	 */
	return (string) apply_filters( 'clanbite_teams_avatar_shape', $shape );
}
