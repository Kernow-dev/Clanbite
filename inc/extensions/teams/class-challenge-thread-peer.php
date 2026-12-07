<?php
/**
 * The messages two Clanbite sites exchange about a challenge: sending them, and taking them in.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Teams;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Cross_Site_Match_Sync;
use Kernowdev\Clanbite\Extensions\Matches\Evidence_Files;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `POST clanbite/v1/peer-thread`: signed (Ed25519, the same keys as match sync) messages from another Clanbite site. Two kinds of
 * request: `open` tells a team it was named in a challenge, and `message` carries anything written in a thread (text, pictures,
 * proposals, answers, the challenge's outcome).
 *
 * Nothing is trusted that the signature does not cover, and nothing is stored that does not tie to a thread this site already has
 * with that site and team. A sender a team has blocked, or a site an administrator has blocked, gets an ordinary success answer and
 * nothing happens, so a block shows them nothing to work around. Rate limits apply per thread and per site.
 *
 * Sending is queued: the message is stored first, then delivered on WP-Cron with back-off (1 minute up to a day, seven tries), and
 * the author sees whether it has been delivered. The other site stores each message once, by its ID.
 *
 * @since 1.13.1
 */
final class Challenge_Thread_Peer {

	public const CRON = 'clanbite_challenge_thread_send';

	private const BACKOFF      = array( 60, 300, 1800, 7200, 21600, 86400 );
	private const MAX_ATTEMPTS = 7;

	/**
	 * Hook the route and the sender.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_action( self::CRON, array( self::class, 'send' ) );
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_route(): void {
		register_rest_route(
			'clanbite/v1',
			'/peer-thread',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Queue a message for delivery.
	 *
	 * @param int $message_id Message ID.
	 * @param int $delay      Seconds from now.
	 * @return void
	 */
	public static function schedule( int $message_id, int $delay ): void {
		if ( ! wp_next_scheduled( self::CRON, array( $message_id ) ) ) {
			wp_schedule_single_event( time() + max( 0, $delay ), self::CRON, array( $message_id ) );
		}
	}

	/**
	 * Deliver one message to the other site.
	 *
	 * @param int $message_id Message ID.
	 * @return void
	 */
	public static function send( $message_id ): void {
		$message = Challenge_Threads::message( (int) $message_id );
		$thread  = $message ? Challenge_Threads::get( (int) $message['thread_id'] ) : null;
		if ( ! $message || ! $thread || 'queued' !== $message['delivery'] || '' === $thread['peer_site'] ) {
			return;
		}
		$ok = self::connections_ready();
		if ( $ok ) {
			$response = self::post( $thread, $message );
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$ok       = $code >= 200 && $code < 300;
			// A refusal that will not change (the other site rejects the message) is not tried again.
			$permanent = $code >= 400 && $code < 500 && ! in_array( $code, array( 408, 425, 429 ), true );
		} else {
			$permanent = false;
		}
		$attempts = (int) $message['attempts'] + 1;
		if ( $ok ) {
			Challenge_Threads::update_message(
				(int) $message['id'],
				array(
					'delivery' => 'sent',
					'attempts' => $attempts,
				)
			);
		} elseif ( $permanent || $attempts >= self::MAX_ATTEMPTS ) {
			Challenge_Threads::update_message(
				(int) $message['id'],
				array(
					'delivery' => 'failed',
					'attempts' => $attempts,
				)
			);
		} else {
			Challenge_Threads::update_message( (int) $message['id'], array( 'attempts' => $attempts ) );
			self::schedule( (int) $message['id'], self::BACKOFF[ min( $attempts, count( self::BACKOFF ) ) - 1 ] );
		}

		/**
		 * Fires after an attempt to deliver a thread message to the other site.
		 *
		 * @since 1.13.1
		 *
		 * @param bool                 $delivered Whether it was delivered.
		 * @param array<string, mixed> $message   The message.
		 * @param array<string, mixed> $thread    The thread.
		 */
		do_action( 'clanbite_challenge_thread_delivery', $ok, $message, $thread );
	}

	/**
	 * Whether this site may talk to others and can sign.
	 *
	 * @return bool
	 */
	private static function connections_ready(): bool {
		return function_exists( 'clanbite_site_connections_enabled' ) && clanbite_site_connections_enabled();
	}

