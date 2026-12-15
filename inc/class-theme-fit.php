<?php
/**
 * Fit Clanbite to the active block theme, from the theme's own resolved styles.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the design the active block theme really uses (`theme.json`, the chosen style variation and anything the site owner changed in
 * the Site Editor, all merged by WordPress in `wp_get_global_styles()`) and hands it to Clanbite's shared tokens, so every Clanbite
 * block and add-on looks like part of the theme without anyone configuring anything:
 *
 * - the page's own background and text colours become the surface and its text;
 * - the colour of the theme's buttons (its "action" colour) becomes the accent, with the theme's button text colour on it;
 * - the shape of the theme's buttons (the Button block's, which is what people see as "the theme's button", else the button element's)
 *   is the shape of Clanbite's buttons (`--clanbite-button-radius`, exact), and sets the corners of every field and card
 *   (`--clanbite-radius`, `-small`, `-medium`, `-large`, softened and capped), so a sharp theme gets sharp cards and a soft one gets soft cards.
 *
 * Fonts need nothing: Clanbite never sets its own. Buttons need nothing: they are WordPress's `wp-element-button`, which the theme
 * already styles. Preset *names* are not used, because every theme names them differently.
 *
 * It only runs for block themes. A classic theme keeps the static fallbacks in `clanbite-tokens.css`. A site owner's own
 * `:root { --clanbite-accent: … }` still wins, because it prints after this. Turn it off with the `clanbite_theme_fit_enabled` filter and
 * change any value with `clanbite_theme_fit_tokens`.
 */
final class Theme_Fit {

