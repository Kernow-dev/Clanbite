<?php
/**
 * Renders the signed-in player's own profile progress.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

// Only ever the viewer's own profile: what somebody has not filled in is nobody else's business.
$user_id = get_current_user_id();
$steps   = clanbite_players_get_profile_completion( $user_id );
if ( array() === $steps ) {
	return;
}
$preview = clanbite_is_editor_preview();

$done    = count( array_filter( array_column( $steps, 'done' ) ) );
$total   = count( $steps );
$percent = (int) round( $done / $total * 100 );
$next    = null;
foreach ( $steps as $step ) {
	if ( ! $step['done'] ) {
		$next = $step;
		break;
	}
}

if ( null === $next && ! empty( $attributes['hideWhenComplete'] ) && ! $preview ) {
	return;
}

$mode    = in_array( $attributes['showSteps'] ?? '', array( 'always', 'toggle', 'never' ), true ) ? $attributes['showSteps'] : 'toggle';
$list_id = wp_unique_id( 'clanbite-profile-steps-' );
$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-profile-completion' . ( null === $next ? ' is-complete' : '' ) ) );
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	<?php if ( 'toggle' === $mode ) : ?>
		data-wp-interactive="clanbite/profile-completion"
		<?php echo wp_interactivity_data_wp_context( array( 'open' => false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	<?php endif; ?>
>
	<?php if ( ! empty( $attributes['showPercent'] ) ) : ?>
		<p class="clanbite-profile-completion__percent">
			<?php
			/* translators: %s: percentage complete, for example 60%. */
			echo esc_html( sprintf( __( '%s complete', 'clanbite' ), clanbite_format_stat( (float) $percent, 'percent' ) ) );
			?>
		</p>
	<?php endif; ?>
	<?php if ( ! empty( $attributes['showBar'] ) ) : ?>
		<div class="clanbite-profile-completion__track" role="progressbar" aria-label="<?php esc_attr_e( 'Profile completion', 'clanbite' ); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $percent ); ?>"><span style="width:<?php echo esc_attr( (string) $percent ); ?>%"></span></div>
	<?php endif; ?>

	<?php if ( null === $next ) : ?>
		<?php $complete = trim( (string) ( $attributes['completeText'] ?? '' ) ); ?>
		<p class="clanbite-profile-completion__complete"><?php echo esc_html( '' !== $complete ? $complete : __( 'Your profile is complete. 🎉', 'clanbite' ) ); ?></p>
	<?php elseif ( ! empty( $attributes['showNext'] ) ) : ?>
		<p class="clanbite-profile-completion__next"><a class="wp-element-button clanbite-button clanbite-button--primary clanbite-button--small" href="<?php echo esc_url( $next['url'] ); ?>"><?php echo esc_html( $next['label'] ); ?></a></p>
	<?php endif; ?>

	<?php if ( 'never' !== $mode ) : ?>
		<?php if ( 'toggle' === $mode ) : ?>
			<button type="button" class="clanbite-profile-completion__toggle" aria-controls="<?php echo esc_attr( $list_id ); ?>" aria-expanded="false" data-wp-bind--aria-expanded="context.open" data-wp-on--click="actions.toggle">
				<?php
				/* translators: 1: steps done, 2: steps in total. */
				echo esc_html( sprintf( __( 'All steps (%1$s of %2$s done)', 'clanbite' ), clanbite_format_number( $done ), clanbite_format_number( $total ) ) );
				?>
			</button>
		<?php endif; ?>
		<ul class="clanbite-profile-completion__steps" id="<?php echo esc_attr( $list_id ); ?>"<?php echo 'toggle' === $mode ? ' data-wp-bind--hidden="!context.open" hidden' : ''; ?>>
			<?php foreach ( $steps as $step ) : ?>
				<?php
				if ( $step['done'] && isset( $attributes['showDone'] ) && ! $attributes['showDone'] ) {
					continue;
				}
				?>
				<li class="<?php echo $step['done'] ? 'is-done' : 'is-todo'; ?>">
					<span aria-hidden="true"><?php echo $step['done'] ? '✓' : '○'; ?></span>
					<?php if ( $step['done'] ) : ?>
						<span><?php echo esc_html( $step['label'] ); ?> <span class="screen-reader-text"><?php esc_html_e( '(done)', 'clanbite' ); ?></span></span>
					<?php else : ?>
						<a href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['label'] ); ?></a>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
