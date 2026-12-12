<?php
/**
 * Wording of the Steam extension, editable under Clanbite → Steam → Messages.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Registers every sentence the Steam sign-in shows through the message registry, so a site owner can reword it.
 *
 * @since 1.15.0
 */
final class Messages {

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter(
			'clanbite_message_groups',
			static function ( $groups ) {
				$groups          = is_array( $groups ) ? $groups : array();
				$groups['steam'] = __( 'Steam', 'clanbite' );
				return $groups;
			}
		);
		add_filter(
			'clanbite_message_group_extensions',
			static function ( $map ) {
				$map          = is_array( $map ) ? $map : array();
				$map['steam'] = 'clanbite_steam';
				return $map;
			}
		);
		add_filter(
			'clanbite_message_definitions',
			static fn( $definitions ) => array_merge( is_array( $definitions ) ? $definitions : array(), self::definitions() )
		);
	}

	/**
	 * Message definitions.
	 *
	 * @since 1.15.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		$def = static fn( string $label, string $text, string $where ): array => array(
			'group'       => 'steam',
			'label'       => $label,
			'default'     => $text,
			'description' => $where,
		);

		return array(
			'steam.error.disabled'            => $def( __( 'Sign in: Steam is off', 'clanbite' ), __( 'Signing in with Steam is not available on this site.', 'clanbite' ), __( 'Shown when Steam sign-in is switched off.', 'clanbite' ) ),
			'steam.error.failed'              => $def( __( 'Sign in: Steam could not confirm you', 'clanbite' ), __( 'Steam could not confirm who you are. Please try again.', 'clanbite' ), __( 'Shown on the sign-in page when Steam’s answer was refused.', 'clanbite' ) ),
			'steam.error.expired'             => $def( __( 'Sign in: took too long', 'clanbite' ), __( 'That took too long or was started in another browser. Please try again.', 'clanbite' ), __( 'Shown when the sign-in was not finished in time.', 'clanbite' ) ),
			'steam.error.already_linked'      => $def( __( 'Link: Steam account in use', 'clanbite' ), __( 'That Steam account is already linked to another member.', 'clanbite' ), __( 'Shown when someone tries to link a Steam account another member has linked.', 'clanbite' ) ),
			'steam.error.registration_closed' => $def( __( 'Sign in: new accounts closed', 'clanbite' ), __( 'No account is linked to that Steam account, and new accounts cannot be created here.', 'clanbite' ), __( 'Shown when a new visitor signs in with Steam but registration is closed.', 'clanbite' ) ),
			'steam.error.rate_limited'        => $def( __( 'Sign in: too many tries', 'clanbite' ), __( 'Too many attempts. Please wait a while and try again.', 'clanbite' ), __( 'Shown when a visitor starts Steam sign-in too often.', 'clanbite' ) ),
			'steam.error.blocked'             => $def( __( 'Sign in: account blocked', 'clanbite' ), __( 'This account cannot sign in right now.', 'clanbite' ), __( 'Shown when another plugin refuses the member.', 'clanbite' ) ),
			'steam.notice.linked'             => $def( __( 'Link: done', 'clanbite' ), __( 'Your Steam account is linked.', 'clanbite' ), __( 'Shown after a member links Steam.', 'clanbite' ) ),
			'steam.notice.unlinked'           => $def( __( 'Unlink: done', 'clanbite' ), __( 'Your Steam account was unlinked and what we stored from it was deleted.', 'clanbite' ), __( 'Shown after a member unlinks Steam.', 'clanbite' ) ),
			'steam.notice.sync_queued'        => $def( __( 'Sync: started', 'clanbite' ), __( 'Your Steam information is being refreshed. It may take a few minutes to show.', 'clanbite' ), __( 'Shown after a member asks for a refresh.', 'clanbite' ) ),
			'steam.notice.sync_wait'          => $def( __( 'Sync: too soon', 'clanbite' ), __( 'You refreshed a moment ago. Please wait a few minutes before asking again.', 'clanbite' ), __( 'Shown when a member asks for a refresh too often.', 'clanbite' ) ),
			'steam.notice.email_needed'       => $def( __( 'Add an email', 'clanbite' ), __( 'You signed up with Steam, so we have no email address for you. Add one under Account so you can reset your password and receive notifications.', 'clanbite' ), __( 'Shown to a member who registered through Steam until they add an email.', 'clanbite' ) ),
		);
	}

	/**
	 * One message.
	 *
	 * @since 1.15.0
	 *
	 * @param string $key Key from {@see Messages::definitions()}.
	 * @return string
	 */
	public static function get( string $key ): string {
		if ( function_exists( 'clanbite_get_message' ) ) {
			$text = (string) \clanbite_get_message( $key );
			if ( '' !== $text ) {
				return $text;
			}
		}
		$all = self::definitions();

		return (string) ( $all[ $key ]['default'] ?? '' );
	}
}
