<?php
/**
 * Sport profiles: what a match is made of in the sport a site plays.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register a sport profile.
 *
 * A profile tells Clanbite how to talk about and score a match in one sport. The built-in `esports` profile is what Clanbite always
 * did (rounds, a score tap, kills, objectives and penalties), so a site that never chooses another sees no change. An add-on
 * registers more (football, ice hockey, basketball) on the `clanbite_register_sports` action; the site owner chooses one under
 * Clanbite → Settings → Matches.
 *
 * Arguments:
 * - `label` (string) Name shown in the settings.
 * - `period` (array) `singular` and `plural` word for a part of a match (Half, Quarter, Round), `count` (how many there normally are,
 *   0 for no fixed number) and `minutes` (how long each lasts, 0 for not timed).
 * - `actions` (array) The buttons on the live scorer, each `type` (slug up to 32 characters), `label`, `kind` (`score` adds points,
 *   `info` only appears on the timeline), optional `points` (what a tap is worth; leave out to use the scorer's "Points per tap"),
 *   `side` (default true: the event belongs to a team) and `primary` (shown as a large button).
 * - `standings` (array) `win`, `draw` and `loss` points for a league table.
 * - `draws` (bool) Whether a match may end level. When false, full time is refused while the score is level.
 * - `modes` (array of strings) Game modes or formats to choose from (such as `5v5` or `Capture the flag`).
 * - `maps` (array of strings) Maps, courts or pitches to choose from.
 * - `rules` (string) A short rules summary shown to both teams.
 *
 * @since 1.14.0
 *
 * @param string               $slug Unique slug (lowercase letters, numbers, `-` and `_`).
 * @param array<string, mixed> $args Profile.
 * @return void
 */
function clanbite_register_sport( string $slug, array $args ): void {
	global $clanbite_sports;

	$slug = sanitize_key( $slug );
	if ( '' === $slug ) {
		return;
	}
	$clanbite_sports          = is_array( $clanbite_sports ) ? $clanbite_sports : array();
	$clanbite_sports[ $slug ] = $args;
}

/**
 * The built-in profile: what Clanbite always did for matches.
 *
 * @return array<string, mixed>
 */
function clanbite_default_sport(): array {
	return array(
		'label'     => __( 'Esports and games', 'clanbite' ),
		'period'    => array(
			'singular' => __( 'Round', 'clanbite' ),
			'plural'   => __( 'Rounds', 'clanbite' ),
			'count'    => 0,
			'minutes'  => 0,
		),
		'actions'   => array(
			array(
				'type'    => 'score',
				'label'   => __( '+ Score', 'clanbite' ),
				'kind'    => 'score',
				'primary' => true,
			),
			array(
				'type'  => 'kill',
				'label' => __( 'Kill', 'clanbite' ),
				'kind'  => 'info',
			),
			array(
				'type'  => 'objective',
				'label' => __( 'Objective', 'clanbite' ),
				'kind'  => 'info',
			),
			array(
				'type'  => 'penalty',
				'label' => __( 'Penalty', 'clanbite' ),
				'kind'  => 'info',
			),
		),
		'standings' => array(
			'win'  => 3,
			'draw' => 1,
			'loss' => 0,
		),
		'draws'     => true,
	);
}

/**
 * Check one profile and fill in what it leaves out from the built-in one.
 *
 * @param string               $slug    Slug.
 * @param array<string, mixed> $profile Profile as registered.
 * @return array<string, mixed>
 */
function clanbite_normalize_sport( string $slug, array $profile ): array {
	$base           = clanbite_default_sport();
	$out            = array( 'slug' => $slug );
	$out['label']   = isset( $profile['label'] ) && is_string( $profile['label'] ) && '' !== $profile['label'] ? $profile['label'] : $slug;
	$period         = is_array( $profile['period'] ?? null ) ? $profile['period'] : array();
	$out['period']  = array(
		'singular' => isset( $period['singular'] ) ? (string) $period['singular'] : $base['period']['singular'],
		'plural'   => isset( $period['plural'] ) ? (string) $period['plural'] : $base['period']['plural'],
		'count'    => max( 0, min( 99, (int) ( $period['count'] ?? 0 ) ) ),
		'minutes'  => max( 0, min( 600, (int) ( $period['minutes'] ?? 0 ) ) ),
	);
	$out['actions'] = array();
	$actions        = is_array( $profile['actions'] ?? null ) && array() !== $profile['actions'] ? $profile['actions'] : $base['actions'];
	foreach ( $actions as $action ) {
		$type = is_array( $action ) && isset( $action['type'] ) ? (string) $action['type'] : '';
		if ( 1 !== preg_match( '/^[a-z0-9_]{1,32}$/', $type ) || empty( $action['label'] ) ) {
			continue;
		}
		$entry = array(
			'type'    => $type,
			'label'   => (string) $action['label'],
			'kind'    => 'score' === ( $action['kind'] ?? 'info' ) ? 'score' : 'info',
			'side'    => ! isset( $action['side'] ) || (bool) $action['side'],
			'primary' => ! empty( $action['primary'] ),
		);
		if ( 'score' === $entry['kind'] && isset( $action['points'] ) ) {
			$entry['points'] = max( -1000, min( 1000, (int) $action['points'] ) );
		}
		$out['actions'][] = $entry;
	}
	$standings        = is_array( $profile['standings'] ?? null ) ? $profile['standings'] : array();
	$out['standings'] = array(
		'win'  => max( 0, (int) ( $standings['win'] ?? $base['standings']['win'] ) ),
		'draw' => max( 0, (int) ( $standings['draw'] ?? $base['standings']['draw'] ) ),
		'loss' => max( 0, (int) ( $standings['loss'] ?? $base['standings']['loss'] ) ),
	);
	$out['draws']     = ! isset( $profile['draws'] ) || (bool) $profile['draws'];
	foreach ( array( 'modes', 'maps' ) as $list ) {
		$out[ $list ] = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', is_array( $profile[ $list ] ?? null ) ? $profile[ $list ] : array() ) ) ) ) );
	}
	$out['rules'] = isset( $profile['rules'] ) ? sanitize_textarea_field( (string) $profile['rules'] ) : '';

	return $out;
}

