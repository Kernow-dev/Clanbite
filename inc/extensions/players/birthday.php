<?php
/**
 * Player birthdays: parsing, privacy and formatting.
 *
 * A birthday is stored in the `clanbite_player_birthday` user meta as `Y-m-d`. It is a calendar date, not a moment in time, so it
 * is always formatted in UTC from midday: no site time zone can move it to another day. "Today" is the site's own date.
 *
 * Anything that shows a birthday or an age must go through {@see clanbite_players_get_birthday_data()}, which applies the
 * player's privacy choices for the person looking.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * User meta: who may see the birthday (`everyone`, `members`, `friends` or `only_me`).
 */
const CLANBITE_BIRTHDAY_VISIBILITY_META = 'clanbite_player_birthday_visibility';

/**
 * User meta: which parts others may see (`full` or `day_month`, which also hides the age).
 */
const CLANBITE_BIRTHDAY_PARTS_META = 'clanbite_player_birthday_parts';

/**
 * The choices for who may see something of a player's.
 *
 * @since 1.10.0
 *
 * @return array<string, string> Slug => label. `friends` is only offered while an add-on provides friendships.
 */
function clanbite_players_audience_choices(): array {
	$choices = array(
		'everyone' => __( 'Everyone', 'clanbite' ),
		'members'  => __( 'Signed-in members', 'clanbite' ),
		'friends'  => __( 'My friends', 'clanbite' ),
		'only_me'  => __( 'Only me', 'clanbite' ),
	);
	if ( ! clanbite_players_friends_available() ) {
		unset( $choices['friends'] );
	}

	return $choices;
}

/**
 * Whether a viewer belongs to an audience a player chose.
 *
 * The player always does. An unknown audience, or `friends` without a friendship provider, lets nobody else in.
 *
 * @since 1.10.0
 *
 * @param string $audience  `everyone`, `members`, `friends` or `only_me`.
 * @param int    $owner_id  Player who made the choice.
 * @param int    $viewer_id Person looking (0 when signed out).
 * @return bool
 */
function clanbite_players_viewer_in_audience( string $audience, int $owner_id, int $viewer_id ): bool {
	if ( $viewer_id > 0 && $viewer_id === $owner_id ) {
		return true;
	}

	switch ( $audience ) {
		case 'everyone':
			return true;
		case 'members':
			return $viewer_id > 0;
		case 'friends':
			return $viewer_id > 0 && clanbite_players_are_friends( $owner_id, $viewer_id );
		default:
			return false;
	}
}

/**
 * Parse a stored birthday.
 *
 * @since 1.10.0
 *
 * @param string $birthday `Y-m-d`.
 * @return \DateTimeImmutable|null Midday UTC on that date; null when empty, not a real date, in the future or before 1900.
 */
function clanbite_players_parse_birthday( string $birthday ): ?\DateTimeImmutable {
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $birthday ), $m ) ) {
		return null;
	}
	if ( (int) $m[1] < 1900 || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return null;
	}
	if ( trim( $birthday ) > current_time( 'Y-m-d' ) ) {
		return null;
	}

	return new \DateTimeImmutable( trim( $birthday ) . ' 12:00:00', new \DateTimeZone( 'UTC' ) );
}

/**
 * Who may see a player's birthday.
 *
 * @since 1.10.0
 *
 * @param int $user_id Player.
 * @return string `everyone`, `members`, `friends` or `only_me`.
 */
function clanbite_players_get_birthday_visibility( int $user_id ): string {
	$stored = (string) get_user_meta( $user_id, CLANBITE_BIRTHDAY_VISIBILITY_META, true );

	if ( ! in_array( $stored, array( 'everyone', 'members', 'friends', 'only_me' ), true ) ) {
		/**
		 * Filters who may see the birthday of a player who has not chosen yet.
		 *
		 * @since 1.10.0
		 *
		 * @param string $visibility `everyone` (default), `members`, `friends` or `only_me`.
		 * @param int    $user_id    Player.
		 */
		$stored = (string) apply_filters( 'clanbite_players_birthday_default_visibility', 'everyone', $user_id );
	}

	return $stored;
}

