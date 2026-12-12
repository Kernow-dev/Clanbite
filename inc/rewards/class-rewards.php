<?php
/**
 * Reward events: one registration that Points pays for and Awards counts.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

/**
 * The registry of things people (or teams, groups, or anything an add-on adds) can be rewarded for.
 *
 * An extension registers an event once with {@see clanbite_register_reward_event()}. Clanbite listens to the hook the extension already
 * fires, works out who the event is for, makes sure a repeat of the same event is not rewarded twice, and then announces it with one
 * action, `clanbite_reward_event`. **Clanbite Points** offers every registered event as an earning action for players, and **Clanbite
 * Awards** offers it as a quest trigger for its scope (players, teams, groups or any scope an add-on registers). Neither needs to know
 * your plugin, and your plugin needs neither of them: with neither active, nothing happens.
 *
 * @since 1.15.0
 */
final class Rewards {

	/**
	 * Schema version of the claims table.
	 */
	public const DB_VERSION = '1';

	private const OPTION = 'clanbite_rewards_schema_version';

	/**
	 * Registered events by key.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $events = array();

	/**
	 * Whether `clanbite_register_reward_events` has fired.
	 *
	 * @var bool
	 */
	private static bool $loaded = false;

	/**
	 * Whether hooks have been attached.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Event keys whose hook is attached.
	 *
	 * @var array<string, true>
	 */
	private static array $attached = array();

	/**
	 * Event keys listening on each `hook|arguments` slot.
	 *
	 * @var array<string, string[]>
	 */
	private static array $listeners = array();

	/**
	 * Hook the registry up.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_action( 'init', array( self::class, 'maybe_upgrade' ), 5 );
		add_action( 'init', array( self::class, 'boot' ), 30 );
		add_action( 'deleted_user', array( self::class, 'forget_user' ) );
		add_action( 'before_delete_post', array( self::class, 'forget_post' ) );
	}

	/**
	 * The claims table: which reward events have already been paid.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_reward_claims';
	}

	/**
	 * Create the claims table when the stored version is behind.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::OPTION ) !== self::DB_VERSION ) {
			self::create_table();
		}
	}

	/**
	 * Create the claims table.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				claim_hash char(40) NOT NULL,
				reward_key varchar(64) NOT NULL,
				scope varchar(10) NOT NULL,
				subject_id bigint(20) unsigned NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (claim_hash),
				KEY subject (scope,subject_id)
			) {$charset};"
		);
		update_option( self::OPTION, self::DB_VERSION, false );
	}

	/**
	 * Register one reward event. See {@see clanbite_register_reward_event()} for every argument.
	 *
	 * @since 1.15.0
	 *
	 * @param string               $key  Unique key (lowercase letters, numbers and `_`, 64 characters at most). Prefix it with your plugin's slug.
	 * @param array<string, mixed> $args Event definition.
	 * @return bool False when the key or label is missing or a required function does not exist.
	 */
	public static function register( string $key, array $args ): bool {
		$key = sanitize_key( $key );
		if ( '' === $key || strlen( $key ) > 64 || empty( $args['label'] ) ) {
			return false;
		}
		if ( isset( $args['available'] ) && is_callable( $args['available'] ) && ! call_user_func( $args['available'] ) ) {
			return false;
		}
		foreach ( (array) ( $args['requires'] ?? array() ) as $function ) {
			if ( ! function_exists( (string) $function ) ) {
				return false;
			}
		}
		$scope = sanitize_key( (string) ( $args['scope'] ?? 'player' ) );

		$args['key']         = $key;
		$args['label']       = (string) $args['label'];
		$args['group']       = (string) ( $args['group'] ?? __( 'Other', 'clanbite' ) );
		$args['description'] = (string) ( $args['description'] ?? '' );
		$args['scope']       = '' !== $scope && strlen( $scope ) <= 10 ? $scope : 'player';
		$args['hook']        = (string) ( $args['hook'] ?? '' );
		$args['args']        = max( 1, (int) ( $args['args'] ?? 1 ) );
		$args['subject']     = $args['subject'] ?? 1;
		$args['amount']      = $args['amount'] ?? 1;
		$args['once']        = ! empty( $args['once'] );

		self::$events[ $key ] = $args;
		if ( self::$booted ) {
			self::attach( $key, $args );
		}

		return true;
	}