/**
 * Every sport profile, the built-in one first.
 *
 * @return array<string, array<string, mixed>> Keyed by slug.
 */
function clanbite_get_sports(): array {
	global $clanbite_sports;

	static $ran = false;
	if ( ! $ran ) {
		$ran = true;

		/**
		 * Fires when sport profiles are collected. Register yours with {@see clanbite_register_sport()}.
		 *
		 * @since 1.14.0
		 */
		do_action( 'clanbite_register_sports' );
	}
	$all = array( 'esports' => clanbite_normalize_sport( 'esports', clanbite_default_sport() ) );
	foreach ( is_array( $clanbite_sports ) ? $clanbite_sports : array() as $slug => $profile ) {
		if ( is_array( $profile ) && 'esports' !== $slug ) {
			$all[ $slug ] = clanbite_normalize_sport( (string) $slug, $profile );
		}
	}

	/**
	 * Filters the sport profiles.
	 *
	 * @since 1.14.0
	 *
	 * @param array<string, array<string, mixed>> $sports Profiles keyed by slug, each already checked.
	 */
	return (array) apply_filters( 'clanbite_sports', $all );
}

/**
 * The sport a match is played under: the one chosen for that match, or else the site's.
 *
 * @param int $match_id Match post ID, or 0 for the site's own choice.
 * @return array<string, mixed> The profile, or the built-in one when the choice is missing or no longer registered.
 */
function clanbite_get_active_sport( int $match_id = 0 ): array {
	$sports   = clanbite_get_sports();
	$settings = get_option( 'clanbite_matches_settings', array() );
	$slug     = is_array( $settings ) && isset( $settings['sport'] ) ? sanitize_key( (string) $settings['sport'] ) : 'esports';
	if ( $match_id > 0 ) {
		// The match's own choice, else the sport its game plays by, else the site's.
		$chosen = sanitize_key( (string) get_post_meta( $match_id, 'clanbite_match_sport', true ) );
		if ( '' === $chosen && class_exists( \Kernowdev\Clanbite\Extensions\Matches\Games::class ) ) {
			$game   = \Kernowdev\Clanbite\Extensions\Matches\Games::get( (int) get_post_meta( $match_id, 'clanbite_match_game', true ) );
			$chosen = $game ? (string) $game['sport'] : '';
		}
		$slug = '' !== $chosen && isset( $sports[ $chosen ] ) ? $chosen : $slug;
	}

	/**
	 * Filters the slug of the sport in use.
	 *
	 * @since 1.14.0
	 *
	 * @param string $slug     Slug from the match, or else from the Matches setting.
	 * @param int    $match_id Match post ID, or 0 when asking for the site's own.
	 */
	$slug = (string) apply_filters( 'clanbite_active_sport', $slug, $match_id );

	return $sports[ $slug ] ?? $sports['esports'];
}

/**
 * The words for one part of a match, such as "Half 2" or "Round 3".
 *
 * @since 1.14.0
 *
 * @param int $number   Which part (1 for the first).
 * @param int $match_id Match post ID, or 0 for the site's sport.
 * @return string
 */
function clanbite_sport_period_label( int $number, int $match_id = 0 ): string {
	$period = clanbite_get_active_sport( $match_id )['period'];
	// The built-in wording keeps the translation Clanbite always had.
	if ( __( 'Round', 'clanbite' ) === $period['singular'] ) {
		/* translators: %d: round or period number. */
		return sprintf( __( 'Round %d', 'clanbite' ), $number );
	}

	return sprintf( '%1$s %2$d', $period['singular'], $number );
}

/**
 * Whether the sport in use allows a match to end level.
 *
 * @since 1.14.0
 *
 * @param int $match_id Match post ID, or 0 for the site's sport.
 * @return bool
 */
function clanbite_sport_allows_draws( int $match_id = 0 ): bool {
	return (bool) clanbite_get_active_sport( $match_id )['draws'];
}
