<?php
/**
 * Avatar and cover images for anything stored as a post (teams, groups): the same focal point and zoom editor players have.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Players\Player_Media;

/**
 * One implementation of "set an avatar and a cover image" for teams, groups and any add-on entity kept in a post.
 *
 * The editor popup (`clanbite-player-media-editor.js`) is shared with player settings and works on fixed field names
 * (`profile_avatar`, `profile_avatar_focal_x/y`, `profile_avatar_zoom`, `profile_cover`, `profile_cover_position_x/y`,
 * `profile_cover_zoom`, `profile_avatar_remove`, `profile_cover_remove`). {@see Entity_Media::render_editor()} prints those fields and
 * {@see Entity_Media::save()} reads them, so a team or group form needs nothing else.
 *
 * Register another kind of entity with the `clanbite_entity_media_types` filter. Extra meta is stored beside the avatar and cover IDs:
 * `{avatar key without _id}_source_id`, `_focal_x`, `_focal_y`, `_zoom` and `{cover key without _id}_position_x`, `_position_y`, `_zoom`.
 *
 * @since 1.15.0
 */
final class Entity_Media {

	/**
	 * Entity kinds that can have images.
	 *
	 * @since 1.15.0
	 *
	 * @return array<string, array{post_type: string, avatar_key: string, cover_key: string, subdir: string, label: string}>
	 */
	public static function types(): array {
		$types = array(
			'team' => array(
				'post_type'  => 'clanbite_team',
				'avatar_key' => 'clanbite_team_avatar_id',
				'cover_key'  => 'clanbite_team_cover_id',
				'subdir'     => 'clanbite/teams/%d',
				'label'      => __( 'team', 'clanbite' ),
			),
		);

		/**
		 * Filters the kinds of entity that use the shared avatar and cover editor.
		 *
		 * Each entry: `post_type`, `avatar_key` and `cover_key` (post meta holding the attachment IDs), `subdir` (a path under uploads
		 * with one `%d` for the entity ID) and `label` (a lowercase noun, used in the editor's wording).
		 *
		 * @since 1.15.0
		 *
		 * @param array<string, array<string, string>> $types Kinds keyed by slug (`team` is built in).
		 */
		$types = apply_filters( 'clanbite_entity_media_types', $types );

		return is_array( $types ) ? $types : array();
	}

	/**
	 * One kind's definition.
	 *
	 * @since 1.15.0
	 *
	 * @param string $type Kind slug.
	 * @return array<string, string>|null Null when the kind is not registered.
	 */
	public static function type( string $type ): ?array {
		$all = self::types();

		return isset( $all[ $type ]['avatar_key'], $all[ $type ]['cover_key'], $all[ $type ]['post_type'] ) ? $all[ $type ] : null;
	}

	/**
	 * The meta key for a stored value.
	 *
	 * @param array<string, string> $def  Kind definition.
	 * @param string                $name `avatar_source_id`, `avatar_focal_x`, `avatar_focal_y`, `avatar_zoom`, `cover_position_x`, `cover_position_y` or `cover_zoom`.
	 * @return string
	 */
	private static function key( array $def, string $name ): string {
		$base = 0 === strpos( $name, 'avatar' ) ? $def['avatar_key'] : $def['cover_key'];
		$base = preg_replace( '/_id$/', '', $base );

		return $base . '_' . preg_replace( '/^(avatar|cover)_/', '', $name );
	}

	/**
	 * A stored number between limits.
	 *
	 * @param int                   $id       Entity post ID.
	 * @param array<string, string> $def      Kind definition.
	 * @param string                $name     See {@see Entity_Media::key()}.
	 * @param float                 $fallback Value when nothing was stored.
	 * @return float
	 */
	private static function number( int $id, array $def, string $name, float $fallback ): float {
		$raw = get_post_meta( $id, self::key( $def, $name ), true );

		return '' === (string) $raw ? $fallback : (float) $raw;
	}

