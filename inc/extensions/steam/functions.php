<?php
/**
 * Theme-safe helpers for the Steam extension.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default values of the Steam settings (`clanbite_steam_settings`).
 *
 * @since 1.15.0
 *
 * @return array<string, mixed>
 */
function clanbite_steam_settings_defaults(): array {
	return array(
		'connected'        => false,
		'api_key'          => '',
		'login_enabled'    => true,
		'registration'     => 'wordpress',
		'require_email'    => false,
		'import_avatar'    => true,
		'image_fallback'   => 'placeholder',
		'default_privacy'  => 'only_me',
		'sync_hours'       => 6,
		'games_cap'        => 20,
		'daily_call_limit' => 80000,
		'stats_cap'        => 3,
		'profile_tab'      => true,
	);
}

/**
 * Whether the Steam extension is installed (Clanbite → Extensions).
 *
 * @since 1.15.0
 *
 * @return bool
 */
function clanbite_steam_extension_active(): bool {
	if ( ! class_exists( \Kernowdev\Clanbite\Extensions\Loader::class ) ) {
		return false;
	}

	$active = \Kernowdev\Clanbite\Extensions\Loader::instance()->is_extension_installed( 'clanbite_steam' );

	/**
	 * Filters whether the Steam extension is considered active.
	 *
	 * @since 1.15.0
	 *
	 * @param bool $active True when `clanbite_steam` is in the installed-extensions option.
	 */
	return (bool) apply_filters( 'clanbite_steam_extension_active', $active );
}

/**
 * One Steam setting: the saved value, else its default.
 *
 * @since 1.15.0
 *
 * @param string $key      Setting key.
 * @param mixed  $fallback Returned for an unknown key.
 * @return mixed
 */
function clanbite_steam_setting( string $key, $fallback = null ) {
	$defaults = clanbite_steam_settings_defaults();
	$saved    = get_option( 'clanbite_steam_settings', array() );
	$saved    = is_array( $saved ) ? $saved : array();
	$values   = array_merge( $defaults, $saved );

	return array_key_exists( $key, $values ) ? $values[ $key ] : $fallback;
}

/**
 * Whether the site owner has agreed to Clanbite talking to Steam.
 *
 * Nothing in the Steam extension contacts Steam until this is true: the extension must be installed and the "Connect to Steam" box ticked.
 * Returning true from the filter counts as the owner's consent, so only do so when they have agreed to what is sent.
 *
 * @since 1.15.0
 *
 * @return bool
 */
function clanbite_steam_connected(): bool {
	$connected = clanbite_steam_extension_active() && (bool) clanbite_steam_setting( 'connected', false );

	/**
	 * Filters whether Clanbite may contact Steam.
	 *
	 * @since 1.15.0
	 *
	 * @param bool $connected Whether the extension is installed and the owner ticked "Connect to Steam".
	 */
	return (bool) apply_filters( 'clanbite_steam_connected', $connected );
}

/**
 * The site's Steam Web API key (a `CLANBITE_STEAM_API_KEY` constant wins over the saved setting).
 *
 * @since 1.15.0
 *
 * @return string Empty when none is set.
 */
function clanbite_steam_api_key(): string {
	if ( defined( 'CLANBITE_STEAM_API_KEY' ) && is_string( CLANBITE_STEAM_API_KEY ) && '' !== CLANBITE_STEAM_API_KEY ) {
		return preg_replace( '/[^A-Za-z0-9]/', '', CLANBITE_STEAM_API_KEY );
	}

	return preg_replace( '/[^A-Za-z0-9]/', '', \Kernowdev\Clanbite\Steam\Crypto::open( (string) clanbite_steam_setting( 'api_key', '' ) ) );
}

/**
 * The linked Steam ID (64-bit, as a string) of a member.
 *
 * @since 1.15.0
 *
 * @param int $user_id User ID.
 * @return string Empty when the member has not linked Steam.
 */
function clanbite_steam_get_steam_id( int $user_id ): string {
	$id = (string) get_user_meta( $user_id, 'clanbite_steam_id', true );

	return preg_match( '/^\d{17}$/', $id ) ? $id : '';
}

/**
 * The member a Steam ID is linked to.
 *
 * @since 1.15.0
 *
 * @param string $steam_id 64-bit Steam ID.
 * @return int User ID, 0 when nobody has linked it.
 */
function clanbite_steam_get_user_id( string $steam_id ): int {
	if ( ! preg_match( '/^\d{17}$/', $steam_id ) ) {
		return 0;
	}
	$ids = get_users(
		array(
			'meta_key'   => 'clanbite_steam_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One exact, rare lookup by Steam ID.
			'meta_value' => $steam_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			'number'     => 1,
			'fields'     => 'ID',
		)
	);

	return $ids ? (int) $ids[0] : 0;
}

/**
 * Address of the member's Connected accounts panel in player settings.
 *
 * @since 1.15.0
 *
 * @return string
 */
function clanbite_steam_settings_url(): string {
	return function_exists( 'clanbite_players_url' ) ? clanbite_players_url( 'settings/account/account-steam/' ) : home_url( '/' );
}
