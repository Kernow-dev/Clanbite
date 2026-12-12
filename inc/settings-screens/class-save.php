<?php
/**
 * Saving one section of a settings screen.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Settings_Screens;

defined( 'ABSPATH' ) || exit;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * One place decides whether a person may save a section and runs its `save` callback, whether the form was sent by the script
 * (`POST clanbite/v1/settings/{screen}/{object_id}/{section}`) or as a plain form post (`admin-post.php`).
 *
 * @since 1.15.0
 */
final class Save {

	/**
	 * Hook the routes.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		add_action( 'admin_post_clanbite_settings_save', array( self::class, 'handle_post' ) );
		add_action( 'admin_post_nopriv_clanbite_settings_save', array( self::class, 'handle_nopriv' ) );
	}

	/**
	 * Register the REST route.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			'clanbite/v1',
			'/settings/(?P<screen>[a-z0-9_-]+)/(?P<object_id>\d+)/(?P<section>[a-z0-9_-]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'rest_save' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
			)
		);
	}

	/**
	 * Save a section.
	 *
	 * @since 1.15.0
	 *
	 * @param string               $screen    Screen ID.
	 * @param string               $section   Section ID.
	 * @param int                  $object_id What the settings are about.
	 * @param array<string, mixed> $data      The submitted fields (unslashed).
	 * @param array<string, mixed> $files     Uploaded files.
	 * @return array<string, mixed>|WP_Error `message` and `reload` on success.
	 */
	public static function handle( string $screen, string $section, int $object_id, array $data, array $files = array() ) {
		$user_id = get_current_user_id();
		$def     = \clanbite_get_settings_screen( $screen );
		if ( ! $def || $object_id < 1 || ! call_user_func( $def['can_access'], $object_id, $user_id ) ) {
			return new WP_Error( 'clanbite_settings_forbidden', __( 'You cannot change these settings.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$sections = \clanbite_get_settings_sections( $def['id'], $object_id, $user_id );
		if ( ! isset( $sections[ $section ] ) || ! is_callable( $sections[ $section ]['save'] ) ) {
			return new WP_Error( 'clanbite_settings_section', __( 'That section cannot be saved.', 'clanbite' ), array( 'status' => 404 ) );
		}
		$context = array(
			'screen'  => $def['id'],
			'section' => $section,
		);

		/**
		 * Filters whether a section may be saved right now. Return a WP_Error to refuse (a locked team, a rate limit).
		 *
		 * @since 1.15.0
		 *
		 * @param true|WP_Error $allowed   True to allow.
		 * @param string        $screen    Screen ID.
		 * @param string        $section   Section ID.
		 * @param int           $object_id What the settings are about.
		 * @param int           $user_id   Person saving.
		 */
		$allowed = apply_filters( 'clanbite_settings_can_save', true, $def['id'], $section, $object_id, $user_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$result = call_user_func( $sections[ $section ]['save'], $object_id, $data, $files, $context );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result = is_array( $result ) ? $result : array();
		$result = array_merge(
			array(
				'message' => __( 'Saved.', 'clanbite' ),
				'reload'  => false,
			),
			$result
		);

		if ( ! empty( $result['reload'] ) ) {
			// The page is about to load again: say so there.
			Renderer::remember_notice( $user_id, 'success', (string) $result['message'] );
		}

		/**
		 * Fires after a section was saved.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $screen    Screen ID.
		 * @param string               $section   Section ID.
		 * @param int                  $object_id What the settings are about.
		 * @param array<string, mixed> $result    What the save callback returned (`message`, `reload`).
		 * @param int                  $user_id   Person who saved.
		 */
		do_action( 'clanbite_settings_section_saved', $def['id'], $section, $object_id, $result, $user_id );

		return $result;
	}

	/**
	 * The REST route.
	 *
	 * @since 1.15.0
	 *
	 * @param WP_REST_Request $request Request (the screen, object and section come from the address).
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_save( WP_REST_Request $request ) {
		$url    = $request->get_url_params();
		$data   = array_merge( (array) $request->get_json_params(), (array) $request->get_body_params() );
		$result = self::handle( sanitize_key( (string) $url['screen'] ), sanitize_key( (string) $url['section'] ), (int) $url['object_id'], $data, (array) $request->get_file_params() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'ok'      => true,
				'message' => (string) $result['message'],
				'reload'  => ! empty( $result['reload'] ),
				'data'    => isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array(),
			)
		);
	}

	/**
	 * A plain form post (no JavaScript).
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function handle_post(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The screen, section and object seed the scoped nonce checked right below.
		$screen    = isset( $_POST['clanbite_settings_screen'] ) ? sanitize_key( wp_unslash( $_POST['clanbite_settings_screen'] ) ) : '';
		$section   = isset( $_POST['clanbite_settings_section'] ) ? sanitize_key( wp_unslash( $_POST['clanbite_settings_section'] ) ) : '';
		$object_id = isset( $_POST['clanbite_settings_object'] ) ? absint( wp_unslash( $_POST['clanbite_settings_object'] ) ) : 0;
		// phpcs:enable
		check_admin_referer( Renderer::nonce_action( $screen, $section, $object_id ), '_clanbite_settings_nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each section's save callback sanitizes its own fields.
		$result = self::handle( $screen, $section, $object_id, wp_unslash( $_POST ), $_FILES );
		$user   = get_current_user_id();
		if ( is_wp_error( $result ) ) {
			Renderer::remember_notice( $user, 'error', $result->get_error_message() );
		} else {
			Renderer::remember_notice( $user, 'success', (string) $result['message'] );
		}
		$def  = \clanbite_get_settings_screen( $screen );
		$back = $def ? (string) call_user_func( $def['url'], $object_id ) : home_url( '/' );
		wp_safe_redirect( add_query_arg( 'section', $section, $back ) );
		exit;
	}

	/**
	 * A signed-out visitor posting a settings form is sent to sign in.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function handle_nopriv(): void {
		wp_safe_redirect( wp_login_url() );
		exit;
	}
}
