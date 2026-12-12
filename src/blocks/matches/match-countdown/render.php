<?php
/**
 * Renders a countdown to the next match the visitor may see.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$extension = function_exists( 'clanbite_matches' ) ? clanbite_matches() : null;
if ( ! $extension instanceof \Kernowdev\Clanbite\Extensions\Matches ) {
	return;
}

$preview  = clanbite_is_editor_preview();
$match_id = absint( $attributes['matchId'] ?? 0 );
$team_id  = absint( $attributes['teamId'] ?? 0 );
if ( $team_id < 1 && ! $preview ) {
	$team_id = (int) clanbite_team_block_resolve_team_id( (array) $block->context );
}

$match = clanbite_matches_get_next_match( $team_id, get_current_user_id(), $match_id );

if ( null === $match && ! $preview ) {
	if ( ! empty( $attributes['hideWhenEmpty'] ) ) {
		return;
	}
	$empty = trim( (string) ( $attributes['emptyText'] ?? '' ) );
	printf(
		'<div %1$s><p class="clanbite-countdown__empty">%2$s</p></div>',
		get_block_wrapper_attributes( array( 'class' => 'clanbite-countdown is-empty' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
		esc_html( '' !== $empty ? $empty : __( 'No upcoming matches.', 'clanbite' ) )
	);
	return;
}

if ( null !== $match ) {
	$data   = $extension->match_to_rest_array( $match );
	$raw    = (string) get_post_meta( $match->ID, 'clanbite_match_scheduled_at', true );
	$target = (int) strtotime( $raw . ' UTC' );
	$home   = (int) get_post_meta( $match->ID, 'clanbite_match_home_team_id', true );
	$away   = (int) get_post_meta( $match->ID, 'clanbite_match_away_team_id', true );
} else {
	$data   = array(
		'homeTeamTitle' => __( 'Home team', 'clanbite' ),
		'awayTeamTitle' => __( 'Away team', 'clanbite' ),
		'link'          => '#',
		'venue'         => __( 'Online', 'clanbite' ),
	);
	$target = time() + 2 * DAY_IN_SECONDS + 5 * HOUR_IN_SECONDS + 1234;
	$home   = 0;
	$away   = 0;
}

$remaining    = max( 0, $target - time() );
$show_seconds = ! empty( $attributes['showSeconds'] );
$units        = array(
	'days'    => array( intdiv( $remaining, DAY_IN_SECONDS ), __( 'Days', 'clanbite' ) ),
	'hours'   => array( intdiv( $remaining % DAY_IN_SECONDS, HOUR_IN_SECONDS ), __( 'Hours', 'clanbite' ) ),
	'minutes' => array( intdiv( $remaining % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ), __( 'Minutes', 'clanbite' ) ),
);
if ( $show_seconds ) {
	$units['seconds'] = array( $remaining % MINUTE_IN_SECONDS, __( 'Seconds', 'clanbite' ) );
}

$context = array(
	'target'    => $target,
	// The server's clock, so a visitor with a wrong clock still sees the right time left.
	'serverNow' => time(),
	'started'   => 0 === $remaining,
);
foreach ( $units as $key => $unit ) {
	$context[ $key ] = str_pad( (string) $unit[0], 2, '0', STR_PAD_LEFT );
}

$date_text = clanbite_format_time(
	$target,
	array(
		'type'    => 'custom',
		'format'  => get_option( 'date_format' ) . ' · ' . get_option( 'time_format' ),
		'context' => 'countdown',
	)
);
$align     = in_array( $attributes['textAlign'] ?? '', array( 'left', 'center', 'right' ), true ) ? $attributes['textAlign'] : 'center';
$started   = trim( (string) ( $attributes['startedText'] ?? '' ) );
$link      = (string) ( $data['link'] ?? '' );

$side = static function ( string $name, int $team ) use ( $attributes ): void {
	echo '<span class="clanbite-countdown__team">';
	if ( ! empty( $attributes['showAvatars'] ) && $team > 0 ) {
		echo wp_kses(
			clanbite_render_avatar(
				array(
					'type'      => 'team',
					'id'        => $team,
					'size'      => 'medium',
					'context'   => 'match_countdown',
					'extension' => 'clanbite',
				)
			),
			clanbite_block_fragment_allowed_html()
		);
	}
	echo '<span class="clanbite-countdown__team-name">' . esc_html( $name ) . '</span></span>';
};
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'clanbite-countdown has-text-align-' . $align ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	data-wp-interactive="clanbite/countdown"
	<?php echo wp_interactivity_data_wp_context( $context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	<?php echo $preview ? '' : 'data-wp-init="callbacks.tick"'; ?>
>

	<?php if ( ! empty( $attributes['showTeams'] ) ) : ?>
		<?php // Not a paragraph: avatars are block elements, which would end one early and split the row. ?>
		<div class="clanbite-countdown__teams">
			<?php $side( (string) $data['homeTeamTitle'], $home ); ?>
			<span class="clanbite-countdown__versus"><?php esc_html_e( 'vs', 'clanbite' ); ?></span>
			<?php $side( (string) $data['awayTeamTitle'], $away ); ?>
		</div>
	<?php endif; ?>

	<div class="clanbite-countdown__timer" role="timer" data-wp-bind--hidden="context.started"<?php echo $context['started'] ? ' hidden' : ''; ?>>
		<?php foreach ( $units as $key => $unit ) : ?>
			<span class="clanbite-countdown__unit">
				<span class="clanbite-countdown__number" data-wp-text="context.<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $context[ $key ] ); ?></span>
				<span class="clanbite-countdown__label"><?php echo esc_html( $unit[1] ); ?></span>
			</span>
		<?php endforeach; ?>
	</div>
	<p class="clanbite-countdown__started" role="status" data-wp-bind--hidden="!context.started"<?php echo $context['started'] ? '' : ' hidden'; ?>><?php echo esc_html( '' !== $started ? $started : __( 'The match has started!', 'clanbite' ) ); ?></p>

	<?php if ( ! empty( $attributes['showDate'] ) ) : ?>
		<p class="clanbite-countdown__date"><time datetime="<?php echo esc_attr( gmdate( 'c', $target ) ); ?>"><?php echo esc_html( $date_text ); ?></time></p>
	<?php endif; ?>
	<?php if ( ! empty( $attributes['showVenue'] ) && ! empty( $data['venue'] ) ) : ?>
		<p class="clanbite-countdown__venue"><?php echo esc_html( $data['venue'] ); ?></p>
	<?php endif; ?>
	<?php if ( ! empty( $attributes['showButton'] ) && '' !== $link ) : ?>
		<?php $button = trim( (string) ( $attributes['buttonText'] ?? '' ) ); ?>
		<p class="clanbite-countdown__action"><a class="wp-element-button clanbite-button clanbite-button--primary" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( '' !== $button ? $button : __( 'Match details', 'clanbite' ) ); ?></a></p>
	<?php endif; ?>
</div>
