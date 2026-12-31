<?php
/**
 * Server render: Event detail block.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

use Kernowdev\Clanbite\Events\Event_Permissions;
use Kernowdev\Clanbite\Events\Event_Post_Type;

$event_id = (int) ( $attributes['eventId'] ?? 0 );

if ( $event_id < 1 ) {
	$event_id = (int) get_query_var( 'clanbite_team_event_id' );
}
if ( $event_id < 1 ) {
	$event_id = (int) get_query_var( 'clanbite_group_event_id' );
}
if ( $event_id < 1 && ! empty( $attributes['playerEvents'] ) && function_exists( 'clanbite_events_requested_player_event' ) ) {
	// The player Events page picks the event with `?clanbite_event_view=ID`; "new" belongs to the create form.
	$requested = clanbite_events_requested_player_event();
	$event_id  = is_int( $requested ) ? $requested : 0;
	if ( $event_id < 1 ) {
		return '';
	}
}


// In the block editor's server render with no event chosen, show the most recent published event (a sample is not possible for a single event).
if ( $event_id < 1 && function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview() ) {
	$clanbite_latest_events = get_posts(
		array(
			'post_type'      => \Kernowdev\Clanbite\Events\Event_Post_Type::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	$event_id               = array() !== $clanbite_latest_events ? (int) $clanbite_latest_events[0] : 0;
}

$viewer_id = is_user_logged_in() ? (int) get_current_user_id() : 0;

if ( $event_id < 1 ) {
	$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-event-detail clanbite-event-detail--placeholder' ), $block );
	echo wp_kses( '<div ' . $wrapper . '><p>' . esc_html__( 'No event selected.', 'clanbite' ) . '</p></div>', clanbite_block_fragment_allowed_html() );
	return;
}

$post = get_post( $event_id );
if ( ! ( $post instanceof \WP_Post ) || Event_Post_Type::POST_TYPE !== $post->post_type ) {
	$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-event-detail clanbite-event-detail--placeholder' ), $block );
	echo wp_kses( '<div ' . $wrapper . '><p>' . esc_html__( 'Event not found.', 'clanbite' ) . '</p></div>', clanbite_block_fragment_allowed_html() );
	return;
}

if ( ! Event_Permissions::viewer_can_see( $post, $viewer_id ) ) {
	$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-event-detail clanbite-event-detail--forbidden' ), $block );
	echo wp_kses( '<div ' . $wrapper . '><p>' . esc_html__( 'This event is not available.', 'clanbite' ) . '</p></div>', clanbite_block_fragment_allowed_html() );
	return;
}

$scope_ev = sanitize_key( (string) get_post_meta( $event_id, 'clanbite_event_scope', true ) );
$tid      = 0;
$gid      = 0;
if ( Event_Post_Type::SCOPE_TEAM === $scope_ev ) {
	$tid = (int) get_post_meta( $event_id, 'clanbite_event_team_id', true );
	if ( function_exists( 'clanbite_events_are_enabled_for_team' ) && ! clanbite_events_are_enabled_for_team( $tid ) ) {
		return '';
	}
} elseif ( Event_Post_Type::SCOPE_GROUP === $scope_ev ) {
	$gid = (int) get_post_meta( $event_id, 'clanbite_event_group_id', true );
	if ( function_exists( 'clanbite_events_are_enabled_for_group' ) && ! clanbite_events_are_enabled_for_group( $gid ) ) {
		return '';
	}
} elseif ( Event_Post_Type::SCOPE_PLAYER === $scope_ev ) {
	if ( function_exists( 'clanbite_player_events_enabled' ) && ! clanbite_player_events_enabled() ) {
		return '';
	}
}

$mode     = (string) get_post_meta( $event_id, 'clanbite_event_mode', true );
$starts   = (string) get_post_meta( $event_id, 'clanbite_event_starts_at', true );
$ends     = (string) get_post_meta( $event_id, 'clanbite_event_ends_at', true );
$vurl     = (string) get_post_meta( $event_id, 'clanbite_event_virtual_url', true );
$line1    = (string) get_post_meta( $event_id, 'clanbite_event_address_line1', true );
$line2    = (string) get_post_meta( $event_id, 'clanbite_event_address_line2', true );
$locality = (string) get_post_meta( $event_id, 'clanbite_event_locality', true );
$region   = (string) get_post_meta( $event_id, 'clanbite_event_region', true );
$postcode = (string) get_post_meta( $event_id, 'clanbite_event_postcode', true );
$country  = (string) get_post_meta( $event_id, 'clanbite_event_country', true );

$start_label = '';
if ( $starts ) {
	$ts          = strtotime( $starts . ' UTC' );
	$start_label = $ts ? clanbite_format_time( $ts, array( 'context' => 'event' ) ) : '';
}
$end_label = '';
if ( $ends ) {
	$ts        = strtotime( $ends . ' UTC' );
	$end_label = $ts ? clanbite_format_time( $ts, array( 'context' => 'event' ) ) : '';
}

$wrapper = get_block_wrapper_attributes( array( 'class' => 'clanbite-event-detail' ), $block );

ob_start();
?>
<?php clanbite_enqueue_confirm(); ?>
<?php clanbite_echo_block_fragment_html( '<div ' . trim( (string) $wrapper ) . '>' ); ?>
	<?php if ( Event_Post_Type::SCOPE_PLAYER === $scope_ev ) : ?>
		<?php
		$host_id   = (int) $post->post_author;
		$host      = get_userdata( $host_id );
		$back_url  = function_exists( 'clanbite_events_get_player_events_url' ) ? clanbite_events_get_player_events_url( $host_id ) : '';
		$privacy   = (string) get_post_meta( $event_id, 'clanbite_event_visibility', true );
		$privacy_l = array(
			Event_Post_Type::VISIBILITY_PUBLIC  => __( 'Anyone', 'clanbite' ),
			Event_Post_Type::VISIBILITY_FRIENDS => __( 'Friends', 'clanbite' ),
			Event_Post_Type::VISIBILITY_ONLY_ME => __( 'Only me', 'clanbite' ),
		);
		?>
		<?php if ( '' !== $back_url ) : ?>
			<p class="clanbite-event-detail__back"><a href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( '← Back to events', 'clanbite' ); ?></a></p>
		<?php endif; ?>
	<?php endif; ?>
	<h1 class="clanbite-event-detail__title"><?php echo esc_html( get_the_title( $post ) ); ?></h1>
	<?php if ( Event_Post_Type::SCOPE_PLAYER === $scope_ev && $host ) : ?>
	<p class="clanbite-event-detail__host">
		<?php
		/* translators: %s: the player who hosts the event. */
		echo esc_html( sprintf( __( 'Hosted by %s', 'clanbite' ), clanbite_get_player_name( $host, array( 'context' => 'event' ) ) ) );
		if ( Event_Permissions::user_can_manage_event( $event_id, $viewer_id ) && isset( $privacy_l[ $privacy ] ) ) {
			echo ' · ';
			/* translators: %s: who can see the event: Anyone, Friends or Only me. */
			echo esc_html( sprintf( __( 'Visible to: %s', 'clanbite' ), $privacy_l[ $privacy ] ) );
		}
		?>
	</p>
	<?php endif; ?>
	<?php if ( $start_label ) : ?>
	<p class="clanbite-event-detail__meta">
		<?php
		echo esc_html( $start_label );
		if ( $end_label ) {
			echo ' — ';
			echo esc_html( $end_label );
		}
		?>
	</p>
	<?php endif; ?>
	<div class="clanbite-event-detail__content entry-content">
		<?php echo wp_kses_post( apply_filters( 'the_content', $post->post_content ) ); ?>
	</div>
	<?php if ( Event_Post_Type::MODE_VIRTUAL === $mode ) : ?>
		<h2 class="clanbite-event-detail__section-title"><?php esc_html_e( 'Virtual', 'clanbite' ); ?></h2>
		<?php if ( $vurl ) : ?>
			<p><a href="<?php echo esc_url( $vurl ); ?>"><?php esc_html_e( 'Join link', 'clanbite' ); ?></a></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Virtual meeting (link TBD)', 'clanbite' ); ?></p>
		<?php endif; ?>
	<?php else : ?>
		<h2 class="clanbite-event-detail__section-title"><?php esc_html_e( 'Location', 'clanbite' ); ?></h2>
		<?php
		// Real line breaks, not preserved whitespace: the template's own indentation must not move the first line.
		$lines = array_filter( array( $line1, $line2, trim( $locality . ( $region ? ', ' . $region : '' ) . ( $postcode ? ' ' . $postcode : '' ) ), $country ) );
		echo '<div class="clanbite-event-detail__address">' . wp_kses( implode( '<br />', array_map( 'esc_html', $lines ) ), array( 'br' => array() ) ) . '</div>';
		?>
	<?php endif; ?>
	<?php
	$can_manage      = Event_Permissions::user_can_manage_event( $event_id, $viewer_id );
	$delete_redirect = home_url( '/' );
	if ( Event_Post_Type::SCOPE_TEAM === $scope_ev && $tid > 0 && function_exists( 'clanbite_teams_get_team_action_url' ) ) {
		$team_events_url = clanbite_teams_get_team_action_url( $tid, 'events' );
		if ( is_string( $team_events_url ) && '' !== $team_events_url ) {
			$delete_redirect = $team_events_url;
		}
	} elseif ( Event_Post_Type::SCOPE_GROUP === $scope_ev && $gid > 0 ) {
		$group_permalink = get_permalink( $gid );
		if ( is_string( $group_permalink ) && '' !== $group_permalink ) {
			$delete_redirect = trailingslashit( $group_permalink ) . 'events/';
		}
	} elseif ( Event_Post_Type::SCOPE_PLAYER === $scope_ev && function_exists( 'clanbite_events_get_player_events_url' ) ) {
		$player_events_url = clanbite_events_get_player_events_url( (int) $post->post_author );
		if ( '' !== $player_events_url ) {
			$delete_redirect = $player_events_url;
		}
	}
	?>
	<?php if ( ! $can_manage && function_exists( 'clanbite_render_report_button' ) ) : ?>
		<p class="clanbite-event-detail__report"><?php echo clanbite_render_report_button( 'event', (int) $event_id, array( 'context' => 'event' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the helper. ?></p>
	<?php endif; ?>
	<?php if ( $can_manage ) : ?>
		<details class="clanbite-event-detail__edit-panel">
			<summary class="clanbite-event-detail__edit-summary"><?php esc_html_e( 'Edit this event', 'clanbite' ); ?></summary>
			<div class="clanbite-event-detail__edit-panel-inner">
				<?php
				clanbite_echo_block_fragment_html(
					(string) render_block(
						array(
							'blockName' => 'clanbite/event-create-form',
							'attrs'     => array(
								'scopeType' => Event_Post_Type::SCOPE_PLAYER === $scope_ev ? 'player' : ( Event_Post_Type::SCOPE_TEAM === $scope_ev ? 'team' : 'group' ),
								'teamId'    => $tid,
								'groupId'   => $gid,
								'eventId'   => $event_id,
							),
						)
					)
				);
				?>
			</div>
		</details>
		<div class="clanbite-event-detail__manage">
			<h2 class="clanbite-event-detail__section-title"><?php esc_html_e( 'Manage', 'clanbite' ); ?></h2>
			<?php // Confirmation runs in view.js: inline `onclick` is stripped by wp_kses() below, which previously left this destructive button with no confirmation. ?>
			<form
				class="clanbite-event-detail__delete-form"
				method="post"
				action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				data-wp-interactive="clanbite-event-detail"
				data-wp-on--submit="actions.confirmDelete"
				data-clanbite-confirm="<?php echo esc_attr( __( 'Move this event to the trash?', 'clanbite' ) ); ?>"
			>
				<?php wp_nonce_field( 'clanbite_delete_event_' . $event_id ); ?>
				<input type="hidden" name="action" value="clanbite_delete_event" />
				<input type="hidden" name="clanbite_event_id" value="<?php echo esc_attr( (string) $event_id ); ?>" />
				<input type="hidden" name="clanbite_event_delete_redirect" value="<?php echo esc_attr( $delete_redirect ); ?>" />
				<button type="submit" class="wp-element-button clanbite-button clanbite-button--danger clanbite-button--ghost clanbite-event-detail__delete-button">
					<?php esc_html_e( 'Delete event', 'clanbite' ); ?>
				</button>
			</form>
		</div>
	<?php endif; ?>
</div>
<?php
$html = (string) ob_get_clean();
echo wp_kses( $html, clanbite_block_fragment_allowed_html() );

$rsvp_markup = sprintf(
	'<!-- wp:clanbite/event-rsvp {"eventType":"clanbite_event","eventId":%d,"showAttendees":true} /-->',
	$event_id
);
echo wp_kses( do_blocks( $rsvp_markup ), clanbite_block_fragment_allowed_html() );
