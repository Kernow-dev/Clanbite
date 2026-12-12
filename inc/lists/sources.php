<?php
/**
 * Clanbite core's list sources: players, team rosters, birthdays and teams.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether lists drawn from every member of the site may be shown. Like the player directory, they need public player profiles.
 *
 * @since 1.10.0
 *
 * @return bool
 */
function clanbite_list_can_view_all_players(): bool {
	return clanbite_players_profiles_enabled();
}

/**
 * The teams a player belongs to.
 *
 * @since 1.10.0
 *
 * @param int $user_id Player.
 * @return int[] Team IDs.
 */
function clanbite_players_get_team_ids( int $user_id ): array {
	if ( $user_id < 1 || ! post_type_exists( 'clanbite_team' ) ) {
		return array();
	}
	$indexed  = get_user_meta( $user_id, 'clanbite_team_membership_ids', true );
	$authored = get_posts(
		array(
			'post_type'      => 'clanbite_team',
			'post_status'    => 'publish',
			'author'         => $user_id,
			'posts_per_page' => 100,
			'fields'         => 'ids',
		)
	);
	$ids      = array_unique( array_filter( array_map( 'absint', array_merge( is_array( $indexed ) ? $indexed : array(), $authored ) ) ) );

	// One query for every team's post and one for their meta (the rosters), instead of a trio per team in the check below.
	// Teams that no longer exist (an old membership index) drop out here, without a query each.
	$ids = clanbite_teams_prime_caches( $ids );

	return array_values( array_filter( $ids, static fn( int $team_id ): bool => clanbite_is_team_member( $team_id, $user_id ) ) );
}

/**
 * Players whose birthday comes up soon, nearest first, limited to those who let the viewer see it.
 *
 * @since 1.10.0
 *
 * @param int        $viewer_id Person looking (0 when signed out).
 * @param int        $days      How far ahead to look; 0 means today only.
 * @param int[]|null $among     Only these players; null for everyone.
 * @return int[] User IDs (at most 500).
 */
function clanbite_players_get_upcoming_birthdays( int $viewer_id, int $days = 30, ?array $among = null ): array {
	global $wpdb;

	if ( null !== $among ) {
		$among = array_values( array_filter( array_map( 'absint', $among ) ) );
		if ( array() === $among ) {
			return array();
		}
	}

	$days       = max( 0, min( 365, $days ) );
	$start      = new \DateTimeImmutable( current_time( 'Y-m-d' ) . ' 12:00:00', new \DateTimeZone( 'UTC' ) );
	$month_days = array();
	for ( $i = 0; $i <= $days; $i++ ) {
		$day                                 = $start->modify( "+{$i} days" );
		$month_days[ $day->format( 'm-d' ) ] = true;
		// Leap day birthdays are celebrated on 28 February in other years.
		if ( '02-28' === $day->format( 'm-d' ) && '0' === $day->format( 'L' ) ) {
			$month_days['02-29'] = true;
		}
	}

	$month_days   = array_keys( $month_days );
	$placeholders = implode( ',', array_fill( 0, count( $month_days ), '%s' ) );
	$values       = array_merge( array( 'clanbite_player_birthday' ), $month_days );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only placeholder lists are interpolated; the day-of-year match cannot be written as a meta query.
	if ( null === $among ) {
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND SUBSTRING( meta_value, 6, 5 ) IN ( {$placeholders} ) LIMIT 2000",
				$values
			)
		);
	} else {
		// Only these people (a team's members, say): their IDs are placeholders too.
		$among_placeholders = implode( ',', array_fill( 0, count( $among ), '%d' ) );
		$rows               = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND SUBSTRING( meta_value, 6, 5 ) IN ( {$placeholders} ) AND user_id IN ( {$among_placeholders} ) LIMIT 2000",
				array_merge( $values, $among )
			)
		);
	}
	// phpcs:enable

	$rows = array_map( 'intval', (array) $rows );
	if ( array() === $rows ) {
		return array();
	}
	update_meta_cache( 'user', $rows );
	cache_users( $rows );

	$upcoming = array();
	foreach ( $rows as $user_id ) {
		$data = clanbite_players_get_birthday_data( $user_id, $viewer_id );
		if ( null !== $data && $data['days_until'] <= $days ) {
			$user                 = get_userdata( $user_id );
			$upcoming[ $user_id ] = sprintf( '%03d|%s', $data['days_until'], $user ? strtolower( $user->display_name ) : '' );
		}
	}
	asort( $upcoming, SORT_STRING );

	return array_slice( array_keys( $upcoming ), 0, 500 );
}

