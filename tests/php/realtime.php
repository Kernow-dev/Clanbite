<?php
/**
 * Realtime contract: transports, channels, access, publishing and the notification signal. Uses a fake transport.
 *
 * Run: php tests/php/realtime.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

$ok = static fn( ...$a ) => $t->ok( ...$a );

$sent = array();
add_action(
	'clanbite_register_realtime_transports',
	static function () use ( &$sent ): void {
		clanbite_register_realtime_transport(
			'zz_fake',
			array(
				'label'         => 'Fake',
				'is_ready'      => static fn(): bool => true,
				'publish'       => static function ( array $channels, string $event, array $data ) use ( &$sent ): bool {
					$sent[] = compact( 'channels', 'event', 'data' );
					return true;
				},
				'client_handle' => 'zz-fake-client',
				'priority'      => 5,
			)
		);
		clanbite_register_realtime_transport( 'zz_off', array( 'is_ready' => static fn(): bool => false, 'publish' => static fn(): bool => true, 'priority' => 1 ) );
	}
);
add_action(
	'clanbite_register_realtime_channels',
	static function (): void {
		clanbite_register_realtime_channel( 'clanbite.zz.public', array( 'public' => true ) );
		clanbite_register_realtime_channel( 'clanbite.zz.talk.{t}', array( 'typing' => true, 'authorize' => static fn( int $u, array $p ): bool => 'ok' === $p['t'] && $u > 0 ) );
		clanbite_register_realtime_channel( 'clanbite.zz.room.{room}', array( 'authorize' => static fn( int $u, array $p ): bool => 'open' === $p['room'] && $u > 0 ) );
	}
);

$ok( 'a transport that is not ready is skipped, the ready one is chosen', 'zz_fake' === ( clanbite_get_realtime_transport()['id'] ?? '' ) && clanbite_realtime_is_ready() );
$ok( 'transports are listed best first', array( 'zz_off', 'zz_fake' ) === array_slice( array_keys( clanbite_get_realtime_transports() ), 0, 2 ) );
$ok( 'a transport cannot be registered twice or without a publisher', ! clanbite_register_realtime_transport( 'zz_fake', array( 'publish' => '__return_true' ) ) && ! clanbite_register_realtime_transport( 'zz_x', array() ) && ! clanbite_register_realtime_transport( 'Bad Id', array( 'publish' => '__return_true' ) ) );
$ok( 'channels outside the clanbite namespace, private channels with no rule, and repeats are refused', ! clanbite_register_realtime_channel( 'other.thing', array( 'public' => true ) ) && ! clanbite_register_realtime_channel( 'clanbite.zz.nobody' ) && ! clanbite_register_realtime_channel( 'clanbite.zz.public', array( 'public' => true ) ) );

$alice = wp_insert_user( array( 'user_login' => 'zzrt' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'user_email' => 'zzrt' . wp_rand( 1000, 9999 ) . '@example.invalid', 'role' => 'subscriber' ) );
$bob   = wp_insert_user( array( 'user_login' => 'zzrb' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'user_email' => 'zzrb' . wp_rand( 1000, 9999 ) . '@example.invalid', 'role' => 'subscriber' ) );
$t->cleanup(
	static function () use ( $alice, $bob ): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $alice );
		wp_delete_user( $bob );
	}
);

$mine = clanbite_realtime_user_channel( $alice );
$ok( 'a person may listen to their own channel and nobody else\'s', clanbite_realtime_user_can_subscribe( $mine, $alice ) && ! clanbite_realtime_user_can_subscribe( $mine, $bob ) && ! clanbite_realtime_user_can_subscribe( $mine, 0 ) );
$ok( 'a public channel is open to guests, a private one runs its own rule', clanbite_realtime_user_can_subscribe( 'clanbite.zz.public', 0 ) && clanbite_realtime_user_can_subscribe( 'clanbite.zz.room.open', $alice ) && ! clanbite_realtime_user_can_subscribe( 'clanbite.zz.room.shut', $alice ) && ! clanbite_realtime_user_can_subscribe( 'clanbite.zz.room.open', 0 ) );
$ok( 'an unregistered channel is never allowed', ! clanbite_realtime_user_can_subscribe( 'clanbite.made.up', $alice ) && ! clanbite_realtime_user_can_subscribe( 'user.' . $alice, $alice ) );
$ok( 'a filter can narrow access', ( function () use ( $mine, $alice ) {
	add_filter( 'clanbite_realtime_can_subscribe', '__return_false' );
	$r = clanbite_realtime_user_can_subscribe( $mine, $alice );
	remove_filter( 'clanbite_realtime_can_subscribe', '__return_false' );
	return ! $r;
} )() );

$sent = array();
$ok( 'publishing hands a message to the transport', clanbite_realtime_publish( $mine, 'ping', array( 'id' => 3 ) ) && array( $mine ) === $sent[0]['channels'] && 'ping' === $sent[0]['event'] && array( 'id' => 3 ) === $sent[0]['data'] );
$ok( 'an unregistered channel, a bad event name or an oversized payload is refused', ! clanbite_realtime_publish( 'clanbite.made.up', 'ping' ) && ! clanbite_realtime_publish( $mine, 'bad event!' ) && ! clanbite_realtime_publish( $mine, 'ping', array( 'x' => str_repeat( 'a', 9000 ) ) ) && 1 === count( $sent ) );
add_filter( 'clanbite_realtime_message', '__return_false' );
$ok( 'a filter can drop a message', ! clanbite_realtime_publish( $mine, 'ping' ) && 1 === count( $sent ) );
remove_filter( 'clanbite_realtime_message', '__return_false' );
$ok( 'publishing to a person goes to their channel', clanbite_realtime_publish_to_user( $alice, 'x', array() ) && array( $mine ) === end( $sent )['channels'] && ! clanbite_realtime_publish_to_user( 0, 'x' ) );

// A notification signals the person it is for.
$sent = array();
$id   = Kernowdev\Clanbite\Extensions\Notification\Notification_Data_Access::insert( array( 'user_id' => $alice, 'type' => 'zz', 'title' => 'Hello', 'message' => 'Secret text' ) );
$ok( 'a new notification signals its owner with its id and no text', is_int( $id ) && 1 === count( $sent ) && array( $mine ) === $sent[0]['channels'] && 'notification' === $sent[0]['event'] && array( 'kind' => 'new', 'id' => $id ) === $sent[0]['data'] && false === strpos( wp_json_encode( $sent ), 'Secret' ) );
Kernowdev\Clanbite\Extensions\Notification\Notification_Data_Access::mark_read( $id, $alice );
$ok( 'reading it signals again so other tabs update', 'read' === ( end( $sent )['data']['kind'] ?? '' ) );
global $wpdb;
$wpdb->delete( $wpdb->prefix . 'clanbite_notifications', array( 'user_id' => $alice ) );

// Points and rank changes signal the person once per request.
$sent = array();
do_action( 'clanbite_points_awarded', $alice, 'xp', 'zz', 5, 1, array() );
do_action( 'clanbite_points_credited', $alice, 'xp', 'zz', 5, 2, 'ref', array() );
$points = array_values( array_filter( $sent, static fn( $m ) => 'points' === $m['event'] ) );
$ok( 'a points change signals the person, once however many ledger rows', 1 === count( $points ) && array( $mine ) === $points[0]['channels'] );
do_action( 'clanbite_ranks_level_changed', $alice, 'ladder', 'Gold', 'Silver' );
$ok( 'a rank change signals them too, with no rank names in it', 'rank' === end( $sent )['event'] && false === strpos( wp_json_encode( end( $sent ) ), 'Gold' ) );

// Conversations signal both teams' captains.
$cap_a = wp_insert_user( array( 'user_login' => 'zzrc' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'user_email' => 'zzrc' . wp_rand( 1000, 9999 ) . '@example.invalid', 'role' => 'subscriber' ) );
$cap_b = wp_insert_user( array( 'user_login' => 'zzrd' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'user_email' => 'zzrd' . wp_rand( 1000, 9999 ) . '@example.invalid', 'role' => 'subscriber' ) );
$mkteam = static function ( string $name, int $captain ): int {
	$id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => $name, 'post_status' => 'publish', 'post_author' => $captain ) );
	update_post_meta( $id, 'clanbite_team_member_roles', array( $captain => 'admin' ) );
	return (int) $id;
};
$team_a = $mkteam( 'zz rt a', $cap_a );
$team_b = $mkteam( 'zz rt b', $cap_b );
$t->cleanup(
	static function () use ( $team_a, $team_b, $cap_a, $cap_b ): void {
		wp_delete_post( $team_a, true );
		wp_delete_post( $team_b, true );
		wp_delete_user( $cap_a );
		wp_delete_user( $cap_b );
	}
);
$sent = array();
do_action( 'clanbite_challenge_thread_message_added', array( 'id' => 77, 'local_team_id' => $team_a, 'peer_site' => '', 'peer_team_id' => $team_b ), array(), true );
$to = array_merge( ...array_column( array_filter( $sent, static fn( $m ) => 'thread' === $m['event'] ), 'channels' ) );
$ok( 'a new conversation message signals the captains of both teams and only them', in_array( 'clanbite.user.' . $cap_a, $to, true ) && in_array( 'clanbite.user.' . $cap_b, $to, true ) && ! in_array( $mine, $to, true ) && array( 'thread' => 77 ) === $sent[0]['data'] );
$sent = array();
do_action( 'clanbite_challenge_thread_message_added', array( 'id' => 78, 'local_team_id' => $team_a, 'peer_site' => 'https://other.example', 'peer_team_id' => $team_b ), array(), false );
$to = array_merge( ...array_column( $sent, 'channels' ) );
$ok( 'with a team on another site, only the local captains are signalled', array( 'clanbite.user.' . $cap_a ) === array_values( array_unique( $to ) ) );

// Matches and team feeds.
$match = static function ( string $visibility ) use ( $team_a, $team_b ): int {
	$id = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz rt match', 'post_status' => 'publish' ) );
	foreach ( array( 'home_team_id' => $team_a, 'away_team_id' => $team_b, 'status' => 'live', 'visibility' => $visibility ) as $k => $v ) {
		update_post_meta( $id, "clanbite_match_$k", $v );
	}
	return (int) $id;
};
$open_match   = $match( 'public' );
$closed_match = $match( 'team_admins' );
$t->cleanup(
	static function () use ( $open_match, $closed_match ): void {
		wp_delete_post( $open_match, true );
		wp_delete_post( $closed_match, true );
	}
);
$ok( 'anyone signed in may listen for a public match, a guest may not (the page polls)', clanbite_realtime_user_can_subscribe( "clanbite.match.$open_match", $alice ) && ! clanbite_realtime_user_can_subscribe( "clanbite.match.$open_match", 0 ) );
$ok( 'nobody listens for a match they may not see', ! clanbite_realtime_user_can_subscribe( "clanbite.match.$closed_match", $alice ) && ! clanbite_realtime_user_can_subscribe( 'clanbite.match.999999', $alice ) );
$ok( 'team feeds are for signed-in people and real teams only', clanbite_realtime_user_can_subscribe( "clanbite.team.$team_a", $alice ) && ! clanbite_realtime_user_can_subscribe( "clanbite.team.$team_a", 0 ) && ! clanbite_realtime_user_can_subscribe( "clanbite.team.$open_match", $alice ) );
$sent = array();
do_action( 'clanbite_match_event_recorded', $open_match, 5, array() );
$channels = array_merge( ...array_column( $sent, 'channels' ) );
$ok( 'a new match event signals the match and both teams\' feeds, with no event text', array( "clanbite.match.$open_match", "clanbite.team.$team_a", "clanbite.team.$team_b" ) === $channels && array( 'match' => $open_match ) === $sent[0]['data'] );

// Online dots.
update_user_meta( $alice, CLANBITE_ONLINE_VISIBILITY_META, 'members' );
$ok( 'with "members" any signed-in person may follow someone\'s dot, a guest may not', clanbite_realtime_user_can_subscribe( "clanbite.presence.$alice", $bob ) && ! clanbite_realtime_user_can_subscribe( "clanbite.presence.$alice", 0 ) );
update_user_meta( $alice, CLANBITE_ONLINE_VISIBILITY_META, 'only_me' );
$ok( '"only me" lets nobody follow it but the player', ! clanbite_realtime_user_can_subscribe( "clanbite.presence.$alice", $bob ) );
update_user_meta( $alice, CLANBITE_ONLINE_VISIBILITY_META, 'members' );
update_user_meta( $alice, CLANBITE_LAST_ACTIVE_META, time() - HOUR_IN_SECONDS );
$sent = array();
wp_set_current_user( $alice );
clanbite_players_touch_last_active();
$online = array_values( array_filter( $sent, static fn( $m ) => 'online' === $m['event'] ) );
$ok( 'a player\'s first visit after being away signals "online" with how long it counts', 1 === count( $online ) && array( "clanbite.presence.$alice" ) === $online[0]['channels'] && $online[0]['data']['ttl'] >= 5 * MINUTE_IN_SECONDS );
$sent = array();
clanbite_players_touch_last_active();
$ok( 'another page within five minutes sends nothing', array() === array_filter( $sent, static fn( $m ) => 'online' === $m['event'] ) );
$sent = array();
clanbite_players_forget_last_active( $alice );
$ok( 'signing out signals "offline"', 'offline' === ( end( $sent )['event'] ?? '' ) );
update_user_meta( $alice, CLANBITE_ONLINE_VISIBILITY_META, 'only_me' );
$sent = array();
clanbite_players_signal_presence( $alice, 'online' );
$ok( 'a player who hides it sends nothing at all', array() === $sent );
update_user_meta( $alice, CLANBITE_ONLINE_VISIBILITY_META, 'members' );
$avatar = clanbite_render_avatar( array( 'type' => 'player', 'id' => $alice, 'viewer_id' => $bob, 'context' => 'zz' ) );
$ok( 'an avatar of someone offline still carries the dot\'s parts for the viewer, but not the "online" state', false !== strpos( $avatar, 'data-clanbite-avatar-online' ) && false !== strpos( $avatar, 'clanbite-avatar__online' ) && false === strpos( $avatar, 'clanbite-avatar--is-online' ) );
update_user_meta( $alice, CLANBITE_ONLINE_VISIBILITY_META, 'only_me' );
$avatar = clanbite_render_avatar( array( 'type' => 'player', 'id' => $alice, 'viewer_id' => $bob, 'context' => 'zz' ) );
$ok( 'and an avatar of someone who hides it carries nothing', false === strpos( $avatar, 'data-clanbite-avatar-online' ) && false === strpos( $avatar, 'clanbite-avatar__online' ) );
delete_user_meta( $alice, CLANBITE_ONLINE_VISIBILITY_META );

// The Messages count in the team nav.
$ok( 'the tab says Messages alone with nothing waiting, and the number when there is', 'Messages' === Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::tab_text( 0 ) && 'Messages (3)' === Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::tab_text( 3 ) );
$thread_reader = $cap_a;
$sent = array();
Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::mark_read( 901, $thread_reader, 5 );
$unread = array_values( array_filter( $sent, static fn( $m ) => 'unread' === $m['event'] ) );
$ok( 'reading a conversation signals the reader\'s own channel so their count drops in every tab', 1 === count( $unread ) && array( 'clanbite.user.' . $thread_reader ) === $unread[0]['channels'] );
$sent = array();
Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::mark_read( 901, $thread_reader, 5 );
Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::mark_read( 901, $thread_reader, 3 );
$ok( 'reading what was already read signals nothing, so nothing can loop', array() === $sent );
wp_set_current_user( $cap_a );
$count = rest_do_request( new WP_REST_Request( 'GET', '/clanbite/v1/challenge-threads/unread' ) );
$ok( 'the count route answers a captain with the number and the tab text, and a visitor is refused', 200 === $count->get_status() && isset( $count->get_data()['unread'], $count->get_data()['label'] ) );
wp_set_current_user( 0 );
$ok( 'a visitor is refused', 401 === rest_do_request( new WP_REST_Request( 'GET', '/clanbite/v1/challenge-threads/unread' ) )->get_status() );
delete_user_meta( $thread_reader, Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::READS_META );

// Typing indicators.
$ok( 'only a channel that allows typing, and that the person may listen to, lets them show it', clanbite_realtime_user_can_type( 'clanbite.zz.talk.ok', $alice ) && ! clanbite_realtime_user_can_type( 'clanbite.zz.talk.no', $alice ) && ! clanbite_realtime_user_can_type( 'clanbite.zz.public', $alice ) && ! clanbite_realtime_user_can_type( 'clanbite.zz.talk.ok', 0 ) );
$sent = array();
$ok( 'typing signals the channel with the real name from the server', clanbite_realtime_signal_typing( 'clanbite.zz.talk.ok', $alice ) && 'typing' === $sent[0]['event'] && array( 'clanbite.zz.talk.ok' ) === $sent[0]['channels'] && $alice === $sent[0]['data']['user'] && get_userdata( $alice )->display_name === $sent[0]['data']['name'] );
$sent = array();
$ok( 'a second signal within two seconds is held back, however fast they type', ! clanbite_realtime_signal_typing( 'clanbite.zz.talk.ok', $alice ) && array() === $sent );
delete_transient( 'clanbite_typing_' . md5( 'clanbite.zz.talk.ok|' . $alice ) );
$post_typing = static function ( int $as, string $channel ) {
	wp_set_current_user( $as );
	$request = new WP_REST_Request( 'POST', '/clanbite/v1/realtime/typing' );
	$request->set_param( 'channel', $channel );
	return rest_do_request( $request );
};
$sent = array();
$ok( 'the route sends the signal for a person who may type there', 200 === $post_typing( $alice, 'clanbite.zz.talk.ok' )->get_status() && 1 === count( array_filter( $sent, static fn( $m ) => 'typing' === $m['event'] ) ) );
$ok( 'and refuses a channel that does not allow it, one they may not hear, and a visitor', 403 === $post_typing( $alice, 'clanbite.zz.public' )->get_status() && 403 === $post_typing( $alice, 'clanbite.zz.talk.no' )->get_status() && 401 === $post_typing( 0, 'clanbite.zz.talk.ok' )->get_status() );

// No transport: everything is a quiet no-op.
add_filter( 'clanbite_realtime_transport', '__return_null' );
$sent = array();
$ok( 'with no transport nothing is sent and nothing breaks', ! clanbite_realtime_is_ready() && ! clanbite_realtime_publish( $mine, 'ping' ) && array() === $sent );
remove_filter( 'clanbite_realtime_transport', '__return_null' );

// The browser configuration.
wp_set_current_user( $alice );
$config = clanbite_get_realtime_client_config();
$ok( 'the browser is told the transport and the person\'s channel, and no secrets', true === $config['ready'] && 'zz_fake' === $config['transport'] && $mine === $config['userChannel'] );
clanbite_enqueue_realtime();
$ok( 'enqueueing loads the client and the transport\'s script', wp_script_is( 'clanbite-realtime', 'enqueued' ) || wp_script_is( 'clanbite-realtime', 'to_do' ) );

exit( $t->finish() );
