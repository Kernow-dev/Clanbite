<?php
/**
 * The servers and bots a site owner has allowed to report matches.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use WP_Error;

/**
 * Reporting sources, kept in one option. Each has a secret shown once:
 * - `signature` sources sign every request (HMAC-SHA256). The secret is stored encrypted, so the signature can be checked.
 * - `token` sources send the secret itself, for software that can only add a fixed header. Only its hash is stored.
 *
 * The whole listener is off until the site owner turns it on ({@see Report_Sources::listener_enabled()}).
 *
 * @since 1.13.0
 */
final class Report_Sources {

	public const OPTION = 'clanbite_match_report_sources';

	/**
	 * Match meta: the source an organiser assigned to a match.
	 */
	public const MATCH_META = 'clanbite_match_report_source';

	private const LOG_SIZE = 20;

	/**
	 * Whether the site owner has turned the webhook listener on. Off by default.
	 *
	 * @return bool
	 */
	public static function listener_enabled(): bool {
		$settings = get_option( 'clanbite_matches_settings', array() );

		/**
		 * Filters whether the match report webhook listens.
		 *
		 * @since 1.13.0
		 *
		 * @param bool $enabled The Matches setting, false unless the owner ticked it.
		 */
		return (bool) apply_filters( 'clanbite_match_report_listener_enabled', is_array( $settings ) && ! empty( $settings['report_listener'] ) );
	}

	/**
	 * Whether team managers may add reporting servers of their own. Off by default, and only while the listener is on.
	 *
	 * @return bool
	 */
	public static function teams_may_add(): bool {
		$settings = get_option( 'clanbite_matches_settings', array() );

		/**
		 * Filters whether team managers may add their own reporting servers.
		 *
		 * @param bool $enabled The Matches setting, false unless the owner ticked it (and the listener is on).
		 */
		return self::listener_enabled() && (bool) apply_filters( 'clanbite_match_team_report_sources_enabled', is_array( $settings ) && ! empty( $settings['team_report_sources'] ) );
	}

	/**
	 * The sources that belong to one team.
	 *
	 * @param int $team_id Team post ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_team( int $team_id ): array {
		return array_filter( self::all(), static fn( array $source ): bool => (int) ( $source['team_id'] ?? 0 ) === $team_id && $team_id > 0 );
	}

	/**
	 * Remove every source of a team, when the team is deleted.
	 *
	 * @param int $team_id Team post ID.
	 * @return void
	 */
	public static function delete_for_team( int $team_id ): void {
		foreach ( array_keys( self::for_team( $team_id ) ) as $id ) {
			self::delete( (int) $id );
		}
	}

	/**
	 * Every source, secrets included. Never send this to a browser; use {@see Report_Sources::public_data()}.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );

		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * One source.
	 *
	 * @param int $id Source ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * The team a source belongs to.
	 *
	 * @param int $id Source ID.
	 * @return int Team ID, or 0 for a site source or none.
	 */
	public static function team_of( int $id ): int {
		return $id > 0 ? (int) ( self::get( $id )['team_id'] ?? 0 ) : 0;
	}

	/**
	 * A source as the admin screen may see it.
	 *
	 * @param array<string, mixed> $source Source.
	 * @return array<string, mixed>
	 */
	public static function public_data( array $source ): array {
		unset( $source['secret'] );
		$source['url'] = rest_url( 'clanbite/v1/match-reports/' . $source['id'] );

		return $source;
	}

	/**
	 * Add a source.
	 *
	 * @param array<string, mixed> $input `name`, `auth`, `adapter`, `trusted`, `scope`, `team_id`.
	 * @return array{source: array<string, mixed>, secret: string}|WP_Error The secret is only ever returned here and by rotate.
	 */
	public static function create( array $input ) {
		$fields = self::clean( $input, array() );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$secret = wp_generate_password( 48, false );

		return self::change(
			static function ( array $all ) use ( $fields, $secret ) {
				if ( count( $all ) >= 50 ) {
					return new WP_Error( 'too_many', __( 'That is as many reporting servers as a site can have.', 'clanbite' ), array( 'status' => 409 ) );
				}
				// Random, so a deleted source's number is not handed to a new one that old matches or events would then point at.
				do {
					$id = wp_rand( 100000, 999999999 );
				} while ( isset( $all[ $id ] ) );
				$all[ $id ] = array(
					'id'        => $id,
					'enabled'   => true,
					'secret'    => self::protect( $secret, $fields['auth'] ),
					'created'   => time(),
					'last_seen' => 0,
					'log'       => array(),
				) + $fields;

				return array(
					$all,
					array(
						'source' => self::public_data( $all[ $id ] ),
						'secret' => $secret,
					),
				);
			}
		);
	}

	/**
	 * Change a source's settings. The way it authenticates is fixed: rotate or recreate instead.
	 *
	 * @param int                  $id    Source ID.
	 * @param array<string, mixed> $input Fields to change, including `enabled`.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function update( int $id, array $input ) {
		return self::change(
			static function ( array $all ) use ( $id, $input ) {
				if ( ! isset( $all[ $id ] ) ) {
					return self::missing();
				}
				unset( $input['auth'] );
				$fields = self::clean( $input, $all[ $id ] );
				if ( is_wp_error( $fields ) ) {
					return $fields;
				}
				$all[ $id ] = array_merge( $all[ $id ], $fields );
				if ( array_key_exists( 'enabled', $input ) ) {
					$all[ $id ]['enabled'] = rest_sanitize_boolean( $input['enabled'] );
				}

				return array( $all, self::public_data( $all[ $id ] ) );
			}
		);
	}

	/**
	 * Replace a source's secret; the old one stops working at once.
	 *
	 * @param int $id Source ID.
	 * @return array{source: array<string, mixed>, secret: string}|WP_Error
	 */
	public static function rotate( int $id ) {
		$secret = wp_generate_password( 48, false );

		return self::change(
			static function ( array $all ) use ( $id, $secret ) {
				if ( ! isset( $all[ $id ] ) ) {
					return self::missing();
				}
				$all[ $id ]['secret'] = self::protect( $secret, $all[ $id ]['auth'] );

				return array(
					$all,
					array(
						'source' => self::public_data( $all[ $id ] ),
						'secret' => $secret,
					),
				);
			}
		);
	}

