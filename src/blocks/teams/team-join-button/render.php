<?php
/**
 * Renders a "Join team" button where the team is open to the visitor.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$preview = clanbite_is_editor_preview();
$team_id = absint( $attributes['teamId'] ?? 0 );
$team_id = $team_id > 0 || $preview ? $team_id : (int) clanbite_team_block_resolve_team_id( (array) $block->context );
$viewer  = get_current_user_id();
$text    = trim( (string) ( $attributes['buttonText'] ?? '' ) );
$text    = '' !== $text ? $text : __( 'Join team', 'clanbite' );

$can_join = $preview || null === clanbite_teams_self_join_error( $team_id, $viewer );
// A visitor is asked to sign in only for a team they could then join.
$can_login = ! $preview && $viewer < 1 && $team_id > 0 && ! empty( $attributes['showLoginLink'] )
	&& clanbite_teams_self_join_enabled() && 'open_join' === clanbite_teams_get_saved_join_mode( $team_id ) && 'publish' === get_post_status( $team_id );

if ( ! $can_join && ! $can_login ) {
	return;
}

$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-team-join' ) );

if ( $can_login ) {
	$login = trim( (string) ( $attributes['loginText'] ?? '' ) );
	printf(
		'<div %1$s><a class="wp-element-button clanbite-button clanbite-button--primary" href="%2$s">%3$s</a></div>',
		$wrapper, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
		esc_url( wp_login_url( (string) get_permalink( $team_id ) ) ),
		esc_html( '' !== $login ? $login : __( 'Sign in to join', 'clanbite' ) )
	);
	return;
}

$joined = trim( (string) ( $attributes['joinedText'] ?? '' ) );
if ( ! $preview ) {
	wp_interactivity_config(
		'clanbite/team-join',
		array(
			'url'   => esc_url_raw( rest_url( 'clanbite/v1/teams/' . $team_id . '/join' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'error' => __( 'Could not join the team.', 'clanbite' ),
		)
	);
}
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	data-wp-interactive="clanbite/team-join"
	<?php
	echo wp_interactivity_data_wp_context( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
		array(
			'joined'  => false,
			'sending' => false,
			'error'   => '',
		)
	);
	?>
>
	<button type="button" class="wp-element-button clanbite-button clanbite-button--primary" data-wp-on--click="actions.join" data-wp-bind--disabled="context.sending" data-wp-bind--hidden="context.joined"><?php echo esc_html( $text ); ?></button>
	<p class="clanbite-team-join__joined" role="status" data-wp-bind--hidden="!context.joined" hidden><?php echo esc_html( '' !== $joined ? $joined : __( 'Welcome to the team!', 'clanbite' ) ); ?></p>
	<p class="clanbite-team-join__error" role="alert" data-wp-bind--hidden="!context.error" data-wp-text="context.error" hidden></p>
</div>
