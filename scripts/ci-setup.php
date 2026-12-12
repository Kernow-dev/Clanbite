<?php
/**
 * Sets up a throwaway WordPress the way a real Clanbite site is set up, so the PHP suites in `tests/php/` have something to test.
 *
 * Run by the CI job after the plugin is activated: `wp eval-file scripts/ci-setup.php`. Never run it on a site you care about.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// The extensions a site normally switches on in Clanbite → Extensions.
$installed = array();
foreach ( array( 'clanbite_players', 'clanbite_notifications', 'clanbite_teams', 'clanbite_matches', 'clanbite_events' ) as $slug ) {
	$installed[ $slug ] = array( 'version' => '1.0.0' );
}
update_option( 'clanbite_installed_extensions', $installed );

// Team directories give every team a page of its own.
update_option( 'clanbite_teams_settings', array_merge( (array) get_option( 'clanbite_teams_settings', array() ), array( 'team_mode' => 'team_directories' ) ) );

// Pretty addresses, as on any real site.
global $wp_rewrite;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
flush_rewrite_rules();

echo "Clanbite CI setup done.\n";