	/**
	 * Build, sign and post the request.
	 *
	 * @param array<string, mixed> $thread  Thread.
	 * @param array<string, mixed> $message Message.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function post( array $thread, array $message ) {
		$local = (int) $thread['local_team_id'];
		$body  = array(
			'v'           => 1,
			'ts'          => time(),
			'source_site' => trailingslashit( home_url( '/' ) ),
			'type'        => 'open' === $message['kind'] ? 'open' : 'message',
			'thread'      => (string) $thread['uuid'],
			'from_team'   => array(
				'id'   => $local,
				'name' => wp_specialchars_decode( get_the_title( $local ), ENT_QUOTES ),
				'url'  => (string) get_permalink( $local ),
				'logo' => function_exists( 'clanbite_teams_get_display_team_avatar' ) ? (string) clanbite_teams_get_display_team_avatar( $local, false, '', 'challenge_thread', 'medium' ) : '',
			),
			'to_team_id'  => (int) $thread['peer_team_id'],
			'message'     => array(
				'uid'    => (string) $message['uid'],
				'kind'   => (string) $message['kind'],
				'body'   => (string) $message['body'],
				'data'   => array_diff_key( (array) $message['data'], array( 'files' => 1 ) ),
				'author' => (string) $message['author_name'],
			),
		);
		$files = array();
		foreach ( (array) ( $message['data']['files'] ?? array() ) as $file ) {
			$path = Evidence_Files::path( (int) $thread['id'], (string) $file['id'], Challenge_Threads::FILE_AREA );
			if ( '' !== $path && (int) filesize( $path ) <= Challenge_Threads::MAX_REMOTE_FILE ) {
				$files[] = array(
					'name' => (string) $file['name'],
					'mime' => (string) $file['mime'],
					'b64'  => base64_encode( (string) file_get_contents( $path ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Sending a stored picture.
				);
			}
		}
		if ( array() !== $files ) {
			$body['files'] = $files;
		}

		/**
		 * Filters what is sent to the other site for a thread message, before it is signed.
		 *
		 * @since 1.13.1
		 *
		 * @param array<string, mixed> $body    The payload.
		 * @param array<string, mixed> $thread  The thread.
		 * @param array<string, mixed> $message The message.
		 */
		$body   = (array) apply_filters( 'clanbite_challenge_thread_outbound_payload', $body, $thread, $message );
		$signed = Cross_Site_Match_Sync::sign_body( $body );
		if ( is_wp_error( $signed ) ) {
			return $signed;
		}
		// Local and development sites keep the plain request so two local sites can talk; anywhere else private addresses are refused.
		$request = in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ? 'wp_remote_post' : 'wp_safe_remote_post';

