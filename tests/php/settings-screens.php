<?php
/**
 * The shared settings screen: registering, who sees what, drawing, saving (REST and form post) and the hooks.
 *
 * Run: php tests/php/settings-screens.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Settings_Screens\Renderer;
use Kernowdev\Clanbite\Settings_Screens\Save;

$ok = static fn( ...$a ) => $t->ok( ...$a );

foreach ( array( 'zzowner', 'zzguest' ) as $login ) {
	$u = get_user_by( 'login', $login );
	if ( $u ) {
		wp_delete_user( $u->ID );
	}
}
$owner = (int) wp_insert_user( array( 'user_login' => 'zzowner', 'user_pass' => wp_generate_password(), 'user_email' => 'zzowner@example.test', 'role' => 'subscriber' ) );
$other = (int) wp_insert_user( array( 'user_login' => 'zzguest', 'user_pass' => wp_generate_password(), 'user_email' => 'zzguest@example.test', 'role' => 'subscriber' ) );
$t->cleanup(
	static function () use ( $owner, $other ) {
		wp_delete_user( $owner );
		wp_delete_user( $other );
		delete_option( 'zz_settings_saved' );
	}
);

$saved_events = array();
add_action( 'clanbite_settings_section_saved', static function ( $screen, $section, $object_id, $result ) use ( &$saved_events ) {
	$saved_events[] = array( $screen, $section, $object_id, $result['message'] ?? '' );
}, 10, 4 );

do_action( 'init' );
$ok( 'a screen is registered', clanbite_register_settings_screen( 'zz_thing', array(
	'label'      => 'Thing settings',
	'can_access' => static fn( int $id, int $user ): bool => 7 === $id && $user === $owner,
	'url'        => static fn( int $id ): string => home_url( '/things/' . $id . '/' ),
	'groups'     => array( 'main' => 'Main' ),
) ) );
$ok( 'a repeated screen, or one without its rules, is refused', ! clanbite_register_settings_screen( 'zz_thing', array( 'label' => 'x', 'can_access' => '__return_true', 'url' => '__return_empty_string' ) ) && ! clanbite_register_settings_screen( 'zz_bad', array( 'label' => 'x' ) ) );

add_action( 'clanbite_register_settings_sections', static function () use ( $owner ) {
	clanbite_register_settings_section( 'zz_thing', 'details', array(
		'title'       => 'Details',
		'description' => 'Name and notes',
		'group'       => 'main',
		'priority'    => 10,
		'render'      => static function ( int $id ) {
			echo '<p><label for="zz-name">Name</label><input id="zz-name" name="zz_name" value="' . esc_attr( (string) get_option( 'zz_settings_saved', '' ) ) . '" /></p>';
		},
		'save'        => static function ( int $id, array $data ) {
			$name = sanitize_text_field( (string) ( $data['zz_name'] ?? '' ) );
			if ( '' === $name ) {
				return new WP_Error( 'zz_empty', 'Please give it a name.', array( 'status' => 400 ) );
			}
			update_option( 'zz_settings_saved', $name, false );

			return array( 'message' => 'Details saved.' );
		},
	) );
	clanbite_register_settings_section( 'zz_thing', 'live', array(
		'title'    => 'Live actions',
		'priority' => 20,
		'render'   => static function () {
			echo '<p class="zz-live">Buttons that act at once.</p>';
		},
	) );
	clanbite_register_settings_section( 'zz_thing', 'secret', array(
		'title'    => 'Secret',
		'priority' => 5,
		'can'      => static fn( int $id, int $user ): bool => false,
		'render'   => static function () {
			echo 'hidden';
		},
	) );
} );

$sections = clanbite_get_settings_sections( 'zz_thing', 7, $owner );
$ok( 'sections come back in order, without the one the person may not see', array( 'details', 'live' ) === array_keys( $sections ) );
$ok( 'a section needs a title and a render callback', ! clanbite_register_settings_section( 'zz_thing', 'no_render', array( 'title' => 'x' ) ) && ! clanbite_register_settings_section( 'zz_thing', 'details', array( 'title' => 'again', 'render' => '__return_true' ) ) );

$add = static function ( array $all ): array {
	$all['by_filter'] = array( 'title' => 'By filter', 'priority' => 30, 'render' => static function () { echo 'f'; }, 'save' => null, 'can' => null, 'description' => '', 'group' => '', 'uploads' => false, 'save_label' => '', 'class' => '' );
	return $all;
};
add_filter( 'clanbite_settings_sections_zz_thing', $add );
$ok( 'a filter can add a section to one screen', isset( clanbite_get_settings_sections( 'zz_thing', 7, $owner )['by_filter'] ) );
remove_filter( 'clanbite_settings_sections_zz_thing', $add );

// Drawing.
wp_set_current_user( $other );
ob_start();
clanbite_render_settings_screen( 'zz_thing', 7 );
$denied = ob_get_clean();
$ok( 'someone who may not open the screen gets nothing printed', '' === $denied );
wp_set_current_user( $owner );
ob_start();
clanbite_render_settings_screen( 'zz_thing', 7 );
$html = ob_get_clean();
$ok( 'the list names every section, as links with an address of their own', false !== strpos( $html, 'Details' ) && false !== strpos( $html, 'Live actions' ) && false !== strpos( $html, 'section=live' ) && false === strpos( $html, 'Secret' ) );
$ok( 'the first section is open, marked as the current page', false !== strpos( $html, 'aria-current="page"' ) && false !== strpos( $html, 'name="zz_name"' ) && false === strpos( $html, 'zz-live' ) );
$ok( 'a section with a save callback is a form with a nonce and a Save button', false !== strpos( $html, 'data-clanbite-settings-form' ) && false !== strpos( $html, '_clanbite_settings_nonce' ) && false !== strpos( $html, 'Save changes' ) );
$ok( 'the group heading is printed', false !== strpos( $html, 'Main' ) );
ob_start();
clanbite_render_settings_screen( 'zz_thing', 7, array( 'section' => 'live' ) );
$live = ob_get_clean();
$ok( 'a section with no save callback has no form and no Save button', false !== strpos( $live, 'zz-live' ) && false === strpos( $live, 'data-clanbite-settings-form' ) && false === strpos( $live, 'Save changes' ) );
ob_start();
clanbite_render_settings_screen( 'zz_thing', 7, array( 'section' => 'nonsense' ) );
$ok( 'an unknown section falls back to the first', false !== strpos( ob_get_clean(), 'name="zz_name"' ) );

// Saving.
$res = Save::handle( 'zz_thing', 'details', 7, array( 'zz_name' => 'Alpha' ) );
$ok( 'saving runs the callback and returns its message', is_array( $res ) && 'Details saved.' === $res['message'] && 'Alpha' === get_option( 'zz_settings_saved' ) );
$ok( 'and fires the action with what happened', array( 'zz_thing', 'details', 7, 'Details saved.' ) === end( $saved_events ) );
$err = Save::handle( 'zz_thing', 'details', 7, array( 'zz_name' => '  ' ) );
$ok( 'an error from the callback comes back as it is, and nothing fires', is_wp_error( $err ) && 'zz_empty' === $err->get_error_code() && 1 === count( $saved_events ) );
$ok( 'a section with no save callback cannot be saved', 'clanbite_settings_section' === ( Save::handle( 'zz_thing', 'live', 7, array() )->get_error_code() ?? '' ) );
$ok( 'a hidden section cannot be saved by naming it', 'clanbite_settings_section' === ( Save::handle( 'zz_thing', 'secret', 7, array() )->get_error_code() ?? '' ) );
$ok( 'the wrong object is refused', 'clanbite_settings_forbidden' === ( Save::handle( 'zz_thing', 'details', 8, array( 'zz_name' => 'x' ) )->get_error_code() ?? '' ) );
wp_set_current_user( $other );
$ok( 'and so is the wrong person', 'clanbite_settings_forbidden' === ( Save::handle( 'zz_thing', 'details', 7, array( 'zz_name' => 'x' ) )->get_error_code() ?? '' ) && 'Alpha' === get_option( 'zz_settings_saved' ) );
$block = static fn() => new WP_Error( 'zz_locked', 'Locked.', array( 'status' => 423 ) );
wp_set_current_user( $owner );
add_filter( 'clanbite_settings_can_save', $block );
$ok( 'a filter can refuse a save', 'zz_locked' === ( Save::handle( 'zz_thing', 'details', 7, array( 'zz_name' => 'Beta' ) )->get_error_code() ?? '' ) );
remove_filter( 'clanbite_settings_can_save', $block );

// A section ID may have a hyphen (the player settings use them: `profile-info`).
add_action( 'clanbite_register_settings_sections', static function () {
	clanbite_register_settings_section( 'zz_thing', 'my-hyphen', array(
		'title'  => 'Hyphen',
		'render' => static function () {},
		'save'   => static fn() => true,
	) );
}, 20 );
clanbite_settings_state()['sections']['zz_thing']['my-hyphen'] = array( 'title' => 'Hyphen', 'render' => static function () {}, 'save' => static fn() => true, 'id' => 'my-hyphen', 'screen' => 'zz_thing' );
do_action( 'rest_api_init' );
wp_set_current_user( $owner );
$req = new WP_REST_Request( 'POST', '/clanbite/v1/settings/zz_thing/7/my-hyphen' );
$ok( 'a section ID with a hyphen reaches the route (and a section an adapter built, with keys missing, still works)', 200 === rest_do_request( $req )->get_status() );

// The REST route, as the script calls it.
do_action( 'rest_api_init' );
$req = new WP_REST_Request( 'POST', '/clanbite/v1/settings/zz_thing/7/details' );
$req->set_body_params( array( 'zz_name' => 'Gamma' ) );
$res = rest_do_request( $req );
$ok( 'the route saves and answers with the message', 200 === $res->get_status() && true === $res->get_data()['ok'] && 'Details saved.' === $res->get_data()['message'] && 'Gamma' === get_option( 'zz_settings_saved' ) );
$req = new WP_REST_Request( 'POST', '/clanbite/v1/settings/zz_thing/7/details' );
$req->set_body_params( array( 'zz_name' => '' ) );
$res = rest_do_request( $req );
$ok( 'a failed save is an error answer with its status and message', 400 === $res->get_status() && 'Please give it a name.' === $res->get_data()['message'] );
wp_set_current_user( 0 );
$res = rest_do_request( new WP_REST_Request( 'POST', '/clanbite/v1/settings/zz_thing/7/details' ) );
$ok( 'a signed-out request is refused', in_array( $res->get_status(), array( 401, 403 ), true ) );

exit( $t->finish() );
