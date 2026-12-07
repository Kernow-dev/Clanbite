<?php
/**
 * Personal data in challenge conversations: export and erase.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Teams;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches\Evidence_Files;

/**
 * Hooks WordPress's personal data tools. Exporting lists the messages a person wrote. Erasing empties them (text, name, pictures)
 * and leaves a blank entry, so the other team's copy of the conversation still makes sense. A copy held by another site is
 * that site's to erase.
 *
 * @since 1.13.1
 */
final class Challenge_Thread_Privacy {

	/**
	 * Register with WordPress.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'eraser' ) );
	}

	/**
	 * Add the exporter.
	 *
	 * @param mixed $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public static function exporter( $exporters ): array {
		$exporters                               = is_array( $exporters ) ? $exporters : array();
		$exporters['clanbite-challenge-threads'] = array(
			'exporter_friendly_name' => __( 'Clanbite challenge messages', 'clanbite' ),
			'callback'               => array( self::class, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Add the eraser.
	 *
	 * @param mixed $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public static function eraser( $erasers ): array {
		$erasers                               = is_array( $erasers ) ? $erasers : array();
		$erasers['clanbite-challenge-threads'] = array(
			'eraser_friendly_name' => __( 'Clanbite challenge messages', 'clanbite' ),
			'callback'             => array( self::class, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Messages a person wrote.
	 *
	 * @param int $user_id User ID.
	 * @param int $page    Page, from 1.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( int $user_id, int $page ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id LIMIT 100 OFFSET %d', Challenge_Threads::table( 'messages' ), $user_id, 100 * ( max( 1, $page ) - 1 ) ), ARRAY_A );
	}

	/**
	 * Export.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$user = get_user_by( 'email', (string) $email );
		$out  = array();
		$rows = $user ? self::rows( (int) $user->ID, (int) $page ) : array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'group_id'    => 'clanbite-challenge-messages',
				'group_label' => __( 'Challenge messages', 'clanbite' ),
				'item_id'     => 'clanbite-challenge-message-' . (int) $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Sent', 'clanbite' ),
						'value' => (string) $row['created_gmt'] . ' UTC',
					),
					array(
						'name'  => __( 'Message', 'clanbite' ),
						'value' => (string) $row['body'],
					),
				),
			);
		}

		return array(
			'data' => $out,
			'done' => count( $rows ) < 100,
		);
	}

	/**
	 * Erase.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (ignored: erased messages leave the list).
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );
		global $wpdb;

		$user    = get_user_by( 'email', (string) $email );
		$removed = false;
		foreach ( $user ? self::rows( (int) $user->ID, 1 ) : array() as $row ) {
			$data = json_decode( (string) $row['data'], true );
			Evidence_Files::delete( (int) $row['thread_id'], (array) ( $data['files'] ?? array() ), Challenge_Threads::FILE_AREA );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
			$wpdb->update(
				Challenge_Threads::table( 'messages' ),
				array(
					'user_id'     => 0,
					'author_name' => '',
					'body'        => '',
					'data'        => '{}',
				),
				array( 'id' => (int) $row['id'] ),
				array( '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
			$removed = true;
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => ! $user || array() === self::rows( (int) $user->ID, 1 ),
		);
	}
}
