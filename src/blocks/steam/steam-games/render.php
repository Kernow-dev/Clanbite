<?php
/**
 * Server render for the Steam games block.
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
use Kernowdev\Clanbite\Steam\Visibility;

if ( ! function_exists( 'clanbite_steam_connected' ) || ! class_exists( Library::class ) ) {
	return;
}
$preview   = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$user_id   = function_exists( 'clanbite_player_blocks_resolve_subject_user_id' ) ? (int) clanbite_player_blocks_resolve_subject_user_id( $block ) : 0;
$viewer_id = get_current_user_id();
$layout    = 'list' === ( $attributes['layout'] ?? 'grid' ) ? 'list' : 'grid';
$sort      = in_array( $attributes['sort'] ?? 'recent', array( 'recent', 'played', 'name' ), true ) ? (string) $attributes['sort'] : 'recent';
$count     = max( 1, min( 48, (int) ( $attributes['count'] ?? 8 ) ) );

$games   = array();
$playing = null;
if ( $preview && ( 0 === $user_id || '' === clanbite_steam_get_steam_id( $user_id ) ) ) {
	// The editor shows how it looks; nothing here is stored.
	foreach ( array( 'Sample game one', 'Sample game two', 'Sample game three' ) as $i => $sample ) {
		$games[] = array(
			'appid'        => 0,
			'name'         => $sample,
			'url'          => '',
			'image'        => '',
			'hours'        => 120 - $i * 35,
			'recent_hours' => 0,
		);
	}
} elseif ( $user_id > 0 ) {
	$games = Library::games( $user_id, $viewer_id, $sort, $count );
	if ( ! empty( $attributes['showPlaying'] ) ) {
		$playing = Library::playing_now( $user_id, $viewer_id );
	}
}
if ( array() === $games && null === $playing ) {
	return;
}
$show_hours = ! empty( $attributes['showHours'] );
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'is-layout-' . $layout ), $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php if ( null !== $playing ) : ?>
		<p class="clanbite-steam-games__playing">
			<?php
			/* translators: %s: name of the game being played right now. */
			echo esc_html( sprintf( __( 'Playing %s now', 'clanbite' ), (string) $playing['name'] ) );
			?>
		</p>
	<?php endif; ?>
	<?php if ( array() !== $games ) : ?>
	<ul class="clanbite-steam-games__list" aria-label="<?php esc_attr_e( 'Steam games', 'clanbite' ); ?>">
		<?php foreach ( $games as $game ) : ?>
			<?php
			$inner = '';
			if ( '' !== (string) $game['image'] ) {
				$inner .= '<img class="clanbite-steam-games__picture" src="' . esc_url( (string) $game['image'] ) . '" alt="" loading="lazy" decoding="async"' . ( ! empty( $game['steam_image'] ) ? ' referrerpolicy="no-referrer"' : '' ) . '>';
			} elseif ( 'grid' === $layout ) {
				$inner .= '<span class="clanbite-steam-games__picture" aria-hidden="true"></span>';
			}
			$inner .= '<span class="clanbite-steam-games__name">' . esc_html( (string) $game['name'] ) . '</span>';
			$hours  = $show_hours && null !== ( $game['hours'] ?? null )
				/* translators: %s: number of hours. */
				? '<span class="clanbite-steam-games__hours">' . esc_html( sprintf( _n( '%s hour', '%s hours', (int) ceil( (float) $game['hours'] ), 'clanbite' ), clanbite_format_number( (float) $game['hours'], array( 'decimals' => $game['hours'] < 10 ? 1 : 0 ) ) ) ) . '</span>'
				: '';
			$allowed = array(
				'img'  => array(
					'class'          => true,
					'src'            => true,
					'alt'            => true,
					'loading'        => true,
					'decoding'       => true,
					'referrerpolicy' => true,
				),
				'span' => array(
					'class'       => true,
					'aria-hidden' => true,
				),
			);
			?>
			<li class="clanbite-steam-games__item">
				<?php if ( '' !== (string) $game['url'] ) : ?>
					<a class="clanbite-steam-games__link" href="<?php echo esc_url( (string) $game['url'] ); ?>"><?php echo wp_kses( $inner . $hours, $allowed ); ?></a>
				<?php else : ?>
					<?php echo wp_kses( $inner . $hours, $allowed ); ?>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
</div>
