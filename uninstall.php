<?php
/**
 * Uninstall: remove Clanbite's data, only when the site owner asked for it.
 *
 * Runs when the plugin is deleted from the Plugins screen. Nothing is removed unless **Delete all Clanbite data when the plugin is deleted**
 * (Clanbite → Settings → General) was on, so a reinstall never loses a community. Add-ons clean up after themselves. Posts that belong to
 * add-ons (groups, shop products, help articles) are left to them.
 *
 * @package clanbite
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove Clanbite's data from the current site.
 *
 * @return void
 */
function clanbite_uninstall_site(): void {
	global $wpdb;

	$settings = get_option( 'clanbite_general_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	// Posts: teams, matches, challenges and events (with their meta and comments).
	foreach ( array( 'clanbite_team', 'clanbite_match', 'clanbite_challenge', 'clanbite_event' ) as $post_type ) {
		do {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 200", $post_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall.
			foreach ( $ids as $id ) {
				wp_delete_post( (int) $id, true );
			}
		} while ( array() !== $ids );
	}

	// Tables owned by core.
	foreach ( array( 'clanbite_event_rsvps', 'clanbite_match_events', 'clanbite_match_result_log', 'clanbite_notifications', 'clanbite_challenge_threads', 'clanbite_challenge_thread_messages', 'clanbite_challenge_blocks' ) as $table ) {
		$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Fixed table list.
	}

	// Player and team details. Only core's own keys: add-ons remove theirs.
	$user_keys = array(
		'clanbite_player_bio',
		'clanbite_player_country',
		'clanbite_player_city',
		'clanbite_player_tagline',
		'clanbite_player_website',
		'clanbite_player_birthday',
		'clanbite_player_avatar_id',
		'clanbite_player_avatar',
		'clanbite_player_cover_id',
		'clanbite_player_cover',
		'clanbite_player_first_name',
		'clanbite_player_last_name',
		'clanbite_player_cover_position_x',
		'clanbite_player_cover_position_y',
		'clanbite_player_cover_zoom',
		'clanbite_team_membership_ids',
		'clanbite_open_to_team_invites',
		'clanbite_last_active',
		'clanbite_image_sizes_rebuilt',
	);
	foreach ( $user_keys as $key ) {
		delete_metadata( 'user', 0, $key, '', true );
	}
	// Social profile links.
	$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'clanbite\\_player\\_social\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed pattern.

	// Options.
	$option_names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'clanbite\\_%' AND option_name NOT LIKE 'clanbite\\_social\\_kit%' AND option_name NOT LIKE 'clanbite\\_forums%' AND option_name NOT LIKE 'clanbite\\_points%' AND option_name NOT LIKE 'clanbite\\_ranks%' AND option_name NOT LIKE 'clanbite\\_shop%' AND option_name NOT LIKE 'clanbite\\_support\\_desk%' AND option_name NOT LIKE 'clanbite\\_awards%' AND option_name NOT LIKE 'clanbite\\_addon%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed patterns.
	foreach ( $option_names as $name ) {
		delete_option( $name );
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_clanbite\\_%' OR option_name LIKE '\\_transient\\_timeout\\_clanbite\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed patterns.

	wp_clear_scheduled_hook( 'clanbite_match_result_retry' );
	wp_clear_scheduled_hook( 'clanbite_rebuild_avatar_sizes' );

	// Uploaded files: Clanbite's own folders only (pictures from conversations and match evidence).
	$uploads = wp_upload_dir( null, false );
	foreach ( array( 'clanbite', 'clanbite-threads', 'clanbite-evidence' ) as $clanbite_folder ) {
		$folder = trailingslashit( (string) $uploads['basedir'] ) . $clanbite_folder;
		if ( is_dir( $folder ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( WP_Filesystem() ) {
				global $wp_filesystem;
				$wp_filesystem->delete( $folder, true );
			}
		}
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $clanbite_site_id ) {
		switch_to_blog( (int) $clanbite_site_id );
		clanbite_uninstall_site();
		restore_current_blog();
	}
} else {
	clanbite_uninstall_site();
}
