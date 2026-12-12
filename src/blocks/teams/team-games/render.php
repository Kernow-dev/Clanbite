<?php
/**
 * Server render for the Team games block.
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
$team_id = (int) ( $attributes['teamId'] ?? 0 );
$team_id = $team_id > 0 ? $team_id : clanbite_team_single_block_team_id( $block );
$games   = $team_id > 0 ? Games::for_team( $team_id ) : array();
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
echo clanbite_games_block_html( 'team', $team_id, $games, $attributes, false, $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the helper.
