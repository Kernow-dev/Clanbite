<?php
/**
 * Before and after text for single-value blocks.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Put a block's before and after text around its value.
 *
 * Reads the block attributes `prefix`, `postfix` (limited inline HTML), `affixSpacing` (add a space between them and the value,
 * default true) and `emptyText` (shown, without before and after text, when there is no value).
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $attributes Block attributes.
 * @param string               $value_html Value, already escaped. Empty when the player has none.
 * @param string               $base       BEM block name, for example `clanbite-player-city`.
 * @return string Escaped HTML; empty when there is nothing to show, so the block can print nothing.
 */
function clanbite_block_affix_html( array $attributes, string $value_html, string $base ): string {
	$base = sanitize_html_class( $base );

	if ( '' === $value_html ) {
		$empty = trim( wp_strip_all_tags( (string) ( $attributes['emptyText'] ?? '' ) ) );

		return clanbite_render_empty_state(
			$empty,
			array(
				'context' => 'value',
				'tag'     => 'span',
				'class'   => $base . '__empty',
			)
		);
	}

	$space = ! isset( $attributes['affixSpacing'] ) || $attributes['affixSpacing'] ? ' ' : '';
	$parts = array();

	foreach ( array( 'prefix', 'postfix' ) as $side ) {
		$raw            = (string) ( $attributes[ $side ] ?? '' );
		$parts[ $side ] = '' === trim( wp_strip_all_tags( $raw ) )
			? ''
			: '<span class="' . esc_attr( $base . '__' . $side ) . '">' . wp_kses( $raw, clanbite_block_affix_allowed_html() ) . '</span>';
	}

	return ( '' === $parts['prefix'] ? '' : $parts['prefix'] . $space )
		. '<span class="' . esc_attr( $base . '__value' ) . '">' . $value_html . '</span>'
		. ( '' === $parts['postfix'] ? '' : $space . $parts['postfix'] );
}

/**
 * Inline HTML allowed in before and after text.
 *
 * @since 1.10.0
 *
 * @return array<string, array<string, bool>>
 */
function clanbite_block_affix_allowed_html(): array {
	$allowed = array(
		'a'      => array(
			'href'   => true,
			'title'  => true,
			'rel'    => true,
			'target' => true,
		),
		'br'     => array(),
		'em'     => array(),
		'strong' => array(),
		'span'   => array( 'class' => true ),
	);

	/**
	 * Filters the HTML Clanbite allows in one place. The one filter to extend what a Clanbite output may contain.
	 *
	 * @since 1.15.0
	 *
	 * @param array<string, array<string, bool>> $allowed Tag => attributes map.
	 * @param string                             $context  `fragment`, `affix`, `list`, `notification`, `card` or `forum_post`.
	 */
	return (array) apply_filters( 'clanbite_allowed_html', $allowed, 'affix' );
}

/**
 * The PHP date format a block's date settings ask for.
 *
 * Reads `dateFormat` (empty for the site's format, `custom`, or a format) and `customDateFormat`.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $attributes Block attributes.
 * @return string Empty for the format chosen under Settings → General.
 */
function clanbite_block_date_format( array $attributes ): string {
	$format = (string) ( $attributes['dateFormat'] ?? '' );
	if ( 'custom' === $format ) {
		$format = (string) ( $attributes['customDateFormat'] ?? '' );
	}

	return sanitize_text_field( $format );
}
