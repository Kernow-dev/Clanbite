<?php
/**
 * TEST ONLY. Never install this on a real site.
 *
 * The seed and login-switch plugin that tests/browser/fresh-install.mjs writes into a throwaway WordPress Playground (as a must-use
 * plugin). It exposes open REST routes under `zz/v1` that create sample content, enable extensions and log in as any user
 * (`?zz_as=username`). That is what a browser test needs and exactly what a live site must never have. It is not part of any release zip.
 */
add_action( 'clanbite_register_sports', function () {
	clanbite_register_sport( 'zzbasket', array( 'label' => 'Basketball', 'period' => array( 'singular' => 'Quarter', 'plural' => 'Quarters', 'count' => 4, 'minutes' => 10 ), 'actions' => array( array( 'type' => 'zz_b1', 'label' => 'Free throw', 'kind' => 'score', 'points' => 1, 'primary' => true ), array( 'type' => 'zz_b3', 'label' => 'Three', 'kind' => 'score', 'points' => 3, 'primary' => true ), array( 'type' => 'zz_foul', 'label' => 'Foul', 'kind' => 'info' ) ), 'standings' => array( 'win' => 2, 'draw' => 0, 'loss' => 0 ), 'draws' => false ) );
} );
// Test-only helpers for a throwaway preview site. Never ships.
// A test opens many tickets as one person in a minute; Support Desk's own hourly limit would stop it.
add_filter( 'clanbite_support_desk_rate_limit', '__return_zero' );
// Mail is not sent: it is kept (the last thirty) so a test can read the links in it.
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	$kept   = (array) get_option( 'zz_mails', array() );
	$kept[] = array( 'to' => $atts['to'], 'subject' => $atts['subject'], 'message' => $atts['message'] );
	update_option( 'zz_mails', array_slice( $kept, -30 ), false );
	return true;
}, 10, 2 );
// SQLite keeps database errors to itself, so write each one to the log as it happens (read before the next query clears it).
function zz_db_error() {
	global $wpdb;
	static $seen = array();
	if ( ! $wpdb || '' === (string) $wpdb->last_error || count( $seen ) >= 25 ) {
		return;
	}
	// Only the start is read: SQLite's message carries every query of the request.
	$query = substr( (string) $wpdb->last_query, 0, 600 );
	$key   = md5( $query );
	if ( isset( $seen[ $key ] ) ) {
		return;
	}
	$seen[ $key ] = true;
	error_log( 'ZZ database error: ' . preg_replace( '/\s+/', ' ', substr( strip_tags( substr( (string) $wpdb->last_error, 0, 900 ) ), 0, 220 ) ) . ' | query: ' . preg_replace( '/\s+/', ' ', $query ) );
}
// Only once the test has asked for it, so installing plugins is not slowed down.
if ( file_exists( WP_CONTENT_DIR . '/zz-watch' ) ) {
	add_filter( 'query', function ( $query ) { zz_db_error(); return $query; }, PHP_INT_MAX );
	add_action( 'shutdown', 'zz_db_error', PHP_INT_MAX );
}
if ( ! defined( 'ZZ_NO_TRANSPORT' ) ) {
add_action( 'clanbite_register_realtime_transports', function () {
	clanbite_register_realtime_transport( 'zz_fake', array( 'label' => 'Fake', 'is_ready' => '__return_true', 'publish' => function () { return true; }, 'client_handle' => 'zz-fake-client' ) );
} );
add_action( 'wp_enqueue_scripts', function () {
	wp_register_script( 'zz-fake-client', false, array( 'clanbite-realtime' ), '1', true );
	wp_add_inline_script( 'zz-fake-client', "(function(){var subs=[],sts=[];window.__zzFake={emit:function(e,d){subs.forEach(function(s){s(e,d)})},status:function(x){sts.forEach(function(cb){cb(x)})},subs:subs};window.clanbite.realtime.useConnection({subscribe:function(c,cb){window.__zzFake.channel=c;(window.__zzFake.channels=window.__zzFake.channels||[]).push(c);subs.push(cb);return function(){}},onStatus:function(cb){sts.push(cb);cb('connected')}});})();" );
}, 5 );
}
add_shortcode( 'zz_avatar', function ( $atts ) {
	$u = get_user_by( 'login', 'zzsub' );
	return $u ? clanbite_render_avatar( array( 'type' => 'player', 'id' => $u->ID, 'size' => 'medium', 'context' => 'zz', 'viewer_id' => get_current_user_id() ) ) : '';
} );
add_shortcode( 'zz_live', function () {
	clanbite_enqueue_live_refresh();
	return '<span hidden data-clanbite-live-channel="clanbite.user.' . get_current_user_id() . '" data-clanbite-live-event="zzpost" data-clanbite-live-message="Fresh things are waiting"></span><p>live page</p>';
} );
add_action( 'clanbite_register_realtime_channels', function () {
	clanbite_register_realtime_channel( 'clanbite.zz.talk.{t}', array( 'typing' => true, 'authorize' => function ( $u ) { return $u > 0; } ) );
} );
add_shortcode( 'zz_typing', function () {
	clanbite_enqueue_typing();
	wp_add_inline_script( 'clanbite-typing', "window.clanbite.typing.bind({root:document,fields:'#zzt',channel:function(){return 'clanbite.zz.talk.a';},status:function(){return document.getElementById('zzs');}});window.__zzPosts=[];var of=window.fetch;window.fetch=function(u,i){if(/realtime\\/typing/.test(String(u)))window.__zzPosts.push(String(i&&i.body));return of.apply(this,arguments);};" );
	return '<textarea id="zzt"></textarea><p id="zzs"></p>';
} );
add_shortcode( 'zz_components', function () {
	clanbite_enqueue_confirm();
	clanbite_enqueue_time();
	return '<p id="zzc">components</p>';
} );
// The preview shows the site in a frame, so the sign-in screen must allow that here.
remove_action( 'login_init', 'send_frame_options_header' );
remove_action( 'admin_init', 'send_frame_options_header' );
add_action( 'init', function () {
	if ( empty( $_GET['zz_as'] ) ) {
		return;
	}
	wp_clear_auth_cookie();
	$u = get_user_by( 'login', sanitize_user( $_GET['zz_as'] ) );
	if ( $u ) {
		wp_set_current_user( $u->ID );
		wp_set_auth_cookie( $u->ID );
	}
	wp_safe_redirect( remove_query_arg( 'zz_as' ) );
	exit;
}, 1 );

function zz_path( $url ) {
	$path = wp_make_link_relative( $url );
	return preg_replace( '#^/scope:[^/]+#', '', $path );
}

