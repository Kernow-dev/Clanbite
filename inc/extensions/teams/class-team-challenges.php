<?php
/**
 * Team match challenges: persistence, REST, notifications, match/event creation.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Teams;

defined( 'ABSPATH' ) || exit;


use Kernowdev\Clanbite\Events\Event_Post_Type;
use Kernowdev\Clanbite\Events\Event_Rsvp_Data_Access;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_User;

/**
 * Registers the internal challenge post type, public REST actions, and notification handlers.
 */
final class Team_Challenges {

	public const POST_TYPE = 'clanbite_challenge';

	public const STATUS_PENDING  = 'pending';
	public const STATUS_ACCEPTED = 'accepted';
	public const STATUS_DECLINED = 'declined';

	public const META_CHALLENGED_TEAM_ID            = 'clanbite_challenge_challenged_team_id';
	public const META_CHALLENGER_USER_ID            = 'clanbite_challenge_challenger_user_id';
	public const META_CHALLENGER_NAME               = 'clanbite_challenge_challenger_name';
	public const META_CHALLENGER_EMAIL              = 'clanbite_challenge_challenger_email';
	public const META_MESSAGE                       = 'clanbite_challenge_message';
	public const META_PROPOSED_SCHEDULED_AT         = 'clanbite_challenge_proposed_scheduled_at';
	public const META_CHALLENGER_TEAM_ID            = 'clanbite_challenge_challenger_team_id';
	public const META_REMOTE_TEAM_URL               = 'clanbite_challenge_remote_team_url';
	public const META_REMOTE_SNAPSHOT               = 'clanbite_challenge_remote_snapshot';
	public const META_STATUS                        = 'clanbite_challenge_status';
	public const META_MATCH_ID                      = 'clanbite_challenge_match_id';
	public const META_EVENT_ID                      = 'clanbite_challenge_event_id';
	public const META_CHALLENGER_LOGO_ATTACHMENT_ID = 'clanbite_challenge_challenger_logo_attachment_id';

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Cached Teams extension reference.
	 *
	 * @var \Kernowdev\Clanbite\Extensions\Teams|null
	 */
	private ?\Kernowdev\Clanbite\Extensions\Teams $teams = null;

