<?php
/**
 * Creating, listing and handling reports.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Reports;

defined( 'ABSPATH' ) || exit;

use WP_Error;

/**
 * All the rules in one place. A target (see `clanbite_register_report_target()`) supplies how its content is described, who may report
 * it and who handles reports about it; this class applies those rules the same way for every kind of content, so a report about a
 * team, a feed post or a forum reply is created, queued, answered and logged identically.
 *
 * @since 1.15.0
 */
final class Service {

	public const PENDING  = 'pending';
	public const IGNORED  = 'ignored';
	public const RESOLVED = 'resolved';

	/**
	 * Whether the person manages the whole site's reports (sees and handles every one).
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id Person.
	 * @return bool
	 */
	public static function manages_all( int $user_id ): bool {
		/**
		 * Filters whether a person handles every report on the site, whatever it is about. Default: administrators.
		 *
		 * @since 1.15.0
		 *
		 * @param bool $manages Whether the person manages all reports.
		 * @param int  $user_id Person.
		 */
		return $user_id > 0 && (bool) apply_filters( 'clanbite_reports_manages_all', user_can( $user_id, 'manage_options' ), $user_id );
	}

	/**
	 * Which context IDs the person moderates, per target type (`true` when they handle every report of that type; empty
	 * for site managers, who see all).
	 *
	 * @param int $user_id Person.
	 * @return array<string, int[]|true>
	 */
	private static function scopes( int $user_id ): array {
		$out       = array();
		$community = \clanbite_reports_community_moderation_enabled();
		foreach ( \clanbite_get_report_targets() as $type => $target ) {
			// A group's or team's own managers only moderate while the site owner has allowed it.
			if ( ! empty( $target['community'] ) && ! $community ) {
				continue;
			}
			if ( is_callable( $target['scope'] ) ) {
				$scope = call_user_func( $target['scope'], $user_id );
				if ( true === $scope ) {
					$out[ $type ] = true;
					continue;
				}
				$ids = array_values( array_filter( array_map( 'intval', (array) $scope ) ) );
				if ( $ids ) {
					$out[ $type ] = $ids;
				}
			}
		}

		return $out;
	}

	/**
	 * Whether the person can open the moderation queue.
	 *
	 * @since 1.15.0
	 *
	 * @param int $user_id Person.
	 * @return bool
	 */
	public static function can_access_queue( int $user_id ): bool {
		return $user_id > 0 && ( self::manages_all( $user_id ) || array() !== self::scopes( $user_id ) );
	}

	/**
	 * One report.
	 *
	 * @since 1.15.0
	 *
	 * @param int $id Report ID.
	 * @return object|null
	 */
	public static function get( int $id ): ?object {
		global $wpdb;
		if ( $id < 1 ) {
			return null;
		}
		$table = esc_sql( Schema::table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );

		return $row instanceof \stdClass ? $row : null;
	}

