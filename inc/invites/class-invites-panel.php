<?php
/**
 * The invite links panel inside a settings screen.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Invites;

defined( 'ABSPATH' ) || exit;

/**
 * Draws the form, the links and the record of who joined. It prints fields only: the settings screen wraps them in a form and supplies the
 * Create button, and the buttons for removing and copying are the settings screen's own `data-clanbite-*` buttons.
 *
 * @since 1.15.0
 */
final class Panel {

	/**
	 * Print the panel.
	 *
	 * @since 1.15.0
	 *
	 * @param string $type      Target type.
	 * @param int    $object_id What people are invited to.
	 * @return void
	 */
	public static function render( string $type, int $object_id ): void {
		$target = \clanbite_get_invite_target( $type );
		if ( ! $target || ! call_user_func( $target['can_create'], $object_id, get_current_user_id() ) ) {
			return;
		}
		$expiry = \clanbite_invite_expiry_choices();
		$uses   = \clanbite_invite_use_choices();
		$links  = Service::links_for( $type, $object_id );
		$joins  = Service::joins_for( $type, $object_id );
		$name   = static fn( int $id ): string => $id > 0 ? \clanbite_get_player_name( $id, array( 'context' => 'invite' ) ) : '';
		$time   = static fn( string $when ): string => \clanbite_format_time(
			$when,
			array(
				'type'    => 'datetime',
				'gmt'     => true,
				'context' => 'invite',
			)
		);

		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %s: "team" or "group". */
				__( 'Anyone with a link can join this %s with one click. Choose how long the link works and how many people can use it.', 'clanbite' ),
				(string) $target['label']
			)
		) . '</p>';

		echo '<p><label for="clanbite_invite_expires">' . esc_html__( 'Link expires after', 'clanbite' ) . '</label><select id="clanbite_invite_expires" name="clanbite_invite_expires">';
		foreach ( $expiry as $key => $choice ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( '7d', (string) $key, false ) . '>' . esc_html( (string) $choice['label'] ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="clanbite_invite_uses">' . esc_html__( 'Number of uses', 'clanbite' ) . '</label><select id="clanbite_invite_uses" name="clanbite_invite_uses">';
		foreach ( $uses as $number => $label ) {
			echo '<option value="' . esc_attr( (string) $number ) . '"' . selected( 0, (int) $number, false ) . '>' . esc_html( (string) $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="clanbite_invite_note">' . esc_html__( 'Note (only you see it)', 'clanbite' ) . '</label><input type="text" id="clanbite_invite_note" name="clanbite_invite_note" maxlength="120" /></p>';

		echo '<h3 class="clanbite-invites__heading">' . esc_html__( 'Your links', 'clanbite' ) . '</h3>';
		if ( array() === $links ) {
			echo '<p class="description">' . esc_html__( 'No invite links yet.', 'clanbite' ) . '</p>';
		} else {
			echo '<ul class="clanbite-invites__list">';
			foreach ( $links as $link ) {
				self::row( $link, $name, $time );
			}
			echo '</ul>';
		}

		echo '<h3 class="clanbite-invites__heading">' . esc_html__( 'Who joined', 'clanbite' ) . '</h3>';
		if ( array() === $joins ) {
			echo '<p class="description">' . esc_html__( 'Nobody has joined through a link yet.', 'clanbite' ) . '</p>';
			return;
		}
		echo '<table class="clanbite-invites__joins"><thead><tr><th scope="col">' . esc_html__( 'Member', 'clanbite' ) . '</th><th scope="col">' . esc_html__( 'Invited by', 'clanbite' ) . '</th><th scope="col">' . esc_html__( 'Joined', 'clanbite' ) . '</th></tr></thead><tbody>';
		foreach ( $joins as $join ) {
			echo '<tr><td>' . esc_html( $name( (int) $join->invitee_id ) ) . '</td><td>' . esc_html( $name( (int) $join->inviter_id ) ) . '</td><td>' . esc_html( $time( (string) $join->joined_at ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * One link in the list.
	 *
	 * @param object   $link Link row.
	 * @param callable $name Person's name from an ID.
	 * @param callable $time Formatted time from a UTC string.
	 * @return void
	 */
	private static function row( object $link, callable $name, callable $time ): void {
		$state  = Service::state( $link );
		$labels = array(
			'ok'      => __( 'Working', 'clanbite' ),
			'revoked' => __( 'Removed', 'clanbite' ),
			'expired' => __( 'Expired', 'clanbite' ),
			'used_up' => __( 'All used', 'clanbite' ),
		);
		$url    = \clanbite_get_invite_link_url( (string) $link->code );
		$field  = 'clanbite-invite-url-' . (int) $link->id;
		$uses   = null === $link->max_uses
			/* translators: %s: how many people used the link. */
			? sprintf( _n( '%s use', '%s uses', (int) $link->uses, 'clanbite' ), \clanbite_format_number( (int) $link->uses ) )
			/* translators: 1: uses so far, 2: uses allowed. */
			: sprintf( __( '%1$s of %2$s uses', 'clanbite' ), \clanbite_format_number( (int) $link->uses ), \clanbite_format_number( (int) $link->max_uses ) );
		$when = empty( $link->expires_at )
			? __( 'Never expires', 'clanbite' )
			/* translators: %s: date and time. */
			: sprintf( __( 'Expires %s', 'clanbite' ), $time( (string) $link->expires_at ) );

		echo '<li class="clanbite-invites__item is-' . esc_attr( $state ) . '">';
		echo '<div class="clanbite-invites__line">';
		echo '<label class="screen-reader-text" for="' . esc_attr( $field ) . '">' . esc_html__( 'Invite link', 'clanbite' ) . '</label>';
		echo '<input type="text" readonly class="clanbite-invites__url" id="' . esc_attr( $field ) . '" value="' . esc_attr( $url ) . '" />';
		if ( 'ok' === $state ) {
			echo '<button type="button" class="wp-element-button clanbite-button clanbite-button--ghost clanbite-button--small" data-clanbite-copy="#' . esc_attr( $field ) . '">' . esc_html__( 'Copy', 'clanbite' ) . '</button>';
			echo '<button type="button" class="wp-element-button clanbite-button clanbite-button--danger clanbite-button--small" data-clanbite-action-url="' . esc_url( rest_url( 'clanbite/v1/invite-links/' . (int) $link->id . '/revoke' ) ) . '" data-clanbite-action-method="POST" data-clanbite-action-confirm="' . esc_attr__( 'Remove this invite link? It stops working at once.', 'clanbite' ) . '" data-clanbite-action-reload="1" data-clanbite-action-success-message="' . esc_attr__( 'Invite link removed.', 'clanbite' ) . '">' . esc_html__( 'Remove', 'clanbite' ) . '</button>';
		}
		echo '</div>';
		echo '<p class="clanbite-invites__meta">' . esc_html( $labels[ $state ] ?? '' ) . ' · ' . esc_html( $uses ) . ' · ' . esc_html( $when ) . ' · ' . esc_html( $name( (int) $link->creator_id ) ) . ( '' !== (string) $link->note ? ' · ' . esc_html( (string) $link->note ) : '' ) . '</p>';
		echo '</li>';
	}
}