add_action( 'rest_api_init', function () {
	$open = '__return_true';
	register_rest_route( 'zz/v1', '/activate', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$out = array();
		foreach ( explode( ',', (string) $r['plugins'] ) as $p ) {
			$res       = activate_plugin( "$p/$p.php" );
			$out[ $p ] = is_wp_error( $res ) ? $res->get_error_message() : 'active';
		}
		return $out;
	} ) );
	// Switch every available extension on (or leave some off) through the same route the Extensions screen uses.
	register_rest_route( 'zz/v1', '/extensions', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		wp_set_current_user( 1 );
		$wanted = array_keys( clanbite()->extensions->get_extensions() );
		if ( $r['off'] ) {
			$wanted = array_values( array_diff( $wanted, explode( ',', (string) $r['off'] ) ) );
		}
		$req = new WP_REST_Request( 'POST', '/clanbite/v1/admin/extensions' );
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( array( 'installed' => $wanted ) ) );
		$res = rest_do_request( $req );
		delete_option( 'rewrite_rules' );
		return array( 'status' => $res->get_status(), 'asked' => $wanted, 'on' => array_keys( (array) get_option( 'clanbite_installed_extensions' ) ) );
	} ) );
	register_rest_route( 'zz/v1', '/seed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( get_option( 'zz_seeded' ) ) {
			return 'already';
		}
		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		$users = array();
		foreach ( array( 'zzalice', 'zzbob', 'zzmember' ) as $login ) {
			$users[ $login ] = username_exists( $login ) ?: wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => "$login@example.invalid" ) );
		}
		$team = function ( $title, $roles ) {
			$id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_title' => $title, 'post_status' => 'publish', 'post_author' => array_key_first( $roles ) ) );
			update_post_meta( $id, 'clanbite_team_member_roles', $roles );
			update_post_meta( $id, 'clanbite_team_allow_challenges', 1 );
			return $id;
		};
		$a = $team( 'Zz Alphas', array( $users['zzalice'] => 'admin', $users['zzmember'] => 'member' ) );
		$b = $team( 'Zz Bravos', array( $users['zzbob'] => 'admin' ) );
		foreach ( array(
			'Zz soon'     => array( 'status' => 'scheduled', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ), 'visibility' => 'public' ),
			'Zz now'      => array( 'status' => 'scheduled', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ), 'visibility' => 'public' ),
			'Zz done'     => array( 'status' => 'finished', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), 'visibility' => 'public', 'home_score' => 3, 'away_score' => 1 ),
			'Zz private'  => array( 'status' => 'scheduled', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ), 'visibility' => 'team_admins' ),
		) as $title => $meta ) {
			$m = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_title' => $title, 'post_status' => 'publish' ) );
			foreach ( $meta + array( 'home_team_id' => $a, 'away_team_id' => $b ) as $k => $v ) {
				update_post_meta( $m, "clanbite_match_$k", $v );
			}
		}
		if ( post_type_exists( 'clanbite_event' ) ) {
			$e = wp_insert_post( array( 'post_type' => 'clanbite_event', 'post_title' => 'Zz game night', 'post_status' => 'publish' ) );
			update_post_meta( $e, 'clanbite_event_scope', 'team' );
			update_post_meta( $e, 'clanbite_event_team_id', $a );
			update_post_meta( $e, 'clanbite_event_starts_at', gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) );
		}
		update_option( 'zz_seeded', 1 );
		delete_option( 'rewrite_rules' );
		return 'seeded';
	} ) );
	register_rest_route( 'zz/v1', '/urls', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		$front = array( '/' );
		if ( function_exists( 'clanbite_players_url' ) ) {
			$front[] = zz_path( clanbite_players_url() );
		}
		if ( function_exists( 'clanbite_teams_url' ) ) {
			$front[] = zz_path( clanbite_teams_url() );
			$front[] = zz_path( trailingslashit( clanbite_teams_url() ) . 'create/' );
		}
		$player = get_user_by( 'login', 'nightowl' ) ?: get_user_by( 'login', 'zzalice' ) ?: get_user_by( 'id', 1 );
		if ( function_exists( 'clanbite_get_player_profile_url' ) && clanbite_get_player_profile_url( $player->ID ) ) {
			$base    = trailingslashit( zz_path( clanbite_get_player_profile_url( $player->ID ) ) );
			$front[] = $base;
			foreach ( array_keys( (array) clanbite_get_player_subpages() ) as $slug ) {
				$front[] = $base . $slug . '/';
			}
			$front[] = $base . 'settings/';
		}
		$teams = get_posts( array( 'post_type' => 'clanbite_team', 'numberposts' => 1, 'orderby' => 'ID', 'order' => 'ASC' ) );
		if ( $teams ) {
			$base    = trailingslashit( zz_path( get_permalink( $teams[0] ) ) );
			$front[] = $base;
			if ( function_exists( 'clanbite_get_team_subpages' ) ) {
				foreach ( array_keys( (array) clanbite_get_team_subpages() ) as $slug ) {
					$front[] = $base . $slug . '/';
				}
			}
			$front[] = $base . 'events/create/';
			$front[] = $base . 'manage/';
		}
		foreach ( get_posts( array( 'post_type' => 'clanbite_match', 'numberposts' => 5, 'orderby' => 'ID', 'order' => 'DESC' ) ) as $m ) {
			$front[] = zz_path( get_permalink( $m ) );
		}
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( in_array( $type, array( 'post', 'page', 'attachment', 'clanbite_match', 'clanbite_team' ), true ) ) {
				continue;
			}
			foreach ( get_posts( array( 'post_type' => $type, 'numberposts' => 1 ) ) as $p ) {
				$front[] = zz_path( get_permalink( $p ) );
			}
		}
		// Groups: the group, its settings and a page with the create form.
		if ( post_type_exists( 'clanbite_group' ) ) {
			foreach ( get_posts( array( 'post_type' => 'clanbite_group', 'numberposts' => 1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $g ) {
				$front[] = zz_path( get_permalink( $g ) );
				$manage = function_exists( 'clanbite_groups_get_manage_url' ) ? clanbite_groups_get_manage_url( $g->ID ) : '';
				if ( $manage ) {
					$front[] = zz_path( $manage );
				}
			}
			if ( function_exists( 'wp_insert_post' ) && ! get_page_by_path( 'zz-new-group' ) ) {
				wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz new group', 'post_name' => 'zz-new-group', 'post_content' => '<!-- wp:clanbite-social/group-create-form /-->' ) );
			}
		}
		foreach ( get_pages( array( 'number' => 25 ) ) as $page ) {
			$front[] = zz_path( get_permalink( $page ) );
		}
		$admin = array( '/wp-admin/index.php', '/wp-admin/plugins.php', '/wp-admin/edit.php?post_type=clanbite_team', '/wp-admin/edit.php?post_type=clanbite_match', '/wp-admin/users.php' );
		$boot  = rest_do_request( new WP_REST_Request( 'GET', '/clanbite/v1/admin/bootstrap' ) )->get_data();
		foreach ( (array) ( $boot['tabs'] ?? array() ) as $tab ) {
			$url     = '/wp-admin/admin.php?page=clanbite&tab=' . rawurlencode( $tab['id'] );
			$admin[] = $url;
			foreach ( (array) ( $tab['subTabs'] ?? array() ) as $sub ) {
				if ( ! empty( $sub['id'] ) && 'settings' !== $sub['id'] ) {
					$admin[] = $url . '&view=' . rawurlencode( $sub['id'] );
				}
			}
		}
		$edit = array();
		foreach ( array( 'clanbite_match', 'clanbite_team' ) as $type ) {
			foreach ( get_posts( array( 'post_type' => $type, 'numberposts' => 1 ) ) as $p ) {
				$edit[] = "/wp-admin/post.php?post={$p->ID}&action=edit";
			}
		}
		return array( 'front' => array_values( array_unique( $front ) ), 'admin' => $admin, 'edit' => $edit, 'player' => $player->user_login, 'version' => clanbite()::VERSION, 'php' => PHP_VERSION, 'wp' => get_bloginfo( 'version' ), 'theme' => get_stylesheet() );
	} ) );
	register_rest_route( 'zz/v1', '/theme', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		$slug = sanitize_key( $r['slug'] );
		if ( ! wp_get_theme( $slug )->exists() ) {
			$api = themes_api( 'theme_information', array( 'slug' => $slug ) );
			if ( ! is_wp_error( $api ) ) {
				( new Theme_Upgrader( new Automatic_Upgrader_Skin() ) )->install( $api->download_link );
			}
		}
		switch_theme( $slug );
		delete_option( 'rewrite_rules' );
		return get_stylesheet();
	} ) );
	register_rest_route( 'zz/v1', '/state', array( 'permission_callback' => $open, 'callback' => function () {
		global $wpdb;
		$posts = function ( $type ) {
			return array_map( function ( $p ) { return $p->ID . ' ' . $p->post_title; }, get_posts( array( 'post_type' => $type, 'numberposts' => 4, 'orderby' => 'ID', 'order' => 'DESC', 'post_status' => 'any' ) ) );
		};
		$id = function ( $login ) { $u = get_user_by( 'login', $login ); return $u ? $u->ID : 0; };
		$owls = get_posts( array( 'post_type' => 'clanbite_team', 'title' => 'Night Owls', 'numberposts' => 1 ) );
		$events = get_posts( array( 'post_type' => 'clanbite_event', 'title' => 'Zz scrim night', 'numberposts' => 1, 'post_status' => 'any' ) );
		return array(
			'teams'   => $posts( 'clanbite_team' ),
			'events'  => $posts( 'clanbite_event' ),
			'matches' => $posts( 'clanbite_match' ),
			'online'  => get_user_meta( $id( 'nightowl' ), 'clanbite_online_visibility', true ),
			'userMeta' => array_filter( array_map( function ( $v ) { return $v[0]; }, get_user_meta( $id( 'nightowl' ) ) ), function ( $k ) { return false !== strpos( $k, 'online' ); }, ARRAY_FILTER_USE_KEY ),
			'motto'   => $owls ? get_post_meta( $owls[0]->ID, 'clanbite_team_motto', true ) : null,
			'newEvent' => $events ? array( 'id' => $events[0]->ID, 'link' => zz_path( get_permalink( $events[0] ) ), 'team' => get_post_meta( $events[0]->ID, 'clanbite_event_team_id', true ) ) : null,
			'rsvp'    => $events ? $wpdb->get_results( $wpdb->prepare( "SELECT user_id, status FROM {$wpdb->prefix}clanbite_event_rsvps WHERE event_id = %d", $events[0]->ID ), ARRAY_A ) : null,
			'vexNotes' => $wpdb->get_results( $wpdb->prepare( "SELECT type, status FROM {$wpdb->prefix}clanbite_notifications WHERE user_id = %d ORDER BY id DESC LIMIT 4", $id( 'vex' ) ), ARRAY_A ),
		);
	} ) );
	register_rest_route( 'zz/v1', '/tables', array( 'permission_callback' => $open, 'callback' => function () {
		global $wpdb;
		wp_set_current_user( 1 );
		$wpdb->suppress_errors( false );
		$m = get_posts( array( 'post_type' => 'clanbite_match', 'title' => 'Zz now', 'numberposts' => 1 ) );
		$m = $m ? $m[0]->ID : 0;
		$call = function ( $user, $method, $path, $body = null ) {
			wp_set_current_user( $user );
			$r = new WP_REST_Request( $method, "/clanbite/v1/$path" );
			if ( null !== $body ) {
				$r->set_header( 'content-type', 'application/json' );
				$r->set_body( wp_json_encode( $body ) );
			}
			$res = rest_do_request( $r );
			$data = $res->get_data();
			return array( $res->get_status(), $data['code'] ?? ( $data['score'] ?? ( $data['state'] ?? '' ) ) );
		};
		$out = array( 'version' => (int) get_option( 'clanbite_maintenance_version', get_site_option( 'clanbite_maintenance_version' ) ) );
		$out['score'] = $call( 1, 'POST', "matches/$m/events", array( 'type' => 'score', 'team' => 'home', 'points' => 2, 'tap' => 'abcdefgh1' ) );
		$out['feed']  = $call( 1, 'GET', "matches/$m/events" );
		update_option( 'clanbite_matches_settings', array( 'confirm_results' => true ) );
		$out['report1'] = $call( get_user_by( 'login', 'zzalice' )->ID, 'POST', "matches/$m/result/report", array( 'home' => 2, 'away' => 0 ) );
		$out['report2'] = $call( get_user_by( 'login', 'zzbob' )->ID, 'POST', "matches/$m/result/report", array( 'home' => 2, 'away' => 0 ) );
		$out['match'] = array( get_post_meta( $m, 'clanbite_match_status', true ), get_post_meta( $m, 'clanbite_match_home_score', true ), get_post_meta( $m, 'clanbite_match_result_state', true ) );
		$out['rows'] = array( 'events' => $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}clanbite_match_events" ), 'log' => $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}clanbite_match_result_log" ) );
		$out['dbError'] = $wpdb->last_error;
		$file = WP_CONTENT_DIR . '/debug.log';
		$out['dbErrorsLogged'] = is_readable( $file ) ? array_slice( array_values( array_unique( array_map( function ( $l ) { return substr( preg_replace( '/^\[[^\]]+\] /', '', trim( $l ) ), 0, 200 ); }, preg_grep( '/database error/i', file( $file ) ) ) ) ), 0, 5 ) : array();
		return $out;
	} ) );
	// A forum thread with a reply by someone else, for the shared "⋯" menu.
	register_rest_route( 'zz/v1', '/menuseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		// Needs Forums and Social Kit; a run with other add-ons (or none) has nothing to seed.
		if ( ! class_exists( '\\Kernowdev\\ClanbiteForums\\Forums\\Data_Access' ) || ! class_exists( '\\Kernowdev\\ClanbiteSocialKit\\Social\\Data_Access' ) ) {
			return 'skipped: Forums and Social Kit are not installed';
		}
		$D = '\\Kernowdev\\ClanbiteForums\\Forums\\Data_Access';
		$forum = $D::upsert_forum( array( 'title' => 'Zz Lounge', 'slug' => 'zz-lounge', 'visibility' => 'public', 'description' => 'A place to talk about the lounge.' ) );
		$users = array();
		foreach ( array( 'zzauthor', 'zzreader' ) as $login ) {
			$users[ $login ] = username_exists( $login ) ?: wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => "$login@example.invalid" ) );
		}
		$topic = $D::insert_topic( (int) $forum, 'Zz menu topic', 'zz-menu-topic', 'The opening post.', (int) $users['zzauthor'] );
		$topic_id = is_object( $topic ) ? (int) $topic->id : (int) $topic;
		$reply = $D::insert_reply( $topic_id, 0, 'A reply to report.', (int) $users['zzauthor'] );
		$board = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Forums', 'post_name' => 'forums', 'post_status' => 'publish', 'post_content' => '<!-- wp:clanbite-forums/forums-index /-->' ) );
		$fs    = (array) get_option( 'clanbite_forums_settings', array() );
		$fs['router_base_url'] = get_permalink( $board );
		update_option( 'clanbite_forums_settings', $fs );
		delete_option( 'rewrite_rules' );
		return array( 'topic' => zz_path( \Kernowdev\ClanbiteForums\clanbite_forums_topic_public_url( 'zz-lounge', 'zz-menu-topic', 0 ) ), 'reply' => is_object( $reply ) ? (int) $reply->id : (int) $reply, 'topicId' => $topic_id );
	} ) );
	// A feed with one post by a member, for the shared menu on posts.
	register_rest_route( 'zz/v1', '/feedmenuseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( ! class_exists( '\\Kernowdev\\ClanbiteSocialKit\\Social\\Data_Access' ) ) {
			return 'skipped: Social Kit is not installed';
		}
		$poster = username_exists( 'zzposter' ) ?: wp_insert_user( array( 'user_login' => 'zzposter', 'user_pass' => wp_generate_password(), 'user_email' => 'zzposter@example.invalid' ) );
		foreach ( array( 'zzreader', 'zzreader2' ) as $zz_login ) {
			username_exists( $zz_login ) ?: wp_insert_user( array( 'user_login' => $zz_login, 'user_pass' => wp_generate_password(), 'user_email' => $zz_login . '@example.invalid' ) );
		}
		$post   = \Kernowdev\ClanbiteSocialKit\Social\Data_Access::insert_post( array( 'author_id' => $poster, 'content' => 'Zz menu post', 'visibility' => 'public', 'post_type' => 'status' ) );
		\Kernowdev\ClanbiteSocialKit\Social\Data_Access::insert_comment( is_object( $post ) ? (int) $post->id : (int) $post, (int) $poster, 'Zz rude reply' );
		$page   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz menu feed', 'post_content' => '<!-- wp:clanbite-social/social-feed {"feedContext":"profile","profileUserId":' . (int) $poster . '} /-->' ) );
		delete_option( 'rewrite_rules' );
		return array( 'page' => zz_path( get_permalink( $page ) ), 'post' => is_object( $post ) ? (int) $post->id : $post );
	} ) );
	// A second post with two replies and (once the page counts its own visit) two views, beside the first (one reply, one view), to check "1 view" / "2 views" and "1 reply" / "2 replies".
	register_rest_route( 'zz/v1', '/pluralseed', array( 'permission_callback' => $open, 'callback' => function () {
		global $wpdb;
		wp_set_current_user( 1 );
		$poster = username_exists( 'zzposter' );
		$post   = \Kernowdev\ClanbiteSocialKit\Social\Data_Access::insert_post( array( 'author_id' => $poster, 'content' => 'Zz plural post', 'visibility' => 'public', 'post_type' => 'status' ) );
		$id     = is_object( $post ) ? (int) $post->id : (int) $post;
		\Kernowdev\ClanbiteSocialKit\Social\Data_Access::insert_comment( $id, (int) $poster, 'Zz first reply' );
		\Kernowdev\ClanbiteSocialKit\Social\Data_Access::insert_comment( $id, (int) $poster, 'Zz second reply' );
		$wpdb->update( $wpdb->prefix . 'clanbite_social_posts', array( 'views' => 1 ), array( 'id' => $id ) );
		return array( 'post' => $id );
	} ) );
	register_rest_route( 'zz/v1', '/groupurl', array( 'permission_callback' => $open, 'callback' => function () {
		$g = get_posts( array( 'post_type' => 'clanbite_group', 'numberposts' => 1, 'orderby' => 'ID', 'order' => 'DESC' ) );
		return $g ? array( 'groupUrl' => zz_path( trailingslashit( get_permalink( $g[0] ) ) ), 'settings' => zz_path( trailingslashit( get_permalink( $g[0] ) ) . 'settings/' ) ) : array();
	} ) );
	// A page with the theme's own heading, text, link and button, then Clanbite's composer and feed, to compare how they look side by side.
	register_rest_route( 'zz/v1', '/fitseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		username_exists( 'zzposter' ) ?: wp_insert_user( array( 'user_login' => 'zzposter', 'user_pass' => wp_generate_password(), 'user_email' => 'zzposter@example.invalid' ) );
		$poster = (int) username_exists( 'zzposter' );
		\Kernowdev\ClanbiteSocialKit\Social\Data_Access::insert_post( array( 'author_id' => $poster, 'actor_user_id' => $poster, 'post_type' => 'status', 'content' => 'Zz fit post', 'visibility' => 'public' ) );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz fit', 'post_name' => 'zz-fit', 'post_content' => '<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Fit check</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Some body text with <a href="#zz">a theme link</a>.</p><!-- /wp:paragraph --><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Core button</a></div><!-- /wp:button --></div><!-- /wp:buttons --><!-- wp:clanbite-social/social-composer /--><!-- wp:clanbite-social/social-feed {"feedContext":"profile","profileUserId":' . $poster . '} /-->' ) );
		delete_option( 'rewrite_rules' );
		return array( 'page' => zz_path( get_permalink( $page ) ) );
	} ) );
	// A shop product with a review by one member, for a second member to report.
	register_rest_route( 'zz/v1', '/shopreviewseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		foreach ( array( 'zzposter', 'zzreader' ) as $zz_login ) {
			username_exists( $zz_login ) ?: wp_insert_user( array( 'user_login' => $zz_login, 'user_pass' => wp_generate_password(), 'user_email' => $zz_login . '@example.invalid' ) );
		}
		$settings = (array) get_option( 'clanbite_shop_settings', array() );
		$settings['reviews_enabled'] = true;
		update_option( 'clanbite_shop_settings', $settings );
		\Kernowdev\ClanbiteShop\Pages::ensure();
		$product = wp_insert_post( array( 'post_type' => 'cs_product', 'post_title' => 'Zz Sticker', 'post_status' => 'publish', 'post_content' => 'A sticker.' ) );
		foreach ( array( 'cs_regular_price' => '500', 'cs_virtual' => '1', 'cs_type' => 'simple' ) as $k => $v ) {
			update_post_meta( $product, $k, $v );
		}
		$review = wp_insert_comment( array( 'comment_post_ID' => $product, 'comment_type' => 'cs_review', 'comment_content' => 'Zz rude review', 'user_id' => (int) username_exists( 'zzposter' ), 'comment_author' => 'zzposter', 'comment_approved' => 1 ) );
		update_comment_meta( $review, 'cs_rating', 2 );
		delete_option( 'rewrite_rules' );
		return array( 'product' => zz_path( get_permalink( $product ) ), 'review' => (int) $review );
	} ) );
	// Pages that carry structured data: a product with a review, its category, a help article and its category (when those add-ons are on).
	// Sports: choose a sport for the site, create a live match between the two seeded teams, and a page with a league table.
	register_rest_route( 'zz/v1', '/sportsseed', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		wp_set_current_user( 1 );
		$sport = sanitize_key( (string) $r['sport'] );
		$set   = (array) get_option( 'clanbite_matches_settings', array() );
		if ( '' !== $sport && 'default' !== $sport ) {
			$set['sport'] = $sport;
		} else {
			unset( $set['sport'] );
		}
		update_option( 'clanbite_matches_settings', $set );
		$find = static fn( string $t ): int => (int) ( get_posts( array( 'post_type' => 'clanbite_team', 'title' => $t, 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0 );
		$a    = $find( 'Zz Alphas' );
		$b    = $find( 'Zz Bravos' );
		$m    = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_status' => 'publish', 'post_title' => 'Zz sport ' . ( $sport ?: 'default' ) ) );
		foreach ( array( 'home_team_id' => $a, 'away_team_id' => $b, 'status' => 'live', 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ) ) as $k => $v ) {
			update_post_meta( $m, "clanbite_match_$k", $v );
		}
		$page = (int) get_option( 'zz_sports_page' );
		if ( ! $page ) {
			$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz table', 'post_name' => 'zz-table', 'post_content' => '<!-- wp:clanbite/league-table /-->' ) );
			update_option( 'zz_sports_page', $page );
		}
		return array( 'sport' => clanbite_get_active_sport()['slug'], 'match' => $m, 'url' => zz_path( get_permalink( $m ) ), 'table' => zz_path( get_permalink( $page ) ), 'sports' => count( clanbite_get_sports() ) );
	} ) );
	// A competition with two seasons (2025/26 current), one finished match in each, and a page with two tables of it.
	register_rest_route( 'zz/v1', '/compseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		$tax  = 'clanbite_competition';
		$mk   = static function ( string $name, int $parent = 0 ) use ( $tax ): int {
			$r = wp_insert_term( $name, $tax, array( 'parent' => $parent ) );
			return is_wp_error( $r ) ? (int) $r->get_error_data() : (int) $r['term_id'];
		};
		$comp = $mk( 'Zz Premiership' );
		$old  = $mk( '2024/25', $comp );
		$new  = $mk( '2025/26', $comp );
		update_term_meta( $new, 'clanbite_competition_current', true );
		$find = static fn( string $t ): int => (int) ( get_posts( array( 'post_type' => 'clanbite_team', 'title' => $t, 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0 );
		$a    = $find( 'Zz Alphas' );
		$b    = $find( 'Zz Bravos' );
		$ids  = array();
		foreach ( array( array( $old, 2, 0 ), array( $new, 3, 1 ) ) as $i => $row ) {
			$m = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_status' => 'publish', 'post_title' => 'Zz comp match ' . $i ) );
			foreach ( array( 'home_team_id' => $a, 'away_team_id' => $b, 'status' => 'finished', 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - ( 9 - $i ) * DAY_IN_SECONDS ), 'home_score' => $row[1], 'away_score' => $row[2], 'sport' => 'esports' ) as $k => $v ) {
				update_post_meta( $m, "clanbite_match_$k", $v );
			}
			wp_set_object_terms( $m, array( $row[0] ), $tax );
			$ids[] = $m;
		}
		$content = '<!-- wp:clanbite/league-table {"source":"matches","competitionId":' . $comp . '} /--><!-- wp:clanbite/league-table {"source":"matches","competitionId":' . $comp . ',"competitionCurrent":true} /-->';
		$page    = (int) get_option( 'zz_comp_page' );
		if ( $page ) {
			wp_update_post( array( 'ID' => $page, 'post_content' => $content ) );
		} else {
			$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz seasons', 'post_name' => 'zz-seasons', 'post_content' => $content ) );
			update_option( 'zz_comp_page', $page );
		}
		return array( 'page' => zz_path( get_permalink( $page ) ), 'edit' => '/wp-admin/post.php?post=' . $page . '&action=edit', 'term' => '/wp-admin/term.php?taxonomy=' . $tax . '&tag_ID=' . $new . '&post_type=clanbite_match', 'competition' => $comp, 'season' => $new, 'matches' => $ids );
	} ) );
	// Full time for a match, through the real event code (the scorer's own Full time button also reloads the page).
	register_rest_route( 'zz/v1', '/sportsend', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		wp_set_current_user( 1 );
		$m = (int) $r['match'];
		$res = clanbite_matches_add_event( $m, array( 'type' => 'match_end' ), 'official', 'end' . $m );
		return array( 'ok' => ! is_wp_error( $res ), 'error' => is_wp_error( $res ) ? $res->get_error_message() : '', 'status' => get_post_meta( $m, 'clanbite_match_status', true ), 'decided' => get_post_meta( $m, 'clanbite_match_decided', true ) );
	} ) );
	// The sport the site plays now, and the sport a match is pinned to (empty until it starts).
	register_rest_route( 'zz/v1', '/sportsget', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		wp_set_current_user( 1 );
		$m = (int) $r['match'];
		return array( 'site' => clanbite_get_active_sport()['slug'], 'saved' => ( (array) get_option( 'clanbite_matches_settings', array() ) )['sport'] ?? '', 'match' => $m ? (string) get_post_meta( $m, 'clanbite_match_sport', true ) : null, 'sets' => $m ? (string) get_post_meta( $m, 'clanbite_match_sets', true ) : null );
	} ) );
	// Play a rugby match through the real event code, so the league table has bonus points to show: Alphas five tries to Bravos' four.
	register_rest_route( 'zz/v1', '/sportsplay', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		wp_set_current_user( 1 );
		$m = (int) $r['match'];
		$n = 0;
		foreach ( array( array( 'try', 'home', 5 ), array( 'conversion', 'home', 5 ), array( 'try', 'away', 4 ), array( 'penalty_goal', 'away', 3 ) ) as $tap ) {
			for ( $i = 0; $i < $tap[2]; $i++ ) {
				clanbite_matches_add_event( $m, array( 'type' => $tap[0], 'team' => $tap[1] ), 'official', 'sp' . $m . '_' . ( ++$n ) );
			}
		}
		update_post_meta( $m, 'clanbite_match_status', 'finished' );
		return array( get_post_meta( $m, 'clanbite_match_home_score', true ), get_post_meta( $m, 'clanbite_match_away_score', true ) );
	} ) );
	// First-run feedback: a player with no team to invite, pages with an events calendar (no team set, and one chosen), and an event with a
	// four-line address, all on the seeded teams.
	register_rest_route( 'zz/v1', '/firstrunseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		$find = static fn( string $t ): int => (int) ( get_posts( array( 'post_type' => 'clanbite_team', 'title' => $t, 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0 );
		$a    = $find( 'Zz Alphas' );
		if ( ! username_exists( 'zzfreeagent' ) ) {
			wp_insert_user( array( 'user_login' => 'zzfreeagent', 'user_pass' => wp_generate_password(), 'user_email' => 'zzfreeagent@example.invalid' ) );
		}
		$page = static function ( string $slug, string $content ): string {
			$existing = get_page_by_path( $slug );
			$id       = $existing ? $existing->ID : wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $slug, 'post_name' => $slug, 'post_content' => $content ) );
			return zz_path( get_permalink( $id ) );
		};
		$event = (int) ( get_posts( array( 'post_type' => 'clanbite_event', 'title' => 'Zz game night', 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0 );
		if ( $event ) {
			update_post_meta( $event, 'clanbite_event_address_line1', 'Line one' );
			update_post_meta( $event, 'clanbite_event_address_line2', 'Line two' );
			update_post_meta( $event, 'clanbite_event_address_locality', 'Town' );
			update_post_meta( $event, 'clanbite_event_address_country', 'Country' );
		}
		return array(
			'mode'    => clanbite_teams_get_team_mode(),
			'team'    => trailingslashit( zz_path( get_permalink( $a ) ) ),
			'cal'     => $page( 'zz-cal', '<!-- wp:clanbite/event-calendar /-->' ),
			'calpick' => $page( 'zz-cal-pick', '<!-- wp:clanbite/event-calendar {"teamId":' . $a . '} /-->' ),
			// Events are not public posts: a team's event has its page under the team's Events tab.
			'event'   => $event ? trailingslashit( zz_path( get_permalink( $a ) ) ) . 'events/' . $event . '/' : '',
			'teams'   => count( get_posts( array( 'post_type' => 'clanbite_team', 'numberposts' => 5, 'fields' => 'ids' ) ) ),
		);
	} ) );
	// A match Alphas win 2-1 against Bravos, finished the way the editor does it (the result is recorded as this request ends).
	register_rest_route( 'zz/v1', '/firstrunfinish', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		$find = static fn( string $t ): int => (int) ( get_posts( array( 'post_type' => 'clanbite_team', 'title' => $t, 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0 );
		$m    = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_status' => 'publish', 'post_title' => 'Zz record' ) );
		foreach ( array( 'home_team_id' => $find( 'Zz Alphas' ), 'away_team_id' => $find( 'Zz Bravos' ), 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ), 'home_score' => 2, 'away_score' => 1, 'status' => 'finished' ) as $k => $v ) {
			update_post_meta( $m, "clanbite_match_$k", $v );
		}
		return array( 'match' => $m );
	} ) );
	register_rest_route( 'zz/v1', '/firstrunrecord', array( 'permission_callback' => $open, 'callback' => function () {
		$find = static fn( string $t ): int => (int) ( get_posts( array( 'post_type' => 'clanbite_team', 'title' => $t, 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0 );
		$rec  = static fn( int $id ): string => implode( '-', array( (int) get_post_meta( $id, 'clanbite_team_wins', true ), (int) get_post_meta( $id, 'clanbite_team_losses', true ), (int) get_post_meta( $id, 'clanbite_team_draws', true ) ) );
		return array( 'alphas' => $rec( $find( 'Zz Alphas' ) ), 'bravos' => $rec( $find( 'Zz Bravos' ) ) );
	} ) );
	register_rest_route( 'zz/v1', '/schemaseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		$out = array();
		if ( class_exists( '\\Kernowdev\\ClanbiteShop\\Pages' ) ) {
			$settings = (array) get_option( 'clanbite_shop_settings', array() );
			$settings['reviews_enabled'] = true;
			$settings['currency']        = 'GBP';
			update_option( 'clanbite_shop_settings', $settings );
			\Kernowdev\ClanbiteShop\Pages::ensure();
			$term = wp_insert_term( 'Zz Merch', 'cs_product_cat' );
			$term = is_wp_error( $term ) ? (int) $term->get_error_data() : (int) $term['term_id'];
			$product = wp_insert_post( array( 'post_type' => 'cs_product', 'post_title' => 'Zz Seo Hoodie', 'post_status' => 'publish', 'post_content' => 'A warm hoodie for long scrim nights.', 'post_excerpt' => 'A warm hoodie.' ) );
			foreach ( array( 'cs_regular_price' => '4500', 'cs_sale_price' => '3500', 'cs_sku' => 'ZZ-HOOD', 'cs_type' => 'simple' ) as $k => $v ) {
				update_post_meta( $product, $k, $v );
			}
			wp_set_object_terms( $product, array( $term ), 'cs_product_cat' );
			$review = wp_insert_comment( array( 'comment_post_ID' => $product, 'comment_type' => 'cs_review', 'comment_content' => 'Zz lovely hoodie', 'comment_author' => 'Rook', 'comment_approved' => 1 ) );
			update_comment_meta( $review, 'cs_rating', 5 );
			\Kernowdev\ClanbiteShop\Reviews\Reviews::refresh( $product );
			$out['product']  = zz_path( get_permalink( $product ) );
			$out['category'] = zz_path( get_term_link( $term, 'cs_product_cat' ) );
			$out['shop']     = zz_path( \Kernowdev\ClanbiteShop\Pages::url( 'shop' ) );
			$out['cart']     = zz_path( \Kernowdev\ClanbiteShop\Pages::url( 'cart' ) );
		}
		if ( post_type_exists( 'clanbite_sd_article' ) ) {
			$term    = wp_insert_term( 'Zz Help', 'clanbite_sd_article_cat' );
			$term    = is_wp_error( $term ) ? (int) $term->get_error_data() : (int) $term['term_id'];
			$article = wp_insert_post( array( 'post_type' => 'clanbite_sd_article', 'post_title' => 'Zz How to reset', 'post_status' => 'publish', 'post_content' => 'Open settings and choose reset.', 'post_author' => 1 ) );
			wp_set_object_terms( $article, array( $term ), 'clanbite_sd_article_cat' );
			$out['article']     = zz_path( get_permalink( $article ) );
			$out['articlecat']  = zz_path( get_term_link( $term, 'clanbite_sd_article_cat' ) );
		}
		delete_option( 'rewrite_rules' );
		return $out;
	} ) );
	// Run the scheduled jobs that are due (a throwaway site has no real cron).
	register_rest_route( 'zz/v1', '/runcron', array( 'permission_callback' => $open, 'callback' => function () {
		$ran = 0;
		foreach ( (array) _get_cron_array() as $when => $hooks ) {
			if ( $when > time() ) {
				continue;
			}
			foreach ( $hooks as $hook => $events ) {
				foreach ( $events as $key => $event ) {
					wp_unschedule_event( $when, $hook, $event['args'] );
					do_action_ref_array( $hook, $event['args'] );
					++$ran;
				}
			}
		}
		return array( 'ran' => $ran );
	} ) );
	// Change one Support Desk setting (for example `require_purchase`).
	register_rest_route( 'zz/v1', '/sdsetting', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		$settings                    = (array) get_option( 'clanbite_support_desk_settings', array() );
		$settings[ (string) $r['key'] ] = (bool) (int) $r['value'];
		update_option( 'clanbite_support_desk_settings', $settings );
		return $settings;
	} ) );
	// Shop purchases for Support Desk: real products and orders made through the Shop's own code, and topics that need a purchase.
	register_rest_route( 'zz/v1', '/sdshopseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( ! class_exists( '\\Kernowdev\\ClanbiteShop\\Orders\\Orders' ) || ! class_exists( '\\Kernowdev\\ClanbiteSupportDesk\\Topics\\Topics' ) ) {
			return array( 'error' => 'Shop and Support Desk are both needed' );
		}
		global $wpdb;
		$O = '\\Kernowdev\\ClanbiteShop\\Orders\\Orders';
		\Kernowdev\ClanbiteShop\Pages::ensure();
		$make = function ( $login ) {
			return username_exists( $login ) ?: wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.invalid', 'role' => 'subscriber' ) );
		};
		$buyer    = (int) $make( 'zzbuyer' );
		$outsider = (int) $make( 'zzoutsider' );
		$product  = function ( $title, $type, $price ) {
			$id = wp_insert_post( array( 'post_type' => 'cs_product', 'post_title' => $title, 'post_status' => 'publish', 'post_content' => $title . '.' ) );
			update_post_meta( $id, 'cs_type', $type );
			update_post_meta( $id, 'cs_regular_price', (string) $price );
			return (int) $id;
		};
		$p_head = $product( 'Zz Headset', 'simple', 1999 );
		$p_memb = $product( 'Zz Membership', 'subscription', 500 );
		$p_ref  = $product( 'Zz Refunded Thing', 'simple', 700 );
		$p_pend = $product( 'Zz Unpaid Thing', 'simple', 800 );
		$p_gst  = $product( 'Zz Guest Item', 'simple', 900 );
		$order  = function ( $user, $email, $pid, $name, $type, $price, $state ) use ( $O ) {
			$o = $O::create( array( 'user_id' => $user, 'email' => $email, 'currency' => 'GBP', 'money_subtotal' => $price, 'money_total' => $price, 'items' => array( array( 'product_id' => $pid, 'name' => $name, 'type' => $type, 'unit_money' => $price, 'line_subtotal' => $price, 'line_total' => $price ) ) ) );
			if ( is_wp_error( $o ) ) {
				return 0;
			}
			if ( 'pending' !== $state ) {
				$o = $O::mark_paid( $o, 'zz', 'zz' . wp_rand( 1000, 9999 ) );
				$o = $O::set_status( $o, 'completed' );
				if ( 'refunded' === $state ) {
					$O::set_status( $o, 'refunded' );
				}
			}
			return (int) ( is_object( $o ) ? $o->id() : 0 );
		};
		$o_head = $order( $buyer, 'zzbuyer@example.invalid', $p_head, 'Zz Headset', 'simple', 1999, 'paid' );
		$o_memb = $order( $buyer, 'zzbuyer@example.invalid', $p_memb, 'Zz Membership', 'subscription', 500, 'paid' );
		$o_ref  = $order( $buyer, 'zzbuyer@example.invalid', $p_ref, 'Zz Refunded Thing', 'simple', 700, 'refunded' );
		$o_pend = $order( $buyer, 'zzbuyer@example.invalid', $p_pend, 'Zz Unpaid Thing', 'simple', 800, 'pending' );
		$o_gst  = $order( 0, 'zzguestbuyer@example.invalid', $p_gst, 'Zz Guest Item', 'simple', 900, 'paid' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A throwaway site.
		$wpdb->insert( $wpdb->prefix . 'clanbite_shop_subscriptions', array( 'user_id' => $buyer, 'order_id' => $o_memb, 'product_id' => $p_memb, 'status' => 'active', 'created_gmt' => gmdate( 'Y-m-d H:i:s' ) ) );
		$T      = '\\Kernowdev\\ClanbiteSupportDesk\\Topics\\Topics';
		$t_prod = $T::save( array( 'name' => 'Zz Headset support', 'active' => true, 'access_mode' => 'products', 'products' => array( 'clanbite_shop:' . $p_head ), 'fields' => array( array( 'key' => 'steps', 'label' => 'Steps to repeat', 'type' => 'textarea', 'required' => true ) ) ) );
		$t_any  = $T::save( array( 'name' => 'Zz Any purchase support', 'active' => true, 'allow_guests' => true, 'access_mode' => 'purchase', 'fields' => array( array( 'key' => 'steps', 'label' => 'Steps to repeat', 'type' => 'textarea', 'required' => true ) ) ) );
		// A topic on the default access: the site-wide "customers only" setting applies to it (an open topic is exempt).
		$t_def  = $T::save( array( 'name' => 'Zz Default access support', 'active' => true, 'access_mode' => 'default', 'fields' => array( array( 'key' => 'steps', 'label' => 'Steps to repeat', 'type' => 'textarea', 'required' => true ) ) ) );
		$t_sub  = $T::save( array( 'name' => 'Zz Members support', 'active' => true, 'access_mode' => 'subscription', 'fields' => array( array( 'key' => 'steps', 'label' => 'Steps to repeat', 'type' => 'textarea', 'required' => true ) ) ) );
		\Kernowdev\ClanbiteSupportDesk\Purchases\Registry::flush();
		delete_option( 'rewrite_rules' );
		$S   = '\\Kernowdev\\ClanbiteSupportDesk\\Pages';
		$new = fn( $topic, $extra = array() ) => zz_path( add_query_arg( array_merge( array( 'sd' => 'new', 'sd_topic' => $topic ), $extra ), $S::url( 'support' ) ) );
		return array(
			'buyer' => $buyer, 'outsider' => $outsider,
			'o_head' => $o_head, 'o_memb' => $o_memb, 'o_ref' => $o_ref, 'o_pend' => $o_pend, 'o_gst' => $o_gst,
			't_prod' => $t_prod, 't_any' => $t_any, 't_sub' => $t_sub, 't_def' => $t_def,
			'chooser'   => zz_path( add_query_arg( 'sd', 'new', $S::url( 'support' ) ) ),
			'prod_form' => $new( $t_prod ),
			'any_form'  => $new( $t_any ),
			'sub_form'  => $new( $t_sub ),
			'def_form'  => $new( $t_def ),
			'pre_form'  => $new( $t_prod, array( 'sd_purchase' => 'clanbite_shop|' . $o_head ) ),
			'orders'    => zz_path( \Kernowdev\ClanbiteShop\Account\Purchases::url( 'orders' ) ),
		);
	} ) );
	register_rest_route( 'zz/v1', '/mails', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		$mails = (array) get_option( 'zz_mails', array() );
		if ( $r['clear'] ) {
			delete_option( 'zz_mails' );
		}
		return $mails;
	} ) );
	// More Support Desk tickets for the actions that change them (merge, hide, block, bulk), and a second customer.
	register_rest_route( 'zz/v1', '/sd2seed', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		wp_set_current_user( 1 );
		$make = function ( $login ) {
			return username_exists( $login ) ?: wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.invalid', 'role' => 'subscriber' ) );
		};
		$reader = (int) $make( 'zzreader' );
		$other  = (int) $make( 'zzother' );
		$topic  = (int) $r['topic'];
		$W      = '\\Kernowdev\\ClanbiteSupportDesk\\Tickets\\Workflow';
		$P      = '\\Kernowdev\\ClanbiteSupportDesk\\Pages';
		$new    = function ( $who, $subject, $body ) use ( $W, $topic ) {
			$x = $W::create( new \Kernowdev\ClanbiteSupportDesk\Access\Viewer( $who ), array( 'topic' => $topic, 'subject' => $subject, 'body' => $body, 'fields' => array( 'steps' => 'Zz steps' ) ) );
			return is_array( $x ) ? (int) $x['ticket_id'] : 0;
		};
		$out = array( 'other' => $other );
		foreach ( array( 'attach' => array( $reader, 'Zz attachment ticket' ), 'actions' => array( $reader, 'Zz staff actions ticket' ), 'merge' => array( $reader, 'Zz merge source ticket' ), 'blocked' => array( $other, 'Zz other customer ticket' ), 'bulk1' => array( $reader, 'Zz bulk one' ), 'bulk2' => array( $reader, 'Zz bulk two' ) ) as $key => $spec ) {
			$id = $new( $spec[0], $spec[1], 'Zz body of ' . $key );
			$out[ $key ]               = $id;
			$out[ $key . '_c' ]        = zz_path( $P::ticket_url( $id, 'requester' ) );
			$out[ $key . '_s' ]        = zz_path( $P::ticket_url( $id, 'staff' ) );
		}
		return $out;
	} ) );
	// Support Desk: a customer, an agent, a topic with a required field, tickets in several states, a private note and a canned reply.
	register_rest_route( 'zz/v1', '/sdseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( ! class_exists( '\\Kernowdev\\ClanbiteSupportDesk\\Tickets\\Workflow' ) ) {
			return array( 'error' => 'Support Desk is not active' );
		}
		$ns = '\\Kernowdev\\ClanbiteSupportDesk\\';
		// Guests may open tickets (a site owner switches this on in the Support Desk settings).
		$sd_settings = (array) get_option( 'clanbite_support_desk_settings', array() );
		$sd_settings['allow_guests'] = true;
		update_option( 'clanbite_support_desk_settings', $sd_settings );
		\Kernowdev\ClanbiteSupportDesk\Pages::ensure();
		$make = function ( $login ) {
			return username_exists( $login ) ?: wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.invalid', 'role' => 'subscriber' ) );
		};
		$customer = (int) $make( 'zzreader' );
		$agent    = (int) $make( 'zzagent' );
		\Kernowdev\ClanbiteSupportDesk\Access\Roles::set( $agent, 'agent' );
		$topic = \Kernowdev\ClanbiteSupportDesk\Topics\Topics::save( array( 'name' => 'Zz Account help', 'active' => true, 'allow_guests' => true, 'access_mode' => 'open', 'fields' => array( array( 'key' => 'steps', 'label' => 'Steps to repeat', 'type' => 'textarea', 'required' => true ) ) ) );
		$viewer = fn( $id ) => new \Kernowdev\ClanbiteSupportDesk\Access\Viewer( $id );
		$W      = '\\Kernowdev\\ClanbiteSupportDesk\\Tickets\\Workflow';
		$one    = $W::create( $viewer( $customer ), array( 'topic' => $topic, 'subject' => 'Zz cannot sign in', 'body' => 'Zz customer first message.', 'fields' => array( 'steps' => 'Zz step one then step two' ) ) );
		$tid    = is_array( $one ) ? (int) $one['ticket_id'] : 0;
		$W::reply( $viewer( 1 ), $tid, array( 'body' => 'Zz public staff reply.', 'status' => 'pending' ) );
		$W::reply( $viewer( 1 ), $tid, array( 'body' => 'Zz PRIVATE staff note.', 'kind' => 'note' ) );
		$W::reply( $viewer( $customer ), $tid, array( 'body' => 'Zz customer follow-up.' ) );
		$W::assign( $viewer( 1 ), $tid, $agent );
		$two  = $W::create( $viewer( $customer ), array( 'topic' => $topic, 'subject' => 'Zz solved question', 'body' => 'Zz second ticket body.', 'fields' => array( 'steps' => 'Zz it worked' ) ) );
		$tid2 = is_array( $two ) ? (int) $two['ticket_id'] : 0;
		$W::set_status( $viewer( 1 ), $tid2, 'solved' );
		\Kernowdev\ClanbiteSupportDesk\Tickets\Canned::save( 1, array( 'title' => 'Zz greeting', 'body' => 'Hello from Zz support.', 'shared' => true ) );
		delete_option( 'rewrite_rules' );
		$P = '\\Kernowdev\\ClanbiteSupportDesk\\Pages';
		return array(
			'customer' => $customer, 'agent' => $agent, 'topic' => $topic, 'ticket' => $tid, 'solved' => $tid2,
			'support'  => zz_path( $P::url( 'support' ) ),
			'staff'    => zz_path( $P::url( 'staff' ) ),
			'new'      => zz_path( add_query_arg( array( 'sd' => 'new', 'sd_topic' => $topic ), $P::url( 'support' ) ) ),
			'cticket'  => zz_path( $P::ticket_url( $tid, 'requester' ) ),
			'csolved'  => zz_path( $P::ticket_url( $tid2, 'requester' ) ),
			'sticket'  => zz_path( $P::ticket_url( $tid, 'staff' ) ),
			'reports'  => zz_path( add_query_arg( 'sd', 'reports', $P::url( 'staff' ) ) ),
			'canned'   => zz_path( add_query_arg( 'sd', 'canned', $P::url( 'staff' ) ) ),
			'missing'  => zz_path( $P::ticket_url( 999999, 'requester' ) ),
		);
	} ) );
	// A feed post with a photo (clicking the photo opens the post popup), on a page showing that member's feed.
	register_rest_route( 'zz/v1', '/popupseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		foreach ( array( 'zzposter', 'zzreader' ) as $zz_login ) {
			username_exists( $zz_login ) ?: wp_insert_user( array( 'user_login' => $zz_login, 'user_pass' => wp_generate_password(), 'user_email' => $zz_login . '@example.invalid' ) );
		}
		$poster = (int) username_exists( 'zzposter' );
		$bits = wp_upload_bits( 'zz-popup.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mP8z8BQz0AEYBxVSF+FABJADveWkH6oAAAAAElFTkSuQmCC' ) );
		$att  = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'zz photo', 'post_status' => 'inherit', 'post_author' => $poster ), $bits['file'] );
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $bits['file'] ) );
		$post = \Kernowdev\ClanbiteSocialKit\Social\Data_Access::insert_post( array( 'author_id' => $poster, 'actor_user_id' => $poster, 'post_type' => 'status', 'content' => 'Zz photo post', 'visibility' => 'public' ) );
		$pid  = is_object( $post ) ? (int) $post->id : (int) $post;
		\Kernowdev\ClanbiteSocialKit\Social\Data_Access::insert_post_media_rows( $pid, array( (int) $att ) );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz photo feed', 'post_name' => 'zz-photo-feed', 'post_content' => '<!-- wp:clanbite-social/social-feed {"feedContext":"profile","profileUserId":' . $poster . '} /-->' ) );
		delete_option( 'rewrite_rules' );
		return array( 'page' => zz_path( get_permalink( $page ) ), 'post' => $pid );
	} ) );
	// A group with a manager, a member who wrote a post in it, two readers, and a page with the Reports queue block.
	register_rest_route( 'zz/v1', '/queueseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( ! class_exists( '\\Kernowdev\\ClanbiteSocialKit\\Social\\Data_Access' ) ) {
			return 'skipped: Social Kit is not installed';
		}
		foreach ( array( 'zzposter', 'zzmember', 'zzreader', 'zzreader2' ) as $zz_login ) {
			username_exists( $zz_login ) ?: wp_insert_user( array( 'user_login' => $zz_login, 'user_pass' => wp_generate_password(), 'user_email' => $zz_login . '@example.invalid' ) );
		}
		update_option( 'clanbite_social_kit_groups_enabled', true );
		$D = '\\Kernowdev\\ClanbiteSocialKit\\Groups\\Group_Data_Access';
		$g = $D::create_group( array( 'name' => 'Zz Group', 'description' => 'A group.', 'creator_id' => (int) username_exists( 'zzposter' ), 'join_mode' => 'open' ) );
		if ( is_wp_error( $g ) ) { return array( 'error' => $g->get_error_message() ); }
		foreach ( array( 'zzmember', 'zzreader', 'zzreader2' ) as $zz_login ) { $D::set_member_role( (int) $g, (int) username_exists( $zz_login ), 'member' ); }
		$post = \Kernowdev\ClanbiteSocialKit\Social\Data_Access::insert_post( array( 'author_id' => (int) username_exists( 'zzmember' ), 'actor_user_id' => (int) username_exists( 'zzmember' ), 'post_type' => 'status', 'content' => '<p>Zz group post</p>', 'visibility' => 'group', 'group_id' => (int) $g ) );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz reports', 'post_name' => 'zz-reports', 'post_content' => '<!-- wp:clanbite/reports-queue /-->' ) );
		delete_option( 'rewrite_rules' );
		return array( 'group' => (int) $g, 'post' => is_object( $post ) ? (int) $post->id : (int) $post, 'queuePage' => (int) $page );
	} ) );
	register_rest_route( 'zz/v1', '/communitymod', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		$o = (array) get_option( 'clanbite_general_settings', array() );
		$o['reports_community_moderators'] = '1' === (string) $r->get_param( 'on' );
		update_option( 'clanbite_general_settings', $o );
		return array( 'on' => $o['reports_community_moderators'] );
	} ) );
	// Just a group with a manager and a reader, for the group pages.
	register_rest_route( 'zz/v1', '/groupseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		foreach ( array( 'zzposter', 'zzreader' ) as $zz_login ) {
			username_exists( $zz_login ) ?: wp_insert_user( array( 'user_login' => $zz_login, 'user_pass' => wp_generate_password(), 'user_email' => $zz_login . '@example.invalid' ) );
		}
		update_option( 'clanbite_social_kit_groups_enabled', true );
		$g = \Kernowdev\ClanbiteSocialKit\Groups\Group_Data_Access::create_group( array( 'name' => 'Zz Group', 'description' => 'A group.', 'creator_id' => username_exists( 'zzposter' ), 'join_mode' => 'open' ) );
		if ( is_wp_error( $g ) ) {
			return array( 'error' => $g->get_error_message() );
		}
		delete_option( 'rewrite_rules' );
		return array( 'group' => (int) $g, 'groupUrl' => zz_path( get_permalink( (int) $g ) ), 'settings' => zz_path( trailingslashit( get_permalink( (int) $g ) ) . 'settings/' ) );
	} ) );
	// A group (with a manager), a page with the group create form, and a forum thread, for the form audit.
	register_rest_route( 'zz/v1', '/formsseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		$poster = username_exists( 'zzposter' ) ?: wp_insert_user( array( 'user_login' => 'zzposter', 'user_pass' => wp_generate_password(), 'user_email' => 'zzposter@example.invalid' ) );
		username_exists( 'zzreader' ) ?: wp_insert_user( array( 'user_login' => 'zzreader', 'user_pass' => wp_generate_password(), 'user_email' => 'zzreader@example.invalid' ) );
		update_option( 'clanbite_social_kit_groups_enabled', true );
		$out = array( 'user' => 'zzposter' );
		$g = \Kernowdev\ClanbiteSocialKit\Groups\Group_Data_Access::create_group( array( 'name' => 'Zz Group', 'description' => 'A group.', 'creator_id' => $poster, 'join_mode' => 'open' ) );
		$out['group'] = is_wp_error( $g ) ? $g->get_error_message() : (int) $g;
		if ( ! is_wp_error( $g ) ) {
			$out['groupUrl'] = zz_path( get_permalink( (int) $g ) );
			$out['settings'] = zz_path( trailingslashit( get_permalink( (int) $g ) ) . 'settings/' );
		}
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz new group', 'post_name' => 'zz-new-group', 'post_content' => '<!-- wp:clanbite-social/group-create-form /-->' ) );
		$out['create'] = zz_path( get_permalink( $page ) );
		$D = '\\Kernowdev\\ClanbiteForums\\Forums\\Data_Access';
		$forum = $D::upsert_forum( array( 'title' => 'Zz Lounge', 'slug' => 'zz-lounge', 'visibility' => 'public' ) );
		$board = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Forums', 'post_name' => 'forums', 'post_status' => 'publish', 'post_content' => '<!-- wp:clanbite-forums/forums-index /-->' ) );
		$fs = (array) get_option( 'clanbite_forums_settings', array() );
		$fs['router_base_url'] = get_permalink( $board );
		update_option( 'clanbite_forums_settings', $fs );
		$out['forum'] = zz_path( \Kernowdev\ClanbiteForums\clanbite_forums_topic_public_url( 'zz-lounge', 'x', 0 ) );
		$out['board'] = zz_path( get_permalink( $board ) );
		delete_option( 'rewrite_rules' );
		return $out;
	} ) );
	register_rest_route( 'zz/v1', '/dbgcreate', array( 'permission_callback' => $open, 'callback' => function () {
		$u = get_user_by( 'login', 'zzbob' );
		wp_set_current_user( $u ? $u->ID : 1 );
		$html = render_block( array( 'blockName' => 'clanbite/team-create-link', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
		return array(
			'mode'     => function_exists( 'clanbite_teams_get_team_mode' ) ? clanbite_teams_get_team_mode() : 'no function',
			'can'      => function_exists( 'clanbite_teams_user_can_create_team' ) ? clanbite_teams_user_can_create_team() : 'no function',
			'user'     => get_current_user_id(),
			'registered' => \WP_Block_Type_Registry::get_instance()->is_registered( 'clanbite/team-create-link' ),
			'html'     => $html,
			'template' => ( get_block_template( 'clanbite//archive-clanbite_team' ) ? substr( get_block_template( 'clanbite//archive-clanbite_team' )->content, 0, 60 ) : 'none' ),
			'settings' => get_option( 'clanbite_teams_settings' ),
		);
	} ) );
	register_rest_route( 'zz/v1', '/usermeta', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		$u = get_user_by( 'login', sanitize_user( (string) $r['user'] ) );
		return $u ? get_user_meta( $u->ID, sanitize_key( (string) $r['key'] ), true ) : 'no user';
	} ) );
	register_rest_route( 'zz/v1', '/addonseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		$out = array();
		$forum = \Kernowdev\ClanbiteForums\Forums\Data_Access::upsert_forum( array( 'title' => 'Zz Lounge', 'slug' => 'zz-lounge' ) );
		$out['forum'] = is_wp_error( $forum ) ? $forum->get_error_message() : $forum;
		$settings = (array) get_option( 'clanbite_shop_settings', array() );
		$settings['offline_enabled'] = true;
		update_option( 'clanbite_shop_settings', $settings );
		\Kernowdev\ClanbiteShop\Pages::ensure();
		$product = wp_insert_post( array( 'post_type' => 'cs_product', 'post_title' => 'Zz Sticker', 'post_status' => 'publish', 'post_content' => 'A sticker.' ) );
		foreach ( array( 'cs_regular_price' => '500', 'cs_virtual' => '1', 'cs_type' => 'simple' ) as $k => $v ) {
			update_post_meta( $product, $k, $v );
		}
		$pages = array();
		foreach ( get_pages() as $page ) {
			$pages[ $page->post_name ] = zz_path( get_permalink( $page ) );
		}
		$out['product'] = zz_path( get_permalink( $product ) );
		$out['pages'] = $pages;
		// Forums live on the page the owner picks in its settings.
		$board = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Forums', 'post_name' => 'forums', 'post_status' => 'publish', 'post_content' => '<!-- wp:clanbite-forums/forums-index /-->' ) );
		$fs    = (array) get_option( 'clanbite_forums_settings', array() );
		$fs['router_base_url'] = get_permalink( $board );
		update_option( 'clanbite_forums_settings', $fs );
		$out['board'] = zz_path( get_permalink( $board ) );
		$feed = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Zz Feed', 'post_status' => 'publish', 'post_content' => '<!-- wp:clanbite-social/social-composer /--><!-- wp:clanbite-social/social-feed /-->' ) );
		$out['feed'] = zz_path( get_permalink( $feed ) );
		$out['blocks'] = array_values( preg_grep( '/^clanbite-social/', array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) ) );
		delete_option( 'rewrite_rules' );
		return $out;
	} ) );
	register_rest_route( 'zz/v1', '/counts', array( 'permission_callback' => $open, 'callback' => function () {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_col( "SHOW TABLES LIKE '%'" ) as $t ) {
			if ( preg_match( '/clanbite.*(topic|repl|social_kit_posts|social_posts$|social.*comments|shop_orders$|sd_tickets|support.*tickets|reactions)/', $t ) ) {
				$out[ str_replace( $wpdb->prefix, '', $t ) ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" );
			}
		}
		return $out;
	} ) );
	register_rest_route( 'zz/v1', '/socialdump', array( 'permission_callback' => $open, 'callback' => function () {
		global $wpdb;
		$out = array( 'rows' => $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}clanbite_social_posts ORDER BY id DESC LIMIT 2", ARRAY_A ), 'now' => array( current_time( 'mysql' ), gmdate( 'Y-m-d H:i:s' ), wp_timezone_string() ) );
		$u = get_user_by( 'login', 'ember' );
		wp_set_current_user( $u->ID );
		$queries = array();
		$spy = function ( $q ) use ( &$queries ) { if ( false !== strpos( $q, 'clanbite_social_posts' ) && 0 === stripos( ltrim( $q ), 'SELECT' ) ) { $queries[] = substr( preg_replace( '/\s+/', ' ', $q ), 0, 900 ); } return $q; };
		add_filter( 'query', $spy );
		foreach ( array( 'home/0', 'profile/' . $u->ID ) as $ctx ) {
			$res = rest_do_request( new WP_REST_Request( 'GET', "/clanbite-social-kit/v1/feeds/$ctx/posts" ) );
			$out[ $ctx ] = array( $res->get_status(), substr( wp_json_encode( $res->get_data() ), 0, 200 ), $wpdb->last_error );
		}
		remove_filter( 'query', $spy );
		$out['queries'] = array_slice( $queries, 0, 3 );
		return $out;
	} ) );
	register_rest_route( 'zz/v1', '/watch', array( 'permission_callback' => $open, 'callback' => function () {
		file_put_contents( WP_CONTENT_DIR . '/zz-watch', '1' );
		return true;
	} ) );
	register_rest_route( 'zz/v1', '/probe', array( 'permission_callback' => $open, 'callback' => function () {
		global $wpdb;
		$wpdb->get_results( "SELECT TIMESTAMPDIFF( MINUTE, option_value, option_value ) FROM {$wpdb->options} WHERE option_name LIKE 'clanbite%' LIMIT 1" );
		return array( 'failed' => '' !== $wpdb->last_error );
	} ) );
	register_rest_route( 'zz/v1', '/axeseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( ! username_exists( 'zzref' ) ) wp_insert_user( array( 'user_login' => 'zzref', 'user_pass' => wp_generate_password(), 'user_email' => 'zzref@example.invalid', 'role' => 'clanbite_referee' ) );
		$find = function ( $title ) { $q = get_posts( array( 'post_type' => 'clanbite_team', 'title' => $title, 'numberposts' => 1 ) ); return $q ? $q[0]->ID : 0; };
		$m = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_status' => 'publish', 'post_title' => 'Zz axe match' ) );
		foreach ( array( 'home_team_id' => $find( 'Night Owls' ), 'away_team_id' => $find( 'Iron Wolves' ), 'status' => 'scheduled', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ), 'visibility' => 'public' ) as $k => $v ) update_post_meta( $m, "clanbite_match_$k", $v );
		foreach ( array( array( 'type' => 'match_start' ), array( 'type' => 'score', 'team' => 'home' ), array( 'type' => 'kill', 'team' => 'away' ) ) as $i => $e ) {
			clanbite_matches_add_event( $m, $e, 'official', "axe$i" );
		}
		$settings = (array) get_option( 'clanbite_matches_settings', array() );
		$settings['report_listener'] = true; $settings['feed_api'] = true; $settings['confirm_results'] = true;
		update_option( 'clanbite_matches_settings', $settings );
		\Kernowdev\Clanbite\Extensions\Matches\Report_Sources::create( array( 'name' => 'Axe bot', 'trusted' => true ) );
		return array( 'match' => zz_path( get_permalink( $m ) ), 'team' => zz_path( get_permalink( $find( 'Night Owls' ) ) ) );
	} ) );
	register_rest_route( 'zz/v1', '/pagingseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		$ember = get_user_by( 'login', 'ember' )->ID;
		for ( $i = 1; $i <= 25; $i++ ) {
			\Kernowdev\ClanbiteSocialKit\Social\Data_Access::insert_post( array( 'author_id' => $ember, 'content' => sprintf( 'Zz paging post %02d', $i ), 'visibility' => 'public', 'post_type' => 'status' ) );
			usleep( 1100000 / 25 );
		}
		$find = function ( $title ) { $q = get_posts( array( 'post_type' => 'clanbite_team', 'title' => $title, 'numberposts' => 1 ) ); return $q ? $q[0]->ID : 0; };
		$owls = $find( 'Night Owls' ); $wolves = $find( 'Iron Wolves' );
		$m = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_status' => 'publish', 'post_title' => 'Zz paging match' ) );
		foreach ( array( 'home_team_id' => $owls, 'away_team_id' => $wolves, 'status' => 'scheduled', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ), 'visibility' => 'public' ) as $k => $v ) update_post_meta( $m, "clanbite_match_$k", $v );
		for ( $i = 1; $i <= 25; $i++ ) clanbite_matches_add_event( $m, array( 'type' => 'note', 'label' => sprintf( 'Zz entry %02d', $i ) ), 'official', "pgn$i" );
		$s = (array) get_option( 'clanbite_matches_settings', array() ); $s['feed_api'] = true; update_option( 'clanbite_matches_settings', $s );
		$page = function ( $title, $content ) { return zz_path( get_permalink( wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content ) ) ) ); };
		$out = array( 'team' => $owls );
		foreach ( array( 'pages', 'loadMore', 'scroll' ) as $mode ) {
			$out[ "social_$mode" ] = $page( "Zz social $mode", '<!-- wp:clanbite-social/social-feed {"postsPerPage":5,"paginationMode":"' . $mode . '"} /-->' );
			$out[ "team_$mode" ]   = $page( "Zz team $mode", '<!-- wp:clanbite/team-feed {"teamId":' . $owls . ',"perPage":5,"paginationMode":"' . $mode . '"} /-->' );
		}
		$out['social_default'] = $page( 'Zz social default', '<!-- wp:clanbite-social/social-feed /-->' );
		delete_option( 'rewrite_rules' );
		return $out;
	} ) );
	register_rest_route( 'zz/v1', '/threadseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		foreach ( array( 'zzcapa', 'zzcapb', 'zzmem' ) as $login ) {
			if ( ! username_exists( $login ) ) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.invalid', 'role' => 'subscriber', 'display_name' => ucfirst( $login ) ) );
		}
		$a = get_user_by( 'login', 'zzcapa' )->ID; $b = get_user_by( 'login', 'zzcapb' )->ID; $m = get_user_by( 'login', 'zzmem' )->ID;
		$mk = function ( $title, $captain ) {
			$id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_status' => 'publish', 'post_title' => $title, 'post_author' => $captain ) );
			update_post_meta( $id, 'clanbite_team_member_roles', array( $captain => 'admin' ) );
			return $id;
		};
		$alpha = $mk( 'Zz Alpha', $a ); $beta = $mk( 'Zz Beta', $b );
		wp_insert_post( array( 'post_type' => 'clanbite_game', 'post_status' => 'publish', 'post_title' => 'Zz Shooter', 'post_excerpt' => 'x' ) );
		wp_set_current_user( $b );
		$req = new WP_REST_Request( 'POST', '/clanbite/v1/team-challenges' );
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( array( 'team_id' => $alpha, 'challenge_nonce' => wp_create_nonce( 'clanbite_team_challenge_' . $alpha ), 'challenger_team_id' => $beta, 'message' => 'Fancy a game on Friday?', 'proposed_scheduled_at' => gmdate( 'Y-m-d H:i', time() + 3 * DAY_IN_SECONDS ) ) ) );
		$res = rest_do_request( $req );
		delete_option( 'rewrite_rules' );
		return array( 'status' => $res->get_status(), 'alpha' => $alpha, 'beta' => $beta, 'alphaUrl' => zz_path( clanbite_teams_get_team_action_url( $alpha, 'messages' ) ), 'betaUrl' => zz_path( clanbite_teams_get_team_action_url( $beta, 'messages' ) ), 'memberUrl' => zz_path( clanbite_teams_get_team_action_url( $alpha, 'messages' ) ), 'data' => $res->get_data() );
	} ) );
	register_rest_route( 'zz/v1', '/extrasseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		\Kernowdev\Clanbite\Extensions\Matches\Result_Disputes::add_role();
		foreach ( array( 'zzcapa' => 'subscriber', 'zzcapb' => 'subscriber', 'zzmem' => 'subscriber', 'zzref' => 'clanbite_referee' ) as $login => $role ) {
			if ( ! username_exists( $login ) ) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.invalid', 'role' => $role, 'display_name' => ucfirst( $login ) ) );
		}
		$a = get_user_by( 'login', 'zzcapa' )->ID; $b = get_user_by( 'login', 'zzcapb' )->ID;
		$mk = function ( $title, $captain ) {
			$id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_status' => 'publish', 'post_title' => $title, 'post_author' => $captain ) );
			update_post_meta( $id, 'clanbite_team_member_roles', array( $captain => 'admin' ) );
			return $id;
		};
		$alpha = $mk( 'Zz Alpha', $a ); $beta = $mk( 'Zz Beta', $b );
		$s = (array) get_option( 'clanbite_matches_settings', array() );
		$s['report_listener'] = true; $s['team_report_sources'] = true; $s['feed_push'] = true; $s['confirm_results'] = true; $s['feed_api'] = true;
		update_option( 'clanbite_matches_settings', $s );
		$challenge = function ( $msg ) use ( $b, $alpha, $beta ) {
			wp_set_current_user( $b );
			$req = new WP_REST_Request( 'POST', '/clanbite/v1/team-challenges' );
			$req->set_header( 'content-type', 'application/json' );
			$req->set_body( wp_json_encode( array( 'team_id' => $alpha, 'challenge_nonce' => wp_create_nonce( 'clanbite_team_challenge_' . $alpha ), 'challenger_team_id' => $beta, 'message' => $msg ) ) );
			return rest_do_request( $req )->get_data()['challenge_id'];
		};
		$c1 = $challenge( 'First challenge' );
		wp_set_current_user( $a );
		\Kernowdev\Clanbite\Extensions\Teams\Team_Challenges::handle_notification_accept( (object) array( 'object_id' => $c1 ), $a );
		$thread = \Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::by_challenge( $c1 );
		\Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::update( $thread['id'], array( 'agreed' => array( 'host' => 'home', 'custom' => array( 'Map' => 'Dust II' ) ) ) );
		\Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::sync_to_match( \Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::get( $thread['id'] ) );
		$c2 = $challenge( 'Second challenge' );
		wp_set_current_user( 1 );
		$m = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_status' => 'publish', 'post_title' => 'Zz dispute match' ) );
		foreach ( array( 'home_team_id' => $alpha, 'away_team_id' => $beta, 'status' => 'scheduled', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ), 'visibility' => 'public' ) as $k => $v ) update_post_meta( $m, "clanbite_match_$k", $v );
		foreach ( array( array( $a, 16, 2 ), array( $b, 9, 16 ) ) as $r ) {
			wp_set_current_user( $r[0] );
			$q = new WP_REST_Request( 'POST', "/clanbite/v1/matches/$m/result/report" );
			$q->set_header( 'content-type', 'application/json' );
			$q->set_body( wp_json_encode( array( 'home' => $r[1], 'away' => $r[2] ) ) );
			rest_do_request( $q );
		}
		wp_set_current_user( 1 );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz desk', 'post_content' => '<!-- wp:clanbite/referee-desk /-->' ) );
		delete_option( 'rewrite_rules' );
		return array( 'alphaMessages' => zz_path( clanbite_teams_get_team_action_url( $alpha, 'messages' ) ), 'betaMessages' => zz_path( clanbite_teams_get_team_action_url( $beta, 'messages' ) ), 'alphaFeed' => zz_path( clanbite_teams_get_team_action_url( $alpha, 'activity' ) ), 'betaProfile' => zz_path( get_permalink( $beta ) ), 'acceptedMatch' => zz_path( get_permalink( get_post_meta( $c1, 'clanbite_challenge_match_id', true ) ) ), 'disputeMatch' => zz_path( get_permalink( $m ) ), 'desk' => zz_path( get_permalink( $page ) ), 'thread2' => \Kernowdev\Clanbite\Extensions\Teams\Challenge_Threads::by_challenge( $c2 )['id'] );
	} ) );
	register_rest_route( 'zz/v1', '/sportseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( ! username_exists( 'zzhoop' ) ) wp_insert_user( array( 'user_login' => 'zzhoop', 'user_pass' => wp_generate_password(), 'user_email' => 'zzhoop@example.invalid' ) );
		$hoop = get_user_by( 'login', 'zzhoop' )->ID;
		$mk = function ( $title ) use ( $hoop ) { $id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_status' => 'publish', 'post_title' => $title, 'post_author' => $hoop ) ); update_post_meta( $id, 'clanbite_team_member_roles', array( $hoop => 'admin' ) ); return $id; };
		$a = $mk( 'Zz Hoops A' ); $b = $mk( 'Zz Hoops B' );
		$match = function ( $title, $sport ) use ( $a, $b ) {
			$id = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_status' => 'publish', 'post_title' => $title ) );
			foreach ( array( 'home_team_id' => $a, 'away_team_id' => $b, 'status' => 'live', 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ) ) as $k => $v ) update_post_meta( $id, "clanbite_match_$k", $v );
			if ( $sport ) update_post_meta( $id, 'clanbite_match_sport', $sport );
			return zz_path( get_permalink( $id ) );
		};
		delete_option( 'rewrite_rules' );
		return array( 'basket' => $match( 'Zz basket one', 'zzbasket' ), 'basketTie' => $match( 'Zz basket tie', 'zzbasket' ), 'plain' => $match( 'Zz plain match', '' ) );
	} ) );
	register_rest_route( 'zz/v1', '/gameseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		foreach ( array( 'zzcapa', 'zzcapb' ) as $login ) {
			if ( ! username_exists( $login ) ) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.invalid', 'role' => 'subscriber', 'display_name' => ucfirst( $login ) ) );
		}
		$a = get_user_by( 'login', 'zzcapa' )->ID; $b = get_user_by( 'login', 'zzcapb' )->ID;
		$mk = function ( $title, $captain ) {
			$id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_status' => 'publish', 'post_title' => $title, 'post_author' => $captain ) );
			update_post_meta( $id, 'clanbite_team_member_roles', array( $captain => 'admin' ) );
			return $id;
		};
		$alpha = $mk( 'Zz Alpha', $a ); $beta = $mk( 'Zz Beta', $b );
		$g = wp_insert_post( array( 'post_type' => 'clanbite_game', 'post_status' => 'publish', 'post_title' => 'Zz Shooter', 'post_excerpt' => 'A team shooter.', 'post_content' => 'x' ) );
		update_post_meta( $g, 'clanbite_game_public', true ); update_post_meta( $g, 'clanbite_game_modes', array( '5v5', '2v2' ) ); update_post_meta( $g, 'clanbite_game_maps', array( 'Dust', 'Mirage' ) );
		$m = wp_insert_post( array( 'post_type' => 'clanbite_match', 'post_status' => 'publish', 'post_title' => 'Zz game match' ) );
		foreach ( array( 'home_team_id' => $alpha, 'away_team_id' => $beta, 'status' => 'scheduled', 'visibility' => 'public', 'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) as $k => $v ) update_post_meta( $m, "clanbite_match_$k", $v );
		delete_option( 'rewrite_rules' );
		return array( 'alphaMessages' => zz_path( clanbite_teams_get_team_action_url( $alpha, 'messages' ) ), 'matchUrl' => zz_path( get_permalink( $m ) ), 'matchId' => $m, 'gameId' => $g );
	} ) );
	register_rest_route( 'zz/v1', '/gamesseed3', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		foreach ( array( 'zzcapa', 'zzcapb', 'zzmem' ) as $login ) {
			if ( ! username_exists( $login ) ) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.invalid', 'role' => 'subscriber', 'display_name' => ucfirst( $login ) ) );
		}
		$a = get_user_by( 'login', 'zzcapa' )->ID; $b = get_user_by( 'login', 'zzcapb' )->ID; $m = get_user_by( 'login', 'zzmem' )->ID;
		$mk = function ( $title, $captain, $country ) {
			$id = wp_insert_post( array( 'post_type' => 'clanbite_team', 'post_status' => 'publish', 'post_title' => $title, 'post_author' => $captain ) );
			update_post_meta( $id, 'clanbite_team_member_roles', array( $captain => 'admin' ) );
			update_post_meta( $id, 'clanbite_team_country', $country );
			return $id;
		};
		$alpha = $mk( 'Zz Alpha', $a, 'GB' ); $beta = $mk( 'Zz Beta', $b, 'FR' );
		$bits = wp_upload_bits( 'zz-game.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mP8z8BQz0AEYBxVSF+FABJADveWkH6oAAAAAElFTkSuQmCC' ) );
		$att = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'zz logo', 'post_status' => 'inherit' ), $bits['file'] );
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $bits['file'] ) );
		$game = function ( $title, $meta = array() ) { $id = wp_insert_post( array( 'post_type' => 'clanbite_game', 'post_status' => 'publish', 'post_title' => $title, 'post_excerpt' => 'About ' . $title, 'post_content' => '<!-- wp:paragraph --><p>The page of ' . $title . '</p><!-- /wp:paragraph -->' ) ); foreach ( $meta as $k => $v ) update_post_meta( $id, $k, $v ); return $id; };
		$shooter = $game( 'Zz Shooter', array( 'clanbite_game_public' => true, 'clanbite_game_modes' => array( '5v5', '2v2' ), 'clanbite_game_maps' => array( 'Mirage', 'Dust' ) ) );
		set_post_thumbnail( $shooter, $att );
		$racer = $game( 'Zz Racer' );
		for ( $i = 1; $i <= 60; $i++ ) $game( sprintf( 'Zz Bulk %02d', $i ) );
		\Kernowdev\Clanbite\Extensions\Matches\Games::add_own( 'team', $alpha, $shooter );
		\Kernowdev\Clanbite\Extensions\Matches\Games::add_own( 'team', $alpha, $racer );
		\Kernowdev\Clanbite\Extensions\Matches\Games::add_own( 'player', $m, $shooter );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz teams', 'post_content' => '<!-- wp:clanbite/team-filter {"showCountry":true} /--><!-- wp:clanbite/team-list {"source":"teams","layout":"list","perPage":50} /-->' ) );
		delete_option( 'rewrite_rules' );
		return array( 'alpha' => zz_path( get_permalink( $alpha ) ), 'page' => zz_path( get_permalink( $page ) ), 'shooter' => get_post_field( 'post_name', $shooter ), 'shooterId' => $shooter, 'racerId' => $racer, 'player' => zz_path( clanbite_get_player_profile_url( $m ) ), 'racerUrl' => zz_path( get_permalink( $racer ) ), 'betaMessages' => zz_path( clanbite_teams_get_team_action_url( $beta, 'messages' ) ) );
	} ) );
	register_rest_route( 'zz/v1', '/rtdebug', array( 'permission_callback' => $open, 'callback' => function () {
		return array( 'fn' => function_exists( 'clanbite_realtime_is_ready' ), 'ready' => function_exists( 'clanbite_realtime_is_ready' ) ? clanbite_realtime_is_ready() : null, 'transports' => function_exists( 'clanbite_get_realtime_transports' ) ? array_keys( clanbite_get_realtime_transports() ) : null, 'registered' => wp_script_is( 'clanbite-realtime', 'registered' ), 'enq' => ( function () { clanbite_enqueue_realtime(); return wp_script_is( 'clanbite-realtime', 'queue' ); } )(), 'blockfile' => file_exists( WP_PLUGIN_DIR . '/clanbite/build/notifications/notification-bell/render.php' ) ? strpos( file_get_contents( WP_PLUGIN_DIR . '/clanbite/build/notifications/notification-bell/render.php' ), 'clanbite_enqueue_realtime' ) : -1, 'plugins' => array_values( (array) get_option( 'active_plugins' ) ), 'version' => defined( 'CLANBITE_VERSION' ) ? CLANBITE_VERSION : null );
	} ) );
	register_rest_route( 'zz/v1', '/rtnotify', array( 'permission_callback' => $open, 'callback' => function () {
		$u = get_user_by( 'login', 'zzrt' )->ID;
		return array( 'id' => clanbite_notify( $u, 'zz', 'Realtime hello', array( 'message' => 'Arrived' ) ) );
	} ) );
	register_rest_route( 'zz/v1', '/rtseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( ! username_exists( 'zzrt' ) ) wp_insert_user( array( 'user_login' => 'zzrt', 'user_pass' => wp_generate_password(), 'user_email' => 'zzrt@example.invalid', 'role' => 'subscriber', 'display_name' => 'Zzrt' ) );
		$u = get_user_by( 'login', 'zzrt' )->ID;
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz bell', 'post_content' => '<!-- wp:clanbite/notification-bell /-->' ) );
		return array( 'page' => zz_path( get_permalink( $page ) ), 'user' => $u );
	} ) );

	register_rest_route( 'zz/v1', '/rtavatarseed', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( ! username_exists( 'zzsub' ) ) $s = wp_insert_user( array( 'user_login' => 'zzsub', 'user_pass' => wp_generate_password(), 'user_email' => 'zzsub@example.invalid', 'role' => 'subscriber', 'display_name' => 'Zzsub' ) );
		$s = get_user_by( 'login', 'zzsub' )->ID;
		update_user_meta( $s, 'clanbite_online_visibility', 'members' );
		delete_user_meta( $s, 'clanbite_last_active' );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz avatar', 'post_content' => '[zz_avatar]' ) );
		return array( 'page' => zz_path( get_permalink( $page ) ), 'sub' => $s );
	} ) );
	register_rest_route( 'zz/v1', '/rtlive', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( ! username_exists( 'zzrt' ) ) wp_insert_user( array( 'user_login' => 'zzrt', 'user_pass' => wp_generate_password(), 'user_email' => 'zzrt@example.invalid', 'role' => 'subscriber' ) );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz live', 'post_content' => '[zz_live]' ) );
		return array( 'page' => zz_path( get_permalink( $page ) ) );
	} ) );
	register_rest_route( 'zz/v1', '/rttyping', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		if ( ! username_exists( 'zzrt' ) ) wp_insert_user( array( 'user_login' => 'zzrt', 'user_pass' => wp_generate_password(), 'user_email' => 'zzrt@example.invalid', 'role' => 'subscriber' ) );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz typing', 'post_content' => '[zz_typing]' ) );
		return array( 'page' => zz_path( get_permalink( $page ) ) );
	} ) );
	register_rest_route( 'zz/v1', '/steamon', array( 'permission_callback' => $open, 'callback' => function ( $r ) {
		wp_set_current_user( 1 );
		update_option( 'clanbite_steam_settings', array( 'connected' => ! $r['off'], 'api_key' => '', 'login_enabled' => true, 'registration' => 'always' ) );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz steam', 'post_content' => '<!-- wp:clanbite/steam-games /-->' ) );
		return array( 'installed' => function_exists( 'clanbite_steam_extension_active' ) ? clanbite_steam_extension_active() : 'nofn', 'connected' => function_exists( 'clanbite_steam_connected' ) ? clanbite_steam_connected() : 'nofn', 'page' => zz_path( get_permalink( $page ) ), 'block' => WP_Block_Type_Registry::get_instance()->is_registered( 'clanbite/steam-games' ) );
	} ) );
	register_rest_route( 'zz/v1', '/components', array( 'permission_callback' => $open, 'callback' => function () {
		wp_set_current_user( 1 );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Zz components', 'post_content' => '[zz_components]' ) );
		return array( 'page' => zz_path( get_permalink( $page ) ) );
	} ) );
	register_rest_route( 'zz/v1', '/log', array( 'permission_callback' => $open, 'callback' => function () {
		$file = WP_CONTENT_DIR . '/debug.log';
		if ( ! is_readable( $file ) ) {
			return array();
		}
		$seen = array();
		foreach ( file( $file ) as $line ) {
			if ( ( preg_match( '/PHP (Warning|Fatal|Deprecated|Parse|Notice)|Uncaught/', $line ) && false !== stripos( $line, 'clanbite' ) ) || ( false !== stripos( $line, 'database error' ) && preg_match( '/clanbite|wp_cs_|wp_cb_|cs_product/i', $line ) ) ) {
				$key          = preg_replace( '/^\[[^\]]+\] /', '', trim( $line ) );
				$key          = substr( $key, 0, 330 );
				$seen[ $key ] = ( $seen[ $key ] ?? 0 ) + 1;
			}
		}
		return $seen;
	} ) );
	// Reports and queues that a page visit may not run with data in them.
	register_rest_route( 'zz/v1', '/queries', array( 'permission_callback' => $open, 'callback' => function () {
		global $wpdb;
		wp_set_current_user( 1 );
		$out = array();
		$run = function ( $name, $work ) use ( &$out, $wpdb ) {
			$wpdb->last_error = '';
			try {
				$value = $work();
				$out[ $name ] = '' === $wpdb->last_error ? $value : 'DB ERROR ' . substr( wp_strip_all_tags( $wpdb->last_error ), 0, 200 );
			} catch ( \Throwable $e ) {
				$out[ $name ] = 'THREW ' . substr( $e->getMessage(), 0, 200 );
			}
		};
		$ember = get_user_by( 'login', 'ember' )->ID;
		foreach ( array( 'home/0', 'profile/' . $ember ) as $ctx ) {
			$run( "feed $ctx", function () use ( $ctx, $ember ) { wp_set_current_user( $ember ); return rest_do_request( new WP_REST_Request( 'GET', "/clanbite-social-kit/v1/feeds/$ctx/posts" ) )->get_data()['total'] ?? null; } );
		}
		wp_set_current_user( 1 );
		$run( 'support reply and solve times', function () use ( $wpdb ) {
			$t = \Kernowdev\ClanbiteSupportDesk\Database\Schema::table( 'tickets' );
			$wpdb->query( "UPDATE $t SET first_reply_gmt = DATE_ADD(created_gmt, INTERVAL 3600 SECOND), solved_gmt = DATE_ADD(created_gmt, INTERVAL 7200 SECOND)" );
			return true;
		} );
		$run( 'support report', function () { $r = \Kernowdev\ClanbiteSupportDesk\Reports\Reports::summary( 1, gmdate( 'Y-m-d', time() - 7 * DAY_IN_SECONDS ), gmdate( 'Y-m-d' ) ); return array( $r['total'], $r['first_reply'], $r['resolution'] ); } );
		return $out;
	} ) );
	register_rest_route( 'zz/v1', '/groupseed', array( 'permission_callback' => $open, 'callback' => function () {
		update_option( 'clanbite_social_kit_groups_enabled', true );
		flush_rewrite_rules( false );
		$id = class_exists( '\\Kernowdev\\ClanbiteSocialKit\\Groups\\Group_Data_Access' ) ? \Kernowdev\ClanbiteSocialKit\Groups\Group_Data_Access::create_group( array( 'name' => 'ZZ Test Group', 'creator_id' => 1, 'join_mode' => 'open' ) ) : 0;
		return array( 'group' => is_wp_error( $id ) ? $id->get_error_message() : (int) $id, 'url' => is_int( $id ) ? get_permalink( $id ) : '' );
	} ) );

} );
