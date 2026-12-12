<?php
/**
 * The "nothing here yet" message, the same everywhere Clanbite shows one.
 *
 * {@see clanbite_render_empty_state()} prints the message with a shared class (`clanbite-empty`) and the place it is in
 * (`is-{context}`), and the filters `clanbite_empty_state_text` and `clanbite_empty_state_html` let a site or add-on change the wording
 * or the markup of every empty list at once. A block keeps its own class through `class`, so its existing styling is unchanged.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'clanbite_render_empty_state' ) ) {
	/**
	 * A message for a list, table or section that has nothing to show.
	 *
	 * @since 1.15.0
	 *
	 * @param string               $message What to say.
	 * @param array<string, mixed> $args {
	 *     Optional.
	 *
	 *     @type string               $context Where it is (`matches`, `groups`, `tickets`…), for the filters and the `is-{context}` class.
	 *     @type string               $tag     `p` (default), `li`, `div` or `span`.
	 *     @type string               $class   Extra CSS classes (a block's own `…__empty` class goes here).
	 *     @type array<string, mixed> $attrs   Extra attributes, for example `array( 'hidden' => true )` or an Interactivity directive.
	 *     @type array{label: string, url: string} $action An optional link under the message ("Create a team").
	 * }
	 * @return string Escaped HTML. Empty when the message is empty.
	 */
	function clanbite_render_empty_state( string $message, array $args = array() ): string {
		$args    = array_merge(
			array(
				'context' => '',
				'tag'     => 'p',
				'class'   => '',
				'attrs'   => array(),
				'action'  => array(),
			),
			$args
		);
		$context = sanitize_key( (string) $args['context'] );

		/**
		 * Filters the wording of an empty-list message, everywhere Clanbite shows one.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $message What it says.
		 * @param array<string, mixed> $args    `context`, `tag`, `class`, `attrs`, `action`.
		 */
		$message = (string) apply_filters( 'clanbite_empty_state_text', $message, $args );
		if ( '' !== $context ) {
			/**
			 * Filters the wording of an empty-list message in one place. The dynamic part is the context.
			 *
			 * @since 1.15.0
			 *
			 * @param string               $message What it says.
			 * @param array<string, mixed> $args    `context`, `tag`, `class`, `attrs`, `action`.
			 */
			$message = (string) apply_filters( "clanbite_empty_state_text_{$context}", $message, $args );
		}
		if ( '' === trim( $message ) ) {
			return '';
		}

		wp_enqueue_style( 'clanbite-empty' );

		$tag     = in_array( (string) $args['tag'], array( 'p', 'li', 'div', 'span' ), true ) ? (string) $args['tag'] : 'p';
		$classes = array( 'clanbite-empty' );
		if ( '' !== $context ) {
			$classes[] = 'is-' . $context;
		}
		$extra_classes = preg_split( '/\s+/', trim( (string) $args['class'] ) );
		foreach ( false === $extra_classes ? array() : $extra_classes as $extra ) {
			if ( '' !== $extra ) {
				$classes[] = sanitize_html_class( $extra );
			}
		}
		$attributes = ' class="' . esc_attr( implode( ' ', array_unique( $classes ) ) ) . '"';
		foreach ( (array) $args['attrs'] as $name => $value ) {
			$name = strtolower( preg_replace( '/[^a-zA-Z0-9_:-]/', '', (string) $name ) );
			if ( '' === $name || 'class' === $name || 0 === strpos( $name, 'on' ) ) {
				continue;
			}
			$attributes .= true === $value ? ' ' . $name : ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
		}

		$action = '';
		$link   = (array) $args['action'];
		if ( ! empty( $link['label'] ) && ! empty( $link['url'] ) ) {
			$action = ' <a class="clanbite-empty__action" href="' . esc_url( (string) $link['url'] ) . '">' . esc_html( (string) $link['label'] ) . '</a>';
		}
		$html = '<' . $tag . $attributes . '>' . esc_html( $message ) . $action . '</' . $tag . '>';

		/**
		 * Filters the markup of an empty-list message.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $html    Escaped markup.
		 * @param string               $message What it says (after the text filters).
		 * @param array<string, mixed> $args    `context`, `tag`, `class`, `attrs`, `action`.
		 */
		return (string) apply_filters( 'clanbite_empty_state_html', $html, $message, $args );
	}
}
