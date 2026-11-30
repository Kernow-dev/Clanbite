<?php
/**
 * Renders one community number.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$slug = sanitize_key( (string) ( $attributes['stat'] ?? '' ) );
$stat = clanbite_get_stats()[ $slug ] ?? null;
if ( null === $stat ) {
	return;
}

$preview   = clanbite_is_editor_preview();
$stat_args = array();
foreach ( (array) ( $attributes['statArgs'] ?? array() ) as $key => $arg ) {
	if ( is_scalar( $arg ) ) {
		$stat_args[ preg_replace( '/[^A-Za-z0-9_]/', '', (string) $key ) ] = sanitize_text_field( (string) $arg );
	}
}
$subject = clanbite_list_resolve_subject( $stat, absint( $attributes['subjectId'] ?? 0 ), $block );
$number  = clanbite_get_stat_value( $slug, $subject, null, $stat_args );

// The editor shows what the block will look like when there is no number yet.
if ( $preview && ( null === $number || 0.0 === (float) $number ) ) {
	$number = (int) $stat['preview'];
}

if ( null !== $number && 0.0 === (float) $number && ! empty( $attributes['hideWhenZero'] ) ) {
	return;
}

$layout   = 'tile' === ( $attributes['layout'] ?? '' ) ? 'tile' : 'inline';
$position = in_array( $attributes['labelPosition'] ?? '', array( 'before', 'after', 'above', 'below', 'none' ), true ) ? $attributes['labelPosition'] : 'after';

$label = trim( wp_strip_all_tags( (string) ( $attributes['label'] ?? '' ) ) );
if ( '' === $label && null !== $stat['noun'] ) {
	$label = (string) call_user_func( $stat['noun'], (int) $number );
}
$label_part = null !== $number && '' !== $label && 'none' !== $position ? '<span class="clanbite-stat__label">' . esc_html( $label ) . '</span>' : '';
$stacked    = 'tile' === $layout || in_array( $position, array( 'above', 'below' ), true );

$value_html = null === $number
	? ''
	: '<span class="clanbite-stat__figure">' . esc_html( clanbite_format_stat( (float) $number, (string) $stat['format'], ! empty( $attributes['compact'] ) ) ) . '</span>';

// In running text the wording belongs to the number, inside the before and after text: "We have 12 topics and counting".
if ( ! $stacked && '' !== $value_html && '' !== $label_part ) {
	$value_html = 'before' === $position ? $label_part . ' ' . $value_html : $value_html . ' ' . $label_part;
	$label_part = '';
}

$inner = clanbite_block_affix_html( $attributes, $value_html, 'clanbite-stat' );
if ( '' === $inner ) {
	return;
}

$animate = ! empty( $attributes['animate'] ) && null !== $number && abs( (float) $number ) > 1 && ! $preview;

$value_part = '<span class="clanbite-stat__number">' . $inner . '</span>';
$body       = in_array( $position, array( 'before', 'above' ), true ) ? $label_part . ' ' . $value_part : $value_part . ' ' . $label_part;

if ( ! empty( $attributes['showIcon'] ) ) {
	$icon = trim( wp_strip_all_tags( (string) ( $attributes['icon'] ?? '' ) ) );
	$icon = '' !== $icon ? $icon : (string) $stat['icon'];
	if ( '' !== $icon ) {
		$body = '<span class="clanbite-stat__icon" aria-hidden="true">' . esc_html( $icon ) . '</span> ' . $body;
	}
}

$url = esc_url( (string) ( $attributes['linkUrl'] ?? '' ) );
$tag = '' !== $url ? 'a' : 'span';

$classes = array( 'clanbite-stat', 'clanbite-stat--' . $slug, 'is-layout-' . $layout, 'is-label-' . $position );
$align   = (string) ( $attributes['textAlign'] ?? '' );
if ( in_array( $align, array( 'left', 'center', 'right' ), true ) ) {
	$classes[] = 'has-text-align-' . $align;
}
$size = min( 200, absint( $attributes['valueSize'] ?? 0 ) );

$wrapper = get_block_wrapper_attributes(
	array(
		'class' => implode( ' ', $classes ),
		'style' => $size > 0 ? '--clanbite-stat-size:' . $size . 'px;' : '',
	)
);

$interactive = '';
if ( $animate ) {
	$interactive = ' data-wp-interactive="clanbite/stat" ' . wp_interactivity_data_wp_context(
		array(
			'target'  => (float) $number,
			'compact' => ! empty( $attributes['compact'] ),
		)
	) . ' data-wp-init="callbacks.countUp"';
}
?>
<div <?php echo $wrapper . $interactive; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>
	<<?php echo tag_escape( $tag ); ?> class="clanbite-stat__body"<?php echo '' !== $url ? ' href="' . esc_url( $url ) . '"' : ''; ?>>
		<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above. ?>
	</<?php echo tag_escape( $tag ); ?>>
</div>
