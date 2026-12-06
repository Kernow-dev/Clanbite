<?php
/**
 * Procedural helpers for the Matches extension (themes and integrations).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches;

/**
 * Resolve the running Matches extension from the loader.
 *
 * @return Matches|null Null when the extension is not installed or not booted.
 */
function clanbite_matches(): ?Matches {
	$loader = clanbite()->extensions;
	if ( null === $loader ) {
		return null;
	}

	$ext = $loader->get( 'clanbite_matches' );

	return $ext instanceof Matches ? $ext : null;
}

/**
 * Whether the Matches extension should expose the team profile Matches subpage and `/teams/{slug}/matches/` route.
 *
 * @return bool
 */
function clanbite_matches_subpage_team_enabled(): bool {
	if ( ! clanbite_matches() ) {
		return false;
	}

	$defaults = array(
		'subpage_team' => true,
	);
	$stored   = get_option( 'clanbite_matches_settings', array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	$merged = wp_parse_args( $stored, $defaults );

	return ! empty( $merged['subpage_team'] );
}

/**
 * Human-readable title for a `clanbite_team` post ID.
 *
 * @param int $team_id Team post ID (`clanbite_team`).
 * @return string Empty string when the post is missing or not a team.
 */
function clanbite_matches_team_title( int $team_id ): string {
	if ( $team_id <= 0 ) {
		return '';
	}
	$post = get_post( $team_id );
	if ( ! $post || 'clanbite_team' !== $post->post_type ) {
		return '';
	}

	return get_the_title( $post );
}

/**
 * Away-side label for a match, using a local `clanbite_team` or external challenge metadata.
 *
 * @param int $match_id Match post ID.
 * @return string
 */
function clanbite_matches_resolve_away_team_title( int $match_id ): string {
	$away = (int) get_post_meta( $match_id, 'clanbite_match_away_team_id', true );
	if ( $away > 0 ) {
		return clanbite_matches_team_title( $away );
	}

	return sanitize_text_field( (string) get_post_meta( $match_id, 'clanbite_match_away_external_label', true ) );
}

/**
 * Format a stored GMT datetime string for display using the site timezone.
 *
 * @param string $mysql_gmt Datetime in GMT (MySQL-compatible string).
 * @param string $format    PHP date format passed to `wp_date()`.
 * @return string Empty string when the value cannot be parsed.
 */
function clanbite_matches_format_datetime_local( string $mysql_gmt, string $format ): string {
	if ( '' === trim( $mysql_gmt ) ) {
		return '';
	}
	$ts = strtotime( $mysql_gmt . ' UTC' );
	if ( false === $ts ) {
		return '';
	}

	return wp_date( $format, $ts );
}

/**
 * Map match status keys to localized labels.
 *
 * @return array<string, string> Status slug => translated label.
 */
function clanbite_matches_status_labels(): array {
	return array(
		'scheduled' => __( 'Scheduled', 'clanbite' ),
		'live'      => __( 'Live', 'clanbite' ),
		'finished'  => __( 'Finished', 'clanbite' ),
		'cancelled' => __( 'Cancelled', 'clanbite' ),
	);
}

/**
 * The next match a viewer may see: the soonest one still scheduled or live.
 *
 * A match counts as upcoming for a short while after its start time, so a countdown can say it has started.
 *
 * @since 1.10.0
 *
 * @param int $team_id   Only matches this team plays in; 0 for any.
 * @param int $viewer_id Person looking (0 when signed out).
 * @param int $match_id  One particular match; 0 to find the next.
 * @return \WP_Post|null
 */
function clanbite_matches_get_next_match( int $team_id = 0, int $viewer_id = 0, int $match_id = 0 ): ?\WP_Post {
	$extension = clanbite_matches();
	if ( ! $extension ) {
		return null;
	}

	if ( $match_id > 0 ) {
		$post = get_post( $match_id );

		return $post instanceof \WP_Post && 'clanbite_match' === $post->post_type && 'publish' === $post->post_status && $extension->viewer_can_see_match( $post, $viewer_id )
			? $post
			: null;
	}

	$meta_query = array(
		array(
			'key'     => 'clanbite_match_scheduled_at',
			'value'   => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ),
			'compare' => '>=',
			'type'    => 'DATETIME',
		),
		array(
			'key'     => 'clanbite_match_status',
			'value'   => array( 'scheduled', 'live' ),
			'compare' => 'IN',
		),
	);
	if ( $team_id > 0 ) {
		$meta_query[] = array(
			'relation' => 'OR',
			array(
				'key'   => 'clanbite_match_home_team_id',
				'value' => $team_id,
			),
			array(
				'key'   => 'clanbite_match_away_team_id',
				'value' => $team_id,
			),
		);
	}

	// phpcs:disable WordPress.DB.SlowDBQuery -- Matches are ordered and filtered by their scheduled time.
	$posts = get_posts(
		array(
			'post_type'      => 'clanbite_match',
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'meta_key'       => 'clanbite_match_scheduled_at',
			'orderby'        => 'meta_value',
			'meta_type'      => 'DATETIME',
			'order'          => 'ASC',
			'meta_query'     => $meta_query,
		)
	);
	// phpcs:enable WordPress.DB.SlowDBQuery

	foreach ( $posts as $post ) {
		if ( $extension->viewer_can_see_match( $post, $viewer_id ) ) {
			return $post;
		}
	}

	return null;
}

