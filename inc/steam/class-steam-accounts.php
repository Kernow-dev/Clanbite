<?php
/**
 * Linking, creating and signing in members through Steam.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Who a Steam ID belongs to. Accounts are matched by Steam ID only, never by name or email (Steam gives no email), so a person cannot take
 * over an account by choosing a similar name.
 *
 * @since 1.15.0
 */
final class Accounts {

	/**
	 * Placeholder address domain for members who registered through Steam and have not given an email yet.
	 */
	public const PLACEHOLDER_DOMAIN = 'steam.invalid';

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'pre_wp_mail', array( self::class, 'skip_placeholder_mail' ), 10, 2 );
		add_action( 'profile_update', array( self::class, 'email_changed' ), 10, 2 );
		add_action( 'template_redirect', array( self::class, 'maybe_require_email' ), 5 );
		add_action( 'deleted_user', array( self::class, 'forget' ) );
	}

	/**
	 * Link a Steam ID to a member.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $user_id  Member.
	 * @param string $steam_id 64-bit Steam ID.
	 * @return true|\WP_Error `already_linked` when the ID belongs to someone else.
	 */
	public static function link( int $user_id, string $steam_id ) {
		if ( $user_id < 1 || ! preg_match( '/^\d{17}$/', $steam_id ) ) {
			return new \WP_Error( 'clanbite_steam_bad_id', 'bad id' );
		}
		$owner = \clanbite_steam_get_user_id( $steam_id );
		if ( $owner > 0 && $owner !== $user_id ) {
			return new \WP_Error( 'already_linked', 'This Steam account belongs to another member.' );
		}
		$current = \clanbite_steam_get_steam_id( $user_id );
		if ( '' !== $current && $current !== $steam_id ) {
			return new \WP_Error( 'already_linked', 'This member already has another Steam account.' );
		}
		update_user_meta( $user_id, 'clanbite_steam_id', $steam_id );

		/**
		 * Fires when a member links a Steam account (also when one registers through Steam).
		 *
		 * @since 1.15.0
		 *
		 * @param int    $user_id  Member.
		 * @param string $steam_id 64-bit Steam ID.
		 */
		do_action( 'clanbite_steam_linked', $user_id, $steam_id );

		return true;
	}

	/**
	 * Unlink a member's Steam account and delete everything stored from it.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id Member.
	 * @return void
	 */
	public static function unlink( int $user_id ): void {
		$steam_id = \clanbite_steam_get_steam_id( $user_id );
		self::forget( $user_id );

		if ( '' !== $steam_id ) {
			/**
			 * Fires after a member's Steam account was unlinked and its stored data deleted.
			 *
			 * @since 1.15.0
			 *
			 * @param int    $user_id  Member.
			 * @param string $steam_id The Steam ID that was linked.
			 */
			do_action( 'clanbite_steam_unlinked', $user_id, $steam_id );
		}
	}

	/**
	 * Delete everything Clanbite stores about a member's Steam account.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id Member.
	 * @return void
	 */
	public static function forget( int $user_id ): void {
		Schema::forget_user( $user_id );
		foreach ( array( 'clanbite_steam_id', 'clanbite_steam_profile', 'clanbite_steam_needs_email', 'clanbite_steam_synced_at', 'clanbite_steam_privacy', 'clanbite_steam_presence_at', 'clanbite_steam_failures', 'clanbite_steam_next_try', 'clanbite_steam_ban_seen', 'clanbite_steam_hours_milestone', 'clanbite_steam_sync_asked_at', 'clanbite_steam_friend_users', 'clanbite_steam_points_refs' ) as $key ) {
			delete_user_meta( $user_id, $key );
		}
	}

	/**
	 * Whether registering through Steam is allowed on this site.
	 *
	 * @since 1.15.0
	 *
	 * @return bool
	 */
	public static function registration_open(): bool {
		$mode = (string) \clanbite_steam_setting( 'registration', 'WordPress' );
		$open = 'always' === $mode || ( 'never' !== $mode && (bool) get_option( 'users_can_register' ) );

		/**
		 * Filters whether a new visitor may create an account by signing in with Steam.
		 *
		 * @since 1.15.0
		 *
		 * @param bool $open Whether registration is open under the Steam setting.
		 */
		return (bool) apply_filters( 'clanbite_steam_registration_open', $open );
	}

	/**
	 * Create a member for a Steam ID.
	 *
	 * @since 1.15.0
	 *
	 * @param string                    $steam_id 64-bit Steam ID.
	 * @param array<string, mixed>|null $summary  Steam's profile summary, when it could be fetched.
	 * @return int|\WP_Error New user ID.
	 */
	public static function register_member( string $steam_id, ?array $summary ) {
		$persona  = is_array( $summary ) ? sanitize_user( (string) ( $summary['personaname'] ?? '' ), true ) : '';
		$username = '' !== $persona && strlen( $persona ) >= 3 ? substr( $persona, 0, 40 ) : 'steam-' . substr( $steam_id, -8 );
		$base     = $username;
		for ( $i = 2; username_exists( $username ); ++$i ) {
			$username = substr( $base, 0, 36 ) . $i;
		}

		$user_id = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_pass'    => wp_generate_password( 32 ),
				'user_email'   => 'steam-' . $steam_id . '@' . self::PLACEHOLDER_DOMAIN,
				'display_name' => '' !== $persona ? $persona : $username,
				'nickname'     => '' !== $persona ? $persona : $username,
				'role'         => (string) get_option( 'default_role', 'subscriber' ),
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		$linked = self::link( (int) $user_id, $steam_id );
		if ( is_wp_error( $linked ) ) {
			wp_delete_user( (int) $user_id );
			return $linked;
		}
		update_user_meta( (int) $user_id, 'clanbite_steam_needs_email', 1 );

		/**
		 * Fires after a member was created by signing in with Steam, before they are signed in.
		 *
		 * @since 1.15.0
		 *
		 * @param int                       $user_id  New member.
		 * @param string                    $steam_id 64-bit Steam ID.
		 * @param array<string, mixed>|null $summary  Steam's profile summary, when it could be fetched.
		 */
		do_action( 'clanbite_steam_registered', (int) $user_id, $steam_id, $summary );

		return (int) $user_id;
	}

	/**
	 * Sign a member in, the way a password sign-in would (so Points, Awards and memberships see a normal login).
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id Member.
	 * @return true|\WP_Error An error when another plugin refuses this member.
	 */
	public static function log_in( int $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new \WP_Error( 'clanbite_steam_no_user', 'no user' );
		}
		// Plugins that block members (bans, pending approval) answer here exactly as they do for a password sign-in.
		/**
		 * WordPress's own filter for refusing a member at sign-in, applied here exactly as for a password sign-in.
		 *
		 * @since 1.15.0
		 *
		 * @param \WP_User|\WP_Error $user     The member, or an error to refuse them.
		 * @param string              $password No password is involved with Steam, so this is empty.
		 */
		$checked = apply_filters( 'wp_authenticate_user', $user, '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, so blocking plugins apply.
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true );
		/**
		 * WordPress's own sign-in action, fired here so Points, Awards and memberships see a normal sign-in.
		 *
		 * @param string   $user_login Username.
		 * @param \WP_User $user       The member.
		 */
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core action, so login listeners run.

		return true;
	}

	/**
	 * Whether an address is the placeholder given to a member who registered through Steam.
	 *
	 * @since 1.15.0
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	public static function is_placeholder_email( string $email ): bool {
		return str_ends_with( strtolower( trim( $email ) ), '@' . self::PLACEHOLDER_DOMAIN );
	}

	/**
	 * Never send mail to a placeholder address.
	 *
	 * @since 1.15.0
	 *
	 * @param null|bool            $pre  Short-circuit value.
	 * @param array<string, mixed> $atts Mail arguments.
	 * @return null|bool
	 */
	public static function skip_placeholder_mail( $pre, $atts ) {
		if ( null !== $pre || ! is_array( $atts ) ) {
			return $pre;
		}
		$to = array_filter( array_map( 'trim', (array) ( $atts['to'] ?? array() ) ) );
		if ( array() === $to ) {
			return $pre;
		}
		foreach ( $to as $address ) {
			if ( ! self::is_placeholder_email( (string) $address ) ) {
				return $pre;
			}
		}

		return false;
	}

	/**
	 * A real email address clears the "please add an email" flag.
	 *
	 * @since 1.15.0
	 *
	 * @param int      $user_id  Member.
	 * @param \WP_User $old_data Data before the update.
	 * @return void
	 */
	public static function email_changed( $user_id, $old_data = null ): void {
		unset( $old_data );
		$user = get_userdata( (int) $user_id );
		if ( $user && ! self::is_placeholder_email( $user->user_email ) ) {
			delete_user_meta( (int) $user_id, 'clanbite_steam_needs_email' );
		}
	}

	/**
	 * Whether the member still needs to give a real email.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id Member.
	 * @return bool
	 */
	public static function needs_email( int $user_id ): bool {
		$user = get_userdata( $user_id );

		return $user && (bool) get_user_meta( $user_id, 'clanbite_steam_needs_email', true ) && self::is_placeholder_email( $user->user_email );
	}

	/**
	 * When the owner made the email step compulsory, send the member to it until it is done.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function maybe_require_email(): void {
		if ( ! \clanbite_steam_connected() || ! \clanbite_steam_setting( 'require_email', false ) || ! is_user_logged_in() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$user_id = get_current_user_id();
		if ( ! self::needs_email( $user_id ) ) {
			return;
		}
		$target = (string) wp_parse_url( \clanbite_steam_settings_url(), PHP_URL_PATH );
		$here   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$base   = (string) wp_parse_url( \clanbite_players_url( 'settings/' ), PHP_URL_PATH );
		if ( '' !== $base && 0 === strpos( $here, $base ) ) {
			return;
		}
		if ( '' !== $target ) {
			wp_safe_redirect( \clanbite_steam_settings_url() );
			exit;
		}
	}
}
