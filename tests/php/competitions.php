<?php
/**
 * Competitions and seasons: the taxonomy, resolving a competition or its current season, scoping results, tables and blocks, and what
 * a visitor can learn from the terms. Rolled back.
 *
 * Run: php tests/php/competitions.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Extensions\Matches\Competitions;

global $wpdb;
$wpdb->query( 'SET autocommit=0' );
$wpdb->query( 'START TRANSACTION' );
$t->cleanup(
	static function () use ( $wpdb ): void {
		$wpdb->query( 'ROLLBACK' );
		$wpdb->query( 'SET autocommit=1' );
		wp_cache_flush();
	}
);
$ok = static fn( ...$a ) => $t->ok( ...$a );

do_action( 'init' );

// The taxonomy.
$tax = get_taxonomy( Competitions::TAXONOMY );
$ok( 'competitions are a taxonomy of matches', $tax && in_array( 'clanbite_match', (array) $tax->object_type, true ) );
$ok( 'a hierarchical one, so a competition has seasons', $tax && true === $tax->hierarchical );
$ok( 'with no public archive or address of its own', $tax && false === $tax->public && false === $tax->rewrite && false === $tax->query_var );
$ok( 'and in REST, for the editor', $tax && true === $tax->show_in_rest );

$user = (int) wp_insert_user( array( 'user_login' => 'zzcp' . wp_rand( 100, 999 ), 'user_pass' => 'x', 'user_email' => 'zzcp' . wp_rand( 100, 999 ) . '@e.invalid', 'role' => 'administrator' ) );
wp_set_current_user( $user );
$term = static function ( string $name, int $parent = 0 ): int {
	$made = wp_insert_term( $name, Competitions::TAXONOMY, array( 'parent' => $parent ) );

	return is_wp_error( $made ) ? (int) $made->get_error_data() : (int) $made['term_id'];
};
$league = $term( 'zzcp Premiership' );
$s2425  = $term( 'zzcp 2024/25', $league );
$s2526  = $term( 'zzcp 2025/26', $league );
$cup    = $term( 'zzcp Cup' );
$other  = $term( 'zzcp Other league' );
$o_s    = $term( 'zzcp Other 2025/26', $other );

// Resolving what a block chose.
$ok( 'no term, no filter', 0 === Competitions::resolve( 0 ) && array() === Competitions::tax_query( 0 ) );
$ok( 'a term that does not exist is no filter either', 0 === Competitions::resolve( 99999999 ) );
$ok( 'a competition resolves to itself, a season to itself', $league === Competitions::resolve( $league ) && $s2425 === Competitions::resolve( $s2425 ) );
$ok( 'with no current season, "current" falls back to the whole competition', $league === Competitions::resolve( $league, true ) );

// The "current season" mark: one per competition, set from the term screens.
$save = static function ( int $term_id, bool $current, ?string $nonce = null ): void {
	$_POST = array( 'clanbite_competition_nonce' => $nonce ?? wp_create_nonce( 'clanbite_competition_term' ) );
	if ( $current ) {
		$_POST['clanbite_competition_current'] = '1';
	}
	Competitions::save_term( $term_id );
	$_POST = array();
};
$save( $s2425, true );
$ok( 'marking a season current is saved, and "current" resolves to it', '1' === (string) get_term_meta( $s2425, Competitions::META_CURRENT, true ) && $s2425 === Competitions::resolve( $league, true ) );
$save( $s2526, true );
$ok( 'marking another clears the first: one current season per competition', '' === (string) get_term_meta( $s2425, Competitions::META_CURRENT, true ) && $s2526 === Competitions::resolve( $league, true ) );
$save( $o_s, true );
$ok( 'and another competition keeps its own', $s2526 === Competitions::resolve( $league, true ) && $o_s === Competitions::resolve( $other, true ) );
$save( $league, true );
$ok( 'a competition itself (not a season) cannot be marked current', '' === (string) get_term_meta( $league, Competitions::META_CURRENT, true ) );
$save( $s2425, true, 'bad-nonce' );
$ok( 'a save with a bad nonce changes nothing', '' === (string) get_term_meta( $s2425, Competitions::META_CURRENT, true ) && $s2526 === Competitions::resolve( $league, true ) );
$ok( 'a season asked for by name ignores "current"', $s2425 === Competitions::resolve( $s2425, true ) );
$save( $s2526, false );
$ok( 'unticking it removes the mark', '' === (string) get_term_meta( $s2526, Competitions::META_CURRENT, true ) && $league === Competitions::resolve( $league, true ) );
$save( $s2526, true );

// Matches in competitions.
$team = static fn( string $n ): int => (int) wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => $n, 'post_status' => 'publish', 'post_author' => $user ) );
$A    = $team( 'zzcp Alpha' );
$B    = $team( 'zzcp Bravo' );
$n    = 0;
$make = static function ( int $home_score, int $away_score, array $terms, string $visibility = 'public' ) use ( $A, $B, $user, &$n ): int {
	$id = (int) wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => 'zz comp', 'post_status' => 'publish', 'post_author' => $user ) );
	foreach ( array( 'home_team_id' => $A, 'away_team_id' => $B, 'status' => 'finished', 'visibility' => $visibility, 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 86400 + ( ++$n ) ), 'home_score' => $home_score, 'away_score' => $away_score ) as $k => $v ) {
		update_post_meta( $id, "clanbite_match_$k", $v );
	}
	if ( array() !== $terms ) {
		wp_set_object_terms( $id, $terms, Competitions::TAXONOMY );
	}

	return $id;
};
$m_old   = $make( 1, 0, array( $s2425 ) );
$m_new1  = $make( 2, 0, array( $s2526 ) );
$m_new2  = $make( 3, 0, array( $s2526 ) );
$m_cup   = $make( 4, 0, array( $cup ) );
$m_free  = $make( 5, 0, array() );
$m_other = $make( 6, 0, array( $o_s ) );
$m_priv  = $make( 7, 0, array( $s2526 ), 'team_admins' );
$ids     = static fn( array $rows ): array => array_column( $rows, 'id' );
$of = static function ( int $competition, int $viewer = 0 ) use ( $ids ): array {
	$got = $ids( clanbite_matches_get_results( array( 'limit' => 500, 'competition' => $competition, 'viewer_id' => $viewer ) ) );
	sort( $got );

	return $got;
};
$want = static function ( int ...$list ): array {
	sort( $list );

	return $list;
};
$ok( 'a season has only its own matches', $want( $m_old ) === $of( $s2425 ) );
$mine = static function ( array $got ) use ( $m_old, $m_new1, $m_new2, $m_cup, $m_free, $m_other ): array {
	$got = array_values( array_intersect( $got, array( $m_old, $m_new1, $m_new2, $m_cup, $m_free, $m_other ) ) );
	sort( $got );

	return $got;
};
$ok( 'a competition includes the matches of all its seasons, and only those', $want( $m_old, $m_new1, $m_new2 ) === $mine( $of( $league ) ), wp_json_encode( $mine( $of( $league ) ) ) );
$ok( 'another competition and a match with none are never in it', ! in_array( $m_free, $of( $league ), true ) && ! in_array( $m_free, $of( $s2526 ), true ) );
$ok( 'with no competition, every finished match the viewer may see is listed', array() === array_diff( array( $m_old, $m_new1, $m_new2, $m_cup, $m_free, $m_other ), $of( 0 ) ) );
$ok( 'a match restricted to team admins is not listed to a visitor, even in the season asked for', ! in_array( $m_priv, $of( $s2526, 0 ), true ) && $want( $m_new1, $m_new2 ) === $of( $s2526, 0 ) );
$ok( 'but is to someone who may see it', in_array( $m_priv, $of( $s2526, $user ), true ) );

// Tables.
$row_of = static function ( array $args ) use ( $A ): ?array {
	foreach ( clanbite_matches_get_standings( $args + array( 'min_played' => 0 ) ) as $row ) {
		if ( $A === $row['team_id'] ) {
			return $row;
		}
	}

	return null;
};
$row = $row_of( array( 'competition' => $s2526, 'viewer_id' => 0 ) );
$ok( 'a season table counts only that season, and is built from its matches: Alphas won both', $row && 2 === $row['played'] && 2 === $row['wins'] && true === $row['detail'], wp_json_encode( $row ) );
$ok( 'with their points scored (2 + 3)', $row && 5 === $row['for'] );
$row = $row_of( array( 'competition' => $league, 'viewer_id' => 0 ) );
$ok( 'a competition table adds its seasons: three matches', $row && 3 === $row['played'] && 6 === $row['for'], wp_json_encode( $row ) );
$row = $row_of( array( 'competition' => $s2526, 'viewer_id' => $user ) );
$ok( 'and a person who may see the private match has it in the table, a visitor does not', $row && 3 === $row['played'] );

// Blocks.
$render = static function ( string $block, array $attrs ): string {
	return ( new WP_Block( parse_blocks( '<!-- wp:clanbite/' . $block . ' ' . wp_json_encode( $attrs ) . ' /-->' )[0] ) )->render();
};
wp_set_current_user( 0 );
$html = $render( 'league-table', array( 'competitionId' => $league, 'competitionCurrent' => true, 'minPlayed' => 1 ) );
$ok( 'a league table of a competition and its current season counts that season', 1 === preg_match( '/zzcp Alpha.*?<td[^>]*>\s*2\s*<\/td>/s', $html ), wp_strip_all_tags( $html ) );
$html_all = $render( 'league-table', array( 'competitionId' => $league, 'minPlayed' => 1 ) );
$ok( 'and the whole competition counts all three', 1 === preg_match( '/zzcp Alpha.*?<td[^>]*>\s*3\s*<\/td>/s', $html_all ), wp_strip_all_tags( $html_all ) );
$ok( 'with no competition a table from finished matches counts them all (six public ones by Alphas), as before', 1 === preg_match( '/zzcp Alpha.*?<td[^>]*>\s*6\s*<\/td>/s', $render( 'league-table', array( 'source' => 'matches', 'minPlayed' => 1 ) ) ) );
$ok( 'and one from stored records, with no competition, is still built from the team profiles (none here)', false === strpos( $render( 'league-table', array( 'minPlayed' => 1 ) ), 'zzcp Alpha' ) );
$results = $render( 'match-results', array( 'scope' => 'site', 'competitionId' => $cup, 'count' => 10 ) );
$ok( 'a results list of one competition shows that competition\'s match only', 1 === substr_count( $results, 'clanbite-match-results__score' ) && false !== strpos( $results, '4 – 0' ), wp_strip_all_tags( $results ) );
$list_old = $render( 'match-list', array( 'competitionId' => $s2425, 'limit' => 20 ) );
$list_new = $render( 'match-list', array( 'competitionId' => $s2526, 'limit' => 20 ) );
$ok( 'a match list of a season lists its matches: one in 2024/25', 1 === substr_count( $list_old, 'clanbite-match-list__item' ), wp_strip_all_tags( $list_old ) );
$ok( 'and the two public ones in 2025/26, not the one restricted to team admins', 2 === substr_count( $list_new, 'clanbite-match-list__item' ), wp_strip_all_tags( $list_new ) );

// What the terms tell a visitor.
wp_set_current_user( 0 );
$rest = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . Competitions::TAXONOMY ) );
$data = $rest->get_data();
$ok( 'a visitor can read competition names', 200 === $rest->get_status() && in_array( 'zzcp Premiership', array_column( $data, 'name' ), true ) );
$ok( 'but not how many matches each has: that count includes matches restricted to others', 200 === $rest->get_status() && array() === array_filter( $data, static fn( array $d ): bool => array_key_exists( 'count', $d ) ) );
$req = new WP_REST_Request( 'GET', '/wp/v2/clanbite_match' );
$req->set_param( Competitions::TAXONOMY, array( $s2526 ) );
$resp  = rest_do_request( $req );
$found = array_column( (array) $resp->get_data(), 'id' );
$ok( 'a match restricted to team admins is not in REST for a visitor, even filtered to its season', ! in_array( $m_priv, $found, true ), wp_json_encode( $found ) );
$create = new WP_REST_Request( 'POST', '/wp/v2/' . Competitions::TAXONOMY );
$create->set_param( 'name', 'zzcp hostile' );
$ok( 'and a visitor cannot create a competition', in_array( rest_do_request( $create )->get_status(), array( 401, 403 ), true ) );

exit( $t->finish() );
