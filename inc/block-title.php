<?php
/**
 * An optional title for blocks that show a section of content.
 *
 * Set on the block (`heading`, `headingLevel`), the title is printed above it only when the block has something to show, so a
 * page never keeps a title over nothing. A core Heading block remains the other choice. One implementation serves every
 * plugin: **blocks must not print their own optional title**. A block joins with `"supports": { "clanbiteTitle": true }` in
 * its `block.json`, or by name on the `clanbite_titled_blocks` filter. It must be rendered on the server.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Names of Clanbite blocks that offer a title.
 *
 * @since 1.10.0
 *
 * @return string[]
 */
function clanbite_titled_blocks(): array {
	$blocks = array(
		'clanbite/event-calendar',
		'clanbite/event-countdown',
		'clanbite/event-list',
		'clanbite/group-list',
		'clanbite/league-table',
		'clanbite/match-card',
		'clanbite/match-countdown',
		'clanbite/match-list',
		'clanbite/match-results',
		'clanbite/player-list',
		'clanbite/player-social-links',
		'clanbite/profile-completion',
		'clanbite/team-list',
		'clanbite-social/latest-media',
		'clanbite-social/social-feed',
		'clanbite-forums/forum-statistics',
		'clanbite-forums/my-activity',
		'clanbite-forums/recent-topics',
		'clanbite-forums/whos-online',
		'clanbite-points/earning-rules',
		'clanbite-points/points-balance',
		'clanbite-points/points-history',
		'clanbite-ranks/player-rank',
		'clanbite-ranks/rank-ladder',
		'clanbite-ranks/rank-progress',
		'clanbite-shop/best-sellers',
		'clanbite-shop/featured-product',
		'clanbite-shop/pricing-table',
		'clanbite-shop/product-grid',
		'clanbite-shop/product-reviews',
		'clanbite-shop/shop-categories',
		'clanbite-support-desk/article-list',
		'clanbite-support-desk/popular-articles',
	);

	/**
	 * Filters which blocks offer a title.
	 *
	 * Runs while blocks register, so add to it before `init`.
	 *
	 * @since 1.10.0
	 *
	 * @param string[] $blocks Block names.
	 */
	return array_values( array_unique( (array) apply_filters( 'clanbite_titled_blocks', $blocks ) ) );
}

/**
 * Give those blocks the two title attributes, so saved values and editor previews are accepted.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $args Block type arguments.
 * @param string               $name Block name.
 * @return array<string, mixed>
 */
function clanbite_block_title_attributes( $args, $name ) {
	if ( empty( $args['supports']['clanbiteTitle'] ) && ! in_array( $name, clanbite_titled_blocks(), true ) ) {
		return $args;
	}
	$args['supports']                   = (array) ( $args['supports'] ?? array() );
	$args['supports']['clanbiteTitle']  = true;
	$args['attributes']                 = (array) ( $args['attributes'] ?? array() );
	$args['attributes']['heading']      = array(
		'type'    => 'string',
		'default' => '',
	);
	$args['attributes']['headingLevel'] = array(
		'type'    => 'number',
		'default' => 3,
	);

	return $args;
}
add_filter( 'register_block_type_args', 'clanbite_block_title_attributes', 20, 2 );

/**
 * Whether a block's output shows anything.
 *
 * Empty wrappers, scripts, styles, templates, closed dialogs, screen reader text and anything hidden do not count. Text and
 * visibility that the Interactivity API sets are taken into account.
 *
 * @since 1.10.0
 *
 * @param string $html Block output.
 * @return bool
 */
function clanbite_block_output_has_content( string $html ): bool {
	// WordPress fills interactive blocks in after the block filters, so work on a filled-in copy.
	$filled = str_contains( $html, 'data-wp-' ) ? wp_interactivity_process_directives( $html ) : $html;
	$shows  = clanbite_html_shows_something( $filled );

	/**
	 * Filters whether a block's output counts as showing something, which decides whether its title is printed.
	 *
	 * @since 1.10.0
	 *
	 * @param bool   $shows Whether there is something to show.
	 * @param string $html  Block output.
	 */
	return (bool) apply_filters( 'clanbite_block_output_has_content', $shows, $html );
}

/**
 * Whether markup has visible text, a picture or a control.
 *
 * @since 1.10.0
 *
 * @param string $html Markup.
 * @return bool
 */
