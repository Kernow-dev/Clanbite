<?php
/**
 * How much of their profile a player has filled in.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * The steps to a complete profile, and which the player has done.
 *
 * @since 1.10.0
 *
 * @param int $user_id Player.
 * @return array<string, array{label: string, done: bool, url: string}> Keyed by step.
 */
function clanbite_players_get_profile_completion( int $user_id ): array {
	if ( $user_id < 1 ) {
		return array();
	}
	$settings = trailingslashit( clanbite_players_url( 'settings/profile/profile-info' ) );
	$filled   = static fn( string $key ): bool => '' !== trim( wp_strip_all_tags( (string) get_user_meta( $user_id, $key, true ) ) );

	$social = false;
	foreach ( array_keys( clanbite_players_get_social_profile_field_definitions() ) as $slug ) {
		$social = $social || $filled( clanbite_players_social_profile_meta_key( (string) $slug ) );
	}

	$steps = array(
		'avatar'  => array( __( 'Add a profile picture', 'clanbite' ), (int) get_user_meta( $user_id, 'clanbite_player_avatar_id', true ) > 0 ),
		'cover'   => array( __( 'Add a cover image', 'clanbite' ), (int) get_user_meta( $user_id, 'clanbite_player_cover_id', true ) > 0 ),
		'tagline' => array( __( 'Write a tagline', 'clanbite' ), $filled( 'clanbite_player_tagline' ) ),
		'bio'     => array( __( 'Tell people about yourself', 'clanbite' ), $filled( 'clanbite_player_bio' ) ),
		'country' => array( __( 'Choose your country', 'clanbite' ), $filled( 'clanbite_player_country' ) ),
		'social'  => array( __( 'Link a social network', 'clanbite' ), $social, trailingslashit( clanbite_players_url( 'settings/profile/social-networks' ) ) ),
	);
	if ( post_type_exists( 'clanbite_team' ) ) {
		$steps['team'] = array( __( 'Join or create a team', 'clanbite' ), array() !== clanbite_players_get_team_ids( $user_id ), clanbite_teams_url() );
	}

	$out = array();
	foreach ( $steps as $key => $step ) {
		$out[ $key ] = array(
			'label' => $step[0],
			'done'  => (bool) $step[1],
			'url'   => (string) ( $step[2] ?? $settings ),
		);
	}

	/**
	 * Filters the steps to a complete profile. Add-ons add their own, for example "add a friend".
	 *
	 * @since 1.10.0
	 *
	 * @param array<string, array{label: string, done: bool, url: string}> $out     Steps.
	 * @param int                                                         $user_id Player.
	 */
	return (array) apply_filters( 'clanbite_profile_completion_steps', $out, $user_id );
}
