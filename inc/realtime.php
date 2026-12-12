<?php
/**
 * Realtime delivery: one contract, any transport.
 *
 * Clanbite never depends on a particular WebSocket service. Code that wants something to appear in a browser at once calls
 * {@see clanbite_realtime_publish()}; a **transport** (a small adapter registered with {@see clanbite_register_realtime_transport()})
 * carries the message. With no transport active nothing is sent and every surface keeps its normal polling, so a site works the same
 * as before. Messages carry only "something changed" and IDs: the browser then asks the REST API, so every permission check still applies.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register a realtime transport (an adapter for a WebSocket, SSE or hosted push service).
 *
 * Call it on the `clanbite_register_realtime_transports` action. The browser half of the transport loads the script named by
 * `client_handle` and hands its connection to `window.clanbite.realtime.useConnection()`; see README, "Realtime".
 *
 * @param string              $id   Unique lowercase id (`a-z0-9_-`).
 * @param array<string,mixed> $args {
 *     Transport definition.
 *
 *     @type string   $label         Human name.
 *     @type callable $is_ready      `fn(): bool`. True when the service is configured and can deliver now.
 *     @type callable $publish       `fn( string[] $channels, string $event, array $data ): bool|WP_Error`. Deliver one message. Should not
 *                                   hold the request open; queue it if sending is slow.
 *     @type string   $client_handle Script handle to enqueue in the browser (it must call `useConnection()`).
 *     @type int      $priority      Lower wins when several transports are ready. Default 10.
 * }
 * @return bool True when registered.
 */
function clanbite_register_realtime_transport( string $id, array $args ): bool {
	$store = &clanbite_realtime_store();
	if ( ! preg_match( '/^[a-z0-9_-]{1,40}$/D', $id ) || isset( $store['transports'][ $id ] ) || ! is_callable( $args['publish'] ?? null ) ) {
		return false;
	}
	$store['transports'][ $id ] = array(
		'id'            => $id,
		'label'         => (string) ( $args['label'] ?? $id ),
		'is_ready'      => is_callable( $args['is_ready'] ?? null ) ? $args['is_ready'] : static fn(): bool => true,
		'publish'       => $args['publish'],
		'client_handle' => (string) ( $args['client_handle'] ?? '' ),
		'priority'      => (int) ( $args['priority'] ?? 10 ),
	);

	return true;
}

/**
 * Register a channel and who may listen to it.
 *
 * Call it on `clanbite_register_realtime_channels`. A pattern is dot-separated segments of `A-Z a-z 0-9 _ -`; a `{name}` segment matches one
 * segment and is passed to `authorize`. Names must start with `clanbite.` (add-ons use `clanbite.{addon}.…`). Transports mirror this list and
 * ask {@see clanbite_realtime_user_can_subscribe()}: **the transport never decides access, Clanbite does.**
 *
 * @param string              $pattern Channel pattern, for example `clanbite.user.{user_id}`.
 * @param array<string,mixed> $args    {
 *     Channel rules.
 *
 *     @type string   $label     Human description.
 *     @type bool     $public    Anyone, including guests, may listen. Default false.
 *     @type callable $authorize `fn( int $user_id, array $params, string $channel ): bool` for private channels.
 *     @type bool     $typing    Whether people on the channel may show "is typing" to each other (see {@see clanbite_realtime_user_can_type()}). Default false.
 * }
 * @return bool True when registered.
 */
function clanbite_register_realtime_channel( string $pattern, array $args = array() ): bool {
	$store   = &clanbite_realtime_store();
	$segment = '(?:[A-Za-z0-9_-]+|\{[a-z][a-z0-9_]*\})';
	if ( ! preg_match( "/^clanbite(?:\.{$segment})+$/D", $pattern ) || isset( $store['channels'][ $pattern ] ) ) {
		return false;
	}
	$public = true === ( $args['public'] ?? false );
	if ( ! $public && ! is_callable( $args['authorize'] ?? null ) ) {
		return false;
	}
	$regex = array();
	foreach ( explode( '.', $pattern ) as $part ) {
		$regex[] = '{' === $part[0] ? '(?P<' . trim( $part, '{}' ) . '>[A-Za-z0-9_-]+)' : preg_quote( $part, '/' );
	}
	$store['channels'][ $pattern ] = array(
		'pattern'   => $pattern,
		'regex'     => '/^' . implode( '\.', $regex ) . '$/D',
		'label'     => (string) ( $args['label'] ?? '' ),
		'public'    => $public,
		'typing'    => true === ( $args['typing'] ?? false ),
		'authorize' => $public ? null : $args['authorize'],
	);

	return true;
}