	/**
	 * What the editor needs to know about an entity's images.
	 *
	 * @since 1.15.0
	 *
	 * @param string $type Kind slug.
	 * @param int    $id   Entity post ID.
	 * @return array<string, mixed> Same shape as {@see Player_Media::editor_state()}.
	 */
	public static function state( string $type, int $id ): array {
		$def = self::type( $type );
		if ( ! $def ) {
			return array();
		}
		$avatar_id = absint( get_post_meta( $id, $def['avatar_key'], true ) );
		$source_id = absint( get_post_meta( $id, self::key( $def, 'avatar_source_id' ), true ) );
		if ( 0 === $source_id ) {
			$source_id = $avatar_id;
		}
		$cover_id = absint( get_post_meta( $id, $def['cover_key'], true ) );

		return array(
			'hasAvatar'       => $avatar_id > 0,
			'hasCover'        => $cover_id > 0,
			'avatarSourceUrl' => $source_id > 0 ? (string) wp_get_attachment_url( $source_id ) : '',
			'avatarFocal'     => array(
				'x'    => Player_Media::clamp_focal( self::number( $id, $def, 'avatar_focal_x', 0.5 ) ),
				'y'    => Player_Media::clamp_focal( self::number( $id, $def, 'avatar_focal_y', 0.5 ) ),
				'zoom' => Player_Media::clamp_zoom( self::number( $id, $def, 'avatar_zoom', 1.0 ) ),
			),
			'coverPosition'   => array(
				'x'    => Player_Media::clamp_focal( self::number( $id, $def, 'cover_position_x', 0.5 ) ),
				'y'    => Player_Media::clamp_focal( self::number( $id, $def, 'cover_position_y', 0.5 ) ),
				'zoom' => Player_Media::clamp_zoom( self::number( $id, $def, 'cover_zoom', 1.0 ) ),
			),
		);
	}

	/**
	 * Inline style for the cover `<img>` that shows the chosen part of the picture, zoomed.
	 *
	 * @since 1.15.0
	 *
	 * @param string $type Kind slug.
	 * @param int    $id   Entity post ID.
	 * @return string `object-position` and, when zoomed, `transform` declarations (empty for an unknown kind).
	 */
	public static function cover_style( string $type, int $id ): string {
		$pos = self::state( $type, $id )['coverPosition'] ?? null;
		if ( ! is_array( $pos ) ) {
			return '';
		}
		$object_position = round( $pos['x'] * 100 ) . '% ' . round( $pos['y'] * 100 ) . '%';
		$style           = 'object-position: ' . $object_position . ';';
		if ( $pos['zoom'] > 1.0 ) {
			$style .= ' transform: scale(' . round( $pos['zoom'], 3 ) . '); transform-origin: ' . $object_position . ';';
		}

		return $style;
	}

