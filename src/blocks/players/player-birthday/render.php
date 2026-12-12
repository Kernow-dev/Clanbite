<?php
/**
 * Renders the player's birthday date, age or countdown, as far as their privacy settings allow.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$user_id = (int) clanbite_player_blocks_resolve_subject_user_id( $block );

if ( $user_id < 1 ) {
	$wrapper = get_block_wrapper_attributes(
		array(
			'class' => 'clanbite-player-birthday clanbite-player-birthday--placeholder',
		),
		$block
	);
	echo wp_kses( '<div ' . $wrapper . '><p class="clanbite-player-birthday__text">' . esc_html__( 'Player birthday', 'clanbite' ) . '</p></div>', clanbite_block_fragment_allowed_html() );
	return;
}

$display = sanitize_key( (string) ( $attributes['display'] ?? 'date' ) );
if ( ! in_array( $display, array( 'date', 'age', 'date_age', 'countdown' ), true ) ) {
	$display = 'date';
}

$data  = clanbite_players_get_birthday_data( $user_id );
$value = '';

if ( null !== $data ) {
	$with_year    = $data['show_year'] && empty( $attributes['hideYear'] );
	$date_text    = clanbite_players_format_date( $data['date'], clanbite_block_date_format( $attributes ), $with_year );
	$age_template = trim( wp_strip_all_tags( (string) ( $attributes['ageTemplate'] ?? '' ) ) );
	$today_text   = trim( wp_strip_all_tags( (string) ( $attributes['todayText'] ?? '' ) ) );
	$today_text   = '' !== $today_text ? $today_text : __( 'Birthday today! 🎉', 'clanbite' );
	$date_html    = '<time class="clanbite-player-birthday__date" datetime="' . esc_attr( $data['date']->format( $with_year ? 'Y-m-d' : 'm-d' ) ) . '">' . esc_html( $date_text ) . '</time>';
	$age_html     = '';

	if ( null !== $data['age'] ) {
		if ( '' === $age_template ) {
			/* translators: %s: age in years. */
			$age_template = 'date_age' === $display ? __( '(age %s)', 'clanbite' ) : '%s';
		}
		$age_html = '<span class="clanbite-player-birthday__age">' . esc_html( str_replace( '%s', clanbite_format_number( $data['age'] ), $age_template ) ) . '</span>';
	}

	switch ( $display ) {
		case 'age':
			$value = $age_html;
			break;
		case 'date_age':
			$value = 'before' === ( $attributes['agePosition'] ?? 'after' )
				? trim( $age_html . ' ' . $date_html )
				: trim( $date_html . ' ' . $age_html );
			break;
		case 'countdown':
			if ( $data['is_today'] ) {
				$value = esc_html( $today_text );
			} elseif ( 1 === $data['days_until'] ) {
				$value = esc_html__( 'Birthday tomorrow', 'clanbite' );
			} else {
				$value = esc_html(
					sprintf(
						/* translators: %s: number of days. */
						_n( 'Birthday in %s day', 'Birthday in %s days', $data['days_until'], 'clanbite' ),
						clanbite_format_number( $data['days_until'] )
					)
				);
			}
			break;
		default:
			$value = $date_html;
	}

	if ( '' !== $value && 'countdown' !== $display && $data['is_today'] && ! empty( $attributes['celebrate'] ) ) {
		$value .= ' <span class="clanbite-player-birthday__today">' . esc_html( $today_text ) . '</span>';
	}
}

$inner = clanbite_block_affix_html( $attributes, $value, 'clanbite-player-birthday' );
if ( '' === $inner ) {
	return;
}

if ( '' !== $value && ! empty( $attributes['showIcon'] ) ) {
	$inner = '<span class="clanbite-player-birthday__icon" aria-hidden="true">🎂</span> ' . $inner;
}

$align = sanitize_key( (string) ( $attributes['textAlign'] ?? '' ) );
$class = array( 'clanbite-player-birthday__text' );
if ( in_array( $align, array( 'left', 'center', 'right', 'justify' ), true ) ) {
	$class[] = 'has-text-align-' . $align;
}

$wrapper_attributes = get_block_wrapper_attributes(
	array( 'class' => null !== $data && $data['is_today'] ? 'is-birthday-today' : '' ),
	$block
);

$allowed         = clanbite_block_fragment_allowed_html();
$allowed['time'] = array(
	'class'    => true,
	'datetime' => true,
);

echo wp_kses(
	sprintf( '<div %1$s><p class="%2$s">%3$s</p></div>', $wrapper_attributes, esc_attr( implode( ' ', $class ) ), $inner ),
	$allowed
);