/**
 * The shared registry (transports, channels), loaded once.
 *
 * @return array<string,array<string,mixed>>
 */
function &clanbite_realtime_store(): array {
	static $store = array(
		'transports' => array(),
		'channels'   => array(),
		'loaded'     => false,
	);

	return $store;
}

/**
 * Let add-ons register their transports and channels, once.
 *
 * @return void
 */
function clanbite_realtime_load(): void {
	$store = &clanbite_realtime_store();
	if ( $store['loaded'] ) {
		return;
	}
	$store['loaded'] = true;

	clanbite_register_realtime_channel(
		'clanbite.user.{user_id}',
		array(
			'label'     => __( 'Private channel for one signed-in person (notifications, messages).', 'clanbite' ),
			'authorize' => static fn( int $user_id, array $params ): bool => $user_id > 0 && (int) ( $params['user_id'] ?? 0 ) === $user_id,
		)
	);

	/**
	 * Register realtime transports and channels.
	 *
	 * A transport adapter calls {@see clanbite_register_realtime_transport()} here; an add-on calls {@see clanbite_register_realtime_channel()}
	 * for the channels it publishes on.
	 */
	do_action( 'clanbite_register_realtime_transports' );

	/**
	 * Register the channels an add-on publishes on, with {@see clanbite_register_realtime_channel()}.
	 */
	do_action( 'clanbite_register_realtime_channels' );
}

/**
 * Registered transports, best first.
 *
 * @return array<string,array<string,mixed>>
 */
function clanbite_get_realtime_transports(): array {
	clanbite_realtime_load();
	$list = clanbite_realtime_store()['transports'];
	uasort( $list, static fn( array $a, array $b ): int => $a['priority'] <=> $b['priority'] );

	return $list;
}

/**
 * Registered channels, keyed by pattern.
 *
 * @return array<string,array<string,mixed>>
 */
function clanbite_get_realtime_channels(): array {
	clanbite_realtime_load();

	return clanbite_realtime_store()['channels'];
}

/**
 * The transport that delivers now, or null when none is ready (surfaces then poll as usual).
 *
 * @return array<string,mixed>|null
 */
function clanbite_get_realtime_transport(): ?array {
	$chosen = null;
	foreach ( clanbite_get_realtime_transports() as $transport ) {
		if ( (bool) call_user_func( $transport['is_ready'] ) ) {
			$chosen = $transport;
			break;
		}
	}

	/**
	 * Filters the transport that delivers realtime messages.
	 *
	 * @param array<string,mixed>|null $chosen     The first ready transport (by priority), or null.
	 * @param array<string,array>      $transports Every registered transport.
	 */
	$chosen = apply_filters( 'clanbite_realtime_transport', $chosen, clanbite_get_realtime_transports() );

	return is_array( $chosen ) && is_callable( $chosen['publish'] ?? null ) ? $chosen : null;
}

/**
 * Whether messages can be delivered instantly on this site right now.
 *
 * @return bool
 */
function clanbite_realtime_is_ready(): bool {
	return null !== clanbite_get_realtime_transport();
}

/**
 * Name of one person's private channel.
 *
 * @param int $user_id User ID.
 * @return string
 */
function clanbite_realtime_user_channel( int $user_id ): string {
	return 'clanbite.user.' . $user_id;
}

/**
 * The registered channel a name belongs to, and its parameters.
 *
 * @param string $channel Channel name.
 * @return array{0:array<string,mixed>,1:array<string,string>}|null
 */
