<?php
/**
 * A feed of each team's matches: the Feed tab on team pages, and an API other sites can follow.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * `GET clanbite/v1/teams/{team_id}/feed` and `/teams/{slug}/activity/`.
 *
 * The feed holds only what anyone who may see a match may see of it: official events, or a team's unofficial scoring while there
 * are none. Server logs never appear. A reader keeps the `cursor` it was given and asks for what came `after` it; with `wait`, the
 * answer is held until there is news, so updates arrive within about a second.
 *
 * The team's own page can always refresh itself. Other sites and apps can read the feed only once the owner allows it.
 *
 * @since 1.13.0
 */
final class Team_Feed {

	/**
	 * The URL segment after the team. Not `feed`, which is WordPress's own RSS address.
	 */
	public const ACTION = 'activity';

	private const MAX_ENTRIES = 100;
	private const MAX_MATCHES = 200;
	private const MAX_WAIT    = 25;

	private const REWRITE_OPTION = 'clanbite_team_feed_rewrite';

	/**
	 * Matches extension.
	 *
	 * @var Matches
	 */
	private Matches $matches;

	/**
	 * Constructor.
	 *
	 * @param Matches $matches Matches extension.
	 */
	public function __construct( Matches $matches ) {
		$this->matches = $matches;
	}

	/**
	 * Hook the tab and the route.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'clanbite_team_front_action_rewrite_slugs', array( $this, 'add_action_slug' ), 21 );
		add_action( 'init', array( $this, 'menu_entry' ), 16 );
		add_action( 'init', array( $this, 'maybe_flush_rewrites' ), 99 );
		add_filter( 'clanbite_load_team_action_template', array( $this, 'template' ), 10, 3 );
		add_filter( 'clanbite_team_public_actions', array( $this, 'make_public' ) );
		add_filter( 'clanbite_team_virtual_route_team_id', array( $this, 'route_team_id' ), 10, 2 );
		add_filter( 'clanbite_team_profile_route_current_slug', array( $this, 'current_slug' ), 10, 2 );
		add_filter( 'document_title_parts', array( $this, 'title' ), 99 );
		add_action( 'wp', array( $this, 'editor_template_id' ), 99 );
		add_action( 'template_redirect', array( $this, 'redirect_rss_address' ), 0 );
	}

	/**
	 * Send `/teams/{team}/feed/` to the Feed tab.
	 *
	 * WordPress answers that address with its own RSS feed of the team's comments, which shows up as a page of code. A person who
	 * types "feed" after reading about the Feed tab means the tab, whose address is `/teams/{team}/activity/`.
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public function redirect_rss_address(): void {
		if ( ! is_feed() || ! is_singular( 'clanbite_team' ) || ! self::tab_enabled() ) {
			return;
		}

		/**
		 * Filters whether a team's `/feed/` address goes to its Feed tab instead of WordPress's RSS feed of the team's comments.
		 *
		 * @since 1.16.0
		 *
		 * @param bool $redirect Whether to redirect. Default true.
		 * @param int  $team_id  Team post ID.
		 */
		if ( ! (bool) apply_filters( 'clanbite_team_feed_redirect_rss_address', true, (int) get_queried_object_id() ) ) {
			return;
		}

