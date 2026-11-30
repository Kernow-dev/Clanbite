<?php
/**
 * Community numbers. Read-only against the development database. Run: `php tests/php/stats.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );
global $wpdb;

$t->ok( 'compact thousands round down', '999.9K' === clanbite_format_stat( 999999, 'number', true ), clanbite_format_stat( 999999, 'number', true ) );
$t->ok( 'compact millions', '1.2M' === clanbite_format_stat( 1250000, 'number', true ) );
$t->ok( 'whole thousands have no decimal', '2K' === clanbite_format_stat( 2000, 'number', true ) );
$t->ok( 'percent and position', '64%' === clanbite_format_stat( 64, 'percent' ) && '#3' === clanbite_format_stat( 3, 'position' ) );
$t->ok( 'an unknown number is null', null === clanbite_get_stat_value( 'zz-none' ) );
$t->ok( 'a player number needs a player', null === clanbite_get_stat_value( 'player-teams' ) );

// Every registered number can be read and drawn, as an admin and as a visitor.
foreach ( array( 1, 0 ) as $viewer ) {
	wp_set_current_user( $viewer );
	foreach ( clanbite_get_stats() as $slug => $stat ) {
		$subject = array(
			'none'   => 0,
			'player' => 1,
			'viewer' => $viewer,
			'team'   => (int) ( clanbite_list_page_posts( 'clanbite_team', null, array( 'limit' => 1 ) )['ids'][0] ?? 0 ),
			'group'  => (int) ( clanbite_list_page_posts( 'clanbite_group', null, array( 'limit' => 1 ) )['ids'][0] ?? 0 ),
		)[ $stat['subject'] ];
		$value   = clanbite_get_stat_value( $slug, $subject, $viewer );
		$html    = do_blocks( '<!-- wp:clanbite/stat ' . wp_json_encode( array( 'stat' => $slug, 'subjectId' => $subject, 'animate' => true, 'showIcon' => true, 'layout' => 'tile' ) ) . ' /-->' );
		$shown   = null === $value ? '' === trim( $html ) : false !== strpos( $html, 'clanbite-stat__value' );
		$t->ok( "viewer {$viewer}: {$slug} = " . wp_json_encode( $value ), $shown && '' === $wpdb->last_error, $wpdb->last_error . ' ' . substr( $html, 0, 200 ) );
	}
}
wp_set_current_user( 0 );
$t->ok( 'a viewer number is never someone else’s', null === clanbite_get_stat_value( 'friend-requests', 1, 0 ) );

if ( isset( clanbite_get_stats()['forum-topics'] ) ) {
	wp_set_current_user( 1 );
	$topics = clanbite_get_stat_value( 'forum-topics' );
	$t->ok( 'topics plus replies make posts', clanbite_get_stat_value( 'forum-posts' ) === $topics + clanbite_get_stat_value( 'forum-replies' ) );
	// With reading limited to administrators (for this request only), visitors count nothing.
	add_filter(
		'option_clanbite_forums_settings',
		static function ( $value ) {
			$value                     = (array) $value;
			$value['site_read_access'] = 'admins';

			return $value;
		}
	);
	$t->ok( 'an admin still counts topics', $topics === clanbite_get_stat_value( 'forum-topics' ) );
	wp_set_current_user( 0 );
	foreach ( array( 'forum-topics', 'forum-replies', 'forum-posts', 'forum-active-posters' ) as $slug ) {
		$t->ok( "{$slug} leaks nothing to a visitor", 0 === clanbite_get_stat_value( $slug, 0, 0, array( 'days' => '0' ) ) );
	}
	$t->ok( 'top posters leaks nothing to a visitor', array() === \Kernowdev\ClanbiteForums\clanbite_forums_get_top_posters() );
}

exit( $t->finish() );
