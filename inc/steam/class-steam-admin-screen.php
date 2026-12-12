<?php
/**
 * The Steam sub-tab under Clanbite → Steam: games members own that have no page here, and the linked members.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches\Games;

/**
 * Site-owner tools. Everything checks the admin capability on the server; nothing public reads from here.
 *
 * @since 1.15.0
 */
final class Admin_Screen {

	private const SLOT = 'clanbite-steam';

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'clanbite_admin_rest_sub_tabs', array( self::class, 'sub_tab' ), 10, 2 );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Add the sub-tab.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed  $sub_tabs Sub-tabs.
	 * @param string $tab_id   Tab.
	 * @return mixed
	 */
	public static function sub_tab( $sub_tabs, $tab_id ) {
		if ( 'ext-clanbite_steam' === $tab_id ) {
			$sub_tabs   = is_array( $sub_tabs ) ? $sub_tabs : array();
			$sub_tabs[] = array(
				'id'     => 'members',
				'label'  => __( 'Members and games', 'clanbite' ),
				'slotId' => self::SLOT,
			);
		}

		return $sub_tabs;
	}

	/**
	 * Load the script on the Clanbite screen.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides which script to load.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'clanbite' !== $page || ! self::allowed() ) {
			return;
		}
		$path  = clanbite()->path . 'assets/dist/js/admin/steam';
		$asset = is_readable( $path . '.asset.php' ) ? include $path . '.asset.php' : array();
		wp_enqueue_script(
			'clanbite-steam-admin',
			clanbite()->url . 'assets/dist/js/admin/steam.js',
			array_values( array_unique( array_merge( (array) ( $asset['dependencies'] ?? array() ), array( 'wp-api-fetch', 'wp-element', 'wp-components', 'wp-i18n', 'wp-hooks' ) ) ) ),
			(string) ( $asset['version'] ?? '1.15.0' ),
			true
		);
		wp_set_script_translations( 'clanbite-steam-admin', 'clanbite', clanbite()->path . 'languages' );
	}

	/**
	 * Whether the current person may use these tools.
	 *
	 * @since 1.15.0
	 *
	 * @return bool
	 */
	public static function allowed(): bool {
		return current_user_can( (string) apply_filters( 'clanbite_admin_rest_manage_capability', 'manage_options' ) );
	}

	/**
	 * REST routes.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function routes(): void {
		$args = array( 'permission_callback' => array( self::class, 'allowed' ) );
		register_rest_route(
			'clanbite/v1',
			'/admin/steam',
			array(
				'methods'  => 'GET',
				'callback' => array( self::class, 'index' ),
			) + $args
		);
		register_rest_route(
			'clanbite/v1',
			'/admin/steam/games/(?P<appid>\d+)/page',
			array(
				'methods'  => 'POST',
				'callback' => array( self::class, 'create_page' ),
			) + $args
		);
		register_rest_route(
			'clanbite/v1',
			'/admin/steam/members/(?P<id>\d+)/(?P<action>sync|unlink)',
			array(
				'methods'  => 'POST',
				'callback' => array( self::class, 'member_action' ),
			) + $args
		);
	}

	/**
	 * What the screen shows.
	 *
	 * @since 1.15.0
	 *
	 * @return \WP_REST_Response
	 */
	public static function index(): \WP_REST_Response {
		global $wpdb;
		$games_table = esc_sql( Schema::games_table() );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Our own table; fixed query.
		$rows = (array) $wpdb->get_results( "SELECT appid, MAX(name) AS name, COUNT(DISTINCT user_id) AS members, SUM(playtime_forever) AS minutes FROM {$games_table} GROUP BY appid ORDER BY members DESC, minutes DESC LIMIT 200", ARRAY_A );
		// phpcs:enable
		$unmatched = array();
		foreach ( $rows as $row ) {
			if ( null === Library::match( (int) $row['appid'], (string) $row['name'] ) ) {
				$unmatched[] = array(
					'appid'   => (int) $row['appid'],
					'name'    => (string) $row['name'],
					'members' => (int) $row['members'],
					'hours'   => (int) floor( (int) $row['minutes'] / 60 ),
				);
			}
			if ( count( $unmatched ) >= 40 ) {
				break;
			}
		}

		$members = array();
		foreach ( get_users(
			array(
				'meta_key' => 'clanbite_steam_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Linked members, for the admin list.
				'number'   => 200,
				'orderby'  => 'ID',
			)
		) as $user ) {
			$profile   = get_user_meta( $user->ID, 'clanbite_steam_profile', true );
			$profile   = is_array( $profile ) ? $profile : array();
			$members[] = array(
				'id'        => (int) $user->ID,
				'name'      => clanbite_get_player_name( $user, array( 'context' => 'admin' ) ),
				'steamId'   => \clanbite_steam_get_steam_id( $user->ID ),
				'persona'   => (string) ( $profile['persona'] ?? '' ),
				'state'     => (string) ( $profile['games_state'] ?? '' ),
				'synced'    => (int) get_user_meta( $user->ID, 'clanbite_steam_synced_at', true ),
				'banned'    => ! empty( $profile['vac_banned'] ) || ! empty( $profile['game_bans'] ),
				'needEmail' => Accounts::needs_email( $user->ID ),
			);
		}

		return new \WP_REST_Response(
			array(
				'connected'   => \clanbite_steam_connected(),
				'hasKey'      => '' !== \clanbite_steam_api_key(),
				'callsToday'  => Api::calls_today(),
				'callLimit'   => (int) \clanbite_steam_setting( 'daily_call_limit', 80000 ),
				'canMakePage' => class_exists( Games::class ),
				'unmatched'   => $unmatched,
				'members'     => $members,
			)
		);
	}

	/**
	 * Create a draft game page for a Steam game, with its Steam app number set.
	 *
	 * @since 1.15.0
	 *
	 * @param \WP_REST_Request $request Request (`appid` from the address).
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create_page( \WP_REST_Request $request ) {
		$params = $request->get_url_params();
		$appid  = (int) ( $params['appid'] ?? 0 );
		if ( $appid < 1 || ! class_exists( Games::class ) ) {
			return new \WP_Error( 'clanbite_steam_bad_game', __( 'That game cannot be added.', 'clanbite' ), array( 'status' => 400 ) );
		}
		if ( null !== Games::find_by_steam_appid( $appid ) ) {
			return new \WP_Error( 'clanbite_steam_game_exists', __( 'That game already has a page.', 'clanbite' ), array( 'status' => 409 ) );
		}
		global $wpdb;
		$games_table = esc_sql( Schema::games_table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$name = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$games_table} WHERE appid = %d AND name <> '' LIMIT 1", $appid ) );
		if ( '' === $name ) {
			return new \WP_Error( 'clanbite_steam_bad_game', __( 'No member has that game.', 'clanbite' ), array( 'status' => 404 ) );
		}
		$id = wp_insert_post(
			array(
				'post_type'   => Games::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => $name,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( (int) $id, Games::META_STEAM_APP, (string) $appid );
		Library::forget_matches();

		return new \WP_REST_Response(
			array(
				'id'      => (int) $id,
				'editUrl' => (string) get_edit_post_link( (int) $id, 'raw' ),
			),
			201
		);
	}

	/**
	 * Refresh or unlink one member.
	 *
	 * @since 1.15.0
	 *
	 * @param \WP_REST_Request $request Request (`id` and `action` from the address).
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function member_action( \WP_REST_Request $request ) {
		$params  = $request->get_url_params();
		$user_id = (int) ( $params['id'] ?? 0 );
		if ( $user_id < 1 || '' === \clanbite_steam_get_steam_id( $user_id ) ) {
			return new \WP_Error( 'clanbite_steam_no_member', __( 'That member has not linked Steam.', 'clanbite' ), array( 'status' => 404 ) );
		}
		if ( 'unlink' === ( $params['action'] ?? '' ) ) {
			Accounts::unlink( $user_id );
		} else {
			delete_user_meta( $user_id, 'clanbite_steam_next_try' );
			Sync::queue( $user_id, 0, true );
		}

		return new \WP_REST_Response( array( 'ok' => true ) );
	}
}
