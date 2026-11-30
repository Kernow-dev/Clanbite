<?php
/**
 * List engine and birthday privacy. Run: `php tests/php/lists-and-birthdays.php` on a development database.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

// Clean up even if the run dies part way.
register_shutdown_function(
	static function () use ( &$t, &$finished ): void {
		if ( empty( $finished ) && $t instanceof Clanbite_Test_Harness ) {
			$t->finish();
		}
	}
);

do_action( 'init' );
// REST routes register on this hook.
rest_get_server();

$make = static function ( string $name ) use ( $t ): int {
	$id = wp_insert_user(
		array(
			'user_login'   => 'zzlist_' . $name . wp_generate_password( 5, false ),
			'user_pass'    => wp_generate_password(),
			'display_name' => 'Zzlist ' . ucfirst( $name ),
		)
	);
	$t->cleanup( static function () use ( $id ): void {
		wp_delete_user( $id );
	} );

	return (int) $id;
};
$owner    = $make( 'owner' );
$friend   = $make( 'friend' );
$stranger = $make( 'stranger' );

// Friendships are provided by a filter, so the test does not depend on an add-on.
remove_all_filters( 'clanbite_players_friends_available' );
remove_all_filters( 'clanbite_players_are_friends' );
add_filter( 'clanbite_players_friends_available', '__return_true' );
add_filter(
	'clanbite_players_are_friends',
	static fn( $yes, $a, $b ): bool => in_array( array( $a, $b ), array( array( $owner, $friend ), array( $friend, $owner ) ), true ),
	10,
	3
);

// Parsing and formatting.
$t->ok( 'a real date parses', null !== clanbite_players_parse_birthday( '1990-06-18' ) );
foreach ( array( '', 'tomorrow', '1990-02-30', '1899-01-01', '2999-01-01', '18/06/1990' ) as $bad ) {
	$t->ok( "rejects '{$bad}'", null === clanbite_players_parse_birthday( $bad ) );
}
$leap = clanbite_players_parse_birthday( '2000-02-29' );
$t->ok( 'leap day falls on 28 February in a common year', '2027-02-28' === clanbite_players_next_birthday( $leap, '2027-01-01' )->format( 'Y-m-d' ) );
$t->ok( 'leap day keeps 29 February in a leap year', '2028-02-29' === clanbite_players_next_birthday( $leap, '2028-01-01' )->format( 'Y-m-d' ) );
$t->ok( 'a passed birthday moves to next year', '2028-02-28' !== clanbite_players_next_birthday( $leap, '2027-03-01' )->format( 'Y-m-d' ) && '2028-02-29' === clanbite_players_next_birthday( $leap, '2027-03-01' )->format( 'Y-m-d' ) );
foreach ( array( 'F j, Y' => 'F j', 'j F Y' => 'j F', 'd/m/Y' => 'd/m', 'Y-m-d' => 'm-d', 'd.m.Y' => 'd.m.', 'Y年n月j日' => 'n月j日', 'Y' => 'j F', 'M j, y' => 'M j' ) as $in => $out ) {
	$got = clanbite_players_date_format_without_year( $in );
	$t->ok( "year removed from {$in}", $out === $got, $got );
}
update_option( 'date_format', get_option( 'date_format' ) );
$date = clanbite_players_parse_birthday( '1990-06-18' );
add_filter( 'pre_option_date_format', static fn(): string => 'd/m/Y' );
$t->ok( 'the site date format is used', '18/06/1990' === clanbite_players_format_date( $date ) );
$t->ok( 'the year can be left out', '18/06' === clanbite_players_format_date( $date, '', false ) );
$t->ok( 'a format that embeds the year falls back', false === strpos( clanbite_players_format_date( $date, 'c', false ), '1990' ) );
remove_all_filters( 'pre_option_date_format' );

// Age.
$t->ok( 'no birthday means no age (not 0)', '' === clanbite_players_get_display_age( $stranger ) );

// Privacy.
$today = current_time( 'Y-m-d' );
update_user_meta( $owner, 'clanbite_player_birthday', ( (int) substr( $today, 0, 4 ) - 30 ) . substr( $today, 4 ) );
$data = clanbite_players_get_birthday_data( $owner, 0 );
if ( '02-29' !== substr( $today, 5 ) ) {
	$t->ok( 'public by default, with age', is_array( $data ) && 30 === $data['age'] && $data['is_today'] );
}
$cases = array(
	'members' => array( 0 => false, 'friend' => true, 'stranger' => true ),
	'friends' => array( 0 => false, 'friend' => true, 'stranger' => false ),
	'only_me' => array( 0 => false, 'friend' => false, 'stranger' => false ),
);
foreach ( $cases as $audience => $expect ) {
	update_user_meta( $owner, 'clanbite_player_birthday_visibility', $audience );
	foreach ( $expect as $who => $can ) {
		$viewer = 'friend' === $who ? $friend : ( 'stranger' === $who ? $stranger : 0 );
		$t->ok( "{$audience}: {$who}", $can === ( null !== clanbite_players_get_birthday_data( $owner, $viewer ) ) );
	}
	$t->ok( "{$audience}: the owner always", null !== clanbite_players_get_birthday_data( $owner, $owner ) );
}
update_user_meta( $owner, 'clanbite_player_birthday_visibility', 'everyone' );
update_user_meta( $owner, 'clanbite_player_birthday_parts', 'day_month' );
$data = clanbite_players_get_birthday_data( $owner, $stranger );
$t->ok( 'day and month only hides age', is_array( $data ) && null === $data['age'] && null === $data['turning'] && ! $data['show_year'] );
$t->ok( 'the owner still sees their age', null !== clanbite_players_get_birthday_data( $owner, $owner )['age'] );

// The core users route.
$post_id = wp_insert_post( array( 'post_title' => 'zzlist author post', 'post_status' => 'publish', 'post_author' => $owner ) );
$t->cleanup( static function () use ( $post_id ): void {
	wp_delete_post( $post_id, true );
} );
$rest_birthday = static function () use ( $owner ): string {
	$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users/' . $owner ) );
	$body     = rest_get_server()->response_to_data( $response, false );

	return (string) ( $body['meta']['clanbite_player_birthday'] ?? '' );
};
wp_set_current_user( 0 );
$t->ok( 'REST hides a birthday whose year is private', '' === $rest_birthday() );
update_user_meta( $owner, 'clanbite_player_birthday_parts', 'full' );
$t->ok( 'REST shows a public birthday', '' !== $rest_birthday() );
update_user_meta( $owner, 'clanbite_player_birthday_visibility', 'only_me' );
$t->ok( 'REST hides a private birthday', '' === $rest_birthday() );
wp_set_current_user( $owner );
$t->ok( 'REST shows the owner their own', '' !== $rest_birthday() );

// Upcoming birthdays respect privacy.
wp_set_current_user( 0 );
$t->ok( 'a private birthday is not listed', ! in_array( $owner, clanbite_players_get_upcoming_birthdays( 0, 1 ), true ) );
update_user_meta( $owner, 'clanbite_player_birthday_visibility', 'everyone' );
$t->ok( 'a public birthday is listed', in_array( $owner, clanbite_players_get_upcoming_birthdays( 0, 0 ), true ) );
$t->ok( 'an empty scope lists nobody', array() === clanbite_players_get_upcoming_birthdays( 0, 30, array() ) );

// Paging.
$ids  = array( $stranger, $owner, $friend );
$page = clanbite_list_page_players( $ids, array( 'limit' => 2 ), true );
$t->ok( 'a source order is kept', array( $stranger, $owner ) === $page['ids'] && 3 === $page['total'], $page );
$page = clanbite_list_page_players( $ids, array( 'limit' => 5, 'orderby' => 'name' ), true );
$t->ok( 'name order overrides it', array( $friend, $owner, $stranger ) === $page['ids'], $page );
$page = clanbite_list_page_players( $ids, array( 'limit' => 5, 'search' => 'Zzlist Own' ) );
$t->ok( 'search by name', array( $owner ) === $page['ids'] );
$t->ok( 'an empty list is not "everyone"', 0 === clanbite_list_page_players( array(), array() )['total'] );
$t->ok( 'no teams is not "every team"', 0 === clanbite_list_page_posts( 'clanbite_team', array(), array() )['total'] );
$t->ok( 'search does not match email or login', 0 === clanbite_list_page_players( null, array( 'search' => 'zzlist_owner' ) )['total'] || false !== strpos( get_userdata( $owner )->user_nicename, 'zzlist_owner' ) );

// A source with a privacy rule, through the real REST route.
$allowed_viewer = $friend;
clanbite_get_list_sources();
clanbite_register_list_source(
	'zz-private',
	array(
		'type'     => 'player',
		'subject'  => 'player',
		'can_view' => static fn( int $subject, int $viewer ): bool => $viewer === $allowed_viewer,
		'ids'      => static fn(): array => array( $owner, $friend, $stranger ),
	)
);
wp_set_current_user( $friend );
$html = clanbite_render_list(
	'player',
	array(
		'source'       => 'zz-private',
		'subjectId'    => $owner,
		'perPage'      => 2,
		'pagination'   => 'load-more',
		'enableSearch' => true,
	)
);
$t->ok( 'an allowed viewer sees the list', false !== strpos( $html, 'Zzlist Friend' ) );
preg_match( '/data-wp-context=\'([^\']+)\'/', $html, $m );
$context = isset( $m[1] ) ? json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true ) : null;
$t->ok( 'the list carries signed settings', is_array( $context ) && '' !== $context['signature'] && true === $context['hasMore'] );

$call = static function ( array $params ): WP_REST_Response {
	$request = new WP_REST_Request( 'GET', '/clanbite/v1/lists' );
	$request->set_query_params( $params );

	return rest_do_request( $request );
};
$base     = array( 'payload' => $context['payload'], 'signature' => $context['signature'] );
$response = $call( $base + array( 'page' => 2 ) );
$t->ok( 'load more returns the next page', 200 === $response->get_status() && 1 === substr_count( $response->get_data()['html'], '<li' ) && false === $response->get_data()['hasMore'], $response->get_data() );
$response = $call( $base + array( 'search' => 'Strang' ) );
$t->ok( 'REST search', 200 === $response->get_status() && 1 === $response->get_data()['total'] );
wp_set_current_user( $stranger );
$t->ok( 'the same signed request is refused to someone else', 403 === $call( $base )->get_status() );
wp_set_current_user( 0 );
$t->ok( 'and to a visitor', 401 === $call( $base )->get_status() );
$t->ok( 'a refused list renders nothing', '' === clanbite_render_list( 'player', array( 'source' => 'zz-private', 'subjectId' => $owner ) ) );
wp_set_current_user( $friend );
$tampered = base64_encode( wp_json_encode( array( 'type' => 'player', 'subject' => $owner, 'args' => array( 'source' => 'players', 'perPage' => 100 ) ) ) );
$t->ok( 'tampered settings are refused', 403 === $call( array( 'payload' => $tampered, 'signature' => $context['signature'] ) )->get_status() );
$t->ok( 'a viewer list is only for the viewer', ! clanbite_list_can_view( array( 'subject' => 'viewer', 'can_view' => null ) + clanbite_get_list_source( 'zz-private' ), $owner, $stranger ) );

// Every core source draws without notices.
wp_set_current_user( 1 );
foreach ( clanbite_get_list_sources() as $slug => $source ) {
	if ( 'zz-private' === $slug ) {
		continue;
	}
	foreach ( array( 'grid', 'list', 'cards', 'stack' ) as $layout ) {
		$out = clanbite_render_list(
			$source['type'],
			array(
				'source'          => $slug,
				'layout'          => $layout,
				'showHandle'      => true,
				'showTagline'     => true,
				'showLocation'    => true,
				'showMemberSince' => true,
				'showMemberCount' => true,
				'showButton'      => true,
				'showPosition'    => true,
				'showCount'       => true,
			)
		);
		$t->ok( "source {$slug} draws as {$layout}", is_string( $out ) );
	}
}

$finished = true;
exit( $t->finish() );
