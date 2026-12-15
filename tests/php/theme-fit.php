<?php
/**
 * Clanbite takes its colours and rounding from the active block theme's own resolved styles, and prints nothing unsafe.
 *
 * Run: php tests/php/theme-fit.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

use Kernowdev\Clanbite\Theme_Fit;

$ok = static fn( ...$a ) => $t->ok( ...$a );

// A monochrome light theme (like Twenty Twenty-Five): black buttons, a gentle radius.
$mono = Theme_Fit::tokens( array(
	'color'    => array( 'background' => '#ffffff', 'text' => '#111111' ),
	'elements' => array( 'button' => array( 'color' => array( 'background' => '#111111', 'text' => '#ffffff' ), 'border' => array( 'radius' => '0.33rem' ) ) ),
) );
$ok( 'a theme\'s page and text colours become the surface and its text', '#ffffff' === $mono['--clanbite-surface'] && '#111111' === $mono['--clanbite-on-surface'] );
$ok( 'its button colour is the accent, with its button text on it', '#111111' === $mono['--clanbite-accent'] && '#ffffff' === $mono['--clanbite-on-accent'] );
$ok( 'its button rounding sets the corner radii (0.33rem is 5.28px)', '5.28px' === $mono['--clanbite-radius'] && '5.28px' === $mono['--clanbite-radius-medium'] && '2.64px' === $mono['--clanbite-radius-small'] && '7.92px' === $mono['--clanbite-radius-large'] && '5.28px' === $mono['--clanbite-button-radius'], wp_json_encode( $mono ) );

// A dark theme with sharp corners (like clanbite.com's).
$dark = Theme_Fit::tokens( array(
	'color'    => array( 'background' => '#0a0e0f', 'text' => '#e8fbfb' ),
	'elements' => array( 'button' => array( 'color' => array( 'background' => '#a4ff1f', 'text' => '#0a0e0f' ), 'border' => array( 'radius' => '3px' ) ) ),
) );
$ok( 'a dark theme gives a dark surface and light text', '#0a0e0f' === $dark['--clanbite-surface'] && '#e8fbfb' === $dark['--clanbite-on-surface'] );
$ok( 'a sharp theme gets sharp cards', '3px' === $dark['--clanbite-radius-medium'] && '4.5px' === $dark['--clanbite-radius-large'] );

// A pill-button theme must not turn cards into pills.
$pill = Theme_Fit::tokens( array( 'elements' => array( 'button' => array( 'border' => array( 'radius' => '9999px' ) ) ) ) );
$ok( 'a pill-shaped theme is capped for cards and fields, but its buttons stay pills', '12px' === $pill['--clanbite-radius-medium'] && '18px' === $pill['--clanbite-radius-large'] && '6px' === $pill['--clanbite-radius-small'] && '9999px' === $pill['--clanbite-button-radius'], wp_json_encode( $pill ) );

// A theme that rounds only its Button block (like Twenty Twenty-Five) is read from the block, not the empty element.
$block_only = Theme_Fit::tokens( array( 'elements' => array( 'button' => array( 'color' => array( 'background' => '#111111' ) ) ), 'blocks' => array( 'core/button' => array( 'border' => array( 'radius' => '9999px' ) ) ) ) );
$ok( 'a theme that rounds only its Button block still gives pill buttons and soft cards', '9999px' === $block_only['--clanbite-button-radius'] && '12px' === $block_only['--clanbite-radius-medium'], wp_json_encode( $block_only ) );
$both = Theme_Fit::tokens( array( 'elements' => array( 'button' => array( 'border' => array( 'radius' => '2px' ) ) ), 'blocks' => array( 'core/button' => array( 'border' => array( 'radius' => '10px' ) ) ) ) );
$ok( 'when both are set the Button block wins', '10px' === $both['--clanbite-button-radius'], wp_json_encode( $both ) );
$flat = Theme_Fit::tokens( array( 'elements' => array( 'button' => array( 'border' => array( 'radius' => '0' ) ) ) ) );
$ok( 'a square theme gets square corners, buttons included', '0px' === $flat['--clanbite-radius-medium'] && '0px' === $flat['--clanbite-radius-large'] && '0px' === $flat['--clanbite-button-radius'], wp_json_encode( $flat ) );

// A block theme that says nothing about its buttons (like Twenty Twenty-Five) gets WordPress's own Button block shape, a pill.
$silent = Theme_Fit::build( array( 'color' => array( 'background' => '#ffffff', 'text' => '#111111' ) ) );
$ok( 'a theme silent on button shape gets pill buttons and soft cards', false !== strpos( $silent, '--clanbite-button-radius:9999px' ) && false !== strpos( $silent, '--clanbite-radius-medium:12px' ), $silent );
add_filter( 'clanbite_theme_fit_default_button_radius', $d = static fn() => '0' );
$sq = Theme_Fit::build( array() );
$ok( 'and that default can be changed', false !== strpos( $sq, '--clanbite-button-radius:0px' ), $sq );
remove_filter( 'clanbite_theme_fit_default_button_radius', $d );
$declared = Theme_Fit::build( array( 'elements' => array( 'button' => array( 'border' => array( 'radius' => '0' ) ) ) ) );
$ok( 'a theme that says square stays square (the default is only for silence)', false !== strpos( $declared, '--clanbite-button-radius:0px' ) && false === strpos( $declared, '9999px' ), $declared );

// The Button block's typography (like ipsum's: its own font, a small size, weight 600).
$type = Theme_Fit::tokens( array( 'blocks' => array( 'core/button' => array( 'typography' => array( 'fontFamily' => 'Manrope, sans-serif', 'fontSize' => '0.875rem', 'fontWeight' => '600', 'letterSpacing' => '0.02em', 'textTransform' => 'Uppercase' ) ) ) ) );
$ok( 'a theme\'s Button block typography becomes Clanbite\'s button typography', 'Manrope, sans-serif' === $type['--clanbite-button-font-family'] && '0.875rem' === $type['--clanbite-button-font-size'] && '600' === $type['--clanbite-button-font-weight'] && '0.02em' === $type['--clanbite-button-letter-spacing'] && 'uppercase' === $type['--clanbite-button-text-transform'], wp_json_encode( $type ) );
$el_type = Theme_Fit::tokens( array( 'elements' => array( 'button' => array( 'typography' => array( 'fontWeight' => '700' ) ) ), 'blocks' => array( 'core/button' => array( 'typography' => array( 'fontSize' => '1rem' ) ) ) ) );
$ok( 'each property falls back to the button element on its own', '700' === $el_type['--clanbite-button-font-weight'] && '1rem' === $el_type['--clanbite-button-font-size'], wp_json_encode( $el_type ) );
$fluid = Theme_Fit::font_size( 'clamp(0.875rem, 0.8rem + 0.4vw, 1rem)' );
$ok( 'a fluid font size is kept, as is a plain one', 'clamp(0.875rem, 0.8rem + 0.4vw, 1rem)' === $fluid && '14px' === Theme_Fit::font_size( '14px' ) );
$bad_type = array( Theme_Fit::font_family( 'Arial; } body{x' ), Theme_Fit::font_family( 'url(x)' ), Theme_Fit::font_size( 'calc(url(x))' ), Theme_Fit::font_size( '1rem; x' ), Theme_Fit::font_size( 'var(--x)' ), Theme_Fit::font_weight( '600; x' ), Theme_Fit::font_weight( '650' ), Theme_Fit::letter_spacing( '1px;x' ), Theme_Fit::text_transform( 'uppercase; x' ) );
$ok( 'unsafe or unusual type values are all refused', array() === array_filter( $bad_type ), wp_json_encode( $bad_type ) );

// The rule that applies the button look is printed for the properties a theme defined, and only those.
$typed = Theme_Fit::build( array( 'blocks' => array( 'core/button' => array( 'typography' => array( 'fontFamily' => 'Manrope, sans-serif', 'fontWeight' => '600', 'fontSize' => '0.875rem' ), 'border' => array( 'radius' => '10px' ) ) ) ) );
$ok( 'a theme\'s button type and shape are applied to Clanbite buttons with a rule that beats WordPress\'s defaults', false !== strpos( $typed, ':root .wp-element-button.clanbite-button' ) && false !== strpos( $typed, 'font-family:var(--clanbite-button-font-family)' ) && false !== strpos( $typed, 'font-weight:var(--clanbite-button-font-weight)' ) && false !== strpos( $typed, 'border-radius:var(--clanbite-button-radius)' ), $typed );
$ok( 'the size skips small buttons', false !== strpos( $typed, ':not(.clanbite-button--small)' ) && false !== strpos( $typed, 'font-size:var(--clanbite-button-font-size)' ) );
$ok( 'a property the theme did not define is not forced', false === strpos( $typed, 'letter-spacing' ) && false === strpos( $typed, 'text-transform' ), $typed );
$colour = Theme_Fit::build( array( 'blocks' => array( 'core/button' => array( 'color' => array( 'background' => '#3e06e0', 'text' => '#ffffff' ) ) ) ) );
$ok( 'a theme\'s button colour reaches the primary buttons, with a hover state', false !== strpos( $colour, '--clanbite-accent:#3e06e0' ) && false !== strpos( $colour, 'clanbite-button--primary' ) && false !== strpos( $colour, 'background-color:var(--clanbite-accent)' ) && false !== strpos( $colour, ':hover' ), $colour );
$ok( 'and only the primary ones (outlined, plain and danger keep their own look)', false === strpos( $colour, 'clanbite-button--ghost' ) && false === strpos( $colour, 'clanbite-button--plain' ) && false === strpos( $colour, 'clanbite-button--danger' ) );
$no_colour = Theme_Fit::build( array( 'elements' => array( 'button' => array( 'border' => array( 'radius' => '4px' ) ) ) ) );
$ok( 'a theme with no button colour gets no colour rule', false === strpos( $no_colour, 'background-color:var(--clanbite-accent)' ), $no_colour );
$none = Theme_Fit::build( array( 'color' => array( 'background' => '#fff' ) ) );
$ok( 'with no button type or shape from the theme, only the default shape is set', false === strpos( $none, 'font-family' ) && false === strpos( $none, 'font-weight' ), $none );

// What a theme does not say is left to the shared stylesheet.
$ok( 'nothing is invented when the theme says nothing', array() === Theme_Fit::tokens( array() ) );
$grad = Theme_Fit::tokens( array( 'color' => array( 'background' => 'linear-gradient(red, blue)' ), 'elements' => array( 'button' => array( 'color' => array( 'background' => 'var(--wp--preset--color--x)' ) ) ) ) );
$ok( 'a gradient or an unresolved variable is not used as a colour', array() === $grad, wp_json_encode( $grad ) );

// Nothing unsafe is ever printed.
$bad = array( 'red;} body{display:none', 'url(javascript:alert(1))', 'expression(alert(1))', '#12', '#gggggg', 'rgb(1,2,3);x', 'inherit', 'currentColor', 'transparent', "red\n}", 'rgb(0 0 0 / 50%)x' );
$leaks = array_filter( $bad, static fn( $v ) => '' !== Theme_Fit::color( $v ) );
$ok( 'script, breaking-out and keyword values are all refused as colours', array() === $leaks, implode( ' | ', $leaks ) );
$ok( 'real colours are kept', '#abc' === Theme_Fit::color( '#ABC' ) && 'rgb(10, 20, 30)' === Theme_Fit::color( 'rgb(10, 20, 30)' ) && 'rgb(10 20 30 / 50%)' === Theme_Fit::color( 'rgb(10 20 30 / 50%)' ) && 'hsl(210, 40%, 20%)' === Theme_Fit::color( 'hsl(210, 40%, 20%)' ) && 'red' === Theme_Fit::color( 'Red' ) );
$ok( 'radii: only plain lengths', null === Theme_Fit::radius_px( '50%' ) && null === Theme_Fit::radius_px( 'var(--x)' ) && null === Theme_Fit::radius_px( '4px 8px' ) && null === Theme_Fit::radius_px( '-2px' ) && 8.0 === Theme_Fit::radius_px( '0.5rem' ) && 4.0 === Theme_Fit::radius_px( 4 ) );

// On this site's real theme.
if ( wp_is_block_theme() ) {
	$css = Theme_Fit::css();
	$ok( 'the active block theme produces a :root rule of Clanbite tokens', 0 === strpos( $css, ':root{--clanbite-' ) && false === strpos( $css, '<' ), $css );
	$f = static fn( $tokens ) => array( '--clanbite-accent' => '#e11d48', 'bad name' => 'x', '--clanbite-radius' => '' );
	add_filter( 'clanbite_theme_fit_tokens', $f );
	$filtered = Theme_Fit::build();
$ok( 'the filter can change what is printed (a bad name or an empty value is dropped)', 0 === strpos( $filtered, ':root{--clanbite-accent:#e11d48}' ) && false === strpos( $filtered, 'bad name' ) && false === strpos( $filtered, '--clanbite-radius:' ), $filtered );
	remove_filter( 'clanbite_theme_fit_tokens', $f );
	add_filter( 'clanbite_theme_fit_enabled', '__return_false' );
	$ok( 'and the whole thing can be switched off', '' === Theme_Fit::build() );
	remove_filter( 'clanbite_theme_fit_enabled', '__return_false' );
} else {
	echo "SKIP real-theme check: the active theme is not a block theme\n";
}

exit( $t->finish() );
