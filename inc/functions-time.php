<?php
/**
 * Shared time wording for Clanbite and its extensions.
 *
 * Every date or time Clanbite shows (a match, an event, a post, "Joined 2 weeks ago", an order, an award) goes through
 * {@see clanbite_format_time()} (text) or {@see clanbite_render_time()} (a `<time>` element), so the site's date and time format,
 * its timezone and the relative wording are decided in one place and one filter, `clanbite_time_text`, changes them all.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * A timestamp as relative wording ("5 minutes ago"), the same everywhere Clanbite shows one.
 *
 * Feeds, forums and notifications call this instead of formatting their own, so a site (or a translation) changes the wording in one
 * place with the `clanbite_human_time_ago` filter.
 *
 * @since 1.6.3
 *
 * @param int      $timestamp Unix timestamp of the moment.
 * @param int|null $now       Unix timestamp to measure from. Default: now (`time()`). Pass `current_time( 'timestamp' )` when
 *                            `$timestamp` was built from a site-local date.
 * @return string Text such as "5 minutes ago".
 */
function clanbite_human_time_ago( int $timestamp, ?int $now = null ): string {
	$now = null === $now ? time() : $now;
	/* translators: %s: Human-readable time span, e.g. "5 minutes". */
	$text = sprintf( __( '%s ago', 'clanbite' ), human_time_diff( $timestamp, $now ) );

	/**
	 * Filters relative time wording shown by Clanbite and its extensions.
	 *
	 * @since 1.6.3
	 *
	 * @param string $text      Relative text such as "5 minutes ago".
	 * @param int    $timestamp Unix timestamp of the moment.
	 * @param int    $now       Unix timestamp it was measured from.
	 */
	return (string) apply_filters( 'clanbite_human_time_ago', $text, $timestamp, $now );
}

if ( ! function_exists( 'clanbite_time_to_timestamp' ) ) {
	/**
	 * A moment as a Unix timestamp.
	 *
	 * @since 1.15.0
	 *
	 * @param \DateTimeInterface|int|string|null $when A timestamp, a date object, or a date string. A string with no zone is read in the
	 *                                                site's timezone, or as UTC when `$gmt` is true (a `*_gmt` database column).
	 * @param bool                               $gmt  Whether a zone-less string is UTC.
	 * @return int The timestamp, or 0 when it is not a date.
	 */
	function clanbite_time_to_timestamp( $when, bool $gmt = false ): int {
		if ( $when instanceof \DateTimeInterface ) {
			return $when->getTimestamp();
		}
		if ( is_int( $when ) || ( is_string( $when ) && ctype_digit( $when ) ) ) {
			return (int) $when;
		}
		if ( ! is_string( $when ) || '' === trim( $when ) || 0 === strpos( $when, '0000-00-00' ) ) {
			return 0;
		}
		try {
			return ( new \DateTimeImmutable( $when, $gmt ? new \DateTimeZone( 'UTC' ) : wp_timezone() ) )->getTimestamp();
		} catch ( \Exception $e ) {
			return 0;
		}
	}
}

