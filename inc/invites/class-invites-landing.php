<?php
/**
 * The page an invite link opens, and the button that accepts it.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Invites;

defined( 'ABSPATH' ) || exit;

/**
 * `/invite/{code}/` shows what the link is for, and a signed-in visitor joins with one button (a POST with a nonce: opening a link never
 * joins anyone, so a link in a message cannot be used to add a person without their click). A signed-out visitor is sent to sign in and
 * brought back.
 *
 * @since 1.15.0
 */
final class Landing {

	/**
	 * Hook registration.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'add_rewrite' ) );
		add_filter( 'query_vars', array( self::class, 'query_vars' ) );
		add_action( 'admin_post_clanbite_invite_accept', array( self::class, 'handle_accept' ) );
		add_action( 'admin_post_nopriv_clanbite_invite_accept', array( self::class, 'handle_nopriv' ) );
		add_action( 'template_redirect', array( self::class, 'keep_out_of_search' ), 1 );
		add_action( 'init', array( self::class, 'maybe_flush_rewrites' ), 99 );
		add_action( 'init', array( self::class, 'register_template' ), 5 );
		add_filter( 'template_include', array( self::class, 'load_template' ), 100 );
		add_filter( 'document_title_parts', array( self::class, 'title' ) );
	}

	/**
	 * Register the page's block template (the Site Editor can change it).
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function register_template(): void {
		$file = \clanbite()->path . 'templates/invite.html';
		if ( ! function_exists( 'register_block_template' ) || ! is_readable( $file ) ) {
			return;
		}
		register_block_template(
			'clanbite//invite',
			array(
				'title'       => __( 'Invitation', 'clanbite' ),
				'description' => __( 'The page an invite link opens: what you are invited to and a button to join.', 'clanbite' ),
				'content'     => (string) file_get_contents( $file ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file in this plugin.
			)
		);
	}

	/**
	 * Use the invitation template for `/invite/{code}/`.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $template Template so far.
	 * @return string
	 */
	public static function load_template( $template ): string {
		$template = (string) $template;
		if ( '' === (string) get_query_var( 'clanbite_invite' ) ) {
			return $template;
		}
		global $wp_query;
		status_header( 200 );
		if ( $wp_query instanceof \WP_Query ) {
			$wp_query->is_404      = false;
			$wp_query->is_home     = false;
			$wp_query->is_archive  = false;
			$wp_query->is_singular = false;
			$wp_query->posts       = array();
			$wp_query->found_posts = 0;
		}

		return \clanbite_locate_block_or_plugin_template(
			(string) locate_template( array( 'invite.php' ) ),
			\clanbite()->path . 'templates/invite.php',
			'invite',
			array( 'invite.php', 'index.php' )
		);
	}

	/**
	 * The address.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function add_rewrite(): void {
		add_rewrite_rule( '^invite/([a-z0-9]{8,32})/?$', 'index.php?clanbite_invite=$matches[1]', 'top' );
	}

	/**
	 * The query variable.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $vars Query vars.
	 * @return array<int, string>
	 */
	public static function query_vars( $vars ): array {
		$vars   = is_array( $vars ) ? $vars : array();
		$vars[] = 'clanbite_invite';

		return $vars;
	}

	/**
	 * Refresh the rewrite rules once when this release first runs.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function maybe_flush_rewrites(): void {
		if ( get_option( 'clanbite_invite_rewrite' ) !== '1' ) {
			update_option( 'clanbite_invite_rewrite', '1', true );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * The browser title of the invitation page: a plain "Invitation", the same for every code, so the title never says whether a code is real.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $parts Title parts.
	 * @return mixed
	 */
	public static function title( $parts ) {
		if ( is_array( $parts ) && '' !== (string) get_query_var( 'clanbite_invite' ) ) {
			$parts['title'] = __( 'Invitation', 'clanbite' );
		}

		return $parts;
	}

