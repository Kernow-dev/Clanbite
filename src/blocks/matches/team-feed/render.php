<?php
/**
 * Server render for the Team feed block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Extensions\Matches\Team_Feed;

$matches = function_exists( 'clanbite_matches' ) ? clanbite_matches() : null;
if ( ! $matches || ! class_exists( Team_Feed::class ) ) {
	return;
}
$preview = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$team    = (int) ( $attributes['teamId'] ?? 0 );
$team    = $team > 0 ? $team : (int) get_query_var( 'clanbite_feed_team_id' );
if ( $team < 1 && 'clanbite_team' === ( $block->context['postType'] ?? '' ) ) {
	$team = (int) ( $block->context['postId'] ?? 0 );
}
if ( ( $team < 1 || 'publish' !== get_post_status( $team ) ) && $preview ) {
	$found = get_posts(
		array(
			'post_type'   => 'clanbite_team',
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	$team  = $found ? (int) $found[0] : 0;
}
if ( $team < 1 || 'clanbite_team' !== get_post_type( $team ) || 'publish' !== get_post_status( $team ) ) {
	if ( $preview ) {
		echo '<p>' . esc_html__( 'The team’s feed shows here.', 'clanbite' ) . '</p>';
	}
	return;
}

$paging = Team_Feed::paging( (array) $attributes );
// Without JavaScript the page links are real addresses (`?feed_page=2`).
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a page number to show.
$page = 'pages' === $paging['mode'] && isset( $_GET['feed_page'] ) ? max( 1, absint( wp_unslash( $_GET['feed_page'] ) ) ) : 1;
$feed = ( new Team_Feed( $matches ) )->build( $team, get_current_user_id(), 0, $paging['perPage'], $page );
// Instant news when the site has a realtime transport (a no-op otherwise: the feed then polls).
clanbite_enqueue_realtime();
$wrapper = get_block_wrapper_attributes(
	array(
		'class'                       => 'clanbite-team-feed is-paging-' . $paging['mode'],
		'data-team-id'                => (string) $team,
		'data-clanbite-feed-endpoint' => esc_url_raw( rest_url( 'clanbite/v1/teams/' . $team . '/feed' ) ),
		'data-key'                    => wp_create_nonce( 'clanbite_team_feed_' . $team ),
		'data-nonce'                  => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
		'data-mode'                   => $paging['mode'],
		'data-per-page'               => (string) $paging['perPage'],
		'data-page'                   => (string) $feed['page'],
		'data-pages'                  => (string) $feed['pages'],
		'data-previous'               => __( 'Previous', 'clanbite' ),
		'data-next'                   => __( 'Next', 'clanbite' ),
		/* translators: %d: number of entries. */
		'data-loaded'                 => __( '%d more entries loaded.', 'clanbite' ),
		/* translators: 1: page number, 2: number of pages. */
		'data-page-of'                => __( 'Page %1$d of %2$d', 'clanbite' ),
	),
	$block
);
$list    = Team_Feed::list_html( $feed );
$top     = Team_Feed::top_html( $feed );
$more    = $feed['page'] < $feed['pages'];
$base    = remove_query_arg( 'feed_page' );
$buttons = static function ( int $current, int $total ): array {
	$show = array_unique( array_filter( array( 1, $current - 1, $current, $current + 1, $total ), static fn( int $n ): bool => $n >= 1 && $n <= $total ) );
	sort( $show );

	return $show;
};
?>
<section <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>
	<div class="clanbite-team-feed__top" data-part="top"><?php echo $top; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Team_Feed. ?></div>
	<h3 class="clanbite-team-feed__heading" data-part="heading"<?php echo '' === $list ? ' hidden' : ''; ?>><?php esc_html_e( 'Latest', 'clanbite' ); ?></h3>
	<ol class="clanbite-team-feed__entries" data-part="list" tabindex="-1"><?php echo $list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Team_Feed. ?></ol>
	<?php if ( '' === $list && '' === $top ) : ?>
		<p><?php esc_html_e( 'Nothing to report yet.', 'clanbite' ); ?></p>
	<?php endif; ?>

	<?php if ( 'pages' === $paging['mode'] && $feed['pages'] > 1 ) : ?>
		<nav class="clanbite-team-feed__pages" data-part="pages" aria-label="<?php esc_attr_e( 'Feed pages', 'clanbite' ); ?>">
			<?php if ( $feed['page'] > 1 ) : ?>
				<a class="wp-element-button clanbite-button clanbite-button--ghost" rel="prev" data-page="<?php echo esc_attr( (string) ( $feed['page'] - 1 ) ); ?>" href="<?php echo esc_url( add_query_arg( 'feed_page', $feed['page'] - 1, $base ) ); ?>"><?php esc_html_e( 'Previous', 'clanbite' ); ?></a>
			<?php endif; ?>
			<?php
			$last = 0;
			foreach ( $buttons( $feed['page'], $feed['pages'] ) as $n ) :
				if ( $n - $last > 1 ) {
					echo '<span class="clanbite-team-feed__gap" aria-hidden="true">…</span>';
				}
				$last = $n;
				?>
				<a class="wp-element-button clanbite-button clanbite-button--ghost clanbite-team-feed__page" data-page="<?php echo esc_attr( (string) $n ); ?>" href="<?php echo esc_url( add_query_arg( 'feed_page', $n, $base ) ); ?>"<?php echo $n === $feed['page'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( (string) $n ); ?></a>
			<?php endforeach; ?>
			<?php if ( $more ) : ?>
				<a class="wp-element-button clanbite-button clanbite-button--ghost" rel="next" data-page="<?php echo esc_attr( (string) ( $feed['page'] + 1 ) ); ?>" href="<?php echo esc_url( add_query_arg( 'feed_page', $feed['page'] + 1, $base ) ); ?>"><?php esc_html_e( 'Next', 'clanbite' ); ?></a>
			<?php endif; ?>
		</nav>
	<?php elseif ( $more ) : ?>
		<p class="clanbite-team-feed__more" data-part="more">
			<a class="wp-element-button clanbite-button clanbite-button--ghost" data-page="<?php echo esc_attr( (string) ( $feed['page'] + 1 ) ); ?>" href="<?php echo esc_url( add_query_arg( 'feed_page', $feed['page'] + 1, $base ) ); ?>"><?php esc_html_e( 'Load more', 'clanbite' ); ?></a>
		</p>
	<?php endif; ?>
	<p class="screen-reader-text" role="status" data-part="status"></p>
</section>