	/**
	 * Create a report.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $reporter_id Who is reporting.
	 * @param string $type        Target type.
	 * @param int    $target_id   What is reported.
	 * @param string $reason      Why.
	 * @param bool   $escalate    The reporter asks for site moderators only: the group's or team's own managers never see it. Ignored unless
	 *                            {@see self::can_escalate()} says it applies.
	 * @return int|WP_Error The new report's ID.
	 */
	public static function create( int $reporter_id, string $type, int $target_id, string $reason, bool $escalate = false ) {
		global $wpdb;
		if ( $reporter_id < 1 ) {
			return new WP_Error( 'clanbite_report_login', __( 'You must be signed in to report content.', 'clanbite' ), array( 'status' => 401 ) );
		}
		$target = \clanbite_get_report_target( $type );
		if ( ! $target || $target_id < 1 ) {
			return new WP_Error( 'clanbite_report_target', __( 'That cannot be reported.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$reason = sanitize_textarea_field( $reason );
		if ( '' === trim( $reason ) ) {
			return new WP_Error( 'clanbite_report_reason', __( 'Please describe why you are reporting this.', 'clanbite' ), array( 'status' => 400 ) );
		}
		if ( strlen( $reason ) > 2000 ) {
			return new WP_Error( 'clanbite_report_long', __( 'That reason is too long.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$content = call_user_func( $target['resolve'], $target_id );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( ! is_array( $content ) ) {
			return new WP_Error( 'clanbite_report_target', __( 'That cannot be reported.', 'clanbite' ), array( 'status' => 404 ) );
		}
		if ( (int) ( $content['author_id'] ?? 0 ) === $reporter_id ) {
			return new WP_Error( 'clanbite_report_own', __( 'You cannot report your own content.', 'clanbite' ), array( 'status' => 400 ) );
		}
		if ( is_callable( $target['can_report'] ) ) {
			$allowed = call_user_func( $target['can_report'], $reporter_id, $content, $target_id );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
			if ( true !== $allowed ) {
				return new WP_Error( 'clanbite_report_forbidden', __( 'You cannot report this.', 'clanbite' ), array( 'status' => 403 ) );
			}
		}
		/**
		 * Filters whether a person may submit a report (a ban from reporting, a rate limit). Return a WP_Error to refuse.
		 *
		 * @since 1.15.0
		 *
		 * @param true|WP_Error $allowed     True to allow.
		 * @param int           $reporter_id Who is reporting.
		 * @param string        $type        Target type.
		 * @param int           $target_id   What is reported.
		 */
		$allowed = apply_filters( 'clanbite_report_can_submit', true, $reporter_id, $type, $target_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( ! self::rate_ok( $reporter_id ) ) {
			return new WP_Error( 'clanbite_report_rate', __( 'You are reporting too quickly. Please wait a while.', 'clanbite' ), array( 'status' => 429 ) );
		}

		$table = esc_sql( Schema::table() );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE reporter_id = %d AND target_type = %s AND target_id = %d LIMIT 1", $reporter_id, $type, $target_id ) );
		// phpcs:enable
		if ( $existing ) {
			return new WP_Error( 'clanbite_report_duplicate', __( 'You have already reported this.', 'clanbite' ), array( 'status' => 409 ) );
		}
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$ok = $wpdb->insert(
			$table,
			array(
				'target_type'        => sanitize_key( $type ),
				'target_id'          => $target_id,
				'context_id'         => (int) ( $content['context_id'] ?? 0 ),
				'parent_id'          => (int) ( $content['parent_id'] ?? 0 ),
				'reporter_id'        => $reporter_id,
				'author_id'          => (int) ( $content['author_id'] ?? 0 ),
				'escalated'          => $escalate && self::can_escalate( $type, $content ) ? 1 : 0,
				'reason'             => $reason,
				'status'             => self::PENDING,
				'moderator_response' => '',
				'created_at'         => $now,
				'updated_at'         => $now,
			),
			array( '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return new WP_Error( 'clanbite_report_db', __( 'The report could not be saved.', 'clanbite' ), array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;

		/**
		 * Fires when someone reports something.
		 *
		 * @since 1.15.0
		 *
		 * @param int    $report_id   The new report.
		 * @param int    $reporter_id Who reported it.
		 * @param string $type        Target type.
		 * @param int    $target_id   What was reported.
		 */
		do_action( 'clanbite_report_created', $id, $reporter_id, sanitize_key( $type ), $target_id );

		return $id;
	}

	/**
	 * At most this many reports per person per hour.
	 *
	 * @param int $user_id Person.
	 * @return bool
	 */
	private static function rate_ok( int $user_id ): bool {
		$key = 'clanbite_report_rate_' . $user_id;
		$n   = (int) get_transient( $key );

		/**
		 * Filters how many reports one person may make per hour.
		 *
		 * @since 1.15.0
		 *
		 * @param int $limit Reports per hour (default 20).
		 */
		if ( $n >= (int) apply_filters( 'clanbite_reports_rate_limit', 20 ) ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		return true;
	}

	/**
	 * Whether the reporter may ask for this report to go to site moderators only.
	 *
	 * Only for something that belongs to a group or team (it has a `context_id`), whose target is handled by the community's own managers
	 * (`community => true`), and only while the site owner lets those managers handle reports at all: otherwise only site managers see
	 * it anyway, and there is nothing to choose.
	 *
	 * @since 1.15.1
	 *
	 * @param string               $type    Target type.
	 * @param array<string, mixed> $content What is reported (see the target's `resolve`).
	 * @return bool
	 */
	public static function can_escalate( string $type, array $content ): bool {
		$target = \clanbite_get_report_target( $type );

		return $target && ! empty( $target['community'] ) && (int) ( $content['context_id'] ?? 0 ) > 0 && \clanbite_reports_community_moderation_enabled();
	}

	/**
	 * Whether the person may act on a report.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $user_id Person.
	 * @param object $report  Report row.
	 * @return bool
	 */
	public static function can_handle( int $user_id, object $report ): bool {
		if ( $user_id < 1 ) {
			return false;
		}
		if ( self::manages_all( $user_id ) ) {
			return true;
		}
		// A report the reporter sent to site moderators only is for site managers alone; the group's or team's managers never see it.
		if ( (int) ( $report->author_id ?? 0 ) === $user_id || ! empty( $report->escalated ) ) {
			return false;
		}
		$target = \clanbite_get_report_target( (string) $report->target_type );
		if ( $target && ! empty( $target['community'] ) && ! \clanbite_reports_community_moderation_enabled() ) {
			return false;
		}

		return $target && is_callable( $target['can_handle'] ) && (bool) call_user_func( $target['can_handle'], $user_id, $report );
	}

	/**
	 * Reports the person may see, newest first.
	 *
	 * @since 1.15.0
	 *
	 * @param int                  $viewer_id Person.
	 * @param array<string, mixed> $args      `status` (`pending`, `ignored`, `resolved`, `all`), `page`, `per_page`, `type` (one
	 *                                        target type or a list of them).
	 * @return array{rows: object[], total: int}
	 */
	public static function list_for_viewer( int $viewer_id, array $args = array() ): array {
		global $wpdb;
		$empty = array(
			'rows'  => array(),
			'total' => 0,
		);
		if ( ! self::can_access_queue( $viewer_id ) ) {
			return $empty;
		}
		$status     = sanitize_key( (string) ( $args['status'] ?? self::PENDING ) );
		$page       = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page   = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$types      = array_values( array_filter( array_map( 'sanitize_key', (array) ( $args['type'] ?? array() ) ) ) );
		$table      = esc_sql( Schema::table() );
		$conditions = array( '1=1' );
		$params     = array();

		if ( ! self::manages_all( $viewer_id ) ) {
			$parts = array();
			foreach ( self::scopes( $viewer_id ) as $scope_type => $ids ) {
				if ( true === $ids ) {
					$parts[] = '(target_type = %s)';
					$params  = array_merge( $params, array( $scope_type ) );
					continue;
				}
				$parts[] = sprintf( '(target_type = %%s AND context_id IN (%s))', implode( ',', array_fill( 0, count( $ids ), '%d' ) ) );
				$params  = array_merge( $params, array( $scope_type ), $ids );
			}
			$conditions[] = sprintf( '(%s)', implode( ' OR ', $parts ) );
			// Nobody sees, or handles, a report about their own content: the reporter stays private from the person reported.
			$conditions[] = 'author_id <> %d';
			$params[]     = $viewer_id;
			// And not one the reporter kept for site moderators only.
			$conditions[] = 'escalated = 0';
		}
		if ( in_array( $status, array( self::PENDING, self::IGNORED, self::RESOLVED ), true ) ) {
			$conditions[] = 'status = %s';
			$params[]     = $status;
		}
		if ( $types ) {
			$conditions[] = sprintf( 'target_type IN (%s)', implode( ',', array_fill( 0, count( $types ), '%s' ) ) );
			$params       = array_merge( $params, $types );
		}

		$where = implode( ' AND ', $conditions );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table; every value and id list uses a placeholder.
		// With no condition to bind (a site manager viewing every report) there is nothing to prepare.
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = (int) $wpdb->get_var( array() === $params ? $count_sql : $wpdb->prepare( $count_sql, $params ) );
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
		// phpcs:enable

		return array(
			'rows'  => is_array( $rows ) ? array_values( array_filter( $rows, 'is_object' ) ) : array(),
			'total' => $total,
		);
	}

	/**
	 * The extra moderator actions a person has on a report.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $user_id Person.
	 * @param object $report  Report row.
	 * @return array<string, array<string, mixed>> Action ID => definition.
	 */
	public static function actions_for( int $user_id, object $report ): array {
		$target = \clanbite_get_report_target( (string) $report->target_type );
		if ( ! $target ) {
			return array();
		}
		$content = call_user_func( $target['resolve'], (int) $report->target_id );
		$content = is_array( $content ) ? $content : array();
		$out     = array();
		foreach ( $target['actions'] as $id => $action ) {
			if ( isset( $action['can'] ) && is_callable( $action['can'] ) && ! call_user_func( $action['can'], $user_id, $report, $content ) ) {
				continue;
			}
			$out[ $id ] = $action;
		}

		/**
		 * Filters the extra actions a moderator has on one report.
		 *
		 * @since 1.15.0
		 *
		 * @param array<string, array<string, mixed>> $actions Action ID => definition.
		 * @param object                              $report  Report row.
		 * @param int                                 $user_id The moderator.
		 */
		return (array) apply_filters( 'clanbite_report_actions', $out, $report, $user_id );
	}

	/**
	 * Act on a pending report.
	 *
	 * @since 1.15.0
	 *
	 * @param int                  $report_id Report.
	 * @param int                  $handler   The moderator.
	 * @param array<string, mixed> $params    `ignore` (bool), `response_to_reporter` (text), `actions` (list of action IDs).
	 * @return true|WP_Error
	 */
	public static function handle( int $report_id, int $handler, array $params ) {
		$report = self::get( $report_id );
		if ( ! $report || self::PENDING !== $report->status ) {
			return new WP_Error( 'clanbite_report_gone', __( 'That report was not found or has been handled.', 'clanbite' ), array( 'status' => 404 ) );
		}
		if ( ! self::can_handle( $handler, $report ) ) {
			return new WP_Error( 'clanbite_report_forbidden', __( 'You cannot handle this report.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$ignore   = ! empty( $params['ignore'] );
		$response = sanitize_textarea_field( (string) ( $params['response_to_reporter'] ?? '' ) );
		$wanted   = array_values( array_unique( array_map( 'sanitize_key', (array) ( $params['actions'] ?? array() ) ) ) );
		if ( ! $ignore && '' === trim( $response ) && array() === $wanted ) {
			return new WP_Error( 'clanbite_report_choose', __( 'Choose at least one action.', 'clanbite' ), array( 'status' => 400 ) );
		}

		$available = self::actions_for( $handler, $report );
		foreach ( $wanted as $id ) {
			if ( ! isset( $available[ $id ] ) ) {
				return new WP_Error( 'clanbite_report_action', __( 'That action is not available.', 'clanbite' ), array( 'status' => 403 ) );
			}
		}
		$target  = \clanbite_get_report_target( (string) $report->target_type );
		$content = $target ? call_user_func( $target['resolve'], (int) $report->target_id ) : array();
		$content = is_array( $content ) ? $content : array();
		foreach ( $wanted as $id ) {
			$done = call_user_func( $available[ $id ]['callback'], $report, $handler, $content );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}

		$status = $ignore && array() === $wanted ? self::IGNORED : self::RESOLVED;
		self::close( $report_id, $status, $handler, $response );

		/**
		 * Fires after a report was handled.
		 *
		 * @since 1.15.0
		 *
		 * @param int      $report_id The report.
		 * @param string   $status    `ignored` or `resolved`.
		 * @param int      $handler   The moderator.
		 * @param string[] $actions   The extra actions that were run.
		 * @param string   $response  What the moderator told the reporter (may be empty).
		 */
		do_action( 'clanbite_report_handled', $report_id, $status, $handler, $wanted, $response );

		if ( '' !== trim( $response ) && (int) $report->reporter_id > 0 && function_exists( 'clanbite_notify' ) ) {
			\clanbite_notify(
				(int) $report->reporter_id,
				'report_response',
				$response,
				array(
					'actor_id'    => $handler,
					'object_type' => 'report',
					'object_id'   => $report_id,
					'dedupe'      => false,
				)
			);
		}

		return true;
	}

	/**
	 * Record that a report was dealt with, without running any action (the caller already did).
	 *
	 * @since 1.15.0
	 *
	 * @param int    $report_id Report.
	 * @param string $status    `ignored` or `resolved`.
	 * @param int    $handler   The moderator.
	 * @param string $response  What the moderator told the reporter.
	 * @return bool True when the report was updated.
	 */
	public static function close( int $report_id, string $status, int $handler, string $response = '' ): bool {
		global $wpdb;
		if ( ! in_array( $status, array( self::IGNORED, self::RESOLVED ), true ) ) {
			return false;
		}
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		return false !== $wpdb->update(
			Schema::table(),
			array(
				'status'             => $status,
				'handled_by'         => $handler,
				'handled_at'         => $now,
				'updated_at'         => $now,
				'moderator_response' => sanitize_textarea_field( $response ),
			),
			array( 'id' => $report_id ),
			array( '%s', '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Mark every pending report about one thing as resolved (it was removed).
	 *
	 * @since 1.15.0
	 *
	 * @param string $type       Target type.
	 * @param int    $target_id  What was removed.
	 * @param int    $handler_id Who removed it.
	 * @return void
	 */
	public static function resolve_for_target( string $type, int $target_id, int $handler_id ): void {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$tbl = esc_sql( Schema::table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$wpdb->query( $wpdb->prepare( "UPDATE {$tbl} SET status = %s, handled_by = %d, handled_at = %s, updated_at = %s WHERE target_type = %s AND target_id = %d AND status = %s", self::RESOLVED, $handler_id, $now, $now, sanitize_key( $type ), $target_id, self::PENDING ) );
	}
}
