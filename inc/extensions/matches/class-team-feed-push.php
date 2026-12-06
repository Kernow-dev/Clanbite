<?php
/**
 * Pushing a team's feed to other sites as it changes.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * A team's managers give the address of a site or bot that wants the team's updates. When something new reaches the team's feed, the
 * site sends it a signed `POST` within seconds, so the other side does not have to keep asking.
 *
 * What is sent is exactly what a signed-out visitor sees in the team feed ({@see Team_Feed::build()} with no viewer): official events,
 * or a team's unofficial scoring until there are official ones. Nothing else leaves the site. It is **off until the site owner turns
 * it on** (Matches → Push team feed updates to other sites), only reaches `https` addresses that are not on private networks, never
 * follows redirects, and signs every request: `X-Clanbite-Signature: t={unix time},v1={HMAC-SHA256 of "{t}.{body}"}` with the
 * subscriber's own secret, shown once when it is added. A subscriber that keeps failing is switched off.
 *
 * Delivery runs through WP-Cron, one event per team, and each subscriber remembers how far it has been told (`cursor`), so a
 * failed delivery is retried with everything it missed, in order.
 *
 * @since 1.13.0
 */
final class Team_Feed_Push {

	public const OPTION = 'clanbite_team_feed_subscribers';

	/**
	 * Cron event that delivers one team's news.
	 */
	public const CRON = 'clanbite_team_feed_push';

	/**
	 * Most subscribers one team may have.
	 */
	public const LIMIT = 3;

	private const BATCH         = 50;
	private const MAX_FAILURES  = 8;
	private const BACKOFF       = array( 60, 300, 1800, 7200, 21600, 43200, 86400, 86400 );
	private const SECRET_LENGTH = 48;

	/**
	 * Matches extension.
	 *
	 * @var Matches
	 */
	private Matches $matches;

	/**
	 * Constructor.
	 *
	 * @param Matches $matches Matches extension.
	 */
	public function __construct( Matches $matches ) {
		$this->matches = $matches;
	}

