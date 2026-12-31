<?php
/**
 * Server render: Event RSVP block.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

use Kernowdev\Clanbite\Events\Events;

$event_type     = sanitize_key( (string) ( $attributes['eventType'] ?? 'match' ) );
$event_id       = (int) ( $attributes['eventId'] ?? 0 );
$show_attendees = ! empty( $attributes['showAttendees'] );

if ( $event_id < 1 && isset( $block->context['postId'] ) ) {
	$pt = (string) ( $block->context['postType'] ?? '' );
	if ( 'match' === $event_type && 'clanbite_match' === $pt ) {
		$event_id = (int) $block->context['postId'];
	} elseif ( 'group' === $event_type && 'clanbite_group' === $pt ) {
		$event_id = (int) $block->context['postId'];
	} elseif ( 'clanbite_event' === $event_type && 'clanbite_event' === $pt ) {
		$event_id = (int) $block->context['postId'];
	}
}

if ( $event_id < 1 && 'clanbite_event' === $event_type ) {
	$tid      = (int) get_query_var( 'clanbite_team_event_id' );
	$gid      = (int) get_query_var( 'clanbite_group_event_id' );
	$event_id = $tid > 0 ? $tid : $gid;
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
	$wrapper = get_block_wrapper_attributes(
		array(
			'class' => 'clanbite-event-rsvp clanbite-event-rsvp--placeholder',
		),
		$block
	);
	echo wp_kses( '<div ' . $wrapper . '><p>' . esc_html__( 'Select an event or place this block on a match or group template.', 'clanbite' ) . '</p></div>', clanbite_block_fragment_allowed_html() );
	return;
}

// `onlyTeams`: for a match, show it only to the players on the two teams, so a match page does not ask every visitor whether they are playing.
if ( ! empty( $attributes['onlyTeams'] ) && 'match' === $event_type && ! clanbite_matches_user_is_on_a_team_of( $event_id, $viewer_id ) ) {
	return;
}

$can_view = Events::viewer_can_see_event( $event_type, $event_id, $viewer_id );

if ( ! $can_view ) {
	$wrapper = get_block_wrapper_attributes(
		array(
			'class' => 'clanbite-event-rsvp clanbite-event-rsvp--forbidden',
		),
		$block
	);
	echo wp_kses( '<div ' . $wrapper . '><p>' . esc_html__( 'This event is not available.', 'clanbite' ) . '</p></div>', clanbite_block_fragment_allowed_html() );
	return;
}

$config = array(
	'eventType'     => $event_type,
	'eventId'       => $event_id,
	'showAttendees' => (bool) $show_attendees,
	'restUrl'       => esc_url_raw( rest_url( 'clanbite/v1' ) ),
	'nonce'         => wp_create_nonce( 'wp_rest' ),
	'loggedIn'      => is_user_logged_in(),
	'loginUrl'      => wp_login_url( get_permalink() ),
	'canView'       => true,
	'i18n'          => array(
		'currentPrefix'   => __( 'Your response: ', 'clanbite' ),
		'logInToRsvp'     => __( 'Log in to respond', 'clanbite' ),
		'noAttendees'     => __( 'No responses yet.', 'clanbite' ),
		'attendeesHidden' => __( 'Attendee list is hidden.', 'clanbite' ),
		'statusLabels'    => array(
			'accepted'  => __( 'Accepted', 'clanbite' ),
			'declined'  => __( 'Declined', 'clanbite' ),
			'tentative' => __( 'Tentative', 'clanbite' ),
		),
		'buttonLabels'    => array(
			'accepted'  => __( 'Accepted', 'clanbite' ),
			'declined'  => __( 'Declined', 'clanbite' ),
			'tentative' => __( 'Tentative', 'clanbite' ),
		),
	),
);

// The attendee list starts open (see view.js `panelOpen`); tell the server so `hidden` bindings resolve.
wp_interactivity_state( 'clanbite-event-rsvp', array( 'attendeesOpen' => true ) );

$wrapper = get_block_wrapper_attributes(
	array(
		'class' => 'clanbite-event-rsvp',
	),
	$block
);

$event_rsvp_root_open = '<div '
	. trim( (string) $wrapper )
	. ' data-wp-interactive="clanbite-event-rsvp"'
	. ' data-wp-context="' . esc_attr( wp_json_encode( $config ) ) . '"'
	. ' data-wp-init="callbacks.init"'
	. '>';
?>
<?php ob_start(); ?>
<?php clanbite_echo_block_fragment_html( $event_rsvp_root_open ); ?>
	<div class="clanbite-event-rsvp__actions">
		<?php if ( is_user_logged_in() ) : ?>
			<div class="clanbite-event-rsvp__buttons" role="group" aria-label="<?php esc_attr_e( 'RSVP', 'clanbite' ); ?>">
				<button type="button" class="wp-element-button clanbite-button clanbite-button--ghost clanbite-button--small clanbite-event-rsvp__btn" data-clanbite-rsvp-status="accepted" data-wp-on--click="actions.postRsvp"><?php echo esc_html( $config['i18n']['buttonLabels']['accepted'] ); ?></button>
				<button type="button" class="wp-element-button clanbite-button clanbite-button--ghost clanbite-button--small clanbite-event-rsvp__btn" data-clanbite-rsvp-status="tentative" data-wp-on--click="actions.postRsvp"><?php echo esc_html( $config['i18n']['buttonLabels']['tentative'] ); ?></button>
				<button type="button" class="wp-element-button clanbite-button clanbite-button--ghost clanbite-button--small clanbite-event-rsvp__btn" data-clanbite-rsvp-status="declined" data-wp-on--click="actions.postRsvp"><?php echo esc_html( $config['i18n']['buttonLabels']['declined'] ); ?></button>
			</div>
		<?php endif; ?>
		<p class="clanbite-event-rsvp__status" aria-live="polite">
			<?php if ( ! is_user_logged_in() ) : ?>
				<a href="<?php echo esc_url( $config['loginUrl'] ); ?>"><?php echo esc_html( $config['i18n']['logInToRsvp'] ); ?></a>
			<?php endif; ?>
		</p>
	</div>
	<?php if ( $show_attendees ) : ?>
		<div class="clanbite-event-rsvp__attendees">
			<div class="clanbite-event-rsvp__attendees-head">
				<button type="button" class="wp-element-button clanbite-button clanbite-button--ghost clanbite-button--small clanbite-event-rsvp__toggle" data-wp-on--click="actions.toggleAttendees" data-wp-bind--aria-expanded="state.attendeesOpen">
					<span class="clanbite-event-rsvp__toggle-text" data-wp-bind--hidden="!state.attendeesOpen"><?php esc_html_e( 'Hide responses', 'clanbite' ); ?></span>
					<span class="clanbite-event-rsvp__toggle-text" hidden data-wp-bind--hidden="state.attendeesOpen"><?php esc_html_e( 'Show responses', 'clanbite' ); ?></span>
				</button>
				<h3 class="clanbite-event-rsvp__attendees-heading"><?php esc_html_e( 'Responses', 'clanbite' ); ?></h3>
			</div>
			<div class="clanbite-event-rsvp__attendees-body" data-wp-bind--hidden="!state.attendeesOpen">
				<p class="clanbite-event-rsvp__attendees-note" hidden></p>
				<ul class="clanbite-event-rsvp__list"></ul>
			</div>
		</div>
	<?php endif; ?>
</div>
<?php echo wp_kses( (string) ob_get_clean(), clanbite_block_fragment_allowed_html() ); ?>
