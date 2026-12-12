<?php
/**
 * Server render for the Match arrangements block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Extensions\Matches\Games;
use Kernowdev\Clanbite\Extensions\Teams\Challenge_Thread_Tab;
use Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads;

$preview  = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$match_id = (int) ( $block->context['postId'] ?? 0 );
$match_id = $match_id > 0 && 'clanbite_match' === get_post_type( $match_id ) ? $match_id : 0;
$matches  = function_exists( 'clanbite_matches' ) ? clanbite_matches() : null;
if ( $match_id && ( ! $matches || ! $matches->viewer_can_see_match( get_post( $match_id ), get_current_user_id() ) ) ) {
	return;
}
$host    = $match_id ? (string) get_post_meta( $match_id, 'clanbite_match_host_side', true ) : '';
$details = $match_id ? get_post_meta( $match_id, 'clanbite_match_agreed_details', true ) : array();
$details = is_array( $details ) ? $details : array();
$link    = '';
if ( $match_id && class_exists( Challenge_Threads::class ) && is_user_logged_in() ) {
	$thread = Challenge_Threads::by_match( $match_id );
	$side   = $thread ? Challenge_Threads::side_of( $thread, get_current_user_id() ) : '';
	if ( $thread && '' !== $side ) {
		$link = Challenge_Thread_Tab::thread_url( 'a' === $side ? (int) $thread['local_team_id'] : (int) $thread['peer_team_id'], (int) $thread['id'] );
	}
}
$played   = $match_id && class_exists( \Kernowdev\Clanbite\Extensions\Matches\Games::class ) ? \Kernowdev\Clanbite\Extensions\Matches\Games::for_match( $match_id ) : array();
$what     = array();
$game_url = '';
if ( ! empty( $played['game'] ) ) {
	$what[ __( 'Game', 'clanbite' ) ] = (string) $played['game']['name'];
	$game_url                         = (string) $played['game']['url'];
}
if ( ! empty( $played['mode'] ) ) {
	$what[ __( 'Game mode', 'clanbite' ) ] = (string) $played['mode'];
}
if ( ! empty( $played['map'] ) ) {
	$what[ __( 'Map', 'clanbite' ) ] = (string) $played['map'];
}
$details   = $what + $details;
$host_text = '';
if ( 'neutral' === $host ) {
	$host_text = __( 'Played on a neutral server.', 'clanbite' );
} elseif ( in_array( $host, array( 'home', 'away' ), true ) ) {
	$team_key = 'home' === $host ? 'clanbite_match_home_team_id' : 'clanbite_match_away_team_id';
	$team     = (int) get_post_meta( $match_id, $team_key, true );
	$name     = $team > 0 ? clanbite_get_team_name( $team, array( 'context' => 'match' ) ) : (string) get_post_meta( $match_id, 'clanbite_match_away_external_label', true );
	/* translators: %s: team name. */
	$host_text = '' !== $name ? sprintf( __( 'Hosted by %s.', 'clanbite' ), $name ) : '';
}
if ( '' === $host_text && array() === $details && '' === $link && $preview ) {
	$host_text = __( 'Hosted by the home team.', 'clanbite' );
	$details   = array( __( 'Map', 'clanbite' ) => __( 'Sample map', 'clanbite' ) );
}
if ( '' === $host_text && array() === $details && '' === $link ) {
	return;
}
$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-match-arrangements' ), $block );
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php if ( '' !== $host_text ) : ?>
		<p class="clanbite-match-arrangements__host"><?php echo esc_html( $host_text ); ?></p>
	<?php endif; ?>
	<?php if ( array() !== $details ) : ?>
		<dl class="clanbite-match-arrangements__details">
			<?php foreach ( $details as $label => $value ) : ?>
				<div>
					<dt><?php echo esc_html( (string) $label ); ?></dt>
					<dd>
						<?php if ( ! empty( $game_url ) && __( 'Game', 'clanbite' ) === (string) $label ) : ?>
							<a href="<?php echo esc_url( $game_url ); ?>"><?php echo esc_html( (string) $value ); ?></a>
						<?php else : ?>
							<?php echo esc_html( (string) $value ); ?>
						<?php endif; ?>
					</dd>
				</div>
			<?php endforeach; ?>
		</dl>
	<?php endif; ?>
	<?php if ( '' !== $link ) : ?>
		<p class="clanbite-match-arrangements__link"><a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Open the conversation with the other team', 'clanbite' ); ?></a></p>
	<?php endif; ?>
</div>
