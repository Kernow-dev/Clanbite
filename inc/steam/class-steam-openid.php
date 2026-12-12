<?php
/**
 * Steam's OpenID 2.0 sign-in: building the request and checking the answer.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Sign in through Steam needs no API key: the visitor goes to Steam, Steam sends them back with a signed assertion, and the site asks Steam
 * to confirm it. Nothing is trusted until Steam answers `is_valid:true` for that exact request, and a response can be used once.
 *
 * @since 1.15.0
 */
final class OpenID {

	/**
	 * Steam's OpenID endpoint.
	 */
	public const ENDPOINT = 'https://steamcommunity.com/openid/login';

	private const NS = 'http://specs.openid.net/auth/2.0';

	/**
	 * Where the visitor is sent to sign in.
	 *
	 * @since 1.15.0
	 *
	 * @param string $return_to Address Steam sends the visitor back to.
	 * @param string $realm     The site (a prefix of `$return_to`).
	 * @return string
	 */
	public static function auth_url( string $return_to, string $realm ): string {
		return self::ENDPOINT . '?' . http_build_query(
			array(
				'openid.ns'         => self::NS,
				'openid.mode'       => 'checkid_setup',
				'openid.return_to'  => $return_to,
				'openid.realm'      => $realm,
				'openid.identity'   => self::NS . '/identifier_select',
				'openid.claimed_id' => self::NS . '/identifier_select',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Read a raw query string keeping the dots in names (PHP's `$_GET` turns `openid.mode` into `openid_mode`).
	 *
	 * @since 1.15.0
	 *
	 * @param string $query Raw query string.
	 * @return array<string, string>
	 */
	public static function parse_query( string $query ): array {
		$out = array();
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair || false === strpos( $pair, '=' ) ) {
				continue;
			}
			list( $key, $value ) = explode( '=', $pair, 2 );
			$key                 = rawurldecode( str_replace( '+', ' ', $key ) );
			if ( 0 === strpos( $key, 'openid.' ) ) {
				$out[ $key ] = rawurldecode( str_replace( '+', ' ', $value ) );
			}
		}

		return $out;
	}

	/**
	 * Check Steam's answer and return the Steam ID it vouches for.
	 *
	 * @since 1.15.0
	 *
	 * @param array<string, string> $params             The `openid.*` parameters of the return request.
	 * @param string                $expected_return_to The return address this site asked Steam to use.
	 * @return string|\WP_Error The 17-digit Steam ID, or an error.
	 */
	public static function verify( array $params, string $expected_return_to ) {
		$bad = static fn( string $why ) => new \WP_Error( 'clanbite_steam_openid', $why );

		if ( ( $params['openid.mode'] ?? '' ) !== 'id_res' || ( $params['openid.ns'] ?? '' ) !== self::NS ) {
			return $bad( 'not an assertion' );
		}
		if ( ( $params['openid.op_endpoint'] ?? '' ) !== self::ENDPOINT ) {
			return $bad( 'wrong provider' );
		}
		if ( ( $params['openid.return_to'] ?? '' ) !== $expected_return_to ) {
			return $bad( 'return address differs' );
		}
		$claimed = (string) ( $params['openid.claimed_id'] ?? '' );
		if ( ! preg_match( '#^https://steamcommunity\.com/openid/id/(\d{17})$#', $claimed, $m ) || ( $params['openid.identity'] ?? '' ) !== $claimed ) {
			return $bad( 'bad identity' );
		}
		// Everything that matters must be covered by Steam's signature.
		$signed = array_map( 'trim', explode( ',', (string) ( $params['openid.signed'] ?? '' ) ) );
		foreach ( array( 'op_endpoint', 'claimed_id', 'identity', 'return_to', 'response_nonce' ) as $needed ) {
			if ( ! in_array( $needed, $signed, true ) ) {
				return $bad( 'unsigned field ' . $needed );
			}
		}
		if ( empty( $params['openid.sig'] ) || empty( $params['openid.assoc_handle'] ) ) {
			return $bad( 'no signature' );
		}

		// A response is good for one use, shortly after it was made.
		$nonce = (string) ( $params['openid.response_nonce'] ?? '' );
		if ( ! preg_match( '/^(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ)[\x21-\x7e]{0,60}$/', $nonce, $t ) ) {
			return $bad( 'bad nonce' );
		}
		$when = strtotime( $t[1] );
		if ( false === $when || abs( time() - $when ) > 600 ) {
			return $bad( 'stale' );
		}
		$key = 'clanbite_steam_nonce_' . md5( $nonce );
		if ( false !== get_transient( $key ) ) {
			return $bad( 'replayed' );
		}
		set_transient( $key, 1, 15 * MINUTE_IN_SECONDS );

		// Steam has the final say: it checks its own signature.
		$body = array();
		foreach ( $params as $name => $value ) {
			if ( 0 === strpos( $name, 'openid.' ) ) {
				$body[ $name ] = $value;
			}
		}
		$body['openid.mode'] = 'check_authentication';
		$response            = wp_safe_remote_post(
			self::ENDPOINT,
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => 4096,
				'body'                => $body,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $bad( 'Steam did not answer' );
		}
		if ( ! preg_match( '/^is_valid\s*:\s*true\s*$/mi', (string) wp_remote_retrieve_body( $response ) ) ) {
			return $bad( 'Steam says no' );
		}

		return $m[1];
	}
}
