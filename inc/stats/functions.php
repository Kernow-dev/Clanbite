<?php
/**
 * Single numbers ("1,204 topics", "68% win rate"): the registry and renderer behind the Community number block.
 *
 * An extension registers a **stat** and it appears in the block's "Show" menu and, with a `variation`, as its own block in
 * the inserter, with before and after text, wording, layouts and the count-up animation already working.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registry storage.
 *
 * @internal
 *
 * @return array{stats: array<string, array<string, mixed>>, collected: bool}
 */
function &clanbite_stats_state(): array {
	static $state = array(
		'stats'     => array(),
		'collected' => false,
	);

	return $state;
}

/**
 * Register a number the Community number block can show. Call it on the `clanbite_register_stats` action.
 *
 * @since 1.10.0
 *
 * @param string               $slug Stat slug.
 * @param array<string, mixed> $args {
 *     Definition.
 *
 *     @type string   $label       Name in the editor. Required.
 *     @type string   $description One sentence for the editor.
 *     @type string   $subject     Whose number it is: `none`, `player`, `viewer`, `team` or `group`. Default `none`.
 *     @type callable $value       `( array $context ): int|float|null`. Null means "there is no number", which is not zero.
 *                                 `$context` holds `source` (the slug), `subject_id`, `viewer_id` and `args`. Count only
 *                                 what the viewer may see. Required.
 *     @type callable $noun        `( int $number ): string` the words after the number, singular or plural, for example "Topics".
 *     @type callable $can_view    `( int $subject_id, int $viewer_id, array $args ): bool`. Default: everyone.
 *     @type string   $format      `number` (default), `percent` or `position` (shown as #3).
 *     @type string   $icon        A short character or emoji the block can show.
 *     @type int      $preview     Sample number for the editor when there is none.
 *     @type array    $controls    Extra editor settings, as for {@see clanbite_register_list_source()}.
 *     @type array    $variation   `array( 'title', 'description', 'attributes', 'category' )` to offer the stat as its own block.
 *                                 Give an add-on's own inserter group as `category` (since 1.12.1); default: the block's.
 * }
 * @return bool True when registered.
 */
function clanbite_register_stat( string $slug, array $args ): bool {
	$slug  = sanitize_key( $slug );
	$state = &clanbite_stats_state();
	if ( '' === $slug || isset( $state['stats'][ $slug ] ) || empty( $args['label'] ) || ! isset( $args['value'] ) || ! is_callable( $args['value'] ) ) {
		return false;
	}
	foreach ( array( 'noun', 'can_view' ) as $callback ) {
		if ( isset( $args[ $callback ] ) && ! is_callable( $args[ $callback ] ) ) {
			unset( $args[ $callback ] );
		}
	}
	$subject = (string) ( $args['subject'] ?? 'none' );

	$state['stats'][ $slug ] = array_merge(
		array(
			'description' => '',
			'noun'        => null,
			'can_view'    => null,
			'format'      => 'number',
			'icon'        => '',
			'preview'     => 42,
			'controls'    => array(),
			'variation'   => array(),
		),
		$args,
		array(
			'slug'    => $slug,
			'subject' => in_array( $subject, array( 'none', 'player', 'viewer', 'team', 'group' ), true ) ? $subject : 'none',
		)
	);

	return true;
}

/**
 * All registered stats. Registrations are collected once, from `init` on.
 *
 * @since 1.10.0
 *
 * @return array<string, array<string, mixed>> Definitions keyed by slug.
 */
function clanbite_get_stats(): array {
	$state = &clanbite_stats_state();
	if ( ! $state['collected'] && ( did_action( 'init' ) || doing_action( 'init' ) ) ) {
		$state['collected'] = true;
		/**
		 * Fires once so core and extensions can register numbers with {@see clanbite_register_stat()}.
		 *
		 * @since 1.10.0
		 */
		do_action( 'clanbite_register_stats' );
	}

	return $state['stats'];
}

/**
 * The value of one of a stat's extra settings.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $context Stat context.
 * @param string               $key     Control key.
 * @return string The stored value, or the control's default.
 */
function clanbite_stat_arg( array $context, string $key ): string {
	if ( isset( $context['args'][ $key ] ) && '' !== (string) $context['args'][ $key ] ) {
		return (string) $context['args'][ $key ];
	}
	foreach ( (array) ( clanbite_get_stats()[ $context['source'] ?? '' ]['controls'] ?? array() ) as $control ) {
		if ( ( $control['key'] ?? '' ) === $key ) {
			return (string) ( $control['default'] ?? '' );
		}
	}

	return '';
}