/**
 * Which parts of the birthday other people may see.
 *
 * @since 1.10.0
 *
 * @param int $user_id Player.
 * @return string `full` (date, year and age) or `day_month`.
 */
function clanbite_players_get_birthday_parts( int $user_id ): string {
	return 'day_month' === get_user_meta( $user_id, CLANBITE_BIRTHDAY_PARTS_META, true ) ? 'day_month' : 'full';
}

/**
 * Whether a viewer may see a player's birthday at all.
 *
 * @since 1.10.0
 *
 * @param int $user_id   Player.
 * @param int $viewer_id Person looking (0 when signed out).
 * @return bool
 */
function clanbite_players_can_view_birthday( int $user_id, int $viewer_id ): bool {
	$can = clanbite_players_viewer_in_audience( clanbite_players_get_birthday_visibility( $user_id ), $user_id, $viewer_id );

	/**
	 * Filters whether a viewer may see a player's birthday.
	 *
	 * @since 1.10.0
	 *
	 * @param bool $can       Result of the player's own privacy choice.
	 * @param int  $user_id   Player.
	 * @param int  $viewer_id Person looking (0 when signed out).
	 */
	return (bool) apply_filters( 'clanbite_players_can_view_birthday', $can, $user_id, $viewer_id );
}

/**
 * The next time a birthday comes round, on or after a given day. A 29 February birthday falls on 28 February in other years.
 *
 * @since 1.10.0
 *
 * @param \DateTimeImmutable $birth Date of birth (from {@see clanbite_players_parse_birthday()}).
 * @param string             $today Day to count from, `Y-m-d`.
 * @return \DateTimeImmutable Midday UTC.
 */
function clanbite_players_next_birthday( \DateTimeImmutable $birth, string $today ): \DateTimeImmutable {
	$year  = (int) substr( $today, 0, 4 );
	$month = (int) $birth->format( 'n' );
	$day   = (int) $birth->format( 'j' );

	for ( $offset = 0; $offset < 2; $offset++ ) {
		$use  = checkdate( $month, $day, $year + $offset ) ? $day : $day - 1;
		$next = sprintf( '%04d-%02d-%02d', $year + $offset, $month, $use );
		if ( $next >= $today ) {
			break;
		}
	}

	return new \DateTimeImmutable( $next . ' 12:00:00', new \DateTimeZone( 'UTC' ) );
}

/**
 * Everything about a player's birthday that a viewer is allowed to know.
 *
 * @since 1.10.0
 *
 * @param int      $user_id   Player.
 * @param int|null $viewer_id Person looking. Default: the current user.
 * @return array{date: \DateTimeImmutable, next: \DateTimeImmutable, show_year: bool, age: int|null, turning: int|null, days_until: int, is_today: bool}|null
 *         Null when there is no valid birthday or the viewer may not see it. `age` and `turning` are null when the player keeps
 *         their birth year to themselves; callers must then not print the year of `date`.
 */
function clanbite_players_get_birthday_data( int $user_id, ?int $viewer_id = null ): ?array {
	if ( $user_id < 1 ) {
		return null;
	}
	$viewer_id = null === $viewer_id ? get_current_user_id() : $viewer_id;
	$birth     = clanbite_players_parse_birthday( (string) clanbite_players_get_display_birthday( $user_id ) );
	if ( null === $birth || ! clanbite_players_can_view_birthday( $user_id, $viewer_id ) ) {
		return null;
	}

	$today = current_time( 'Y-m-d' );
	$next  = clanbite_players_next_birthday( $birth, $today );
	$now   = new \DateTimeImmutable( $today . ' 12:00:00', new \DateTimeZone( 'UTC' ) );
	$days  = (int) $now->diff( $next )->days;

	$show_year = $viewer_id === $user_id || 'full' === clanbite_players_get_birthday_parts( $user_id );
	$turning   = (int) $next->format( 'Y' ) - (int) $birth->format( 'Y' );

	return array(
		'date'       => $birth,
		'next'       => $next,
		'show_year'  => $show_year,
		'age'        => $show_year ? ( 0 === $days ? $turning : max( 0, $turning - 1 ) ) : null,
		'turning'    => $show_year ? $turning : null,
		'days_until' => $days,
		'is_today'   => 0 === $days,
	);
}

