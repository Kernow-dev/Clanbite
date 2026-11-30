<?php
/**
 * The site's own names for players, teams and groups, for example "Warrior" and "Warriors".
 *
 * Extension authors have nothing to do: write wording as usual ("%s players") and translate it under your own text domain, then
 * add that domain on `clanbite_name_text_domains`. When the site owner has chosen a name, it replaces the standard word as the
 * text is loaded. Nothing changes while no name is set.
 *
 * Only the words themselves are replaced. Placeholders (`{team}`, `%s`), HTML, addresses, identifiers (`clanbite_team`) and
 * protected phrases such as "support team" are left alone, and admin screens keep the standard words.
 *
 * The standard words are English, so a translated sentence that no longer contains them stays as it was translated.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Where each name is saved: noun => option name and the keys of its singular and plural settings.
 *
 * @since 1.10.0
 *
 * @return array<string, array{option: string, singular: string, plural: string}>
 */
function clanbite_name_settings(): array {
	return array(
		'player' => array(
			'option'   => 'clanbite_players_settings',
			'singular' => 'player_name_singular',
			'plural'   => 'player_name_plural',
		),
		'team'   => array(
			'option'   => 'clanbite_teams_settings',
			'singular' => 'team_name_singular',
			'plural'   => 'team_name_plural',
		),
		'group'  => array(
			'option'   => 'clanbite_groups_settings',
			'singular' => 'group_name_singular',
			'plural'   => 'group_name_plural',
		),
	);
}

/**
 * Clean a name typed by the site owner.
 *
 * Characters that have a meaning in placeholders or markup are removed.
 *
 * @since 1.10.0
 *
 * @param mixed $value User input.
 * @return string At most 40 characters.
 */
function clanbite_sanitize_custom_name( $value ): string {
	$value = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
	$value = trim( (string) preg_replace( '/[%{}\[\]<>$\\\\"]/', '', $value ) );

	return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 40 ) : substr( $value, 0, 40 );
}

/**
 * The names the site owner has chosen.
 *
 * A singular name without a plural gets an "s". A plural on its own changes only the plural.
 *
 * @since 1.10.0
 *
 * @return array<string, array{singular: string, plural: string}> Keyed by `player`, `team` and `group`; only nouns with a
 *                                                                 custom name are listed. An empty form keeps the standard word.
 */
function clanbite_get_custom_names(): array {
	$names = array();

	foreach ( clanbite_name_settings() as $noun => $where ) {
		$saved    = get_option( $where['option'], array() );
		$singular = clanbite_sanitize_custom_name( is_array( $saved ) ? ( $saved[ $where['singular'] ] ?? '' ) : '' );
		$plural   = clanbite_sanitize_custom_name( is_array( $saved ) ? ( $saved[ $where['plural'] ] ?? '' ) : '' );

		if ( '' === $plural && '' !== $singular ) {
			$plural = $singular . 's';
		}
		if ( '' !== $singular || '' !== $plural ) {
			$names[ $noun ] = array(
				'singular' => $singular,
				'plural'   => $plural,
			);
		}
	}

	/**
	 * Filters the site's own names for players, teams and groups.
	 *
	 * Runs while translations load, so do not call translation functions inside it.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string, array{singular: string, plural: string}> $names Chosen names; empty when none are set.
	 */
	return (array) apply_filters( 'clanbite_custom_names', $names );
}

/**
 * Whether this request shows wording to the community, rather than to an administrator in wp-admin.
 *
 * @since 1.10.0
 *
 * @return bool
 */
function clanbite_names_apply(): bool {
	$uri      = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$referer  = isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
	$is_rest  = str_contains( $uri, '/' . rest_get_url_prefix() . '/' ) || str_contains( $uri, 'rest_route=' );
	$is_ajax  = wp_doing_ajax();
	$in_admin = is_admin() && ! $is_ajax;

	if ( ( $is_rest || $is_ajax ) && str_contains( $referer, '/wp-admin/' ) ) {
		// Requests made by an admin screen keep the standard words; block previews show what visitors will see.
		$in_admin = ! str_contains( rawurldecode( $uri ), '/block-renderer/' );
	}

	/**
	 * Filters whether the site's own names are used in this request.
	 *
	 * Runs while translations load, so do not call translation functions inside it.
	 *
	 * @since 1.10.0
	 *
	 * @param bool $apply False in wp-admin.
	 */
	return (bool) apply_filters( 'clanbite_names_apply', ! $in_admin );
}

