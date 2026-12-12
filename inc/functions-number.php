<?php
/**
 * Shared number wording for Clanbite and its extensions.
 *
 * Every number Clanbite prints for people (a member count, hours played, points, a price-free total) goes through
 * {@see clanbite_format_number()}, so the digit grouping, decimals and any change a site wants (compact "1.2k", a different
 * separator, a unit) happen in one place with one filter, `clanbite_number_text`.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'clanbite_format_number' ) ) {
	/**
	 * A number as people read it, in the site's language.
	 *
	 * @since 1.15.0
	 *
	 * @param int|float|string     $number The number.
	 * @param array<string, mixed> $args {
	 *     Optional.
	 *
	 *     @type int    $decimals Decimal places. Default 0.
	 *     @type string $context  Where it is shown (`points`, `members`, `stats`…), for the filters.
	 * }
	 * @return string The text, plain: escape it where it is printed.
	 */
	function clanbite_format_number( $number, array $args = array() ): string {
		$args = array_merge(
			array(
				'decimals' => 0,
				'context'  => '',
			),
			$args
		);
		$text = number_format_i18n( (float) $number, max( 0, (int) $args['decimals'] ) );

		/**
		 * Filters a number as Clanbite shows it, everywhere.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $text   The text, for example `1,234`.
		 * @param float                $number The number.
		 * @param array<string, mixed> $args   `decimals`, `context`.
		 */
		$text    = (string) apply_filters( 'clanbite_number_text', $text, (float) $number, $args );
		$context = sanitize_key( (string) $args['context'] );
		if ( '' !== $context ) {
			/**
			 * Filters a number in one place. The dynamic part is the context.
			 *
			 * @since 1.15.0
			 *
			 * @param string               $text   The text.
			 * @param float                $number The number.
			 * @param array<string, mixed> $args   `decimals`, `context`.
			 */
			$text = (string) apply_filters( "clanbite_number_text_{$context}", $text, (float) $number, $args );
		}

		return $text;
	}
}