	/**
	 * Every registered event. Fires `clanbite_register_reward_events` the first time.
	 *
	 * @since 1.15.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		if ( ! self::$loaded ) {
			self::$loaded = true;

			/**
			 * Fires once when reward events are collected. Register yours with `clanbite_register_reward_event()`.
			 *
			 * @since 1.15.0
			 */
			do_action( 'clanbite_register_reward_events' );
		}

		/**
		 * Filters the registered reward events.
		 *
		 * Prefer `clanbite_register_reward_event()`; use this filter to remove or adjust an event another plugin registered.
		 *
		 * @since 1.15.0
		 *
		 * @param array<string, array<string, mixed>> $events Events by key.
		 */
		return (array) apply_filters( 'clanbite_reward_events', self::$events );
	}

	/**
	 * One event by key.
	 *
	 * @since 1.15.0
	 *
	 * @param string $key Event key.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $key ): ?array {
		return self::all()[ sanitize_key( $key ) ] ?? null;
	}

	/**
	 * Attach every event's hook. Runs once on `init`, after add-ons had the chance to register.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		foreach ( self::all() as $key => $event ) {
			self::attach( (string) $key, $event );
		}
	}

	/**
	 * Listen to an event's hook. Events on the same hook and argument count share one listener.
	 *
	 * @param string               $key   Event key.
	 * @param array<string, mixed> $event Event definition.
	 * @return void
	 */
	private static function attach( string $key, array $event ): void {
		if ( '' === $event['hook'] || isset( self::$attached[ $key ] ) ) {
			return;
		}
		self::$attached[ $key ] = true;
		$slot                   = $event['hook'] . '|' . (int) $event['args'];
		if ( ! isset( self::$listeners[ $slot ] ) ) {
			self::$listeners[ $slot ] = array();
			add_action(
				$event['hook'],
				static function () use ( $slot ): void {
					$args = func_get_args();
					foreach ( self::$listeners[ $slot ] as $event_key ) {
						self::handle_hook( $event_key, $args );
					}
				},
				25,
				(int) $event['args']
			);
		}
		self::$listeners[ $slot ][] = $key;
	}

	/**
	 * Turn a fired hook into rewarded events.
	 *
	 * @since 1.15.0
	 *
	 * @param string            $key  Event key.
	 * @param array<int, mixed> $args Hook arguments.
	 * @return void
	 */
	public static function handle_hook( string $key, array $args ): void {
		$event = self::get( $key );
		if ( ! $event ) {
			return;
		}
		if ( isset( $event['condition'] ) && is_callable( $event['condition'] ) && ! call_user_func_array( $event['condition'], $args ) ) {
			return;
		}
		$items = array();
		if ( isset( $event['resolve'] ) && is_callable( $event['resolve'] ) ) {
			foreach ( (array) call_user_func_array( $event['resolve'], $args ) as $item ) {
				if ( is_array( $item ) && ! empty( $item['subject_id'] ) ) {
					$items[] = $item;
				}
			}
		} else {
			$subject = $event['subject'];
			$id      = is_callable( $subject ) ? call_user_func_array( $subject, $args ) : ( $args[ (int) $subject - 1 ] ?? 0 );
			$id      = is_object( $id ) && isset( $id->ID ) ? (int) $id->ID : absint( $id );
			if ( $id > 0 ) {
				$items[] = array( 'subject_id' => $id );
			}
		}
		foreach ( $items as $item ) {
			$subject_id = absint( $item['subject_id'] );
			$amount     = $item['amount'] ?? ( is_callable( $event['amount'] ) ? call_user_func_array( $event['amount'], $args ) : $event['amount'] );
			$ref        = $item['ref'] ?? ( isset( $event['ref'] ) ? ( is_callable( $event['ref'] ) ? call_user_func( $event['ref'], $subject_id, $args ) : $event['ref'] ) : '' );
			self::fire(
				$key,
				$subject_id,
				array(
					'scope'  => isset( $item['scope'] ) ? sanitize_key( (string) $item['scope'] ) : $event['scope'],
					'amount' => max( 0, (int) $amount ),
					'ref'    => (string) $ref,
					'args'   => $args,
				)
			);
		}
	}

	/**
	 * Reward an event for a subject, from anywhere.
	 *
	 * Checks the event is registered and has not already been rewarded for this reference, then announces it with
	 * `clanbite_reward_event`. Events with a `hook` are fired for you; call this for events that have none.
	 *
	 * @since 1.15.0
	 *
	 * @param string               $key        Event key.
	 * @param int                  $subject_id User, team, group or other ID, matching the event's scope.
	 * @param array<string, mixed> $context    `scope`, `amount`, `ref` (a string that is the same for the same real-world event) and anything else
	 *                                         a listener may want. A `ref` (or the event's `once`) makes a repeat do nothing.
	 * @return bool True when the event was announced, false when unknown, empty or already rewarded.
	 */
	public static function fire( string $key, int $subject_id, array $context = array() ): bool {
		$event = self::get( $key );
		if ( ! $event || $subject_id < 1 ) {
			return false;
		}
		$scope   = isset( $context['scope'] ) ? sanitize_key( (string) $context['scope'] ) : $event['scope'];
		$scope   = '' !== $scope && strlen( $scope ) <= 10 ? $scope : $event['scope'];
		$ref     = isset( $context['ref'] ) ? (string) $context['ref'] : '';
		$context = array(
			'scope'  => $scope,
			'amount' => isset( $context['amount'] ) ? max( 0, (int) $context['amount'] ) : 1,
			'ref'    => $ref,
			'args'   => (array) ( $context['args'] ?? array() ),
		) + $context;
		if ( $event['once'] && '' === $ref ) {
			$ref            = 'once';
			$context['ref'] = $ref;
		}
		if ( '' !== $ref && ! self::claim( $key, $scope, $subject_id, $ref ) ) {
			return false;
		}

		/**
		 * Fires when something rewardable happened, once per real-world event.
		 *
		 * Clanbite Points listens to pay `player` events and Clanbite Awards to count them for any scope; add your own listener to react
		 * as well (a leaderboard, a log). The matching action `clanbite_reward_event_{key}` fires right after with the first argument removed.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $key        Event key.
		 * @param int                  $subject_id Who or what earned it (user, team, group …, depending on `$scope`).
		 * @param string               $scope      `player`, `team`, `group` or a scope an add-on registered.
		 * @param array<string, mixed> $context    `scope`, `amount`, `ref` (empty when the event is not once-only) and `args` (the hook's arguments).
		 */
		do_action( 'clanbite_reward_event', $key, $subject_id, $scope, $context );

		/**
		 * Fires for one specific reward event; see `clanbite_reward_event`.
		 *
		 * @since 1.15.0
		 *
		 * @param int                  $subject_id Who or what earned it.
		 * @param string               $scope      Scope of the subject.
		 * @param array<string, mixed> $context    `scope`, `amount`, `ref` and `args`.
		 */
		do_action( 'clanbite_reward_event_' . $key, $subject_id, $scope, $context );

		return true;
	}

	/**
	 * Remember that an event was rewarded, once. Atomic: of two requests announcing the same event only one gets `true`.
	 *
	 * @since 1.15.0
	 *
	 * @param string $key        Event key.
	 * @param string $scope      Subject scope.
	 * @param int    $subject_id Subject ID.
	 * @param string $ref        Reference of the real-world event.
	 * @return bool True the first time, false when it was already claimed.
	 */
	public static function claim( string $key, string $scope, int $subject_id, string $ref ): bool {
		global $wpdb;
		$table = esc_sql( self::table() );
		$hash  = sha1( $key . '|' . $scope . '|' . $subject_id . '|' . $ref );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is built from the site prefix.
		$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (claim_hash, reward_key, scope, subject_id, created_at) VALUES (%s, %s, %s, %d, %s)", $hash, $key, $scope, $subject_id, gmdate( 'Y-m-d H:i:s' ) ) );

		return 1 === (int) $done;
	}

	/**
	 * Forget what a deleted user was rewarded for.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function forget_user( $user_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table.
		$wpdb->delete(
			self::table(),
			array(
				'scope'      => 'player',
				'subject_id' => (int) $user_id,
			),
			array( '%s', '%d' )
		);
	}

	/**
	 * Forget what a deleted team or group was rewarded for.
	 *
	 * @since 1.15.0
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function forget_post( $post_id ): void {
		global $wpdb;
		$scopes = array(
			'clanbite_team'  => 'team',
			'clanbite_group' => 'group',
		);
		$type   = (string) get_post_type( (int) $post_id );
		if ( isset( $scopes[ $type ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$wpdb->delete(
				self::table(),
				array(
					'scope'      => $scopes[ $type ],
					'subject_id' => (int) $post_id,
				),
				array( '%s', '%d' )
			);
		}
	}
}