/**
 * One of the three nouns, using the site's own name when there is one.
 *
 * For code that builds wording of its own, such as an add-on's JavaScript settings.
 *
 * @since 1.10.0
 *
 * @param string $noun       `player`, `team` or `group`.
 * @param bool   $plural     Whether to return the plural.
 * @param bool   $capitalise Whether to start with a capital letter.
 * @return string
 */
function clanbite_get_noun( string $noun, bool $plural = false, bool $capitalise = false ): string {
	$names = clanbite_get_custom_names();
	$word  = (string) ( $names[ $noun ][ $plural ? 'plural' : 'singular' ] ?? '' );
	if ( '' === $word ) {
		$word = $plural ? $noun . 's' : $noun;
	}

	return clanbite_name_match_case( $word, $capitalise ? 'Aa' : 'aa' );
}

/**
 * Give a name the capitalisation of the word it replaces.
 *
 * A name with a capital after its first letter ("SEALs", "XIs") is always kept as typed in running text.
 *
 * @since 1.10.0
 *
 * @param string $name     The site's name.
 * @param string $replaced The word being replaced.
 * @return string
 */
function clanbite_name_match_case( string $name, string $replaced ): string {
	$multibyte = function_exists( 'mb_substr' );
	$first     = $multibyte ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 );
	$rest      = $multibyte ? mb_substr( $name, 1 ) : substr( $name, 1 );

	if ( strlen( $replaced ) > 1 && strtoupper( $replaced ) === $replaced ) {
		return $multibyte ? mb_strtoupper( $name ) : strtoupper( $name );
	}
	if ( ctype_upper( substr( $replaced, 0, 1 ) ) ) {
		return ( $multibyte ? mb_strtoupper( $first ) : strtoupper( $first ) ) . $rest;
	}
	if ( 1 === preg_match( '/\p{Lu}/u', $rest ) ) {
		return $name;
	}

	return $multibyte ? mb_strtolower( $name ) : strtolower( $name );
}

/**
 * Replace the standard words in a piece of wording with the site's names.
 *
 * Wording from the plugins listed on `clanbite_name_text_domains` is handled automatically. Call this only for text that is not
 * translated that way, such as wording typed into a template file.
 *
 * @since 1.10.0
 *
 * @param string $text Plain text or markup.
 * @return string
 */
function clanbite_apply_names( string $text ): string {
	$names = clanbite_get_custom_names();
	if ( array() === $names || 1 !== preg_match( '/player|team|group/i', $text ) ) {
		return $text;
	}

	/**
	 * Filters the patterns whose matches are never renamed, such as phrases where "team" means the site's own staff.
	 *
	 * @since 1.10.0
	 *
	 * @param string[] $patterns Regular expression fragments without delimiters, matched without regard to case. They must not
	 *                           contain capturing groups.
	 */
	$protected = (array) apply_filters(
		'clanbite_name_protected_patterns',
		array(
			'<!--.*?-->',
			'<[^>]*>',
			'\{[^{}]*\}',
			'https?://\S+',
			'`[^`]*`',
			'(?<![\w])/[\w/.-]+/?',
			'\bsupport teams?\b',
			'\bour team\b',
			'\bmulti[- ]?players?\b',
		)
	);

	$parts = preg_split( '~(' . implode( '|', $protected ) . ')~isu', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) ) {
		return $text;
	}

	foreach ( $parts as $index => $part ) {
		// Odd entries are the protected matches.
		if ( 1 === $index % 2 || '' === $part ) {
			continue;
		}
		$parts[ $index ] = (string) preg_replace_callback(
			'/(?<![\w\-.=#$])(?:\b(an?) )?(?<![\w\-.=#$])(player|team|group)(s?)(?![\w=(]|\.\w)/i',
			static function ( array $found ) use ( $names ): string {
				list( $whole, $article, $word, $plural ) = $found;

				$name = (string) ( $names[ strtolower( $word ) ][ '' === $plural ? 'singular' : 'plural' ] ?? '' );
				if ( '' === $name ) {
					return $whole;
				}
				$name = clanbite_name_match_case( $name, $word );

				if ( '' === $article ) {
					return $name;
				}

				/**
				 * Filters the English article put before a site's own name.
				 *
				 * @since 1.10.0
				 *
				 * @param string $article `a` or `an`, chosen from the first letter.
				 * @param string $name    The name that follows.
				 */
				$new = (string) apply_filters( 'clanbite_name_article', 1 === preg_match( '/^[aeiou]/i', $name ) ? 'an' : 'a', $name );
				if ( ctype_upper( $article[0] ) ) {
					$new = ucfirst( $new );
				}

				return ( '' === $plural ? $new : $article ) . ' ' . $name;
			},
			$part
		);
	}

	return implode( '', $parts );
}

