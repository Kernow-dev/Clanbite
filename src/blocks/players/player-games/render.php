<?php
/**
 * Server render for the Player games block.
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

if ( ! class_exists( Games::class ) ) {
	return;
}
$preview = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$user_id = function_exists( 'clanbite_player_blocks_resolve_subject_user_id' ) ? (int) clanbite_player_blocks_resolve_subject_user_id( $block ) : 0;
$games   = $user_id > 0 ? Games::for_player( $user_id ) : array();
if ( array() === $games && $preview ) {
	$games = array_slice( Games::search( '', 3 ), 0, 3 );
	if ( array() === $games ) {
		$games = array(
			array(
				'id'    => 0,
				'name'  => __( 'Sample game', 'clanbite' ),
				'image' => 0,
				'url'   => '',
			),
		);
	}
}
echo clanbite_games_block_html( 'player', $user_id, $games, $attributes, false, $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the helper.
