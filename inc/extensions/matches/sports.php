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
 * did (rounds, a score tap, kills, objectives and penalties), so a site that never chooses another sees no change. Core also ships
 * profiles for the major team sports (see `inc/data/sports.php`), and an add-on registers more on the `clanbite_register_sports`
 * action, or replaces a built-in one by registering the same slug. The site owner chooses one under Clanbite → Settings → Matches.
 * A scorer button's `type` is a match event type for the whole site: two sports may share a slug only when its label, kind and
 * points are identical.
 *
 * Arguments:
 * - `label` (string) Name shown in the settings.
 * - `group` (string) `team`, `racket` or empty: only how the settings list orders the sports.
 * - `family` (string) The sport this one is a variation of: Rugby for union, sevens and league. Sports with the same `family` are
 *   offered together, first the sport, then its variation. Leave it out and the sport stands alone.
 * - `family_label` (string) The name of the family (any member's is used), such as "Rugby". Defaults to the label.
 * - `variation` (string) The short name within the family, such as "Sevens". Defaults to the label.
 * - `period` (array) `singular` and `plural` word for a part of a match (Half, Quarter, Round), `count` (how many there normally are,
 *   0 for no fixed number) and `minutes` (how long each lasts, 0 for not timed).
 * - `actions` (array) The buttons on the live scorer, each `type` (slug up to 32 characters), `label`, `kind` (`score` adds points,
 *   `info` only appears on the timeline), optional `points` (what a tap is worth; leave out to use the scorer's "Points per tap"),
 *   `side` (default true: the event belongs to a team) and `primary` (shown as a large button).
 * - `standings` (array) `win`, `draw` and `loss` points for a league table, and optionally:
 *   `bonus` (a list of rules that add league points to a team for one match: `{ type: 'event_count', event: 'try', min: 4,
 *   points: 1 }` for a number of scoring events of one type, `{ type: 'loss_margin', max: 7, points: 1 }` for losing by no more
 *   than that), `points_by_score` (a map from "scored-conceded" to the points that result earns, such as `3-2` => 2, which
 *   replaces win, draw and loss for a score it names), `tiebreakers` (what separates teams level on points, in order, from
 *   `head_to_head`, `difference` and `for`, in that order, before the win rate), `win_overtime`, `loss_overtime`, `win_shootout` and
 *   `loss_shootout` (league points for a match decided that way, when they differ from `win` and `loss`) and `columns` (which of `for`, `against`, `difference` and `bonus` the league
 *   table shows when the block does not say). A sport that uses any of these builds its table from finished matches.
 * - `scoring` (array) How points turn into a score. Leave it out for one running score. `{ type: 'sets', best_of: 5, points: 25,
 *   win_by: 2, cap: 0, decider_points: 15 }` plays a match as sets (volleyball, badminton, tennis): each tap adds a point to the
 *   current set, a set is won at `points` (by `win_by`, or at `cap` when set) and `decider_points` is the target of the deciding
 *   set. The match's score is then **sets won**, so results, disputes and league tables work as they do for any other sport.
 * - `overtime` (array) `label` (such as "Overtime" or "Extra time") and `minutes`: the sport can be played on when level. The live scorer
 *   then has a button that starts it, and a match that went to it is recorded as decided in overtime.
 * - `shootout` (bool) Whether a level match can be settled by a shootout (penalties). The scorer then records each attempt, and the side
 *   with more goals in the shootout wins a match level on the scoreboard.
 *   A sets profile may also have `game`: `{ type: 'tennis', no_ad: false, tiebreak_to: 7 }`. A tap is then a **point**: points make a game
 *   (0, 15, 30, 40, then deuce and advantage, or a golden point when `no_ad`), games make the set (the button `game` adds one directly, to
 *   correct), and at a set level on `points`-all a tiebreak to `tiebreak_to` decides it.
 * - `positions` (array) The places a player can take in a team of this sport, for the squad: each `{ key, label, short, number }`. `key` is a
 *   slug that is unique across every sport (prefix it with the sport, as button types are), `short` is up to four characters and `number`
 *   is the shirt number the position carries (rugby union: 1 to 15) or null.
 * - `squad` (array) `starters` and `bench`: how many a matchday squad has of each (default 11 and 7).
 * - `draws` (bool) Whether a match may end level. When false, full time is refused while the score is level.
 * - `modes` (array of strings) Game modes or formats to choose from (such as `5v5` or `Capture the flag`).
 * - `maps` (array of strings) Maps, courts or pitches to choose from.
 * - `rules` (string) A short rules summary shown to both teams.
 *
 * @since 1.14.0 Standings `bonus`, `points_by_score`, `tiebreakers` and `columns` and the `group` argument come in 1.16.0.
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
	$base          = clanbite_default_sport();
	$out           = array( 'slug' => $slug );
	$out['label']  = isset( $profile['label'] ) && is_string( $profile['label'] ) && '' !== $profile['label'] ? $profile['label'] : $slug;
	$out['group']  = isset( $profile['group'] ) && in_array( $profile['group'], array( 'team', 'racket' ), true ) ? (string) $profile['group'] : '';
	$family        = sanitize_key( (string) ( $profile['family'] ?? '' ) );
	$out['family'] = '' !== $family ? $family : $slug;
	// What the person sees: the sport (family) first, then its variation. A sport with no family is its own, with the one variation.
	$out['family_label'] = isset( $profile['family_label'] ) && is_string( $profile['family_label'] ) && '' !== $profile['family_label'] ? $profile['family_label'] : $out['label'];
	$out['variation']    = isset( $profile['variation'] ) && is_string( $profile['variation'] ) && '' !== $profile['variation'] ? $profile['variation'] : $out['label'];
	$period              = is_array( $profile['period'] ?? null ) ? $profile['period'] : array();
	$out['period']       = array(
		'singular' => isset( $period['singular'] ) ? (string) $period['singular'] : $base['period']['singular'],
		'plural'   => isset( $period['plural'] ) ? (string) $period['plural'] : $base['period']['plural'],
		'count'    => max( 0, min( 99, (int) ( $period['count'] ?? 0 ) ) ),
		'minutes'  => max( 0, min( 600, (int) ( $period['minutes'] ?? 0 ) ) ),
	);
	$out['actions']      = array();
	$actions             = is_array( $profile['actions'] ?? null ) && array() !== $profile['actions'] ? $profile['actions'] : $base['actions'];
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
	$standings         = is_array( $profile['standings'] ?? null ) ? $profile['standings'] : array();
	$out['standings']  = array(
		'win'  => max( 0, (int) ( $standings['win'] ?? $base['standings']['win'] ) ),
		'draw' => max( 0, (int) ( $standings['draw'] ?? $base['standings']['draw'] ) ),
		'loss' => max( 0, (int) ( $standings['loss'] ?? $base['standings']['loss'] ) ),
	);
	$out['standings'] += clanbite_normalize_sport_standings( $standings );
	$scoring           = is_array( $profile['scoring'] ?? null ) ? $profile['scoring'] : array();
	$out['scoring']    = array( 'type' => 'running' );
	if ( 'sets' === ( $scoring['type'] ?? '' ) ) {
		$points         = max( 1, min( 99, (int) ( $scoring['points'] ?? 25 ) ) );
		$cap            = max( 0, min( 199, (int) ( $scoring['cap'] ?? 0 ) ) );
		$out['scoring'] = array(
			'type'           => 'sets',
			// Always odd, so there is a winner: 1, 3, 5, 7 or 9.
			'best_of'        => max( 1, min( 9, (int) ( $scoring['best_of'] ?? 3 ) | 1 ) ),
			'points'         => $points,
			'win_by'         => max( 1, min( 5, (int) ( $scoring['win_by'] ?? 2 ) ) ),
			'cap'            => $cap > $points ? $cap : 0,
			'decider_points' => max( 0, min( 99, (int) ( $scoring['decider_points'] ?? 0 ) ) ),
		);
		$game           = is_array( $scoring['game'] ?? null ) ? $scoring['game'] : array();
		if ( 'tennis' === ( $game['type'] ?? '' ) ) {
			$out['scoring']['game'] = array(
				'type'        => 'tennis',
				'no_ad'       => ! empty( $game['no_ad'] ),
				'tiebreak_to' => max( 3, min( 15, (int) ( $game['tiebreak_to'] ?? 7 ) ) ),
			);
		}
	}
	// Positions, and how big a matchday squad is.
	$out['positions'] = array();
	foreach ( is_array( $profile['positions'] ?? null ) ? $profile['positions'] : array() as $position ) {
		$key = is_array( $position ) ? (string) ( $position['key'] ?? '' ) : '';
		if ( 1 !== preg_match( '/^[a-z0-9_]{1,40}$/', $key ) || empty( $position['label'] ) ) {
			continue;
		}
		$out['positions'][] = array(
			'key'    => $key,
			'label'  => (string) $position['label'],
			'short'  => mb_substr( (string) ( $position['short'] ?? '' ), 0, 4 ),
			'number' => isset( $position['number'] ) && is_numeric( $position['number'] ) ? max( 0, min( 99, (int) $position['number'] ) ) : null,
		);
	}
	$squad        = is_array( $profile['squad'] ?? null ) ? $profile['squad'] : array();
	$out['squad'] = array(
		'starters' => max( 1, min( 60, (int) ( $squad['starters'] ?? 11 ) ) ),
		'bench'    => max( 0, min( 60, (int) ( $squad['bench'] ?? 7 ) ) ),
	);

	// Playing on when level, and settling it by a shootout.
	$overtime        = is_array( $profile['overtime'] ?? null ) ? $profile['overtime'] : null;
	$out['overtime'] = null !== $overtime
		? array(
			'label'   => isset( $overtime['label'] ) && is_string( $overtime['label'] ) && '' !== $overtime['label'] ? $overtime['label'] : __( 'Overtime', 'clanbite' ),
			'minutes' => max( 0, min( 600, (int) ( $overtime['minutes'] ?? 0 ) ) ),
		)
		: null;
	$out['shootout'] = ! empty( $profile['shootout'] );
	// A match played as sets always has a winner.
	$out['draws'] = 'sets' !== $out['scoring']['type'] && ( ! isset( $profile['draws'] ) || (bool) $profile['draws'] );
	foreach ( array( 'modes', 'maps' ) as $list ) {
		$out[ $list ] = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', is_array( $profile[ $list ] ?? null ) ? $profile[ $list ] : array() ) ) ) ) );
	}
	$out['rules'] = isset( $profile['rules'] ) ? sanitize_textarea_field( (string) $profile['rules'] ) : '';

	return $out;
}

/**
 * Check the optional parts of a profile's standings: bonus rules, score tables, tiebreakers and column hints.
 *
 * Anything malformed is left out, so one bad rule never breaks a league table.
 *
 * @since 1.16.0
 *
 * @param array<string, mixed> $standings The profile's `standings` as registered.
 * @return array<string, mixed> `bonus`, `points_by_score`, `tiebreakers`, `columns`, and any of `win_overtime`, `loss_overtime`, `win_shootout`, `loss_shootout` the sport sets.
 */
function clanbite_normalize_sport_standings( array $standings ): array {
	$bonus = array();
	foreach ( is_array( $standings['bonus'] ?? null ) ? $standings['bonus'] : array() as $rule ) {
		if ( ! is_array( $rule ) ) {
			continue;
		}
		$points = max( 1, min( 10, (int) ( $rule['points'] ?? 1 ) ) );
		$type   = (string) ( $rule['type'] ?? '' );
		if ( 'event_count' === $type && 1 === preg_match( '/^[a-z0-9_]{1,32}$/', (string) ( $rule['event'] ?? '' ) ) ) {
			$bonus[] = array(
				'type'   => 'event_count',
				'event'  => (string) $rule['event'],
				'min'    => max( 1, min( 99, (int) ( $rule['min'] ?? 1 ) ) ),
				'points' => $points,
			);
		} elseif ( 'loss_margin' === $type ) {
			$bonus[] = array(
				'type'   => 'loss_margin',
				'max'    => max( 1, min( 1000, (int) ( $rule['max'] ?? 1 ) ) ),
				'points' => $points,
			);
		}
	}
	$table = array();
	foreach ( is_array( $standings['points_by_score'] ?? null ) ? $standings['points_by_score'] : array() as $line => $points ) {
		if ( 1 === preg_match( '/^\d{1,3}-\d{1,3}$/', (string) $line ) ) {
			$table[ (string) $line ] = max( 0, min( 20, (int) $points ) );
		}
	}
	// Keep the order the sport gave: a tiebreaker listed first decides first.
	$pick = static fn( $values, array $allowed ): array => array_values( array_unique( array_filter( is_array( $values ) ? array_map( 'strval', $values ) : array(), static fn( string $v ): bool => in_array( $v, $allowed, true ) ) ) );
	// What a match decided in overtime or by a shootout is worth, when it differs from a win or a loss in regulation.
	$extra = array();
	foreach ( array( 'win_overtime', 'loss_overtime', 'win_shootout', 'loss_shootout' ) as $key ) {
		if ( isset( $standings[ $key ] ) ) {
			$extra[ $key ] = max( 0, (int) $standings[ $key ] );
		}
	}

	return array(
		'bonus'           => $bonus,
		'points_by_score' => $table,
		'tiebreakers'     => $pick( $standings['tiebreakers'] ?? null, array( 'head_to_head', 'difference', 'for' ) ),
		'columns'         => $pick( $standings['columns'] ?? null, array( 'for', 'against', 'difference', 'bonus' ) ),
	) + $extra;
}

/**
 * The sports that ship with Clanbite, besides the default `esports`.
 *
 * @since 1.16.0
 *
 * @return array<string, array<string, mixed>> Profiles keyed by slug, as {@see clanbite_register_sport()} takes them.
 */
function clanbite_builtin_sports(): array {
	static $sports = null;
	if ( null === $sports ) {
		$file   = dirname( __DIR__, 2 ) . '/data/sports.php';
		$sports = is_readable( $file ) ? (array) require $file : array();
	}

	return $sports;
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
		// Core's own sports first, so an add-on registering the same slug on the action below replaces one.
		foreach ( clanbite_builtin_sports() as $builtin_slug => $builtin ) {
			clanbite_register_sport( (string) $builtin_slug, $builtin );
		}

		/**
		 * Fires when sport profiles are collected. Register yours with {@see clanbite_register_sport()}.
		 *
		 * @since 1.14.0
		 */
		do_action( 'clanbite_register_sports' );
	}
	$all   = array( 'esports' => clanbite_normalize_sport( 'esports', clanbite_default_sport() ) );
	$rest  = array();
	$order = array(
		'team'   => 1,
		'racket' => 2,
		''       => 3,
	);
	$index = array();
	foreach ( is_array( $clanbite_sports ) ? $clanbite_sports : array() as $slug => $profile ) {
		if ( is_array( $profile ) && 'esports' !== $slug ) {
			$rest[ $slug ]  = clanbite_normalize_sport( (string) $slug, $profile );
			$index[ $slug ] = count( $index );
		}
	}
	// Esports first, then the sports by group and name, with the variations of one sport in the order they were registered (Union,
	// Sevens, League); whatever an add-on registers without a group follows.
	uasort(
		$rest,
		static function ( array $a, array $b ) use ( $order, $index ): int {
			if ( $order[ $a['group'] ] !== $order[ $b['group'] ] ) {
				return $order[ $a['group'] ] <=> $order[ $b['group'] ];
			}
			$by_name = strcasecmp( $a['family_label'], $b['family_label'] );

			return 0 !== $by_name ? $by_name : $index[ $a['slug'] ] <=> $index[ $b['slug'] ];
		}
	);
	$all += $rest;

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
 * The sports as a person chooses them: first the sport, then its variation (Rugby, then Union, Sevens or League).
 *
 * A sport that is not a variation of another is a sport of its own with one variation, so every sport appears exactly once. Esports comes
 * first, then the sports by group and name; the variations of a sport keep the order they were registered in.
 *
 * @since 1.16.0
 *
 * @return array<string, array{label: string, options: array<string, string>}> Sport (family) slug => its label and its variations (sport slug => short name).
 */
function clanbite_get_sport_groups(): array {
	$groups = array();
	foreach ( clanbite_get_sports() as $slug => $sport ) {
		$family = (string) $sport['family'];
		if ( ! isset( $groups[ $family ] ) ) {
			$groups[ $family ] = array(
				'label'   => (string) $sport['family_label'],
				'options' => array(),
			);
		}
		$groups[ $family ]['options'][ $slug ] = (string) $sport['variation'];
	}

	return $groups;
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

/**
 * Whether a match is played as sets (volleyball, tennis, badminton), so its score is sets won and the points of each set are kept.
 *
 * @since 1.16.0
 *
 * @param int $match_id Match post ID, or 0 for the site's sport.
 * @return bool
 */
function clanbite_sport_uses_sets( int $match_id = 0 ): bool {
	return 'sets' === ( clanbite_get_active_sport( $match_id )['scoring']['type'] ?? 'running' );
}

/**
 * The points of each set in a finished or running match, such as `array( array( 25, 20 ), array( 22, 25 ) )`.
 *
 * Read back from what the scorer stored, and only trusted while it agrees with the score on the match: the sets must add up to the sets
 * won, so a score corrected by hand never shows set scores that contradict it.
 *
 * @since 1.16.0
 *
 * @param int $match_id Match post ID.
 * @return array<int, array{0: int, 1: int}> Home and away points per set, empty when there are none or they do not match the score.
 */
function clanbite_match_set_scores( int $match_id ): array {
	$stored = json_decode( (string) get_post_meta( $match_id, 'clanbite_match_sets', true ), true );
	if ( ! is_array( $stored ) || array() === $stored ) {
		return array();
	}
	$sets = array();
	$won  = array( 0, 0 );
	foreach ( $stored as $set ) {
		if ( ! is_array( $set ) || 2 !== count( $set ) || ! is_numeric( $set[0] ) || ! is_numeric( $set[1] ) ) {
			return array();
		}
		$sets[] = array( max( 0, (int) $set[0] ), max( 0, (int) $set[1] ) );
		if ( (int) $set[0] !== (int) $set[1] ) {
			++$won[ (int) $set[0] > (int) $set[1] ? 0 : 1 ];
		}
	}

	return (int) get_post_meta( $match_id, 'clanbite_match_home_score', true ) === $won[0] && (int) get_post_meta( $match_id, 'clanbite_match_away_score', true ) === $won[1] ? $sets : array();
}

/**
 * The points of each set as text, such as "25–20, 22–25".
 *
 * @since 1.16.0
 *
 * @param array<int, array{0: int, 1: int}> $sets Home and away points per set, as {@see clanbite_match_set_scores()} gives them.
 * @return string Plain text (escape it where it is printed); empty when there are no sets.
 */
function clanbite_format_set_scores( array $sets ): string {
	$parts = array();
	foreach ( $sets as $set ) {
		$parts[] = clanbite_format_number( (int) $set[0], array( 'context' => 'sets' ) ) . '–' . clanbite_format_number( (int) $set[1], array( 'context' => 'sets' ) );
	}

	return implode( ', ', $parts );
}

/**
 * Fix a match to the sport it is played under, so a later change of the site's sport does not reinterpret it.
 *
 * A match with no sport of its own follows its game's sport, then the site's, **each time it is read**. That suits a match still to be
 * played (a club that switches sport plays its next fixtures under the new one) but not one that has started: its events add up by
 * the sport's rules, and its league points come from them. So a match is pinned (`clanbite_match_sport` post meta) when its first
 * official event arrives and when it is finished, and `clanbite_get_active_sport()` then reads the match's own choice. Safe to call
 * again: a match that already has a sport keeps it.
 *
 * @since 1.16.0
 *
 * @param int $match_id Match post ID.
 * @return string The slug the match is now (and stays) pinned to.
 */
function clanbite_pin_match_sport( int $match_id ): string {
	$stored = sanitize_key( (string) get_post_meta( $match_id, 'clanbite_match_sport', true ) );
	if ( '' !== $stored ) {
		return $stored;
	}
	$slug = (string) clanbite_get_active_sport( $match_id )['slug'];
	update_post_meta( $match_id, 'clanbite_match_sport', $slug );

	return $slug;
}

/**
 * The side that won a finished match: the higher score, or, when level, the side that won the shootout.
 *
 * Every place that needs a winner reads it here, so a match settled by a shootout has the same winner in its result, its card, the
 * results list and the league table. Level with no shootout is a draw.
 *
 * @since 1.16.0
 *
 * @param int $match_id   Match post ID.
 * @param int $home_score Home score (sets won for a sport played as sets).
 * @param int $away_score Away score.
 * @return string `home`, `away`, or empty for a draw.
 */
function clanbite_match_winner_side( int $match_id, int $home_score, int $away_score ): string {
	if ( $home_score !== $away_score ) {
		return $home_score > $away_score ? 'home' : 'away';
	}
	$home = (int) get_post_meta( $match_id, 'clanbite_match_shootout_home', true );
	$away = (int) get_post_meta( $match_id, 'clanbite_match_shootout_away', true );
	if ( 'shootout' === (string) get_post_meta( $match_id, 'clanbite_match_decided', true ) && $home !== $away ) {
		return $home > $away ? 'home' : 'away';
	}

	return '';
}

/**
 * How a match was decided: in regulation, in overtime, or by a shootout.
 *
 * @since 1.16.0
 *
 * @param int $match_id Match post ID.
 * @return array{decided: string, home: int, away: int} `decided` is `regulation`, `overtime` or `shootout`; `home` and `away` are the shootout goals.
 */
function clanbite_match_decided_in( int $match_id ): array {
	$decided = sanitize_key( (string) get_post_meta( $match_id, 'clanbite_match_decided', true ) );

	return array(
		'decided' => in_array( $decided, array( 'overtime', 'shootout' ), true ) ? $decided : 'regulation',
		'home'    => (int) get_post_meta( $match_id, 'clanbite_match_shootout_home', true ),
		'away'    => (int) get_post_meta( $match_id, 'clanbite_match_shootout_away', true ),
	);
}

/**
 * How a match was decided, as a few words ("After overtime", "4–3 on penalties").
 *
 * @since 1.16.0
 *
 * @param string $decided        `overtime` or `shootout` (anything else gives an empty string).
 * @param int    $home           Shootout goals of the home side.
 * @param int    $away           Shootout goals of the away side.
 * @param string $overtime_label The sport's word for playing on ("Overtime", "Extra time"); a general word when empty.
 * @return string Plain text.
 */
function clanbite_format_decided( string $decided, int $home = 0, int $away = 0, string $overtime_label = '' ): string {
	if ( 'shootout' === $decided ) {
		/* translators: 1: home goals, 2: away goals in the penalty shootout. */
		return sprintf( __( '%1$d–%2$d on penalties', 'clanbite' ), $home, $away );
	}
	if ( 'overtime' === $decided ) {
		/* translators: %s: the sport's word for playing on, such as overtime or extra time. */
		return sprintf( __( 'After %s', 'clanbite' ), strtolower( '' !== $overtime_label ? $overtime_label : __( 'overtime', 'clanbite' ) ) );
	}

	return '';
}

/**
 * How a match was decided, as a few words to print next to its score ("After overtime", "4–3 on penalties").
 *
 * @since 1.16.0
 *
 * @param int $match_id Match post ID.
 * @return string Plain text; empty for a match decided in regulation.
 */
function clanbite_match_decided_label( int $match_id ): string {
	$in       = clanbite_match_decided_in( $match_id );
	$overtime = clanbite_get_active_sport( $match_id )['overtime'] ?? null;

	return clanbite_format_decided( $in['decided'], $in['home'], $in['away'], is_array( $overtime ) ? (string) $overtime['label'] : '' );
}

/**
 * Match time as text: `12:34`, or `1:05:09` from an hour.
 *
 * @since 1.16.0
 *
 * @param int $seconds Seconds of match time.
 * @return string
 */
function clanbite_format_match_clock( int $seconds ): string {
	$seconds = max( 0, $seconds );
	if ( $seconds >= HOUR_IN_SECONDS ) {
		return sprintf( '%d:%02d:%02d', intdiv( $seconds, HOUR_IN_SECONDS ), intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ), $seconds % MINUTE_IN_SECONDS );
	}

	return sprintf( '%02d:%02d', intdiv( $seconds, MINUTE_IN_SECONDS ), $seconds % MINUTE_IN_SECONDS );
}

/**
 * Every position of every sport, by key: `array( key => array( label, short, number, sport ) )`.
 *
 * A squad stores a position by its key, so a label is found here whichever sport the site plays now.
 *
 * @since 1.16.0
 *
 * @return array<string, array{label: string, short: string, number: int|null, sport: string}>
 */
function clanbite_get_positions(): array {
	$all = array();
	foreach ( clanbite_get_sports() as $slug => $sport ) {
		foreach ( $sport['positions'] as $position ) {
			$all[ $position['key'] ] = array(
				'label'  => $position['label'],
				'short'  => $position['short'],
				'number' => $position['number'],
				'sport'  => (string) $slug,
			);
		}
	}

	return $all;
}
