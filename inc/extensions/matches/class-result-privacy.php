<?php
/**
 * Personal data in match results: export and erasure.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

/**
 * Exports what a person wrote while confirming or disputing results, and removes their name and words on erasure. The scores,
 * the decision and the chain of the history stay, because they are the two teams' record ({@see Result_Log}).
 *
 * @since 1.13.0
 */
final class Result_Privacy {

	/**
	 * Hook the privacy tools.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'add_eraser' ) );
		add_action( 'deleted_user', array( self::class, 'forget_user' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_exporter( $exporters ) {
		$exporters['clanbite-match-results'] = array(
			'exporter_friendly_name' => __( 'Match results and disputes', 'clanbite' ),
			'callback'               => array( self::class, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_eraser( $erasers ) {
		$erasers['clanbite-match-results'] = array(
			'eraser_friendly_name' => __( 'Match results and disputes', 'clanbite' ),
			'callback'             => array( self::class, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Export one page of a person's entries.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ) {
		$user = get_user_by( 'email', $email );
		$rows = $user ? Result_Log::by_user( (int) $user->ID, (int) $page ) : array();
		$data = array();
		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => 'clanbite-match-results',
				'group_label' => __( 'Match results and disputes', 'clanbite' ),
				'item_id'     => 'clanbite-result-' . (int) $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Match', 'clanbite' ),
						'value' => get_the_title( (int) $row['match_id'] ),
					),
					array(
						'name'  => __( 'Entry', 'clanbite' ),
						'value' => (string) $row['type'],
					),
					array(
						'name'  => __( 'Date (GMT)', 'clanbite' ),
						'value' => (string) $row['created_gmt'],
					),
					array(
						'name'  => __( 'Details', 'clanbite' ),
						'value' => (string) $row['data'],
					),
				),
			);
		}

		$events = $user ? Match_Events::by_user( (int) $user->ID, (int) $page ) : array();
		foreach ( $events as $event ) {
			$data[] = array(
				'group_id'    => 'clanbite-match-events',
				'group_label' => __( 'Match events', 'clanbite' ),
				'item_id'     => 'clanbite-event-' . $event['id'],
				'data'        => array(
					array(
						'name'  => __( 'Match', 'clanbite' ),
						'value' => get_the_title( $event['match_id'] ),
					),
					array(
						'name'  => __( 'Entry', 'clanbite' ),
						'value' => trim( $event['type'] . ' ' . $event['label'] ),
					),
					array(
						'name'  => __( 'Date (GMT)', 'clanbite' ),
						'value' => (string) $event['created_gmt'],
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < 100 && count( $events ) < 100,
		);
	}

	/**
	 * Erase a person from match results.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email ) {
		$user    = get_user_by( 'email', $email );
		$removed = $user ? self::forget_user( (int) $user->ID ) : 0;

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $removed > 0,
			'messages'       => $removed > 0 ? array( __( 'Match scores and decisions are kept without your name.', 'clanbite' ) ) : array(),
			'done'           => true,
		);
	}

	/**
	 * Remove a person's ID and words from results.
	 *
	 * @param int $user_id User ID.
	 * @return int History entries changed.
	 */
	public static function forget_user( $user_id ): int {
		$user_id = (int) $user_id;
		$changed = Result_Log::erase_user( $user_id ) + Match_Events::erase_user( $user_id );
		$matches = get_posts(
			array(
				'post_type'      => 'clanbite_match',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Erasure only.
					'relation' => 'OR',
					array(
						'key'     => Result_Disputes::META_REPORTS,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => Result_Disputes::META_DECISION,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		foreach ( $matches as $match_id ) {
			$reports = Result_Disputes::reports( (int) $match_id );
			foreach ( $reports as $team => $report ) {
				if ( (int) $report['user'] === $user_id ) {
					$reports[ $team ]['user'] = 0;
					update_post_meta( (int) $match_id, Result_Disputes::META_REPORTS, $reports );
				}
			}
			$decision = get_post_meta( (int) $match_id, Result_Disputes::META_DECISION, true );
			if ( is_array( $decision ) && (int) ( $decision['user'] ?? 0 ) === $user_id ) {
				$decision['user'] = 0;
				update_post_meta( (int) $match_id, Result_Disputes::META_DECISION, wp_slash( $decision ) );
			}
		}

		return $changed;
	}
}