	/**
	 * Get singleton.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->teams = clanbite_teams();

		add_action( 'init', array( $this, 'register_post_type' ), 12 );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Register the internal challenge post type (no public URLs).
	 *
	 * @return void
	 */
	public function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'             => array(
					'name' => _x( 'Team challenges', 'post type general name', 'clanbite' ),
				),
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => false,
				'show_in_menu'       => false,
				'show_in_rest'       => false,
				'query_var'          => false,
				'rewrite'            => false,
				'capability_type'    => 'post',
				'map_meta_cap'       => true,
				'supports'           => array( 'title' ),
			)
		);
	}

	/**
	 * Allow third parties to mutate JSON bodies returned from challenge REST routes.
	 *
	 * @param array<string, mixed> $payload   Response body.
	 * @param string               $route_key Stable key: `remote_team`, `upload_media`, or `create_challenge`.
	 * @param WP_REST_Request      $request   Request instance.
	 * @return array<string, mixed>
	 */
	private function filter_challenge_rest_payload( array $payload, string $route_key, WP_REST_Request $request ): array {
		/**
		 * Filter: `clanbite_team_challenge_rest_response` — JSON payload for challenge REST endpoints before encoding.
		 *
		 * @param array<string, mixed> $payload   Body array.
		 * @param string               $route_key `remote_team`, `upload_media`, or `create_challenge`.
		 * @param WP_REST_Request      $request   Request instance.
		 */
		return (array) apply_filters(
			'clanbite_team_challenge_rest_response',
			$payload,
			$route_key,
			$request
		);
	}

	/**
	 * REST routes for challenge flow (same-origin proxy + create).
	 *
	 * @return void
	 */
	public function register_rest_routes(): void {
		if ( ! $this->dependencies_available() ) {
			return;
		}

		register_rest_route(
			'clanbite/v1',
			'/challenge-remote-team',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_challenge_remote_team' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'team_id'         => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'url'             => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'esc_url_raw',
					),
					'challenge_nonce' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'clanbite/v1',
			'/team-challenges',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_create_challenge' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'clanbite/v1',
			'/team-challenge-media',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_upload_challenge_media' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Whether Teams and Matches extensions are available.
	 *
	 * @return bool
	 */
	private function dependencies_available(): bool {
		// register() runs while Teams is still starting, before the loader can hand it out, so ask again once it can.
		$this->teams = $this->teams ?? clanbite_teams();

		return $this->teams instanceof \Kernowdev\Clanbite\Extensions\Teams
			&& function_exists( 'clanbite_matches' )
			&& clanbite_matches() instanceof \Kernowdev\Clanbite\Extensions\Matches;
	}

	/**
	 * Proxy: fetch discovery + public team from a remote Clanbite site (server-side).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_challenge_remote_team( WP_REST_Request $request ) {
		$team_id = (int) $request->get_param( 'team_id' );
		$url     = (string) $request->get_param( 'url' );
		$nonce   = (string) $request->get_param( 'challenge_nonce' );

		$nonce_ok = wp_verify_nonce( $nonce, 'clanbite_team_challenge_' . $team_id );
		if ( ! $nonce_ok ) {
			return new WP_Error( 'clanbite_challenge_bad_nonce', __( 'Invalid security token.', 'clanbite' ), array( 'status' => 403 ) );
		}

		if ( ! $this->rate_limit_challenge_submission( 'remote_team' ) ) {
			return new WP_Error( 'clanbite_challenge_rate_limited', __( 'Too many requests. Please try again later.', 'clanbite' ), array( 'status' => 429 ) );
		}

		$result = $this->fetch_remote_team_bundle( $url );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result = $this->filter_challenge_rest_payload( $result, 'remote_team', $request );

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Accept a small team logo image for manual (non–Clanbite-remote) challenges.
	 *
	 * @param WP_REST_Request $request Request (`multipart/form-data`: challenge_nonce, team_id, file).
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_upload_challenge_media( WP_REST_Request $request ) {
		if ( ! $this->dependencies_available() ) {
			return new WP_Error( 'clanbite_challenge_unavailable', __( 'Challenges are not available.', 'clanbite' ), array( 'status' => 503 ) );
		}

		$team_id = (int) $request->get_param( 'team_id' );
		$nonce   = (string) $request->get_param( 'challenge_nonce' );

		if ( ! wp_verify_nonce( $nonce, 'clanbite_team_challenge_' . $team_id ) ) {
			return new WP_Error( 'clanbite_challenge_bad_nonce', __( 'Invalid security token.', 'clanbite' ), array( 'status' => 403 ) );
		}

		$gate = $this->guest_challenge_gate( $team_id, $request );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		if ( ! $this->rate_limit_challenge_submission() ) {
			return new WP_Error( 'clanbite_challenge_rate_limited', __( 'Too many requests. Please try again later.', 'clanbite' ), array( 'status' => 429 ) );
		}

		$team_post = get_post( $team_id );
		if ( ! ( $team_post instanceof WP_Post ) || 'clanbite_team' !== $team_post->post_type || 'publish' !== $team_post->post_status ) {
			return new WP_Error( 'clanbite_challenge_bad_team', __( 'Team not found.', 'clanbite' ), array( 'status' => 404 ) );
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- `$_FILES` after REST nonce check; normalized via {@see clanbite_sanitize_files_array_entry()}.
		try {
			if ( empty( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) ) {
				return new WP_Error( 'clanbite_challenge_no_file', __( 'No file uploaded.', 'clanbite' ), array( 'status' => 400 ) );
			}

			$file = \clanbite_sanitize_files_array_entry( wp_unslash( $_FILES['file'] ) );
			if ( null === $file ) {
				return new WP_Error( 'clanbite_challenge_no_file', __( 'No file uploaded.', 'clanbite' ), array( 'status' => 400 ) );
			}
			if ( ! empty( $file['error'] ) && UPLOAD_ERR_OK !== (int) $file['error'] ) {
				return new WP_Error( 'clanbite_challenge_upload', __( 'Upload failed.', 'clanbite' ), array( 'status' => 400 ) );
			}

			/**
			 * Filters the maximum size of a guest challenge logo upload.
			 *
			 * @param int             $max_bytes Maximum size in bytes (default 2 MB).
			 * @param int             $team_id   Challenged team post ID.
			 * @param WP_REST_Request $request   Upload request.
			 */
			$max_bytes = max( 1, (int) apply_filters( 'clanbite_team_challenge_upload_max_bytes', 2 * MB_IN_BYTES, $team_id, $request ) );
			if ( ! empty( $file['size'] ) && (int) $file['size'] > $max_bytes ) {
				return new WP_Error(
					'clanbite_challenge_upload',
					sprintf(
					/* translators: %s: maximum upload size, e.g. 2 MB. */
						__( 'Image must be %s or smaller.', 'clanbite' ),
						size_format( $max_bytes )
					),
					array( 'status' => 400 )
				);
			}

			\clanbite_require_wp_admin_image_includes();

			$overrides = array(
				'test_form' => false,
				'mimes'     => array(
					'jpg|jpeg|jpe' => 'image/jpeg',
					'gif'          => 'image/gif',
					'png'          => 'image/png',
					'webp'         => 'image/webp',
				),
			);

			// A large picture keeps its original and gets a correctly sized copy (see inc/large-images.php).
			$store  = static function () use ( $team_id, $file, $overrides ) {
				$staging_relative = function_exists( 'clanbite_team_challenge_logo_staging_relative_dir' )
				? clanbite_team_challenge_logo_staging_relative_dir( $team_id )
				: 'clanbite/teams/' . $team_id . '/matches/staging';

				$move = function_exists( 'clanbite_with_upload_subdir' )
				? clanbite_with_upload_subdir(
					$staging_relative,
					static function () use ( $file, $overrides ) {
						return wp_handle_upload( $file, $overrides );
					}
				)
				: wp_handle_upload( $file, $overrides );
				if ( isset( $move['error'] ) ) {
					return new WP_Error( 'clanbite_challenge_upload', sanitize_text_field( (string) $move['error'] ), array( 'status' => 400 ) );
				}

				$type = wp_check_filetype( $move['file'], null );
				if ( empty( $type['type'] ) || 0 !== strpos( (string) $type['type'], 'image/' ) ) {
					wp_delete_file( $move['file'] );
					return new WP_Error( 'clanbite_challenge_upload', __( 'Only image uploads are allowed.', 'clanbite' ), array( 'status' => 400 ) );
				}

				$att_id = wp_insert_attachment(
					array(
						'post_mime_type' => $type['type'],
						'post_title'     => sanitize_file_name( basename( $move['file'] ) ),
						'post_content'   => '',
						'post_status'    => 'inherit',
						'post_author'    => is_user_logged_in() ? (int) get_current_user_id() : 0,
					),
					$move['file']
				);

				if ( ! is_int( $att_id ) || $att_id < 1 ) {
					wp_delete_file( $move['file'] );
					return new WP_Error( 'clanbite_challenge_upload', __( 'Could not save attachment.', 'clanbite' ), array( 'status' => 500 ) );
				}

				wp_update_attachment_metadata( (int) $att_id, wp_generate_attachment_metadata( (int) $att_id, $move['file'] ) );

				return (int) $att_id;
			};
			$att_id = \clanbite_with_display_copy( 'file', $store );
			if ( is_wp_error( $att_id ) ) {
				return $att_id;
			}

			if ( defined( 'CLANBITE_TEAM_CHALLENGE_LOGO_TEAM_META' ) ) {
				update_post_meta( (int) $att_id, \CLANBITE_TEAM_CHALLENGE_LOGO_TEAM_META, (string) $team_id );
			}
			if ( defined( 'CLANBITE_ATTACHMENT_HIDE_FROM_LIBRARY' ) ) {
				update_post_meta( (int) $att_id, \CLANBITE_ATTACHMENT_HIDE_FROM_LIBRARY, '1' );
			}

			$url = wp_get_attachment_image_url( (int) $att_id, 'medium' );

			$data = $this->filter_challenge_rest_payload(
				array(
					'id'  => (int) $att_id,
					'url' => $url ? (string) $url : '',
				),
				'upload_media',
				$request
			);

			return new WP_REST_Response( $data, 201 );
		} finally {
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing
		}
	}

	/**
	 * Whether an attachment is an image suitable for challenge branding.
	 *
	 * @param int $attachment_id Attachment post ID.
	 * @return bool
	 */
	private function is_valid_challenge_logo_attachment( int $attachment_id ): bool {
		if ( $attachment_id < 1 ) {
			return false;
		}
		$post = get_post( $attachment_id );
		if ( ! ( $post instanceof WP_Post ) || 'attachment' !== $post->post_type ) {
			return false;
		}
		$mime = get_post_mime_type( $post );
		return is_string( $mime ) && str_starts_with( $mime, 'image/' );
	}

	/**
	 * Create a pending challenge and notify challenged team admins.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_create_challenge( WP_REST_Request $request ) {
		if ( ! $this->dependencies_available() ) {
			return new WP_Error( 'clanbite_challenge_unavailable', __( 'Challenges are not available.', 'clanbite' ), array( 'status' => 503 ) );
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_body_params();
		}
		if ( ! is_array( $params ) ) {
			$params = array();
		}

		$team_id = isset( $params['team_id'] ) ? (int) $params['team_id'] : 0;
		$nonce   = isset( $params['challenge_nonce'] ) ? sanitize_text_field( (string) $params['challenge_nonce'] ) : '';

		if ( ! wp_verify_nonce( $nonce, 'clanbite_team_challenge_' . $team_id ) ) {
			return new WP_Error( 'clanbite_challenge_bad_nonce', __( 'Invalid security token.', 'clanbite' ), array( 'status' => 403 ) );
		}

		$gate = $this->guest_challenge_gate( $team_id, $request );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		if ( ! $this->rate_limit_challenge_submission() ) {
			return new WP_Error( 'clanbite_challenge_rate_limited', __( 'Too many requests. Please try again later.', 'clanbite' ), array( 'status' => 429 ) );
		}

		$team_post = get_post( $team_id );
		if ( ! ( $team_post instanceof WP_Post ) || 'clanbite_team' !== $team_post->post_type || 'publish' !== $team_post->post_status ) {
			return new WP_Error( 'clanbite_challenge_bad_team', __( 'Team not found.', 'clanbite' ), array( 'status' => 404 ) );
		}

		if ( ! function_exists( 'clanbite_team_accepts_challenges' ) || ! clanbite_team_accepts_challenges( $team_id ) ) {
			return new WP_Error( 'clanbite_challenge_not_accepting', __( 'This team is not accepting challenges.', 'clanbite' ), array( 'status' => 400 ) );
		}

		$uid = is_user_logged_in() ? (int) get_current_user_id() : 0;

		if ( $uid > 0 && $this->teams && $this->teams->user_can_manage_team_on_frontend( $team_id, $uid ) ) {
			return new WP_Error( 'clanbite_challenge_own_team', __( 'You cannot challenge a team you manage.', 'clanbite' ), array( 'status' => 400 ) );
		}

		if ( $uid > 0 ) {
			if ( ! function_exists( 'clanbite_teams_user_manages_any_team' ) || ! clanbite_teams_user_manages_any_team( $uid ) ) {
				return new WP_Error( 'clanbite_challenge_forbidden', __( 'You must manage a team to send a challenge.', 'clanbite' ), array( 'status' => 403 ) );
			}
		}

		$name  = isset( $params['challenger_name'] ) ? sanitize_text_field( (string) $params['challenger_name'] ) : '';
		$email = isset( $params['challenger_email'] ) ? sanitize_email( (string) $params['challenger_email'] ) : '';
		$msg   = isset( $params['message'] ) ? sanitize_textarea_field( (string) $params['message'] ) : '';

		if ( $uid > 0 ) {
			$user = get_userdata( $uid );
			if ( $user instanceof WP_User ) {
				if ( '' === $name ) {
					$name = clanbite_get_player_name( $user, array( 'context' => 'challenge' ) ) ? (string) clanbite_get_player_name( $user, array( 'context' => 'challenge' ) ) : (string) $user->user_login;
				}
				if ( '' === $email ) {
					$email = (string) $user->user_email;
				}
			}
		}

		if ( '' === $name ) {
			return new WP_Error( 'clanbite_challenge_name', __( 'Please enter your name.', 'clanbite' ), array( 'status' => 400 ) );
		}
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'clanbite_challenge_email', __( 'Please enter a valid email address.', 'clanbite' ), array( 'status' => 400 ) );
		}

		$challenger_team_id = isset( $params['challenger_team_id'] ) ? (int) $params['challenger_team_id'] : 0;
		if ( $challenger_team_id > 0 ) {
			if ( $uid < 1 ) {
				return new WP_Error( 'clanbite_challenge_team', __( 'Invalid challenger team.', 'clanbite' ), array( 'status' => 400 ) );
			}
			$managed = function_exists( 'clanbite_teams_get_user_managed_team_ids' ) ? clanbite_teams_get_user_managed_team_ids( $uid ) : array();
			if ( ! in_array( $challenger_team_id, $managed, true ) || $challenger_team_id === $team_id ) {
				return new WP_Error( 'clanbite_challenge_team', __( 'Invalid challenger team.', 'clanbite' ), array( 'status' => 400 ) );
			}
		}

		if ( $uid > 0 && function_exists( 'clanbite_team_challenge_banned_until' ) ) {
			$sending = $challenger_team_id > 0
				? array( $challenger_team_id )
				: ( function_exists( 'clanbite_teams_get_user_managed_team_ids' ) ? clanbite_teams_get_user_managed_team_ids( $uid ) : array() );
			$banned  = array_filter( $sending, static fn( $id ): bool => clanbite_team_challenge_banned_until( (int) $id ) > 0 );
			if ( array() !== $sending && count( $banned ) === count( $sending ) ) {
				return new WP_Error( 'clanbite_challenge_banned', __( 'Your team cannot send challenges at the moment.', 'clanbite' ), array( 'status' => 403 ) );
			}
		}

		$opponent_url = isset( $params['opponent_team_url'] ) ? esc_url_raw( (string) $params['opponent_team_url'] ) : '';
		$proposed     = isset( $params['proposed_scheduled_at'] ) ? sanitize_text_field( (string) $params['proposed_scheduled_at'] ) : '';
		$team_brand   = isset( $params['challenger_team_name'] ) ? sanitize_text_field( (string) $params['challenger_team_name'] ) : '';
		$logo_att_id  = isset( $params['challenger_team_logo_id'] ) ? (int) $params['challenger_team_logo_id'] : 0;

		$snapshot = array(
			'source'             => 'manual',
			'title'              => $name,
			'logoUrl'            => '',
			'profileUrl'         => $opponent_url,
			'origin'             => '',
			'description'        => '',
			'remoteTeamId'       => 0,
			'challengedTeamSlug' => sanitize_title( (string) $team_post->post_name ),
			'challengedSiteUrl'  => trailingslashit( home_url( '/' ) ),
		);

		if ( '' !== $opponent_url ) {
			$remote = $this->fetch_remote_team_bundle( $opponent_url );
			if ( ! is_wp_error( $remote ) && ! empty( $remote['team'] ) && is_array( $remote['team'] ) ) {
				$t        = $remote['team'];
				$snapshot = array(
					'source'             => 'remote',
					'title'              => isset( $t['title'] ) ? sanitize_text_field( (string) $t['title'] ) : $name,
					'logoUrl'            => isset( $t['logoUrl'] ) ? esc_url_raw( (string) $t['logoUrl'] ) : '',
					'profileUrl'         => isset( $t['permalink'] ) ? esc_url_raw( (string) $t['permalink'] ) : $opponent_url,
					'origin'             => isset( $remote['origin'] ) ? esc_url_raw( (string) $remote['origin'] ) : '',
					'description'        => isset( $t['description'] ) ? sanitize_text_field( (string) $t['description'] ) : '',
					'remoteTeamId'       => isset( $t['id'] ) ? (int) $t['id'] : 0,
					'challengedTeamSlug' => sanitize_title( (string) $team_post->post_name ),
					'challengedSiteUrl'  => trailingslashit( home_url( '/' ) ),
				);
			}
		} elseif ( $challenger_team_id > 0 ) {
			$snapshot['source']     = 'local_team';
			$snapshot['title']      = clanbite_get_team_name( $challenger_team_id, array( 'context' => 'challenge' ) );
			$snapshot['profileUrl'] = clanbite_get_team_url( $challenger_team_id, array( 'context' => 'challenge' ) );
			if ( function_exists( 'clanbite_teams_get_display_team_avatar' ) ) {
				$snapshot['logoUrl'] = clanbite_teams_get_display_team_avatar( $challenger_team_id, false, '', 'team_challenge', 'medium' );
			} else {
				$aid = (int) get_post_meta( $challenger_team_id, 'clanbite_team_avatar_id', true );
				if ( $aid ) {
					$snapshot['logoUrl'] = (string) wp_get_attachment_image_url( $aid, 'medium' );
				}
			}
		}

		if ( 'remote' !== ( $snapshot['source'] ?? '' ) && '' !== $team_brand ) {
			$snapshot['title'] = $team_brand;
		}

		$stored_logo_attachment_id = 0;
		if ( 'remote' !== ( $snapshot['source'] ?? '' ) && $logo_att_id > 0 && $this->is_valid_challenge_logo_attachment( $logo_att_id ) ) {
			$logo_ok = function_exists( 'clanbite_team_challenge_logo_attachment_matches_team' )
				&& clanbite_team_challenge_logo_attachment_matches_team( $logo_att_id, $team_id );
			if ( $logo_ok ) {
				$logo_src = wp_get_attachment_image_url( $logo_att_id, 'medium' );
				if ( $logo_src ) {
					$snapshot['logoUrl']       = (string) $logo_src;
					$stored_logo_attachment_id = $logo_att_id;
				}
			}
		}

		// A team or site the challenged team has blocked gets the same answer as a team that is not taking challenges.
		if ( class_exists( Challenge_Blocks::class ) ) {
			$peer_site = '';
			$peer_team = 0;
			if ( 'remote' === ( $snapshot['source'] ?? '' ) ) {
				$peer_site = (string) ( $snapshot['origin'] ?? '' );
				$peer_team = (int) ( $snapshot['remoteTeamId'] ?? 0 );
			} elseif ( $challenger_team_id > 0 ) {
				$peer_team = $challenger_team_id;
			} elseif ( '' !== $opponent_url ) {
				$parts     = wp_parse_url( $opponent_url );
				$peer_site = is_array( $parts ) && ! empty( $parts['host'] ) ? ( ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] . ( ! empty( $parts['port'] ) ? ':' . $parts['port'] : '' ) ) : '';
			}
			if ( ( '' !== $peer_site || $peer_team > 0 ) && Challenge_Blocks::is_blocked( $team_id, $peer_site, $peer_team ) ) {
				return new WP_Error( 'clanbite_challenge_not_accepting', __( 'This team is not accepting challenges.', 'clanbite' ), array( 'status' => 400 ) );
			}
		}

		$scheduled_gmt = '';
		if ( '' !== $proposed ) {
			$matches = clanbite_matches();
			if ( $matches ) {
				$scheduled_gmt = $matches->sanitize_scheduled_at( $proposed );
			}
		}

		$title = sprintf(
			/* translators: %s: challenger name */
			__( 'Challenge from %s', 'clanbite' ),
			$name
		);

		$challenge_id = $this->insert_challenge_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_author' => $uid > 0 ? $uid : 0,
			)
		);

		if ( is_wp_error( $challenge_id ) ) {
			return $challenge_id;
		}

		$challenge_id = (int) $challenge_id;
		update_post_meta( $challenge_id, self::META_CHALLENGED_TEAM_ID, $team_id );
		update_post_meta( $challenge_id, self::META_CHALLENGER_USER_ID, $uid );
		update_post_meta( $challenge_id, self::META_CHALLENGER_NAME, $name );
		update_post_meta( $challenge_id, self::META_CHALLENGER_EMAIL, $email );
		update_post_meta( $challenge_id, self::META_MESSAGE, $msg );
		update_post_meta( $challenge_id, self::META_PROPOSED_SCHEDULED_AT, $scheduled_gmt );
		update_post_meta( $challenge_id, self::META_CHALLENGER_TEAM_ID, $challenger_team_id );
		update_post_meta( $challenge_id, self::META_REMOTE_TEAM_URL, $opponent_url );
		update_post_meta( $challenge_id, self::META_REMOTE_SNAPSHOT, wp_json_encode( $snapshot ) );
		update_post_meta( $challenge_id, self::META_STATUS, self::STATUS_PENDING );
		update_post_meta( $challenge_id, self::META_MATCH_ID, 0 );
		update_post_meta( $challenge_id, self::META_EVENT_ID, 0 );
		update_post_meta( $challenge_id, self::META_CHALLENGER_LOGO_ATTACHMENT_ID, $stored_logo_attachment_id );

		$this->notify_team_admins_of_challenge( $challenge_id, $team_id, $uid, $name );

		/**
		 * Fires after a team challenge is stored and notifications are queued.
		 *
		 * @param int $challenge_id Challenge post ID (`clanbite_team_challenge`).
		 * @param int $challenged_team_id Challenged `clanbite_team` ID.
		 */
		do_action( 'clanbite_team_challenge_created', $challenge_id, $team_id );

		$data = $this->filter_challenge_rest_payload(
			array(
				'success'      => true,
				'challenge_id' => $challenge_id,
				'message'      => __( 'Challenge sent. The team admins will be notified.', 'clanbite' ),
			),
			'create_challenge',
			$request
		);

		return new WP_REST_Response( $data, 201 );
	}

	/**
	 * Notify every challenged team admin (and site teams admins) about a new challenge.
	 *
	 * @param int    $challenge_id       Challenge post ID.
	 * @param int    $challenged_team_id Team ID.
	 * @param int    $actor_id           Challenger user or 0.
	 * @param string $challenger_name    Display name for the title.
	 * @return void
	 */
	private function notify_team_admins_of_challenge( int $challenge_id, int $challenged_team_id, int $actor_id, string $challenger_name ): void {
		if ( ! function_exists( 'clanbite_notify' ) || ! clanbite_notifications_extension_active() ) {
			return;
		}

		$team_title = clanbite_get_team_name( $challenged_team_id, array( 'context' => 'challenge' ) );
		// Wording is customisable under Clanbite → Settings → Teams → Messages.
		$title = clanbite_get_message(
			'team_challenge.title',
			array(
				'challenger' => $challenger_name,
				'team'       => $team_title,
			)
		);

		$url = clanbite_get_team_url( $challenged_team_id, array( 'context' => 'challenge' ) );

		$recipients = $this->get_team_admin_user_ids( $challenged_team_id );
		foreach ( $recipients as $user_id ) {
			if ( $user_id < 1 ) {
				continue;
			}
			clanbite_notify(
				$user_id,
				'team_challenge',
				$title,
				array(
					'message'     => clanbite_get_message( 'team_challenge.message' ),
					'actor_id'    => $actor_id,
					'object_type' => 'team_challenge',
					'object_id'   => $challenge_id,
					'url'         => $url ? $url : home_url( '/' ),
					'dedupe'      => true,
					'actions'     => array(
						array(
							'key'             => 'accept',
							'label'           => __( 'Accept', 'clanbite' ),
							'style'           => 'primary',
							'handler'         => 'team_challenge_accept',
							'status'          => 'accepted',
							'success_message' => clanbite_get_message( 'team_challenge.accept_success' ),
						),
						array(
							'key'             => 'decline',
							'label'           => __( 'Decline', 'clanbite' ),
							'style'           => 'secondary',
							'handler'         => 'team_challenge_decline',
							'status'          => 'declined',
							'success_message' => clanbite_get_message( 'team_challenge.decline_success' ),
						),
					),
				)
			);
		}
	}

	/**
	 * User IDs that may accept or decline a challenge for a team.
	 *
	 * @param int $team_id Team post ID.
	 * @return array<int, int>
	 */
	private function get_team_admin_user_ids( int $team_id ): array {
		if ( ! $this->teams || $team_id < 1 ) {
			return array();
		}

		$out = array();
		$map = $this->teams->get_team_member_roles_map( $team_id );

		foreach ( array_keys( $map ) as $uid ) {
			$uid = (int) $uid;
			if ( $uid < 1 ) {
				continue;
			}
			if ( $this->teams->user_is_team_admin_on_frontend( $team_id, $uid ) ) {
				$out[] = $uid;
			}
		}

		/**
		 * Filter who receives team challenge notifications for a team.
		 *
		 * @param array $out     User IDs.
		 * @param int   $team_id Team ID.
		 */
		return array_values( array_unique( array_map( 'intval', (array) apply_filters( 'clanbite_team_challenge_notify_user_ids', $out, $team_id ) ) ) );
	}

	/**
	 * Handle notification primary action: create match (+ optional event + RSVPs).
	 *
	 * @param object $notification Row object.
	 * @param int    $user_id      Acting user.
	 * @return array{success: bool, message: string, redirect?: string|null}
	 */
	public static function handle_notification_accept( object $notification, int $user_id ): array {
		$inst = self::instance();
		return $inst->process_accept( $notification, $user_id );
	}

	/**
	 * Handle decline: mark challenge declined.
	 *
	 * @param object $notification Row object.
	 * @param int    $user_id      Acting user.
	 * @return array{success: bool, message: string}
	 */
	public static function handle_notification_decline( object $notification, int $user_id ): array {
		$inst = self::instance();
		return $inst->process_decline( $notification, $user_id );
	}

	/**
	 * Process accept.
	 *
	 * @param object $notification Notification row.
	 * @param int    $user_id      User ID.
	 * @return array{success: bool, message: string, redirect?: string|null}
	 */
	private function process_accept( object $notification, int $user_id ): array {
		if ( ! $this->teams ) {
			$this->teams = clanbite_teams();
		}

		$challenge_id = (int) ( $notification->object_id ?? 0 );
		if ( $challenge_id < 1 ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid challenge.', 'clanbite' ),
			);
		}

		$post = get_post( $challenge_id );
		if ( ! ( $post instanceof WP_Post ) || self::POST_TYPE !== $post->post_type ) {
			return array(
				'success' => false,
				'message' => __( 'Challenge not found.', 'clanbite' ),
			);
		}

		$challenged_team_id = (int) get_post_meta( $challenge_id, self::META_CHALLENGED_TEAM_ID, true );
		if ( $challenged_team_id < 1 || ! $this->user_can_resolve_challenge( $challenged_team_id, $user_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'You cannot manage this challenge.', 'clanbite' ),
			);
		}

		$status = (string) get_post_meta( $challenge_id, self::META_STATUS, true );
		if ( self::STATUS_PENDING !== $status ) {
			return array(
				'success' => false,
				'message' => __( 'This challenge is no longer pending.', 'clanbite' ),
			);
		}

		if ( function_exists( 'clanbite_team_challenge_banned_until' ) && clanbite_team_challenge_banned_until( $challenged_team_id ) > 0 ) {
			return array(
				'success' => false,
				'message' => __( 'Your team cannot accept challenges at the moment.', 'clanbite' ),
			);
		}

		$existing_match = (int) get_post_meta( $challenge_id, self::META_MATCH_ID, true );
		if ( $existing_match > 0 ) {
			return array(
				'success'  => true,
				'message'  => __( 'Challenge was already accepted.', 'clanbite' ),
				'redirect' => get_permalink( $existing_match ),
			);
		}

		$matches = clanbite_matches();
		if ( ! $matches ) {
			return array(
				'success' => false,
				'message' => __( 'Matches extension is not available.', 'clanbite' ),
			);
		}

		$challenger_team_id = (int) get_post_meta( $challenge_id, self::META_CHALLENGER_TEAM_ID, true );
		$snapshot_raw       = (string) get_post_meta( $challenge_id, self::META_REMOTE_SNAPSHOT, true );
		$snapshot           = json_decode( $snapshot_raw, true );
		if ( ! is_array( $snapshot ) ) {
			$snapshot = array();
		}

		$away_id   = $challenger_team_id;
		$ext_label = isset( $snapshot['title'] ) ? sanitize_text_field( (string) $snapshot['title'] ) : '';
		$ext_logo  = isset( $snapshot['logoUrl'] ) ? clanbite_allowed_remote_image_url( esc_url_raw( (string) $snapshot['logoUrl'] ) ) : '';
		$ext_url   = isset( $snapshot['profileUrl'] ) ? esc_url_raw( (string) $snapshot['profileUrl'] ) : '';

		if ( $away_id < 1 && '' === $ext_label ) {
			$ext_label = (string) get_post_meta( $challenge_id, self::META_CHALLENGER_NAME, true );
		}

		$home_title = clanbite_get_team_name( $challenged_team_id, array( 'context' => 'challenge' ) );
		$away_title = $away_id > 0 ? clanbite_get_team_name( $away_id, array( 'context' => 'challenge' ) ) : $ext_label;
		$title      = sprintf( '%s vs %s', $home_title, $away_title );

		$scheduled = (string) get_post_meta( $challenge_id, self::META_PROPOSED_SCHEDULED_AT, true );
		if ( '' === $scheduled ) {
			$scheduled = gmdate( 'Y-m-d H:i:s' );
		}

		$match_id = $this->insert_match_post_for_user(
			$user_id,
			array(
				'post_type'    => 'clanbite_match',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_author'  => $user_id,
				'post_content' => '',
			)
		);

		if ( is_wp_error( $match_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Could not create the match.', 'clanbite' ),
			);
		}

		$match_id = (int) $match_id;
		update_post_meta( $match_id, 'clanbite_match_home_team_id', $challenged_team_id );
		update_post_meta( $match_id, 'clanbite_match_away_team_id', max( 0, $away_id ) );
		update_post_meta( $match_id, 'clanbite_match_scheduled_at', $scheduled );
		update_post_meta( $match_id, 'clanbite_match_status', $matches::STATUS_SCHEDULED );
		update_post_meta( $match_id, 'clanbite_match_visibility', $matches::VISIBILITY_PUBLIC );

		if ( $away_id < 1 ) {
			update_post_meta( $match_id, 'clanbite_match_away_external_label', $ext_label );
			update_post_meta( $match_id, 'clanbite_match_away_external_logo_url', $ext_logo );
			update_post_meta( $match_id, 'clanbite_match_away_external_profile_url', $ext_url );
		}

		$challenge_logo_id = (int) get_post_meta( $challenge_id, self::META_CHALLENGER_LOGO_ATTACHMENT_ID, true );
		if ( $away_id < 1 && $challenge_logo_id > 0 && function_exists( 'clanbite_relocate_team_challenge_logo_to_match_dir' ) ) {
			if ( clanbite_relocate_team_challenge_logo_to_match_dir( $challenge_logo_id, $challenged_team_id, $match_id ) ) {
				$new_logo = wp_get_attachment_image_url( $challenge_logo_id, 'medium' );
				if ( $new_logo ) {
					$new_logo = esc_url_raw( (string) $new_logo );
					update_post_meta( $match_id, 'clanbite_match_away_external_logo_url', $new_logo );
					$snapshot['logoUrl'] = $new_logo;
					update_post_meta( $challenge_id, self::META_REMOTE_SNAPSHOT, wp_json_encode( $snapshot ) );
				}
			}
		}

		update_post_meta( $challenge_id, self::META_STATUS, self::STATUS_ACCEPTED );
		update_post_meta( $challenge_id, self::META_MATCH_ID, $match_id );

		$event_id = $this->maybe_create_event_and_invites( $challenged_team_id, $match_id, $title, $scheduled, $user_id );
		if ( $event_id > 0 ) {
			update_post_meta( $challenge_id, self::META_EVENT_ID, $event_id );
		}

		/**
		 * Fires after a team challenge is accepted and the match exists.
		 *
		 * @param int $challenge_id Challenge post ID.
		 * @param int $match_id     New `clanbite_match` ID.
		 * @param int $challenged_team_id Home team ID.
		 */
		do_action( 'clanbite_team_challenge_accepted', $challenge_id, $match_id, $challenged_team_id );

		if ( class_exists( \Kernowdev\Clanbite\Cross_Site_Match_Sync::class ) ) {
			\Kernowdev\Clanbite\Cross_Site_Match_Sync::maybe_push_mirror_match( $challenge_id, $match_id, $challenged_team_id, $snapshot, $scheduled );
		}

		return array(
			'success'  => true,
			'message'  => __( 'Challenge accepted. Match and event were created.', 'clanbite' ),
			'redirect' => get_permalink( $match_id ),
		);
	}

	/**
	 * Process decline.
	 *
	 * @param object $notification Notification row.
	 * @param int    $user_id      User ID.
	 * @return array{success: bool, message: string}
	 */
	private function process_decline( object $notification, int $user_id ): array {
		if ( ! $this->teams ) {
			$this->teams = clanbite_teams();
		}

		$challenge_id = (int) ( $notification->object_id ?? 0 );
		$post         = get_post( $challenge_id );
		if ( ! ( $post instanceof WP_Post ) || self::POST_TYPE !== $post->post_type ) {
			return array(
				'success' => false,
				'message' => __( 'Challenge not found.', 'clanbite' ),
			);
		}

		$challenged_team_id = (int) get_post_meta( $challenge_id, self::META_CHALLENGED_TEAM_ID, true );
		if ( $challenged_team_id < 1 || ! $this->user_can_resolve_challenge( $challenged_team_id, $user_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'You cannot manage this challenge.', 'clanbite' ),
			);
		}

		$logo_aid = (int) get_post_meta( $challenge_id, self::META_CHALLENGER_LOGO_ATTACHMENT_ID, true );
		if ( $logo_aid > 0 && function_exists( 'clanbite_team_challenge_logo_attachment_matches_team' ) && clanbite_team_challenge_logo_attachment_matches_team( $logo_aid, $challenged_team_id ) ) {
			wp_delete_attachment( $logo_aid, true );
		}
		delete_post_meta( $challenge_id, self::META_CHALLENGER_LOGO_ATTACHMENT_ID );

		update_post_meta( $challenge_id, self::META_STATUS, self::STATUS_DECLINED );

		/**
		 * Fires after a pending team challenge is declined by an authorised team representative.
		 *
		 * @param int $challenge_id       Challenge post ID (`clanbite_team_challenge`).
		 * @param int $challenged_team_id Challenged team ID.
		 * @param int $user_id            Acting user ID.
		 */
		do_action( 'clanbite_team_challenge_declined', $challenge_id, $challenged_team_id, $user_id );

		// Send the captain to the conversation, where one note can say why.
		$thread   = class_exists( Challenge_Threads::class ) ? Challenge_Threads::by_challenge( $challenge_id ) : null;
		$redirect = $thread ? Challenge_Thread_Tab::thread_url( $challenged_team_id, (int) $thread['id'] ) : '';

		$result = array(
			'success' => true,
			'message' => __( 'Challenge declined.', 'clanbite' ),
		);
		if ( '' !== $redirect ) {
			$result['redirect'] = $redirect;
		}

		return $result;
	}

	/**
	 * Whether the user may accept or decline for this team.
	 *
	 * @param int $team_id Team ID.
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private function user_can_resolve_challenge( int $team_id, int $user_id ): bool {
		if ( ! $this->teams || $user_id < 1 ) {
			return false;
		}
		if ( $this->teams->user_is_teams_site_admin( $user_id ) ) {
			return true;
		}

		return $this->teams->user_is_team_admin_on_frontend( $team_id, $user_id );
	}

	/**
	 * Optionally create a team-scoped event and tentative RSVPs for roster members.
	 *
	 * @param int    $team_id    Home team ID.
	 * @param int    $match_id   Match post ID.
	 * @param string $title      Event title.
	 * @param string $scheduled  GMT mysql datetime for match.
	 * @param int    $author_id  User creating the event.
	 * @return int Event post ID or 0.
	 */
	private function maybe_create_event_and_invites( int $team_id, int $match_id, string $title, string $scheduled, int $author_id ): int {
		if ( ! function_exists( 'clanbite_events_extension_active' ) || ! clanbite_events_extension_active() ) {
			return 0;
		}
		if ( ! function_exists( 'clanbite_events_are_globally_enabled' ) || ! clanbite_events_are_globally_enabled() ) {
			return 0;
		}
		if ( ! function_exists( 'clanbite_events_are_enabled_for_team' ) || ! clanbite_events_are_enabled_for_team( $team_id ) ) {
			return 0;
		}

		$event_id = $this->insert_event_post_for_user(
			$author_id,
			array(
				'post_type'    => Event_Post_Type::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => '',
				'post_author'  => $author_id,
			)
		);

		if ( is_wp_error( $event_id ) || $event_id < 1 ) {
			return 0;
		}

		$event_id = (int) $event_id;
		update_post_meta( $event_id, 'clanbite_event_scope', Event_Post_Type::SCOPE_TEAM );
		update_post_meta( $event_id, 'clanbite_event_team_id', $team_id );
		update_post_meta( $event_id, 'clanbite_event_group_id', 0 );
		update_post_meta( $event_id, 'clanbite_event_mode', Event_Post_Type::MODE_IN_PERSON );
		update_post_meta( $event_id, 'clanbite_event_visibility', Event_Post_Type::VISIBILITY_TEAM_MEMBERS );
		update_post_meta( $event_id, 'clanbite_event_attendees_visibility', 'hidden' );
		update_post_meta( $event_id, 'clanbite_event_starts_at', $scheduled );

		if ( $this->teams ) {
			$map = $this->teams->get_team_member_roles_map( $team_id );
			foreach ( array_keys( $map ) as $member_id ) {
				$member_id = (int) $member_id;
				if ( $member_id < 1 ) {
					continue;
				}
				$role = $map[ $member_id ] ?? '';
				if ( $this->teams::TEAM_ROLE_BANNED === $role ) {
					continue;
				}
				Event_Rsvp_Data_Access::set_user_rsvp( 'clanbite_event', $event_id, $member_id, Event_Rsvp_Data_Access::STATUS_TENTATIVE );

				if ( function_exists( 'clanbite_notify' ) && clanbite_notifications_extension_active() ) {
					$event_url = $this->build_team_event_permalink( $team_id, $event_id );
					clanbite_notify(
						$member_id,
						'team_match_event',
						clanbite_get_message( 'team_match_event.title' ),
						array(
							'message' => clanbite_get_message( 'team_match_event.message' ),
							'url'     => $event_url ? $event_url : get_permalink( $match_id ),
							'dedupe'  => false,
						)
					);
				}
			}
		}

		return $event_id;
	}

	/**
	 * Build `/teams/{slug}/events/{id}/` permalink for a team-scoped event.
	 *
	 * @param int $team_id  Team post ID.
	 * @param int $event_id Event post ID.
	 * @return string
	 */
	private function build_team_event_permalink( int $team_id, int $event_id ): string {
		$team_post = get_post( $team_id );
		if ( ! ( $team_post instanceof WP_Post ) || 'clanbite_team' !== $team_post->post_type ) {
			return '';
		}
		$slug = (string) $team_post->post_name;
		if ( '' === $slug ) {
			return '';
		}

		return trailingslashit( \clanbite_teams_url( rawurlencode( $slug ) . '/events/' . $event_id ) );
	}

	/**
	 * HTTP GET discovery + public-team from a remote install.
	 *
	 * @param string $profile_url Team profile or site URL.
	 * @return array{clanbite: bool, origin?: string, team?: array<string, mixed>}|WP_Error
	 */
	private function fetch_remote_team_bundle( string $profile_url ): array|WP_Error {
		if ( ! clanbite_site_connections_enabled() ) {
			return new WP_Error( 'clanbite_connections_off', __( 'This site is not connected to other Clanbite sites. Enter your team details instead.', 'clanbite' ), array( 'status' => 403 ) );
		}

		$profile_url = esc_url_raw( $profile_url );
		if ( '' === $profile_url ) {
			return new WP_Error( 'clanbite_remote_url', __( 'Enter a valid team URL.', 'clanbite' ), array( 'status' => 400 ) );
		}

		$parsed = function_exists( 'clanbite_parse_team_profile_url' ) ? clanbite_parse_team_profile_url( $profile_url ) : null;
		$origin = is_array( $parsed ) && ! empty( $parsed['origin'] ) ? $parsed['origin'] : '';
		$slug   = is_array( $parsed ) && ! empty( $parsed['slug'] ) ? (string) $parsed['slug'] : '';

		if ( '' === $origin ) {
			$parts = wp_parse_url( $profile_url );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
				return new WP_Error( 'clanbite_remote_url', __( 'Could not read that URL.', 'clanbite' ), array( 'status' => 400 ) );
			}
			$scheme = isset( $parts['scheme'] ) && 'http' === strtolower( (string) $parts['scheme'] ) ? 'http' : 'https';
			$host   = strtolower( (string) $parts['host'] );
			$port   = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
			$origin = $scheme . '://' . $host . $port;
		}

		/**
		 * Filters whether plain-http remote sites may be contacted for challenges.
		 *
		 * Defaults to true only on `local` / `development` environments; production requires https.
		 *
		 * @param bool   $allow_http Whether http origins are allowed.
		 * @param string $origin     Resolved remote origin (scheme + host + port).
		 */
		$allow_http = (bool) apply_filters(
			'clanbite_team_challenge_remote_allow_http',
			in_array( wp_get_environment_type(), array( 'local', 'development' ), true ),
			$origin
		);
		if ( ! $allow_http && ! str_starts_with( $origin, 'https://' ) ) {
			return new WP_Error( 'clanbite_remote_url', __( 'Remote sites must use https.', 'clanbite' ), array( 'status' => 400 ) );
		}

		// Server-side fetch of a user-supplied URL: `wp_safe_remote_get()` rejects private/loopback hosts and unusual ports (SSRF), and responses are size-capped.
		$remote_args = array(
			'timeout'             => 8,
			'redirection'         => 2,
			'limit_response_size' => 256 * KB_IN_BYTES,
		);

		$discovery = wp_safe_remote_get(
			trailingslashit( $origin ) . 'wp-json/clanbite/v1/discovery',
			$remote_args
		);
		if ( is_wp_error( $discovery ) ) {
			return new WP_Error( 'clanbite_remote_unreachable', __( 'Could not reach the remote site.', 'clanbite' ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $discovery );
		if ( 200 !== $code ) {
			return new WP_Error( 'clanbite_remote_no_clanbite', __( 'That site does not appear to run Clanbite.', 'clanbite' ), array( 'status' => 404 ) );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $discovery ), true );
		if ( ! is_array( $body ) || empty( $body['clanbite'] ) ) {
			return new WP_Error( 'clanbite_remote_no_clanbite', __( 'That site does not appear to run Clanbite.', 'clanbite' ), array( 'status' => 404 ) );
		}

		if ( '' === $slug ) {
			return array(
				'clanbite' => true,
				'origin'   => $origin,
			);
		}

		$team_url = trailingslashit( $origin ) . 'wp-json/clanbite/v1/public-team?slug=' . rawurlencode( $slug );
		$team_res = wp_safe_remote_get( $team_url, $remote_args );
		if ( is_wp_error( $team_res ) ) {
			return new WP_Error( 'clanbite_remote_team', __( 'Could not load the remote team.', 'clanbite' ), array( 'status' => 502 ) );
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $team_res ) ) {
			return new WP_Error( 'clanbite_remote_team', __( 'Remote team was not found.', 'clanbite' ), array( 'status' => 404 ) );
		}
		$team_body = json_decode( (string) wp_remote_retrieve_body( $team_res ), true );

		return array(
			'clanbite' => true,
			'origin'   => $origin,
			'team'     => is_array( $team_body ) ? $team_body : array(),
		);
	}

	/**
	 * Whether a signed-out visitor may send or upload for a challenge to this team.
	 *
	 * @param int             $team_id Team being challenged.
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when allowed, otherwise a 403 error.
	 */
	private function guest_challenge_gate( int $team_id, WP_REST_Request $request ) {
		if ( is_user_logged_in() ) {
			return true;
		}
		if ( function_exists( 'clanbite_team_accepts_guest_challenges' ) && ! clanbite_team_accepts_guest_challenges( $team_id ) ) {
			return new WP_Error( 'clanbite_challenge_guests_off', __( 'Please sign in to send a challenge.', 'clanbite' ), array( 'status' => 403 ) );
		}
		/**
		 * Filters whether a signed-out visitor may challenge a team. Return false to turn guest challenges off for a team or the whole site,
		 * or to refuse a request your spam check rejects (honeypot, captcha, reputation). Logged-in people are never checked here.
		 *
		 * @since 1.15.0
		 *
		 * @param bool            $allowed Whether the guest may continue (default true).
		 * @param int             $team_id Team being challenged.
		 * @param WP_REST_Request $request The request, for the spam check to read.
		 */
		if ( ! apply_filters( 'clanbite_team_challenge_guest_allowed', true, $team_id, $request ) ) {
			return new WP_Error( 'clanbite_challenge_guests_off', __( 'Please sign in to send a challenge.', 'clanbite' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Simple per-IP rate limit for anonymous challenge spam.
	 *
	 * @param string $bucket Counter bucket (`challenge` for create/upload, `remote_team` for the remote proxy).
	 * @return bool True when allowed.
	 */
	private function rate_limit_challenge_submission( string $bucket = 'challenge' ): bool {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		// An IPv6 visitor controls a whole /64, so count the block, not the single address (rotating addresses must not reset the limit).
		if ( false !== strpos( $ip, ':' ) && false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			if ( false !== $packed ) {
				$ip = bin2hex( substr( $packed, 0, 8 ) ) . '::/64';
			}
		}
		$key = 'clanbite_ch_' . md5( $bucket . '|' . $ip );
		$n   = (int) get_transient( $key );

		/**
		 * Filters the per-IP hourly request limit for guest challenge endpoints.
		 *
		 * @param int    $limit  Maximum requests per hour per IP (default 20 for `challenge`, 30 for `remote_team`).
		 * @param string $bucket Counter bucket: `challenge` or `remote_team`.
		 */
		$limit = (int) apply_filters( 'clanbite_team_challenge_rate_limit', 'remote_team' === $bucket ? 30 : 20, $bucket );
		if ( $n >= $limit ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		return true;
	}

	/**
	 * Insert challenge CPT bypassing default caps (guest-friendly).
	 *
	 * @param array<string, mixed> $postarr Post args.
	 * @return int|WP_Error
	 */
	private function insert_challenge_post( array $postarr ): int|WP_Error {
		return $this->insert_post_with_grant( $postarr );
	}

	/**
	 * Insert match as the accepting user with a temporary capability grant.
	 *
	 * @param int                  $user_id Acting user.
	 * @param array<string, mixed> $postarr Post args.
	 * @return int|WP_Error
	 */
	private function insert_match_post_for_user( int $user_id, array $postarr ): int|WP_Error {
		return $this->insert_post_with_grant( $postarr, $user_id );
	}

	/**
	 * Insert event as the accepting user with a temporary capability grant.
	 *
	 * @param int                  $user_id Acting user.
	 * @param array<string, mixed> $postarr Post args.
	 * @return int|WP_Error
	 */
	private function insert_event_post_for_user( int $user_id, array $postarr ): int|WP_Error {
		return $this->insert_post_with_grant( $postarr, $user_id );
	}

	/**
	 * Insert post with grant.
	 *
	 * @param array<string, mixed> $postarr  Post array for {@see wp_insert_post()}.
	 * @param int                  $user_id  User to impersonate for caps (0 = current / guest).
	 * @return int|WP_Error
	 */
	private function insert_post_with_grant( array $postarr, int $user_id = 0 ): int|WP_Error {
		// Do not call `wp_set_current_user()`. Match/event rows are created during authenticated
		// notification actions where `get_current_user_id()` already equals `$user_id`; challenge
		// rows use `$user_id === 0` with a cap grant for the real visitor (guest or logged-in).
		if ( $user_id > 0 && (int) get_current_user_id() !== $user_id ) {
			return new WP_Error(
				'clanbite_insert_post_user_context',
				__( 'You need to sign in as the right user to create this.', 'clanbite' ),
				array( 'status' => 403 )
			);
		}

		$filter = static function ( $allcaps, $caps ) {
			if ( ! isset( $caps[0] ) ) {
				return $allcaps;
			}
			if ( in_array( $caps[0], array( 'create_posts', 'edit_posts', 'publish_posts' ), true ) ) {
				$allcaps['create_posts']  = true;
				$allcaps['edit_posts']    = true;
				$allcaps['publish_posts'] = true;
			}
			return $allcaps;
		};

		add_filter( 'user_has_cap', $filter, 999, 2 );
		$result = wp_insert_post( $postarr, true );
		remove_filter( 'user_has_cap', $filter, 999 );

		return $result;
	}
}
