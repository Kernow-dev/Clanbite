<?php
/**
 * Server render for the Reports queue block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Reports\Queue_View;
use Kernowdev\Clanbite\Reports\Service;

$user_id = get_current_user_id();

wp_enqueue_style( 'clanbite-buttons' );

if ( $user_id < 1 ) {
	$body = '<p>' . esc_html__( 'Sign in to see reports.', 'clanbite' ) . ' <a href="' . esc_url( wp_login_url( (string) get_permalink() ) ) . '">' . esc_html__( 'Sign in', 'clanbite' ) . '</a></p>';
} elseif ( ! Service::can_access_queue( $user_id ) ) {
	$body = '<p>' . esc_html__( 'You do not have access to reports.', 'clanbite' ) . '</p>';
} else {
	// The page's own address, without this queue's filters, so the filters and paging build on it.
	$base = remove_query_arg(
		array( Queue_View::ARG_STATUS, Queue_View::ARG_TYPE, Queue_View::ARG_PAGE, Queue_View::ARG_NOTICE ),
		is_singular() ? (string) get_permalink() : home_url( add_query_arg( array() ) )
	);
	ob_start();
	Queue_View::render( $user_id, $base, 'front' );
	$body = (string) ob_get_clean();
}
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'clanbite-reports is-front' ), $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in Queue_View or above. ?>
</div>
