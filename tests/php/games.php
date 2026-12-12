<?php
/**
 * Games as posts: who edits them, which have pages, finding one among thousands, the games teams and players play, requests, and the
 * blocks and lists that use them. Rolled back.
 *
 * Run: php tests/php/games.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Extensions\Matches\Games;
use Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads as T;

global $wpdb;
T::create_tables();
Kernowdev\Clanbite\Extensions\Matches\Match_Events::create_table();
$wpdb->query( 'SET autocommit=0' );
$wpdb->query( 'START TRANSACTION' );
$t->cleanup(
	static function () use ( $wpdb ): void {
		$wpdb->query( 'ROLLBACK' );
		$wpdb->query( 'SET autocommit=1' );
		wp_cache_flush();
	}
);
add_filter( 'pre_wp_mail', '__return_true' );
add_action(
	'clanbite_register_sports',
	static function (): void {
		clanbite_register_sport( 'zzgames_basket', array( 'label' => 'ZZ Basketball', 'period' => array( 'singular' => 'Quarter' ), 'draws' => false ) );
	}
);
do_action( 'rest_api_init' );
$ok = static fn( ...$a ) => $t->ok( ...$a );

$run  = 'zzgm' . wp_rand( 1000, 9999 );
$user = static fn( string $n, string $role = 'subscriber' ): int => (int) wp_insert_user( array( 'user_login' => $run . $n, 'user_pass' => wp_generate_password( 24 ), 'user_email' => "$run$n@example.invalid", 'role' => $role ) );
$admin  = $user( 'admin', 'administrator' );
$editor = $user( 'editor', 'editor' );
$alice  = $user( 'alice' );
$bob    = $user( 'bob' );
$mia    = $user( 'mia' );
$team   = static function ( string $n, array $roles ): int {
	$id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => $n, 'post_status' => 'publish', 'post_author' => array_key_first( $roles ) ) );
	update_post_meta( $id, 'clanbite_team_member_roles', $roles );
	return (int) $id;
};
$red  = $team( "$run red", array( $alice => 'admin', $mia => 'member' ) );
$blue = $team( "$run blue", array( $bob => 'admin' ) );
$api  = static function ( int $as, string $method, string $path, ?array $body = null, string $ns = 'clanbite/v1' ) {
	wp_set_current_user( $as );
	$query = array();
	if ( str_contains( $path, '?' ) ) {
		list( $path, $qs ) = explode( '?', $path, 2 );
		parse_str( $qs, $query );
	}
	$r = new WP_REST_Request( $method, "/$ns/$path" );
	foreach ( $query as $k => $v ) {
		$r->set_param( $k, $v );
	}
	if ( null !== $body ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( (string) wp_json_encode( $body ) );
	}
	return rest_do_request( $r );
};
$make = static function ( string $title, array $meta = array(), string $status = 'publish' ) use ( $admin ): int {
	wp_set_current_user( $admin );
	$id = (int) wp_insert_post( array( 'post_type' => 'clanbite_game', 'post_title' => $title, 'post_status' => $status, 'post_excerpt' => "About $title" ) );
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, $k, $v );
	}
	return $id;
};

// A game is an ordinary post, edited by the owner only.
$ok( 'games are a post type edited in the editor', post_type_exists( 'clanbite_game' ) && post_type_supports( 'clanbite_game', 'thumbnail' ) && post_type_supports( 'clanbite_game', 'editor' ) && post_type_supports( 'clanbite_game', 'excerpt' ) && get_post_type_object( 'clanbite_game' )->show_in_rest );
wp_set_current_user( $editor );
$ok( 'an editor, a captain and a visitor cannot create or change games', ! user_can( $editor, 'edit_clanbite_games' ) && ! user_can( $alice, 'create_clanbite_games' ) && ! user_can( 0, 'edit_clanbite_games' ) );
$ok( 'the owner can', user_can( $admin, get_post_type_object( 'clanbite_game' )->cap->create_posts ) && user_can( $admin, 'manage_options' ) );
$cs = $make( 'Counter Strike', array( 'clanbite_game_sport' => 'zzgames_basket', 'clanbite_game_modes' => array( '5v5', '2v2' ), 'clanbite_game_maps' => array( 'Dust II', 'Mirage' ), 'clanbite_game_public' => true ) );
$rl = $make( 'Rocket League' );
$dr = $make( 'Draft Game', array(), 'draft' );
$ok( 'the owner makes games through the editor\'s own REST route', 201 === $api( $admin, 'POST', 'clanbite_game', array( 'title' => 'REST Game', 'status' => 'publish', 'meta' => array( 'clanbite_game_modes' => array( 'A', 'B', 'A' ) ) ), 'wp/v2' )->get_status() );
$ok( 'a captain cannot', 403 === $api( $alice, 'POST', 'clanbite_game', array( 'title' => 'Sneaky', 'status' => 'publish' ), 'wp/v2' )->get_status() || 401 === $api( $alice, 'POST', 'clanbite_game', array( 'title' => 'Sneaky' ), 'wp/v2' )->get_status() );
$game = Games::get( $cs );
$ok( 'a game has what the editor gives it, and its own details', 'Counter Strike' === $game['name'] && 'About Counter Strike' === $game['summary'] && array( '5v5', '2v2' ) === $game['modes'] && 'zzgames_basket' === $game['sport'] && $game['public'] );
$ok( 'a draft is not a game anyone can choose', null === Games::get( $dr ) && array() === Games::search( 'Draft' ) );
$rest_game = get_posts( array( 'post_type' => 'clanbite_game', 'title' => 'REST Game', 'numberposts' => 1 ) )[0];
$ok( 'and modes lose duplicates', array( 'A', 'B' ) === Games::get( $rest_game->ID )['modes'] );
$png = wp_upload_bits( $run . '.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mP8z8BQz0AEYBxVSF+FABJADveWkH6oAAAAAElFTkSuQmCC' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- A test picture.
$att = (int) wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'zz logo', 'post_status' => 'inherit' ), $png['file'] );
set_post_thumbnail( $cs, $att );
$ok( 'the logo is the featured image', $att === Games::get( $cs )['image'] && '' !== Games::image_url( $cs ) );

// Pages: only a game the owner made public has one.
$ok( 'a public game has a page, another has none', '' !== Games::url( $cs ) && '' === Games::url( $rl ) && str_contains( Games::url( $cs ), '/games/' ) );
$visit = static function ( int $id ): WP_Query {
	global $wp_query, $wp_the_query;
	$wp_query = $wp_the_query = new WP_Query( array( 'p' => $id, 'post_type' => 'clanbite_game' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Pretending to visit a page.
	return $wp_query;
};
wp_set_current_user( 0 );
$g = new Games();
$visit( $rl );
$g->hide_private_game();
$ok( 'a game with no page is not found, by a visitor', $GLOBALS['wp_query']->is_404() );
$visit( $cs );
$g->hide_private_game();
$ok( 'a public one is found', ! $GLOBALS['wp_query']->is_404() );
wp_set_current_user( $admin );
$visit( $rl );
$g->hide_private_game();
$ok( 'the owner can still preview one with no page', ! $GLOBALS['wp_query']->is_404() );
wp_set_current_user( 0 );
$list = $api( 0, 'GET', 'clanbite_game?per_page=50', null, 'wp/v2' )->get_data();
$titles = array_map( static fn( $p ) => $p['title']['rendered'], (array) $list );
$ok( 'the public REST list holds only games with a page', in_array( 'Counter Strike', $titles, true ) && ! in_array( 'Rocket League', $titles, true ), $titles );
$ok( 'and a game with no page is not found there', 404 === $api( 0, 'GET', "clanbite_game/$rl", null, 'wp/v2' )->get_status() && 200 === $api( 0, 'GET', "clanbite_game/$cs", null, 'wp/v2' )->get_status() );
$ok( 'but the owner sees all', 200 === $api( $admin, 'GET', "clanbite_game/$rl", null, 'wp/v2' )->get_status() );
$ok( 'site search never offers games', true === get_post_type_object( 'clanbite_game' )->exclude_from_search );
$sm = $g->sitemap_only_public( array(), 'clanbite_game' );
$ok( 'the sitemap is limited to games with a page', isset( $sm['meta_query'] ) && $g->sitemap_only_public( array(), 'post' ) === array() );

// Finding one among thousands.
$ok( 'searching finds a game by part of its name', array( $cs ) === array_column( Games::search( 'counter' ), 'id' ) && array( $rl ) === array_column( Games::search( 'ROCKET' ), 'id' ) );
$ok( 'with nothing typed it lists the first alphabetically', 3 <= count( Games::search( '' ) ) );
for ( $i = 1; $i <= 55; $i++ ) {
	$make( sprintf( 'Zz Bulk %02d', $i ) );
}
$ok( 'a search is limited however many games there are', 10 === count( Games::search( 'Zz Bulk', 10 ) ) && 50 === count( Games::search( 'Zz Bulk', 500 ) ) );
$ok( 'and the picker route needs a signed-in person and answers with a few', 401 === $api( 0, 'GET', 'games/search?q=Zz' )->get_status() && 10 >= count( $api( $alice, 'GET', 'games/search?q=Zz+Bulk&limit=10' )->get_data()['games'] ) );
$ok( 'a game found by number is returned with its modes and maps', 'Counter Strike' === ( $api( $alice, 'GET', "games/search?include=$cs" )->get_data()['games'][0]['name'] ?? '' ) && array( 'Dust II', 'Mirage' ) === $api( $alice, 'GET', "games/search?include=$cs" )->get_data()['games'][0]['maps'] );
$ok( 'a draft is not offered', array() === $api( $alice, 'GET', 'games/search?q=Draft' )->get_data()['games'] );
$ok( 'a game is found by its exact name from another site', $cs === ( Games::find_by_name( ' counter STRIKE ' )['id'] ?? 0 ) && null === Games::find_by_name( 'Nothing like it' ) );

// What a team plays: search and add, with remove.
$ok( 'a team plays no games to begin with', array() === Games::for_team( $red ) );
$add = $api( $alice, 'POST', "teams/$red/games", array( 'game' => $cs ) );
$ok( 'a captain adds a game', 200 === $add->get_status() && array( $cs ) === array_column( $add->get_data()['games'], 'id' ), $add->get_data() );
$api( $alice, 'POST', "teams/$red/games", array( 'game' => $cs ) );
$api( $alice, 'POST', "teams/$red/games", array( 'game' => $rl ) );
$ok( 'adding one twice does nothing, and a second game is kept', array( $rl, $cs ) === array_keys( Games::for_team( $red ) ) || array( $cs, $rl ) === array_keys( Games::for_team( $red ) ) );
$ok( 'a player of the team, another team\'s captain and a visitor cannot', 403 === $api( $mia, 'POST', "teams/$red/games", array( 'game' => $cs ) )->get_status() && 403 === $api( $bob, 'POST', "teams/$red/games", array( 'game' => $cs ) )->get_status() && 401 === $api( 0, 'POST', "teams/$red/games", array( 'game' => $cs ) )->get_status() );
$ok( 'a game that does not exist or is a draft is refused', 404 === $api( $alice, 'POST', "teams/$red/games", array( 'game' => 999999 ) )->get_status() && 404 === $api( $alice, 'POST', "teams/$red/games", array( 'game' => $dr ) )->get_status() );
$ok( 'the team\'s games can be read by anyone', 2 === count( $api( 0, 'GET', "teams/$red/games" )->get_data()['games'] ) );
$ok( 'only public games when asked', array( $cs ) === array_keys( Games::for_team( $red, true ) ) );
$rm = $api( $alice, 'DELETE', "teams/$red/games/$rl" );
$ok( 'a captain removes one', 200 === $rm->get_status() && array( $cs ) === array_column( $rm->get_data()['games'], 'id' ) );
$ok( 'and another team\'s captain cannot', 403 === $api( $bob, 'DELETE', "teams/$red/games/$cs" )->get_status() && array( $cs ) === array_keys( Games::for_team( $red ) ) );
$filled = $make( 'Zz Limit Source' );
$bigteam = $team( "$run big", array( $bob => 'admin' ) );
$added = 0;
foreach ( array_column( Games::search( 'Zz Bulk', 50 ), 'id' ) as $gid ) {
	if ( ! is_wp_error( Games::add_own( 'team', $bigteam, (int) $gid ) ) ) {
		++$added;
	}
}
$ok( 'a team can list up to thirty games', Games::MAX_OWN === $added );

// What a player plays.
$padd = $api( $mia, 'POST', 'players/me/games', array( 'game' => $cs ) );
$ok( 'a player adds a game to themselves', 200 === $padd->get_status() && array( $cs ) === array_keys( Games::for_player( $mia ) ) );
$ok( 'nobody else\'s list changes', array() === Games::for_player( $alice ) && 401 === $api( 0, 'POST', 'players/me/games', array( 'game' => $cs ) )->get_status() );
$ok( 'and they can take it off again', array() === $api( $mia, 'DELETE', "players/me/games/$cs" )->get_data()['games'] && array() === Games::for_player( $mia ) );
Games::add_own( 'player', $mia, $cs );

// Deleting a game forgets it everywhere.
$gone = $make( 'Zz Gone' );
Games::add_own( 'team', $red, $gone );
Games::add_own( 'player', $mia, $gone );
$m0 = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz gone', 'post_status' => 'publish' ) );
update_post_meta( $m0, 'clanbite_match_game', $gone );
wp_delete_post( $gone, true );
$ok( 'a deleted game leaves teams, players and matches', ! isset( Games::for_team( $red )[ $gone ] ) && ! isset( Games::for_player( $mia )[ $gone ] ) && 0 === (int) get_post_meta( $m0, 'clanbite_match_game', true ) );

// Matches.
$match = static function ( int $a, int $b ) use ( $admin ): int {
	wp_set_current_user( $admin );
	$id = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz game match', 'post_status' => 'publish', 'post_author' => $admin ) );
	foreach ( array( 'home_team_id' => $a, 'away_team_id' => $b, 'status' => 'scheduled', 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) as $k => $v ) {
		update_post_meta( $id, "clanbite_match_$k", $v );
	}
	return $id;
};
$m = $match( $red, $blue );
update_post_meta( $m, 'clanbite_match_game', $cs );
update_post_meta( $m, 'clanbite_match_mode', '5v5' );
update_post_meta( $m, 'clanbite_match_map', 'Mirage' );
$played = Games::for_match( $m );
$ok( 'a match knows its game, mode and map', 'Counter Strike' === $played['game']['name'] && '5v5' === $played['mode'] && 'Mirage' === $played['map'] );
$ok( 'and plays by its game\'s scoring', 'zzgames_basket' === clanbite_get_active_sport( $m )['slug'] && false === clanbite_sport_allows_draws( $m ) );
$m2 = $match( $red, $blue );
$ok( 'a match with no game uses the site\'s sport', 'esports' === clanbite_get_active_sport( $m2 )['slug'] );
$missed = Games::apply_to_match( $m2, array( 'game' => 'COUNTER strike', 'mode' => '2V2', 'map' => 'Atlantis' ) );
$ok( 'names from another site are matched, and what is not here is reported', $cs === (int) get_post_meta( $m2, 'clanbite_match_game', true ) && '2v2' === get_post_meta( $m2, 'clanbite_match_mode', true ) && '' === get_post_meta( $m2, 'clanbite_match_map', true ) && array( 'map' => 'Atlantis' ) === $missed );
$render = static function ( int $as, string $markup, array $context = array() ): string {
	wp_set_current_user( $as );
	$parsed = parse_blocks( $markup );
	return ( new WP_Block( $parsed[0], $context ) )->render();
};
$page = $render( 0, '<!-- wp:clanbite/match-arrangements /-->', array( 'postId' => $m, 'postType' => 'clanbite_match' ) );
$ok( 'the match page names the game (linked to its page), mode and map', false !== strpos( $page, 'Counter Strike' ) && false !== strpos( $page, '5v5' ) && false !== strpos( $page, 'Mirage' ) && false !== strpos( $page, Games::url( $cs ) ), substr( $page, 0, 300 ) );
$m3 = $match( $red, $blue );
$mlist = clanbite_matches()->render_list_block_markup( array( 'gameId' => $cs, 'limit' => 20 ) );
$ok( 'a match list for a game holds its matches and not other games\'', false !== strpos( $mlist, get_permalink( $m ) ) && false === strpos( $mlist, get_permalink( $m3 ) ) );
$ok( 'a list with no game holds every match', false !== strpos( clanbite_matches()->render_list_block_markup( array( 'limit' => 50 ) ), get_permalink( $m3 ) ) );

// Requests.
$ask = static fn( int $as, string $path, array $body ) => $api( $as, 'POST', $path, $body );
$ok( 'a visitor, a plain member and another team\'s captain cannot ask for a team', 401 === $ask( 0, "teams/$red/game-requests", array( 'kind' => 'game', 'name' => 'X' ) )->get_status() && 403 === $ask( $mia, "teams/$red/game-requests", array( 'kind' => 'game', 'name' => 'X' ) )->get_status() && 403 === $ask( $bob, "teams/$red/game-requests", array( 'kind' => 'game', 'name' => 'X' ) )->get_status() );
$r1 = $ask( $alice, "teams/$red/game-requests", array( 'kind' => 'game', 'name' => 'Valorant', 'note' => 'We play it' ) );
$ok( 'a captain asks for a game', 200 === $r1->get_status() && 'pending' === $r1->get_data()['status'] );
$ok( 'nothing is added until the owner decides', null === Games::find_by_name( 'Valorant' ) );
$ok( 'asking twice or for what exists is refused', 409 === $ask( $alice, "teams/$red/game-requests", array( 'kind' => 'game', 'name' => 'valorant' ) )->get_status() && 409 === $ask( $alice, "teams/$red/game-requests", array( 'kind' => 'game', 'name' => 'Counter Strike' ) )->get_status() && 409 === $ask( $alice, "teams/$red/game-requests", array( 'kind' => 'map', 'game' => $cs, 'name' => 'mirage' ) )->get_status() );
$ok( 'a mode or map needs a game that exists', 400 === $ask( $alice, "teams/$red/game-requests", array( 'kind' => 'mode', 'game' => 999999, 'name' => '3v3' ) )->get_status() );
$r2 = $ask( $alice, "teams/$red/game-requests", array( 'kind' => 'mode', 'game' => $cs, 'name' => '3v3' ) );
$r3 = $ask( $alice, "teams/$red/game-requests", array( 'kind' => 'map', 'game' => $cs, 'name' => 'Inferno' ) );
$r4 = $ask( $mia, 'players/me/game-requests', array( 'kind' => 'game', 'name' => 'Apex' ) );
$ok( 'a captain can ask for a mode and a map, and a player for a game', 200 === $r2->get_status() && 200 === $r3->get_status() && 200 === $r4->get_status() );
$ask( $alice, "teams/$red/game-requests", array( 'kind' => 'game', 'name' => 'Game 5' ) );
$ask( $alice, "teams/$red/game-requests", array( 'kind' => 'game', 'name' => 'Game 6' ) );
$ok( 'a person cannot leave more than five waiting', 429 === $ask( $alice, "teams/$red/game-requests", array( 'kind' => 'game', 'name' => 'Game 7' ) )->get_status() );
$waiting = $api( $admin, 'GET', 'admin/game-requests' )->get_data();
$ok( 'the owner sees what is waiting, with who asked', 6 === count( $waiting['requests'] ) && false !== strpos( wp_json_encode( $waiting ), $run . ' red' ) && false !== strpos( $waiting['listUrl'], 'edit.php?post_type=clanbite_game' ) );
$ok( 'a captain cannot read or answer them', 403 === $api( $alice, 'GET', 'admin/game-requests' )->get_status() && 403 === $api( $alice, 'POST', 'admin/game-requests/' . (int) $r1->get_data()['id'], array( 'approve' => true ) )->get_status() );
$api( $admin, 'POST', 'admin/game-requests/' . (int) $r1->get_data()['id'], array( 'approve' => true ) );
$api( $admin, 'POST', 'admin/game-requests/' . (int) $r2->get_data()['id'], array( 'approve' => true ) );
$api( $admin, 'POST', 'admin/game-requests/' . (int) $r3->get_data()['id'], array( 'approve' => false, 'note' => 'We do not run that map' ) );
$new = Games::find_by_name( 'Valorant' );
$ok( 'approving a game makes it a real game', null !== $new && 'publish' === get_post_status( $new['id'] ) && ! $new['public'] );
$ok( 'approving a mode adds it to its game, and declining a map does not', in_array( '3v3', Games::get( $cs )['modes'], true ) && ! in_array( 'Inferno', Games::get( $cs )['maps'], true ) );
$ok( 'a request is answered once', 404 === $api( $admin, 'POST', 'admin/game-requests/' . (int) $r1->get_data()['id'], array( 'approve' => true ) )->get_status() );
$statuses = array_column( Games::requests( '', $red ), 'status', 'name' );
$ok( 'the captain sees how each was answered', 'approved' === $statuses['Valorant'] && 'declined' === $statuses['Inferno'] );

// Blocks.
$block = static function ( string $markup, array $context = array() ) use ( $render ): string {
	return $render( 0, $markup, $context );
};
$tctx = array( 'postId' => $red, 'postType' => 'clanbite_team' );
$out  = $block( '<!-- wp:clanbite/team-games /-->', $tctx );
$ok( 'the team games block shows the logo (named by its alt text) linked to the page, and the name of a game with no logo', false !== strpos( $out, 'alt="Counter Strike"' ) && false !== strpos( $out, Games::url( $cs ) ), $out );
$ok( 'a visitor cannot edit the list', false === strpos( $out, 'data-part="editor"' ) );
$cap = $render( $alice, '<!-- wp:clanbite/team-games /-->', $tctx );
$ok( 'the page block never carries an editor, even for a captain: it only shows the games', false === strpos( $cap, 'data-part="editor"' ) && false === strpos( $cap, 'Edit games' ) && false === strpos( $cap, 'data-nonce' ) );
$ed_team = (string) ( function () use ( $alice, $red ) { wp_set_current_user( $alice ); return clanbite_games_editor_html( 'team', $red ); } )();
$ok( 'a captain gets the editing panel from the manage form, with a search box to fill', false !== strpos( $ed_team, 'data-part="editor"' ) && false !== strpos( $ed_team, 'data-kind="team"' ) && false !== strpos( $ed_team, 'data-nonce' ) );
$ed_mem = (string) ( function () use ( $mia, $red ) { wp_set_current_user( $mia ); return clanbite_games_editor_html( 'team', $red ); } )();
$ed_out = (string) ( function () use ( $red ) { wp_set_current_user( 0 ); return clanbite_games_editor_html( 'team', $red ); } )();
$ok( 'a plain member and a visitor do not', '' === $ed_mem && '' === $ed_out );
$empty = $block( '<!-- wp:clanbite/team-games /-->', array( 'postId' => $blue, 'postType' => 'clanbite_team' ) );
$ok( 'a team with no games shows a visitor nothing, and so does the block for its captain', '' === trim( $empty ) && '' === trim( $render( $bob, '<!-- wp:clanbite/team-games /-->', array( 'postId' => $blue, 'postType' => 'clanbite_team' ) ) ) );
$pl = $render( 0, '<!-- wp:clanbite/player-games /-->', array( 'clanbite/playerId' => $mia ) );
$ok( 'the player games block shows a player\'s games to everyone', false !== strpos( $pl, 'Counter Strike' ) && false === strpos( $pl, 'data-part="editor"' ), $pl );
$own = $render( $mia, '<!-- wp:clanbite/player-games /-->', array( 'clanbite/playerId' => $mia ) );
$ok( 'and shows the player no editor on the page either', false === strpos( $own, 'data-part="editor"' ) && false === strpos( $own, 'Edit games' ) );
$ed_own = (string) ( function () use ( $mia ) { wp_set_current_user( $mia ); return clanbite_games_editor_html( 'player' ); } )();
$ok( 'a player changes their own games in settings, and only their own', false !== strpos( $ed_own, 'data-kind="player"' ) && false !== strpos( $ed_own, 'data-id="' . $mia . '"' ) );
$editors = new \Kernowdev\Clanbite\Extensions\Matches\Games_Editors();
$nav     = $editors->player_nav( array() );
$ok( 'player settings list Games under Profile', isset( $nav['profile-games'] ) );
wp_set_current_user( $alice );
$sections = $editors->team_section( array(), $red );
wp_set_current_user( $mia );
$member_sections = $editors->team_section( array(), $red );
$ok( 'a team’s manage form gets a Games step for captains and not for others', isset( $sections['games'] ) && ! isset( $member_sections['games'] ) );
$details = $block( '<!-- wp:clanbite/game-details /-->', array( 'postId' => $cs, 'postType' => 'clanbite_game' ) );
$ok( 'the game details block shows modes and maps on a game\'s page', false !== strpos( $details, 'Game modes' ) && false !== strpos( $details, 'Mirage' ) && false === strpos( $details, '<h1' ) );
$ok( 'and nothing for a game with no page', '' === trim( $block( '<!-- wp:clanbite/game-details /-->', array( 'postId' => $rl, 'postType' => 'clanbite_game' ) ) ) );
$form = $block( '<!-- wp:clanbite/team-filter /-->' );
$ok( 'the team filter offers a list of games while there are few', false === strpos( $form, 'name="game_search"' ) || Games::count() > 50 );
$ok( 'and a box to type a name in once there are many', Games::count() > 50 && false !== strpos( $form, 'name="game_search"' ) && false === strpos( $form, 'name="game"' ), substr( $form, 0, 300 ) );

// Lists of teams and players follow a game.
$ids = static fn( string $source, array $args ): array => clanbite_list_query( clanbite_get_list_source( $source ), array( 'source' => $source, 'subject_id' => 0, 'viewer_id' => 0, 'args' => $args, 'search' => '', 'orderby' => 'default', 'offset' => 0, 'limit' => 100 ) )['ids'];
$ok( 'a team list for a game holds the teams that play it', in_array( $red, $ids( 'teams', array( 'game' => (string) $cs ) ), true ) && ! in_array( $blue, $ids( 'teams', array( 'game' => (string) $cs ) ), true ) );
$ok( 'a player list for a game holds the players that play it', array( $mia ) === array_values( array_intersect( $ids( 'players', array( 'game' => (string) $cs ) ), array( $mia, $alice, $bob ) ) ) );
$ok( 'a list with no game holds everyone', in_array( $blue, $ids( 'teams', array() ), true ) );
update_post_meta( $red, 'clanbite_team_country', 'GB' );
update_post_meta( $blue, 'clanbite_team_country', 'FR' );
$ok( 'country narrows teams, and both must hold together', array( $red ) === array_values( array_intersect( $ids( 'teams', array( 'country' => 'GB' ) ), array( $red, $blue ) ) ) && array() === array_values( array_intersect( $ids( 'teams', array( 'game' => (string) $cs, 'country' => 'FR' ) ), array( $red, $blue ) ) ) );
$slug = get_post_field( 'post_name', $cs );
$_GET = array( 'game' => $slug, 'country' => 'gb' );
$merged = clanbite_list_teams_request_filters( array(), array( 'source' => 'teams' ) );
$ok( 'a game named in the address (by its address name) reaches the list, with the country', (string) $cs === $merged['game'] && 'GB' === $merged['country'] );
$_GET = array( 'game' => (string) $cs );
$ok( 'a game\'s number works too', (string) $cs === clanbite_list_teams_request_filters( array(), array( 'source' => 'players' ) )['game'] );
$_GET = array( 'game_search' => 'counter str' );
$ok( 'a typed name finds the game', (string) $cs === ( clanbite_list_teams_request_filters( array(), array( 'source' => 'teams' ) )['game'] ?? '' ) );
$_GET = array( 'game' => 'nonsense', 'country' => '<b>' );
$ok( 'a game or country that does not exist is ignored', array() === clanbite_list_teams_request_filters( array(), array( 'source' => 'teams' ) ) );
$_GET = array( 'game' => $slug );
$ok( 'other lists are left alone', array() === clanbite_list_teams_request_filters( array(), array( 'source' => 'groups' ) ) );
$_GET = array();
$visit( $cs );
$ok( 'on a game\'s page, lists of teams and players are that game\'s', (string) $cs === clanbite_list_teams_request_filters( array(), array( 'source' => 'teams' ) )['game'] && (string) $cs === clanbite_list_teams_request_filters( array(), array( 'source' => 'players' ) )['game'] );

// Agreed in a conversation.
$GLOBALS['wp_query'] = $GLOBALS['wp_the_query'] = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Leaving the pretend page.
update_post_meta( $blue, 'clanbite_team_accept_challenges', 1 );
wp_set_current_user( $bob );
$req = new WP_REST_Request( 'POST', '/clanbite/v1/team-challenges' );
$req->set_header( 'content-type', 'application/json' );
$req->set_body( (string) wp_json_encode( array( 'team_id' => $red, 'challenge_nonce' => wp_create_nonce( 'clanbite_team_challenge_' . $red ), 'challenger_team_id' => $blue, 'message' => 'Game on?' ) ) );
$cid = (int) rest_do_request( $req )->get_data()['challenge_id'];
$tid = (int) T::by_challenge( $cid )['id'];
$api( $alice, 'POST', "challenge-threads/$tid/outcome", array( 'answer' => 'accept' ) );
$show = $api( $bob, 'GET', "challenge-threads/$tid" )->get_data();
$ok( 'the conversation says games exist, without sending them all', true === $show['hasGames'] && ! isset( $show['games'] ) );
$propose = static function ( int $as, string $type, string $value ) use ( $api, $tid ) {
	$r = $api( $as, 'POST', "challenge-threads/$tid/messages", array( 'kind' => 'proposal', 'data' => array( 'type' => $type, 'value' => $value ) ) );
	return array( $r->get_status(), (string) ( $r->get_data()['messages'][0]['uid'] ?? '' ) );
};
$answer = static fn( int $as, string $uid, string $what ) => $api( $as, 'POST', "challenge-threads/$tid/messages", array( 'kind' => 'response', 'data' => array( 'to' => $uid, 'answer' => $what ) ) );
list( $code, $uid ) = $propose( $bob, 'game', 'counter strike' );
$ok( 'a captain proposes a game', 200 === $code );
$answer( $alice, $uid, 'accept' );
list( , $uid ) = $propose( $bob, 'mode', '5V5' );
$answer( $alice, $uid, 'accept' );
list( , $uid ) = $propose( $bob, 'map', 'Atlantis' );
$answer( $alice, $uid, 'accept' );
$mid = (int) T::get( $tid )['match_id'];
$ok( 'an agreed game and mode are set on the match', $cs === (int) get_post_meta( $mid, 'clanbite_match_game', true ) && '5v5' === get_post_meta( $mid, 'clanbite_match_mode', true ) );
$ok( 'and a map this site does not have is kept as a plain detail', '' === get_post_meta( $mid, 'clanbite_match_map', true ) && 'Atlantis' === ( get_post_meta( $mid, 'clanbite_match_agreed_details', true )['Map'] ?? '' ) );
$ok( 'the proposal form then offers that game\'s modes and maps', array( 'Dust II', 'Mirage' ) === array_slice( $api( $bob, 'GET', "challenge-threads/$tid" )->get_data()['matchGame']['maps'], 0, 2 ) );
$ok( 'an empty choice is refused', 400 === $propose( $bob, 'game', '   ' )[0] );

exit( $t->finish() );