function clanbite_html_shows_something( string $html ): bool {
	$void   = array( 'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'SOURCE', 'TRACK', 'WBR' );
	$counts = array( 'AUDIO', 'BUTTON', 'CANVAS', 'EMBED', 'HR', 'IFRAME', 'IMG', 'INPUT', 'METER', 'PROGRESS', 'SELECT', 'SVG', 'TEXTAREA', 'VIDEO' );
	// Open elements, each with whether it (or an ancestor) is out of sight.
	$open   = array();
	$tokens = new \WP_HTML_Tag_Processor( $html );

	while ( $tokens->next_token() ) {
		$unseen = array() !== $open && $open[ count( $open ) - 1 ][1];

		if ( '#text' === $tokens->get_token_type() ) {
			if ( ! $unseen && '' !== trim( str_replace( "\xc2\xa0", '', $tokens->get_modifiable_text() ) ) ) {
				return true;
			}
			continue;
		}
		if ( '#tag' !== $tokens->get_token_type() ) {
			continue;
		}

		$tag = (string) $tokens->get_tag();
		if ( $tokens->is_tag_closer() ) {
			for ( $at = count( $open ) - 1; $at >= 0; $at-- ) {
				if ( $open[ $at ][0] === $tag ) {
					array_splice( $open, $at );
					break;
				}
			}
			continue;
		}
		// Their contents are read as part of the tag itself.
		if ( in_array( $tag, array( 'SCRIPT', 'STYLE', 'TITLE' ), true ) ) {
			continue;
		}

		$unseen = $unseen
			|| 'TEMPLATE' === $tag
			|| null !== $tokens->get_attribute( 'hidden' )
			|| ( 'DIALOG' === $tag && null === $tokens->get_attribute( 'open' ) )
			|| true === $tokens->has_class( 'screen-reader-text' );

		if ( ! $unseen && in_array( $tag, $counts, true ) && ! ( 'INPUT' === $tag && 'hidden' === strtolower( (string) $tokens->get_attribute( 'type' ) ) ) ) {
			return true;
		}
		if ( ! in_array( $tag, $void, true ) && ! $tokens->has_self_closing_flag() ) {
			$open[] = array( $tag, $unseen );
		}
	}

	return false;
}

/**
 * Put a block's title above it, when it has one and there is something to show.
 *
 * @since 1.10.0
 *
 * @param string               $content Block output.
 * @param array<string, mixed> $block   Parsed block.
 * @return string
 */
function clanbite_render_block_title( $content, $block ) {
	$attributes = (array) ( $block['attrs'] ?? array() );
	$title      = isset( $attributes['heading'] ) && is_string( $attributes['heading'] ) ? trim( wp_strip_all_tags( $attributes['heading'] ) ) : '';
	if ( '' === $title ) {
		return $content;
	}
	$type = \WP_Block_Type_Registry::get_instance()->get_registered( (string) ( $block['blockName'] ?? '' ) );
	if ( ! $type || empty( $type->supports['clanbiteTitle'] ) || ! clanbite_block_output_has_content( (string) $content ) ) {
		return $content;
	}

	$level = min( 6, max( 2, (int) ( $attributes['headingLevel'] ?? 3 ) ) );
	$class = 'clanbite-titled-block';
	// The group takes the block's width, so a wide block stays wide.
	$align = (string) ( $attributes['align'] ?? '' );
	if ( in_array( $align, array( 'wide', 'full' ), true ) ) {
		$class .= ' align' . $align;
	}
	wp_enqueue_style( 'clanbite-block-title' );

	$html = sprintf(
		'<div class="%1$s"><h%2$d class="wp-block-heading clanbite-block-title">%3$s</h%2$d>%4$s</div>',
		esc_attr( $class ),
		$level,
		esc_html( $title ),
		$content
	);

	/**
	 * Filters a block with its title.
	 *
	 * @since 1.10.0
	 *
	 * @param string               $html    Title and block.
	 * @param string               $content Block output alone.
	 * @param string               $title   Title text.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	return (string) apply_filters( 'clanbite_block_title_html', $html, (string) $content, $title, (array) $block );
}
// Last, so text that WordPress fills in for interactive blocks counts as content.
add_filter( 'render_block', 'clanbite_render_block_title', 1000, 2 );

/**
 * Register the title's spacing.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_register_block_title_style(): void {
	$file = clanbite()->path . 'assets/dist/css/clanbite-block-title.css';
	if ( is_readable( $file ) ) {
		wp_register_style( 'clanbite-block-title', clanbite()->url . 'assets/dist/css/clanbite-block-title.css', array(), \Kernowdev\Clanbite\Main::VERSION );
	}
}
add_action( 'init', 'clanbite_register_block_title_style', 5 );

/**
 * Load the title settings into the block editor.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_enqueue_block_title_editor(): void {
	$asset = clanbite()->path . 'assets/dist/js/clanbite-block-title.asset.php';
	if ( ! is_readable( $asset ) ) {
		return;
	}
	$meta = require $asset;
	wp_enqueue_script(
		'clanbite-block-title-editor',
		clanbite()->url . 'assets/dist/js/clanbite-block-title.js',
		array_values( array_unique( array_merge( (array) $meta['dependencies'], array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ) ) ) ),
		(string) $meta['version'],
		true
	);
	wp_add_inline_script( 'clanbite-block-title-editor', 'window.clanbiteTitledBlocks = ' . wp_json_encode( clanbite_titled_blocks() ) . ';', 'before' );
	wp_enqueue_style( 'clanbite-block-title' );
}
add_action( 'enqueue_block_editor_assets', 'clanbite_enqueue_block_title_editor', 1 );