	/**
	 * The most rounding cards and fields take from the theme's button, so a pill-shaped theme does not turn them into pills (the buttons
	 * themselves keep the theme's exact shape).
	 */
	private const MAX_RADIUS_PX = 12;

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'enqueue_block_assets', array( self::class, 'attach' ), 20 );
	}

	/**
	 * Add the derived tokens after the shared token stylesheet.
	 *
	 * @return void
	 */
	public static function attach(): void {
		if ( ! wp_style_is( 'clanbite-tokens', 'registered' ) ) {
			return;
		}
		$css = self::css();
		if ( '' !== $css ) {
			wp_add_inline_style( 'clanbite-tokens', $css );
		}
	}

	/**
	 * The `:root` rule, or an empty string when the theme is not a block theme, the feature is off or nothing could be read.
	 *
	 * @return string
	 */
	public static function css(): string {
		static $cache = null;
		if ( null === $cache ) {
			$cache = self::build();
		}

		return $cache;
	}

	/**
	 * Work out the `:root` rule now (not cached; {@see self::css()} caches it for the request).
	 *
	 * @param array<string, mixed>|null $styles The theme's merged global styles; null reads the active theme's (the tests pass their own).
	 * @return string
	 */
	public static function build( ?array $styles = null ): string {
		$css = '';

		/**
		 * Filters whether Clanbite takes its colours and rounding from the active block theme.
		 *
		 * @since 1.15.1
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! (bool) apply_filters( 'clanbite_theme_fit_enabled', true ) || ! function_exists( 'wp_get_global_styles' ) || ! wp_is_block_theme() ) {
			return $css;
		}

		$styles = null !== $styles ? $styles : wp_get_global_styles( array(), array( 'transforms' => array( 'resolve-variables' ) ) );
		$styles = is_array( $styles ) ? $styles : array();
		$tokens = self::tokens( $styles );

		// A theme that never says how its buttons are rounded gets WordPress's own Button block shape, which is what its buttons really look like.
		if ( ! isset( $tokens['--clanbite-button-radius'] ) ) {
			/**
			 * Filters the button shape used when a block theme does not declare one (WordPress's own Button block default, a pill).
			 *
			 * @since 1.15.1
			 *
			 * @param string $radius A length in pixels such as `9999px` or `0`.
			 */
			$default = self::radius_px( apply_filters( 'clanbite_theme_fit_default_button_radius', '9999px' ) );
			if ( null !== $default ) {
				$tokens += self::radius_tokens( $default );
			}
		}

		/**
		 * Filters the tokens taken from the theme, before they are printed.
		 *
		 * @since 1.15.1
		 *
		 * @param array<string, string> $tokens CSS custom property => value (every value has been checked as a plain colour or length).
		 * @param array<string, mixed>  $styles The theme's merged global styles.
		 */
		$tokens = (array) apply_filters( 'clanbite_theme_fit_tokens', $tokens, $styles );

		$rules = array();
		foreach ( $tokens as $name => $value ) {
			if ( preg_match( '/^--clanbite-[a-z-]+$/', (string) $name ) && '' !== (string) $value ) {
				$rules[] = $name . ':' . $value;
			}
		}
		if ( array() !== $rules ) {
			$css = ':root{' . implode( ';', $rules ) . '}' . self::button_rule( $tokens );
		}

		return $css;
	}

	/**
	 * A rule that puts the theme's own button look on Clanbite's buttons, for the properties the theme defined and only those.
	 *
	 * WordPress prints its own defaults for every button (`font-family: inherit`, and so on), and those would beat the zero-specificity
	 * defaults in `clanbite-buttons.css`. This rule is one step stronger, so the Button block's typography and shape reach Clanbite's buttons.
	 * A button marked `--small` keeps its smaller size. A property the theme said nothing about is not touched.
	 *
	 * @param array<string, string> $tokens The tokens about to be printed.
	 * @return string
	 */
	private static function button_rule( array $tokens ): string {
		$map  = array(
			'--clanbite-button-font-family'    => 'font-family',
			'--clanbite-button-font-weight'    => 'font-weight',
			'--clanbite-button-letter-spacing' => 'letter-spacing',
			'--clanbite-button-text-transform' => 'text-transform',
			'--clanbite-button-radius'         => 'border-radius',
		);
		$decl = array();
		foreach ( $map as $token => $property ) {
			if ( isset( $tokens[ $token ] ) && '' !== (string) $tokens[ $token ] ) {
				$decl[] = $property . ':var(' . $token . ')';
			}
		}
		$css = '';
		// The action colour reaches the primary buttons only; outlined, plain and danger buttons keep their own look.
		if ( isset( $tokens['--clanbite-accent'] ) ) {
			$css .= ':root .wp-element-button.clanbite-button--primary,:root .clanbite-button--primary>.wp-element-button{background-color:var(--clanbite-accent);color:var(--clanbite-on-accent)}'
				. ':root .wp-element-button.clanbite-button--primary:hover:not(:disabled,[aria-disabled="true"]),:root .clanbite-button--primary>.wp-element-button:hover:not(:disabled,[aria-disabled="true"]){background-color:color-mix(in srgb,var(--clanbite-accent) 85%,#000)}';
		}
		if ( array() !== $decl ) {
			$css .= ':root .wp-element-button.clanbite-button,:root .clanbite-button>.wp-element-button{' . implode( ';', $decl ) . '}';
		}
		if ( isset( $tokens['--clanbite-button-font-size'] ) && '' !== (string) $tokens['--clanbite-button-font-size'] ) {
			$css .= ':root .wp-element-button.clanbite-button:not(.clanbite-button--small),:root .clanbite-button:not(.clanbite-button--small)>.wp-element-button{font-size:var(--clanbite-button-font-size)}';
		}

		return $css;
	}

	/**
	 * Map a theme's global styles to Clanbite tokens. A value that is missing, a gradient, or anything but a plain colour or length is left
	 * out, so the shared stylesheet's own derivation stays in charge of it.
	 *
	 * @param array<string, mixed> $styles Merged global styles (variables resolved).
	 * @return array<string, string>
	 */
	public static function tokens( array $styles ): array {
		$tokens = array();
		$pick   = static function ( array $path ) use ( $styles ) {
			$value = $styles;
			foreach ( $path as $key ) {
				if ( ! is_array( $value ) || ! isset( $value[ $key ] ) ) {
					return null;
				}
				$value = $value[ $key ];
			}

			return $value;
		};

		$surface = self::color( $pick( array( 'color', 'background' ) ) );
		$text    = self::color( $pick( array( 'color', 'text' ) ) );
		if ( '' !== $surface ) {
			$tokens['--clanbite-surface'] = $surface;
		}
		if ( '' !== $text ) {
			$tokens['--clanbite-on-surface'] = $text;
		}

		// The theme's Button block is its button as people see it; the plain button element is the fallback, property by property.
		$button = static function ( array $path ) use ( $pick ) {
			$block = $pick( array_merge( array( 'blocks', 'core/button' ), $path ) );

			return null !== $block && '' !== $block ? $block : $pick( array_merge( array( 'elements', 'button' ), $path ) );
		};

		// Its buttons are its action colour.
		$action = self::color( $button( array( 'color', 'background' ) ) );
		if ( '' === $action ) {
			$action = self::color( $pick( array( 'elements', 'button', 'color', 'background' ) ) );
		}
		if ( '' !== $action ) {
			$tokens['--clanbite-accent'] = $action;
			$on_action                   = self::color( $button( array( 'color', 'text' ) ) );
			if ( '' !== $on_action ) {
				$tokens['--clanbite-on-accent'] = $on_action;
			}
		}

		// How its buttons are set in type.
		$type = array(
			'--clanbite-button-font-family'    => self::font_family( $button( array( 'typography', 'fontFamily' ) ) ),
			'--clanbite-button-font-size'      => self::font_size( $button( array( 'typography', 'fontSize' ) ) ),
			'--clanbite-button-font-weight'    => self::font_weight( $button( array( 'typography', 'fontWeight' ) ) ),
			'--clanbite-button-letter-spacing' => self::letter_spacing( $button( array( 'typography', 'letterSpacing' ) ) ),
			'--clanbite-button-text-transform' => self::text_transform( $button( array( 'typography', 'textTransform' ) ) ),
		);
		foreach ( $type as $name => $value ) {
			if ( '' !== $value ) {
				$tokens[ $name ] = $value;
			}
		}

		$radius = self::radius_px( $pick( array( 'blocks', 'core/button', 'border', 'radius' ) ) );
		$radius = null !== $radius ? $radius : self::radius_px( $pick( array( 'elements', 'button', 'border', 'radius' ) ) );
		if ( null !== $radius ) {
			$tokens += self::radius_tokens( $radius );
		}

		return $tokens;
	}

	/**
	 * The radius tokens for a button radius in pixels: buttons take the theme's exact shape (a pill stays a pill); fields and cards take a
	 * softened, capped version of it.
	 *
	 * @param float $radius The theme's button radius in pixels (a very large value means a pill).
	 * @return array<string, string>
	 */
	public static function radius_tokens( float $radius ): array {
		$r      = min( self::MAX_RADIUS_PX, $radius );
		$format = static fn( float $px ): string => rtrim( rtrim( number_format( $px, 2, '.', '' ), '0' ), '.' ) . 'px';

		return array(
			'--clanbite-button-radius' => $radius >= 100 ? '9999px' : $format( $radius ),
			'--clanbite-radius'        => $format( $r ),
			'--clanbite-radius-small'  => $format( $r / 2 ),
			'--clanbite-radius-medium' => $format( $r ),
			'--clanbite-radius-large'  => $format( min( 20, $r * 1.5 ) ),
		);
	}

	/**
	 * A colour that is safe to print and that CSS can compute with (hex, rgb(), hsl(), or a plain keyword); anything else gives ''.
	 *
	 * @param mixed $value Value from the theme.
	 * @return string
	 */
	public static function color( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value ) ) {
			return strtolower( $value );
		}
		if ( preg_match( '/^(?:rgb|hsl)a?\(\s*[0-9.]+(?:deg)?\s*[, ]\s*[0-9.]+%?\s*[, ]\s*[0-9.]+%?\s*(?:[,\/]\s*[0-9.]+%?\s*)?\)$/i', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^[a-z]{3,20}$/i', $value ) && ! in_array( strtolower( $value ), array( 'inherit', 'initial', 'unset', 'revert', 'currentcolor', 'transparent' ), true ) ) {
			return strtolower( $value );
		}

		return '';
	}

	/**
	 * A font stack that is safe to print: names, commas, quotes, spaces and hyphens only.
	 *
	 * @param mixed $value Value from the theme (variables resolved).
	 * @return string
	 */
	public static function font_family( $value ): string {
		return is_string( $value ) && preg_match( '/^[A-Za-z0-9 ,"\'_.-]{1,200}$/', trim( $value ) ) ? trim( $value ) : '';
	}

	/**
	 * A font size: a length, or clamp()/calc()/min()/max() of lengths (fluid sizes resolve to these).
	 *
	 * @param mixed $value Value from the theme.
	 * @return string
	 */
	public static function font_size( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';

		return preg_match( '/^(?:[0-9]*\.?[0-9]+(?:px|rem|em|%|vw|vh)|(?:clamp|calc|min|max)\([0-9a-z.\s,%+*\/-]{1,120}\))$/i', $value ) && ! preg_match( '/url|expression|var\(/i', $value ) ? $value : '';
	}

	/**
	 * A font weight: 100 to 900 or a keyword.
	 *
	 * @param mixed $value Value from the theme.
	 * @return string
	 */
	public static function font_weight( $value ): string {
		$value = is_int( $value ) ? (string) $value : ( is_string( $value ) ? trim( $value ) : '' );

		return preg_match( '/^(?:[1-9]00|normal|bold|bolder|lighter)$/', $value ) ? $value : '';
	}

	/**
	 * A letter spacing: a (possibly negative) length, or `normal`.
	 *
	 * @param mixed $value Value from the theme.
	 * @return string
	 */
	public static function letter_spacing( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';

		return preg_match( '/^(?:normal|-?[0-9]*\.?[0-9]+(?:px|rem|em))$/', $value ) ? $value : '';
	}

	/**
	 * A text transform keyword.
	 *
	 * @param mixed $value Value from the theme.
	 * @return string
	 */
	public static function text_transform( $value ): string {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';

		return in_array( $value, array( 'none', 'uppercase', 'lowercase', 'capitalize' ), true ) ? $value : '';
	}

	/**
	 * A corner radius as pixels: `4px`, `0.25rem`, `0.5em`, a bare number, or a very large pill value such as `9999px` (the caller caps it).
	 * Anything else (a percentage, `var()`, a list of corners) gives null.
	 *
	 * @param mixed $value Value from the theme.
	 * @return float|null
	 */
	public static function radius_px( $value ): ?float {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value >= 0 ? (float) $value : null;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^\s*([0-9]*\.?[0-9]+)\s*(px|rem|em)?\s*$/', $value, $m ) ) {
			return null;
		}
		$number = (float) $m[1];
		$unit   = $m[2] ?? 'px';

		return 'px' === $unit ? $number : $number * 16;
	}
}