	/**
	 * Print the avatar and cover editor with the fields it fills in.
	 *
	 * Put it inside the entity's settings form (a section with `uploads` on) and call {@see Entity_Media::save()} when the form is saved.
	 *
	 * @since 1.15.0
	 *
	 * @param string $type Kind slug.
	 * @param int    $id   Entity post ID.
	 * @return void
	 */
	public static function render_editor( string $type, int $id ): void {
		$def = self::type( $type );
		if ( ! $def || $id < 1 ) {
			return;
		}
		$state     = self::state( $type, $id );
		$avatar    = '';
		$cover     = '';
		$avatar_id = absint( get_post_meta( $id, $def['avatar_key'], true ) );
		$cover_id  = absint( get_post_meta( $id, $def['cover_key'], true ) );
		if ( $avatar_id > 0 ) {
			$avatar = (string) wp_get_attachment_image_url( $avatar_id, 'large' );
		}
		if ( $cover_id > 0 ) {
			$cover = (string) wp_get_attachment_image_url( $cover_id, 'full' );
		}
		$default_avatar = 'team' === $type && function_exists( 'clanbite_teams_get_default_avatar_url' ) ? (string) clanbite_teams_get_default_avatar_url( $id ) : clanbite_get_default_avatar_url( $type );
		$default_cover  = 'team' === $type && function_exists( 'clanbite_teams_get_default_cover_url' ) ? (string) clanbite_teams_get_default_cover_url( $id ) : '';
		if ( '' === $avatar ) {
			$avatar = $default_avatar;
		}
		if ( '' === $cover ) {
			$cover = $default_cover;
		}

		$css_file = clanbite()->path . 'assets/dist/css/clanbite-player-media-editor.css';
		$js_file  = clanbite()->path . 'assets/dist/js/clanbite-player-media-editor.js';
		$css_ver  = (string) ( is_readable( $css_file ) ? filemtime( $css_file ) : Main::VERSION );
		$js_ver   = (string) ( is_readable( $js_file ) ? filemtime( $js_file ) : Main::VERSION );
		wp_enqueue_style( 'clanbite-player-media-editor', clanbite()->url . 'assets/dist/css/clanbite-player-media-editor.css', array(), $css_ver );
		wp_enqueue_script( 'clanbite-player-media-editor', clanbite()->url . 'assets/dist/js/clanbite-player-media-editor.js', array( 'wp-i18n' ), $js_ver, true );

		/* translators: %s: a noun such as "team" or "group". */
		$avatar_title = sprintf( __( 'Your %s avatar', 'clanbite' ), $def['label'] );
		/* translators: %s: a noun such as "team" or "group". */
		$cover_title = sprintf( __( 'Your %s cover image', 'clanbite' ), $def['label'] );
		$config      = array(
			'state'         => $state + array(
				'avatarUrl' => $avatar,
				'coverUrl'  => $cover,
			),
			'defaultAvatar' => $default_avatar,
			'defaultCover'  => $default_cover,
			'maxZoom'       => Player_Media::MAX_ZOOM,
			'i18n'          => array(
				'avatarTitle'   => $avatar_title,
				'coverTitle'    => $cover_title,
				'help'          => __( 'Drag the dot to choose which part of the image is shown. Use the slider to zoom in.', 'clanbite' ),
				'noImage'       => __( 'No image yet. Choose one to get started.', 'clanbite' ),
				'choose'        => __( 'Choose image…', 'clanbite' ),
				'change'        => __( 'Change image…', 'clanbite' ),
				'focalLabel'    => __( 'Focal point', 'clanbite' ),
				'zoomLabel'     => __( 'Zoom', 'clanbite' ),
				'previewLabel'  => __( 'Preview', 'clanbite' ),
				'reset'         => __( 'Reset position', 'clanbite' ),
				'remove'        => __( 'Remove image', 'clanbite' ),
				'confirmRemove' => __( 'Click again to remove', 'clanbite' ),
				'cancel'        => __( 'Cancel', 'clanbite' ),
				'apply'         => __( 'Apply', 'clanbite' ),
				'applied'       => __( 'Done. Press “Save changes” to keep it.', 'clanbite' ),
				'removed'       => __( 'The default image will be used. Press “Save changes” to confirm.', 'clanbite' ),
			),
		);
		/** This filter is documented in inc/extensions/players/class-extension-players.php */
		$config = apply_filters( 'clanbite_player_media_editor_config', $config, $id );
		$pos    = $state['coverPosition'];
		$focal  = $state['avatarFocal'];
		?>
		<div class="clanbite-media-editor is-<?php echo esc_attr( $type ); ?>" data-clanbite-media-editor="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<div class="clanbite-media-header">
				<div class="clanbite-media-header__cover cover-preview">
					<img class="clanbite-media-preview__img" src="<?php echo esc_url( $cover ); ?>" alt="" style="<?php echo esc_attr( self::cover_style( $type, $id ) ); ?>">
					<button type="button" class="clanbite-media-header__button clanbite-media-header__button--cover" data-clanbite-media-open="cover"><?php esc_html_e( 'Set cover image', 'clanbite' ); ?></button>
				</div>
				<div class="clanbite-media-header__avatar avatar-preview">
					<?php
					echo clanbite_render_avatar( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup built and escaped by the core avatar helper.
						array(
							'type'    => $type,
							'id'      => $id,
							'size'    => 'large',
							'context' => $type . '_settings',
						)
					);
					?>
					<button type="button" class="clanbite-media-header__button clanbite-media-header__button--avatar" data-clanbite-media-open="avatar"><?php esc_html_e( 'Set avatar', 'clanbite' ); ?></button>
				</div>
			</div>
			<input type="file" accept="image/png,image/jpeg" hidden id="profile-avatar" name="profile_avatar">
			<input type="hidden" name="profile_avatar_focal_x" value="<?php echo esc_attr( (string) $focal['x'] ); ?>">
			<input type="hidden" name="profile_avatar_focal_y" value="<?php echo esc_attr( (string) $focal['y'] ); ?>">
			<input type="hidden" name="profile_avatar_zoom" value="<?php echo esc_attr( (string) $focal['zoom'] ); ?>">
			<input type="hidden" name="profile_avatar_remove" value="0">
			<input type="file" accept="image/png,image/jpeg" hidden id="profile-cover" name="profile_cover">
			<input type="hidden" name="profile_cover_position_x" value="<?php echo esc_attr( (string) $pos['x'] ); ?>">
			<input type="hidden" name="profile_cover_position_y" value="<?php echo esc_attr( (string) $pos['y'] ); ?>">
			<input type="hidden" name="profile_cover_zoom" value="<?php echo esc_attr( (string) $pos['zoom'] ); ?>">
			<input type="hidden" name="profile_cover_remove" value="0">
			<p class="description clanbite-media-note" role="status" hidden></p>
		</div>
		<?php
	}

