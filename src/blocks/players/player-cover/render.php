<?php
/**
 * PHP file to use when rendering the block type on the server to show on the front end.
 *
 * The following variables are exposed to the file:
 *     $attributes (array): The block attributes.
 *     $content (string): The block default content.
 *     $block (WP_Block): The block instance.
 *
 * @see https://github.com/WordPress/gutenberg/blob/trunk/docs/reference-guides/block-api/block-metadata.md#render
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$user_id = function_exists( 'clanbite_player_blocks_resolve_subject_user_id' )
	? (int) clanbite_player_blocks_resolve_subject_user_id( $block )
	: 0;

if ( ! $user_id ) {
	return '';
}

$cover_image = clanbite_players_get_display_cover( $user_id );
$has_cover   = (bool) $cover_image;

$background_position_x = round( clanbite_players_get_display_cover_position_x( $user_id ) * 100 ) . '%';
$background_position_y = round( clanbite_players_get_display_cover_position_y( $user_id ) * 100 ) . '%';

$object_position = $background_position_x . ' ' . $background_position_y;

// Zoom (1 to 4) scales the image around the same focal point; the clip around it hides the overflow.
$cover_zoom  = clanbite_players_get_display_cover_zoom( $user_id );
$cover_style = 'object-position: ' . $object_position . ';';
if ( $cover_zoom > 1.0 ) {
	$cover_style .= ' transform: scale(' . round( $cover_zoom, 3 ) . '); transform-origin: ' . $object_position . ';';
}

$position = $attributes['contentPosition'] ?? 'center center';

// Map human-readable 'bottom center' -> 'is-position-bottom-center'.
$position_class = 'is-position-' . str_replace( ' ', '-', strtolower( (string) $position ) );

$min_h = '220px';
if ( isset( $attributes['minHeight'] ) && (int) $attributes['minHeight'] > 0 ) {
	$unit  = isset( $attributes['minHeightUnit'] ) ? (string) $attributes['minHeightUnit'] : 'px';
	$unit  = preg_match( '/^(px|em|rem|vh|vw|%)$/', $unit ) ? $unit : 'px';
	$min_h = (int) $attributes['minHeight'] . $unit;
}

$cover_alt = sprintf(
	/* translators: %s: Player display name. */
	__( '%s\'s player cover', 'clanbite' ),
	clanbite_players_get_display_name( $user_id )
);

if ( ! $has_cover ) {
	$wrapper_attributes = get_block_wrapper_attributes(
		array(
			'class' => $position_class . ' clanbite-player-cover-block clanbite-cover-block clanbite-cover clanbite-cover--player clanbite-cover--placeholder',
			'style' => sprintf( 'min-height:%s;', $min_h ),
		),
		$block
	);
	$cover_placeholder  = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
	ob_start();
	?>
	<?php clanbite_echo_block_fragment_html( '<div ' . trim( (string) $wrapper_attributes ) . '>' ); ?>
	<div class="clanbite-cover__media-clip">
		<img
			class="clanbite-cover__media clanbite-cover__media--empty"
			src="<?php echo esc_url( $cover_placeholder ); ?>"
			alt="<?php echo esc_attr( $cover_alt ); ?>"
			loading="lazy"
			decoding="async"
		/>
	</div>
	<div class="clanbite-cover__content">
		<?php echo wp_kses( $content, clanbite_block_fragment_allowed_html() ); ?>
	</div>
</div>
	<?php
	echo wp_kses( (string) ob_get_clean(), clanbite_block_fragment_allowed_html() );
	return;
}

clanbite_enqueue_live_media();

$wrapper_attributes = get_block_wrapper_attributes(
	array(
		'class'                    => $position_class . ' clanbite-player-cover-block clanbite-cover-block clanbite-cover clanbite-cover--player',
		'data-clanbite-cover-type' => 'player',
		'data-clanbite-cover-id'   => (string) $user_id,
	),
	$block
);

ob_start();
?>
<?php clanbite_echo_block_fragment_html( '<div ' . trim( (string) $wrapper_attributes ) . '>' ); ?>
	<div class="clanbite-cover__media-clip">
		<img
			class="clanbite-cover__media"
			style="<?php echo esc_attr( $cover_style ); ?>"
			src="<?php echo esc_url( $cover_image ); ?>"
			alt="<?php echo esc_attr( $cover_alt ); ?>"
			<?php echo function_exists( 'clanbite_cover_image_attributes' ) ? clanbite_cover_image_attributes( (int) clanbite_players_get_display_cover_id( $user_id ), (string) $cover_image, (float) $cover_zoom ) : 'loading="lazy" decoding="async"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the helper. ?>
		/>
	</div>
	<div class="clanbite-cover__content">
		<?php echo wp_kses( $content, clanbite_block_fragment_allowed_html() ); ?>
	</div>
</div>
<?php
echo wp_kses( (string) ob_get_clean(), clanbite_block_fragment_allowed_html() );
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals
