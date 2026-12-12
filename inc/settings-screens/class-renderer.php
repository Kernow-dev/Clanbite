<?php
/**
 * Draws a settings screen: the list of sections and the open one.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Settings_Screens;

defined( 'ABSPATH' ) || exit;

/**
 * One layout for every settings screen (players, teams, groups, add-ons). The list is plain links (`?section=…`), so every section has an
 * address, works without JavaScript and is rendered alone: a heavy section costs nothing until it is opened. The open section is a form
 * with its own Save button, or a bare panel when it only has live actions.
 *
 * @since 1.15.0
 */
final class Renderer {

	/**
	 * The nonce action for saving one section without JavaScript.
	 *
	 * @since 1.15.0
	 *
	 * @param string $screen    Screen ID.
	 * @param string $section   Section ID.
	 * @param int    $object_id What the settings are about.
	 * @return string
	 */
	public static function nonce_action( string $screen, string $section, int $object_id ): string {
		return 'clanbite_settings_' . $screen . '_' . $section . '_' . $object_id;
	}

	/**
	 * Print the screen.
	 *
	 * @since 1.15.0
	 *
	 * @param string               $screen_id Screen ID.
	 * @param int                  $object_id What the settings are about.
	 * @param array<string, mixed> $args      `section` to open (default: the `section` query argument, then the first).
	 * @return void
	 */
	public static function render( string $screen_id, int $object_id, array $args = array() ): void {
		$screen  = \clanbite_get_settings_screen( $screen_id );
		$user_id = get_current_user_id();
		if ( ! $screen || $object_id < 1 || ! call_user_func( $screen['can_access'], $object_id, $user_id ) ) {
			return;
		}
		$sections = \clanbite_get_settings_sections( $screen['id'], $object_id, $user_id );
		if ( array() === $sections ) {
			return;
		}
		\clanbite_enqueue_settings_screens();
		\clanbite_enqueue_image_upload();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which section to show.
		$wanted = sanitize_key( (string) ( $args['section'] ?? ( isset( $_GET['section'] ) ? wp_unslash( $_GET['section'] ) : '' ) ) );
		if ( '' === $wanted && is_callable( $screen['current_section'] ) ) {
			$wanted = sanitize_key( (string) call_user_func( $screen['current_section'], $object_id ) );
		}
		$open   = isset( $sections[ $wanted ] ) ? $wanted : (string) array_key_first( $sections );
		$base   = (string) call_user_func( $screen['url'], $object_id );
		$title  = is_callable( $screen['title'] ) ? (string) call_user_func( $screen['title'], $object_id ) : '';
		$notice = self::take_notice( $user_id );

		echo '<div class="clanbite-settings is-' . esc_attr( $screen['id'] ) . '" data-clanbite-settings="1" data-screen="' . esc_attr( $screen['id'] ) . '" data-object-id="' . esc_attr( (string) $object_id ) . '">';
		self::nav( $screen, $sections, $open, $base, $title, $object_id );
		self::panel( $screen, $sections[ $open ], $object_id, $notice );
		echo '</div>';
	}

	/**
	 * The list of sections.
	 *
	 * @param array<string, mixed>                $screen   Screen.
	 * @param array<string, array<string, mixed>> $sections Sections.
	 * @param string                              $open     Open section ID.
	 * @param string                              $base     Page address.
	 * @param string                              $title    Heading above the list.
	 * @param int                                 $object_id What the settings are about.
	 * @return void
	 */
	private static function nav( array $screen, array $sections, string $open, string $base, string $title, int $object_id ): void {
		$groups  = is_callable( $screen['groups'] ) ? (array) call_user_func( $screen['groups'], $object_id ) : (array) $screen['groups'];
		$buckets = array();
		foreach ( $sections as $id => $section ) {
			$group               = isset( $groups[ $section['group'] ] ) ? (string) $section['group'] : '';
			$buckets[ $group ][] = $id;
		}
		echo '<nav class="clanbite-settings__nav" aria-label="' . esc_attr( '' !== $title ? $title : (string) $screen['label'] ) . '">';
		foreach ( $buckets as $group => $ids ) {
			if ( '' !== $group ) {
				echo '<p class="clanbite-settings__group">' . esc_html( (string) $groups[ $group ] ) . '</p>';
			}
			echo '<ul class="clanbite-settings__list">';
			foreach ( $ids as $id ) {
				$section  = $sections[ $id ];
				$active   = $id === $open;
				$group_id = isset( $groups[ $section['group'] ] ) ? (string) $section['group'] : '';
				$href     = is_callable( $screen['section_url'] ) ? (string) call_user_func( $screen['section_url'], $object_id, (string) $id, $group_id ) : add_query_arg( 'section', $id, $base );
				echo '<li><a class="clanbite-settings__link' . ( $active ? ' is-active' : '' ) . '" href="' . esc_url( $href ) . '"' . ( $active ? ' aria-current="page"' : '' ) . ' data-clanbite-settings-section-link="' . esc_attr( $id ) . '">';
				echo '<span class="clanbite-settings__link-title">' . esc_html( wp_strip_all_tags( (string) $section['title'] ) ) . '</span>';
				if ( '' !== (string) $section['description'] ) {
					echo '<span class="clanbite-settings__link-description">' . esc_html( (string) $section['description'] ) . '</span>';
				}
				echo '</a></li>';
			}
			echo '</ul>';
		}
		echo '</nav>';
	}

	/**
	 * The open section.
	 *
	 * @param array<string, mixed>       $screen    Screen.
	 * @param array<string, mixed>       $section   The open section.
	 * @param int                        $object_id What the settings are about.
	 * @param array<string, string>|null $notice    A message from the last save.
	 * @return void
	 */
	private static function panel( array $screen, array $section, int $object_id, ?array $notice ): void {
		$id       = (string) $section['id'];
		$context  = array(
			'screen'  => $screen['id'],
			'section' => $id,
		);
		$classes  = trim( 'clanbite-settings__panel is-' . $id . ' ' . (string) $section['class'] );
		$title_id = 'clanbite-settings-title-' . $id;

		echo '<section class="' . esc_attr( $classes ) . '" aria-labelledby="' . esc_attr( $title_id ) . '" data-clanbite-settings-panel="' . esc_attr( $id ) . '">';
		echo '<h2 class="clanbite-settings__title" id="' . esc_attr( $title_id ) . '">' . esc_html( wp_strip_all_tags( (string) $section['title'] ) ) . '</h2>';
		echo '<div class="clanbite-settings__notice' . ( $notice ? ' is-' . esc_attr( $notice['type'] ) : '' ) . '" role="status" aria-live="polite" data-clanbite-settings-notice' . ( $notice ? '' : ' hidden' ) . '>' . ( $notice ? esc_html( $notice['message'] ) : '' ) . '</div>';

		/**
		 * Fires before a section's contents.
		 *
		 * @since 1.15.0
		 *
		 * @param string $screen    Screen ID.
		 * @param string $section   Section ID.
		 * @param int    $object_id What the settings are about.
		 */
		do_action( 'clanbite_settings_before_section', $screen['id'], $id, $object_id );

		if ( is_callable( $section['save'] ) ) {
			echo '<form class="clanbite-settings__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $section['uploads'] ? ' enctype="multipart/form-data" data-clanbite-image-upload' : '' ) . ( $section['checkbox_zero'] ? ' data-clanbite-checkbox-zero="1"' : '' ) . ' data-clanbite-settings-form="1" data-screen="' . esc_attr( $screen['id'] ) . '" data-object-id="' . esc_attr( (string) $object_id ) . '" data-section="' . esc_attr( $id ) . '">';
			wp_nonce_field( self::nonce_action( $screen['id'], $id, $object_id ), '_clanbite_settings_nonce' );
			echo '<input type="hidden" name="action" value="clanbite_settings_save" />';
			echo '<input type="hidden" name="clanbite_settings_screen" value="' . esc_attr( $screen['id'] ) . '" />';
			echo '<input type="hidden" name="clanbite_settings_section" value="' . esc_attr( $id ) . '" />';
			echo '<input type="hidden" name="clanbite_settings_object" value="' . esc_attr( (string) $object_id ) . '" />';
			call_user_func( $section['render'], $object_id, $context );
			echo '<div class="clanbite-settings__actions"><button type="submit" class="wp-element-button clanbite-button clanbite-button--primary">' . esc_html( '' !== (string) $section['save_label'] ? (string) $section['save_label'] : __( 'Save changes', 'clanbite' ) ) . '</button></div>';
			echo '</form>';
		} else {
			echo '<div class="clanbite-settings__body">';
			call_user_func( $section['render'], $object_id, $context );
			echo '</div>';
		}

		/**
		 * Fires after a section's contents.
		 *
		 * @since 1.15.0
		 *
		 * @param string $screen    Screen ID.
		 * @param string $section   Section ID.
		 * @param int    $object_id What the settings are about.
		 */
		do_action( 'clanbite_settings_after_section', $screen['id'], $id, $object_id );
		echo '</section>';
	}

	/**
	 * Remember a message for the next page view (the no-JavaScript save goes through a redirect).
	 *
	 * @since 1.15.0
	 *
	 * @param int    $user_id Person.
	 * @param string $type    `success` or `error`.
	 * @param string $message Text.
	 * @return void
	 */
	public static function remember_notice( int $user_id, string $type, string $message ): void {
		set_transient(
			'clanbite_settings_notice_' . $user_id,
			array(
				'type'    => 'error' === $type ? 'error' : 'success',
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Read and forget the message from the last save.
	 *
	 * @param int $user_id Person.
	 * @return array<string, string>|null
	 */
	private static function take_notice( int $user_id ): ?array {
		if ( $user_id < 1 ) {
			return null;
		}
		$notice = get_transient( 'clanbite_settings_notice_' . $user_id );
		if ( ! is_array( $notice ) ) {
			return null;
		}
		delete_transient( 'clanbite_settings_notice_' . $user_id );

		return $notice;
	}
}