	/**
	 * Hook the routes, the triggers and the delivery.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'clanbite_match_event_recorded', array( $this, 'event_changed' ) );
		add_action( 'clanbite_match_event_removed', array( $this, 'event_changed' ) );
		add_action( self::CRON, array( $this, 'deliver' ) );
		add_action( 'before_delete_post', array( $this, 'team_deleted' ) );
	}

	/**
	 * Whether the site may send team updates to other sites. Off by default.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		$settings = get_option( 'clanbite_matches_settings', array() );

		/**
		 * Filters whether this site pushes team feed updates to the sites and bots team managers add.
		 *
		 * @param bool $enabled The Matches setting, false unless the owner ticked it.
		 */
		return (bool) apply_filters( 'clanbite_team_feed_push_enabled', is_array( $settings ) && ! empty( $settings['feed_push'] ) );
	}

	/**
	 * Every subscriber, secrets included. Never send this to a browser.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );

		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * A team's subscribers.
	 *
	 * @param int $team_id Team post ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_team( int $team_id ): array {
		return array_filter( self::all(), static fn( array $row ): bool => $team_id > 0 && (int) $row['team_id'] === $team_id );
	}

	/**
	 * A subscriber as a browser may see it.
	 *
	 * @param array<string, mixed> $row Subscriber.
	 * @return array<string, mixed>
	 */
	public static function public_data( array $row ): array {
		return array(
			'id'         => (int) $row['id'],
			'team_id'    => (int) $row['team_id'],
			'url'        => (string) $row['url'],
			'enabled'    => ! empty( $row['enabled'] ),
			'last_ok'    => (int) ( $row['last_ok'] ?? 0 ),
			'failures'   => (int) ( $row['failures'] ?? 0 ),
			'last_error' => (string) ( $row['last_error'] ?? '' ),
		);
	}

	/**
	 * Whether an address may receive updates.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function is_allowed_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		$host  = is_array( $parts ) ? strtolower( (string) ( $parts['host'] ?? '' ) ) : '';
		$ok    = strlen( $url ) <= 300
			&& 'https' === strtolower( (string) ( $parts['scheme'] ?? '' ) )
			&& '' !== $host
			&& empty( $parts['user'] )
			&& empty( $parts['pass'] )
			&& false !== wp_http_validate_url( $url )
			&& strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) !== $host;

		/**
		 * Filters whether an address may receive a team's updates. Private network addresses are refused when sending, whatever this says.
		 *
		 * @param bool   $ok  Whether the address is allowed.
		 * @param string $url The address.
		 */
		return (bool) apply_filters( 'clanbite_team_feed_push_allowed_url', $ok, $url );
	}

	/**
	 * Add a subscriber.
	 *
	 * @param int    $team_id Team post ID.
	 * @param string $url     Address that receives the updates.
	 * @return array{subscriber: array<string, mixed>, secret: string}|WP_Error The secret is only ever returned here and by rotate.
	 */
	public function create( int $team_id, string $url ) {
		$url = esc_url_raw( trim( $url ), array( 'https' ) );
		if ( '' === $url || ! self::is_allowed_url( $url ) ) {
			return new WP_Error( 'bad_url', __( 'Use a public https address, not one on this site.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$secret = wp_generate_password( self::SECRET_LENGTH, false );
		// Start from now: a new subscriber is not sent the team's whole history.
		$start = (int) ( $this->feed()->build( $team_id, 0, 0, 1 )['cursor'] ?? 0 );

		return self::change(
			static function ( array $all ) use ( $team_id, $url, $secret, $start ) {
				$mine = array_filter( $all, static fn( array $row ): bool => (int) $row['team_id'] === $team_id );
				if ( count( $mine ) >= self::LIMIT ) {
					return new WP_Error( 'too_many', __( 'A team can send updates to up to three addresses.', 'clanbite' ), array( 'status' => 409 ) );
				}
				foreach ( $mine as $row ) {
					if ( $row['url'] === $url ) {
						return new WP_Error( 'duplicate', __( 'That address is already added.', 'clanbite' ), array( 'status' => 409 ) );
					}
				}
				do {
					$id = wp_rand( 100000, 999999999 );
				} while ( isset( $all[ $id ] ) );
				$all[ $id ] = array(
					'id'         => $id,
					'team_id'    => $team_id,
					'url'        => $url,
					'secret'     => self::protect( $secret ),
					'enabled'    => true,
					'cursor'     => $start,
					'failures'   => 0,
					'next_try'   => 0,
					'last_ok'    => 0,
					'last_error' => '',
					'created'    => time(),
				);

				return array(
					$all,
					array(
						'subscriber' => self::public_data( $all[ $id ] ),
						'secret'     => $secret,
					),
				);
			}
		);
	}

	/**
	 * Turn a subscriber on or off. Turning it on clears its failures.
	 *
	 * @param int  $id      Subscriber ID.
	 * @param bool $enabled Whether it receives updates.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function set_enabled( int $id, bool $enabled ) {
		return self::change(
			static function ( array $all ) use ( $id, $enabled ) {
				if ( ! isset( $all[ $id ] ) ) {
					return self::missing();
				}
				$all[ $id ]['enabled'] = $enabled;
				if ( $enabled ) {
					$all[ $id ]['failures']   = 0;
					$all[ $id ]['next_try']   = 0;
					$all[ $id ]['last_error'] = '';
				}

				return array( $all, self::public_data( $all[ $id ] ) );
			}
		);
	}

	/**
	 * Give a subscriber a new secret.
	 *
	 * @param int $id Subscriber ID.
	 * @return array{subscriber: array<string, mixed>, secret: string}|WP_Error
	 */
	public static function rotate( int $id ) {
		$secret = wp_generate_password( self::SECRET_LENGTH, false );

		return self::change(
			static function ( array $all ) use ( $id, $secret ) {
				if ( ! isset( $all[ $id ] ) ) {
					return self::missing();
				}
				$all[ $id ]['secret'] = self::protect( $secret );

				return array(
					$all,
					array(
						'subscriber' => self::public_data( $all[ $id ] ),
						'secret'     => $secret,
					),
				);
			}
		);
	}

	/**
	 * Remove a subscriber.
	 *
	 * @param int $id Subscriber ID.
	 * @return array{deleted: bool}|WP_Error
	 */
	public static function delete( int $id ) {
		return self::change(
			static function ( array $all ) use ( $id ) {
				if ( ! isset( $all[ $id ] ) ) {
					return self::missing();
				}
				unset( $all[ $id ] );

				return array( $all, array( 'deleted' => true ) );
			}
		);
	}

	/**
	 * Drop a deleted team's subscribers.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function team_deleted( $post_id ): void {
		if ( 'clanbite_team' !== get_post_type( (int) $post_id ) ) {
			return;
		}
		foreach ( array_keys( self::for_team( (int) $post_id ) ) as $id ) {
			self::delete( (int) $id );
		}
	}

	/**
	 * Something changed on a match's feed: tell the teams that have subscribers, a moment from now so a burst becomes one delivery.
	 *
	 * @param mixed $match_id Match post ID.
	 * @return void
	 */
	public function event_changed( $match_id ): void {
		if ( ! self::enabled() || array() === self::all() ) {
			return;
		}
		foreach ( Match_Events::sides( (int) $match_id ) as $team ) {
			if ( array() !== self::for_team( (int) $team ) && ! wp_next_scheduled( self::CRON, array( (int) $team ) ) ) {
				wp_schedule_single_event( time() + 3, self::CRON, array( (int) $team ) );
			}
		}
	}

	/**
	 * Send a team's news to each of its subscribers that is due.
	 *
	 * @param int $team Team post ID.
	 * @return void
	 */
	public function deliver( $team ): void {
		$team = (int) $team;
		if ( ! self::enabled() || $team < 1 || 'publish' !== get_post_status( $team ) ) {
			return;
		}
		$lock = 'cb_push_' . substr( md5( $team . '|' . get_option( 'siteurl' ) ), 0, 12 );
		if ( ! clanbite_lock_acquire( $lock, 0 ) ) {
			// Another request is already delivering for this team; it will carry everything.
			return;
		}
		try {
			$again = false;
			foreach ( self::for_team( $team ) as $row ) {
				if ( empty( $row['enabled'] ) || (int) $row['next_try'] > time() ) {
					continue;
				}
				$again = $this->send_one( $row ) || $again;
			}
			if ( $again && ! wp_next_scheduled( self::CRON, array( $team ) ) ) {
				wp_schedule_single_event( time() + 2, self::CRON, array( $team ) );
			}
		} finally {
			clanbite_lock_release( $lock );
		}
	}

	/**
	 * Register the routes a team's managers use.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$base = '/teams/(?P<team>\d+)/feed-subscribers';
		register_rest_route(
			'clanbite/v1',
			$base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'rest_index' ),
					'permission_callback' => array( $this, 'may_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rest_create' ),
					'permission_callback' => array( $this, 'may_manage' ),
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			$base . '/(?P<subscriber>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'rest_update' ),
					'permission_callback' => array( $this, 'may_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'rest_delete' ),
					'permission_callback' => array( $this, 'may_manage' ),
				),
			)
		);
		register_rest_route(
			'clanbite/v1',
			$base . '/(?P<subscriber>\d+)/secret',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_rotate' ),
				'permission_callback' => array( $this, 'may_manage' ),
			)
		);
	}

	/**
	 * Who may use the routes: a signed-in manager of that team, while the site allows pushing.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function may_manage( WP_REST_Request $request ) {
		$team = (int) ( $request->get_url_params()['team'] ?? 0 );
		if ( ! is_user_logged_in() || ! function_exists( 'clanbite_teams_user_can_manage' ) || $team < 1 || 'clanbite_team' !== get_post_type( $team ) || ! clanbite_teams_user_can_manage( $team ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You cannot manage this team’s updates.', 'clanbite' ), array( 'status' => rest_authorization_required_code() ) );
		}
		if ( ! self::enabled() ) {
			return new WP_Error( 'push_off', __( 'Sending team updates to other sites is switched off on this site.', 'clanbite' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * The team's subscribers.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function rest_index( WP_REST_Request $request ) {
		return rest_ensure_response(
			array(
				'limit'       => self::LIMIT,
				'subscribers' => array_values( array_map( array( self::class, 'public_data' ), self::for_team( (int) $request->get_url_params()['team'] ) ) ),
			)
		);
	}

	/**
	 * Add a subscriber.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function rest_create( WP_REST_Request $request ) {
		$body = (array) $request->get_json_params();
		$url  = isset( $body['url'] ) && is_string( $body['url'] ) ? $body['url'] : '';

		return rest_ensure_response( $this->create( (int) $request->get_url_params()['team'], $url ) );
	}

	/**
	 * Turn a subscriber on or off.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function rest_update( WP_REST_Request $request ) {
		$own = $this->own( $request );

		return is_wp_error( $own ) ? $own : rest_ensure_response( self::set_enabled( $own, rest_sanitize_boolean( ( (array) $request->get_json_params() )['enabled'] ?? true ) ) );
	}

	/**
	 * Remove a subscriber.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function rest_delete( WP_REST_Request $request ) {
		$own = $this->own( $request );

		return is_wp_error( $own ) ? $own : rest_ensure_response( self::delete( $own ) );
	}

	/**
	 * Give a subscriber a new secret.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function rest_rotate( WP_REST_Request $request ) {
		$own = $this->own( $request );

		return is_wp_error( $own ) ? $own : rest_ensure_response( self::rotate( $own ) );
	}

	/**
	 * The subscriber in the address, if it belongs to the team in the address.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return int|WP_Error
	 */
	private function own( WP_REST_Request $request ) {
		$params = $request->get_url_params();
		$id     = (int) ( $params['subscriber'] ?? 0 );

		return isset( self::all()[ $id ] ) && (int) self::all()[ $id ]['team_id'] === (int) $params['team'] ? $id : self::missing();
	}

	/**
	 * Send one subscriber what it has not been told.
	 *
	 * @param array<string, mixed> $row Subscriber.
	 * @return bool Whether there is more waiting for it.
	 */
	private function send_one( array $row ): bool {
		$team = (int) $row['team_id'];
		$feed = $this->feed()->build( $team, 0, (int) $row['cursor'], self::BATCH );
		if ( array() === $feed['entries'] && array() === $feed['removed'] ) {
			return false;
		}
		$body = array(
			'type'    => 'clanbite.team_feed',
			'site'    => home_url(),
			'team'    => $feed['team'],
			'cursor'  => (int) $feed['cursor'],
			'more'    => (bool) $feed['more'],
			'entries' => $feed['entries'],
			'removed' => $feed['removed'],
		);

		/**
		 * Filters what is pushed to a team's subscriber. Only what a signed-out visitor could read in the team feed belongs here.
		 *
		 * @param array<string, mixed> $body       The payload: `type`, `site`, `team`, `cursor`, `more`, `entries`, `removed`.
		 * @param int                  $team       Team post ID.
		 * @param array<string, mixed> $subscriber The subscriber, without its secret.
		 */
		$body = (array) apply_filters( 'clanbite_team_feed_push_body', $body, $team, self::public_data( $row ) );
		$json = (string) wp_json_encode( $body );
		$time = time();
		$sign = hash_hmac( 'sha256', $time . '.' . $json, self::reveal( (string) $row['secret'] ) );
		$res  = wp_safe_remote_post(
			(string) $row['url'],
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 4096,
				'user-agent'          => 'Clanbite',
				'headers'             => array(
					'Content-Type'         => 'application/json',
					'X-Clanbite-Signature' => 't=' . $time . ',v1=' . $sign,
					'X-Clanbite-Delivery'  => wp_generate_uuid4(),
				),
				'body'                => $json,
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 200 && $code < 300 ) {
			self::record(
				(int) $row['id'],
				array(
					'cursor'     => (int) $feed['cursor'],
					'failures'   => 0,
					'next_try'   => 0,
					'last_ok'    => $time,
					'last_error' => '',
				)
			);

			/**
			 * Fires after a team's update was delivered to a subscriber.
			 *
			 * @param int                  $team       Team post ID.
			 * @param array<string, mixed> $subscriber The subscriber, without its secret.
			 * @param array<string, mixed> $body       What was sent.
			 */
			do_action( 'clanbite_team_feed_push_delivered', $team, self::public_data( $row ), $body );

			return (bool) $feed['more'];
		}
		$failures = (int) $row['failures'] + 1;
		$error    = is_wp_error( $res ) ? mb_substr( $res->get_error_message(), 0, 160 ) : sprintf( 'HTTP %d', $code );
		self::record(
			(int) $row['id'],
			array(
				'failures'   => $failures,
				'next_try'   => $time + self::BACKOFF[ min( $failures, count( self::BACKOFF ) ) - 1 ],
				'last_error' => $error,
				'enabled'    => $failures < self::MAX_FAILURES,
			)
		);
		if ( $failures < self::MAX_FAILURES ) {
			wp_schedule_single_event( $time + self::BACKOFF[ $failures - 1 ] + 1, self::CRON, array( $team ) );
		}

		/**
		 * Fires after a delivery to a team's subscriber failed.
		 *
		 * @param int                  $team       Team post ID.
		 * @param array<string, mixed> $subscriber The subscriber, without its secret.
		 * @param string               $error      What went wrong.
		 */
		do_action( 'clanbite_team_feed_push_failed', $team, self::public_data( $row ), $error );

		return false;
	}

	/**
	 * Change fields of a stored subscriber.
	 *
	 * @param int                  $id     Subscriber ID.
	 * @param array<string, mixed> $fields Fields.
	 * @return void
	 */
	private static function record( int $id, array $fields ): void {
		self::change(
			static function ( array $all ) use ( $id, $fields ) {
				if ( ! isset( $all[ $id ] ) ) {
					return array( $all, null );
				}

				return array( array_replace( $all, array( $id => array_replace( $all[ $id ], $fields ) ) ), null );
			}
		);
	}

	/**
	 * The team feed builder.
	 *
	 * @return Team_Feed
	 */
	private function feed(): Team_Feed {
		return new Team_Feed( $this->matches );
	}

	/**
	 * Read, change and save the subscribers one request at a time.
	 *
	 * @param callable $work Gets all subscribers; returns `array( $all, $result )` or a WP_Error.
	 * @return mixed
	 */
	private static function change( callable $work ) {
		global $wpdb;

		$lock = 'cb_subs_' . substr( md5( $wpdb->prefix ), 0, 8 );
		if ( ! clanbite_lock_acquire( $lock, 5 ) ) {
			return new WP_Error( 'busy', __( 'Try again in a moment.', 'clanbite' ), array( 'status' => 409 ) );
		}
		try {
			wp_cache_delete( self::OPTION, 'options' );
			$done = $work( self::all() );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			update_option( self::OPTION, $done[0], false );

			return $done[1];
		} finally {
			clanbite_lock_release( $lock );
		}
	}

	/**
	 * The error for a subscriber that does not exist.
	 *
	 * @return WP_Error
	 */
	private static function missing(): WP_Error {
		return new WP_Error( 'not_found', __( 'That address does not exist.', 'clanbite' ), array( 'status' => 404 ) );
	}

	/**
	 * Store a secret so it can be used for signing but is not readable from the database.
	 *
	 * @param string $secret Secret.
	 * @return string
	 */
	private static function protect( string $secret ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return base64_encode( $nonce . sodium_crypto_secretbox( $secret, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storing encrypted bytes.
	}

	/**
	 * Read a stored secret.
	 *
	 * @param string $stored Stored form.
	 * @return string
	 */
	private static function reveal( string $stored ): string {
		$bytes = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading encrypted bytes.
		if ( false === $bytes || strlen( $bytes ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open( substr( $bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );

		return false === $plain ? '' : $plain;
	}

	/**
	 * Encryption key, from the site's secret keys (which are not in the database).
	 *
	 * @return string 32 bytes.
	 */
	private static function key(): string {
		return hash( 'sha256', 'clanbite-team-feed-push|' . wp_salt( 'auth' ), true );
	}
}