/**
 * A stat's number as the viewer may see it.
 *
 * @since 1.10.0
 *
 * @param string               $slug        Stat slug.
 * @param int                  $subject_id  Whose number; 0 for stats without a subject.
 * @param int|null             $viewer_id   Person looking. Default: the current user.
 * @param array<string, mixed> $stat_args   The stat's extra settings.
 * @return int|float|null Null when there is no such stat or number, or the viewer may not see it.
 */
function clanbite_get_stat_value( string $slug, int $subject_id = 0, ?int $viewer_id = null, array $stat_args = array() ) {
	$stat = clanbite_get_stats()[ $slug ] ?? null;
	if ( null === $stat ) {
		return null;
	}
	$viewer_id = null === $viewer_id ? get_current_user_id() : $viewer_id;

	$allowed = 'none' === $stat['subject'] || $subject_id > 0;
	if ( 'viewer' === $stat['subject'] ) {
		$allowed = $viewer_id > 0 && $viewer_id === $subject_id;
	}
	if ( $allowed && null !== $stat['can_view'] ) {
		$allowed = (bool) call_user_func( $stat['can_view'], $subject_id, $viewer_id, $stat_args );
	}
	if ( ! $allowed ) {
		return null;
	}
	$value = call_user_func(
		$stat['value'],
		array(
			'source'     => $slug,
			'subject_id' => $subject_id,
			'viewer_id'  => $viewer_id,
			'args'       => $stat_args,
		)
	);

	/**
	 * Filters a community number.
	 *
	 * @since 1.10.0
	 *
	 * @param int|float|null       $value      The number; null for none.
	 * @param string               $slug       Stat slug.
	 * @param int                  $subject_id Whose number.
	 * @param int                  $viewer_id  Person looking.
	 * @param array<string, mixed> $stat_args  The stat's extra settings.
	 */
	return apply_filters( 'clanbite_stat_value', $value, $slug, $subject_id, $viewer_id, $stat_args );
}

/**
 * Write a number for display.
 *
 * @since 1.10.0
 *
 * @param float  $number  Number.
 * @param string $format  `number`, `percent` or `position`.
 * @param bool   $compact Shorten thousands and millions (12.4K).
 * @return string
 */
function clanbite_format_stat( float $number, string $format = 'number', bool $compact = false ): string {
	$units = array(
		/* translators: %s: number of millions, shortened. */
		1000000 => __( '%sM', 'clanbite' ),
		/* translators: %s: number of thousands, shortened. */
		1000    => __( '%sK', 'clanbite' ),
	);
	$text  = '';
	if ( $compact && 'number' === $format ) {
		foreach ( $units as $size => $template ) {
			if ( abs( $number ) >= $size ) {
				// Round down, so 999,999 never reads as "1,000K".
				$short = floor( $number / $size * 10 ) / 10;
				$text  = sprintf( $template, clanbite_format_number( $short, array( 'decimals' => floor( $short ) === $short ? 0 : 1 ) ) );
				break;
			}
		}
	}
	if ( '' === $text ) {
		$text = clanbite_format_number( $number );
	}
	if ( 'percent' === $format ) {
		/* translators: %s: a percentage number. */
		return sprintf( __( '%s%%', 'clanbite' ), $text );
	}

	return 'position' === $format ? '#' . $text : $text;
}

/**
 * Tell the block editor which numbers exist.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_stats_editor_data(): void {
	$data = array();
	foreach ( clanbite_get_stats() as $slug => $stat ) {
		$data[ $slug ] = array(
			'label'       => $stat['label'],
			'description' => $stat['description'],
			'subject'     => $stat['subject'],
			'format'      => $stat['format'],
			'icon'        => $stat['icon'],
			'controls'    => array_values( (array) $stat['controls'] ),
			'variation'   => (object) $stat['variation'],
		);
	}
	wp_add_inline_script( 'wp-blocks', 'window.clanbiteStats = ' . wp_json_encode( (object) $data ) . ';', 'before' );
}
add_action( 'enqueue_block_editor_assets', 'clanbite_stats_editor_data' );

/**
 * Load the shared block editor that add-ons use for their settings panels (`window.clanbite.blockFields`).
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_enqueue_block_fields_editor(): void {
	$asset_file = clanbite()->path . 'assets/dist/js/clanbite-block-fields.asset.php';
	$asset      = is_readable( $asset_file ) ? include $asset_file : null;
	if ( is_array( $asset ) ) {
		wp_enqueue_script( 'clanbite-block-fields', clanbite()->url . 'assets/dist/js/clanbite-block-fields.js', $asset['dependencies'], $asset['version'], true );
	}
}
add_action( 'enqueue_block_editor_assets', 'clanbite_enqueue_block_fields_editor' );