	/**
	 * Remove a source. Its events stay.
	 *
	 * @param int $id Source ID.
	 * @return true|WP_Error
	 */
	public static function delete( int $id ) {
		return self::change(
			static function ( array $all ) use ( $id ) {
				if ( ! isset( $all[ $id ] ) ) {
					return self::missing();
				}
				unset( $all[ $id ] );

				return array( $all, true );
			}
		);
	}

	/**
	 * Keep a short note of a delivery, so a bot's author can see what happened. Never the request itself.
	 *
	 * @param int                  $id    Source ID.
	 * @param array<string, mixed> $entry Summary.
	 * @return void
	 */
	public static function log( int $id, array $entry ): void {
		self::change(
			static function ( array $all ) use ( $id, $entry ) {
				if ( ! isset( $all[ $id ] ) ) {
					return self::missing();
				}
				$log                     = (array) $all[ $id ]['log'];
				$entry['time']           = time();
				$all[ $id ]['last_seen'] = $entry['time'];
				array_unshift( $log, $entry );
				$all[ $id ]['log'] = array_slice( $log, 0, self::LOG_SIZE );

				return array( $all, true );
			}
		);
	}

	/**
	 * The plain secret of a signature source.
	 *
	 * @param array<string, mixed> $source Source.
	 * @return string Empty if it cannot be read (the site's security keys changed): rotate it.
	 */
	public static function signing_secret( array $source ): string {
		$stored = base64_decode( (string) $source['secret'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading encrypted bytes.
		if ( false === $stored || strlen( $stored ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open( substr( $stored, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $stored, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );

		return false === $plain ? '' : $plain;
	}

	/**
	 * How a secret is stored.
	 *
	 * @param string $secret Secret.
	 * @param string $auth   `signature` or `token`.
	 * @return string
	 */
	private static function protect( string $secret, string $auth ): string {
		if ( 'token' === $auth ) {
			return hash( 'sha256', $secret );
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return base64_encode( $nonce . sodium_crypto_secretbox( $secret, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storing encrypted bytes.
	}

	/**
	 * Encryption key, from the site's secret keys (which are not in the database).
	 *
	 * @return string 32 bytes.
	 */
	private static function key(): string {
		return hash( 'sha256', 'clanbite-match-reports|' . wp_salt( 'auth' ), true );
	}

	/**
	 * Validate a source's settings.
	 *
	 * @param array<string, mixed> $input    New values.
	 * @param array<string, mixed> $existing Current values.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function clean( array $input, array $existing ) {
		$value = static fn( string $key, $fallback ) => array_key_exists( $key, $input ) ? $input[ $key ] : ( $existing[ $key ] ?? $fallback );
		$name  = mb_substr( sanitize_text_field( (string) $value( 'name', '' ) ), 0, 80 );
		if ( '' === $name ) {
			return new WP_Error( 'name_required', __( 'Give the server a name.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$team = absint( $value( 'team_id', 0 ) );
		if ( $team > 0 && 'clanbite_team' !== get_post_type( $team ) ) {
			return new WP_Error( 'unknown_team', __( 'That team does not exist.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$adapter = sanitize_key( (string) $value( 'adapter', 'clanbite' ) );
		$adapter = '' === $adapter ? 'clanbite' : $adapter;
		// Only a newly chosen format is checked, so a source whose add-on is switched off can still be edited.
		if ( array_key_exists( 'adapter', $input ) && ! isset( Report_Webhook::adapters()[ $adapter ] ) ) {
			return new WP_Error( 'unknown_adapter', __( 'That format is not available.', 'clanbite' ), array( 'status' => 400 ) );
		}

		return array(
			'name'    => $name,
			'auth'    => 'token' === $value( 'auth', 'signature' ) ? 'token' : 'signature',
			'adapter' => $adapter,
			// A team's own server is never trusted: that team controls what it says.
			'trusted' => 0 === $team && rest_sanitize_boolean( $value( 'trusted', false ) ),
			'scope'   => 'any' === $value( 'scope', 'assigned' ) ? 'any' : 'assigned',
			'team_id' => $team,
		);
	}

	/**
	 * Read, change and save the sources one request at a time.
	 *
	 * @param callable $work Gets all sources; returns `array( $all, $result )` or a WP_Error.
	 * @return mixed
	 */
	private static function change( callable $work ) {
		global $wpdb;

		$lock = 'cb_sources_' . substr( md5( $wpdb->prefix ), 0, 8 );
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
	 * The error for a source that does not exist.
	 *
	 * @return WP_Error
	 */
	private static function missing(): WP_Error {
		return new WP_Error( 'not_found', __( 'That reporting server does not exist.', 'clanbite' ), array( 'status' => 404 ) );
	}
}
