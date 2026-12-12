<?php
/**
 * The sign-in, link and unlink routes.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Handles `?clanbite_steam=start|return|unlink` on the home address. Starting stores a one-time state in a transient and in a cookie
 * of the same browser; the return must carry both before Steam's answer is even checked.
 *
 * @since 1.15.0
 */
final class Flow {

	private const ARG    = 'clanbite_steam';
	private const COOKIE = 'clanbite_steam_state';

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'maybe_handle' ), 9 );
		add_action( 'login_form', array( self::class, 'login_button' ) );
		add_action( 'register_form', array( self::class, 'login_button' ) );
		add_filter( 'login_message', array( self::class, 'login_message' ) );
		add_filter( 'allowed_redirect_hosts', array( self::class, 'allow_steam_host' ) );
	}

	/**
	 * Address that starts a sign-in or link.
	 *
	 * @since 1.15.0
	 *
	 * @param string $intent      `login` or `link`.
	 * @param string $redirect_to Where to go afterwards (checked again when used).
	 * @return string
	 */
	public static function start_url( string $intent = 'login', string $redirect_to = '' ): string {
		$args = array( self::ARG => 'start' );
		if ( 'link' === $intent ) {
			$args['intent']   = 'link';
			$args['_wpnonce'] = wp_create_nonce( 'clanbite_steam_start' );
		}
		if ( '' !== $redirect_to ) {
			$args['redirect_to'] = $redirect_to;
		}

		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Address that unlinks the signed-in member's Steam account.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function unlink_url(): string {
		return add_query_arg(
			array(
				self::ARG  => 'unlink',
				'_wpnonce' => wp_create_nonce( 'clanbite_steam_unlink' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Route the request when it is ours.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function maybe_handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Each route checks its own nonce or state below.
		$route = isset( $_GET[ self::ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG ] ) ) : '';
		if ( '' === $route || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( 'start' === $route ) {
			self::start();
		} elseif ( 'return' === $route ) {
			self::finish();
		} elseif ( 'unlink' === $route ) {
			self::unlink();
		} elseif ( 'sync' === $route ) {
			self::sync_now();
		}
	}

	/**
	 * Send the visitor to Steam.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function start(): void {
		if ( ! \clanbite_steam_connected() || ! \clanbite_steam_setting( 'login_enabled', true ) ) {
			self::fail( 'disabled' );
		}
		if ( ! self::rate_ok() ) {
			self::fail( 'rate_limited' );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The nonce is checked just below for linking; signing in needs none (the state cookie binds it to this browser).
		$intent   = isset( $_GET['intent'] ) && 'link' === sanitize_key( wp_unslash( $_GET['intent'] ) ) ? 'link' : 'login';
		$redirect = isset( $_GET['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ), '' ) : '';
		// phpcs:enable
		if ( 'link' === $intent ) {
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'clanbite_steam_start' ) ) {
				self::fail( 'expired' );
			}
		}

		$token = wp_generate_password( 32, false );
		set_transient(
			'clanbite_steam_state_' . hash( 'sha256', $token ),
			array(
				'intent'   => $intent,
				'user_id'  => 'link' === $intent ? get_current_user_id() : 0,
				'redirect' => $redirect,
			),
			15 * MINUTE_IN_SECONDS
		);
		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$token,
				array(
					'expires'  => time() + 15 * MINUTE_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		self::go( OpenID::auth_url( self::return_to( $token ), home_url( '/' ) ) );
	}

	/**
	 * Steam sent the visitor back.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function finish(): void {
		if ( ! \clanbite_steam_connected() || ! \clanbite_steam_setting( 'login_enabled', true ) ) {
			self::fail( 'disabled' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The state token plus cookie take the nonce's place for this redirect.
		$token  = isset( $_GET['state'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_GET['state'] ) ) ) : '';
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) ) : '';
		$state  = '' !== $token ? get_transient( 'clanbite_steam_state_' . hash( 'sha256', $token ) ) : false;
		if ( '' !== $token ) {
			delete_transient( 'clanbite_steam_state_' . hash( 'sha256', $token ) );
		}
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN ? COOKIE_DOMAIN : '' );
		}
		if ( ! is_array( $state ) || '' === $cookie || ! hash_equals( $token, $cookie ) ) {
			self::fail( 'expired' );
		}

		$raw      = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed into openid.* values and checked by OpenID::verify().
		$steam_id = OpenID::verify( OpenID::parse_query( $raw ), self::return_to( $token ) );
		if ( is_wp_error( $steam_id ) ) {
			self::fail( 'failed' );
		}

		$redirect = (string) $state['redirect'];
		if ( 'link' === $state['intent'] ) {
			self::finish_link( (int) $state['user_id'], $steam_id );
		}
		self::finish_login( $steam_id, $redirect );
	}

	/**
	 * Link Steam to the member who asked.
	 *
	 * @param int    $user_id  Member who started the link.
	 * @param string $steam_id Verified Steam ID.
	 * @return void
	 */
	private static function finish_link( int $user_id, string $steam_id ): void {
		if ( $user_id < 1 || get_current_user_id() !== $user_id ) {
			self::fail( 'expired' );
		}
		$linked = Accounts::link( $user_id, $steam_id );
		if ( is_wp_error( $linked ) ) {
			self::go( add_query_arg( 'clanbite_steam_notice', 'error-already_linked', \clanbite_steam_settings_url() ) );
		}
		self::go( add_query_arg( 'clanbite_steam_notice', 'linked', \clanbite_steam_settings_url() ) );
	}

	/**
	 * Sign in the member who owns this Steam ID, or create one.
	 *
	 * @param string $steam_id Verified Steam ID.
	 * @param string $redirect Where the visitor wanted to go.
	 * @return void
	 */
	private static function finish_login( string $steam_id, string $redirect ): void {
		$user_id = \clanbite_steam_get_user_id( $steam_id );
		$created = false;
		if ( $user_id < 1 ) {
			if ( is_user_logged_in() ) {
				self::go( home_url( '/' ) );
			}
			if ( ! Accounts::registration_open() ) {
				self::fail( 'registration_closed' );
			}
			$summary = Api::player_summary( $steam_id );
			$user_id = Accounts::register_member( $steam_id, $summary );
			if ( is_wp_error( $user_id ) ) {
				self::fail( 'failed' );
			}
			$created = true;
		}

		$logged_in = Accounts::log_in( (int) $user_id );
		if ( is_wp_error( $logged_in ) ) {
			self::fail( 'blocked' );
		}
		if ( $created && ! empty( $summary['avatarfull'] ) ) {
			Avatar_Import::import( (int) $user_id, (string) $summary['avatarfull'] );
		}

		$user   = get_userdata( (int) $user_id );
		$target = '' !== $redirect ? $redirect : admin_url();
		// The same filter a password sign-in uses, so Clanbite's "after sign-in" setting and other plugins apply.
		/**
		 * WordPress's own filter for where a member goes after signing in; Clanbite's "after sign-in" setting hooks it.
		 *
		 * @param string            $target   Where to go.
		 * @param string            $redirect Where the visitor asked to go, if anywhere.
		 * @param \WP_User|\WP_Error $user     The member.
		 */
		$target = apply_filters( 'login_redirect', $target, $redirect, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
		self::go( $created && Accounts::needs_email( (int) $user_id ) ? \clanbite_steam_settings_url() : $target );
	}

	/**
	 * Address that asks for a refresh of the signed-in member's Steam data.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function sync_url(): string {
		return add_query_arg(
			array(
				self::ARG  => 'sync',
				'_wpnonce' => wp_create_nonce( 'clanbite_steam_sync' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Queue a refresh for the signed-in member (at most one every ten minutes).
	 *
	 * @return void
	 */
	private static function sync_now(): void {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified on the next line.
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'clanbite_steam_sync' ) || '' === \clanbite_steam_get_steam_id( get_current_user_id() ) ) {
			self::fail( 'expired' );
		}
		$user_id = get_current_user_id();
		$notice  = 'sync-wait';
		if ( time() - (int) get_user_meta( $user_id, 'clanbite_steam_sync_asked_at', true ) >= 10 * MINUTE_IN_SECONDS ) {
			update_user_meta( $user_id, 'clanbite_steam_sync_asked_at', time() );
			delete_user_meta( $user_id, 'clanbite_steam_next_try' );
			Sync::queue( $user_id, 0, true );
			$notice = 'sync-queued';
		}
		self::go( add_query_arg( 'clanbite_steam_notice', $notice, \clanbite_steam_settings_url() ) );
	}

	/**
	 * Unlink the signed-in member.
	 *
	 * @return void
	 */
	private static function unlink(): void {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified on the next line.
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'clanbite_steam_unlink' ) ) {
			self::fail( 'expired' );
		}
		Accounts::unlink( get_current_user_id() );
		self::go( add_query_arg( 'clanbite_steam_notice', 'unlinked', \clanbite_steam_settings_url() ) );
	}

	/**
	 * Leave for another address and stop.
	 *
	 * Fires `clanbite_steam_before_redirect` first so tests (and integrations that must clean up) can observe where the visitor is sent.
	 *
	 * @param string $url Where to go: Steam's address, or one on this site.
	 * @return never
	 */
	private static function go( string $url ): never {
		/**
		 * Fires just before the sign-in flow sends the visitor elsewhere.
		 *
		 * @since 1.15.0
		 *
		 * @param string $url Destination.
		 */
		do_action( 'clanbite_steam_before_redirect', $url );
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Destinations are this site or Steam's fixed address (an allowed redirect host).
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * The address Steam returns to.
	 *
	 * @param string $token One-time state.
	 * @return string
	 */
	private static function return_to( string $token ): string {
		return add_query_arg(
			array(
				self::ARG => 'return',
				'state'   => $token,
			),
			home_url( '/' )
		);
	}

	/**
	 * Show an error on the sign-in page.
	 *
	 * @param string $code Message code.
	 * @return never
	 */
	private static function fail( string $code ): never {
		self::go( add_query_arg( 'clanbite_steam_error', rawurlencode( $code ), wp_login_url() ) );
	}

	/**
	 * At most this many starts per visitor per hour (IPv6 visitors are counted per /64).
	 *
	 * @return bool
	 */
	private static function rate_ok(): bool {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		if ( false !== strpos( $ip, ':' ) && false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			if ( false !== $packed ) {
				$ip = bin2hex( substr( $packed, 0, 8 ) ) . '::/64';
			}
		}
		$key = 'clanbite_steam_rate_' . md5( $ip );
		$n   = (int) get_transient( $key );

		/**
		 * Filters how many times a visitor may start a Steam sign-in per hour.
		 *
		 * @since 1.15.0
		 *
		 * @param int $limit Starts per hour (default 30).
		 */
		if ( $n >= (int) apply_filters( 'clanbite_steam_rate_limit', 30 ) ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		return true;
	}

	/**
	 * The "Sign in with Steam" button on the login and registration forms.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function login_button(): void {
		if ( ! \clanbite_steam_connected() || ! \clanbite_steam_setting( 'login_enabled', true ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only carries the page the visitor wanted, checked again when used.
		$to = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		echo '<p class="clanbite-steam-login" style="margin:1em 0;"><a class="button button-secondary button-large" style="width:100%;text-align:center;" href="' . esc_url( self::start_url( 'login', $to ) ) . '">' . esc_html__( 'Sign in with Steam', 'clanbite' ) . '</a></p>';
	}

	/**
	 * Print a sign-in error above the login form.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $message Existing message.
	 * @return string
	 */
	public static function login_message( $message ): string {
		$message = is_string( $message ) ? $message : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A code to look up, not an action.
		$code = isset( $_GET['clanbite_steam_error'] ) ? sanitize_key( wp_unslash( $_GET['clanbite_steam_error'] ) ) : '';
		if ( '' === $code || ! array_key_exists( 'steam.error.' . $code, Messages::definitions() ) ) {
			return $message;
		}

		return $message . '<div id="login_error" class="notice notice-error"><p>' . esc_html( Messages::get( 'steam.error.' . $code ) ) . '</p></div>';
	}

	/**
	 * Steam is an allowed redirect host for the sign-in.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $hosts Allowed hosts.
	 * @return array<int, string>
	 */
	public static function allow_steam_host( $hosts ): array {
		$hosts   = is_array( $hosts ) ? $hosts : array();
		$hosts[] = 'steamcommunity.com';

		return $hosts;
	}
}