		return $request(
			trailingslashit( (string) $thread['peer_site'] ) . 'wp-json/clanbite/v1/peer-thread',
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'limit_response_size' => 16 * KB_IN_BYTES,
				'headers'             => array(
					'Content-Type'    => 'application/json',
					'X-Clanbite-Sync' => $signed['header'],
					'User-Agent'      => 'Clanbite; ' . home_url( '/' ),
				),
				'body'                => $signed['json'],
			)
		);
	}

	/**
	 * Take in a signed request from another site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle( WP_REST_Request $request ) {
		$body = Cross_Site_Match_Sync::verify_request( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$site = (string) $body['source_site'];
		/**
		 * Filters whether messages from a site are accepted at all, after its signature is known to be good.
		 *
		 * @since 1.13.1
		 *
		 * @param bool                 $allow Whether to accept. Default true.
		 * @param string               $site  The sending site.
		 * @param array<string, mixed> $body  The request.
		 */
		if ( ! apply_filters( 'clanbite_challenge_thread_accept_site', true, $site, $body ) ) {
			return $this->quiet();
		}
		if ( ! $this->site_rate_ok( $site ) ) {
			return new WP_Error( 'rate_limited', __( 'Too many messages. Try again later.', 'clanbite' ), array( 'status' => 429 ) );
		}
		$uuid = isset( $body['thread'] ) ? (string) $body['thread'] : '';
		$from = (array) ( $body['from_team'] ?? array() );
		$msg  = (array) ( $body['message'] ?? array() );
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/', $uuid ) || (int) ( $from['id'] ?? 0 ) < 1 || 1 !== preg_match( '/^[a-f0-9]{24}$/', (string) ( $msg['uid'] ?? '' ) ) ) {
			return new WP_Error( 'bad_request', __( 'The message is incomplete.', 'clanbite' ), array( 'status' => 400 ) );
		}

		return 'open' === ( $body['type'] ?? '' ) ? $this->take_open( $site, $uuid, $body ) : $this->take_message( $site, $uuid, $body );
	}

	/**
	 * Answer that looks the same whether or not anything was stored.
	 *
	 * @return WP_REST_Response
	 */
	private function quiet(): WP_REST_Response {
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * At most 300 messages an hour from one site.
	 *
	 * @param string $site Sending site.
	 * @return bool
	 */
	private function site_rate_ok( string $site ): bool {
		$key   = 'clanbite_thr_site_' . md5( Challenge_Blocks::site_key( $site ) );
		$count = (int) get_transient( $key );
		/**
		 * Filters how many thread messages one other site may send in an hour.
		 *
		 * @since 1.13.1
		 *
		 * @param int $limit Default 300.
		 */
		if ( $count >= (int) apply_filters( 'clanbite_challenge_thread_site_rate_limit', 300 ) ) {
			return false;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );

		return true;
	}

	/**
	 * Another site says one of our teams was named in a challenge.
	 *
	 * @param string               $site Sending site.
	 * @param string               $uuid Thread ID.
	 * @param array<string, mixed> $body Request.
	 * @return WP_REST_Response|WP_Error
	 */
	private function take_open( string $site, string $uuid, array $body ) {
		$team = (int) ( $body['to_team_id'] ?? 0 );
		$from = (array) $body['from_team'];
		$msg  = (array) $body['message'];
		if ( Challenge_Threads::by_uuid( $uuid ) ) {
			return $this->quiet();
		}
		if ( $team < 1 || 'clanbite_team' !== get_post_type( $team ) || 'publish' !== get_post_status( $team ) || Challenge_Blocks::is_blocked( $team, $site, (int) $from['id'] ) ) {
			return $this->quiet();
		}
		// A site can name a team in only so many challenges: a stranger cannot fill someone's inbox.
		$key   = 'clanbite_thr_open_' . md5( Challenge_Blocks::site_key( $site ) . '|' . $team );
		$count = (int) get_transient( $key );
		if ( $count >= 5 ) {
			return $this->quiet();
		}
		set_transient( $key, $count + 1, DAY_IN_SECONDS );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		$wpdb->insert(
			Challenge_Threads::table( 'threads' ),
			array(
				'uuid'           => $uuid,
				'local_team_id'  => $team,
				'peer_site'      => $site,
				'peer_team_id'   => (int) $from['id'],
				'peer_team_name' => mb_substr( sanitize_text_field( (string) ( $from['name'] ?? '' ) ), 0, 190 ),
				'peer_team_url'  => mb_substr( esc_url_raw( (string) ( $from['url'] ?? '' ) ), 0, 255 ),
				'peer_logo_url'  => mb_substr( (string) clanbite_allowed_remote_image_url( esc_url_raw( (string) ( $from['logo'] ?? '' ) ) ), 0, 255 ),
				'role'           => 'guest',
				'status'         => 'pending',
				'confirmed'      => 0,
				'created_gmt'    => gmdate( 'Y-m-d H:i:s' ),
				'updated_gmt'    => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$thread_id = (int) $wpdb->insert_id;
		if ( $thread_id < 1 ) {
			return new WP_Error( 'save_failed', __( 'The message could not be saved.', 'clanbite' ), array( 'status' => 500 ) );
		}
		$data  = array();
		$clean = Challenge_Threads::clean_payload( 'text', (string) ( $msg['body'] ?? '' ), array() );
		$when  = strtotime( (string) ( $msg['data']['proposed_at'] ?? '' ) . ' UTC' );
		if ( false !== $when && (string) ( $msg['data']['proposed_at'] ?? '' ) !== '' ) {
			$data['proposed_at'] = gmdate( 'Y-m-d H:i:s', $when );
		}
		$id = Challenge_Threads::insert_message(
			$thread_id,
			array(
				'uid'         => (string) $msg['uid'],
				'side'        => 'a',
				'author_name' => mb_substr( sanitize_text_field( (string) ( $msg['author'] ?? '' ) ), 0, 120 ),
				'kind'        => 'open',
				'body'        => is_wp_error( $clean ) ? '' : $clean['body'],
				'data'        => $data,
			)
		);
		if ( ! is_wp_error( $id ) ) {
			Challenge_Threads::after_added( (array) Challenge_Threads::get( $thread_id ), (array) Challenge_Threads::message( (int) $id ), false );
		}

		return $this->quiet();
	}

	/**
	 * A message in a thread both sites have.
	 *
	 * @param string               $site Sending site.
	 * @param string               $uuid Thread ID.
	 * @param array<string, mixed> $body Request.
	 * @return WP_REST_Response|WP_Error
	 */
	private function take_message( string $site, string $uuid, array $body ) {
		$thread = Challenge_Threads::by_uuid( $uuid );
		$from   = (array) $body['from_team'];
		$msg    = (array) $body['message'];
		// It must be this site's thread with that site and that team: nothing else is believed.
		if ( ! $thread || '' === $thread['peer_site'] || Challenge_Blocks::site_key( (string) $thread['peer_site'] ) !== Challenge_Blocks::site_key( $site ) || (int) $thread['peer_team_id'] !== (int) $from['id'] ) {
			return $this->quiet();
		}
		if ( ! empty( $thread['muted'] ) || Challenge_Blocks::is_blocked( (int) $thread['local_team_id'], $site, (int) $thread['peer_team_id'] ) ) {
			return $this->quiet();
		}
		$kind = (string) ( $msg['kind'] ?? '' );
		if ( ! in_array( $kind, array( 'text', 'proposal', 'response', 'outcome' ), true ) ) {
			return $this->quiet();
		}
		// Only the challenged team's site can say how the challenge ended.
		if ( 'outcome' === $kind && ( 'guest' !== $thread['role'] || 'pending' !== $thread['status'] ) ) {
			return $this->quiet();
		}
		if ( 'closed' === $thread['status'] || ( 'declined' === $thread['status'] && ! ( 'text' === $kind && Challenge_Threads::reason_allowed( $thread, 'b' ) ) ) ) {
			return $this->quiet();
		}
		$clean = Challenge_Threads::clean_payload( $kind, (string) ( $msg['body'] ?? '' ), array_merge( (array) ( $msg['data'] ?? array() ), array( '_files' => (array) ( $body['files'] ?? array() ) ) ) );
		if ( is_wp_error( $clean ) ) {
			return $this->quiet();
		}
		if ( 'response' === $kind && is_wp_error( Challenge_Threads::check_response( $thread, 'b', $clean['data'] ) ) ) {
			return $this->quiet();
		}
		$key   = 'clanbite_thr_in_' . (int) $thread['id'];
		$count = (int) get_transient( $key );
		if ( $count >= 60 ) {
			return new WP_Error( 'rate_limited', __( 'Too many messages. Try again later.', 'clanbite' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

		$kept = array();
		foreach ( array_slice( (array) ( $body['files'] ?? array() ), 0, Challenge_Threads::MAX_FILES ) as $file ) {
			$bytes = base64_decode( (string) ( $file['b64'] ?? '' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading a picture.
			if ( false === $bytes || strlen( $bytes ) > Challenge_Threads::MAX_REMOTE_FILE ) {
				continue;
			}
			$tmp = wp_tempnam( 'clanbite-thread' );
			file_put_contents( $tmp, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary copy to validate.
			add_filter( 'clanbite_match_evidence_trust_upload', '__return_true' );
			$stored = Evidence_Files::store(
				(int) $thread['id'],
				array(
					'name'     => (string) ( $file['name'] ?? 'picture' ),
					'tmp_name' => $tmp,
					'error'    => UPLOAD_ERR_OK,
				),
				Challenge_Threads::FILE_AREA
			);
			remove_filter( 'clanbite_match_evidence_trust_upload', '__return_true' );
			wp_delete_file( $tmp );
			if ( ! is_wp_error( $stored ) ) {
				$kept[] = $stored;
			}
		}
		if ( array() !== $kept ) {
			$clean['data']['files'] = $kept;
		}
		if ( 'text' === $kind && '' === $clean['body'] && array() === $kept ) {
			return $this->quiet();
		}
		if ( Challenge_Threads::has_uid( (int) $thread['id'], (string) $msg['uid'] ) ) {
			return $this->quiet();
		}
		$id = Challenge_Threads::insert_message(
			(int) $thread['id'],
			array(
				'uid'         => (string) $msg['uid'],
				'side'        => 'b',
				'author_name' => mb_substr( sanitize_text_field( (string) ( $msg['author'] ?? '' ) ), 0, 120 ),
				'kind'        => $kind,
				'body'        => $clean['body'],
				'data'        => $clean['data'],
			)
		);
		if ( ! is_wp_error( $id ) && $id > 0 ) {
			Challenge_Threads::after_added( (array) Challenge_Threads::get( (int) $thread['id'] ), (array) Challenge_Threads::message( (int) $id ), false );
		}

		return $this->quiet();
	}
}