/**
 * The extra line of a birthday list: when it is, and the age they turn if they share it.
 *
 * @since 1.10.0
 *
 * @param int                  $user_id Player.
 * @param array<string, mixed> $context Query context.
 * @return string
 */
function clanbite_list_birthday_meta( int $user_id, array $context ): string {
	$data = clanbite_players_get_birthday_data( $user_id, (int) $context['viewer_id'] );
	if ( null === $data ) {
		return '';
	}
	if ( $data['is_today'] ) {
		$when = __( 'Today 🎉', 'clanbite' );
	} elseif ( 1 === $data['days_until'] ) {
		$when = __( 'Tomorrow', 'clanbite' );
	} else {
		$when = clanbite_players_format_date( $data['next'], _x( 'j F', 'upcoming birthday date', 'clanbite' ), false );
	}
	if ( 'yes' === clanbite_list_source_arg( $context, 'showAge' ) && null !== $data['turning'] ) {
		/* translators: 1: day, 2: age. */
		return sprintf( __( '%1$s · turns %2$s', 'clanbite' ), $when, clanbite_format_number( $data['turning'] ) );
	}

	return $when;
}

/**
 * The editor settings both birthday lists share.
 *
 * @internal
 *
 * @return array<int, array<string, mixed>>
 */
function clanbite_list_birthday_controls(): array {
	return array(
		array(
			'key'     => 'days',
			'label'   => __( 'Look ahead', 'clanbite' ),
			'type'    => 'select',
			'options' => array(
				'0'   => __( 'Today only', 'clanbite' ),
				'7'   => __( 'One week', 'clanbite' ),
				'30'  => __( '30 days', 'clanbite' ),
				'90'  => __( '90 days', 'clanbite' ),
				'365' => __( 'A year', 'clanbite' ),
			),
			'default' => '30',
		),
		array(
			'key'     => 'showAge',
			'label'   => __( 'Age they turn', 'clanbite' ),
			'type'    => 'select',
			'options' => array(
				'yes' => __( 'Show, for players who share it', 'clanbite' ),
				'no'  => __( 'Hide', 'clanbite' ),
			),
			'default' => 'no',
		),
	);
}

/**
 * The look-ahead setting as a number of days.
 *
 * @internal
 *
 * @param array<string, mixed> $context Query context.
 * @return int
 */
function clanbite_list_birthday_days( array $context ): int {
	return (int) clanbite_list_source_arg( $context, 'days' );
}

