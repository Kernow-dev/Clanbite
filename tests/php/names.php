<?php
/**
 * The site's own names for players, teams and groups. Read-only: the settings are filtered in memory, never saved.
 * Run: `php tests/php/names.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );

$names = array();
add_filter(
	'clanbite_custom_names',
	static function ( $saved ) use ( &$names ) {
		return $names;
	}
);
$set = static function ( array $pairs ) use ( &$names ): void {
	$names = array();
	foreach ( $pairs as $noun => $pair ) {
		$names[ $noun ] = array(
			'singular' => $pair[0],
			'plural'   => $pair[1],
		);
	}
};

$t->ok( 'nothing changes while no name is set', '4 players' === clanbite_list_count_text( 'player', 4 ) && 'A team' === clanbite_apply_names( 'A team' ) );

$set(
	array(
		'player' => array( 'Warrior', 'Warriors' ),
		'team'   => array( 'Clan', 'Clans' ),
		'group'  => array( 'Order', 'Orders' ),
	)
);

$t->ok( 'a list count uses the plural', '4 warriors' === clanbite_list_count_text( 'player', 4 ), clanbite_list_count_text( 'player', 4 ) );
$t->ok( 'a list count uses the singular', '1 warrior' === clanbite_list_count_text( 'player', 1 ) );
$t->ok( 'team and group counts too', '3 clans' === clanbite_list_count_text( 'team', 3 ) && '2 orders' === clanbite_list_count_text( 'group', 2 ) );

foreach ( array(
	'Players'                                  => 'Warriors',
	'New players and TEAMS'                    => 'New warriors and CLANS',
	'This player’s team has no group.'         => 'This warrior’s clan has no order.',
	'Find a team. Join a player.'              => 'Find a clan. Join a warrior.',
	'Create a group'                           => 'Create an order',
	'An invitation to a group'                 => 'An invitation to an order',
	'Team/group members only'                  => 'Clan/order members only',
	'{inviter} invited you to join {team}'     => '{inviter} invited you to join {team}',
	'{player} joined {group}'                  => '{player} joined {group}',
	'Managed at /teams/{slug}/manage/.'        => 'Managed at /teams/{slug}/manage/.',
	'See https://example.com/players today'    => 'See https://example.com/players today',
	'The clanbite_team post type'              => 'The clanbite_team post type',
	'<a class="team" href="/players/">Teams</a>' => '<a class="team" href="/players/">Clans</a>',
	'<!-- wp:clanbite/player-list {"source":"team-members"} /-->' => '<!-- wp:clanbite/player-list {"source":"team-members"} /-->',
	'Our team only sees your request.'         => 'Our team only sees your request.',
	'This page is for the support team.'       => 'This page is for the support team.',
	'A multiplayer game for the teammate'      => 'A multiplayer game for the teammate',
	'%s player'                                => '%s warrior',
) as $from => $to ) {
	$got = clanbite_apply_names( $from );
	$t->ok( "“{$from}”", $got === $to, $got );
}

$set( array( 'player' => array( 'SEAL', 'SEALs' ) ) );
$t->ok( 'a name with inner capitals is kept in running text', '4 SEALs' === clanbite_list_count_text( 'player', 4 ), clanbite_list_count_text( 'player', 4 ) );
$t->ok( 'unnamed nouns keep the standard word', '2 teams' === clanbite_list_count_text( 'team', 2 ) );
$t->ok( 'a noun can be read for other code', 'SEALs' === clanbite_get_noun( 'player', true, true ) && 'Teams' === clanbite_get_noun( 'team', true, true ) );

$set( array( 'player' => array( 'Warrior', 'Warriors' ) ) );
$stat = do_blocks( '<!-- wp:clanbite/stat {"stat":"players"} /-->' );
$t->ok( 'a community number is renamed', false !== stripos( wp_strip_all_tags( $stat ), 'Warrior' ) && false === stripos( wp_strip_all_tags( $stat ), 'player' ), wp_strip_all_tags( $stat ) );
$t->ok( 'class names are untouched', false !== strpos( $stat, 'clanbite-stat--players' ) );

foreach ( array( 'clanbite-social-kit', 'clanbite-forums', 'clanbite-points', 'clanbite-ranks', 'clanbite-shop', 'clanbite-support-desk' ) as $domain ) {
	// phpcs:ignore WordPress.WP.I18n -- A made-up string, to prove each add-on's wording is watched.
	$t->ok( "wording of {$domain} is renamed", 'Zz warriors zz' === __( 'Zz players zz', $domain ) );
}
$t->ok( 'other plugins’ wording is left alone', 'Zz players zz' === __( 'Zz players zz', 'default' ) );
$t->ok( 'contexts and plurals are renamed', 'Warrior' === _x( 'Player', 'zz', 'clanbite' ) && '%s warriors' === _n( '%s player', '%s players', 5, 'clanbite' ) );

$markup = clanbite_apply_template_names( (string) file_get_contents( clanbite()->path . 'templates/players/players-directory.html' ) );
$t->ok( 'a typed template heading is renamed', false !== strpos( $markup, '>Warriors</h1>' ), substr( $markup, 0, 600 ) );

// Admin screens keep the standard words, including their REST requests; block previews do not.
$before                  = $_SERVER;
$_SERVER['REQUEST_URI']  = '/wp-json/clanbite/v1/admin/bootstrap';
$_SERVER['HTTP_REFERER'] = admin_url( 'admin.php?page=clanbite' );
$t->ok( 'an admin screen keeps the standard word', 'Zz players' === __( 'Zz players', 'clanbite' ) );
$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/block-renderer/clanbite/stat?context=edit';
$t->ok( 'a block preview shows the site’s name', 'Zz warriors' === __( 'Zz players', 'clanbite' ) );
$_SERVER['REQUEST_URI']  = '/players/';
$t->ok( 'a page opened from wp-admin shows the site’s name', 'Zz warriors' === __( 'Zz players', 'clanbite' ) );
$_SERVER = $before;

// A message sent from wp-admin still reaches a member, so it uses the site's name; the Messages screen keeps the standard word.
add_filter( 'clanbite_names_apply', '__return_false' );
clanbite_register_message(
	'zz.names',
	array(
		'group'        => 'general',
		'label'        => 'Zz',
		'default'      => 'A player joined {team}',
		'placeholders' => array( 'team' => 'team' ),
	)
);
$t->ok( 'a default message uses the site’s name wherever it is sent from', 'A warrior joined {team}' === clanbite_get_message_template( 'zz.names' ), clanbite_get_message_template( 'zz.names' ) );
$t->ok( 'the registered default keeps the standard word', 'A player joined {team}' === clanbite_get_message_definitions()['zz.names']['default'] );
remove_filter( 'clanbite_names_apply', '__return_false' );

$german = static function () {
	return 'de_DE';
};
add_filter( 'pre_determine_locale', $german );
$t->ok( 'a translated sentence is left alone', 'Das Team ansehen' === clanbite_apply_names_to_translation( 'Das Team ansehen', 'View the team' ) );
remove_filter( 'pre_determine_locale', $german );

remove_all_filters( 'clanbite_custom_names' );
add_filter(
	'pre_option_clanbite_teams_settings',
	static function () {
		return array( 'team_name_singular' => 'Clan' );
	}
);
$t->ok( 'a saved singular alone gets an “s” for the plural', 'Clans' === ( clanbite_get_custom_names()['team']['plural'] ?? '' ) );

$t->ok( 'names are cleaned', 'War lords' === clanbite_sanitize_custom_name( ' War {lords}%$ ' ) );

exit( $t->finish() );
