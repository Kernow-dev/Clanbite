<?php
/**
 * Server render for the Referee desk block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Extensions\Matches\Referee_Desk;

if ( ! class_exists( Referee_Desk::class ) ) {
	return;
}
$preview = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$rows    = Referee_Desk::queue( get_current_user_id() );
if ( array() === $rows && $preview ) {
	$rows = array(
		array(
			'id'    => 0,
			'title' => __( 'Sample match', 'clanbite' ),
			'url'   => '#',
			'teams' => __( 'Red Wolves – Blue Hawks', 'clanbite' ),
			'state' => 'disputed',
			'group' => '0',
			'label' => __( 'Result disputed', 'clanbite' ),
			'note'  => __( 'The two teams reported different scores.', 'clanbite' ),
			'when'  => time() - 3 * HOUR_IN_SECONDS,
		),
	);
}
$html = Referee_Desk::html( $rows );
if ( '' === $html ) {
	return;
}
$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-referee-desk' ), $block );
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php echo wp_kses_post( $html ); ?>
</div>
