<?php
/**
 * Competitions and seasons: a way to say which league or cup a match belongs to, and which season of it.
 *
 * A competition is a top-level term of the `clanbite_competition` taxonomy ("Premiership"); its child terms are its seasons
 * ("2026/27"). A match carries a term, and a league table, a results list or a match list can be limited to one competition or one
 * season. WordPress already provides term screens, REST, cleanup and an indexed way to filter posts by term, so nothing is stored
 * outside WordPress's own tables.
 *
 * Only the names are public. Which matches a visitor may see is still decided by the match's own visibility, and the term's post count
 * (which would include matches the visitor cannot see) is removed from REST answers.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the competition taxonomy and resolves a competition or season for a query.
 *
 * Use {@see self::resolve()} to turn what a block or a caller chose into the term to filter by, and {@see self::tax_query()} to filter
 * a `WP_Query` of matches. Third parties read `clanbite_competition` like any taxonomy.
 */
class Competitions {

	/**
	 * Taxonomy slug.
	 */
	public const TAXONOMY = 'clanbite_competition';

	/**
	 * Term meta that marks a season as the current one of its competition.
	 */
	public const META_CURRENT = 'clanbite_competition_current';

	/**
	 * Hook the taxonomy and its screens.
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_taxonomy' ), 9 );
		add_action( self::TAXONOMY . '_add_form_fields', array( self::class, 'render_add_field' ) );
		add_action( self::TAXONOMY . '_edit_form_fields', array( self::class, 'render_edit_field' ) );
		add_action( 'created_' . self::TAXONOMY, array( self::class, 'save_term' ) );
		add_action( 'edited_' . self::TAXONOMY, array( self::class, 'save_term' ) );
		add_filter( 'rest_prepare_' . self::TAXONOMY, array( self::class, 'hide_count' ) );
	}

	/**
	 * Register the taxonomy on matches.
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public static function register_taxonomy(): void {
		register_taxonomy(
			self::TAXONOMY,
			'clanbite_match',
			array(
				'labels'             => array(
					'name'          => __( 'Competitions', 'clanbite' ),
					'singular_name' => __( 'Competition', 'clanbite' ),
					'search_items'  => __( 'Search competitions', 'clanbite' ),
					'all_items'     => __( 'All competitions and seasons', 'clanbite' ),
					'parent_item'   => __( 'Competition', 'clanbite' ),
					'edit_item'     => __( 'Edit competition or season', 'clanbite' ),
					'add_new_item'  => __( 'Add competition or season', 'clanbite' ),
					'new_item_name' => __( 'New competition or season', 'clanbite' ),
					'menu_name'     => __( 'Competitions', 'clanbite' ),
				),
				'description'        => __( 'A league or cup, and its seasons. Add a season as a child of its competition.', 'clanbite' ),
				'hierarchical'       => true,
				// Not a public archive: a match's page and visibility rules stay as they are, and the names are all this shows.
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_menu'       => true,
				'show_in_rest'       => true,
				'show_admin_column'  => true,
				'rewrite'            => false,
				'query_var'          => false,
			)
		);
		register_term_meta(
			self::TAXONOMY,
			self::META_CURRENT,
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
				'auth_callback'     => static fn(): bool => current_user_can( 'manage_categories' ),
			)
		);
	}

	/**
	 * The term to filter matches by: a season, a competition, or a competition's current season.
	 *
	 * @since 1.16.0
	 *
	 * @param int  $term_id Term the person chose (a competition or a season), 0 for every match.
	 * @param bool $current True to use the current season of a chosen competition, when it has one.
	 * @return int Term ID to filter by, or 0 for no filter (also when the term no longer exists).
	 */
	public static function resolve( int $term_id, bool $current = false ): int {
		$term_id = absint( $term_id );
		if ( $term_id < 1 ) {
			return 0;
		}
		$term = get_term( $term_id, self::TAXONOMY );
		if ( ! $term instanceof \WP_Term ) {
			return 0;
		}
		if ( $current && 0 === (int) $term->parent ) {
			$seasons = get_terms(
				array(
					'taxonomy'   => self::TAXONOMY,
					'parent'     => $term_id,
					'hide_empty' => false,
					'number'     => 1,
					'fields'     => 'ids',
					'meta_key'   => self::META_CURRENT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A competition has a handful of seasons.
					'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);
			if ( is_array( $seasons ) && array() !== $seasons ) {
				return (int) $seasons[0];
			}
		}

		return $term_id;
	}

	/**
	 * A `tax_query` limiting matches to a competition or season (a competition includes its seasons).
	 *
	 * @since 1.16.0
	 *
	 * @param int $term_id Term from {@see self::resolve()}; 0 for none.
	 * @return array<int, array<string, mixed>> Empty when there is no filter.
	 */
	public static function tax_query( int $term_id ): array {
		if ( $term_id < 1 ) {
			return array();
		}

		return array(
			array(
				'taxonomy'         => self::TAXONOMY,
				'field'            => 'term_id',
				'terms'            => array( $term_id ),
				'include_children' => true,
			),
		);
	}

	/**
	 * The "current season" checkbox when adding a term.
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public static function render_add_field(): void {
		wp_nonce_field( 'clanbite_competition_term', 'clanbite_competition_nonce' );
		?>
		<div class="form-field">
			<label for="clanbite-competition-current">
				<input type="checkbox" name="clanbite_competition_current" id="clanbite-competition-current" value="1" />
				<?php esc_html_e( 'This is the current season', 'clanbite' ); ?>
			</label>
			<p><?php esc_html_e( 'For a season (a child of a competition). A table can show a competition’s current season without being changed each year. Only one season of a competition is current.', 'clanbite' ); ?></p>
		</div>
		<?php
	}

	/**
	 * The "current season" checkbox when editing a term.
	 *
	 * @since 1.16.0
	 *
	 * @param \WP_Term $term Term being edited.
	 * @return void
	 */
	public static function render_edit_field( $term ): void {
		wp_nonce_field( 'clanbite_competition_term', 'clanbite_competition_nonce' );
		$current = $term instanceof \WP_Term && (bool) get_term_meta( $term->term_id, self::META_CURRENT, true );
		?>
		<tr class="form-field">
			<th scope="row"><label for="clanbite-competition-current"><?php esc_html_e( 'Current season', 'clanbite' ); ?></label></th>
			<td>
				<label>
					<input type="checkbox" name="clanbite_competition_current" id="clanbite-competition-current" value="1" <?php checked( $current ); ?> />
					<?php esc_html_e( 'This is the current season', 'clanbite' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'For a season (a child of a competition). Only one season of a competition is current.', 'clanbite' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save the current-season mark, and clear it from the term's siblings.
	 *
	 * @since 1.16.0
	 *
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public static function save_term( $term_id ): void {
		if ( ! isset( $_POST['clanbite_competition_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['clanbite_competition_nonce'] ) ), 'clanbite_competition_term' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', (int) $term_id ) ) {
			return;
		}
		$term = get_term( (int) $term_id, self::TAXONOMY );
		if ( ! $term instanceof \WP_Term ) {
			return;
		}
		$current = ! empty( $_POST['clanbite_competition_current'] ) && (int) $term->parent > 0;
		if ( ! $current ) {
			delete_term_meta( (int) $term_id, self::META_CURRENT );

			return;
		}
		// One current season per competition.
		$siblings = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'parent'     => (int) $term->parent,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		foreach ( is_array( $siblings ) ? $siblings : array() as $sibling ) {
			if ( (int) $sibling === (int) $term_id ) {
				continue;
			}
			delete_term_meta( (int) $sibling, self::META_CURRENT );
		}
		update_term_meta( (int) $term_id, self::META_CURRENT, true );
	}

	/**
	 * Take the post count out of REST answers: it counts matches the visitor may not be allowed to see.
	 *
	 * @since 1.16.0
	 *
	 * @param \WP_REST_Response $response Term response.
	 * @return \WP_REST_Response
	 */
	public static function hide_count( $response ) {
		if ( $response instanceof \WP_REST_Response && is_array( $response->data ) ) {
			unset( $response->data['count'] );
		}

		return $response;
	}
}
