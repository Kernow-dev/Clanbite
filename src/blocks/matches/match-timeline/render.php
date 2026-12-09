<?php
/**
 * Server render for the Match timeline block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Extensions\Matches\Match_Events_View;

$preview  = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$match_id = (int) ( $block->context['postId'] ?? 0 );
$match_id = $match_id > 0 && 'clanbite_match' === get_post_type( $match_id ) ? $match_id : 0;
$matches  = function_exists( 'clanbite_matches' ) ? clanbite_matches() : null;
$view     = null;
if ( $match_id && $matches && $matches->viewer_can_see_match( get_post( $match_id ), get_current_user_id() ) ) {
	$view = Match_Events_View::view( $match_id, get_current_user_id() );
}
$html = $view ? Match_Events_View::html( $view ) : '';

if ( '' === $html && $preview && class_exists( Match_Events_View::class ) ) {
	$sample = static fn( string $title, string $kind, string $side, int $points ): array => array(
		'title'  => $title,
		'kind'   => $kind,
		'side'   => $side,
		'player' => null,
		'points' => $points,
		'period' => 1,
		'clock'  => 0,
		'note'   => '',
		'time'   => time(),
	);
	$html   = Match_Events_View::html(
		array(
			'teams'      => array(
				'home' => array( 'name' => __( 'Home team', 'clanbite' ) ),
				'away' => array( 'name' => __( 'Away team', 'clanbite' ) ),
			),
			'score'      => array(
				'home' => 2,
				'away' => 1,
			),
			'phase'      => 'live',
			'unofficial' => false,
			'serverLog'  => array(),
			'events'     => array(
				$sample( __( 'Match started', 'clanbite' ), 'start', '', 0 ),
				$sample( __( 'Score', 'clanbite' ), 'score', 'home', 2 ),
				$sample( __( 'Score', 'clanbite' ), 'score', 'away', 1 ),
			),
		)
	);
}

$follow = $view && $view['follow'];
// Nothing to show and nothing coming: print nothing.
if ( '' === $html && ! $follow ) {
	return;
}

// Instant news when the site has a realtime transport (a no-op otherwise: the page then polls).
if ( $follow ) {
	clanbite_enqueue_realtime();
}

$extra = array(
	'class'                         => 'clanbite-match-timeline',
	'data-match-id'                 => (string) $match_id,
	'data-clanbite-events-endpoint' => esc_url_raw( rest_url( 'clanbite/v1/matches/' . $match_id . '/events' ) ),
	'data-nonce'                    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
	'data-follow'                   => $follow ? '1' : '0',
);
if ( '' === $html ) {
	$extra['hidden'] = 'hidden';
}
$wrapper = get_block_wrapper_attributes( $extra, $block );
?>
<section <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>
	<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Match_Events_View::html(). ?>
</section>