function clanbite_realtime_match_channel( string $channel ): ?array {
	foreach ( clanbite_get_realtime_channels() as $definition ) {
		if ( preg_match( $definition['regex'], $channel, $found ) ) {
			return array( $definition, array_filter( $found, 'is_string', ARRAY_FILTER_USE_KEY ) );
		}
	}

	return null;
}

/**
 * Whether a person may listen to a channel. Transports call this when a browser asks to subscribe.
 *
 * @param string $channel Channel name.
 * @param int    $user_id User ID (0 for a guest).
 * @return bool
 */
function clanbite_realtime_user_can_subscribe( string $channel, int $user_id ): bool {
	$matched = clanbite_realtime_match_channel( $channel );
	$allowed = false;
	if ( $matched ) {
		list( $definition, $params ) = $matched;
		$allowed                     = $definition['public'] || ( $user_id > 0 && (bool) call_user_func( $definition['authorize'], $user_id, $params, $channel ) );
	}

	/**
	 * Filters whether a person may listen to a realtime channel.
	 *
	 * @param bool   $allowed Result of the channel's own rule (false for an unregistered channel).
	 * @param string $channel Channel name.
	 * @param int    $user_id User ID, 0 for a guest.
	 */
	return (bool) apply_filters( 'clanbite_realtime_can_subscribe', $allowed, $channel, $user_id );
}

/**
 * Tell browsers something changed.
 *
 * Send only a signal and IDs (never private text): the browser then re-reads what it may see over REST. Returns false when no transport is
 * ready, the channel is not registered or the message is invalid; callers must not depend on delivery (the surfaces poll as a fallback).
 *
 * @param string|string[]     $channels Channel name(s).
 * @param string              $event    Event name, for example `notification`.
 * @param array<string,mixed> $data     Small JSON-serializable payload (at most 8 KB).
 * @return bool True when handed to a transport.
 */
function clanbite_realtime_publish( $channels, string $event, array $data = array() ): bool {
	$transport = clanbite_get_realtime_transport();
	if ( ! $transport || ! preg_match( '/^[A-Za-z0-9_.:-]{1,64}$/D', $event ) ) {
		return false;
	}
	$channels = array_values( array_unique( array_filter( (array) $channels, 'is_string' ) ) );
	foreach ( $channels as $channel ) {
		if ( null === clanbite_realtime_match_channel( $channel ) ) {
			return false;
		}
	}
	if ( ! $channels || strlen( (string) wp_json_encode( $data ) ) > 8192 ) {
		return false;
	}

	/**
	 * Filters a realtime message before it is sent. Return false to drop it.
	 *
	 * @param array{channels:string[],event:string,data:array}|false $message   The message.
	 * @param array<string,mixed>                                    $transport The transport that will carry it.
	 */
	$message = apply_filters( 'clanbite_realtime_message', compact( 'channels', 'event', 'data' ), $transport );
	if ( ! is_array( $message ) ) {
		return false;
	}

	$result = call_user_func( $transport['publish'], (array) $message['channels'], (string) $message['event'], (array) $message['data'] );
	$sent   = true === $result;

	/**
	 * Fires after a message was handed to a transport (or failed).
	 *
	 * @param array<string,mixed> $message   The message.
	 * @param bool                $sent      Whether the transport accepted it.
	 * @param string              $transport Transport id.
	 */
	do_action( 'clanbite_realtime_published', $message, $sent, $transport['id'] );

	return $sent;
}

/**
 * Tell one person's browsers something changed.
 *
 * @param int                 $user_id User ID.
 * @param string              $event   Event name.
 * @param array<string,mixed> $data    Small payload.
 * @return bool True when handed to a transport.
 */
function clanbite_realtime_publish_to_user( int $user_id, string $event, array $data = array() ): bool {
	return $user_id > 0 && clanbite_realtime_publish( clanbite_realtime_user_channel( $user_id ), $event, $data );
}

/**
 * The browser configuration printed before `clanbite-realtime.js`.
 *
 * @return array<string,mixed>
 */
