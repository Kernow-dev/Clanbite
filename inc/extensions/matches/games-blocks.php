<?php
/**
 * Shared server markup for the Team games and Player games blocks.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'clanbite_games_block_html' ) ) {
	/**
	 * The markup of a block that lists a team's or a player's games, with the editing panel when the viewer may change them.
	 *
	 * @param string               $kind       `team` or `player`.
	 * @param int                  $id         Team post ID, or user ID.
	 * @param array<int, array>    $games      Games to show.
	 * @param array<string, mixed> $attributes Block attributes (`display`, `size`).
	 * @param bool                 $editable   Whether the viewer may change the list.
	 * @param WP_Block|null        $block      The block.
	 * @return string Empty when there is nothing to show and nothing to edit.
	 */
	function clanbite_games_block_html( string $kind, int $id, array $games, array $attributes, bool $editable, $block ): string {
		if ( array() === $games && ! $editable ) {
			return '';
		}
		$display = in_array( $attributes['display'] ?? 'logo', array( 'logo', 'name', 'both' ), true ) ? (string) $attributes['display'] : 'logo';
		$size    = max( 24, min( 160, (int) ( $attributes['size'] ?? 48 ) ) );
		$data    = array(
			'class'        => 'clanbite-games-block is-display-' . $display,
			'style'        => '--clanbite-team-game-size:' . $size . 'px;',
			'data-kind'    => $kind,
			'data-id'      => (string) $id,
			'data-size'    => (string) $size,
			'data-display' => $display,
		);
		if ( $editable ) {
			wp_enqueue_script( 'wp-hooks' );
			$data['data-rest']  = esc_url_raw( rest_url( 'clanbite/v1/' ) );
			$data['data-nonce'] = wp_create_nonce( 'wp_rest' );
			$data['data-games'] = (string) wp_json_encode(
				array_values(
					array_map(
						static fn( array $game ): array => array(
							'id'    => (int) $game['id'],
							'name'  => (string) $game['name'],
							'image' => \Kernowdev\Clanbite\Extensions\Matches\Games::image_url( $game, 'thumbnail' ),
							'url'   => (string) $game['url'],
						),
						$games
					)
				)
			);
			wp_enqueue_style( 'clanbite-buttons' );
		}
		$wrapper = get_block_wrapper_attributes( $data, $block );
		$allowed = array(
			'img'  => array(
				'class'    => true,
				'src'      => true,
				'alt'      => true,
				'width'    => true,
				'height'   => true,
				'loading'  => true,
				'decoding' => true,
			),
			'span' => array( 'class' => true ),
		);
		ob_start();
		?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<ul class="clanbite-team-games" data-part="list" aria-label="<?php esc_attr_e( 'Games', 'clanbite' ); ?>">
		<?php foreach ( $games as $game ) : ?>
			<?php
			$image = 'name' === $display ? '' : \Kernowdev\Clanbite\Extensions\Matches\Games::image_url( $game, 'medium' );
			$inner = '';
			if ( '' !== $image ) {
				$inner .= sprintf( '<img class="clanbite-team-games__logo" src="%s" alt="%s" width="%d" height="%d" loading="lazy" decoding="async">', esc_url( $image ), 'both' === $display ? '' : esc_attr( (string) $game['name'] ), $size, $size );
			}
			if ( '' === $image || 'both' === $display || 'name' === $display ) {
				$inner .= '<span class="clanbite-team-games__name">' . esc_html( (string) $game['name'] ) . '</span>';
			}
			?>
			<li class="clanbite-team-games__item">
				<?php if ( '' !== (string) $game['url'] ) : ?>
					<a class="clanbite-team-games__link" href="<?php echo esc_url( (string) $game['url'] ); ?>"><?php echo wp_kses( $inner, $allowed ); ?></a>
				<?php else : ?>
					<?php echo wp_kses( $inner, $allowed ); ?>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
		<?php if ( $editable ) : ?>
		<details class="clanbite-games-block__edit">
			<summary><?php esc_html_e( 'Edit games', 'clanbite' ); ?></summary>
			<div class="clanbite-games-block__editor" data-part="editor"></div>
		</details>
	<?php endif; ?>
</div>
		<?php

		return (string) ob_get_clean();
	}
}
