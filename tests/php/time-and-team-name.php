<?php
/**
 * The shared time and team name components: one place decides how a moment and a team are shown.
 *
 * Run: php tests/php/time-and-team-name.php
 *
 * @package clanbite
 */

require_once __DIR__ . '/harness.php';

$ok = static fn( ...$a ) => $t->ok( ...$a );

// ---------------------------------------------------------------------------------------------------------------------------------
// Time.
// ---------------------------------------------------------------------------------------------------------------------------------
$tz_before = get_option( 'timezone_string' );
$df_before = get_option( 'date_format' );
$tf_before = get_option( 'time_format' );
update_option( 'timezone_string', 'America/New_York' );
update_option( 'date_format', 'j F Y' );
update_option( 'time_format', 'H:i' );

$ts = gmmktime( 15, 30, 0, 12, 24, 2026 ); // 10:30 in New York (UTC-5).
$ok( 'a moment is written in the site’s timezone and format', '24 December 2026 10:30' === clanbite_format_time( $ts ) && '24 December 2026' === clanbite_format_time( $ts, array( 'type' => 'date' ) ) && '10:30' === clanbite_format_time( $ts, array( 'type' => 'time' ) ) );
$ok( 'a custom format is honoured', 'Dec 24' === clanbite_format_time( $ts, array( 'type' => 'custom', 'format' => 'M j' ) ) );
$ok( 'a date string with no zone is read as site time, or as UTC when it says so', clanbite_time_to_timestamp( '2026-12-24 10:30:00' ) === $ts && clanbite_time_to_timestamp( '2026-12-24 15:30:00', true ) === $ts && clanbite_time_to_timestamp( '2026-12-24T15:30:00Z' ) === $ts );
$ok( 'a date object and a numeric string both work, and nonsense gives nothing', clanbite_time_to_timestamp( new DateTimeImmutable( '@' . $ts ) ) === $ts && clanbite_time_to_timestamp( (string) $ts ) === $ts && '' === clanbite_format_time( 'not a date' ) && '' === clanbite_format_time( '0000-00-00 00:00:00' ) && '' === clanbite_format_time( null ) );
$ok( 'a time that happened is "x ago" and one to come is "in x"', '2 hours ago' === clanbite_format_time( $ts, array( 'type' => 'relative', 'now' => $ts + 2 * HOUR_IN_SECONDS ) ) && 'in 2 hours' === clanbite_format_time( $ts, array( 'type' => 'relative', 'now' => $ts - 2 * HOUR_IN_SECONDS ) ) && '2 hours' === clanbite_format_time( $ts, array( 'type' => 'duration', 'now' => $ts + 2 * HOUR_IN_SECONDS ) ) );
$tag = static fn( string $text ): string => '[T] ' . $text;
add_filter( 'clanbite_time_text', $tag );
$ok( 'one filter changes every date and time', '[T] 24 December 2026 10:30' === clanbite_format_time( $ts ) );
remove_filter( 'clanbite_time_text', $tag );
$feed_only = static fn( string $text ): string => $text . ' (feed)';
add_filter( 'clanbite_time_text_feed', $feed_only );
$ok( 'and one place can change on its own', '24 December 2026 10:30 (feed)' === clanbite_format_time( $ts, array( 'context' => 'feed' ) ) && '24 December 2026 10:30' === clanbite_format_time( $ts, array( 'context' => 'forum' ) ) );
remove_filter( 'clanbite_time_text_feed', $feed_only );
$el = clanbite_render_time( $ts, array( 'type' => 'relative', 'now' => $ts + 3600, 'context' => 'feed', 'class' => 'extra' ) );
$ok( 'the element carries the exact moment for machines, the full date as a tooltip when relative, and its place', false !== strpos( $el, 'datetime="2026-12-24T15:30:00+00:00"' ) && false !== strpos( $el, 'title="24 December 2026 10:30"' ) && false !== strpos( $el, 'is-feed' ) && false !== strpos( $el, 'extra' ) && false !== strpos( $el, '>1 hour ago<' ) );
$ok( 'a plain date has no tooltip and nothing renders for a bad date', false === strpos( clanbite_render_time( $ts, array( 'type' => 'date' ) ), 'title=' ) && '' === clanbite_render_time( 'nope' ) );
$evil = static fn( string $text ): string => '<img src=x onerror=alert(1)>' . $text;
add_filter( 'clanbite_time_text', $evil );
$ok( 'the element escapes whatever a filter returns', false === strpos( clanbite_render_time( $ts ), '<img' ) );
remove_filter( 'clanbite_time_text', $evil );
$ok( 'the older relative-time function still works and is filterable', 'x' === ( function () use ( $ts ) { $f = static fn() => 'x'; add_filter( 'clanbite_human_time_ago', $f ); $r = clanbite_human_time_ago( $ts, $ts + 60 ); remove_filter( 'clanbite_human_time_ago', $f ); return $r; } )() );

update_option( 'timezone_string', (string) $tz_before );
update_option( 'date_format', (string) $df_before );
update_option( 'time_format', (string) $tf_before );

