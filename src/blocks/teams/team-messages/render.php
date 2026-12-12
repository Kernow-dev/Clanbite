<?php
/**
 * Server render for the Team messages block.
 *
 * Shows only to the team's captains. The conversations themselves are loaded by view.js from the REST routes, which check who is
 * asking again.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

if ( ! function_exists( 'clanbite_teams_user_can_manage' ) || ! is_user_logged_in() ) {
	return;
}
$team = (int) ( $attributes['teamId'] ?? 0 );
$team = $team > 0 ? $team : (int) get_query_var( 'clanbite_messages_team_id' );
if ( $team < 1 && 'clanbite_team' === ( $block->context['postType'] ?? '' ) ) {
	$team = (int) ( $block->context['postId'] ?? 0 );
}
if ( $team < 1 || 'clanbite_team' !== get_post_type( $team ) || ! clanbite_teams_user_can_manage( $team ) ) {
	return;
}
wp_enqueue_script( 'wp-hooks' );
clanbite_enqueue_time();
clanbite_enqueue_confirm();
// Instant delivery when the site has a realtime transport (a no-op otherwise: the conversation then polls).
clanbite_enqueue_realtime();
// "Sam is typing…" in the conversation (a no-op without a realtime transport).
clanbite_enqueue_typing();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which conversation to open.
$open    = isset( $_GET['thread'] ) ? absint( wp_unslash( $_GET['thread'] ) ) : 0;
$wrapper = get_block_wrapper_attributes(
	array(
		'class'         => 'clanbite-messages',
		'data-team-id'  => (string) $team,
		'data-rest'     => esc_url_raw( rest_url( 'clanbite/v1/' ) ),
		'data-nonce'    => wp_create_nonce( 'wp_rest' ),
		'data-open'     => (string) $open,
		'data-is-admin' => current_user_can( 'manage_options' ) ? '1' : '0',
		/**
		 * Filters how often (in seconds) the Messages tab checks for new messages while it is open. 0 turns checking off.
		 *
		 * @since 1.13.1
		 *
		 * @param int $seconds Default 8.
		 */
		'data-poll'     => (string) max( 0, (int) apply_filters( 'clanbite_challenge_thread_poll_seconds', 8 ) ),
	),
	$block
);
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<div class="clanbite-messages__list-pane" data-part="list" aria-label="<?php esc_attr_e( 'Conversations', 'clanbite' ); ?>"></div>
	<div class="clanbite-messages__thread-pane" data-part="thread" aria-live="off"></div>
	<noscript><p><?php esc_html_e( 'Messages need JavaScript.', 'clanbite' ); ?></p></noscript>
</div>
