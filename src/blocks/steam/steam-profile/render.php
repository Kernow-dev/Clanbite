<?php
/**
 * Server render for the Steam profile block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Steam\Library;

if ( ! function_exists( 'clanbite_steam_connected' ) || ! class_exists( Library::class ) ) {
	return;
}
$preview   = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$user_id   = function_exists( 'clanbite_player_blocks_resolve_subject_user_id' ) ? (int) clanbite_player_blocks_resolve_subject_user_id( $block ) : 0;
$viewer_id = get_current_user_id();

$profile = null;
$playing = null;
if ( $preview && ( 0 === $user_id || '' === clanbite_steam_get_steam_id( $user_id ) ) ) {
	$profile = array(
		'persona' => __( 'Sample player', 'clanbite' ),
		'url'     => '',
		'level'   => 25,
	);
} elseif ( $user_id > 0 ) {
	$profile = Library::profile( $user_id, $viewer_id );
	$playing = ! empty( $attributes['showPlaying'] ) ? Library::playing_now( $user_id, $viewer_id ) : null;
}
if ( null === $profile && null === $playing ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( array(), $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php if ( null !== $profile ) : ?>
		<p class="clanbite-steam-profile__name">
			<?php if ( '' !== (string) $profile['url'] ) : ?>
				<a href="<?php echo esc_url( (string) $profile['url'] ); ?>" rel="noopener" target="_blank"><?php echo esc_html( (string) $profile['persona'] ); ?></a>
			<?php else : ?>
				<?php echo esc_html( (string) $profile['persona'] ); ?>
			<?php endif; ?>
		</p>
		<?php if ( ! empty( $attributes['showLevel'] ) && null !== $profile['level'] ) : ?>
			<p class="clanbite-steam-profile__meta">
				<?php
				/* translators: %s: Steam level. */
				echo esc_html( sprintf( __( 'Steam level %s', 'clanbite' ), clanbite_format_number( (int) $profile['level'] ) ) );
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( null !== $playing ) : ?>
		<p class="clanbite-steam-profile__meta">
			<?php
			/* translators: %s: name of the game being played right now. */
			echo esc_html( sprintf( __( 'Playing %s now', 'clanbite' ), (string) $playing['name'] ) );
			?>
		</p>
	<?php endif; ?>
</div>