/**
 * Register core's list sources.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_register_core_list_sources(): void {
	clanbite_register_list_source(
		'players',
		array(
			'type'        => 'player',
			'label'       => __( 'All players', 'clanbite' ),
			'description' => __( 'Everyone in the community. Needs public player profiles.', 'clanbite' ),
			'query'       => static fn( array $context ): array => clanbite_list_page_players( null, $context ),
			'can_view'    => static fn(): bool => clanbite_list_can_view_all_players(),
			'controls'    => class_exists( \Kernowdev\Clanbite\Extensions\Matches\Games::class ) ? array(
				array(
					'key'     => 'game',
					'label'   => __( 'Only players of this game', 'clanbite' ),
					'type'    => 'game',
					'default' => '',
				),
			) : array(),
			'variation'   => array(
				array(
					'name'        => 'newest-players',
					'title'       => __( 'Newest players', 'clanbite' ),
					'description' => __( 'The latest people to join.', 'clanbite' ),
					'attributes'  => array(
						'source'          => 'players',
						'orderBy'         => 'newest',
						'layout'          => 'list',
						'perPage'         => 5,
						'showMemberSince' => true,
					),
				),
				array(
					'name'        => 'player-directory',
					'title'       => __( 'Player directory', 'clanbite' ),
					'description' => __( 'Every player, with live search, sorting and load more.', 'clanbite' ),
					'attributes'  => array(
						'source'       => 'players',
						'layout'       => 'cards',
						'enableSearch' => true,
						'enableSort'   => true,
						'showCount'    => true,
						'pagination'   => 'load-more',
						'showHandle'   => true,
						'showLocation' => true,
					),
				),
			),
		)
	);

	clanbite_register_list_source(
		'player',
		array(
			'type'        => 'player',
			'label'       => __( 'One player', 'clanbite' ),
			'description' => __( 'The profile player, or one you choose.', 'clanbite' ),
			'subject'     => 'player',
			'ids'         => static fn( array $context ): array => array( (int) $context['subject_id'] ),
			'variation'   => array(
				array(
					'name'        => 'player-card',
					'title'       => __( 'Player card', 'clanbite' ),
					'description' => __( 'One player with cover, avatar and details.', 'clanbite' ),
					'attributes'  => array(
						'source'       => 'player',
						'layout'       => 'cards',
						'columns'      => 1,
						'showHandle'   => true,
						'showTagline'  => true,
						'showLocation' => true,
						'showButton'   => true,
					),
				),
			),
		)
	);

	clanbite_register_list_source(
		'birthdays',
		array(
			'type'         => 'player',
			'label'        => __( 'Upcoming birthdays', 'clanbite' ),
			'description'  => __( 'Players with a birthday coming up, if they let the visitor see it.', 'clanbite' ),
			'ordered'      => true,
			'controls'     => clanbite_list_birthday_controls(),
			'can_view'     => static fn(): bool => clanbite_list_can_view_all_players(),
			'ids'          => static fn( array $context ): array => clanbite_players_get_upcoming_birthdays( (int) $context['viewer_id'], clanbite_list_birthday_days( $context ) ),
			'meta'         => 'clanbite_list_birthday_meta',
			'preview_meta' => __( 'Tomorrow', 'clanbite' ),
			'variation'    => array(
				array(
					'name'        => 'upcoming-birthdays',
					'title'       => __( 'Upcoming birthdays', 'clanbite' ),
					'description' => __( 'Who to wish well soon.', 'clanbite' ),
					'attributes'  => array(
						'source'     => 'birthdays',
						'layout'     => 'list',
						'perPage'    => 5,
						'avatarSize' => 'small',
					),
				),
			),
		)
	);

	if ( ! post_type_exists( 'clanbite_team' ) ) {
		return;
	}

	$team_visible = static function ( int $team_id ): bool {
		return 'clanbite_team' === get_post_type( $team_id )
			&& ( ( 'publish' === get_post_status( $team_id ) && ! post_password_required( $team_id ) ) || current_user_can( 'edit_post', $team_id ) );
	};

	clanbite_register_list_source(
		'team-roster',
		array(
			'type'         => 'player',
			'label'        => __( 'Team members', 'clanbite' ),
			'description'  => __( 'The roster of the team on screen, or one you choose.', 'clanbite' ),
			'subject'      => 'team',
			'ordered'      => true,
			'can_view'     => $team_visible,
			'ids'          => static fn( array $context ): array => clanbite_teams_get_roster_user_ids( (int) $context['subject_id'], true, true ),
			'meta'         => static function ( int $user_id, array $context ): string {
				$role = (string) clanbite_teams_get_member_role( (int) $context['subject_id'], $user_id );

				return array(
					'admin'  => __( 'Admin', 'clanbite' ),
					'editor' => __( 'Editor', 'clanbite' ),
					'member' => __( 'Member', 'clanbite' ),
				)[ $role ] ?? '';
			},
			'preview_meta' => __( 'Member', 'clanbite' ),
			'variation'    => array(
				array(
					'name'        => 'team-roster',
					'title'       => __( 'Team members list', 'clanbite' ),
					'description' => __( 'A team’s roster with roles.', 'clanbite' ),
					'attributes'  => array(
						'source'     => 'team-roster',
						'layout'     => 'cards',
						'perPage'    => 24,
						'showHandle' => true,
					),
				),
			),
		)
	);

	clanbite_register_list_source(
		'team-birthdays',
		array(
			'type'         => 'player',
			'label'        => __( 'Upcoming birthdays in a team', 'clanbite' ),
			'description'  => __( 'Team members with a birthday coming up.', 'clanbite' ),
			'subject'      => 'team',
			'ordered'      => true,
			'controls'     => clanbite_list_birthday_controls(),
			'can_view'     => $team_visible,
			'ids'          => static fn( array $context ): array => clanbite_players_get_upcoming_birthdays(
				(int) $context['viewer_id'],
				clanbite_list_birthday_days( $context ),
				clanbite_teams_get_roster_user_ids( (int) $context['subject_id'] )
			),
			'meta'         => 'clanbite_list_birthday_meta',
			'preview_meta' => __( 'Tomorrow', 'clanbite' ),
		)
	);

	clanbite_register_list_source(
		'teams',
		array(
			'type'        => 'team',
			'label'       => __( 'All teams', 'clanbite' ),
			'description' => __( 'Every published team.', 'clanbite' ),
			'query'       => static fn( array $context ): array => clanbite_list_page_posts( 'clanbite_team', null, $context ),
			'controls'    => class_exists( \Kernowdev\Clanbite\Extensions\Matches\Games::class ) ? array(
				array(
					'key'     => 'game',
					'label'   => __( 'Only teams that play this game', 'clanbite' ),
					'type'    => 'game',
					'default' => '',
				),
			) : array(),
			'variation'   => array(
				array(
					'name'        => 'team-directory',
					'title'       => __( 'Team directory', 'clanbite' ),
					'description' => __( 'Every team, with live search, sorting and load more.', 'clanbite' ),
					'attributes'  => array(
						'source'          => 'teams',
						'layout'          => 'cards',
						'enableSearch'    => true,
						'enableSort'      => true,
						'showCount'       => true,
						'pagination'      => 'load-more',
						'showTagline'     => true,
						'showMemberCount' => true,
						'showLocation'    => true,
					),
				),
			),
		)
	);

	clanbite_register_list_source(
		'player-teams',
		array(
			'type'         => 'team',
			'label'        => __( 'A player’s teams', 'clanbite' ),
			'description'  => __( 'The teams the profile player belongs to.', 'clanbite' ),
			'subject'      => 'player',
			'ids'          => static fn( array $context ): array => clanbite_players_get_team_ids( (int) $context['subject_id'] ),
			'meta'         => static function ( int $team_id, array $context ): string {
				$role = (string) clanbite_teams_get_member_role( $team_id, (int) $context['subject_id'] );

				return array(
					'admin'  => __( 'Admin', 'clanbite' ),
					'editor' => __( 'Editor', 'clanbite' ),
					'member' => __( 'Member', 'clanbite' ),
				)[ $role ] ?? '';
			},
			'preview_meta' => __( 'Member', 'clanbite' ),
			'variation'    => array(
				array(
					'name'        => 'player-teams',
					'title'       => __( 'Player’s teams', 'clanbite' ),
					'description' => __( 'The teams a player belongs to, with their role.', 'clanbite' ),
					'attributes'  => array(
						'source'     => 'player-teams',
						'layout'     => 'list',
						'avatarSize' => 'small',
					),
				),
			),
		)
	);
}
add_action( 'clanbite_register_list_sources', 'clanbite_register_core_list_sources' );


/**
 * The game a visitor asked for in the address (`?game=`, a game's address name or its number), or the game whose page is open.
 *
 * @since 1.14.0
 *
 * @return int Game ID, 0 for none.
 */