	/**
	 * Is a file really in `$_FILES` under a name?
	 *
	 * @param string $field Field name.
	 * @return bool
	 */
	private static function has_upload( string $field ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only checks that a file arrived; the upload helper verifies the nonce.
		return ! empty( $_FILES[ $field ]['size'] ) && isset( $_FILES[ $field ]['error'] ) && UPLOAD_ERR_OK === (int) $_FILES[ $field ]['error'];
	}

	/**
	 * A number from the request, between 0 and `$max` (anything else is treated as "not sent").
	 *
	 * @param string $name Field name.
	 * @return float|null
	 */
	private static function posted( string $name ): ?float {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The caller verified the nonce; the value is only used when numeric and is cast to a float.
		$raw = isset( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : null;

		return is_string( $raw ) && is_numeric( $raw ) ? (float) $raw : null;
	}

	/**
	 * Save what the editor sent: new pictures, removals, focal points and zooms.
	 *
	 * The caller has already checked who may edit the entity and verified a nonce; `$nonce_action` and `$nonce_key` are passed on to the
	 * upload helper, which checks it again.
	 *
	 * @since 1.15.0
	 *
	 * @param string $type         Kind slug.
	 * @param int    $id           Entity post ID.
	 * @param string $nonce_action Nonce action of the form.
	 * @param string $nonce_key    `$_POST` key holding the nonce.
	 * @return true|\WP_Error
	 */
	public static function save( string $type, int $id, string $nonce_action, string $nonce_key ) {
		$def = self::type( $type );
		if ( ! $def || $id < 1 || get_post_type( $id ) !== $def['post_type'] ) {
			return new \WP_Error( 'clanbite_media_type', __( 'These images cannot be saved.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$actor = get_current_user_id();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller verified the nonce.
		$remove_avatar = ! empty( $_POST['profile_avatar_remove'] ) && '0' !== $_POST['profile_avatar_remove'];
		$remove_cover  = ! empty( $_POST['profile_cover_remove'] ) && '0' !== $_POST['profile_cover_remove'];
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$new_avatar = self::has_upload( 'profile_avatar' );
		$new_cover  = self::has_upload( 'profile_cover' );
		$subdir     = sprintf( $def['subdir'], $id );

		// Remove: ignored when a new picture arrives in the same save.
		if ( $remove_avatar && ! $new_avatar ) {
			self::remove( $id, $def, 'avatar' );
		}
		if ( $remove_cover && ! $new_cover ) {
			self::remove( $id, $def, 'cover' );
		}

		// A new cover replaces the old one and starts centred; a kept cover takes the zoom and position that were sent.
		if ( $new_cover && function_exists( 'clanbite_handle_isolated_image_upload' ) ) {
			$old      = absint( get_post_meta( $id, $def['cover_key'], true ) );
			$uploaded = clanbite_handle_isolated_image_upload( 'profile_cover', $id, $subdir, 'cover', $nonce_action, $nonce_key );
			if ( is_wp_error( $uploaded ) ) {
				return $uploaded;
			}
			update_post_meta( $id, $def['cover_key'], (int) $uploaded );
			if ( $old > 0 && $old !== (int) $uploaded ) {
				wp_delete_attachment( $old, true );
			}
		}
		if ( absint( get_post_meta( $id, $def['cover_key'], true ) ) > 0 ) {
			$cx = self::posted( 'profile_cover_position_x' );
			$cy = self::posted( 'profile_cover_position_y' );
			$cz = self::posted( 'profile_cover_zoom' );
			update_post_meta( $id, self::key( $def, 'cover_position_x' ), Player_Media::clamp_focal( $cx ?? 0.5 ) );
			update_post_meta( $id, self::key( $def, 'cover_position_y' ), Player_Media::clamp_focal( $cy ?? 0.5 ) );
			update_post_meta( $id, self::key( $def, 'cover_zoom' ), Player_Media::clamp_zoom( $cz ?? 1.0 ) );
		}

		// Avatar: keep the original, cut the chosen square from it.
		if ( $new_avatar && function_exists( 'clanbite_handle_isolated_image_upload' ) ) {
			$uploaded = clanbite_handle_isolated_image_upload( 'profile_avatar', $id, $subdir, 'avatar-source', $nonce_action, $nonce_key );
			if ( is_wp_error( $uploaded ) ) {
				return $uploaded;
			}
			update_post_meta( $id, self::key( $def, 'avatar_source_id' ), (int) $uploaded );
		}
		$source_id = absint( get_post_meta( $id, self::key( $def, 'avatar_source_id' ), true ) );
		if ( 0 === $source_id ) {
			$source_id = absint( get_post_meta( $id, $def['avatar_key'], true ) );
		}
		if ( $source_id < 1 ) {
			return true;
		}
		$stored = self::state( $type, $id )['avatarFocal'];
		$ax     = self::posted( 'profile_avatar_focal_x' );
		$ay     = self::posted( 'profile_avatar_focal_y' );
		$az     = self::posted( 'profile_avatar_zoom' );
		$sent   = null !== $ax && null !== $ay && null !== $az;
		$x      = $sent ? Player_Media::clamp_focal( $ax ) : $stored['x'];
		$y      = $sent ? Player_Media::clamp_focal( $ay ) : $stored['y'];
		$zoom   = $sent ? Player_Media::clamp_zoom( $az ) : $stored['zoom'];
		$moved  = abs( $x - $stored['x'] ) > 0.0005 || abs( $y - $stored['y'] ) > 0.0005 || abs( $zoom - $stored['zoom'] ) > 0.0005;
		if ( ! $new_avatar && ! ( $sent && $moved ) ) {
			return true;
		}
		$baked = Player_Media::bake_avatar( $actor, $source_id, $x, $y, $zoom );
		if ( is_wp_error( $baked ) ) {
			return $baked;
		}
		$previous = absint( get_post_meta( $id, $def['avatar_key'], true ) );
		update_post_meta( $id, $def['avatar_key'], $baked );
		update_post_meta( $id, self::key( $def, 'avatar_focal_x' ), $x );
		update_post_meta( $id, self::key( $def, 'avatar_focal_y' ), $y );
		update_post_meta( $id, self::key( $def, 'avatar_zoom' ), $zoom );
		// The earlier cut-out goes; the original is kept so the position can be changed again.
		if ( $previous > 0 && $previous !== $source_id && $previous !== $baked ) {
			wp_delete_attachment( $previous, true );
		}

		/**
		 * Fires after an entity's avatar or cover has been saved from the shared editor.
		 *
		 * @since 1.15.0
		 *
		 * @param string $type Kind slug (`team`, `group`, …).
		 * @param int    $id   Entity post ID.
		 * @param int    $actor Person who saved.
		 */
		do_action( 'clanbite_entity_media_saved', $type, $id, $actor );

		return true;
	}

	/**
	 * Remove an avatar or cover and everything stored with it.
	 *
	 * @param int                   $id   Entity post ID.
	 * @param array<string, string> $def  Kind definition.
	 * @param string                $kind `avatar` or `cover`.
	 * @return void
	 */
	private static function remove( int $id, array $def, string $kind ): void {
		$keys = 'avatar' === $kind
			? array( $def['avatar_key'], self::key( $def, 'avatar_source_id' ), self::key( $def, 'avatar_focal_x' ), self::key( $def, 'avatar_focal_y' ), self::key( $def, 'avatar_zoom' ) )
			: array( $def['cover_key'], self::key( $def, 'cover_position_x' ), self::key( $def, 'cover_position_y' ), self::key( $def, 'cover_zoom' ) );
		$ids  = array_unique( array_filter( array( absint( get_post_meta( $id, $keys[0], true ) ), 'avatar' === $kind ? absint( get_post_meta( $id, $keys[1], true ) ) : 0 ) ) );
		foreach ( $keys as $key ) {
			delete_post_meta( $id, $key );
		}
		foreach ( $ids as $attachment_id ) {
			wp_delete_attachment( (int) $attachment_id, true );
		}
	}
}
