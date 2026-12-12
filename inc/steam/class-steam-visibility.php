<?php
/**
 * Who may see a member's Steam information.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Each member chooses an audience for each kind of Steam information. Until they choose, the site's default applies (**Only me** unless
 * the owner changed it), so linking Steam never makes anything public by itself. Every place that shows Steam data asks {@see Visibility::can_see()}.
 *
 * @since 1.15.0
 */
final class Visibility {

	private const PANEL = 'privacy-steam';
	private const META  = 'clanbite_steam_privacy';

	/**
	 * What a member can choose an audience for.
	 *
	 * @since 1.15.0
	 *
	 * @return array<string, string> Key => label.
	 */
	public static function kinds(): array {
		return array(
			'games'        => __( 'My games', 'clanbite' ),
			'playtime'     => __( 'Hours played', 'clanbite' ),
			'achievements' => __( 'Achievements', 'clanbite' ),
			'status'       => __( 'What I am playing right now', 'clanbite' ),
			'friends'      => __( 'Which of my Steam friends are here', 'clanbite' ),
			'profile'      => __( 'My Steam name, level and link', 'clanbite' ),
		);
	}

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'clanbite_players_settings_nav_privacy_sub_items', array( self::class, 'nav' ), 30 );
		add_action( 'clanbite_player_settings_panel_' . self::PANEL, array( self::class, 'render' ) );
		add_action( 'clanbite_save_player_settings', array( self::class, 'save' ), 10, 4 );
	}

	/**
	 * A member's audience for one kind of information.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $user_id Member.
	 * @param string $kind    A key from {@see Visibility::kinds()}.
	 * @return string `everyone`, `members`, `friends` or `only_me`.
	 */
	public static function audience( int $user_id, string $kind ): string {
		$saved   = get_user_meta( $user_id, self::META, true );
		$choices = function_exists( 'clanbite_players_audience_choices' ) ? array_keys( \clanbite_players_audience_choices() ) : array( 'everyone', 'members', 'only_me' );
		$value   = is_array( $saved ) && isset( $saved[ $kind ] ) ? (string) $saved[ $kind ] : (string) \clanbite_steam_setting( 'default_privacy', 'only_me' );

		return in_array( $value, $choices, true ) ? $value : 'only_me';
	}

	/**
	 * Whether a viewer may see one kind of a member's Steam information.
	 *
	 * @since 1.15.0
	 *
	 * @param int    $user_id   Member whose information it is.
	 * @param string $kind      A key from {@see Visibility::kinds()}.
	 * @param int    $viewer_id Person looking (0 when signed out).
	 * @return bool
	 */
	public static function can_see( int $user_id, string $kind, int $viewer_id ): bool {
		if ( ! \clanbite_steam_connected() || '' === \clanbite_steam_get_steam_id( $user_id ) ) {
			return false;
		}
		$allowed = function_exists( 'clanbite_players_viewer_in_audience' )
			&& \clanbite_players_viewer_in_audience( self::audience( $user_id, $kind ), $user_id, $viewer_id );

		/**
		 * Filters whether a viewer may see a kind of a member's Steam information.
		 *
		 * @since 1.15.0
		 *
		 * @param bool   $allowed   Whether the member's own choice allows it.
		 * @param int    $user_id   Member whose information it is.
		 * @param string $kind      `games`, `playtime`, `achievements`, `status` or `friends`.
		 * @param int    $viewer_id Person looking (0 when signed out).
		 */
		return (bool) apply_filters( 'clanbite_steam_can_see', $allowed, $user_id, $kind, $viewer_id );
	}

	/**
	 * Add the panel to the Privacy section.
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
		if ( $user_id < 1 || ! \clanbite_steam_connected() || ! function_exists( 'clanbite_players_audience_choices' ) ) {
			return;
		}
		?>
		<div class="settings-section">
			<h2 class="settings-section-title"><?php esc_html_e( 'Who can see your Steam information', 'clanbite' ); ?></h2>
			<?php if ( '' === \clanbite_steam_get_steam_id( $user_id ) ) : ?>
				<p class="description"><?php esc_html_e( 'Link your Steam account first (Account → Steam), then choose here who sees what.', 'clanbite' ); ?></p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Linking Steam shows nothing to anyone by itself. You always see your own.', 'clanbite' ); ?></p>
				<?php foreach ( self::kinds() as $kind => $label ) : ?>
					<div class="settings-section-row">
						<div class="form-item" style="width:100%">
							<label for="clanbite-steam-vis-<?php echo esc_attr( $kind ); ?>"><?php echo esc_html( $label ); ?></label>
							<div class="form-input">
								<select id="clanbite-steam-vis-<?php echo esc_attr( $kind ); ?>" name="clanbite_steam_vis_<?php echo esc_attr( $kind ); ?>">
									<?php foreach ( \clanbite_players_audience_choices() as $value => $text ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( self::audience( $user_id, $kind ), $value ); ?>><?php echo esc_html( $text ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Save the choices sent with the settings form.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $filtered Filtered form data.
	 * @param mixed $data     Raw form data.
	 * @param mixed $files    Uploaded files.
	 * @param mixed $user_id  Member saving.
	 * @return void
	 */
	public static function save( $filtered, $data, $files, $user_id ): void {
		unset( $files );
		$user_id = (int) $user_id;
		if ( $user_id < 1 || get_current_user_id() !== $user_id || ! function_exists( 'clanbite_players_audience_choices' ) ) {
			return;
		}
		$src     = is_array( $filtered ) ? $filtered : array();
		$raw     = is_array( $data ) ? $data : array();
		$choices = array_keys( \clanbite_players_audience_choices() );
		$saved   = get_user_meta( $user_id, self::META, true );
		$saved   = is_array( $saved ) ? $saved : array();
		$changed = false;
		foreach ( array_keys( self::kinds() ) as $kind ) {
			$field = 'clanbite_steam_vis_' . $kind;
			$value = isset( $src[ $field ] ) ? $src[ $field ] : ( $raw[ $field ] ?? null );
			if ( is_string( $value ) && in_array( sanitize_key( $value ), $choices, true ) ) {
				$saved[ $kind ] = sanitize_key( $value );
				$changed        = true;
			}
		}
		if ( $changed ) {
			update_user_meta( $user_id, self::META, $saved );
		}
	}
}
