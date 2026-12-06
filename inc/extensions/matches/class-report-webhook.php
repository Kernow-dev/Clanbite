<?php
/**
 * The webhook that game servers and bots report matches to.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `POST clanbite/v1/match-reports/{source}`. Registered only while the site owner has the listener turned on.
 *
 * A request passes, in order: HTTPS; size; authentication (a signature over the time and body, or the source's token); a rate
 * limit; JSON; the source's adapter, which turns the sender's format into Clanbite's; then each event is tied to a match the
 * source may report on and normalised ({@see Match_Events::normalize()}). Anything that cannot be tied to the site is ignored.
 * Adapters only translate: they cannot skip a step, and no text a server sends is stored.
 *
 * @since 1.13.0
 */
final class Report_Webhook {

	public const MAX_BYTES  = 65536;
	public const MAX_EVENTS = 50;

	private const CLOCK_SKEW   = 300;
	private const MAX_FAILURES = 20;

	/**
	 * Register the route, when the listener is on.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		if ( ! Report_Sources::listener_enabled() ) {
			return;
		}
		register_rest_route(
			'clanbite/v1',
			'/match-reports/(?P<source>\d{1,10})',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'receive' ),
				// Authentication is the request's signature or token, checked first in the callback.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The formats the webhook understands.
	 *
	 * @return array<string, array{label: string, normalise: callable|null}>
	 */
	public static function adapters(): array {
		$adapters = array(
			'clanbite' => array(
				'label'     => __( 'Clanbite format', 'clanbite' ),
				'normalise' => null,
			),
		);

		/**
		 * Filters the report formats. Add one to support a particular game or server plugin: its `normalise` callback receives the
		 * decoded request and the source, and returns a list of events in Clanbite's format (each with `id`, `type` and either
		 * `match` or `home_team` and `away_team`). Everything it returns is checked exactly like the native format.
		 *
		 * @since 1.13.0
		 *
		 * @param array<string, array{label: string, normalise: callable|null}> $adapters Keyed by slug.
		 */
		return (array) apply_filters( 'clanbite_match_report_adapters', $adapters );
	}