/**
 * Remove the year from a PHP date format, with the punctuation that went with it.
 *
 * @since 1.10.0
 *
 * @param string $format PHP date format, for example `F j, Y`.
 * @return string For example `F j`; `j F` when nothing usable is left.
 */
function clanbite_players_date_format_without_year( string $format ): string {
	// A year token that is not escaped, with a following CJK year sign (escaped or not).
	$format = (string) preg_replace( '/(?<!\\\\)[Yyo](\\\\?年|\\\\?년)?/u', '', $format );
	$format = (string) preg_replace( '/^[\s,.\/\-]+|[\s,\/\-]+$/u', '', $format );
	$format = trim( (string) preg_replace( '/([,\/\-])\s*(?=[,\/\-])/', '', $format ) );

	return preg_match( '/(?<!\\\\)[dDjlFmMn]/', $format ) ? $format : 'j F';
}

/**
 * Format a birthday, or any other calendar date, in the site's language.
 *
 * @since 1.10.0
 *
 * @param \DateTimeImmutable $date      Date at midday UTC.
 * @param string             $format    PHP date format; empty for the format chosen under Settings → General.
 * @param bool               $with_year False leaves the year out whatever the format says.
 * @return string
 */
function clanbite_players_format_date( \DateTimeImmutable $date, string $format = '', bool $with_year = true ): string {
	if ( '' === $format ) {
		$format = (string) get_option( 'date_format', 'F j, Y' );
	}
	if ( ! $with_year ) {
		// Formats that carry the year inside another token cannot be trimmed.
		$format = preg_match( '/(?<!\\\\)[cruU]/', $format ) ? 'j F' : clanbite_players_date_format_without_year( $format );
	}

	return (string) wp_date( $format, $date->getTimestamp(), new \DateTimeZone( 'UTC' ) );
}

/**
 * Keep birthdays out of the core users REST routes for people who may not see them.
 *
 * `/wp/v2/users` returns registered meta to anyone who can read the user, so the privacy choice is applied there too. Someone
 * editing the user (themselves or an administrator, `context=edit`) keeps the stored value.
 *
 * @since 1.10.0
 *
 * @param \WP_REST_Response $response Response.
 * @param \WP_User          $user     User being returned.
 * @param \WP_REST_Request  $request  Request.
 * @return \WP_REST_Response
 */
function clanbite_players_redact_rest_birthday( $response, $user, $request ) {
	if ( ! $response instanceof \WP_REST_Response || ! $user instanceof \WP_User ) {
		return $response;
	}
	$data = $response->get_data();
	if ( ! is_array( $data ) || empty( $data['meta']['clanbite_player_birthday'] ) ) {
		return $response;
	}

	$viewer_id = get_current_user_id();
	if ( 'edit' === $request->get_param( 'context' ) && current_user_can( 'edit_user', $user->ID ) ) {
		return $response;
	}

	// The raw value includes the year, so it is only for viewers who may see all of it.
	$allowed = $viewer_id === (int) $user->ID
		|| ( 'full' === clanbite_players_get_birthday_parts( (int) $user->ID ) && clanbite_players_can_view_birthday( (int) $user->ID, $viewer_id ) );
	if ( ! $allowed ) {
		$data['meta']['clanbite_player_birthday'] = '';
		$response->set_data( $data );
	}

	return $response;
}
add_filter( 'rest_prepare_user', 'clanbite_players_redact_rest_birthday', 10, 3 );
