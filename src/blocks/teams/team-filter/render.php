<?php
/**
 * Server render for the Team filter block.
 *
 * A plain GET form: it reloads the page with `?game=` and `?country=`, which a Team list on the same page reads. It works without
 * JavaScript and a filtered address can be shared.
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

$preview   = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$show_game = class_exists( Games::class ) && ! empty( $attributes['showGame'] ) && Games::count() > 0;
// With a few games, a list to choose from; with many, a box to type the name in.
$games     = $show_game && Games::count() <= 50 ? Games::search( '', 50 ) : array();
$type_game = $show_game && array() === $games;
$countries = ! empty( $attributes['showCountry'] ) && function_exists( 'clanbite_players_get_countries' ) ? (array) clanbite_players_get_countries() : array();
if ( array() === $games && ! $type_game && array() === $countries ) {
	if ( ! $preview ) {
		return;
	}
	$games = array(
		array(
			'slug' => 'sample',
			'name' => __( 'Sample game', 'clanbite' ),
		),
	);
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A search form: it only chooses what to show.
$game    = isset( $_GET['game'] ) ? sanitize_title( wp_unslash( $_GET['game'] ) ) : '';
$typed   = isset( $_GET['game_search'] ) ? sanitize_text_field( wp_unslash( $_GET['game_search'] ) ) : '';
$country = isset( $_GET['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['country'] ) ) ) : '';
// phpcs:enable WordPress.Security.NonceVerification.Recommended
$id      = wp_unique_id( 'clanbite-team-filter-' );
$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-team-filter' ), $block );
$action  = esc_url( remove_query_arg( array( 'game', 'game_search', 'country', 'paged' ) ) );
?>
<form <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?> method="get" action="<?php echo esc_url( $action ); ?>" role="search" aria-label="<?php esc_attr_e( 'Filter teams', 'clanbite' ); ?>">
	<?php if ( array() !== $games ) : ?>
		<p class="clanbite-team-filter__field">
			<label for="<?php echo esc_attr( $id ); ?>-game"><?php esc_html_e( 'Game', 'clanbite' ); ?></label>
			<select id="<?php echo esc_attr( $id ); ?>-game" name="game">
				<option value=""><?php esc_html_e( 'Any game', 'clanbite' ); ?></option>
				<?php foreach ( $games as $item ) : ?>
					<option value="<?php echo esc_attr( (string) $item['slug'] ); ?>" <?php selected( $game, (string) $item['slug'] ); ?>><?php echo esc_html( (string) $item['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
	<?php endif; ?>
	<?php if ( $type_game ) : ?>
		<p class="clanbite-team-filter__field">
			<label for="<?php echo esc_attr( $id ); ?>-game-search"><?php esc_html_e( 'Game', 'clanbite' ); ?></label>
			<input type="search" id="<?php echo esc_attr( $id ); ?>-game-search" name="game_search" value="<?php echo esc_attr( $typed ); ?>" maxlength="60" placeholder="<?php esc_attr_e( 'Type a game’s name', 'clanbite' ); ?>">
		</p>
	<?php endif; ?>
	<?php if ( array() !== $countries ) : ?>
		<p class="clanbite-team-filter__field">
			<label for="<?php echo esc_attr( $id ); ?>-country"><?php esc_html_e( 'Country', 'clanbite' ); ?></label>
			<select id="<?php echo esc_attr( $id ); ?>-country" name="country">
				<option value=""><?php esc_html_e( 'Any country', 'clanbite' ); ?></option>
				<?php foreach ( $countries as $code => $name ) : ?>
					<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( $country, (string) $code ); ?>><?php echo esc_html( (string) $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
	<?php endif; ?>
	<p class="clanbite-team-filter__actions">
		<button type="submit" class="wp-element-button clanbite-button clanbite-button--primary"><?php esc_html_e( 'Filter', 'clanbite' ); ?></button>
		<?php if ( '' !== $game || '' !== $typed || '' !== $country ) : ?>
			<a class="clanbite-team-filter__clear" href="<?php echo esc_url( $action ); ?>"><?php esc_html_e( 'Clear', 'clanbite' ); ?></a>
		<?php endif; ?>
	</p>
</form>
