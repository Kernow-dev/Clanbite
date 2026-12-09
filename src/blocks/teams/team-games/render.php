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
// Captains change the list on the page itself.
$editable = $team_id > 0 && ! $preview && function_exists( 'clanbite_teams_user_can_manage' ) && is_user_logged_in() && clanbite_teams_user_can_manage( $team_id );
echo clanbite_games_block_html( 'team', $team_id, $games, $attributes, $editable, $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the helper.