		$url = function_exists( 'clanbite_teams_get_team_action_url' ) ? clanbite_teams_get_team_action_url( (int) get_queried_object_id(), self::ACTION ) : '';
		if ( '' !== $url ) {
			wp_safe_redirect( $url );
			exit;
		}
	}

	/**
	 * Whether other sites and apps may read team feeds. Off by default.
	 *
	 * @return bool
	 */
	public static function api_enabled(): bool {
		$settings = get_option( 'clanbite_matches_settings', array() );

		/**
		 * Filters whether other sites may read team feeds.
		 *
		 * @since 1.13.0
		 *
		 * @param bool $enabled The Matches setting, false unless the owner ticked it.
		 */
		return (bool) apply_filters( 'clanbite_team_feed_api_enabled', is_array( $settings ) && ! empty( $settings['feed_api'] ) );
	}

	/**
	 * Whether team pages have a Feed tab.
	 *
	 * @return bool
	 */
	public static function tab_enabled(): bool {
		$settings = get_option( 'clanbite_matches_settings', array() );
		$on       = ! is_array( $settings ) || ! isset( $settings['subpage_team_feed'] ) || ! empty( $settings['subpage_team_feed'] );

		return $on;
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			'clanbite/v1',
			'/teams/(?P<team_id>\d+)/feed',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'read' ),
				// Public data; who may ask is checked in the callback.
				'permission_callback' => '__return_true',
				'args'                => array(
					'after' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'limit' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_ENTRIES,
						'default' => 30,
					),
					'page'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'wait'  => array(
						'type'    => 'integer',
						'minimum' => 0,
						'maximum' => self::MAX_WAIT,
						'default' => 0,
					),
				),
			)
		);
	}

	/**
	 * Answer a reader.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function read( WP_REST_Request $request ) {
		$team = (int) ( $request->get_url_params()['team_id'] ?? 0 );
		if ( 'clanbite_team' !== get_post_type( $team ) || 'publish' !== get_post_status( $team ) ) {
			return new WP_Error( 'not_found', __( 'Team not found.', 'clanbite' ), array( 'status' => 404 ) );
		}
		$open = self::api_enabled();
		$own  = false !== wp_verify_nonce( (string) $request->get_header( 'x_clanbite_feed_key' ), 'clanbite_team_feed_' . $team );
		if ( ! $open && ! $own ) {
			return new WP_Error( 'feed_api_off', __( 'This site does not share team feeds.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$viewer = get_current_user_id();
		if ( $viewer < 1 && ! $own ) {
			$visitor = 'clanbite_feed_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
			/**
			 * Filters how often one address may read team feeds, per minute.
			 *
			 * @since 1.13.0
			 *
			 * @param int $limit Default 120.
			 */
			if ( Report_Webhook::count( $visitor ) > (int) apply_filters( 'clanbite_team_feed_rate_limit', 120 ) ) {
				return new WP_Error( 'slow_down', __( 'Too many requests. Wait a minute.', 'clanbite' ), array( 'status' => 429 ) );
			}
		}

		$after  = (int) $request->get_param( 'after' );
		$wait   = $open && $after > 0 ? (int) $request->get_param( 'wait' ) : 0;
		$waited = $wait > 0 && $this->wait_for_news( $team, $after, $wait );
		$feed   = $this->build( $team, $viewer, $after, (int) $request->get_param( 'limit' ), (int) $request->get_param( 'page' ) );

		$feed['waited'] = $waited;
		// How soon to ask again: at once after a held request, otherwise gently.
		$feed['retryAfter'] = $waited || $feed['more'] ? 1 : 10;
		if ( $own ) {
			// The team's own page redraws from these: the top of the feed, and its list of entries.
			$feed['html']     = self::html( $feed );
			$feed['topHtml']  = self::top_html( $feed );
			$feed['listHtml'] = self::list_html( $feed );
		}
		$response = rest_ensure_response( $feed );
		if ( $viewer > 0 ) {
			$response->header( 'Cache-Control', 'no-store, private' );
		}

		return $response;
	}

	/**
	 * A team's feed.
	 *
	 * @param int $team   Team post ID.
	 * @param int $viewer Viewer (0 for anyone).
	 * @param int $after  Only entries after this cursor; 0 for the latest.
	 * @param int $limit  Most entries (a page's worth).
	 * @param int $page   Page of the latest entries, newest first, when there is no cursor. Page 1 is the newest.
	 * @return array<string, mixed> `team`, `cursor`, `more`, `entries` (oldest first), `removed`, `live`, `upcoming`.
	 */
	public function build( int $team, int $viewer = 0, int $after = 0, int $limit = 30, int $page = 1 ): array {
		global $wpdb;

		$limit   = max( 1, min( self::MAX_ENTRIES, $limit ) );
		$matches = array();
		// The posts come with their details already loaded, so judging 200 matches is not 200 trips to the database.
		foreach ( self::match_posts( $team ) as $post ) {
			if ( $this->matches->viewer_can_see_match( $post, $viewer ) ) {
				$matches[ (int) $post->ID ] = array(
					'id'    => (int) $post->ID,
					'title' => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
					'url'   => (string) get_permalink( $post ),
				);
			}
		}
		$feed = array(
			'team'     => array(
				'id'   => $team,
				'name' => clanbite_get_team_name(
					$team,
					array(
						'context' => 'team-feed',
						'plain'   => true,
					)
				),
				'url'  => clanbite_get_team_url( $team, array( 'context' => 'team-feed' ) ),
			),
			'cursor'   => $after,
			'page'     => max( 1, $page ),
			'pages'    => 1,
			'total'    => 0,
			'more'     => false,
			'entries'  => array(),
			'removed'  => array(),
			'live'     => array(),
			'upcoming' => array(),
		);
		if ( array() === $matches ) {
			return $feed;
		}

		$table = esc_sql( Match_Events::table() );
		$in    = implode( ',', array_map( 'intval', array_keys( $matches ) ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Own table; the ID list is integers.
		$official = array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT match_id FROM {$table} WHERE match_id IN ({$in}) AND authority = 'official' AND voided = 0" ) );
		// A team's unofficial scoring gives way once there is an official account of that match.
		if ( array() !== $official ) {
			$public = sprintf( "match_id IN (%1\$s) AND authority IN ('official','shared') AND NOT ( authority = 'shared' AND match_id IN (%2\$s) )", $in, implode( ',', array_map( 'intval', $official ) ) );
		} else {
			$public = sprintf( "match_id IN (%s) AND authority IN ('official','shared')", $in );
		}
		$page = max( 1, $page );
		if ( $after > 0 ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$public} AND voided = 0 AND id > %d ORDER BY id ASC LIMIT %d", $after, $limit ), ARRAY_A );
		} else {
			$feed['total'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$public} AND voided = 0" );
			$feed['pages'] = max( 1, (int) ceil( $feed['total'] / $limit ) );
			$page          = min( $page, $feed['pages'] );
			$feed['page']  = $page;
			$rows          = array_reverse( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$public} AND voided = 0 ORDER BY id DESC LIMIT %d OFFSET %d", $limit, ( $page - 1 ) * $limit ), ARRAY_A ) );
		}
		$removed = $after > 0 ? (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE {$public} AND voided = 1 AND voided_gmt > %s AND id <= %d", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), $after ) ) : array();
		// phpcs:enable

		$players = array();
		foreach ( (array) $rows as $row ) {
			$players[] = (int) $row['player_id'];
		}
		cache_users( array_values( array_unique( array_filter( $players ) ) ) );
		foreach ( (array) $rows as $row ) {
			$feed['cursor']      = max( $feed['cursor'], (int) $row['id'] );
			$event               = Match_Events::from_row( $row );
			$entry               = Match_Events_View::describe( $event );
			$entry['match']      = $matches[ $event['match_id'] ];
			$entry['unofficial'] = Match_Events::AUTHORITY_SHARED === $event['authority'];
			$entry['sideName']   = $event['side'] ? self::side_name( $event['match_id'], $event['side'] ) : '';
			$feed['entries'][]   = $entry;
		}
		$feed['more']    = $after > 0 ? count( (array) $rows ) === $limit : $feed['page'] < $feed['pages'];
		$feed['removed'] = array_map( 'intval', $removed );

		// Only the few matches that are shown are looked at closely.
		$candidates = array();
		foreach ( $matches as $id => $match ) {
			$status = (string) get_post_meta( $id, 'clanbite_match_status', true );
			$starts = (int) strtotime( (string) get_post_meta( $id, 'clanbite_match_scheduled_at', true ) . ' UTC' );
			if ( Matches::STATUS_LIVE === $status || ( Matches::STATUS_SCHEDULED === $status && $starts > time() ) ) {
				$candidates[ $id ] = array( $status, $starts );
			}
		}
		// Live matches first, then the soonest.
		uasort(
			$candidates,
			static function ( array $a, array $b ): int {
				$live = ( Matches::STATUS_LIVE === $b[0] ) <=> ( Matches::STATUS_LIVE === $a[0] );
				return 0 !== $live ? $live : $a[1] <=> $b[1];
			}
		);
		$upcoming = array();
		foreach ( array_slice( $candidates, 0, 12, true ) as $id => list( $status, $starts ) ) {
			$match  = $matches[ $id ];
			$view   = Match_Events_View::view( $id, 0 );
			$match += array(
				'home'       => $view['teams']['home']['name'],
				'away'       => $view['teams']['away']['name'],
				'startsAt'   => $starts,
				'score'      => $view['events'] ? $view['score'] : array(
					'home' => (int) get_post_meta( $id, 'clanbite_match_home_score', true ),
					'away' => (int) get_post_meta( $id, 'clanbite_match_away_score', true ),
				),
				'unofficial' => $view['unofficial'],
			);
			if ( Matches::STATUS_LIVE === $status ) {
				$feed['live'][] = $match;
			} else {
				$upcoming[] = $match;
			}
		}
		usort( $upcoming, static fn( array $a, array $b ): int => $a['startsAt'] <=> $b['startsAt'] );
		$feed['upcoming'] = array_slice( $upcoming, 0, 5 );

		/**
		 * Filters a team's feed before it is sent or shown.
		 *
		 * @since 1.13.0
		 *
		 * @param array<string, mixed> $feed   Feed.
		 * @param int                  $team   Team post ID.
		 * @param int                  $viewer Viewer (0 for anyone).
		 */
		return (array) apply_filters( 'clanbite_team_feed', $feed, $team, $viewer );
	}

	/**
	 * The whole feed's markup: what is on now and coming up, then the latest entries. Everything in it is escaped here.
	 *
	 * @param array<string, mixed> $feed From {@see Team_Feed::build()}.
	 * @return string
	 */
	public static function html( array $feed ): string {
		$list = self::list_html( $feed );
		$html = self::top_html( $feed );
		if ( '' !== $list ) {
			$html .= '<h3>' . esc_html__( 'Latest', 'clanbite' ) . '</h3><ol class="clanbite-team-feed__entries">' . $list . '</ol>';
		}

		return '' === $html ? '<p>' . esc_html__( 'Nothing to report yet.', 'clanbite' ) . '</p>' : $html;
	}

	/**
	 * The matches being played now and coming up.
	 *
	 * @since 1.13.0
	 *
	 * @param array<string, mixed> $feed From {@see Team_Feed::build()}.
	 * @return string
	 */
	public static function top_html( array $feed ): string {
		$html = '';
		foreach ( array(
			'live'     => __( 'Playing now', 'clanbite' ),
			'upcoming' => __( 'Coming up', 'clanbite' ),
		) as $key => $heading ) {
			if ( array() === $feed[ $key ] ) {
				continue;
			}
			$items = '';
			foreach ( $feed[ $key ] as $match ) {
				$items .= sprintf(
					'<li class="clanbite-team-feed__match"><a href="%s"><span>%s</span><strong>%s</strong><span>%s</span></a></li>',
					esc_url( $match['url'] ),
					esc_html( $match['home'] ),
					'live' === $key ? sprintf( '%d – %d', (int) $match['score']['home'], (int) $match['score']['away'] ) : esc_html( clanbite_format_time( (int) $match['startsAt'], array( 'context' => 'team-feed' ) ) ),
					esc_html( $match['away'] )
				);
			}
			$html .= sprintf( '<h3>%s</h3><ul class="clanbite-team-feed__matches is-%s">%s</ul>', esc_html( $heading ), esc_attr( $key ), $items );
		}

		return $html;
	}

	/**
	 * The latest entries as list items, newest first.
	 *
	 * @since 1.13.0
	 *
	 * @param array<string, mixed> $feed From {@see Team_Feed::build()}.
	 * @return string
	 */
	public static function list_html( array $feed ): string {
		$items = '';
		foreach ( array_reverse( $feed['entries'] ) as $entry ) {
			$title = (string) $entry['title'];
			if ( 'score' === $entry['kind'] ) {
				$title .= sprintf( ' %+d', (int) $entry['points'] );
			} elseif ( isset( $entry['score'] ) ) {
				$title .= sprintf( ' %d – %d', (int) $entry['score']['home'], (int) $entry['score']['away'] );
			}
			$who    = array_filter( array( $entry['sideName'], $entry['player']['name'] ?? '', $entry['note'] ) );
			$items .= sprintf(
				'<li class="clanbite-team-feed__entry is-%s"><span class="clanbite-team-feed__when">%s</span><strong>%s</strong>%s<a href="%s">%s</a>%s</li>',
				esc_attr( $entry['kind'] ),
				esc_html( clanbite_format_time( (int) $entry['time'], array( 'context' => 'team-feed' ) ) ),
				esc_html( $title ),
				$who ? '<span>' . esc_html( implode( ' · ', $who ) ) . '</span>' : '',
				esc_url( $entry['match']['url'] ),
				esc_html( $entry['match']['title'] ),
				$entry['unofficial'] ? '<em>' . esc_html__( 'Unofficial', 'clanbite' ) . '</em>' : ''
			);
		}

		return $items;
	}

	/**
	 * How many entries a feed shows at a time and how more are reached. A feed block's own choice wins, then the Matches
	 * settings.
	 *
	 * @since 1.13.0
	 *
	 * @param array<string, mixed> $attributes Block attributes (`perPage`, `paginationMode`).
	 * @return array{perPage: int, mode: string} `mode` is `loadMore`, `scroll` or `pages`.
	 */
	public static function paging( array $attributes = array() ): array {
		$saved  = get_option( 'clanbite_matches_settings', array() );
		$saved  = is_array( $saved ) ? $saved : array();
		$per    = (int) ( $attributes['perPage'] ?? 0 );
		$per    = $per > 0 ? $per : (int) ( $saved['feed_per_page'] ?? 10 );
		$mode   = (string) ( $attributes['paginationMode'] ?? '' );
		$mode   = in_array( $mode, array( 'loadMore', 'scroll', 'pages' ), true ) ? $mode : (string) ( $saved['feed_pagination'] ?? 'loadMore' );
		$paging = array(
			'perPage' => max( 1, min( self::MAX_ENTRIES, $per ) ),
			'mode'    => in_array( $mode, array( 'loadMore', 'scroll', 'pages' ), true ) ? $mode : 'loadMore',
		);

		/**
		 * Filters how a team feed pages its entries.
		 *
		 * @since 1.13.0
		 *
		 * @param array{perPage: int, mode: string} $paging     `perPage` (1 to 100) and `mode` (`loadMore`, `scroll` or `pages`).
		 * @param array<string, mixed>              $attributes Block attributes.
		 */
		$paging = (array) apply_filters( 'clanbite_team_feed_paging', $paging, $attributes );

		return array(
			'perPage' => max( 1, min( self::MAX_ENTRIES, (int) ( $paging['perPage'] ?? 10 ) ) ),
			'mode'    => in_array( $paging['mode'] ?? '', array( 'loadMore', 'scroll', 'pages' ), true ) ? (string) $paging['mode'] : 'loadMore',
		);
	}

	/**
	 * Give the tab its address.
	 *
	 * @param mixed $actions Team front actions.
	 * @return array<string, string>
	 */
	public function add_action_slug( $actions ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( self::tab_enabled() ) {
			$actions[ self::ACTION ] = __( 'Feed', 'clanbite' );
		}

		return $actions;
	}

	/**
	 * Add the tab to the team menu.
	 *
	 * @return void
	 */
	public function menu_entry(): void {
		if ( self::tab_enabled() && function_exists( 'clanbite_register_team_subpage' ) ) {
			clanbite_register_team_subpage(
				self::ACTION,
				array(
					'label'      => __( 'Feed', 'clanbite' ),
					'position'   => 17,
					// So signed-out visitors see the tab too.
					'capability' => 'exist',
				)
			);
		}
	}

	/**
	 * Refresh the rewrite rules once when the tab appears or is turned off.
	 *
	 * @return void
	 */
	public function maybe_flush_rewrites(): void {
		$state = self::tab_enabled() ? 'on' : 'off';
		if ( get_option( self::REWRITE_OPTION ) !== $state ) {
			update_option( self::REWRITE_OPTION, $state, true );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Supply the page.
	 *
	 * @param string $template Template so far.
	 * @param string $action   Team action.
	 * @param int    $team     Team post ID.
	 * @return string
	 */
	public function template( $template, $action, $team ): string {
		$template = (string) $template;
		if ( self::ACTION !== $action ) {
			return $template;
		}
		if ( ! self::tab_enabled() ) {
			status_header( 404 );
			nocache_headers();
			$not_found = get_404_template();

			return $not_found ? $not_found : $template;
		}
		set_query_var( 'clanbite_feed_team_id', (int) $team );
		global $wp_query;
		if ( $wp_query instanceof \WP_Query && $wp_query->is_404() ) {
			$wp_query->is_404 = false;
			status_header( 200 );
		}

		return clanbite_locate_block_or_plugin_template(
			(string) locate_template( array( 'teams-activity.php' ) ),
			clanbite()->path . 'templates/teams/teams-activity.php',
			'teams-activity',
			array( 'teams-activity.php', 'index.php' )
		);
	}

	/**
	 * Let anyone open the page; each match still has its own visibility.
	 *
	 * @param mixed $actions Public team actions.
	 * @return array<int, string>
	 */
	public function make_public( $actions ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( self::tab_enabled() ) {
			$actions[] = self::ACTION;
		}

		return $actions;
	}

	/**
	 * Which team the page is for.
	 *
	 * @param mixed  $team   Team so far.
	 * @param string $action Team action.
	 * @return int
	 */
	public function route_team_id( $team, $action = '' ): int {
		$own = (int) get_query_var( 'clanbite_feed_team_id' );

		return self::ACTION === $action && $own > 0 ? $own : (int) $team;
	}

	/**
	 * Highlight the tab.
	 *
	 * @param mixed  $slug   Menu entry so far.
	 * @param string $action Team action.
	 * @return string
	 */
	public function current_slug( $slug, $action = '' ): string {
		return self::ACTION === $action ? self::ACTION : (string) $slug;
	}

	/**
	 * Browser title.
	 *
	 * @param mixed $parts Title parts.
	 * @return mixed
	 */
	public function title( $parts ) {
		$team = (int) get_query_var( 'clanbite_feed_team_id' );
		if ( $team > 0 && is_array( $parts ) ) {
			/* translators: %s: team name. */
			$parts['title'] = sprintf( __( 'Feed — %s', 'clanbite' ), clanbite_get_team_name( $team, array( 'context' => 'team-feed' ) ) );
		}

		return $parts;
	}

	/**
	 * Point "Edit site" at this page's template.
	 *
	 * @return void
	 */
	public function editor_template_id(): void {
		if ( (int) get_query_var( 'clanbite_feed_team_id' ) > 0 ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core global `$_wp_current_template_id`.
			$GLOBALS['_wp_current_template_id'] = 'clanbite//teams-activity';
		}
	}

	/**
	 * Hold a request until the team has news, if a place to wait is free. Places are few so waiting readers cannot use up the
	 * site's capacity.
	 *
	 * @param int $team    Team post ID.
	 * @param int $after   Reader's cursor.
	 * @param int $seconds Longest wait.
	 * @return bool False when there was no free place, so the reader should not ask again at once.
	 */
	private function wait_for_news( int $team, int $after, int $seconds ): bool {
		global $wpdb;

		$ids = self::match_ids( $team );
		if ( array() === $ids ) {
			return false;
		}
		/**
		 * Filters how many readers may wait for news at once on the whole site. 0 turns waiting off.
		 *
		 * @since 1.13.0
		 *
		 * @param int $places Default 5.
		 */
		$places = max( 0, min( 50, (int) apply_filters( 'clanbite_team_feed_wait_places', 5 ) ) );
		$lock   = '';
		for ( $place = 0; $place < $places && '' === $lock; $place++ ) {
			$name = 'cb_wait_' . substr( md5( $wpdb->prefix ), 0, 8 ) . '_' . $place;
			$lock = clanbite_lock_acquire( $name ) ? $name : '';
		}
		if ( '' === $lock ) {
			return false;
		}
		try {
			$table = esc_sql( Match_Events::table() );
			$in    = implode( ',', array_map( 'intval', $ids ) );
			$until = time() + $seconds;
			while ( time() < $until && ! connection_aborted() ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the ID list is integers.
				if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE match_id IN ({$in}) AND authority IN ('official','shared') AND voided = 0 AND id > %d LIMIT 1", $after ) ) ) {
					break;
				}
				sleep( 1 );
			}
		} finally {
			clanbite_lock_release( $lock );
		}

		return true;
	}

	/**
	 * A team's latest matches.
	 *
	 * @param int $team Team post ID.
	 * @return int[]
	 */
	private static function match_ids( int $team ): array {
		return array_map(
			static fn( $post ): int => (int) $post->ID,
			self::match_posts( $team )
		);
	}

	/**
	 * A team's latest matches, with their details loaded.
	 *
	 * @param int $team Team post ID.
	 * @return \WP_Post[]
	 */
	private static function match_posts( int $team ): array {
		return get_posts(
			array(
				'post_type'      => 'clanbite_match',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_MATCHES,
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One team's matches.
					'relation' => 'OR',
					array(
						'key'   => 'clanbite_match_home_team_id',
						'value' => $team,
					),
					array(
						'key'   => 'clanbite_match_away_team_id',
						'value' => $team,
					),
				),
			)
		);
	}

	/**
	 * The name of one side of a match.
	 *
	 * @param int    $match_id Match post ID.
	 * @param string $side     `home` or `away`.
	 * @return string
	 */
	private static function side_name( int $match_id, string $side ): string {
		$team = Match_Events::sides( $match_id )[ $side ] ?? 0;
		$name = 'away' === $side && $team < 1 ? clanbite_matches_resolve_away_team_title( $match_id ) : clanbite_matches_team_title( $team );

		return wp_specialchars_decode( (string) $name, ENT_QUOTES );
	}
}