	/**
	 * Take a delivery.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function receive( WP_REST_Request $request ) {
		/**
		 * Filters whether reports must arrive over HTTPS. Local and development sites are excused.
		 *
		 * @since 1.13.0
		 *
		 * @param bool $required Whether to refuse plain HTTP.
		 */
		$https = (bool) apply_filters( 'clanbite_match_report_require_https', ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) );
		// Behind a proxy that ends the secure connection, the site is told so in this header.
		$forwarded = isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) );
		if ( $https && ! is_ssl() && ! $forwarded ) {
			return self::error( 'https_required', __( 'Reports must be sent over HTTPS.', 'clanbite' ), 403 );
		}
		$body = (string) $request->get_body();
		if ( strlen( $body ) > self::MAX_BYTES ) {
			return self::error( 'too_large', __( 'The report is too large.', 'clanbite' ), 413 );
		}

		$visitor = 'clanbite_report_fail_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		if ( self::counted( $visitor ) >= self::MAX_FAILURES ) {
			return self::error( 'slow_down', __( 'Too many requests. Wait a minute.', 'clanbite' ), 429 );
		}
		$source = Report_Sources::get( (int) ( $request->get_url_params()['source'] ?? 0 ) );
		if ( ! $source || empty( $source['enabled'] ) || ( ! empty( $source['team_id'] ) && ! Report_Sources::teams_may_add() ) || ! self::authentic( $source, $request, $body ) ) {
			self::count( $visitor );
			// One answer for every failure, so nothing is learnt about which sources exist.
			return self::error( 'not_authorised', __( 'This request could not be verified.', 'clanbite' ), 401 );
		}
		$id = (int) $source['id'];

		/**
		 * Filters how many deliveries a source may make a minute.
		 *
		 * @since 1.13.0
		 *
		 * @param int                  $limit  Default 120.
		 * @param array<string, mixed> $source Source, without its secret.
		 */
		$limit = (int) apply_filters( 'clanbite_match_report_rate_limit', 120, Report_Sources::public_data( $source ) );
		if ( self::count( 'clanbite_report_rate_' . $id ) > $limit ) {
			return self::error( 'slow_down', __( 'Too many requests. Wait a minute.', 'clanbite' ), 429 );
		}

		$payload = json_decode( $body, true, 8 );
		if ( ! is_array( $payload ) ) {
			return $this->refuse( $id, 'bad_json', __( 'The report is not valid JSON.', 'clanbite' ), 400 );
		}
		$events = $this->translate( $source, $payload );
		if ( is_wp_error( $events ) ) {
			return $this->refuse( $id, $events->get_error_code(), $events->get_error_message(), 422 );
		}
		if ( count( $events ) > self::MAX_EVENTS ) {
			return $this->refuse( $id, 'too_many_events', __( 'Too many events in one report.', 'clanbite' ), 413 );
		}

		$accepted = 0;
		$ignored  = array();
		$warnings = array();
		foreach ( $events as $index => $raw ) {
			$external = is_array( $raw ) && isset( $raw['id'] ) && ( is_string( $raw['id'] ) || is_int( $raw['id'] ) ) ? (string) $raw['id'] : '';
			$raw      = is_array( $raw ) ? $raw : array();

			/**
			 * Filters one event of a report before it is checked, for example to translate a field, add the match it belongs to, or
			 * drop it. Return the event, or false to ignore it. It still has to pass every check afterwards.
			 *
			 * @since 1.13.0
			 *
			 * @param array<string, mixed> $raw    The event, in Clanbite's format.
			 * @param array<string, mixed> $source The reporting source, without its secret.
			 * @param int                  $index  Its place in the report.
			 */
			$filtered = apply_filters( 'clanbite_match_report_event', $raw, Report_Sources::public_data( $source ), (int) $index );
			$result   = is_array( $filtered ) ? $this->take( $source, $filtered, $external ) : self::error( 'dropped', __( 'This event was dropped.', 'clanbite' ), 422 );
			if ( is_wp_error( $result ) ) {
				$ignored[] = array(
					'index'  => (int) $index,
					'reason' => $result->get_error_code(),
				);

				/**
				 * Fires when an event in a report was not taken, with the reason (`no_matching_match`, `unknown_team`, `duplicate` and so on).
				 *
				 * @since 1.13.0
				 *
				 * @param array<string, mixed> $source The reporting source, without its secret.
				 * @param int                  $index  Its place in the report.
				 * @param string               $reason Why it was ignored.
				 * @param array<string, mixed> $raw    The event as sent.
				 */
				do_action( 'clanbite_match_report_ignored', Report_Sources::public_data( $source ), (int) $index, $result->get_error_code(), $raw );
				continue;
			}
			++$accepted;
			foreach ( $result as $warning ) {
				$warnings[] = array(
					'index'  => (int) $index,
					'reason' => $warning,
				);
			}
		}

		/**
		 * Fires after a report from a reporting source was processed.
		 *
		 * @since 1.13.0
		 *
		 * @param array<string, mixed> $source   The reporting source, without its secret.
		 * @param int                  $accepted Events taken.
		 * @param int                  $ignored  Events ignored.
		 */
		do_action( 'clanbite_match_report_received', Report_Sources::public_data( $source ), $accepted, count( $ignored ) );

		Report_Sources::log(
			$id,
			array(
				'accepted' => $accepted,
				'ignored'  => count( $ignored ),
				'reasons'  => array_values( array_unique( array_column( array_merge( $ignored, $warnings ), 'reason' ) ) ),
			)
		);

		return rest_ensure_response(
			array(
				'accepted' => $accepted,
				'ignored'  => $ignored,
				'warnings' => $warnings,
			)
		);
	}

	/**
	 * Whether a request proves it comes from the source.
	 *
	 * @param array<string, mixed> $source  Source.
	 * @param WP_REST_Request      $request Request.
	 * @param string               $body    Raw body.
	 * @return bool
	 */
	private static function authentic( array $source, WP_REST_Request $request, string $body ): bool {
		if ( 'token' === $source['auth'] ) {
			$token = (string) $request->get_header( 'x_clanbite_token' );
			if ( '' === $token && 1 === preg_match( '/^Bearer\s+(\S+)$/i', (string) $request->get_header( 'authorization' ), $found ) ) {
				$token = $found[1];
			}

			return '' !== $token && hash_equals( (string) $source['secret'], hash( 'sha256', $token ) );
		}
		$time      = (string) $request->get_header( 'x_clanbite_timestamp' );
		$signature = (string) $request->get_header( 'x_clanbite_signature' );
		$secret    = Report_Sources::signing_secret( $source );
		if ( '' === $secret || ! ctype_digit( $time ) || abs( time() - (int) $time ) > self::CLOCK_SKEW ) {
			return false;
		}

		return hash_equals( self::sign( $secret, (int) $source['id'], $time, $body ), $signature );
	}

	/**
	 * The signature a signing source sends in `X-Clanbite-Signature`.
	 *
	 * @param string $secret    The source's secret.
	 * @param int    $source_id Source ID.
	 * @param string $time      Unix time, as sent in `X-Clanbite-Timestamp`.
	 * @param string $body      Exact request body.
	 * @return string `sha256=` and 64 hex characters.
	 */
	public static function sign( string $secret, int $source_id, string $time, string $body ): string {
		return 'sha256=' . hash_hmac( 'sha256', $time . '.' . $source_id . '.' . $body, $secret );
	}

	/**
	 * Run the source's adapter.
	 *
	 * @param array<string, mixed> $source  Source.
	 * @param array<mixed>         $payload Decoded request.
	 * @return array<mixed>|WP_Error Events in Clanbite's format.
	 */
	private function translate( array $source, array $payload ) {
		$adapter = self::adapters()[ $source['adapter'] ] ?? null;
		if ( null === $adapter ) {
			return self::error( 'adapter_missing', __( 'The format this server uses is not available on the site.', 'clanbite' ), 422 );
		}
		if ( ! empty( $adapter['normalise'] ) ) {
			try {
				$events = call_user_func( $adapter['normalise'], $payload, Report_Sources::public_data( $source ) );
			} catch ( \Throwable $error ) {
				wp_trigger_error( __METHOD__, 'Match report adapter failed: ' . $error->getMessage(), E_USER_WARNING );
				return self::error( 'adapter_failed', __( 'The report could not be read.', 'clanbite' ), 422 );
			}

			return is_array( $events ) ? array_values( $events ) : self::error( 'adapter_failed', __( 'The report could not be read.', 'clanbite' ), 422 );
		}

		// One event on its own, or a list under `events` sharing the match named beside it.
		if ( ! isset( $payload['events'] ) ) {
			return array( $payload );
		}
		if ( ! is_array( $payload['events'] ) ) {
			return self::error( 'bad_events', __( 'The report has no list of events.', 'clanbite' ), 422 );
		}
		$shared = array_intersect_key( $payload, array_flip( array( 'match', 'home_team', 'away_team' ) ) );

		return array_values( array_map( static fn( $event ) => is_array( $event ) ? $event + $shared : array(), $payload['events'] ) );
	}

	/**
	 * Tie one event to the site and store it.
	 *
	 * @param array<string, mixed> $source   Source.
	 * @param array<string, mixed> $raw      Event.
	 * @param string               $external The sender's ID for it.
	 * @return string[]|WP_Error Warnings when stored.
	 */
	private function take( array $source, array $raw, string $external ) {
		if ( 1 !== preg_match( '/^[A-Za-z0-9._:-]{1,90}$/', $external ) ) {
			return self::error( 'id_required', __( 'Each event needs its own id.', 'clanbite' ), 400 );
		}
		$match_id = $this->find_match( $source, $raw );
		if ( $match_id < 1 ) {
			return self::error( 'no_matching_match', __( 'No match on this site fits this event.', 'clanbite' ), 404 );
		}
		$event = Match_Events::normalize( $match_id, $raw, false, (int) $source['id'] );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		$official = ! empty( $source['trusted'] ) && empty( $source['team_id'] );
		$stored   = Match_Events::add(
			$match_id,
			$event,
			array(
				'authority'   => $official ? Match_Events::AUTHORITY_OFFICIAL : Match_Events::AUTHORITY_PRIVATE,
				'source_id'   => (int) $source['id'],
				'external_id' => $external,
			)
		);

		return is_wp_error( $stored ) ? $stored : (array) $event['warnings'];
	}

	/**
	 * The match an event is about, if this source may report on it now.
	 *
	 * By `match` (its ID), or by `home_team` and `away_team` (IDs or slugs) when exactly one match fits.
	 *
	 * @param array<string, mixed> $source Source.
	 * @param array<string, mixed> $raw    Event.
	 * @return int Match ID, or 0.
	 */
	private function find_match( array $source, array $raw ): int {
		if ( isset( $raw['match'] ) ) {
			$match_id = ( is_int( $raw['match'] ) || ( is_string( $raw['match'] ) && ctype_digit( $raw['match'] ) ) ) ? (int) $raw['match'] : 0;

			return $match_id > 0 && self::may_report( $source, $match_id ) ? $match_id : 0;
		}
		$home = Match_Events::resolve_team( $raw['home_team'] ?? '', (int) $source['id'] );
		$away = Match_Events::resolve_team( $raw['away_team'] ?? '', (int) $source['id'] );
		if ( $home < 1 || $away < 1 ) {
			return 0;
		}
		$found = get_posts(
			array(
				'post_type'      => 'clanbite_match',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Authenticated reports only.
					array(
						'key'   => 'clanbite_match_home_team_id',
						'value' => $home,
					),
					array(
						'key'   => 'clanbite_match_away_team_id',
						'value' => $away,
					),
					array(
						'key'     => 'clanbite_match_status',
						'value'   => array( 'finished', 'cancelled' ),
						'compare' => 'NOT IN',
					),
				),
			)
		);
		$found = array_values( array_filter( array_map( 'intval', $found ), static fn( int $match_id ): bool => self::may_report( $source, $match_id ) ) );

		// Two that fit is not a tie to either.
		return 1 === count( $found ) ? $found[0] : 0;
	}

	/**
	 * Whether a source may report on a match now.
	 *
	 * @param array<string, mixed> $source Source.
	 * @param int                  $match_id  Match post ID.
	 * @return bool
	 */
	public static function may_report( array $source, int $match_id ): bool {
		$may = Match_Events::is_open( $match_id );
		if ( $may ) {
			$assigned = (int) get_post_meta( $match_id, Report_Sources::MATCH_META, true );
			$team     = (int) ( $source['team_id'] ?? 0 );
			// A match given to one server takes reports from no other.
			$may = $assigned > 0 ? $assigned === (int) $source['id'] : 'any' === $source['scope'];
			if ( $may && $team > 0 ) {
				$may = in_array( $team, Match_Events::sides( $match_id ), true );
			}
			if ( $may && 'live' !== get_post_meta( $match_id, 'clanbite_match_status', true ) ) {
				$starts = strtotime( (string) get_post_meta( $match_id, 'clanbite_match_scheduled_at', true ) . ' UTC' );
				// From an hour before the start to twelve hours after. Without a time, only an assigned server.
				$may = false === $starts ? $assigned > 0 : ( time() >= $starts - HOUR_IN_SECONDS && time() <= $starts + 12 * HOUR_IN_SECONDS );
			}
		}

		/**
		 * Filters whether a reporting source may report on a match now.
		 *
		 * @since 1.13.0
		 *
		 * @param bool                 $may    Whether it may.
		 * @param array<string, mixed> $source Source, without its secret.
		 * @param int                  $match_id  Match post ID.
		 */
		return (bool) apply_filters( 'clanbite_match_report_may_report', $may, Report_Sources::public_data( $source ), $match_id ) && Match_Events::is_open( $match_id );
	}

	/**
	 * Count a request in the current minute.
	 *
	 * @param string $key Counter.
	 * @return int Requests so far.
	 */
	public static function count( string $key ): int {
		$locked = clanbite_lock_acquire( $key, 1 );
		$state  = get_transient( $key );
		$state  = is_array( $state ) && $state['until'] > time() ? $state : array(
			'count' => 0,
			'until' => time() + MINUTE_IN_SECONDS,
		);
		++$state['count'];
		set_transient( $key, $state, max( 1, $state['until'] - time() ) );
		if ( $locked ) {
			clanbite_lock_release( $key );
		}

		return $state['count'];
	}

	/**
	 * Requests counted in the current minute.
	 *
	 * @param string $key Counter.
	 * @return int
	 */
	private static function counted( string $key ): int {
		$state = get_transient( $key );

		return is_array( $state ) && $state['until'] > time() ? (int) $state['count'] : 0;
	}

	/**
	 * Refuse an authenticated delivery, and note why for the site owner.
	 *
	 * @param int    $source  Source ID.
	 * @param string $code    Reason.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private function refuse( int $source, string $code, string $message, int $status ): WP_Error {
		Report_Sources::log(
			$source,
			array(
				'accepted' => 0,
				'ignored'  => 0,
				'reasons'  => array( $code ),
			)
		);

		return self::error( $code, $message, $status );
	}

	/**
	 * An error with an HTTP status.
	 *
	 * @param string $code    Reason.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
