<?php
/**
 * Self-joining, online status, match results, events and feed photos: who may see or do what.
 * Run: `php tests/php/extras.php` on a development database. Creates temporary records and removes them.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );
rest_get_server();
global $wpdb;

register_shutdown_function(
	static function () use ( &$t, &$finished ): void {
		if ( empty( $finished ) && isset( $t ) ) {
			$t->finish();
		}
	}
);

$max_notification = (int) $wpdb->get_var( "SELECT COALESCE( MAX(id), 0 ) FROM {$wpdb->prefix}clanbite_notifications" );
// Cleanups run last first, so this one runs after everything else.
$t->cleanup(
	static function () use ( $max_notification ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}clanbite_notifications WHERE id > %d", $max_notification ) );
	}
);

$users = array();
foreach ( array( 'owner', 'joiner', 'banned', 'friend', 'stranger' ) as $name ) {
	$id             = (int) wp_insert_user(
		array(
			'user_login'   => 'zzx_' . $name . wp_generate_password( 5, false ),
			'user_pass'    => wp_generate_password(),
			'display_name' => 'Zzx ' . ucfirst( $name ),
		)
	);
	$users[ $name ] = $id;
	$t->cleanup(
		static function () use ( $id ): void {
			global $wpdb;
			foreach ( array( 'clanbite_social_posts' => 'author_id' ) as $table => $column ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}{$table} WHERE {$column} = %d", $id ) );
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}clanbite_social_friendships WHERE user_id = %d OR friend_user_id = %d", $id, $id ) );
			delete_transient( 'clanbite_join_rate_' . $id );
			wp_delete_user( $id );
		}
	);
}
$make_post = static function ( array $args, array $meta = array() ) use ( $t ): int {
	$id = (int) wp_insert_post( $args + array( 'post_status' => 'publish' ) );
	foreach ( $meta as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}
	$t->cleanup(
		static function () use ( $id ): void {
			wp_delete_post( $id, true );
			delete_option( 'clanbite_social_kit_roster_snapshot_' . $id );
		}
	);

	return $id;
};

wp_set_current_user( 1 );
$team  = $make_post( array( 'post_type' => 'clanbite_team', 'post_title' => 'Zzx Alpha', 'post_author' => $users['owner'] ) );
$rival = $make_post( array( 'post_type' => 'clanbite_team', 'post_title' => 'Zzx Beta', 'post_author' => $users['owner'] ) );
clanbite_teams()->persist_team_roles_map( $team, array( $users['owner'] => 'admin', $users['banned'] => 'banned' ) );
delete_post_meta( $team, 'clanbite_team_join_mode' );

// Self-joining is off unless the site owner turns it on, and needs a saved "open join".
$join = static function ( int $user ) use ( $team ): WP_REST_Response {
	wp_set_current_user( $user );
	delete_transient( 'clanbite_join_rate_' . $user );

	return rest_do_request( new WP_REST_Request( 'POST', "/clanbite/v1/teams/{$team}/join" ) );
};
update_post_meta( $team, 'clanbite_team_join_mode', 'open_join' );
add_filter( 'clanbite_teams_self_join_enabled', '__return_false', 99 );
$t->ok( 'joining is refused while the setting is off', 403 === $join( $users['joiner'] )->get_status() );
remove_filter( 'clanbite_teams_self_join_enabled', '__return_false', 99 );
$t->ok( 'the setting is off by default', ! clanbite_teams_self_join_enabled() );
add_filter( 'clanbite_teams_self_join_enabled', '__return_true', 99 );

delete_post_meta( $team, 'clanbite_team_join_mode' );
$t->ok( 'a team that never chose a join mode stays closed', 403 === $join( $users['joiner'] )->get_status() );
foreach ( array( 'invite_only', 'join_with_permission' ) as $mode ) {
	update_post_meta( $team, 'clanbite_team_join_mode', $mode );
	$t->ok( "{$mode} is refused", 403 === $join( $users['joiner'] )->get_status() );
}
update_post_meta( $team, 'clanbite_team_join_mode', 'open_join' );
$t->ok( 'a visitor is refused', 401 === $join( 0 )->get_status() );
$t->ok( 'a banned player is refused', 409 === $join( $users['banned'] )->get_status() && 'banned' === clanbite_teams_get_member_role( $team, $users['banned'] ) );
$t->ok( 'the owner is refused', 409 === $join( $users['owner'] )->get_status() );
// The owner may not change a team's status, so the administrator does it.
wp_set_current_user( 1 );
wp_update_post( array( 'ID' => $team, 'post_status' => 'draft' ) );
$t->ok( 'the team is unpublished for this check', 'draft' === get_post_status( $team ) );
$t->ok( 'an unpublished team is refused', 404 === $join( $users['joiner'] )->get_status() );
wp_set_current_user( 1 );
wp_update_post( array( 'ID' => $team, 'post_status' => 'publish' ) );
$response = $join( $users['joiner'] );
$t->ok( 'an open team can be joined', 200 === $response->get_status() && 'member' === clanbite_teams_get_member_role( $team, $users['joiner'] ), $response->get_data() );
$t->ok( 'the ban survives somebody else joining', 'banned' === clanbite_teams_get_member_role( $team, $users['banned'] ) );
$t->ok( 'joining twice is refused', 409 === $join( $users['joiner'] )->get_status() );
set_transient( 'clanbite_join_rate_' . $users['stranger'], 10, HOUR_IN_SECONDS );
wp_set_current_user( $users['stranger'] );
$t->ok( 'attempts are rate limited', 429 === rest_do_request( new WP_REST_Request( 'POST', "/clanbite/v1/teams/{$team}/join" ) )->get_status() );
delete_transient( 'clanbite_join_rate_' . $users['stranger'] );
remove_filter( 'clanbite_teams_self_join_enabled', '__return_true', 99 );

// Online status.
remove_all_filters( 'clanbite_players_friends_available' );
remove_all_filters( 'clanbite_players_are_friends' );
add_filter( 'clanbite_players_friends_available', '__return_true' );
add_filter( 'clanbite_players_are_friends', static fn( $y, $a, $b ): bool => in_array( array( $a, $b ), array( array( $users['owner'], $users['friend'] ), array( $users['friend'], $users['owner'] ) ), true ), 10, 3 );
update_user_meta( $users['owner'], 'clanbite_last_active', time() );
$among  = array( $users['owner'] );
$online = static fn( int $viewer ): bool => in_array( $users['owner'], clanbite_players_get_online_ids( $viewer, 15, $among ), true );
$t->ok( 'online status defaults to friends only', $online( $users['friend'] ) && ! $online( $users['stranger'] ) && ! $online( 0 ) );
update_user_meta( $users['owner'], 'clanbite_online_visibility', 'only_me' );
$t->ok( 'hidden means hidden, even from friends', ! $online( $users['friend'] ) );
update_user_meta( $users['owner'], 'clanbite_online_visibility', 'everyone' );
$t->ok( 'everyone includes visitors', $online( 0 ) );
update_user_meta( $users['owner'], 'clanbite_last_active', time() - HOUR_IN_SECONDS );
$t->ok( 'an hour ago is not online', ! $online( 0 ) );

// Match results and standings.
$match = static function ( int $home, int $away, int $hs, int $as, string $visibility, int $days ) use ( $make_post ): int {
	return $make_post(
		array( 'post_type' => 'clanbite_match', 'post_title' => 'Zzx match' ),
		array(
			'clanbite_match_home_team_id' => $home,
			'clanbite_match_away_team_id' => $away,
			'clanbite_match_home_score'   => $hs,
			'clanbite_match_away_score'   => $as,
			'clanbite_match_status'       => 'finished',
			'clanbite_match_visibility'   => $visibility,
			'clanbite_match_scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
		)
	);
};
wp_set_current_user( 1 );
$public  = $match( $team, $rival, 3, 1, 'public', 3 );
$private = $match( $rival, $team, 5, 0, 'team_members', 2 );
$ids     = static fn( int $viewer, array $args ): array => array_column( clanbite_matches_get_results( $args + array( 'viewer_id' => $viewer, 'limit' => 20 ) ), 'id' );
wp_set_current_user( 0 );
$t->ok( 'a visitor sees only the public result', array( $public ) === $ids( 0, array( 'team_ids' => array( $team ) ) ) );
wp_set_current_user( $users['joiner'] );
$t->ok( 'a team member sees both, newest first', array( $private, $public ) === $ids( $users['joiner'], array( 'team_ids' => array( $team ) ) ) );
$results = clanbite_matches_get_results( array( 'team_ids' => array( $team ), 'opponent_id' => $rival, 'viewer_id' => $users['joiner'] ) );
$t->ok( 'outcomes are from the chosen team’s side', array( 'loss', 'win' ) === array_column( $results, 'outcome' ), $results );
$results = clanbite_matches_get_results( array( 'team_ids' => array( $rival ), 'opponent_id' => $team, 'viewer_id' => $users['joiner'] ) );
$t->ok( 'and from the other side', array( 'win', 'loss' ) === array_column( $results, 'outcome' ), $results );
$t->ok( 'no teams means no results, not every result', array() === $ids( 0, array( 'team_ids' => array() ) ) );
wp_set_current_user( 0 );
$table = array_column( clanbite_matches_get_standings( array( 'source' => 'matches', 'viewer_id' => 0 ) ), null, 'team_id' );
$t->ok( 'standings from matches count only what the viewer sees', isset( $table[ $team ] ) && 1 === $table[ $team ]['played'] && 3 === $table[ $team ]['points'] && 100 === $table[ $team ]['winrate'], $table[ $team ] ?? null );

// Upcoming events.
if ( clanbite_events_extension_active() ) {
	wp_set_current_user( 1 );
	$event = $make_post(
		array( 'post_type' => 'clanbite_event', 'post_title' => 'Zzx secret practice' ),
		array(
			'clanbite_event_scope'      => 'team',
			'clanbite_event_team_id'    => $team,
			'clanbite_event_visibility' => 'team_members',
			'clanbite_event_starts_at'  => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
		)
	);
	$found = static fn( int $viewer ): int => count( clanbite_events_get_upcoming( array( 'team_id' => $team, 'viewer_id' => $viewer, 'limit' => 10 ) ) );
	$t->ok( 'a private event is counted for members only', 0 === $found( 0 ) && 0 === $found( $users['stranger'] ) && 1 === $found( $users['joiner'] ) );
	wp_set_current_user( 0 );
	$t->ok( 'the countdown does not name it to a visitor', false === strpos( do_blocks( '<!-- wp:clanbite/event-countdown {"teamId":' . $team . '} /-->' ), 'Zzx secret practice' ) );
}

// Profile completion is only ever the viewer's own.
wp_set_current_user( 0 );
$t->ok( 'no profile progress for visitors', '' === trim( do_blocks( '<!-- wp:clanbite/profile-completion /-->' ) ) );
wp_set_current_user( $users['joiner'] );
$steps = clanbite_players_get_profile_completion( $users['joiner'] );
$t->ok( 'joining a team ticks that step', ! empty( $steps['team']['done'] ) && empty( $steps['avatar']['done'] ) );

// Feed photos follow the post's privacy.
if ( function_exists( 'clanbite_social_kit_get_latest_media' ) ) {
	$posts_table = $wpdb->prefix . 'clanbite_social_posts';
	$media_table = $wpdb->prefix . 'clanbite_social_post_media';
	$attachment  = (int) wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'zzx', 'post_status' => 'inherit' ), 'zzx-test.jpg' );
	$t->cleanup(
		static function () use ( $attachment ): void {
			wp_delete_attachment( $attachment, true );
		}
	);
	$made = array();
	foreach ( array( 'public', 'friends', 'private' ) as $visibility ) {
		$wpdb->insert( $posts_table, array( 'author_id' => $users['owner'], 'post_type' => 'photo', 'visibility' => $visibility, 'content' => 'zzx', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );
		$made[ $visibility ] = (int) $wpdb->insert_id;
		$wpdb->insert( $media_table, array( 'social_post_id' => $made[ $visibility ], 'attachment_id' => $attachment ) );
	}
	$t->cleanup(
		static function () use ( $made, $media_table ): void {
			global $wpdb;
			foreach ( $made as $id ) {
				$wpdb->delete( $media_table, array( 'social_post_id' => $id ) );
			}
		}
	);
	\Kernowdev\ClanbiteSocialKit\Social\Data_Access::ensure_accepted_friendship_between( $users['owner'], $users['friend'] );
	$seen = static function ( int $viewer ) use ( $users, $made ): array {
		wp_set_current_user( $viewer );
		$found = array_column( clanbite_social_kit_get_latest_media( array( 'scope' => 'profile', 'subject_id' => $users['owner'], 'viewer_id' => $viewer ) ), 'post_id' );

		return array_keys( array_intersect( $made, $found ) );
	};
	$t->ok( 'a visitor sees only public photos', array( 'public' ) === $seen( 0 ), $seen( 0 ) );
	$t->ok( 'a stranger sees only public photos', array( 'public' ) === $seen( $users['stranger'] ) );
	$t->ok( 'a friend also sees friends-only photos', array( 'public', 'friends' ) === $seen( $users['friend'] ), $seen( $users['friend'] ) );
	$t->ok( 'the author sees them all', 3 === count( $seen( $users['owner'] ) ) );
}

// Points history is always the viewer's own, and the forum activity block shows visitors nothing.
wp_set_current_user( 0 );
foreach ( array( 'clanbite-points/points-history', 'clanbite-forums/my-activity' ) as $name ) {
	if ( WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
		$t->ok( "{$name} shows visitors nothing", '' === trim( do_blocks( "<!-- wp:{$name} /-->" ) ) );
	}
}
if ( function_exists( 'clanbite_support_desk_count_staff_tickets' ) ) {
	$t->ok( 'ticket counts are for staff only', 0 === clanbite_support_desk_count_staff_tickets( $users['stranger'] ) && null === clanbite_get_stat_value( 'support-open-tickets', $users['stranger'], $users['stranger'] ) );
}

// Best sellers count paid units only.
if ( function_exists( 'clanbite_shop_get_best_selling_product_ids' ) ) {
	wp_set_current_user( 1 );
	$first  = $make_post( array( 'post_type' => 'cs_product', 'post_title' => 'Zzx first' ) );
	$second = $make_post( array( 'post_type' => 'cs_product', 'post_title' => 'Zzx second' ) );
	$orders = \Kernowdev\ClanbiteShop\Database\Schema::table( 'orders' );
	$items  = \Kernowdev\ClanbiteShop\Database\Schema::table( 'order_items' );
	$sell   = static function ( int $product, int $qty, string $status, ?string $paid ) use ( $t, $orders, $items ): void {
		global $wpdb;
		$wpdb->insert( $orders, array( 'order_key' => 'zzx' . wp_generate_password( 12, false ), 'status' => $status, 'paid_gmt' => $paid, 'created_gmt' => gmdate( 'Y-m-d H:i:s' ) ) );
		$order = (int) $wpdb->insert_id;
		$wpdb->insert( $items, array( 'order_id' => $order, 'product_id' => $product, 'qty' => $qty ) );
		$t->ok( 'the test order saved', $order > 0 && '' === $wpdb->last_error, $wpdb->last_error );
		$t->cleanup(
			static function () use ( $order, $orders, $items ): void {
				global $wpdb;
				$wpdb->delete( $items, array( 'order_id' => $order ) );
				$wpdb->delete( $orders, array( 'id' => $order ) );
			}
		);
	};
	$now = gmdate( 'Y-m-d H:i:s' );
	$sell( $first, 2, 'completed', $now );
	$sell( $second, 3, 'processing', $now );
	$sell( $first, 50, 'refunded', $now );
	$sell( $first, 50, 'pending', null );
	$sell( $first, 4, 'completed', gmdate( 'Y-m-d H:i:s', time() - 200 * DAY_IN_SECONDS ) );
	$best = array_values( array_intersect( clanbite_shop_get_best_selling_product_ids( 24, 90 ), array( $first, $second ) ) );
	$t->ok( 'recent paid units rank products; refunds and unpaid orders do not count', array( $second, $first ) === $best, array( $best, $wpdb->last_error ) );
	$best = array_values( array_intersect( clanbite_shop_get_best_selling_product_ids( 24, 0 ), array( $first, $second ) ) );
	$t->ok( 'all time includes older sales', array( $first, $second ) === $best, $best );
}

// Popular help articles.
if ( post_type_exists( 'clanbite_sd_article' ) ) {
	wp_set_current_user( 1 );
	$plain  = $make_post( array( 'post_type' => 'clanbite_sd_article', 'post_title' => 'Zzx plain article' ) );
	$liked  = $make_post( array( 'post_type' => 'clanbite_sd_article', 'post_title' => 'Zzx liked article', 'post_date' => '2020-01-01 10:00:00' ), array( '_clanbite_sd_helpful' => 5 ) );
	$locked = $make_post( array( 'post_type' => 'clanbite_sd_article', 'post_title' => 'Zzx locked article', 'post_password' => 'x' ), array( '_clanbite_sd_helpful' => 99 ) );
	$found  = array_column( \Kernowdev\ClanbiteSupportDesk\Articles\Articles::popular( 5, '', true ), 'id' );
	$t->ok( 'the most helpful article leads, filled up with the latest', array( $liked, $plain ) === array_slice( $found, 0, 2 ), $found );
	$t->ok( 'password protected articles are left out', ! in_array( $locked, $found, true ) );
	$t->ok( 'without filling, only rated articles show', array( $liked ) === array_column( \Kernowdev\ClanbiteSupportDesk\Articles\Articles::popular( 5, '', false ), 'id' ) );
}

// The privacy choices save from the player settings form, and only to allowed values.
$member = $users['stranger'];
wp_set_current_user( $member );
$save = static function ( array $data ) use ( $member ): void {
	do_action( 'clanbite_save_player_settings', $data, $data, array(), $member );
};
$save(
	array(
		'profile_birthday'               => '1990-06-18',
		'profile_birthday_visibility'    => 'members',
		'profile_birthday_parts'         => 'day_month',
		'profile_online_visibility'      => 'only_me',
		'clanbite_friends_list_visibility' => 'friends',
	)
);
$t->ok( 'birthday audience saves', 'members' === clanbite_players_get_birthday_visibility( $member ) );
$t->ok( 'birthday parts save', 'day_month' === clanbite_players_get_birthday_parts( $member ) );
$t->ok( 'online audience saves', 'only_me' === clanbite_players_get_online_visibility( $member ) );
if ( function_exists( 'clanbite_social_kit_get_friends_list_visibility' ) ) {
	$t->ok( 'friends list audience saves', 'friends' === clanbite_social_kit_get_friends_list_visibility( $member ) );
}
$save(
	array(
		'profile_birthday'            => '2999-01-01',
		'profile_birthday_visibility' => 'nonsense',
		'profile_online_visibility'   => 'nonsense',
	)
);
$t->ok( 'a future birthday is refused', '1990-06-18' === get_user_meta( $member, 'clanbite_player_birthday', true ) );
$t->ok( 'unknown audiences are ignored', 'members' === clanbite_players_get_birthday_visibility( $member ) && 'only_me' === clanbite_players_get_online_visibility( $member ) );

$finished = true;
exit( $t->finish() );
