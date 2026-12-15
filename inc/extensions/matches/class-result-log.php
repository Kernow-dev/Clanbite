<?php
/**
 * The history of a match result: every report, piece of evidence and decision, chained so changes show.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

/**
 * Append-only log in the `{prefix}clanbite_match_result_log` table.
 *
 * Each entry's hash covers the entry before it, so an entry edited, removed or inserted afterwards breaks the chain
 * ({@see Result_Log::verify()}). The `signature` column is reserved for matches shared between two sites.
 *
 * The person is deliberately left out of the hash, and the data is covered through its own hash, so a privacy erasure can remove
 * who wrote an entry and what they wrote without breaking the chain.
 *
 * Callers hold the match's lock ({@see Result_Disputes}) while appending.
 */
final class Result_Log {

	/**
	 * Table name with the site's prefix.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_match_result_log';
	}

	/**
	 * Create or update the table. Runs once per site from {@see \Kernowdev\Clanbite\Maintenance}.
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
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			match_id bigint(20) unsigned NOT NULL,
			team_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(32) NOT NULL,
			data longtext NOT NULL,
			data_hash char(64) NOT NULL,
			created_gmt datetime NOT NULL,
			prev_hash char(64) NOT NULL DEFAULT '',
			hash char(64) NOT NULL,
			signature varchar(190) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY match_id (match_id),
			KEY user_id (user_id)
		) {$charset};"
		);
	}

	/**
	 * Add an entry to a match's history.
	 *
	 * @param int                  $match_id Match post ID.
	 * @param string               $type     Entry type, such as `report`, `evidence` or `decision`.
	 * @param array<string, mixed> $data     What happened.
	 * @param int                  $team_id  Team it was done for (0 for none).
	 * @param int                  $user_id  Who did it (0 for the site itself).
	 * @return bool True when stored.
	 */
	public static function append( int $match_id, string $type, array $data, int $team_id = 0, int $user_id = 0 ): bool {
		global $wpdb;

		$json = (string) wp_json_encode( $data );
		$row  = array(
			'match_id'    => $match_id,
			'team_id'     => $team_id,
			'user_id'     => $user_id,
			'type'        => sanitize_key( $type ),
			'data'        => $json,
			'data_hash'   => hash( 'sha256', $json ),
			'created_gmt' => gmdate( 'Y-m-d H:i:s' ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The log's own table.
		$row['prev_hash'] = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT hash FROM %i WHERE match_id = %d ORDER BY id DESC LIMIT 1', self::table(), $match_id ) );
		$row['hash']      = self::hash_of( $row );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The log's own table.
		return false !== $wpdb->insert( self::table(), $row );
	}

	/**
	 * A match's history, oldest first.
	 *
	 * @param int    $match_id Match post ID.
	 * @param string $type     Only this type (empty for all).
	 * @return array<int, array{id: int, team_id: int, user_id: int, type: string, data: array<string, mixed>, created_gmt: string, redacted: bool}>
	 */
	public static function entries( int $match_id, string $type = '' ): array {
		$out = array();
		foreach ( self::rows( $match_id ) as $row ) {
			if ( '' !== $type && $row['type'] !== $type ) {
				continue;
			}
			$data  = json_decode( (string) $row['data'], true );
			$out[] = array(
				'id'          => (int) $row['id'],
				'team_id'     => (int) $row['team_id'],
				'user_id'     => (int) $row['user_id'],
				'type'        => (string) $row['type'],
				'data'        => is_array( $data ) ? $data : array(),
				'created_gmt' => (string) $row['created_gmt'],
				'redacted'    => '' === (string) $row['data'],
			);
		}

		return $out;
	}

	/**
	 * Whether a match's history is exactly as it was written.
	 *
	 * @param int $match_id Match post ID.
	 * @return bool False when an entry was changed, removed or inserted outside {@see Result_Log::append()}.
	 */
	public static function verify( int $match_id ): bool {
		$previous = '';
		foreach ( self::rows( $match_id ) as $row ) {
			if ( $row['prev_hash'] !== $previous || self::hash_of( $row ) !== $row['hash'] ) {
				return false;
			}
			if ( '' !== (string) $row['data'] && hash( 'sha256', (string) $row['data'] ) !== $row['data_hash'] ) {
				return false;
			}
			$previous = (string) $row['hash'];
		}

		return true;
	}

	/**
	 * Remove a person from the history: their ID, and the words they wrote.
	 *
	 * @param int $user_id User ID.
	 * @return int Entries changed.
	 */
	public static function erase_user( int $user_id ): int {
		global $wpdb;

		if ( $user_id < 1 ) {
			return 0;
		}
		// Their evidence pictures go with their words.
		$page = 1;
		do {
			$rows = self::by_user( $user_id, $page++ );
			foreach ( $rows as $row ) {
				$data = json_decode( (string) $row['data'], true );
				if ( 'evidence' === $row['type'] && is_array( $data ) ) {
					Evidence_Files::delete_from_data( (int) $row['match_id'], $data );
				}
			}
		} while ( 100 === count( $rows ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The log's own table.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET data = IF(type IN ('report','evidence','appeal'), '', data), user_id = 0 WHERE user_id = %d", self::table(), $user_id ) );
	}

	/**
	 * Entries a person wrote, for a privacy export.
	 *
	 * @param int $user_id User ID.
	 * @param int $page    Page, from 1.
	 * @return array<int, array<string, mixed>> Raw rows, 100 a page.
	 */
	public static function by_user( int $user_id, int $page = 1 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The log's own table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id LIMIT 100 OFFSET %d', self::table(), $user_id, 100 * ( max( 1, $page ) - 1 ) ), ARRAY_A );
	}

	/**
	 * The matches a person took part in the results of (reported a score, decided, appealed or sent evidence).
	 *
	 * Read from the indexed user column, so it costs the size of that person's own history and not the number of matches on the site.
	 *
	 * @since 1.15.1
	 *
	 * @param int $user_id User ID.
	 * @return int[] Match post IDs.
	 */
	public static function match_ids_for_user( int $user_id ): array {
		global $wpdb;
		if ( $user_id < 1 ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT match_id FROM %i WHERE user_id = %d', self::table(), $user_id ) );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Delete a match's history, when the match itself is deleted.
	 *
	 * @param int $match_id Match post ID.
	 * @return void
	 */
	public static function delete_match( int $match_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The log's own table.
		$wpdb->delete( self::table(), array( 'match_id' => $match_id ), array( '%d' ) );
	}

	/**
	 * Stored rows of one match, oldest first.
	 *
	 * @param int $match_id Match post ID.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( int $match_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The log's own table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE match_id = %d ORDER BY id', self::table(), $match_id ), ARRAY_A );
	}

	/**
	 * The hash of one entry.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return string
	 */
	private static function hash_of( array $row ): string {
		return hash( 'sha256', implode( "\n", array( (string) $row['prev_hash'], (int) $row['match_id'], (string) $row['type'], (int) $row['team_id'], (string) $row['created_gmt'], (string) $row['data_hash'] ) ) );
	}
}