function clanbite_get_realtime_client_config(): array {
	$transport = clanbite_get_realtime_transport();
	$config    = array(
		'ready'       => null !== $transport,
		'transport'   => $transport['id'] ?? '',
		'userId'      => get_current_user_id(),
		'userChannel' => is_user_logged_in() ? clanbite_realtime_user_channel( get_current_user_id() ) : '',
	);

	/**
	 * Filters the browser configuration for realtime. Never add secrets here.
	 *
	 * @param array<string,mixed> $config Configuration.
	 */
	return (array) apply_filters( 'clanbite_realtime_client_config', $config );
}

/**
 * Load the realtime client (and the active transport's browser half) on this page. Does nothing when no transport is ready.
 *
 * Call it from a block's `render.php` or `wp_enqueue_scripts`. The script exposes `window.clanbite.realtime`; see README, "Realtime".
 *
 * @return void
 */
function clanbite_enqueue_realtime(): void {
	$transport = clanbite_get_realtime_transport();
	if ( ! $transport ) {
		return;
	}
	// On a block theme a block renders before the scripts are registered, so only queue the handles here; the configuration is attached
	// as the scripts print (see clanbite_attach_realtime_config()).
	wp_enqueue_script( 'clanbite-realtime' );
	if ( '' !== $transport['client_handle'] ) {
		wp_enqueue_script( $transport['client_handle'] );
	}
}

/**
 * Hand the realtime configuration to the browser, as an inline script printed before `clanbite-realtime.js`.
 *
 * @return void
 */
function clanbite_attach_realtime_config(): void {
	static $attached = false;
	if ( $attached || ! wp_script_is( 'clanbite-realtime', 'registered' ) || ! wp_script_is( 'clanbite-realtime', 'enqueued' ) ) {
		return;
	}
	$attached = true;
	wp_add_inline_script( 'clanbite-realtime', 'window.clanbiteRealtime = ' . wp_json_encode( clanbite_get_realtime_client_config() ) . ';', 'before' );
}
add_action( 'wp_print_scripts', 'clanbite_attach_realtime_config', 1 );
add_action( 'wp_print_footer_scripts', 'clanbite_attach_realtime_config', 1 );

/**
 * Signal a person's browsers when one of their notifications changes (their bell then checks, instead of waiting for its next poll).
 *
 * @param int    $user_id User ID.
 * @param string $kind    `new`, `read` or `all_read`.
 * @param int    $id      Notification ID, 0 for all.
 * @return void
 */
function clanbite_realtime_notify_user( int $user_id, string $kind, int $id = 0 ): void {
	clanbite_realtime_publish_to_user(
		$user_id,
		'notification',
		array(
			'kind' => $kind,
			'id'   => $id,
		)
	);
}
add_action(
	'clanbite_notification_inserted',
	static function ( $notification_id, $data ): void {
		clanbite_realtime_notify_user( (int) ( $data['user_id'] ?? 0 ), 'new', (int) $notification_id );
	},
	10,
	2
);
add_action(
	'clanbite_notification_read',
	static function ( $notification_id, $user_id ): void {
		clanbite_realtime_notify_user( (int) $user_id, 'read', (int) $notification_id );
	},
	10,
	2
);
add_action(
	'clanbite_notifications_all_read',
	static function ( $user_id ): void {
		clanbite_realtime_notify_user( (int) $user_id, 'all_read' );
	}
);

/**
 * Signal a person's browsers that their points or rank changed, once per request, so popups and progress bars refresh at once.
 *
 * The Points and Ranks add-ons fire the hooks below; core only listens, so nothing here needs them installed.
 *
 * @param int    $user_id User ID.
 * @param string $event   `points` or `rank`.
 * @return void
 */
function clanbite_realtime_signal_once( int $user_id, string $event ): void {
	static $done = array();
	$key         = $event . ':' . $user_id;
	if ( $user_id < 1 || isset( $done[ $key ] ) ) {
		return;
	}
	$done[ $key ] = true;
	clanbite_realtime_publish_to_user( $user_id, $event );
}
foreach ( array( 'clanbite_points_awarded', 'clanbite_points_debited', 'clanbite_points_credited', 'clanbite_points_revoked' ) as $clanbite_points_hook ) {
	add_action(
		$clanbite_points_hook,
		static function ( $user_id ): void {
			clanbite_realtime_signal_once( (int) $user_id, 'points' );
		}
	);
}
unset( $clanbite_points_hook );
add_action(
	'clanbite_ranks_level_changed',
	static function ( $user_id ): void {
		clanbite_realtime_signal_once( (int) $user_id, 'rank' );
	}
);

