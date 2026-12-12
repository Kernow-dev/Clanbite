<?php
/**
 * Renders a countdown to the next event the visitor may see.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

if ( ! clanbite_events_extension_active() ) {
	return;
}

$preview  = clanbite_is_editor_preview();
$team_id  = absint( $attributes['teamId'] ?? 0 );
$group_id = absint( $attributes['groupId'] ?? 0 );
if ( $team_id < 1 && $group_id < 1 && ! $preview ) {
	$team_id = (int) clanbite_team_block_resolve_team_id( (array) $block->context );
	if ( $team_id < 1 && is_singular( 'clanbite_group' ) ) {
		$group_id = (int) get_queried_object_id();
	}
}

$events = clanbite_events_get_upcoming(
	array(
		'team_id'  => $team_id,
		'group_id' => $group_id,
	)
);
$event  = $events[0] ?? null;

if ( null === $event && ! $preview ) {
	if ( ! empty( $attributes['hideWhenEmpty'] ) ) {
		return;
	}
	$empty = trim( (string) ( $attributes['emptyText'] ?? '' ) );
	printf(
		'<div %1$s><p class="clanbite-countdown__empty">%2$s</p></div>',
		get_block_wrapper_attributes( array( 'class' => 'clanbite-countdown is-empty' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
		esc_html( '' !== $empty ? $empty : __( 'No upcoming events.', 'clanbite' ) )
	);
	return;
}

$target = $event ? (int) strtotime( (string) get_post_meta( $event->ID, 'clanbite_event_starts_at', true ) . ' UTC' ) : time() + 3 * DAY_IN_SECONDS + 4321;
$name   = $event ? get_the_title( $event ) : __( 'Community game night', 'clanbite' );
$link   = $event ? (string) get_permalink( $event ) : '#';

$remaining = max( 0, $target - time() );
$units     = array(
	'days'    => array( intdiv( $remaining, DAY_IN_SECONDS ), __( 'Days', 'clanbite' ) ),
	'hours'   => array( intdiv( $remaining % DAY_IN_SECONDS, HOUR_IN_SECONDS ), __( 'Hours', 'clanbite' ) ),
	'minutes' => array( intdiv( $remaining % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ), __( 'Minutes', 'clanbite' ) ),
);
if ( ! empty( $attributes['showSeconds'] ) ) {
	$units['seconds'] = array( $remaining % MINUTE_IN_SECONDS, __( 'Seconds', 'clanbite' ) );
}
$context = array(
	'target'    => $target,
	'serverNow' => time(),
	'started'   => 0 === $remaining,
);
foreach ( $units as $key => $unit ) {
	$context[ $key ] = str_pad( (string) $unit[0], 2, '0', STR_PAD_LEFT );
}

$align   = in_array( $attributes['textAlign'] ?? '', array( 'left', 'center', 'right' ), true ) ? $attributes['textAlign'] : 'center';
$started = trim( (string) ( $attributes['startedText'] ?? '' ) );
$button  = trim( (string) ( $attributes['buttonText'] ?? '' ) );
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'clanbite-countdown has-text-align-' . $align ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	data-wp-interactive="clanbite/countdown"
	<?php echo wp_interactivity_data_wp_context( $context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	<?php echo $preview ? '' : 'data-wp-init="callbacks.tick"'; ?>
>
	<?php if ( ! empty( $attributes['showTitle'] ) ) : ?>
		<p class="clanbite-countdown__teams"><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $name ); ?></a></p>
	<?php endif; ?>
	<div class="clanbite-countdown__timer" role="timer" data-wp-bind--hidden="context.started"<?php echo $context['started'] ? ' hidden' : ''; ?>>
		<?php foreach ( $units as $key => $unit ) : ?>
			<span class="clanbite-countdown__unit">
				<span class="clanbite-countdown__number" data-wp-text="context.<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $context[ $key ] ); ?></span>
				<span class="clanbite-countdown__label"><?php echo esc_html( $unit[1] ); ?></span>
			</span>
		<?php endforeach; ?>
	</div>
	<p class="clanbite-countdown__started" role="status" data-wp-bind--hidden="!context.started"<?php echo $context['started'] ? '' : ' hidden'; ?>><?php echo esc_html( '' !== $started ? $started : __( 'The event has started!', 'clanbite' ) ); ?></p>
	<?php if ( ! empty( $attributes['showDate'] ) ) : ?>
		<p class="clanbite-countdown__date">
		<?php
		echo wp_kses(
			clanbite_render_time(
				$target,
				array(
					'type'    => 'custom',
					'format'  => get_option( 'date_format' ) . ' · ' . get_option( 'time_format' ),
					'context' => 'countdown',
				)
			),
			array(
				'time' => array(
					'class'    => true,
					'datetime' => true,
					'title'    => true,
				),
			)
		);
		?>
											</p>
	<?php endif; ?>
	<?php if ( ! empty( $attributes['showButton'] ) && '' !== $link ) : ?>
		<p class="clanbite-countdown__action"><a class="wp-element-button clanbite-button clanbite-button--primary" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( '' !== $button ? $button : __( 'Event details', 'clanbite' ) ); ?></a></p>
	<?php endif; ?>
</div>