/**
 * Where a match's result stands when both teams confirm results.
 *
 * @since 1.13.0
 *
 * @param int $match_id Match post ID.
 * @return string `awaiting`, `disputed`, `decided`, `appealed`, `confirmed`, `final`, or empty.
 */
function clanbite_matches_result_state( int $match_id ): string {
	return \Kernowdev\Clanbite\Extensions\Matches\Result_Disputes::state( $match_id );
}

/**
 * Whether a person may referee a match.
 *
 * @since 1.13.0
 *
 * @param int $match_id Match post ID.
 * @param int $user_id  User ID.
 * @return bool
 */
function clanbite_matches_user_can_referee( int $match_id, int $user_id ): bool {
	return clanbite_matches() && \Kernowdev\Clanbite\Extensions\Matches\Result_Disputes::can_referee( $match_id, $user_id );
}

/**
 * Until when a team may not send or accept challenges, after a referee found it had reported a false score.
 *
 * @since 1.13.0
 *
 * @param int $team_id Team post ID.
 * @return int Unix time, or 0 when the team is not banned.
 */
function clanbite_team_challenge_banned_until( int $team_id ): int {
	$until = (int) get_post_meta( $team_id, \Kernowdev\Clanbite\Extensions\Matches\Result_Disputes::TEAM_BAN_META, true );

	return $until > time() ? $until : 0;
}

/**
 * Add an event to a match from code, for add-ons that follow a game themselves. It is checked like any other: see
 * {@see \Kernowdev\Clanbite\Extensions\Matches\Match_Events::normalize()}.
 *
 * Web requests from game servers should use the webhook instead, with a format added on `clanbite_match_report_adapters`.
 *
 * @since 1.13.0
 *
 * @param int                  $match_id    Match post ID.
 * @param array<string, mixed> $event       `type`, `team`, `player`, `points`, `home`, `away`, `period`, `clock`, `label`.
 * @param string               $authority   `official` (public, updates the match), `shared` (public, unofficial) or `private`.
 * @param string|null          $external_id Your own ID for the event, so it is only stored once.
 * @return int|\WP_Error Event ID.
 */
function clanbite_matches_add_event( int $match_id, array $event, string $authority = 'private', ?string $external_id = null ) {
	$class = '\Kernowdev\Clanbite\Extensions\Matches\Match_Events';
	$clean = $class::normalize( $match_id, $event, true );
	if ( is_wp_error( $clean ) ) {
		return $clean;
	}

	return $class::add(
		$match_id,
		$clean,
		array(
			'authority'   => in_array( $authority, array( 'official', 'shared' ), true ) ? $authority : 'private',
			'external_id' => null === $external_id ? null : 'api:' . substr( $external_id, 0, 80 ),
		)
	);
}

/**
 * A match's score and timeline as a viewer may see them. Check the viewer may see the match first.
 *
 * @since 1.13.0
 *
 * @param int      $match_id Match post ID.
 * @param int|null $viewer   Viewer, or null for the current user.
 * @return array<string, mixed> `teams`, `score`, `phase`, `unofficial`, `events`, `serverLog`.
 */
function clanbite_matches_get_events( int $match_id, ?int $viewer = null ): array {
	return \Kernowdev\Clanbite\Extensions\Matches\Match_Events_View::view( $match_id, $viewer ?? get_current_user_id() );
}