	/**
	 * An invitation page is private to whoever holds the link: never indexed, never cached, and the code never leaves in a referrer.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function keep_out_of_search(): void {
		if ( '' === (string) get_query_var( 'clanbite_invite' ) ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
	}

	/**
	 * The code of the invitation on this page.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function current_code(): string {
		$code = strtolower( sanitize_key( (string) get_query_var( 'clanbite_invite' ) ) );

		return Service::valid_code_format( $code ) ? $code : '';
	}

	/**
	 * What the page needs to draw itself.
	 *
	 * @since 1.15.0
	 *
	 * @param string $code The link's code.
	 * @return array<string, mixed> `status` (`ok`, `invalid`, `expired`, `used`), and for `ok` the target's `name`, `url`, `avatar`, `members`, `label` and the inviter's name.
	 */
	public static function view( string $code ): array {
		/**
		 * Filters how many times one visitor may open invitation pages in ten minutes (this is what stops someone trying codes at random).
		 *
		 * @since 1.15.0
		 *
		 * @param int $limit Default 60.
		 */
		$limit = (int) apply_filters( 'clanbite_invite_view_rate_limit', 60 );
		if ( ! Service::allow_attempt( 'view', Service::visitor_key(), $limit ) ) {
			return array( 'status' => 'rate' );
		}
		$link   = Service::get_by_code( $code );
		$target = $link ? \clanbite_get_invite_target( (string) $link->target_type ) : null;
		if ( ! $link || ! $target ) {
			return array( 'status' => 'invalid' );
		}
		$state = Service::state( $link );
		if ( 'expired' === $state ) {
			return array( 'status' => 'expired' );
		}
		if ( 'used_up' === $state ) {
			return array( 'status' => 'used' );
		}
		if ( 'ok' !== $state || ! call_user_func( $target['can_create'], (int) $link->object_id, (int) $link->creator_id ) ) {
			return array( 'status' => 'invalid' );
		}
		$about = call_user_func( $target['describe'], (int) $link->object_id );
		if ( is_wp_error( $about ) ) {
			return array( 'status' => 'invalid' );
		}
		$inviter = get_userdata( (int) $link->creator_id );

		return array(
			'status'  => 'ok',
			'name'    => (string) ( $about['name'] ?? '' ),
			'url'     => (string) ( $about['url'] ?? '' ),
			'avatar'  => (string) ( $about['avatar'] ?? '' ),
			'members' => isset( $about['members'] ) ? (int) $about['members'] : -1,
			'label'   => (string) $target['label'],
			'inviter' => $inviter ? \clanbite_get_player_name( $inviter, array( 'context' => 'invite' ) ) : '',
			'member'  => is_user_logged_in() && (bool) call_user_func( $target['is_member'], (int) $link->object_id, get_current_user_id() ),
		);
	}

	/**
	 * The Join button posts here.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function handle_accept(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The code seeds the scoped nonce checked right below.
		$code = isset( $_POST['clanbite_invite_code'] ) ? strtolower( sanitize_key( wp_unslash( $_POST['clanbite_invite_code'] ) ) ) : '';
		// phpcs:enable
		check_admin_referer( 'clanbite_invite_accept_' . $code, '_clanbite_invite_nonce' );

		$result = Service::redeem( $code, get_current_user_id() );
		$back   = \clanbite_get_invite_link_url( $code );
		if ( is_wp_error( $result ) ) {
			$data = (array) $result->get_error_data();
			if ( 'clanbite_invite_member' === $result->get_error_code() && ! empty( $data['url'] ) ) {
				wp_safe_redirect( (string) $data['url'] );
				exit;
			}
			set_transient( 'clanbite_invite_notice_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
			wp_safe_redirect( $back );
			exit;
		}
		wp_safe_redirect( '' !== $result['url'] ? $result['url'] : home_url( '/' ) );
		exit;
	}

	/**
	 * A signed-out visitor pressing Join is sent to sign in, and brought back to the invitation.
	 *
	 * @since 1.15.0
	 *
	 * @return void
	 */
	public static function handle_nopriv(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nothing is changed: the visitor is only sent to sign in.
		$code = isset( $_POST['clanbite_invite_code'] ) ? strtolower( sanitize_key( wp_unslash( $_POST['clanbite_invite_code'] ) ) ) : '';
		wp_safe_redirect( wp_login_url( Service::valid_code_format( $code ) ? \clanbite_get_invite_link_url( $code ) : home_url( '/' ) ) );
		exit;
	}

	/**
	 * A message left for the person by the last attempt.
	 *
	 * @since 1.15.0
	 *
	 * @return string
	 */
	public static function take_notice(): string {
		$user = get_current_user_id();
		if ( $user < 1 ) {
			return '';
		}
		$text = get_transient( 'clanbite_invite_notice_' . $user );
		if ( ! is_string( $text ) ) {
			return '';
		}
		delete_transient( 'clanbite_invite_notice_' . $user );

		return $text;
	}
}
