<?php
/**
 * The Teams archive: its template is registered, and the Create team button shows only to someone allowed to create a team.
 *
 * Run: php tests/php/team-archive.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

$ok = static fn( ...$a ) => $t->ok( ...$a );

$old = get_user_by( 'login', 'zzarchive' );
if ( $old ) {
	wp_delete_user( $old->ID );
}
$member = (int) wp_insert_user( array( 'user_login' => 'zzarchive', 'user_pass' => wp_generate_password(), 'user_email' => 'zzarchive@example.test', 'role' => 'subscriber' ) );
$t->cleanup( static fn() => wp_delete_user( $member ) );

$render = static function () {
	return render_block( array( 'blockName' => 'clanbite/team-create-link', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
};

$mode = clanbite_teams_get_team_mode();
$ok( 'a signed-out visitor may not create a team and gets no button', ! clanbite_teams_user_can_create_team( 0 ) && '' === $render() );
wp_set_current_user( $member );
if ( 'team_directories' === $mode ) {
	$html = $render();
	$ok( 'a member gets the button, pointing at the create page', clanbite_teams_user_can_create_team() && false !== strpos( $html, clanbite_teams_get_team_create_url() ) && false !== strpos( $html, 'Create team' ) );
	$custom = static fn( bool $can, int $user ): bool => false;
	add_filter( 'clanbite_teams_user_can_create_team', $custom, 10, 2 );
	$ok( 'a filter can take it away, and then the button is gone', ! clanbite_teams_user_can_create_team() && '' === $render() );
	remove_filter( 'clanbite_teams_user_can_create_team', $custom, 10 );
} else {
	$ok( 'when teams have no pages of their own nobody is offered Create team', ! clanbite_teams_user_can_create_team() && '' === $render() );
}
$label = render_block( array( 'blockName' => 'clanbite/team-create-link', 'attrs' => array( 'label' => 'Start a clan' ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
$ok( 'the button text can be changed', 'team_directories' !== $mode || false !== strpos( $label, 'Start a clan' ) );
wp_set_current_user( 0 );

foreach ( array( 'clanbite//archive-clanbite_team', 'clanbite//archive-clanbite_match' ) as $id ) {
	$template = get_block_template( $id );
	$ok( "the $id template is registered and has its heading", $template instanceof WP_Block_Template && false !== strpos( (string) $template->content, '<h1' ) );
}
$team = get_block_template( 'clanbite//archive-clanbite_team' );
$ok( 'the teams archive uses the team list block and the create button', $team && false !== strpos( (string) $team->content, 'wp:clanbite/team-list' ) && false !== strpos( (string) $team->content, 'wp:clanbite/team-create-link' ) );

exit( $t->finish() );
