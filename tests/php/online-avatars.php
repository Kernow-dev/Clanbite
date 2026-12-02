<?php
/**
 * The online marker on avatars. Changes are made through filters or restored. Run: `php tests/php/online-avatars.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );

$users = get_users( array( 'number' => 1, 'fields' => 'ID' ) );
$me    = (int) $users[0];
$keys  = array( CLANBITE_LAST_ACTIVE_META, CLANBITE_ONLINE_VISIBILITY_META );
$saved = array();
foreach ( $keys as $key ) {
	$saved[ $key ] = metadata_exists( 'user', $me, $key ) ? get_user_meta( $me, $key, true ) : null;
}
register_shutdown_function(
	static function () use ( $me, $saved ) {
		foreach ( $saved as $key => $value ) {
			null === $value ? delete_user_meta( $me, $key ) : update_user_meta( $me, $key, $value );
		}
	}
);

$style = 'dot';
add_filter(
	'clanbite_players_online_indicator_style',
	static function () use ( &$style ) {
		return $style;
	}
);
$set    = static function ( int $ago, string $audience ) use ( $me ) {
	update_user_meta( $me, CLANBITE_LAST_ACTIVE_META, time() - $ago );
	update_user_meta( $me, CLANBITE_ONLINE_VISIBILITY_META, $audience );
};
$viewer = $me + 100000;
$avatar = static fn( array $args = array() ) => clanbite_render_avatar( $args + array( 'type' => 'player', 'id' => $me, 'viewer_id' => $viewer ) );
$online = static fn( string $html ) => str_contains( $html, 'clanbite-avatar--is-online' ) && str_contains( $html, 'aria-label="Online"' );

$set( 60, 'everyone' );
$t->ok( 'a player seen a minute ago is marked, with the word for screen readers', $online( $avatar() ) );
$t->ok( 'dot style draws no ring', str_contains( $avatar(), 'clanbite-avatar--online-dot' ) && ! str_contains( $avatar(), 'clanbite-avatar__online-ring' ) );
$style = 'ring';
$html  = $avatar();
$t->ok( 'ring style draws the ring in the frame', str_contains( $html, 'clanbite-avatar--online-ring' ) && str_contains( $html, 'clanbite-avatar__online-ring' ) );
$ring  = clanbite_avatar_frame_svg( 'hexagon', array( 'progress' => 40, 'online' => 'ring' ) );
$t->ok( 'the XP ring is kept, with the online ring after it', str_contains( $ring, 'clanbite-avatar__ring-progress' ) && strpos( $ring, 'online-ring' ) > strpos( $ring, 'ring-progress' ) );
$style = 'outer';
$html  = $avatar();
$t->ok( 'outer style draws its ring around the avatar', str_contains( $html, 'clanbite-avatar--online-outer' ) && str_contains( $html, 'clanbite-avatar__online-ring' ) );
foreach ( array( 'circle', 'square', 'hexagon' ) as $shape ) {
	$inside  = clanbite_avatar_frame_svg( $shape, array( 'online' => 'ring' ) );
	$outside = clanbite_avatar_frame_svg( $shape, array( 'online' => 'outer' ) );
	$t->ok( "{$shape}: inside and outside are different rings", $inside !== $outside && str_contains( $outside, 'online-ring' ) && ! str_contains( clanbite_avatar_frame_svg( $shape, array( 'online' => 'dot' ) ), 'online-ring' ) );
}
$t->ok( 'live avatars draw the outer ring too', str_contains( clanbite_render_avatar_for_interactivity( array( 'type' => 'player', 'badge_path' => 'context.a' ) ), 'clanbite-avatar__online-ring' ) );
$admin = new \Kernowdev\Clanbite\Extensions\Players\Admin();
$t->ok( 'the setting accepts all three styles and off', array( 'dot', 'ring', 'outer', 'off', 'dot' ) === array_map( array( $admin, 'sanitize_player_online_indicator' ), array( 'dot', 'ring', 'outer', 'off', 'zz' ) ) );
$style = 'ring';
$t->ok( 'the inside ring has its glow layer, on a live avatar too', str_contains( $avatar(), 'clanbite-avatar__glow' ) && str_contains( clanbite_render_avatar_for_interactivity( array( 'type' => 'player', 'badge_path' => 'context.a' ) ), 'clanbite-avatar__glow' ) );
$style = 'outer';
$t->ok( 'the outer ring needs no glow layer', ! str_contains( $avatar(), 'clanbite-avatar__glow' ) );
$t->ok( 'the glow is cut to each shape', str_contains( clanbite_avatar_online_glow_html( 'circle' ), 'circle(50%)' ) && str_contains( clanbite_avatar_online_glow_html( 'square' ), 'inset(0 round 16%)' ) && 1 === preg_match( '/polygon\([0-9.]+% [0-9.]+%,/', clanbite_avatar_online_glow_html( 'hexagon' ) ) );
$style = 'off';
$t->ok( 'switched off, nothing is added', ! str_contains( $avatar(), 'online' ) );
$style = 'dot';
$t->ok( 'one avatar can leave it out', ! $online( $avatar( array( 'show_online' => false ) ) ) );
$t->ok( 'the header menu leaves it out', ! $online( $avatar( array( 'context' => 'user_nav' ) ) ) );

$set( 20 * MINUTE_IN_SECONDS, 'everyone' );
$t->ok( 'someone not seen for 20 minutes is not marked', ! $online( $avatar() ) );

$set( 60, 'only_me' );
$t->ok( '“Only me” hides it from others', ! clanbite_players_is_online_to( $me, $viewer ) );
$t->ok( 'and from the player', ! clanbite_players_is_online_to( $me, $me ) );
$set( 60, 'members' );
$t->ok( 'members only: a signed in viewer sees it', clanbite_players_is_online_to( $me, $viewer ) );
$t->ok( 'members only: a visitor does not', ! clanbite_players_is_online_to( $me, 0 ) );
$set( 60, 'friends' );
$t->ok( 'friends only: a stranger does not see it', ! clanbite_players_is_online_to( $me, $viewer ) );

$live = static fn( array $args = array() ) => clanbite_render_avatar_for_interactivity( $args + array( 'type' => 'player', 'badge_path' => 'context.item.author.avatar_badge' ) );
$t->ok( 'a live avatar follows the author’s state', str_contains( $live(), 'data-wp-class--clanbite-avatar--is-online="context.item.author.avatar_badge.is_online"' ) && str_contains( $live(), 'clanbite-avatar__online' ) );
$t->ok( 'a live avatar is not marked until the data says so', ! preg_match( '/class="[^"]*clanbite-avatar--is-online/', $live() ) );
$t->ok( 'a live team avatar has no marker', ! str_contains( $live( array( 'type' => 'team' ) ), 'is-online' ) );

$set( 60, 'everyone' );
wp_set_current_user( 0 );
$author = apply_filters( 'clanbite_social_kit_rest_author', array( 'id' => $me, 'avatar_badge' => array( 'hide_ring' => false, 'dash' => '40 100' ) ), $me, null );
$t->ok( 'feed authors carry the state and keep their rank data', true === $author['avatar_badge']['is_online'] && false === $author['avatar_badge']['hide_ring'] && '40 100' === $author['avatar_badge']['dash'] );
$bare = apply_filters( 'clanbite_forums_rest_author', array( 'id' => $me ), $me, null );
$t->ok( 'without Ranks, the ring and badge stay hidden', true === $bare['avatar_badge']['is_online'] && true === $bare['avatar_badge']['hide_ring'] && true === $bare['avatar_badge']['hide_badge'] );
$set( 60, 'friends' );
$private = apply_filters( 'clanbite_forums_rest_author', array( 'id' => $me ), $me, null );
$t->ok( 'a private state is not sent to a visitor', false === $private['avatar_badge']['is_online'] );

exit( $t->finish() );