function clanbite_list_requested_game_id(): int {
	if ( ! class_exists( \Kernowdev\Clanbite\Extensions\Matches\Games::class ) ) {
		return 0;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only filter chosen in a search form.
	$asked = isset( $_GET['game'] ) ? sanitize_title( wp_unslash( $_GET['game'] ) ) : '';
	if ( '' !== $asked ) {
		$game = \Kernowdev\Clanbite\Extensions\Matches\Games::get( ctype_digit( $asked ) ? (int) $asked : $asked );

		return $game ? (int) $game['id'] : 0;
	}
	// A site with many games has a box to type a name in instead of a list.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only filter chosen in a search form.
	$typed = isset( $_GET['game_search'] ) ? sanitize_text_field( wp_unslash( $_GET['game_search'] ) ) : '';
	if ( '' !== $typed ) {
		$found = \Kernowdev\Clanbite\Extensions\Matches\Games::find_by_name( $typed ) ?? ( \Kernowdev\Clanbite\Extensions\Matches\Games::search( $typed, 1 )[0] ?? null );

		return $found ? (int) $found['id'] : 0;
	}

	return is_singular( 'clanbite_game' ) ? (int) get_queried_object_id() : 0;
}

/**
 * What a visitor chose in the Team filter block (`?game=`, `?country=`), or the game whose page is open, narrows every list of teams
 * and of players.
 *
 * @since 1.14.0
 *
 * @param mixed                $source_args Source settings.
 * @param array<string, mixed> $args        List settings.
 * @return array<string, string>
 */
function clanbite_list_teams_request_filters( $source_args, $args ): array {
	$source_args = is_array( $source_args ) ? $source_args : array();
	$source      = (string) ( $args['source'] ?? '' );
	if ( ! in_array( $source, array( 'teams', 'players' ), true ) ) {
		return $source_args;
	}
	$game = clanbite_list_requested_game_id();
	if ( $game > 0 ) {
		$source_args['game'] = (string) $game;
	}
	if ( 'teams' === $source ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only filter chosen in a search form.
		$country = isset( $_GET['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['country'] ) ) ) : '';
		if ( '' !== $country && function_exists( 'clanbite_players_get_countries' ) && isset( clanbite_players_get_countries()[ $country ] ) ) {
			$source_args['country'] = $country;
		}
	}

	return $source_args;
}
add_filter( 'clanbite_list_source_args', 'clanbite_list_teams_request_filters', 10, 2 );

/**
 * Apply the game and country of a list of teams to its query.
 *
 * @since 1.14.0
 *
 * @param mixed                $query   `WP_Query` arguments.
 * @param array<string, mixed> $context Query context.
 * @return array<string, mixed>
 */
function clanbite_list_teams_query_filters( $query, $context ): array {
	$query = is_array( $query ) ? $query : array();
	if ( 'teams' !== ( $context['source'] ?? '' ) ) {
		return $query;
	}
	$args = (array) ( $context['args'] ?? array() );
	$meta = array();
	if ( absint( $args['game'] ?? 0 ) > 0 ) {
		$meta[] = array(
			'key'   => 'clanbite_team_game',
			'value' => absint( $args['game'] ),
		);
	}
	if ( ! empty( $args['country'] ) ) {
		$meta[] = array(
			'key'   => 'clanbite_team_country',
			'value' => strtoupper( sanitize_text_field( (string) $args['country'] ) ),
		);
	}
	if ( array() !== $meta ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A short, indexed lookup on two team details.
		$query['meta_query'] = array_merge( array( 'relation' => 'AND' ), (array) ( $query['meta_query'] ?? array() ), $meta );
	}

	return $query;
}
add_filter( 'clanbite_list_post_query_args', 'clanbite_list_teams_query_filters', 10, 2 );

/**
 * Apply the game of a list of players to its query.
 *
 * @since 1.14.0
 *
 * @param mixed                $query   `WP_User_Query` arguments.
 * @param array<string, mixed> $context Query context.
 * @return array<string, mixed>
 */
function clanbite_list_players_query_filters( $query, $context ): array {
	$query = is_array( $query ) ? $query : array();
	$game  = absint( ( (array) ( $context['args'] ?? array() ) )['game'] ?? 0 );
	if ( 'players' === ( $context['source'] ?? '' ) && $game > 0 ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A single indexed lookup on the player's games.
		$query['meta_query'] = array_merge(
			array( 'relation' => 'AND' ),
			(array) ( $query['meta_query'] ?? array() ),
			array(
				array(
					'key'   => 'clanbite_player_game',
					'value' => $game,
				),
			)
		);
	}

	return $query;
}
add_filter( 'clanbite_list_user_query_args', 'clanbite_list_players_query_filters', 10, 2 );
