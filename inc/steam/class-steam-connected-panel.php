<?php
/**
 * "Steam" under Account in player settings: link, unlink, and what is stored.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * The member's own view of their Steam link. Linking is something they start; Unlink deletes everything stored from Steam at once.
 *
 * @since 1.15.0
 */
final class Connected_Panel {

	private const PANEL = 'account-steam';

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'clanbite_players_settings_nav_account_sub_items', array( self::class, 'nav' ), 30 );
		add_action( 'clanbite_player_settings_panel_' . self::PANEL, array( self::class, 'render' ) );
	}

	/**
	 * Add the panel to the Account section.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $items Sub-navigation items.
	 * @return array<string, array<string, string>>
	 */
	public static function nav( $items ): array {
		$items = is_array( $items ) ? $items : array();
		if ( \clanbite_steam_connected() ) {
			$items[ self::PANEL ] = array( 'label' => __( 'Steam', 'clanbite' ) );
		}

		return $items;
	}

	/**
	 * Print the panel.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function render(): void {
		$user_id = get_current_user_id();
		if ( $user_id < 1 || ! \clanbite_steam_connected() ) {
			return;
		}
		$steam_id = \clanbite_steam_get_steam_id( $user_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A code to look up, not an action.
		$notice = isset( $_GET['clanbite_steam_notice'] ) ? sanitize_key( wp_unslash( $_GET['clanbite_steam_notice'] ) ) : '';
		?>
		<div class="settings-section">
			<h2 class="settings-section-title"><?php esc_html_e( 'Steam', 'clanbite' ); ?></h2>
			<?php
			if ( 'linked' === $notice ) {
				echo '<p class="notice notice-success" role="status">' . esc_html( Messages::get( 'steam.notice.linked' ) ) . '</p>';
			} elseif ( 'unlinked' === $notice ) {
				echo '<p class="notice notice-success" role="status">' . esc_html( Messages::get( 'steam.notice.unlinked' ) ) . '</p>';
			} elseif ( 'sync-queued' === $notice || 'sync-wait' === $notice ) {
				echo '<p class="notice notice-success" role="status">' . esc_html( Messages::get( 'steam.notice.' . str_replace( '-', '_', $notice ) ) ) . '</p>';
			} elseif ( 0 === strpos( $notice, 'error-' ) && array_key_exists( 'steam.error.' . substr( $notice, 6 ), Messages::definitions() ) ) {
				echo '<p class="notice notice-error" role="alert">' . esc_html( Messages::get( 'steam.error.' . substr( $notice, 6 ) ) ) . '</p>';
			}
			if ( Accounts::needs_email( $user_id ) ) {
				echo '<p class="notice notice-warning" role="alert">' . esc_html( Messages::get( 'steam.notice.email_needed' ) ) . '</p>';
			}
			?>
			<?php if ( '' === $steam_id ) : ?>
				<p class="description"><?php esc_html_e( 'Link your Steam account to sign in with it and show your games on your profile. You go to Steam to confirm; we never see your Steam password.', 'clanbite' ); ?></p>
				<p><a class="wp-element-button clanbite-button clanbite-button--primary" href="<?php echo esc_url( Flow::start_url( 'link' ) ); ?>"><?php esc_html_e( 'Link Steam', 'clanbite' ); ?></a></p>
			<?php else : ?>
				<p>
					<?php
					/* translators: %s: 17-digit Steam ID. */
					echo esc_html( sprintf( __( 'Linked to Steam ID %s.', 'clanbite' ), $steam_id ) );
					?>
				</p>
				<p class="description"><?php esc_html_e( 'We store your Steam ID and, once you choose to show them, your games and achievements. Unlinking deletes all of it.', 'clanbite' ); ?></p>
				<?php
				$synced = (int) get_user_meta( $user_id, 'clanbite_steam_synced_at', true );
				if ( \clanbite_steam_api_key() ) :
					?>
					<p class="description">
						<?php
						echo esc_html(
							$synced
								? sprintf(
									/* translators: %s: how long ago, for example "2 hours". */
									__( 'Last refreshed %s ago.', 'clanbite' ),
									clanbite_format_time(
										$synced,
										array(
											'type'    => 'duration',
											'context' => 'steam',
										)
									)
								)
								: __( 'Not refreshed yet. It starts in the background.', 'clanbite' )
						);
						?>
					</p>
					<p><a class="wp-element-button clanbite-button clanbite-button--ghost" href="<?php echo esc_url( Flow::sync_url() ); ?>"><?php esc_html_e( 'Refresh now', 'clanbite' ); ?></a></p>
				<?php endif; ?>
				<p><a class="wp-element-button clanbite-button clanbite-button--danger" href="<?php echo esc_url( Flow::unlink_url() ); ?>"><?php esc_html_e( 'Unlink Steam and delete its data', 'clanbite' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
