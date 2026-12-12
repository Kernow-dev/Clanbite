<?php
/**
 * The Report button.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * One button for every kind of content. It only appears for someone who could actually report that content.
 *
 * @since 1.15.0
 */
final class Button {

	/**
	 * The button's markup.
	 *
	 * @since 1.15.0
	 *
	 * @param string               $type Target type.
	 * @param int                  $id   What would be reported.
	 * @param array<string, mixed> $args `label`, `class`, `context`.
	 * @return string Escaped HTML, empty when the viewer cannot report it.
	 */
	public static function render( string $type, int $id, array $args = array() ): string {
		$viewer = get_current_user_id();
		$target = \clanbite_get_report_target( $type );
		if ( $viewer < 1 || ! $target || $id < 1 ) {
			return '';
		}
		$content = call_user_func( $target['resolve'], $id );
		if ( ! is_array( $content ) || (int) ( $content['author_id'] ?? 0 ) === $viewer ) {
			return '';
		}
		if ( is_callable( $target['can_report'] ) && true !== call_user_func( $target['can_report'], $viewer, $content, $id ) ) {
			return '';
		}
		/**
		 * Filters whether to show the Report button to this viewer for this content.
		 *
		 * @since 1.15.0
		 *
		 * @param bool   $show   Default true.
		 * @param string $type   Target type.
		 * @param int    $id     What would be reported.
		 * @param int    $viewer Person looking.
		 */
		if ( ! apply_filters( 'clanbite_report_button_visible', true, $type, $id, $viewer ) ) {
			return '';
		}

		wp_enqueue_script( 'clanbite-report' );
		wp_enqueue_style( 'clanbite-confirm' );
		wp_enqueue_style( 'clanbite-buttons' );

		$classes = trim( 'clanbite-report-button wp-element-button clanbite-button clanbite-button--ghost ' . (string) ( $args['class'] ?? '' ) );
		$context = sanitize_key( (string) ( $args['context'] ?? '' ) );

		return '<button type="button" class="' . esc_attr( $classes ) . ( '' !== $context ? ' is-' . esc_attr( $context ) : '' ) . '" data-clanbite-report-type="' . esc_attr( sanitize_key( $type ) ) . '" data-clanbite-report-id="' . esc_attr( (string) $id ) . '" data-clanbite-report-what="' . esc_attr( (string) $target['label'] ) . '">'
			. esc_html( '' !== (string) ( $args['label'] ?? '' ) ? (string) $args['label'] : __( 'Report', 'clanbite' ) )
			. '</button>';
	}
}
