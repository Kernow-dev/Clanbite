<?php
/**
 * Shared server markup for the Team games and Player games blocks.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'clanbite_games_block_html' ) ) {
	/**
	 * The markup of a block that lists a team's or a player's games. It only shows them: players choose theirs under Profile → Games in
	 * their settings, and team captains on the team's manage page (see {@see clanbite_games_editor_html()}).
	 *
	 * @param string               $kind       `team` or `player`.
	 * @param int                  $id         Team post ID, or user ID.
	 * @param array<int, array>    $games      Games to show.
	 * @param array<string, mixed> $attributes Block attributes (`display`, `size`).
	 * @param bool                 $editable   Ignored. The list used to be editable on the page; editing now lives in settings.
	 * @param WP_Block|null        $block      The block.
	 * @return string Empty when there is nothing to show.
	 */
	function clanbite_games_block_html( string $kind, int $id, array $games, array $attributes, bool $editable, $block ): string {
		unset( $editable );
		if ( array() === $games ) {
			return '';
		}
		$display = in_array( $attributes['display'] ?? 'logo', array( 'logo', 'name', 'both' ), true ) ? (string) $attributes['display'] : 'logo';
		$size    = max( 24, min( 160, (int) ( $attributes['size'] ?? 48 ) ) );
		$data    = array(
			'class' => 'clanbite-games-block is-display-' . $display,
			'style' => '--clanbite-team-game-size:' . $size . 'px;',
		);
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
</div>
		<?php

		return (string) ob_get_clean();
	}
}

if ( ! function_exists( 'clanbite_games_editor_html' ) ) {
	/**
	 * The panel where a player or a team's captains choose the games: search the site's games, add one, remove one, or ask the site owner
	 * for a game that is not there. Changes save as they are made, so it needs no Save button. Use it in a settings or manage screen, never
	 * on a public page.
	 *
	 * @since 1.15.0
	 *
	 * @param string $kind `player` (the signed-in member) or `team`.
	 * @param int    $id   Team post ID (ignored for `player`).
	 * @return string The panel, or an empty string when the viewer may not change this list.
	 */
	function clanbite_games_editor_html( string $kind, int $id = 0 ): string {
		$games_class = \Kernowdev\Clanbite\Extensions\Matches\Games::class;
		if ( ! class_exists( $games_class ) || ! is_user_logged_in() ) {
			return '';
		}
		if ( 'team' === $kind ) {
			if ( $id < 1 || ! function_exists( 'clanbite_teams_user_can_manage' ) || ! clanbite_teams_user_can_manage( $id ) ) {
				return '';
			}
			$games = $games_class::for_team( $id );
		} else {
			$kind  = 'player';
			$id    = get_current_user_id();
			$games = $games_class::for_player( $id );
		}

		$path  = clanbite()->path . 'assets/dist/js/clanbite-games-editor';
		$asset = is_readable( $path . '.asset.php' ) ? include $path . '.asset.php' : array();
		wp_enqueue_script(
			'clanbite-games-editor',
			clanbite()->url . 'assets/dist/js/clanbite-games-editor.js',
			array_values( array_unique( array_merge( (array) ( $asset['dependencies'] ?? array() ), array( 'wp-hooks', 'wp-i18n' ) ) ) ),
			(string) ( $asset['version'] ?? '1.15.0' ),
			true
		);
		wp_set_script_translations( 'clanbite-games-editor', 'clanbite', clanbite()->path . 'languages' );
		wp_enqueue_style( 'clanbite-tokens' );
		wp_enqueue_style( 'clanbite-buttons' );
		wp_enqueue_style( 'clanbite-games-editor', clanbite()->url . 'assets/dist/css/clanbite-games-editor.css', array( 'clanbite-tokens' ), (string) ( $asset['version'] ?? '1.15.0' ) );

		$data  = array(
			'data-kind'    => $kind,
			'data-id'      => (string) $id,
			'data-size'    => '32',
			'data-display' => 'both',
			'data-rest'    => esc_url_raw( rest_url( 'clanbite/v1/' ) ),
			'data-nonce'   => wp_create_nonce( 'wp_rest' ),
			'data-games'   => (string) wp_json_encode(
				array_values(
					array_map(
						static fn( array $game ): array => array(
							'id'    => (int) $game['id'],
							'name'  => (string) $game['name'],
							'image' => $games_class::image_url( $game, 'thumbnail' ),
							'url'   => (string) $game['url'],
						),
						$games
					)
				)
			),
		);
		$attrs = '';
		foreach ( $data as $name => $value ) {
			$attrs .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}

		return '<div class="clanbite-games-editor clanbite-games-block"' . $attrs . '>'
			. '<ul class="clanbite-team-games" data-part="list" aria-label="' . esc_attr__( 'Games', 'clanbite' ) . '"></ul>'
			. '<div class="clanbite-games-block__editor" data-part="editor"></div>'
			. '</div>';
	}
}