/**
 * Apply the names to the wording typed into a plugin template file.
 *
 * Templates the site owner has edited are stored in the database and are never changed.
 *
 * @since 1.10.0
 *
 * @param string $markup Block markup read from a template file.
 * @return string
 */
function clanbite_apply_template_names( string $markup ): string {
	return clanbite_names_apply() ? clanbite_apply_names( $markup ) : $markup;
}

/**
 * Apply the names to a translated string.
 *
 * @since 1.10.0
 *
 * @param string $translation Translated text.
 * @param string $original    Untranslated text in the form that was asked for.
 * @return string
 */
function clanbite_apply_names_to_translation( string $translation, string $original ): string {
	if ( 1 !== preg_match( '/player|team|group/i', $translation ) || ! clanbite_names_apply() ) {
		return $translation;
	}
	// Another language: leave its sentences alone, even where they borrow an English word.
	if ( $translation !== $original && ! str_starts_with( determine_locale(), 'en' ) ) {
		return $translation;
	}

	return clanbite_apply_names( $translation );
}

/**
 * Filter `gettext_{domain}` and `gettext_with_context_{domain}`.
 *
 * @since 1.10.0
 *
 * @param string $translation Translated text.
 * @param string $text        Original text.
 * @return string
 */
function clanbite_filter_gettext_names( $translation, $text ) {
	return clanbite_apply_names_to_translation( (string) $translation, (string) $text );
}

/**
 * Filter `ngettext_{domain}` and `ngettext_with_context_{domain}`.
 *
 * @since 1.10.0
 *
 * @param string $translation Translated text.
 * @param string $single      Original singular.
 * @param string $plural      Original plural.
 * @return string
 */
function clanbite_filter_ngettext_names( $translation, $single, $plural ) {
	$original = $translation === $plural ? $plural : $single;

	return clanbite_apply_names_to_translation( (string) $translation, (string) $original );
}

/**
 * Start renaming the wording of one text domain.
 *
 * @since 1.10.0
 *
 * @param string $domain Text domain.
 * @return void
 */
function clanbite_names_watch_domain( string $domain ): void {
	if ( has_filter( "gettext_{$domain}", 'clanbite_filter_gettext_names' ) ) {
		return;
	}
	add_filter( "gettext_{$domain}", 'clanbite_filter_gettext_names', 20, 2 );
	add_filter( "gettext_with_context_{$domain}", 'clanbite_filter_gettext_names', 20, 2 );
	add_filter( "ngettext_{$domain}", 'clanbite_filter_ngettext_names', 20, 3 );
	add_filter( "ngettext_with_context_{$domain}", 'clanbite_filter_ngettext_names', 20, 3 );
}

/**
 * Watch the Clanbite plugins' wording, then any domains other plugins add.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_names_watch_domains(): void {
	$domains = array(
		'clanbite',
		'clanbite-social-kit',
		'clanbite-forums',
		'clanbite-points',
		'clanbite-ranks',
		'clanbite-shop',
		'clanbite-support-desk',
	);

	if ( did_action( 'plugins_loaded' ) || doing_action( 'plugins_loaded' ) ) {
		/**
		 * Filters the text domains whose wording uses the site's own names for players, teams and groups.
		 *
		 * @since 1.10.0
		 *
		 * @param string[] $domains Text domains.
		 */
		$domains = (array) apply_filters( 'clanbite_name_text_domains', $domains );
	}

	foreach ( $domains as $domain ) {
		clanbite_names_watch_domain( (string) $domain );
	}
}
clanbite_names_watch_domains();
add_action( 'plugins_loaded', 'clanbite_names_watch_domains', 20 );