/**
 * Load the "something new, refresh" prompt helper (`window.clanbite.liveRefresh`) and the popups it uses. Does nothing without a transport.
 *
 * @return void
 */
function clanbite_enqueue_live_refresh(): void {
	if ( ! clanbite_realtime_is_ready() ) {
		return;
	}
	clanbite_enqueue_realtime();
	clanbite_enqueue_toasts();
	wp_enqueue_script( 'clanbite-live-refresh' );
}

/**
 * Load the script that keeps the team nav's Messages count current. Does nothing without a realtime transport.
 *
 * @return void
 */
function clanbite_enqueue_live_nav(): void {
	if ( ! clanbite_realtime_is_ready() ) {
		return;
	}
	clanbite_enqueue_realtime();
	wp_enqueue_script( 'clanbite-live-nav' );
}

/**
 * Whether a person may show "is typing" on a channel: the channel allows it, they may listen to it, and a filter agrees.
 *
 * @param string $channel Channel name.
 * @param int    $user_id User ID.
 * @return bool
 */
function clanbite_realtime_user_can_type( string $channel, int $user_id ): bool {
	$matched = clanbite_realtime_match_channel( $channel );
	$allowed = $user_id > 0 && $matched && $matched[0]['typing'] && clanbite_realtime_user_can_subscribe( $channel, $user_id );

	/**
	 * Filters whether a person may show "is typing" on a realtime channel.
	 *
	 * @param bool   $allowed Whether the channel allows typing and the person may listen to it.
	 * @param string $channel Channel name.
	 * @param int    $user_id User ID.
	 */
	return (bool) apply_filters( 'clanbite_realtime_can_type', $allowed, $channel, $user_id );
}

/**
 * Tell the others on a channel that a person is typing.
 *
 * The name comes from the server, never from the browser, so nobody can type as someone else. At most one signal every two seconds
 * per person and channel, however fast they type.
 *
 * @param string $channel Channel name.
 * @param int    $user_id Person typing.
 * @return bool True when a signal was sent.
 */
function clanbite_realtime_signal_typing( string $channel, int $user_id ): bool {
	if ( ! clanbite_realtime_user_can_type( $channel, $user_id ) ) {
		return false;
	}
	$key = 'clanbite_typing_' . md5( $channel . '|' . $user_id );
	if ( false !== get_transient( $key ) ) {
		return false;
	}
	set_transient( $key, 1, 2 );
	$user = get_userdata( $user_id );

	return clanbite_realtime_publish(
		$channel,
		'typing',
		array(
			'user' => $user_id,
			'name' => $user ? (string) clanbite_get_player_name( $user, array( 'context' => 'realtime' ) ) : '',
		)
	);
}

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'clanbite/v1',
			'/realtime/typing',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => static fn(): bool => is_user_logged_in(),
				'args'                => array(
					'channel' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ) {
					$channel = (string) $request['channel'];
					if ( ! clanbite_realtime_user_can_type( $channel, get_current_user_id() ) ) {
						return new WP_Error( 'clanbite_forbidden', __( 'You cannot do that here.', 'clanbite' ), array( 'status' => 403 ) );
					}

					return rest_ensure_response( array( 'sent' => clanbite_realtime_signal_typing( $channel, get_current_user_id() ) ) );
				},
			)
		);
	}
);

/**
 * Load the "is typing" helper (`window.clanbite.typing`). Does nothing without a realtime transport or for a guest.
 *
 * @return void
 */
function clanbite_enqueue_typing(): void {
	if ( ! is_user_logged_in() || ! clanbite_realtime_is_ready() ) {
		return;
	}
	clanbite_enqueue_realtime();
	wp_enqueue_style( 'clanbite-typing' );
	wp_enqueue_script( 'clanbite-typing' );
}
