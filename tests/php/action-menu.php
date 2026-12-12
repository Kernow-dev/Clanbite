<?php
/**
 * The shared "⋯" action menu: markup, escaping, filters and the component registry.
 *
 * Run: php tests/php/action-menu.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

$ok = static fn( ...$a ) => $t->ok( ...$a );

$items = array(
	array( 'id' => 'edit', 'label' => 'Edit' ),
	array( 'id' => 'delete', 'label' => 'Delete <b>it</b>', 'variant' => 'danger' ),
	array( 'id' => 'off', 'label' => 'Not now', 'enabled' => false ),
	array( 'id' => 'go', 'label' => 'Open', 'url' => 'https://example.test/x?a=1&b=2' ),
	array( 'id' => 'bad', 'label' => 'Script', 'url' => 'javascript:alert(1)' ),
	array( 'id' => '', 'label' => 'No id' ),
	array( 'id' => 'nolabel', 'label' => '  ' ),
	'not an array',
);
$norm = clanbite_normalize_action_menu_items( $items );
$ok( 'entries without an ID or a label are dropped, the rest keep their order', array( 'edit', 'delete', 'off', 'go', 'bad' ) === array_column( $norm, 'id' ) );
$ok( 'tags in a label are removed and a non-http address is emptied', 'Delete it' === $norm[1]['label'] && '' === $norm[4]['url'] && 'danger' === $norm[1]['variant'] && false === $norm[2]['enabled'] );

$html = clanbite_render_action_menu( $items, array( 'context' => 'forum_reply', 'object_type' => 'forum_reply', 'object_id' => 42 ) );
$ok( 'the menu is a trigger plus a hidden list with the right ARIA', false !== strpos( $html, 'data-clanbite-menu-trigger="1"' ) && false !== strpos( $html, 'aria-haspopup="menu"' ) && false !== strpos( $html, 'aria-expanded="false"' ) && false !== strpos( $html, 'role="menu"' ) && 1 === preg_match( '/<ul[^>]*hidden>/', $html ) );
$ok( 'it carries what it is about, and the surface class', false !== strpos( $html, 'data-clanbite-menu-object-id="42"' ) && false !== strpos( $html, 'data-clanbite-menu-object-type="forum_reply"' ) && false !== strpos( $html, 'is-forum_reply' ) );
$ok( 'a disabled entry is disabled, a danger entry is marked, a link is a link', 1 === preg_match( '/<button[^>]*data-clanbite-menu-item="off"[^>]*disabled/', $html ) && false !== strpos( $html, 'clanbite-menu__item--danger' ) && false !== strpos( $html, '<a role="menuitem"' ) && false !== strpos( $html, 'href="https://example.test/x?a=1&#038;b=2"' ) );
$ok( 'text and addresses are escaped, and a javascript: address never becomes a link', false === strpos( $html, '<b>' ) && false === strpos( $html, 'javascript:' ) && false === strpos( $html, '<script' ) );
$ok( 'nothing to offer prints nothing', '' === clanbite_render_action_menu( array(), array( 'context' => 'x' ) ) && '' === clanbite_render_action_menu( array( array( 'id' => '', 'label' => '' ) ) ) );

$ids = array();
$add = static function ( array $entries, string $context, string $type, int $id ) use ( &$ids ): array {
	$ids[]     = array( $context, $type, $id );
	$entries[] = array( 'id' => 'extra', 'label' => 'Added by a filter' );
	return $entries;
};
add_filter( 'clanbite_action_menu_items', $add, 10, 4 );
$only = static fn( array $entries ): array => array_merge( $entries, array( array( 'id' => 'only-here', 'label' => 'Only here' ) ) );
add_filter( 'clanbite_action_menu_items_feed_post', $only );
$a = clanbite_render_action_menu( array( array( 'id' => 'one', 'label' => 'One' ) ), array( 'context' => 'feed_post', 'object_type' => 'social_post', 'object_id' => 7 ) );
$b = clanbite_render_action_menu( array( array( 'id' => 'one', 'label' => 'One' ) ), array( 'context' => 'forum_reply' ) );
$ok( 'one filter adds an entry to every menu and tells you which', false !== strpos( $a, 'Added by a filter' ) && false !== strpos( $b, 'Added by a filter' ) && array( 'feed_post', 'social_post', 7 ) === $ids[0] );
$ok( 'and one filter to the menus of one place', false !== strpos( $a, 'Only here' ) && false === strpos( $b, 'Only here' ) );
remove_filter( 'clanbite_action_menu_items', $add, 10 );
remove_filter( 'clanbite_action_menu_items_feed_post', $only );

$wrap = static fn( string $markup ): string => '<div class="zz">' . $markup . '</div>';
add_filter( 'clanbite_action_menu_html', $wrap );
$ok( 'and the finished markup can be filtered', 0 === strpos( clanbite_render_action_menu( array( array( 'id' => 'one', 'label' => 'One' ) ) ), '<div class="zz">' ) );
remove_filter( 'clanbite_action_menu_html', $wrap );

preg_match_all( '/ id="(clanbite-menu-\d+)"/', clanbite_render_action_menu( $norm ) . clanbite_render_action_menu( $norm ), $ids_found );
$ok( 'two menus on a page never share an element ID', 2 === count( $ids_found[1] ) && 2 === count( array_unique( $ids_found[1] ) ) );
$ok( 'it is in the components registry', function_exists( 'clanbite_has_component' ) && clanbite_has_component( 'action-menu' ) && false !== strpos( (string) clanbite_render_component( 'action-menu', array( 'items' => $items ) ), 'data-clanbite-menu' ) );
$ok( 'the script and style are registered', wp_script_is( 'clanbite-menu', 'registered' ) && wp_style_is( 'clanbite-menu', 'registered' ) && wp_script_is( 'clanbite-report', 'registered' ) );

exit( $t->finish() );