// No file shows a date in the site's format without going through the component (calendar layouts and stored values are different).
$root    = dirname( __DIR__, 2 );
$allowed = array( 'inc/functions-time.php', 'inc/extensions/matches/class-extension-matches.php', 'src/blocks/events/event-countdown/render.php', 'src/blocks/matches/match-countdown/render.php' );
$raw     = array();
foreach ( array( 'inc', 'src/blocks' ) as $dir ) {
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$rel = substr( (string) $file, strlen( $root ) + 1 );
		if ( 'php' !== $file->getExtension() || in_array( $rel, $allowed, true ) ) {
			continue;
		}
		if ( preg_match( '/wp_date\(\s*get_option\(\s*\'(date|time)_format\'|human_time_diff\(/', (string) file_get_contents( (string) $file ) ) ) {
			$raw[] = $rel;
		}
	}
}
$ok( 'no other file formats a date in the site’s format or counts "x ago" itself', array() === $raw, implode( ', ', $raw ) );

// ---------------------------------------------------------------------------------------------------------------------------------
// Team name and address.
// ---------------------------------------------------------------------------------------------------------------------------------
$team = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_status' => 'publish', 'post_title' => 'Zz Rock & Roll <b>FC</b>' ) );
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz not a team' ) );
$ok( 'a team name is safe to print in HTML text, like the title', 'Zz Rock &amp; Roll FC' === clanbite_get_team_name( $team ) );
$ok( 'or plain, with the entities decoded', 'Zz Rock & Roll FC' === clanbite_get_team_name( $team, array( 'plain' => true ) ) );
$ok( 'a post that is not a team gives the fallback', '' === clanbite_get_team_name( $page ) && 'None' === clanbite_get_team_name( $page, array( 'fallback' => 'None' ) ) && '' === clanbite_get_team_name( 99999999 ) );
$tag_team = static fn( string $name ): string => '[ZZ] ' . $name;
add_filter( 'clanbite_team_name', $tag_team );
$ok( 'one filter changes the name everywhere, and the stored title can still be asked for', '[ZZ] Zz Rock &amp; Roll FC' === clanbite_get_team_name( $team ) && get_the_title( $team ) === clanbite_get_team_name( $team, array( 'raw' => true ) ) );
remove_filter( 'clanbite_team_name', $tag_team );
$only = static fn( string $name ): string => $name . ' (match)';
add_filter( 'clanbite_team_name_match', $only );
$ok( 'a place can change it alone', 'Zz Rock &amp; Roll FC (match)' === clanbite_get_team_name( $team, array( 'context' => 'match' ) ) && 'Zz Rock &amp; Roll FC' === clanbite_get_team_name( $team, array( 'context' => 'feed' ) ) );
remove_filter( 'clanbite_team_name_match', $only );
$evil_team = static fn( string $name ): string => '<script>alert(1)</script>' . $name;
add_filter( 'clanbite_team_name', $evil_team );
$ok( 'markup returned by a filter is stripped', false === strpos( clanbite_get_team_name( $team ), '<script' ) && false === strpos( clanbite_render_team_name( $team ), '<script' ) );
remove_filter( 'clanbite_team_name', $evil_team );
$ok( 'the address comes from one place and can be changed', get_permalink( $team ) === clanbite_get_team_url( $team ) && '' === clanbite_get_team_url( $page ) && 'https://example.test/t/' . $team . '/' === ( function () use ( $team ) { $f = static fn( string $u, int $id ): string => 'https://example.test/t/' . $id . '/'; add_filter( 'clanbite_team_url', $f, 10, 2 ); $r = clanbite_get_team_url( $team ); remove_filter( 'clanbite_team_url', $f, 10 ); return $r; } )() );
$html = clanbite_render_team_name( $team, array( 'context' => 'feed', 'class' => 'extra' ) );
$ok( 'a team name renders linked, with its place and ID', 0 === strpos( $html, '<a ' ) && false !== strpos( $html, 'is-feed' ) && false !== strpos( $html, 'data-clanbite-team-id="' . $team . '"' ) && false !== strpos( $html, 'href="' . esc_url( get_permalink( $team ) ) . '"' ) && false !== strpos( $html, 'extra' ) );
$ok( 'and plain when asked, with a heading tag if wanted', 0 === strpos( clanbite_render_team_name( $team, array( 'link' => false, 'tag' => 'h3' ) ), '<h3' ) && 0 === strpos( clanbite_render_team_name( $team, array( 'link' => false, 'tag' => 'script' ) ), '<span' ) );
$b = static function (): void { echo '<b class="zz-tag">TAG</b>'; };
add_action( 'clanbite_before_team_name', $b );
$ok( 'a tag or badge can go before or after any team name', false !== strpos( clanbite_render_team_name( $team, array( 'link' => false ) ), 'zz-tag' ) );
remove_action( 'clanbite_before_team_name', $b );
do_action( 'clanbite_register_components' );
$ok( 'both are in the component registry', ! function_exists( 'clanbite_has_component' ) || ( clanbite_has_component( 'team-name' ) && clanbite_has_component( 'time' ) ) );

wp_delete_post( $team, true );
wp_delete_post( $page, true );
exit( $t->finish() );
