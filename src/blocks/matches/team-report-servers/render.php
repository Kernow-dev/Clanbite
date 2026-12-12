<?php
/**
 * Server render for the Team reporting servers block.
 *
 * Shows only to a manager of the team, while the site owner allows team servers. The list itself is loaded by view.js from the
 * REST routes, which check the same things again.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Extensions\Matches\Report_Sources;
use Kernowdev\Clanbite\Extensions\Matches\Team_Feed_Push;
use Kernowdev\Clanbite\Extensions\Matches\Team_Report_Sources;

if ( ! class_exists( Report_Sources::class ) || ! function_exists( 'clanbite_teams_user_can_manage' ) ) {
	return;
}
$team = (int) ( $attributes['teamId'] ?? 0 );
$team = $team > 0 ? $team : (int) get_query_var( 'clanbite_feed_team_id' );
if ( $team < 1 && 'clanbite_team' === ( $block->context['postType'] ?? '' ) ) {
	$team = (int) ( $block->context['postId'] ?? 0 );
}
if ( $team < 1 || 'clanbite_team' !== get_post_type( $team ) || ! is_user_logged_in() || ! ( Report_Sources::teams_may_add() || Team_Feed_Push::enabled() ) || ! clanbite_teams_user_can_manage( $team ) ) {
	return;
}
wp_enqueue_script( 'wp-hooks' );
clanbite_enqueue_time();
clanbite_enqueue_confirm();
$servers = Report_Sources::teams_may_add();
$push    = Team_Feed_Push::enabled();
$attrs   = array(
	'class'        => 'clanbite-team-servers',
	'data-team-id' => (string) $team,
	'data-nonce'   => wp_create_nonce( 'wp_rest' ),
);
if ( $servers ) {
	$attrs['data-endpoint'] = esc_url_raw( rest_url( 'clanbite/v1/teams/' . $team . '/report-sources' ) );
	$attrs['data-limit']    = (string) Team_Report_Sources::LIMIT;
}
if ( $push ) {
	$attrs['data-push-endpoint'] = esc_url_raw( rest_url( 'clanbite/v1/teams/' . $team . '/feed-subscribers' ) );
	$attrs['data-push-limit']    = (string) Team_Feed_Push::LIMIT;
}
$wrapper = get_block_wrapper_attributes( $attrs, $block );
$id      = (string) $team;
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php if ( $servers ) : ?>
		<section aria-labelledby="clanbite-team-servers-title-<?php echo esc_attr( $id ); ?>">
			<h2 class="clanbite-team-servers__title" id="clanbite-team-servers-title-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Reporting servers', 'clanbite' ); ?></h2>
			<p class="clanbite-team-servers__note"><?php esc_html_e( 'A game server or bot you add here can send your team’s scores and events to your matches as they happen. Its reports count as your team’s own scoring, never as the official result.', 'clanbite' ); ?></p>
			<div class="clanbite-team-servers__body" data-part="body" aria-live="polite"></div>
		</section>
	<?php endif; ?>
	<?php if ( $push ) : ?>
		<section aria-labelledby="clanbite-team-push-title-<?php echo esc_attr( $id ); ?>">
			<h2 class="clanbite-team-servers__title" id="clanbite-team-push-title-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Send updates to other sites', 'clanbite' ); ?></h2>
			<p class="clanbite-team-servers__note"><?php esc_html_e( 'Give the address of a website or bot and this site sends it your team’s feed updates within seconds, signed with a secret only you see. It receives only what visitors can already read in your feed.', 'clanbite' ); ?></p>
			<div class="clanbite-team-servers__body" data-part="push" aria-live="polite"></div>
		</section>
	<?php endif; ?>
	<noscript><p><?php esc_html_e( 'This needs JavaScript.', 'clanbite' ); ?></p></noscript>
</div>
