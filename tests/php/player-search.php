<?php
/**
 * Searching players as you type stays fast on a big site: any part of a name on a normal site, the start of a login on a big one.
 * Run: `php tests/php/player-search.php`
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );
$tag  = 'zzsrch' . wp_rand( 1000, 9999 );
$uid  = (int) wp_insert_user(
	array(
		'user_login'   => $tag . 'login',
		'user_pass'    => wp_generate_password(),
		'user_email'   => $tag . '@example.test',
		'display_name' => 'Captain ' . $tag . ' Smith',
	)
);
$t->cleanup( static function () use ( $uid ) { wp_delete_user( $uid ); } );
delete_transient( 'clanbite_account_count' );

$found = static fn( string $q, array $cols ): array => array_map( 'intval', get_users( array_merge( clanbite_player_search_args( $q, $cols ), array( 'fields' => 'ID', 'number' => 20 ) ) ) );

// A normal site: any part of the name.
$a = clanbite_player_search_args( 'x*' . $tag . '*', array( 'display_name', 'user_login' ) );
$t->ok( 'wildcards typed by the person are removed', false === strpos( substr( $a['search'], 1, -1 ), '*' ) );
$t->ok( 'a small site searches any part of the name', '*' === $a['search'][0] && '*' === substr( $a['search'], -1 ) && in_array( 'display_name', $a['search_columns'], true ) );
$t->ok( 'and finds a player by the middle of their display name', in_array( $uid, $found( 'Smith', array( 'display_name' ) ), true ) );
$t->ok( 'and by the start of the login', in_array( $uid, $found( $tag, array( 'user_login' ) ), true ) );

// A big site (limit lowered so this one counts as big): the start of an indexed column.
add_filter( 'clanbite_player_search_infix_limit', static fn() => 0 );
$b = clanbite_player_search_args( $tag, array( 'display_name', 'user_login', 'user_email' ) );
$t->ok( 'a big site matches the start only', $b['search'] === $tag . '*' );
$t->ok( 'and only indexed columns (never the display name)', ! in_array( 'display_name', $b['search_columns'], true ) && in_array( 'user_login', $b['search_columns'], true ) );
$t->ok( 'it still finds the player by the start of their login', in_array( $uid, $found( $tag, array( 'display_name', 'user_login' ) ), true ) );
$t->ok( 'and by their email when that column was asked for', in_array( $uid, $found( $tag, array( 'user_email' ) ), true ) );
$c = clanbite_player_search_args( 'Smith', array( 'display_name' ) );
$t->ok( 'a display-name-only search falls back to login and nicename on a big site', array( 'user_login', 'user_nicename' ) === $c['search_columns'] );
remove_all_filters( 'clanbite_player_search_infix_limit' );

$d = clanbite_player_search_args( 'abc', array( 'bogus', 'password' ) );
$t->ok( 'unknown columns are never searched', ! in_array( 'bogus', $d['search_columns'], true ) && ! in_array( 'password', $d['search_columns'], true ) && array() !== $d['search_columns'] );
$t->ok( 'the account count is remembered', false !== get_transient( 'clanbite_account_count' ) );
delete_transient( 'clanbite_account_count' );

exit( $t->finish() );
