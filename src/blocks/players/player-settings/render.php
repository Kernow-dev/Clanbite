<?php
/**
 * Server render for the Player settings block: the shared settings screen for the signed-in player.
 *
 * The sections come from the navigation filters extensions already use (`clanbite_players_settings_nav_items`,
 * `clanbite_players_settings_nav_{group}_sub_items`) and the panels from `clanbite_player_settings_panel_{section}`; see
 * `Player_Settings_Screen`.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

if ( ! is_user_logged_in() ) {
	return;
}

// For the `clanbite.playerSettings.saved` browser action.
wp_enqueue_script( 'wp-hooks' );
clanbite_enqueue_confirm();

ob_start();
/**
 * Fires before the player settings navigation is rendered.
 */
do_action( 'clanbite_player_settings_before_nav' );
clanbite_render_settings_screen( 'player', get_current_user_id() );
$player_settings_screen = (string) ob_get_clean();
if ( '' === trim( $player_settings_screen ) ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( array(), $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php echo wp_kses( $player_settings_screen, clanbite_block_fragment_allowed_html() ); ?>
</div>