if ( ! function_exists( 'clanbite_format_time' ) ) {
	/**
	 * A moment as text, in the site's timezone and its date and time format.
	 *
	 * The text is plain: escape it where it is printed. Filters: `clanbite_time_text` and `clanbite_time_text_{context}`.
	 *
	 * @since 1.15.0
	 *
	 * @param \DateTimeInterface|int|string|null $when The moment (see {@see clanbite_time_to_timestamp()}).
	 * @param array<string, mixed>               $args {
	 *     Optional.
	 *
	 *     @type string $type    `datetime` (default), `date`, `time`, `relative` ("5 minutes ago", "in 2 hours"), `duration` ("5 minutes")
	 *                           or `custom` (uses `format`).
	 *     @type string $format  A PHP date format, for `custom`.
	 *     @type string $context Where it is shown, for filters (`feed`, `match`, `notification`…).
	 *     @type bool   $gmt     Whether a zone-less date string is UTC.
	 *     @type int    $now     Unix timestamp to measure `relative` and `duration` from. Default: now.
	 * }
	 * @return string The text, or an empty string when `$when` is not a date.
	 */
	function clanbite_format_time( $when, array $args = array() ): string {
		$args = array_merge(
			array(
				'type'    => 'datetime',
				'format'  => '',
				'context' => '',
				'gmt'     => false,
				'now'     => 0,
			),
			$args
		);
		$ts   = clanbite_time_to_timestamp( $when, (bool) $args['gmt'] );
		if ( $ts <= 0 ) {
			return '';
		}
		$now  = (int) $args['now'] > 0 ? (int) $args['now'] : time();
		$type = (string) $args['type'];

		switch ( $type ) {
			case 'relative':
				$text = $ts > $now
					/* translators: %s: Human-readable time span, e.g. "2 hours". */
					? sprintf( __( 'in %s', 'clanbite' ), human_time_diff( $now, $ts ) )
					: clanbite_human_time_ago( $ts, $now );
				break;
			case 'duration':
				$text = human_time_diff( min( $ts, $now ), max( $ts, $now ) );
				break;
			case 'date':
				$text = wp_date( (string) get_option( 'date_format' ), $ts );
				break;
			case 'time':
				$text = wp_date( (string) get_option( 'time_format' ), $ts );
				break;
			case 'custom':
				$text = wp_date( (string) $args['format'], $ts );
				break;
			default:
				$text = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts );
		}
		$text = (string) $text;

		/**
		 * Filters a date or time as Clanbite shows it, everywhere.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $text The text.
		 * @param int                  $ts   Unix timestamp of the moment.
		 * @param array<string, mixed> $args `type`, `format`, `context`, `gmt`, `now`.
		 */
		$text = (string) apply_filters( 'clanbite_time_text', $text, $ts, $args );

		$context = sanitize_key( (string) $args['context'] );
		if ( '' !== $context ) {
			/**
			 * Filters a date or time in one place. The dynamic part is the context.
			 *
			 * @since 1.15.0
			 *
			 * @param string               $text The text.
			 * @param int                  $ts   Unix timestamp of the moment.
			 * @param array<string, mixed> $args `type`, `format`, `context`, `gmt`, `now`.
			 */
			$text = (string) apply_filters( "clanbite_time_text_{$context}", $text, $ts, $args );
		}

		return $text;
	}
}

if ( ! function_exists( 'clanbite_render_time' ) ) {
	/**
	 * A moment as a `<time>` element: the text for people and the exact moment for machines, with the full date as a tooltip when the
	 * text is relative.
	 *
	 * @since 1.15.0
	 *
	 * @param \DateTimeInterface|int|string|null $when The moment.
	 * @param array<string, mixed>               $args Everything {@see clanbite_format_time()} takes, and `class` (extra CSS classes).
	 * @return string Escaped HTML, empty when `$when` is not a date.
	 */
	function clanbite_render_time( $when, array $args = array() ): string {
		$ts   = clanbite_time_to_timestamp( $when, ! empty( $args['gmt'] ) );
		$text = clanbite_format_time( $ts, $args );
		if ( $ts <= 0 || '' === $text ) {
			return '';
		}
		$relative = in_array( (string) ( $args['type'] ?? '' ), array( 'relative', 'duration' ), true );
		$classes  = array( 'clanbite-time' );
		$context  = sanitize_key( (string) ( $args['context'] ?? '' ) );
		if ( '' !== $context ) {
			$classes[] = 'is-' . $context;
		}
		foreach ( preg_split( '/\s+/', trim( (string) ( $args['class'] ?? '' ) ) ) ?: array() as $extra ) { // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- preg_split returns false on failure.
			if ( '' !== $extra ) {
				$classes[] = sanitize_html_class( $extra );
			}
		}

		$html = '<time class="' . esc_attr( implode( ' ', $classes ) ) . '" datetime="' . esc_attr( gmdate( 'c', $ts ) ) . '"'
			. ( $relative ? ' title="' . esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) ) . '"' : '' )
			. '>' . esc_html( $text ) . '</time>';

		/**
		 * Filters a `<time>` element Clanbite prints.
		 *
		 * @since 1.15.0
		 *
		 * @param string               $html Escaped markup.
		 * @param int                  $ts   Unix timestamp of the moment.
		 * @param array<string, mixed> $args Arguments.
		 */
		return (string) apply_filters( 'clanbite_time_html', $html, $ts, $args );
	}
}

if ( ! function_exists( 'clanbite_enqueue_time' ) ) {
	/**
	 * Load the browser side of the time component (`window.clanbite.time.format()`). Call it from a block or screen whose script draws dates.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	function clanbite_enqueue_time(): void {
		wp_enqueue_script( 'clanbite-time' );
	}
}

if ( ! function_exists( 'clanbite_enqueue_confirm' ) ) {
	/**
	 * Load the shared confirmation dialog (`window.clanbite.confirm()`). Call it from a block or screen whose script asks before a
	 * destructive action.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	function clanbite_enqueue_confirm(): void {
		wp_enqueue_script( 'clanbite-confirm' );
		wp_enqueue_style( 'clanbite-confirm' );
	}
}
