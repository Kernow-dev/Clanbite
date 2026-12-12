<?php
/**
 * Making, checking and using invite links.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Invites;

defined( 'ABSPATH' ) || exit;

use WP_Error;

/**
 * All the rules in one place. A link is a bearer token, so: codes are random (not guessable), every attempt is rate limited, a link works only
 * while the person who made it may still make links for that team or group, and a use is claimed with one atomic query so two people cannot
 * share a single-use link.
 *
 * @since 1.15.0
 */
final class Service {

	/**
	 * Characters in a code (no look-alikes: 0 o 1 l i).
	 */
	private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

	/**
	 * Length of a code.
	 */
	public const CODE_LENGTH = 12;

	/**
	 * The format a code must have before the database is asked about it.
	 *
	 * @since 1.15.0
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public static function valid_code_format( string $code ): bool {
		return 1 === preg_match( '/^[a-z0-9]{8,32}$/', $code );
	}

	/**
	 * A link by its code.
	 *
	 * @since 1.15.0
	 *
	 * @param string $code Code.
	 * @return object|null
	 */
	public static function get_by_code( string $code ): ?object {
		global $wpdb;
		$code = strtolower( trim( $code ) );
		if ( ! self::valid_code_format( $code ) ) {
			return null;
		}
		$table = esc_sql( Schema::links() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE code = %s", $code ) );

		return $row instanceof \stdClass ? $row : null;
	}

	/**
	 * A link by its ID.
	 *
	 * @since 1.15.0
	 *
	 * @param int $id Link ID.
	 * @return object|null
	 */
	public static function get( int $id ): ?object {
		global $wpdb;
		if ( $id < 1 ) {
			return null;
		}
		$table = esc_sql( Schema::links() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );

		return $row instanceof \stdClass ? $row : null;
	}

	/**
	 * Whether a link can be used right now: `ok`, `revoked`, `expired` or `used_up`.
	 *
	 * @since 1.15.0
	 *
	 * @param object $link Link row.
	 * @return string
	 */
	public static function state( object $link ): string {
		if ( ! empty( $link->revoked_at ) ) {
			return 'revoked';
		}
		if ( ! empty( $link->expires_at ) && strtotime( $link->expires_at . ' UTC' ) <= time() ) {
			return 'expired';
		}
		if ( null !== $link->max_uses && (int) $link->uses >= (int) $link->max_uses ) {
			return 'used_up';
		}

		return 'ok';
	}

	/**
	 * Make a link.
	 *
	 * @since 1.15.0
	 *
	 * @param string               $type       Target type.
	 * @param int                  $object_id  What people are invited to.
	 * @param int                  $creator_id Who makes it.
	 * @param array<string, mixed> $args       `expires`, `uses`, `note`.
	 * @return object|WP_Error
	 */
	public static function create( string $type, int $object_id, int $creator_id, array $args = array() ) {
		global $wpdb;
		$target = \clanbite_get_invite_target( $type );
		if ( ! $target || $object_id < 1 || $creator_id < 1 ) {
			return new WP_Error( 'clanbite_invite_target', __( 'You cannot invite people to that.', 'clanbite' ), array( 'status' => 400 ) );
		}
		if ( ! call_user_func( $target['can_create'], $object_id, $creator_id ) ) {
			return new WP_Error( 'clanbite_invite_forbidden', __( 'You cannot make invite links for this.', 'clanbite' ), array( 'status' => 403 ) );
		}
		if ( is_wp_error( call_user_func( $target['describe'], $object_id ) ) ) {
			return new WP_Error( 'clanbite_invite_target', __( 'You cannot invite people to that.', 'clanbite' ), array( 'status' => 404 ) );
		}

		$expiry  = \clanbite_invite_expiry_choices();
		$uses    = \clanbite_invite_use_choices();
		$expires = sanitize_key( (string) ( $args['expires'] ?? '7d' ) );
		$max     = isset( $args['uses'] ) ? (int) $args['uses'] : 0;
		if ( ! isset( $expiry[ $expires ] ) || ! array_key_exists( $max, $uses ) ) {
			return new WP_Error( 'clanbite_invite_choice', __( 'Choose how long the link lasts and how many people can use it.', 'clanbite' ), array( 'status' => 400 ) );
		}

		/**
		 * Filters how many working invite links one team or group may have at a time.
		 *
		 * @since 1.15.0
		 *
		 * @param int    $limit     Default 25.
		 * @param string $type      Target type.
		 * @param int    $object_id What people are invited to.
		 */
		$limit = (int) apply_filters( 'clanbite_invite_max_active_links', 25, $type, $object_id );
		if ( count( self::active_links( $type, $object_id ) ) >= $limit ) {
			return new WP_Error( 'clanbite_invite_limit', __( 'There are too many working invite links. Remove one first.', 'clanbite' ), array( 'status' => 409 ) );
		}

		$seconds = (int) $expiry[ $expires ]['seconds'];
		$table   = Schema::links();
		$now     = gmdate( 'Y-m-d H:i:s' );
		$link_id = 0;
		for ( $attempt = 0; $attempt < 5 && $link_id < 1; $attempt++ ) {
			$code = self::new_code();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
			$ok = $wpdb->insert(
				$table,
				array(
					'code'        => $code,
					'target_type' => sanitize_key( $type ),
					'object_id'   => $object_id,
					'creator_id'  => $creator_id,
					'note'        => mb_substr( sanitize_text_field( (string) ( $args['note'] ?? '' ) ), 0, 120 ),
					'created_at'  => $now,
					'expires_at'  => $seconds > 0 ? gmdate( 'Y-m-d H:i:s', time() + $seconds ) : null,
					'max_uses'    => $max > 0 ? $max : null,
					'uses'        => 0,
				),
				array( '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%d', '%d' )
			);
			if ( $ok ) {
				$link_id = (int) $wpdb->insert_id;
			}
		}
		$link = self::get( $link_id );
		if ( ! $link ) {
			return new WP_Error( 'clanbite_invite_db', __( 'The invite link could not be made.', 'clanbite' ), array( 'status' => 500 ) );
		}

		/**
		 * Fires after an invite link was made.
		 *
		 * @since 1.15.0
		 *
		 * @param object $link Link row (`id`, `code`, `target_type`, `object_id`, `creator_id`, `expires_at`, `max_uses`).
		 */
		do_action( 'clanbite_invite_link_created', $link );

		return $link;
	}

	/**
	 * A random code that cannot be guessed (31 characters to the power of 12).
	 *
	 * @return string
	 */
	private static function new_code(): string {
		$code = '';
		$max  = strlen( self::ALPHABET ) - 1;
		for ( $i = 0; $i < self::CODE_LENGTH; $i++ ) {
			$code .= self::ALPHABET[ random_int( 0, $max ) ];
		}

		return $code;
	}

	/**
	 * Links that still work, for one team or group.
	 *
	 * @since 1.15.0
	 *
	 * @param string $type      Target type.
	 * @param int    $object_id What people are invited to.
	 * @return array<int, object>
	 */
	public static function active_links( string $type, int $object_id ): array {
		return array_values( array_filter( self::links_for( $type, $object_id ), static fn( object $l ): bool => 'ok' === self::state( $l ) ) );
	}

	/**
	 * Every link made for one team or group, newest first.
	 *
	 * @since 1.15.0
	 *
	 * @param string $type      Target type.
	 * @param int    $object_id What people are invited to.
	 * @return array<int, object>
	 */
	public static function links_for( string $type, int $object_id ): array {
		global $wpdb;
		$table = esc_sql( Schema::links() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE target_type = %s AND object_id = %d ORDER BY id DESC LIMIT 200", sanitize_key( $type ), $object_id ) );

		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_object' ) ) : array();
	}

	/**
	 * The people who joined a team or group through links, newest first.
	 *
	 * @since 1.15.0
	 *
	 * @param string $type      Target type.
	 * @param int    $object_id What they joined.
	 * @param int    $limit     How many.
	 * @return array<int, object> Rows with `invitee_id`, `inviter_id`, `link_id`, `joined_at`.
	 */
	public static function joins_for( string $type, int $object_id, int $limit = 50 ): array {
		global $wpdb;
		$table = esc_sql( Schema::joins() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE target_type = %s AND object_id = %d ORDER BY id DESC LIMIT %d", sanitize_key( $type ), $object_id, max( 1, min( 200, $limit ) ) ) );

		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_object' ) ) : array();
	}

	/**
	 * Who invited a person into something.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $user_id   The person who joined.
	 * @param string $type      Target type (empty: any).
	 * @param int    $object_id What they joined (0: any).
	 * @return int
	 */
	public static function inviter_of( int $user_id, string $type = '', int $object_id = 0 ): int {
		global $wpdb;
		$table      = esc_sql( Schema::joins() );
		$conditions = array( 'invitee_id = %d' );
		$args       = array( $user_id );
		if ( '' !== $type ) {
			$conditions[] = 'target_type = %s';
			$args[]       = sanitize_key( $type );
		}
		if ( $object_id > 0 ) {
			$conditions[] = 'object_id = %d';
			$args[]       = $object_id;
		}
		$where = implode( ' AND ', $conditions );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table; the WHERE holds placeholders only.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT inviter_id FROM {$table} WHERE {$where} ORDER BY id ASC LIMIT 1", $args ) );
	}

	/**
	 * How many people joined through a person's links.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $inviter_id The person who made the links.
	 * @param string $type       Target type (empty: all).
	 * @return int
	 */
	public static function count_invited( int $inviter_id, string $type = '' ): int {
		global $wpdb;
		$table      = esc_sql( Schema::joins() );
		$conditions = array( 'inviter_id = %d' );
		$args       = array( $inviter_id );
		if ( '' !== $type ) {
			$conditions[] = 'target_type = %s';
			$args[]       = sanitize_key( $type );
		}
		$where = implode( ' AND ', $conditions );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table; the WHERE holds placeholders only.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $args ) );
	}

	/**
	 * Take a link away (it stops working at once; the record of who joined stays).
	 *
	 * @since 1.15.0
	 *
	 * @param int $link_id Link ID.
	 * @param int $user_id Person revoking (the one who made it, or anyone who may make links for that thing).
	 * @return true|WP_Error
	 */
	public static function revoke( int $link_id, int $user_id ) {
		global $wpdb;
		$link   = self::get( $link_id );
		$target = $link ? \clanbite_get_invite_target( (string) $link->target_type ) : null;
		if ( ! $link || ! $target ) {
			return new WP_Error( 'clanbite_invite_gone', __( 'That invite link was not found.', 'clanbite' ), array( 'status' => 404 ) );
		}
		if ( (int) $link->creator_id !== $user_id && ! call_user_func( $target['can_create'], (int) $link->object_id, $user_id ) ) {
			return new WP_Error( 'clanbite_invite_forbidden', __( 'You cannot remove this invite link.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$table = esc_sql( Schema::links() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET revoked_at = %s WHERE id = %d AND revoked_at IS NULL", gmdate( 'Y-m-d H:i:s' ), $link_id ) );

		/**
		 * Fires after an invite link was taken away.
		 *
		 * @since 1.15.0
		 *
		 * @param object $link Link row.
		 * @param int    $user_id Person who removed it.
		 */
		do_action( 'clanbite_invite_link_revoked', $link, $user_id );

		return true;
	}

	/**
	 * Count one attempt and say whether it may go ahead (`$bucket` and `$key` choose who is counted).
	 *
	 * @since 1.15.0
	 *
	 * @param string $bucket What is being limited.
	 * @param string $key    Who (a user ID or an address).
	 * @param int    $limit  Attempts allowed per window.
	 * @return bool
	 */
	public static function allow_attempt( string $bucket, string $key, int $limit ): bool {
		$name  = 'clanbite_invite_rl_' . $bucket . '_' . substr( md5( $key ), 0, 16 );
		$count = (int) get_transient( $name );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $name, $count + 1, 10 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * The visitor's address for rate limiting (never a forwarded header: those can be forged). An IPv6 visitor is counted by their /64.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function visitor_key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated with filter_var below.
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return 'unknown';
		}
		if ( false !== strpos( $ip, ':' ) ) {
			$packed = inet_pton( $ip );
			if ( false !== $packed ) {
				return bin2hex( substr( $packed, 0, 8 ) );
			}
		}

		return $ip;
	}

	/**
	 * Use a link: add the person to what it invites to, and remember who invited them.
	 *
	 * @since 1.15.0
	 *
	 * @param string $code    The link's code.
	 * @param int    $user_id The person joining.
	 * @return array{url: string, name: string, type: string, object_id: int}|WP_Error Where to send them, or why not.
	 */
	public static function redeem( string $code, int $user_id ) {
		global $wpdb;
		if ( $user_id < 1 ) {
			return new WP_Error( 'clanbite_invite_login', __( 'Sign in to accept this invitation.', 'clanbite' ), array( 'status' => 401 ) );
		}
		/**
		 * Filters how many invitations one person may try to accept in ten minutes.
		 *
		 * @since 1.15.0
		 *
		 * @param int $limit Default 15.
		 */
		if ( ! self::allow_attempt( 'redeem', (string) $user_id, (int) apply_filters( 'clanbite_invite_redeem_rate_limit', 15 ) ) ) {
			return new WP_Error( 'clanbite_invite_rate', __( 'Too many tries. Please wait a few minutes.', 'clanbite' ), array( 'status' => 429 ) );
		}

		$link   = self::get_by_code( $code );
		$target = $link ? \clanbite_get_invite_target( (string) $link->target_type ) : null;
		if ( ! $link || ! $target ) {
			return self::invalid();
		}
		$state = self::state( $link );
		if ( 'ok' !== $state ) {
			return self::unusable( $state );
		}
		$object_id = (int) $link->object_id;
		// The person who made the link must still be allowed to: a captain who was removed takes their links with them.
		if ( ! call_user_func( $target['can_create'], $object_id, (int) $link->creator_id ) ) {
			return self::invalid();
		}
		$about = call_user_func( $target['describe'], $object_id );
		if ( is_wp_error( $about ) ) {
			return self::invalid();
		}
		if ( call_user_func( $target['is_member'], $object_id, $user_id ) ) {
			return new WP_Error(
				'clanbite_invite_member',
				__( 'You are already in.', 'clanbite' ),
				array(
					'status' => 409,
					'url'    => (string) ( $about['url'] ?? '' ),
				)
			);
		}
		$allowed = call_user_func( $target['can_join'], $object_id, $user_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		// Claim a use. One query decides, so two people cannot both take the last use of a link.
		$table = esc_sql( Schema::links() );
		$now   = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET uses = uses + 1 WHERE id = %d AND revoked_at IS NULL AND ( expires_at IS NULL OR expires_at > %s ) AND ( max_uses IS NULL OR uses < max_uses )", (int) $link->id, $now ) );
		if ( 1 !== (int) $claimed ) {
			$fresh = self::get( (int) $link->id );

			return self::unusable( $fresh ? self::state( $fresh ) : 'revoked' );
		}

		$joined = call_user_func( $target['join'], $object_id, $user_id, $link );
		if ( is_wp_error( $joined ) ) {
			// Give the use back: nobody joined.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET uses = uses - 1 WHERE id = %d AND uses > 0", (int) $link->id ) );

			return $joined;
		}

		// One record per person and team or group: someone who leaves and comes back through another link is not counted a second time.
		$joins = esc_sql( Schema::joins() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$new = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$joins} ( link_id, target_type, object_id, invitee_id, inviter_id, joined_at ) VALUES ( %d, %s, %d, %d, %d, %s )", (int) $link->id, (string) $link->target_type, $object_id, $user_id, (int) $link->creator_id, $now ) );
		if ( 1 === (int) $new ) {
			/**
			 * Fires when someone joined through an invite link, once per person and team or group. Points and Awards listen to it.
			 *
			 * @since 1.15.0
			 *
			 * @param int    $link_id     The link they used.
			 * @param int    $invitee_id  The person who joined.
			 * @param int    $inviter_id  The person who made the link.
			 * @param string $target_type What they joined (`team`, `group`).
			 * @param int    $object_id   The team or group.
			 */
			do_action( 'clanbite_invite_accepted', (int) $link->id, $user_id, (int) $link->creator_id, (string) $link->target_type, $object_id );
		}

		return array(
			'url'       => (string) ( $about['url'] ?? '' ),
			'name'      => (string) ( $about['name'] ?? '' ),
			'type'      => (string) $link->target_type,
			'object_id' => $object_id,
		);
	}

	/**
	 * The answer for a link that does not exist or cannot be trusted: it does not say which.
	 *
	 * @return WP_Error
	 */
	private static function invalid(): WP_Error {
		return new WP_Error( 'clanbite_invite_invalid', __( 'This invite is not valid.', 'clanbite' ), array( 'status' => 404 ) );
	}

	/**
	 * The answer for a link that exists but cannot be used now.
	 *
	 * @param string $state `revoked`, `expired` or `used_up`.
	 * @return WP_Error
	 */
	private static function unusable( string $state ): WP_Error {
		if ( 'expired' === $state ) {
			return new WP_Error( 'clanbite_invite_expired', __( 'This invite has expired.', 'clanbite' ), array( 'status' => 410 ) );
		}
		if ( 'used_up' === $state ) {
			return new WP_Error( 'clanbite_invite_used', __( 'This invite has already been used.', 'clanbite' ), array( 'status' => 410 ) );
		}

		return self::invalid();
	}
}
