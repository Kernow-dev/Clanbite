<?php
/**
 * Server render for the Invitation block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Invites\Landing;

$code    = Landing::current_code();
$preview = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
if ( '' === $code && ! $preview ) {
	return;
}
$view   = '' !== $code ? Landing::view( $code ) : array( 'status' => 'invalid' );
$notice = '' !== $code ? Landing::take_notice() : '';

$messages = array(
	'invalid' => __( 'This invite is not valid.', 'clanbite' ),
	'expired' => __( 'This invite has expired. Ask for a new one.', 'clanbite' ),
	'used'    => __( 'This invite has already been used. Ask for a new one.', 'clanbite' ),
	'rate'    => __( 'Too many tries. Please wait a few minutes.', 'clanbite' ),
);

// On the invitation page itself this is the page's one main heading; placed in another page it is a section heading.
$heading = '' !== (string) get_query_var( 'clanbite_invite' ) ? 'h1' : 'h2'; // Only ever one of two fixed tag names.

echo '<div ' . get_block_wrapper_attributes( array( 'class' => 'clanbite-invite' ), $block ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes().
if ( '' !== $notice ) {
	echo '<p class="clanbite-invite__notice" role="alert">' . esc_html( $notice ) . '</p>';
}
if ( 'ok' !== $view['status'] ) {
	echo '<' . esc_attr( $heading ) . ' class="clanbite-invite__name">' . esc_html( $messages[ $view['status'] ] ?? $messages['invalid'] ) . '</' . esc_attr( $heading ) . '>';
	echo '<div class="clanbite-invite__actions"><a class="wp-element-button clanbite-button clanbite-button--ghost" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the site', 'clanbite' ) . '</a></div></div>';
	return;
}

if ( '' !== $view['avatar'] ) {
	echo '<div class="clanbite-invite__avatar">' . wp_kses_post( $view['avatar'] ) . '</div>';
}
echo '<p class="clanbite-invite__eyebrow">' . esc_html(
	'' !== $view['inviter']
		/* translators: 1: person who made the link, 2: "team" or "group". */
		? sprintf( __( '%1$s invited you to join this %2$s', 'clanbite' ), $view['inviter'], $view['label'] )
		/* translators: %s: "team" or "group". */
		: sprintf( __( 'You are invited to join this %s', 'clanbite' ), $view['label'] )
) . '</p>';
echo '<' . esc_attr( $heading ) . ' class="clanbite-invite__name">' . esc_html( $view['name'] ) . '</' . esc_attr( $heading ) . '>';
if ( $view['members'] >= 0 ) {
	/* translators: %s: number of members. */
	echo '<p class="clanbite-invite__meta">' . esc_html( sprintf( _n( '%s member', '%s members', $view['members'], 'clanbite' ), clanbite_format_number( $view['members'] ) ) ) . '</p>';
}

echo '<div class="clanbite-invite__actions">';
if ( ! is_user_logged_in() ) {
	$login = wp_login_url( clanbite_get_invite_link_url( $code ) );
	echo '<a class="wp-element-button clanbite-button clanbite-button--primary" href="' . esc_url( $login ) . '">' . esc_html__( 'Log in to join', 'clanbite' ) . '</a>';
	if ( get_option( 'users_can_register' ) ) {
		echo '<a class="wp-element-button clanbite-button clanbite-button--ghost" href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'Create an account', 'clanbite' ) . '</a>';
	}
} elseif ( $view['member'] ) {
	echo '<a class="wp-element-button clanbite-button clanbite-button--primary" href="' . esc_url( $view['url'] ) . '">' . esc_html__( 'You are already in. Open it', 'clanbite' ) . '</a>';
} else {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'clanbite_invite_accept_' . $code, '_clanbite_invite_nonce' );
	echo '<input type="hidden" name="action" value="clanbite_invite_accept" /><input type="hidden" name="clanbite_invite_code" value="' . esc_attr( $code ) . '" />';
	echo '<button type="submit" class="wp-element-button clanbite-button clanbite-button--primary">' . esc_html__( 'Join', 'clanbite' ) . '</button></form>';
}
echo '</div></div>';
