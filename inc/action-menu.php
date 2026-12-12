<?php
/**
 * The "⋯" action menu: one component for every post, card and row that offers actions (edit, delete, report, pin…).
 *
 * Build the list of items, pass it here, and print the result. Core supplies the trigger, the ARIA, the keyboard handling, the
 * popup layer and the hooks, so an extension never writes another dropdown. The behaviour is delegated (`clanbite-menu.js`), so a menu
 * added later by an Interactivity template or a fetch works with no script of its own: listen for the pick instead.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueue the menu's script and style.
 *
 * @since 1.15.0
 *
 * @return void
 */
function clanbite_enqueue_action_menu(): void {
	wp_enqueue_script( 'clanbite-menu' );
	wp_enqueue_style( 'clanbite-menu' );
}

/**
 * Normalise a list of menu items.
 *
 * @since 1.15.0
 *
 * @param array<int, array<string, mixed>> $items Items: `id`, `label`, optional `enabled` (default true), `variant` (`default`|`danger`), `url` (a link instead of an action).
 * @return list<array{id: string, label: string, enabled: bool, variant: string, url: string}>
 */
function clanbite_normalize_action_menu_items( array $items ): array {
	$out = array();
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$id    = sanitize_key( (string) ( $item['id'] ?? '' ) );
		$label = trim( wp_strip_all_tags( (string) ( $item['label'] ?? '' ) ) );
		if ( '' === $id || '' === $label ) {
			continue;
		}
		$out[] = array(
			'id'      => $id,
			'label'   => $label,
			'enabled' => ! isset( $item['enabled'] ) || (bool) $item['enabled'],
			'variant' => 'danger' === ( $item['variant'] ?? '' ) ? 'danger' : 'default',
			'url'     => esc_url_raw( (string) ( $item['url'] ?? '' ), array( 'http', 'https' ) ),
		);
	}

	return $out;
}

/**
 * The "⋯" menu for one thing.
 *
 * @since 1.15.0
 *
 * @param array<int, array<string, mixed>> $items Items (see {@see clanbite_normalize_action_menu_items()}).
 * @param array<string, mixed>             $args  {
 *     Where and for what it is shown.
 *
 *     @type string $context     Where it is shown (`forum_reply`, `feed_post`…): becomes the class `is-{context}` and is passed to the filters.
 *     @type string $object_type What the menu is about (`forum_reply`). Returned when an item is picked.
 *     @type int    $object_id   The ID of that thing. Returned when an item is picked.
 *     @type string $label       The trigger's accessible name (default "More actions").
 *     @type string $class       Extra class on the wrapper.
 *     @type string $align       `end` (default) or `start`: which edge of the trigger the list lines up with.
 * }
 * @return string Escaped HTML, empty when there is nothing to offer.
 */
function clanbite_render_action_menu( array $items, array $args = array() ): string {
	$context     = sanitize_key( (string) ( $args['context'] ?? '' ) );
	$object_type = sanitize_key( (string) ( $args['object_type'] ?? '' ) );
	$object_id   = (int) ( $args['object_id'] ?? 0 );

	/**
	 * Filters the items of an action menu, for every menu on the site.
	 *
	 * @since 1.15.0
	 *
	 * @param array<int, array<string, mixed>> $items       Items (`id`, `label`, `enabled`, `variant`, `url`).
	 * @param string                           $context     Where the menu is shown.
	 * @param string                           $object_type What it is about.
	 * @param int                              $object_id   The ID of that thing.
	 */
	$items = (array) apply_filters( 'clanbite_action_menu_items', $items, $context, $object_type, $object_id );
	if ( '' !== $context ) {
		/** This filter is documented in inc/action-menu.php */
		$items = (array) apply_filters( "clanbite_action_menu_items_{$context}", $items, $context, $object_type, $object_id );
	}
	$items = clanbite_normalize_action_menu_items( $items );
	if ( array() === $items ) {
		return '';
	}

	clanbite_enqueue_action_menu();
	static $n = 0;
	++$n;
	$list_id = 'clanbite-menu-' . $n;
	$classes = trim( 'clanbite-menu' . ( '' !== $context ? ' is-' . $context : '' ) . ' ' . (string) ( $args['class'] ?? '' ) . ( 'start' === ( $args['align'] ?? '' ) ? ' is-align-start' : '' ) );

	$html  = '<span class="' . esc_attr( $classes ) . '" data-clanbite-menu="1" data-clanbite-menu-context="' . esc_attr( $context ) . '" data-clanbite-menu-object-type="' . esc_attr( $object_type ) . '" data-clanbite-menu-object-id="' . esc_attr( (string) $object_id ) . '">';
	$html .= '<button type="button" class="clanbite-menu__trigger" aria-haspopup="menu" aria-expanded="false" aria-controls="' . esc_attr( $list_id ) . '" aria-label="' . esc_attr( '' !== (string) ( $args['label'] ?? '' ) ? (string) $args['label'] : __( 'More actions', 'clanbite' ) ) . '" data-clanbite-menu-trigger="1"><span aria-hidden="true">&#8942;</span></button>';
	$html .= '<ul class="clanbite-menu__list" id="' . esc_attr( $list_id ) . '" role="menu" data-clanbite-popup="action-menu" data-clanbite-menu-list="1" hidden>';
	foreach ( $items as $item ) {
		$class = 'clanbite-menu__item' . ( 'danger' === $item['variant'] ? ' clanbite-menu__item--danger' : '' );
		$html .= '<li role="none">';
		if ( '' !== $item['url'] && $item['enabled'] ) {
			$html .= '<a role="menuitem" class="' . esc_attr( $class ) . '" href="' . esc_url( $item['url'] ) . '" data-clanbite-menu-item="' . esc_attr( $item['id'] ) . '">' . esc_html( $item['label'] ) . '</a>';
		} else {
			$html .= '<button type="button" role="menuitem" class="' . esc_attr( $class ) . '" data-clanbite-menu-item="' . esc_attr( $item['id'] ) . '"' . ( $item['enabled'] ? '' : ' disabled aria-disabled="true"' ) . '>' . esc_html( $item['label'] ) . '</button>';
		}
		$html .= '</li>';
	}
	$html .= '</ul></span>';

	/**
	 * Filters the finished markup of an action menu.
	 *
	 * @since 1.15.0
	 *
	 * @param string                                  $html    The menu.
	 * @param list<array<string, mixed>>              $items   Its items.
	 * @param array<string, mixed>                    $args    How it was asked for.
	 */
	return (string) apply_filters( 'clanbite_action_menu_html', $html, $items, $args );
}
