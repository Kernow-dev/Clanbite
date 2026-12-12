<?php
/**
 * Conversations between the captains of two teams about a challenge and the match that follows.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Teams;

defined( 'ABSPATH' ) || exit;

use Kernowdev\Clanbite\Extensions\Matches\Evidence_Files;
use WP_Error;

/**
 * One **thread** per challenge between two Clanbite teams, on this site or on two sites. Both captains (team admins and editors)
 * write from their own site; on two sites each side keeps its own copy and the sites exchange signed messages
 * ({@see Challenge_Thread_Peer}). Deleting a thread deletes only the deleter's copy.
 *
 * A message has a `kind`:
 * - `open` the challenge itself (what the challenger wrote and the time they suggested).
 * - `text` a plain message, optionally with up to three pictures.
 * - `proposal` something to agree: who hosts (`host`), a time (`time`), or any other detail (`custom`, such as a map or a server).
 * - `response` the other side's answer to a proposal (`accept`, `decline`) or the proposer's `withdraw`.
 * - `outcome` the challenged team accepted or declined the challenge.
 *
 * An accepted proposal is kept on the thread (`agreed`) and written to the match, so both sites show the same arrangement.
 * In a thread every message is from side `a` (the team of this site that owns the thread row) or side `b` (the other team).
 *
 * @since 1.13.1
 */
final class Challenge_Threads {

	public const DB_VERSION = '1';
	public const DB_OPTION  = 'clanbite_challenge_threads_db';
	public const FILE_AREA  = 'clanbite-threads';
	public const READS_META = 'clanbite_thread_reads';

	public const MAX_BODY  = 2000;
	public const MAX_FILES = 3;

	/**
	 * Largest picture sent to another site, in bytes (after it has been re-encoded).
	 */
	public const MAX_REMOTE_FILE = 1048576;

	public const KINDS = array( 'open', 'text', 'proposal', 'response', 'outcome' );

	/**
	 * Hook everything up.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( self::class, 'maybe_upgrade' ), 5 );
		add_action( 'clanbite_team_challenge_created', array( $this, 'challenge_created' ), 20, 2 );
		add_action( 'clanbite_team_challenge_accepted', array( $this, 'challenge_accepted' ), 20, 3 );
		add_action( 'clanbite_team_challenge_declined', array( $this, 'challenge_declined' ), 20, 3 );
		add_action( 'before_delete_post', array( $this, 'team_deleted' ) );
		add_action( 'clanbite_challenge_thread_message_added', array( $this, 'signal_message' ), 30 );
		add_action( 'clanbite_register_realtime_channels', array( $this, 'register_channel' ) );
		add_filter( 'clanbite_notification_types', array( $this, 'notification_types' ) );
		add_filter( 'clanbite_team_subpages', array( $this, 'tab_label' ) );
		self::register_messages();
		( new Challenge_Thread_Peer() )->register();
		( new Challenge_Thread_Rest() )->register();
		( new Challenge_Thread_Tab() )->register();
		Challenge_Thread_Privacy::register();
	}

	/**
	 * The three table names.
	 *
	 * @param string $which `threads` or `messages`.
	 * @return string
	 */
	public static function table( string $which ): string {
		global $wpdb;

		return $wpdb->prefix . 'clanbite_challenge_' . ( 'messages' === $which ? 'thread_messages' : 'threads' );
	}

	/**
	 * Create the tables.
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$threads = self::table( 'threads' );
		$msgs    = self::table( 'messages' );
		dbDelta(
			"CREATE TABLE {$threads} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid varchar(36) NOT NULL,
			local_team_id bigint(20) unsigned NOT NULL,
			peer_site varchar(190) NOT NULL DEFAULT '',
			peer_team_id bigint(20) unsigned NOT NULL DEFAULT 0,
			peer_team_name varchar(190) NOT NULL DEFAULT '',
			peer_team_url varchar(255) NOT NULL DEFAULT '',
			peer_logo_url varchar(255) NOT NULL DEFAULT '',
			role varchar(5) NOT NULL DEFAULT 'host',
			challenge_id bigint(20) unsigned NOT NULL DEFAULT 0,
			match_id bigint(20) unsigned NOT NULL DEFAULT 0,
			peer_match_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(10) NOT NULL DEFAULT 'pending',
			confirmed tinyint(1) NOT NULL DEFAULT 1,
			muted tinyint(1) NOT NULL DEFAULT 0,
			hidden_local tinyint(1) NOT NULL DEFAULT 0,
			hidden_peer tinyint(1) NOT NULL DEFAULT 0,
			agreed longtext DEFAULT NULL,
			last_message_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_gmt datetime NOT NULL,
			updated_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			KEY local_team_id (local_team_id),
			KEY peer_team_id (peer_team_id)
		) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$msgs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			thread_id bigint(20) unsigned NOT NULL,
			uid varchar(32) NOT NULL,
			side varchar(1) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			author_name varchar(120) NOT NULL DEFAULT '',
			kind varchar(10) NOT NULL DEFAULT 'text',
			body text NOT NULL,
			data longtext DEFAULT NULL,
			delivery varchar(8) NOT NULL DEFAULT '',
			attempts smallint(5) unsigned NOT NULL DEFAULT 0,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY thread_uid (thread_id,uid),
			KEY thread_id (thread_id),
			KEY delivery (delivery)
		) {$charset};"
		);
		Challenge_Blocks::create_table();
	}

	/**
	 * Create the tables once per version (also run as a maintenance step).
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_OPTION ) !== self::DB_VERSION ) {
			self::create_tables();
			update_option( self::DB_OPTION, self::DB_VERSION, true );
		}
	}

	/**
	 * Words the site owner can change under Teams → Messages.
	 *
	 * @return void
	 */
	private static function register_messages(): void {
		$tokens = array(
			'team'  => __( 'The other team’s name.', 'clanbite' ),
			'yours' => __( 'Your team’s name.', 'clanbite' ),
		);
		$define = array(
			'challenge_thread.opened'        => array( __( 'Challenge thread: a team named yours in a challenge', 'clanbite' ), '{team} says your team {yours} challenged them. Confirm it was you, or block them.' ),
			'challenge_thread.message'       => array( __( 'Challenge thread: new message', 'clanbite' ), '{team} sent your team a message' ),
			'challenge_thread.proposal'      => array( __( 'Challenge thread: new proposal', 'clanbite' ), '{team} proposed something for your match' ),
			'challenge_thread.response'      => array( __( 'Challenge thread: answer to a proposal', 'clanbite' ), '{team} answered your proposal' ),
			'challenge_thread.accepted'      => array( __( 'Challenge thread: challenge accepted', 'clanbite' ), '{team} accepted your challenge' ),
			'challenge_thread.declined'      => array( __( 'Challenge thread: challenge declined', 'clanbite' ), '{team} declined your challenge' ),
			'challenge_thread.outcome_text'  => array( __( 'Challenge thread: line added when a challenge is accepted', 'clanbite' ), 'The challenge was accepted. Agree who hosts and when you play here.' ),
			'challenge_thread.declined_text' => array( __( 'Challenge thread: line added when a challenge is declined', 'clanbite' ), 'The challenge was declined.' ),
		);
		foreach ( $define as $key => $item ) {
			clanbite_register_message(
				$key,
				array(
					'group'        => 'teams',
					'label'        => $item[0],
					'default'      => $item[1],
					'placeholders' => $tokens,
				)
			);
		}
	}

	/**
	 * Show how many messages are waiting on the Messages tab.
	 *
	 * @param mixed $registry Team subpages.
	 * @return array<string, mixed>
	 */
	public function tab_label( $registry ): array {
		$registry = is_array( $registry ) ? $registry : array();
		$user     = get_current_user_id();
		if ( $user > 0 && isset( $registry[ Challenge_Thread_Tab::ACTION ] ) ) {
			$registry[ Challenge_Thread_Tab::ACTION ]['label'] = self::tab_text( self::unread_total( $user ) );
		}

		return $registry;
	}

	/**
	 * The Messages tab's text: its name, with how many messages are waiting when there are any.
	 *
	 * @param int $count Unread messages.
	 * @return string
	 */
	public static function tab_text( int $count ): string {
		if ( $count < 1 ) {
			return __( 'Messages', 'clanbite' );
		}

		/* translators: 1: tab name, 2: number of unread messages. */
		return sprintf( __( '%1$s (%2$d)', 'clanbite' ), __( 'Messages', 'clanbite' ), $count );
	}

	/**
	 * A notification type for thread activity.
	 *
	 * @param mixed $types Types.
	 * @return array<string, mixed>
	 */
	public function notification_types( $types ): array {
		$types                     = is_array( $types ) ? $types : array();
		$types['challenge_thread'] = array(
			'label' => __( 'Challenge conversation', 'clanbite' ),
			'icon'  => 'email-alt',
		);

		return $types;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The plugin's own tables.

	/**
	 * A thread.
	 *
	 * @param int $id Thread ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'threads' ), $id ), ARRAY_A );

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * A thread by its shared ID.
	 *
	 * @param string $uuid Thread UUID.
	 * @return array<string, mixed>|null
	 */
	public static function by_uuid( string $uuid ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', self::table( 'threads' ), $uuid ), ARRAY_A );

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * The threads a team takes part in (as the thread's own team, or as the other team on this site).
	 *
	 * @param int  $team_id Team ID.
	 * @param bool $hidden  Include threads the team deleted.
	 * @return array<int, array<string, mixed>> Newest activity first.
	 */
	public static function for_team( int $team_id, bool $hidden = false ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( local_team_id = %d AND ( %d = 1 OR hidden_local = 0 ) ) OR ( peer_site = '' AND peer_team_id = %d AND ( %d = 1 OR hidden_peer = 0 ) ) ORDER BY updated_gmt DESC, id DESC LIMIT 200",
				self::table( 'threads' ),
				$team_id,
				$hidden ? 1 : 0,
				$team_id,
				$hidden ? 1 : 0
			),
			ARRAY_A
		);

		return array_map( array( self::class, 'decode' ), (array) $rows );
	}

	/**
	 * A thread's messages, oldest first.
	 *
	 * @param int $thread_id Thread ID.
	 * @param int $after     Only messages after this message ID.
	 * @param int $limit     Most to return.
	 * @return array<int, array<string, mixed>>
	 */
	public static function messages( int $thread_id, int $after = 0, int $limit = 200 ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE thread_id = %d AND id > %d ORDER BY id ASC LIMIT %d', self::table( 'messages' ), $thread_id, $after, max( 1, min( 500, $limit ) ) ), ARRAY_A );

		return array_map( array( self::class, 'decode_message' ), (array) $rows );
	}

	/**
	 * One message.
	 *
	 * @param int $id Message ID.
	 * @return array<string, mixed>|null
	 */
	public static function message( int $id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'messages' ), $id ), ARRAY_A );

		return is_array( $row ) ? self::decode_message( $row ) : null;
	}

	/**
	 * Change columns of a thread.
	 *
	 * @param int                  $id     Thread ID.
	 * @param array<string, mixed> $fields Columns. `agreed` is encoded for you.
	 * @return void
	 */
	public static function update( int $id, array $fields ): void {
		global $wpdb;

		if ( isset( $fields['agreed'] ) && is_array( $fields['agreed'] ) ) {
			$fields['agreed'] = wp_json_encode( $fields['agreed'] );
		}
		$fields['updated_gmt'] = gmdate( 'Y-m-d H:i:s' );
		$wpdb->update( self::table( 'threads' ), $fields, array( 'id' => $id ) );
	}

	/**
	 * Add a message row. A message with the same `uid` in the thread is not added twice.
	 *
	 * @param int                  $thread_id Thread ID.
	 * @param array<string, mixed> $row       Columns: `uid`, `side`, `kind`, `body`, and optionally `user_id`, `author_name`, `data`, `delivery`, `created_gmt`.
	 * @return int|WP_Error The message ID, or the existing one when it was already stored.
	 */
	public static function insert_message( int $thread_id, array $row ) {
		global $wpdb;

		$table = self::table( 'messages' );
		$uid   = (string) ( $row['uid'] ?? bin2hex( random_bytes( 12 ) ) );
		$had   = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE thread_id = %d AND uid = %s', $table, $thread_id, $uid ) );
		if ( null !== $had ) {
			return (int) $had;
		}
		$ok = $wpdb->insert(
			$table,
			array(
				'thread_id'   => $thread_id,
				'uid'         => $uid,
				'side'        => 'b' === $row['side'] ? 'b' : 'a',
				'user_id'     => (int) ( $row['user_id'] ?? 0 ),
				'author_name' => mb_substr( (string) ( $row['author_name'] ?? '' ), 0, 120 ),
				'kind'        => in_array( $row['kind'], self::KINDS, true ) ? (string) $row['kind'] : 'text',
				'body'        => (string) $row['body'],
				'data'        => wp_json_encode( $row['data'] ?? array() ),
				'delivery'    => (string) ( $row['delivery'] ?? '' ),
				'created_gmt' => (string) ( $row['created_gmt'] ?? gmdate( 'Y-m-d H:i:s' ) ),
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'save_failed', __( 'The message could not be saved.', 'clanbite' ), array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;
		self::update( $thread_id, array( 'last_message_id' => $id ) );

		return $id;
	}

	/**
	 * Whether a thread already has a message with this ID (a message may arrive twice).
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $uid       Message UID.
	 * @return bool
	 */
	public static function has_uid( int $thread_id, string $uid ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE thread_id = %d AND uid = %s', self::table( 'messages' ), $thread_id, $uid ) );
	}

	/**
	 * Change a message's delivery state.
	 *
	 * @param int                  $id     Message ID.
	 * @param array<string, mixed> $fields `delivery`, `attempts`.
	 * @return void
	 */
	public static function update_message( int $id, array $fields ): void {
		global $wpdb;

		$wpdb->update( self::table( 'messages' ), $fields, array( 'id' => $id ) );
	}

	/**
	 * Delete a person's copy of a thread.
	 *
	 * Between two sites the copy is removed outright. Between two teams on this site the thread is hidden for the one that deleted it.
	 *
	 * @param array<string, mixed> $thread Thread.
	 * @param string               $side   `a` or `b`.
	 * @return void
	 */
	public static function delete_copy( array $thread, string $side ): void {
		if ( '' !== $thread['peer_site'] ) {
			self::purge( (int) $thread['id'] );

			return;
		}
		self::update( (int) $thread['id'], array( 'a' === $side ? 'hidden_local' : 'hidden_peer' => 1 ) );
		$after = self::get( (int) $thread['id'] );
		if ( $after && ! empty( $after['hidden_local'] ) && ! empty( $after['hidden_peer'] ) ) {
			self::purge( (int) $thread['id'] );
		}
	}

	/**
	 * Remove a thread, its messages and its pictures.
	 *
	 * @param int $thread_id Thread ID.
	 * @return void
	 */
	public static function purge( int $thread_id ): void {
		global $wpdb;

		foreach ( self::messages( $thread_id, 0, 500 ) as $message ) {
			Evidence_Files::delete( $thread_id, (array) ( $message['data']['files'] ?? array() ), self::FILE_AREA );
		}
		$folder = Evidence_Files::folder( $thread_id, false, self::FILE_AREA );
		if ( '' !== $folder && is_dir( $folder ) ) {
			@rmdir( $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Only succeeds when empty.
		}
		$wpdb->delete( self::table( 'messages' ), array( 'thread_id' => $thread_id ), array( '%d' ) );
		$wpdb->delete( self::table( 'threads' ), array( 'id' => $thread_id ), array( '%d' ) );
	}

	/**
	 * Unread messages for a person in a thread (messages from the other side after the last one they read).
	 *
	 * @param array<string, mixed> $thread  Thread.
	 * @param int                  $user_id User ID.
	 * @param string               $side    The person's side.
	 * @return int
	 */
	public static function unread( array $thread, int $user_id, string $side ): int {
		global $wpdb;

		$reads = get_user_meta( $user_id, self::READS_META, true );
		$last  = is_array( $reads ) ? (int) ( $reads[ $thread['id'] ] ?? 0 ) : 0;
		$other = 'a' === $side ? 'b' : 'a';

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE thread_id = %d AND id > %d AND side = %s AND kind <> 'open'", self::table( 'messages' ), (int) $thread['id'], $last, $other ) );
	}

	// phpcs:enable WordPress.DB.DirectDatabaseQuery

	/**
	 * Mark a thread read for a person.
	 *
	 * @param int $thread_id Thread ID.
	 * @param int $user_id   User ID.
	 * @param int $upto      Last message ID read.
	 * @return void
	 */
	public static function mark_read( int $thread_id, int $user_id, int $upto ): void {
		$reads = get_user_meta( $user_id, self::READS_META, true );
		$reads = is_array( $reads ) ? $reads : array();
		if ( $upto > (int) ( $reads[ $thread_id ] ?? 0 ) ) {
			$reads[ $thread_id ] = $upto;
			update_user_meta( $user_id, self::READS_META, array_slice( $reads, -300, null, true ) );
			// Their Messages count (in every tab they have open) goes down at once.
			if ( function_exists( 'clanbite_realtime_publish_to_user' ) ) {
				clanbite_realtime_publish_to_user( $user_id, 'unread', array( 'thread' => $thread_id ) );
			}
		}
	}

	/**
	 * Which side of a thread a person is on.
	 *
	 * @param array<string, mixed> $thread  Thread.
	 * @param int                  $user_id User ID.
	 * @return string `a` (a captain of the thread's own team), `b` (a captain of the other team, only when it is on this site) or empty.
	 */
	public static function side_of( array $thread, int $user_id ): string {
		if ( $user_id < 1 || ! function_exists( 'clanbite_teams_user_can_manage' ) ) {
			return '';
		}
		if ( clanbite_teams_user_can_manage( (int) $thread['local_team_id'], $user_id ) ) {
			return 'a';
		}
		if ( '' === $thread['peer_site'] && (int) $thread['peer_team_id'] > 0 && clanbite_teams_user_can_manage( (int) $thread['peer_team_id'], $user_id ) ) {
			return 'b';
		}

		return '';
	}

	/**
	 * Register `clanbite.thread.{thread_id}` so the two captains see when the other is typing. Only the conversation's own captains may
	 * listen or type.
	 *
	 * @return void
	 */
	public function register_channel(): void {
		if ( ! function_exists( 'clanbite_register_realtime_channel' ) ) {
			return;
		}
		clanbite_register_realtime_channel(
			'clanbite.thread.{thread_id}',
			array(
				'label'     => __( 'Someone is typing in a challenge conversation.', 'clanbite' ),
				'typing'    => true,
				'authorize' => static function ( int $user_id, array $params ): bool {
					$thread = self::get( absint( $params['thread_id'] ?? 0 ) );

					return null !== $thread && '' !== self::side_of( $thread, $user_id );
				},
			)
		);
	}

	/**
	 * Tell both teams' captains' browsers a conversation has something new (the open conversation then reloads at once).
	 *
	 * Only the conversation's ID is sent. What was said is read over REST, which checks who is asking.
	 *
	 * @param array<string, mixed> $thread The thread.
	 * @return void
	 */
	public function signal_message( array $thread ): void {
		if ( ! function_exists( 'clanbite_realtime_publish_to_user' ) ) {
			return;
		}
		$teams = array( (int) $thread['local_team_id'] );
		if ( '' === $thread['peer_site'] && (int) $thread['peer_team_id'] > 0 ) {
			$teams[] = (int) $thread['peer_team_id'];
		}
		foreach ( array_unique( array_merge( ...array_map( array( self::class, 'captains' ), $teams ) ) ) as $user_id ) {
			clanbite_realtime_publish_to_user( (int) $user_id, 'thread', array( 'thread' => (int) $thread['id'] ) );
		}
	}

	/**
	 * The captains (team admins and editors) of a team: who may take part in its threads.
	 *
	 * @param int $team_id Team ID.
	 * @return int[] User IDs.
	 */
	public static function captains( int $team_id ): array {
		$teams = clanbite_teams();
		if ( ! $teams || $team_id < 1 ) {
			return array();
		}
		$out = array();
		foreach ( array_keys( $teams->get_team_member_roles_map( $team_id ) ) as $uid ) {
			if ( clanbite_teams_user_can_manage( $team_id, (int) $uid ) ) {
				$out[] = (int) $uid;
			}
		}

		return $out;
	}

	/**
	 * Check and clean what a message says.
	 *
	 * @param string               $kind Kind.
	 * @param string               $body Text.
	 * @param array<string, mixed> $data Structured part (proposal or response).
	 * @return array{body: string, data: array<string, mixed>}|WP_Error
	 */
	public static function clean_payload( string $kind, string $body, array $data ) {
		$body = mb_substr( trim( sanitize_textarea_field( $body ) ), 0, self::MAX_BODY );
		$out  = array();
		if ( 'proposal' === $kind ) {
			$type = (string) ( $data['type'] ?? '' );
			if ( 'host' === $type ) {
				$value = (string) ( $data['value'] ?? '' );
				if ( ! in_array( $value, array( 'proposer', 'other', 'neutral' ), true ) ) {
					return new WP_Error( 'bad_proposal', __( 'Choose who hosts.', 'clanbite' ), array( 'status' => 400 ) );
				}
				$out = array(
					'type'  => 'host',
					'value' => $value,
				);
			} elseif ( 'time' === $type ) {
				$when = strtotime( (string) ( $data['value'] ?? '' ) . ' UTC' );
				if ( false === $when || $when < time() - DAY_IN_SECONDS || $when > time() + YEAR_IN_SECONDS ) {
					return new WP_Error( 'bad_proposal', __( 'Choose a time in the coming year.', 'clanbite' ), array( 'status' => 400 ) );
				}
				$out = array(
					'type'  => 'time',
					'value' => gmdate( 'Y-m-d H:i:s', $when ),
				);
			} elseif ( in_array( $type, array( 'game', 'mode', 'map' ), true ) ) {
				$value = mb_substr( sanitize_text_field( (string) ( $data['value'] ?? '' ) ), 0, 80 );
				if ( '' === $value ) {
					return new WP_Error( 'bad_proposal', __( 'Choose one from the list.', 'clanbite' ), array( 'status' => 400 ) );
				}
				$out = array(
					'type'  => $type,
					'value' => $value,
				);
			} elseif ( 'custom' === $type ) {
				$label = mb_substr( sanitize_text_field( (string) ( $data['label'] ?? '' ) ), 0, 60 );
				$value = mb_substr( sanitize_text_field( (string) ( $data['value'] ?? '' ) ), 0, 200 );
				if ( '' === $label || '' === $value ) {
					return new WP_Error( 'bad_proposal', __( 'Say what it is and what you suggest.', 'clanbite' ), array( 'status' => 400 ) );
				}
				$out = array(
					'type'  => 'custom',
					'label' => $label,
					'value' => $value,
				);
			} else {
				return new WP_Error( 'bad_proposal', __( 'That kind of proposal is not available.', 'clanbite' ), array( 'status' => 400 ) );
			}
		} elseif ( 'response' === $kind ) {
			$answer = (string) ( $data['answer'] ?? '' );
			$to     = (string) ( $data['to'] ?? '' );
			if ( ! in_array( $answer, array( 'accept', 'decline', 'withdraw' ), true ) || 1 !== preg_match( '/^[a-f0-9]{24}$/', $to ) ) {
				return new WP_Error( 'bad_response', __( 'That answer is not valid.', 'clanbite' ), array( 'status' => 400 ) );
			}
			$out = array(
				'answer' => $answer,
				'to'     => $to,
			);
		} elseif ( 'outcome' === $kind ) {
			$status = (string) ( $data['status'] ?? '' );
			if ( ! in_array( $status, array( 'accepted', 'declined' ), true ) ) {
				return new WP_Error( 'bad_outcome', __( 'That outcome is not valid.', 'clanbite' ), array( 'status' => 400 ) );
			}
			$out = array( 'status' => $status );
		} elseif ( 'text' === $kind && '' === $body && empty( $data['_files'] ) ) {
			return new WP_Error( 'empty', __( 'Write a message first.', 'clanbite' ), array( 'status' => 400 ) );
		} elseif ( ! in_array( $kind, array( 'text', 'open' ), true ) ) {
			return new WP_Error( 'bad_kind', __( 'That kind of message is not available.', 'clanbite' ), array( 'status' => 400 ) );
		}

		return array(
			'body' => $body,
			'data' => $out,
		);
	}

	/**
	 * Add a message to a thread as a person on one side, and send it on.
	 *
	 * @param array<string, mixed>             $thread  Thread.
	 * @param int                              $user_id The author.
	 * @param string                           $kind    `text`, `proposal` or `response`.
	 * @param string                           $body    Text.
	 * @param array<string, mixed>             $data    Structured part.
	 * @param array<int, array<string, mixed>> $files   Uploaded pictures (entries of `$_FILES`).
	 * @return int|WP_Error The new message's ID.
	 */
	public static function post( array $thread, int $user_id, string $kind, string $body, array $data = array(), array $files = array() ) {
		$side = self::side_of( $thread, $user_id );
		if ( '' === $side ) {
			return new WP_Error( 'forbidden', __( 'Only the captains of these teams can write here.', 'clanbite' ), array( 'status' => 403 ) );
		}
		$reason_note = 'text' === $kind && self::reason_allowed( $thread, $side );
		if ( ! empty( $thread['muted'] ) || ( 'closed' === $thread['status'] ) || ( 'declined' === $thread['status'] && ! $reason_note ) ) {
			return new WP_Error( 'closed', __( 'This conversation is closed.', 'clanbite' ), array( 'status' => 409 ) );
		}
		if ( '' !== $thread['peer_site'] && empty( $thread['confirmed'] ) ) {
			return new WP_Error( 'unconfirmed', __( 'Confirm that your team sent this challenge before replying.', 'clanbite' ), array( 'status' => 409 ) );
		}
		if ( ! in_array( $kind, array( 'text', 'proposal', 'response' ), true ) ) {
			return new WP_Error( 'bad_kind', __( 'That kind of message is not available.', 'clanbite' ), array( 'status' => 400 ) );
		}
		if ( count( $files ) > self::MAX_FILES ) {
			/* translators: %d: number of pictures. */
			return new WP_Error( 'too_many_files', sprintf( __( 'Add up to %d pictures at a time.', 'clanbite' ), self::MAX_FILES ), array( 'status' => 400 ) );
		}
		$clean = self::clean_payload( $kind, $body, array_merge( $data, array( '_files' => $files ) ) );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		if ( 'response' === $kind ) {
			$checked = self::check_response( $thread, $side, $clean['data'] );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
		}
		if ( ! self::rate_ok( (int) $thread['id'], $user_id ) ) {
			return new WP_Error( 'rate_limited', __( 'You are sending messages too fast. Wait a moment.', 'clanbite' ), array( 'status' => 429 ) );
		}
		$kept = array();
		foreach ( $files as $file ) {
			$stored = Evidence_Files::store( (int) $thread['id'], (array) $file, self::FILE_AREA );
			if ( ! is_wp_error( $stored ) && '' !== $thread['peer_site'] && (int) $stored['size'] > self::MAX_REMOTE_FILE ) {
				Evidence_Files::delete( (int) $thread['id'], array( $stored ), self::FILE_AREA );
				$stored = new WP_Error( 'too_big', __( 'Pictures sent to another site can be up to 1 MB. Use a smaller one.', 'clanbite' ), array( 'status' => 413 ) );
			}
			if ( is_wp_error( $stored ) ) {
				Evidence_Files::delete( (int) $thread['id'], $kept, self::FILE_AREA );

				return $stored;
			}
			$kept[] = $stored;
		}
		if ( array() !== $kept ) {
			$clean['data']['files'] = $kept;
		}
		if ( 'text' === $kind && '' === $clean['body'] && array() === $kept ) {
			return new WP_Error( 'empty', __( 'Write a message first.', 'clanbite' ), array( 'status' => 400 ) );
		}
		$user = get_userdata( $user_id );
		$id   = self::insert_message(
			(int) $thread['id'],
			array(
				'side'        => $side,
				'user_id'     => $user_id,
				'author_name' => $user ? clanbite_get_player_name( $user, array( 'context' => 'thread' ) ) : '',
				'kind'        => $kind,
				'body'        => $clean['body'],
				'data'        => $clean['data'],
				'delivery'    => '' === $thread['peer_site'] ? '' : 'queued',
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$message = (array) self::message( $id );
		self::after_added( self::get( (int) $thread['id'] ) ?? $thread, $message, true );
		self::mark_read( (int) $thread['id'], $user_id, $id );

		return $id;
	}

	/**
	 * Whether a side may still add the one note that explains a declined challenge: the challenged team, once, after the outcome.
	 *
	 * @param array<string, mixed> $thread Thread.
	 * @param string               $side   `a` or `b`.
	 * @return bool
	 */
	public static function reason_allowed( array $thread, string $side ): bool {
		if ( 'declined' !== $thread['status'] || 'host' !== $thread['role'] && 'guest' !== $thread['role'] ) {
			return false;
		}
		// The challenged team is the host here, and on the other site the peer (side b of the guest's copy).
		$challenged_side = 'host' === $thread['role'] ? 'a' : 'b';
		if ( $side !== $challenged_side ) {
			return false;
		}
		$after_outcome = false;
		foreach ( self::messages( (int) $thread['id'], 0, 500 ) as $message ) {
			if ( 'outcome' === $message['kind'] ) {
				$after_outcome = true;
			} elseif ( $after_outcome && $message['side'] === $challenged_side && 'text' === $message['kind'] ) {
				return false;
			}
		}

		return $after_outcome;
	}

	/**
	 * Whether a person may send another message now.
	 *
	 * @param int $thread_id Thread ID.
	 * @param int $user_id   User ID.
	 * @return bool
	 */
	private static function rate_ok( int $thread_id, int $user_id ): bool {
		$key   = 'clanbite_thr_' . md5( $thread_id . '|' . $user_id );
		$count = (int) get_transient( $key );
		/**
		 * Filters how many messages one person may send in a thread in ten minutes.
		 *
		 * @since 1.13.1
		 *
		 * @param int $limit Default 30.
		 */
		if ( $count >= (int) apply_filters( 'clanbite_challenge_thread_rate_limit', 30 ) ) {
			return false;
		}
		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Check that an answer is to a proposal the other side made and that is still open.
	 *
	 * @param array<string, mixed> $thread Thread.
	 * @param string               $side   The answering side.
	 * @param array<string, mixed> $data   Cleaned response data.
	 * @return true|WP_Error
	 */
	public static function check_response( array $thread, string $side, array $data ) {
		$proposal = self::proposal_by_uid( (int) $thread['id'], (string) $data['to'] );
		if ( ! $proposal ) {
			return new WP_Error( 'no_proposal', __( 'That proposal no longer exists.', 'clanbite' ), array( 'status' => 404 ) );
		}
		if ( 'open' !== self::proposal_state( (int) $thread['id'], $proposal ) ) {
			return new WP_Error( 'answered', __( 'That proposal has already been answered.', 'clanbite' ), array( 'status' => 409 ) );
		}
		// The other side answers; only the proposer withdraws.
		$ok = 'withdraw' === $data['answer'] ? $proposal['side'] === $side : $proposal['side'] !== $side;

		return $ok ? true : new WP_Error( 'forbidden', __( 'You cannot answer your own proposal.', 'clanbite' ), array( 'status' => 403 ) );
	}

	/**
	 * A proposal message by its ID within a thread.
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $uid       Message UID.
	 * @return array<string, mixed>|null
	 */
	public static function proposal_by_uid( int $thread_id, string $uid ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE thread_id = %d AND uid = %s AND kind = 'proposal'", self::table( 'messages' ), $thread_id, $uid ), ARRAY_A );

		return is_array( $row ) ? self::decode_message( $row ) : null;
	}

	/**
	 * Where a proposal stands: `open`, `accepted`, `declined` or `withdrawn`.
	 *
	 * @param int                  $thread_id Thread ID.
	 * @param array<string, mixed> $proposal  The proposal message.
	 * @return string
	 */
	public static function proposal_state( int $thread_id, array $proposal ): string {
		foreach ( self::messages( $thread_id, (int) $proposal['id'], 500 ) as $message ) {
			if ( 'response' === $message['kind'] && ( $message['data']['to'] ?? '' ) === $proposal['uid'] ) {
				return array(
					'accept'   => 'accepted',
					'decline'  => 'declined',
					'withdraw' => 'withdrawn',
				)[ $message['data']['answer'] ] ?? 'open';
			}
		}

		return 'open';
	}

	/**
	 * What follows a message being stored, here or received: apply its effect, tell the people it is for, send it on.
	 *
	 * @param array<string, mixed> $thread    Thread.
	 * @param array<string, mixed> $message   Message.
	 * @param bool                 $outgoing  Whether it was written on this site (so it must be sent to the other site).
	 * @return void
	 */
	public static function after_added( array $thread, array $message, bool $outgoing ): void {
		if ( 'response' === $message['kind'] && 'accept' === ( $message['data']['answer'] ?? '' ) ) {
			$proposal = self::proposal_by_uid( (int) $thread['id'], (string) $message['data']['to'] );
			if ( $proposal ) {
				self::agree( $thread, $proposal );
			}
		}
		if ( 'outcome' === $message['kind'] ) {
			self::update( (int) $thread['id'], array( 'status' => 'accepted' === $message['data']['status'] ? 'accepted' : 'declined' ) );
		}
		self::notify_others( self::get( (int) $thread['id'] ) ?? $thread, $message );
		if ( $outgoing && '' !== $thread['peer_site'] && class_exists( Challenge_Thread_Peer::class ) ) {
			Challenge_Thread_Peer::schedule( (int) $message['id'], 0 );
		}

		/**
		 * Fires after a message was added to a challenge thread, written here or received from the other site.
		 *
		 * @since 1.13.1
		 *
		 * @param array<string, mixed> $thread   The thread.
		 * @param array<string, mixed> $message  The message.
		 * @param bool                 $outgoing True when written on this site.
		 */
		do_action( 'clanbite_challenge_thread_message_added', $thread, $message, $outgoing );
	}

	/**
	 * Record an accepted proposal on the thread and the match.
	 *
	 * @param array<string, mixed> $thread   Thread.
	 * @param array<string, mixed> $proposal The proposal message.
	 * @return void
	 */
	private static function agree( array $thread, array $proposal ): void {
		$agreed = (array) ( $thread['agreed'] ?? array() );
		$data   = (array) $proposal['data'];
		if ( 'host' === $data['type'] ) {
			// Side `a` is the team of this site, which is the home team of this site's copy of the match.
			$proposer       = $proposal['side'];
			$agreed['host'] = 'neutral' === $data['value'] ? 'neutral' : ( ( 'proposer' === $data['value'] ) === ( 'a' === $proposer ) ? 'home' : 'away' );
		} elseif ( 'time' === $data['type'] ) {
			$agreed['time'] = (string) $data['value'];
		} elseif ( in_array( $data['type'], array( 'game', 'mode', 'map' ), true ) ) {
			$agreed[ $data['type'] ] = (string) $data['value'];
		} else {
			$agreed['custom']                   = (array) ( $agreed['custom'] ?? array() );
			$agreed['custom'][ $data['label'] ] = (string) $data['value'];
		}
		self::update( (int) $thread['id'], array( 'agreed' => $agreed ) );
		self::sync_to_match( self::get( (int) $thread['id'] ) ?? $thread );
	}

	/**
	 * Write what was agreed to this site's copy of the match (and its event).
	 *
	 * @param array<string, mixed> $thread Thread.
	 * @return void
	 */
	public static function sync_to_match( array $thread ): void {
		$match  = (int) $thread['match_id'];
		$agreed = (array) ( $thread['agreed'] ?? array() );
		if ( $match < 1 || array() === $agreed ) {
			return;
		}
		if ( isset( $agreed['host'] ) ) {
			update_post_meta( $match, 'clanbite_match_host_side', (string) $agreed['host'] );
		}

		// A game, mode or map is set only if this site has it; anything it does not have is kept as a plain detail.
		if ( class_exists( \Kernowdev\Clanbite\Extensions\Matches\Games::class ) && ( isset( $agreed['game'] ) || isset( $agreed['mode'] ) || isset( $agreed['map'] ) ) ) {
			$missed = \Kernowdev\Clanbite\Extensions\Matches\Games::apply_to_match( $match, array_intersect_key( $agreed, array_flip( array( 'game', 'mode', 'map' ) ) ) );
			if ( array() !== $missed ) {
				$details = get_post_meta( $match, 'clanbite_match_agreed_details', true );
				$details = is_array( $details ) ? $details : array();
				$labels  = array(
					'game' => __( 'Game', 'clanbite' ),
					'mode' => __( 'Game mode', 'clanbite' ),
					'map'  => __( 'Map', 'clanbite' ),
				);
				foreach ( $missed as $key => $value ) {
					$details[ $labels[ $key ] ] = $value;
				}
				update_post_meta( $match, 'clanbite_match_agreed_details', $details );
			}
		}
		if ( ! empty( $agreed['custom'] ) ) {
			update_post_meta( $match, 'clanbite_match_agreed_details', (array) $agreed['custom'] );
		}
		$status = (string) get_post_meta( $match, 'clanbite_match_status', true );
		if ( ! empty( $agreed['time'] ) && in_array( $status, array( 'scheduled', '' ), true ) ) {
			update_post_meta( $match, 'clanbite_match_scheduled_at', (string) $agreed['time'] );
			$event = (int) ( $thread['challenge_id'] > 0 ? get_post_meta( (int) $thread['challenge_id'], Team_Challenges::META_EVENT_ID, true ) : 0 );
			if ( $event > 0 ) {
				update_post_meta( $event, 'clanbite_event_starts_at', (string) $agreed['time'] );
			}
		}

		/**
		 * Fires after what two teams agreed was written to the match.
		 *
		 * @since 1.13.1
		 *
		 * @param int                  $match  Match post ID.
		 * @param array<string, mixed> $agreed What was agreed: `host` (`home`, `away` or `neutral`), `time`, `custom`.
		 * @param array<string, mixed> $thread The thread.
		 */
		do_action( 'clanbite_challenge_thread_agreed', $match, $agreed, $thread );
	}

	/**
	 * Tell the captains the message is for.
	 *
	 * @param array<string, mixed> $thread  Thread.
	 * @param array<string, mixed> $message Message.
	 * @return void
	 */
	private static function notify_others( array $thread, array $message ): void {
		if ( ! function_exists( 'clanbite_notify' ) || ! clanbite_notifications_extension_active() ) {
			return;
		}
		$recipients = array();
		$team_name  = '';
		$yours      = '';
		if ( 'open' === $message['kind'] ) {
			// Only the team that is told it was named in a challenge needs a prompt.
			if ( 'guest' !== $thread['role'] ) {
				return;
			}
			$recipients = self::captains( (int) $thread['local_team_id'] );
			$team_name  = (string) $thread['peer_team_name'];
			$yours      = get_the_title( (int) $thread['local_team_id'] );
		} elseif ( 'a' === $message['side'] ) {
			// From this site's team: only a team on this site can be told here.
			if ( '' === $thread['peer_site'] ) {
				$recipients = self::captains( (int) $thread['peer_team_id'] );
				$team_name  = get_the_title( (int) $thread['local_team_id'] );
				$yours      = get_the_title( (int) $thread['peer_team_id'] );
			}
		} else {
			$recipients = self::captains( (int) $thread['local_team_id'] );
			$team_name  = (string) $thread['peer_team_name'];
			$yours      = get_the_title( (int) $thread['local_team_id'] );
		}
		if ( array() === $recipients ) {
			return;
		}
		$key = 'challenge_thread.message';
		if ( 'proposal' === $message['kind'] ) {
			$key = 'challenge_thread.proposal';
		} elseif ( 'response' === $message['kind'] ) {
			$key = 'challenge_thread.response';
		} elseif ( 'outcome' === $message['kind'] ) {
			$key = 'accepted' === ( $message['data']['status'] ?? '' ) ? 'challenge_thread.accepted' : 'challenge_thread.declined';
		} elseif ( 'open' === $message['kind'] ) {
			$key = 'challenge_thread.opened';
		}
		$url   = Challenge_Thread_Tab::thread_url( 'open' !== $message['kind'] && 'a' === $message['side'] ? (int) $thread['peer_team_id'] : (int) $thread['local_team_id'], (int) $thread['id'] );
		$title = clanbite_get_message(
			$key,
			array(
				'team'  => $team_name,
				'yours' => $yours,
			)
		);
		foreach ( $recipients as $recipient ) {
			if ( (int) $recipient === (int) $message['user_id'] ) {
				continue;
			}
			clanbite_notify(
				$recipient,
				'challenge_thread',
				$title,
				array(
					'message'     => wp_trim_words( (string) $message['body'], 20 ),
					'object_type' => 'challenge_thread',
					'object_id'   => (int) $thread['id'],
					'url'         => $url,
					'dedupe'      => false,
				)
			);
		}
	}

	/**
	 * A challenge was made: open a conversation with the challenging team when it is a Clanbite team.
	 *
	 * @param mixed $challenge_id Challenge ID.
	 * @param mixed $team_id      Challenged team.
	 * @return void
	 */
	public function challenge_created( $challenge_id, $team_id ): void {
		$challenge_id = (int) $challenge_id;
		$team_id      = (int) $team_id;
		$snapshot     = json_decode( (string) get_post_meta( $challenge_id, Team_Challenges::META_REMOTE_SNAPSHOT, true ), true );
		$snapshot     = is_array( $snapshot ) ? $snapshot : array();
		$source       = (string) ( $snapshot['source'] ?? '' );
		$peer_site    = '';
		$peer_team    = 0;
		if ( 'local_team' === $source ) {
			$peer_team = (int) get_post_meta( $challenge_id, Team_Challenges::META_CHALLENGER_TEAM_ID, true );
		} elseif ( 'remote' === $source && function_exists( 'clanbite_site_connections_enabled' ) && clanbite_site_connections_enabled() ) {
			$peer_site = trailingslashit( (string) ( $snapshot['origin'] ?? '' ) );
			$peer_team = (int) ( $snapshot['remoteTeamId'] ?? 0 );
		}
		if ( $peer_team < 1 || ( '' !== $peer_site && '/' === $peer_site ) ) {
			return;
		}
		$uuid = wp_generate_uuid4();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		$wpdb->insert(
			self::table( 'threads' ),
			array(
				'uuid'           => $uuid,
				'local_team_id'  => $team_id,
				'peer_site'      => $peer_site,
				'peer_team_id'   => $peer_team,
				'peer_team_name' => mb_substr( (string) ( $snapshot['title'] ?? '' ), 0, 190 ),
				'peer_team_url'  => mb_substr( (string) ( $snapshot['profileUrl'] ?? '' ), 0, 255 ),
				'peer_logo_url'  => mb_substr( (string) ( $snapshot['logoUrl'] ?? '' ), 0, 255 ),
				'role'           => 'host',
				'challenge_id'   => $challenge_id,
				'status'         => 'pending',
				'confirmed'      => 1,
				'created_gmt'    => gmdate( 'Y-m-d H:i:s' ),
				'updated_gmt'    => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$thread_id = (int) $wpdb->insert_id;
		if ( $thread_id < 1 ) {
			return;
		}
		update_post_meta( $challenge_id, 'clanbite_challenge_thread_uuid', $uuid );
		if ( '' === $peer_site ) {
			$peer_name = clanbite_get_team_name( $peer_team, array( 'context' => 'thread' ) );
			self::update(
				$thread_id,
				array(
					'peer_team_name' => $peer_name,
					'peer_team_url'  => clanbite_get_team_url( $peer_team, array( 'context' => 'thread' ) ),
				)
			);
		}
		$data = array(
			'proposed_at' => (string) get_post_meta( $challenge_id, Team_Challenges::META_PROPOSED_SCHEDULED_AT, true ),
		);
		$name = (string) get_post_meta( $challenge_id, Team_Challenges::META_CHALLENGER_NAME, true );
		$id   = self::insert_message(
			$thread_id,
			array(
				'side'        => 'b',
				'user_id'     => 0,
				'author_name' => $name,
				'kind'        => 'open',
				'body'        => (string) get_post_meta( $challenge_id, Team_Challenges::META_MESSAGE, true ),
				'data'        => $data,
				'delivery'    => '' === $peer_site ? '' : 'queued',
			)
		);
		if ( ! is_wp_error( $id ) && '' !== $peer_site ) {
			Challenge_Thread_Peer::schedule( (int) $id, 0 );
		}
	}

	/**
	 * The challenge was accepted: say so, link the match, and tell the other team.
	 *
	 * @param mixed $challenge_id Challenge ID.
	 * @param mixed $match_id     New match.
	 * @return void
	 */
	public function challenge_accepted( $challenge_id, $match_id ): void {
		$thread = self::by_challenge( (int) $challenge_id );
		if ( ! $thread ) {
			return;
		}
		self::update( (int) $thread['id'], array( 'match_id' => (int) $match_id ) );
		self::sync_to_match( self::get( (int) $thread['id'] ) ?? $thread );
		$this->outcome( $thread, 'accepted' );
	}

	/**
	 * The challenge was declined.
	 *
	 * @param mixed $challenge_id Challenge ID.
	 * @return void
	 */
	public function challenge_declined( $challenge_id ): void {
		$thread = self::by_challenge( (int) $challenge_id );
		if ( $thread ) {
			$this->outcome( $thread, 'declined' );
		}
	}

	/**
	 * Add the outcome message (from the challenged team) and send it.
	 *
	 * @param array<string, mixed> $thread Thread.
	 * @param string               $status `accepted` or `declined`.
	 * @return void
	 */
	private function outcome( array $thread, string $status ): void {
		$reason = (string) get_transient( 'clanbite_thr_reason_' . (int) $thread['id'] );
		delete_transient( 'clanbite_thr_reason_' . (int) $thread['id'] );
		$line = 'accepted' === $status ? clanbite_get_message( 'challenge_thread.outcome_text' ) : clanbite_get_message( 'challenge_thread.declined_text' );
		$body = trim( $line . ( '' !== $reason ? "\n" . $reason : '' ) );
		$user = get_current_user_id();
		$id   = self::insert_message(
			(int) $thread['id'],
			array(
				'side'        => 'a',
				'user_id'     => $user,
				'author_name' => $user ? clanbite_get_player_name( (int) $user, array( 'context' => 'thread' ) ) : '',
				'kind'        => 'outcome',
				'body'        => mb_substr( $body, 0, self::MAX_BODY ),
				'data'        => array( 'status' => $status ),
				'delivery'    => '' === $thread['peer_site'] ? '' : 'queued',
			)
		);
		if ( ! is_wp_error( $id ) ) {
			self::after_added( self::get( (int) $thread['id'] ) ?? $thread, (array) self::message( (int) $id ), true );
		}
	}

	/**
	 * The conversation behind a match.
	 *
	 * @param int $match_id Match post ID.
	 * @return array<string, mixed>|null
	 */
	public static function by_match( int $match_id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE match_id = %d ORDER BY id LIMIT 1', self::table( 'threads' ), $match_id ), ARRAY_A );

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * Unread messages across every team a person is a captain of.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	public static function unread_total( int $user_id ): int {
		static $cache = array();
		if ( isset( $cache[ $user_id ] ) ) {
			return $cache[ $user_id ];
		}
		$total = 0;
		$seen  = array();
		$teams = function_exists( 'clanbite_teams_get_user_managed_team_ids' ) ? clanbite_teams_get_user_managed_team_ids( $user_id ) : array();
		foreach ( $teams as $team ) {
			foreach ( self::for_team( (int) $team ) as $thread ) {
				if ( isset( $seen[ $thread['id'] ] ) ) {
					continue;
				}
				$seen[ $thread['id'] ] = true;
				$side                  = self::side_of( $thread, $user_id );
				$total                += '' === $side ? 0 : self::unread( $thread, $user_id, $side );
			}
		}

		return $cache[ $user_id ] = $total; // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments.Found -- A per-request cache.
	}

	/**
	 * A thread by the challenge it came from.
	 *
	 * @param int $challenge_id Challenge ID.
	 * @return array<string, mixed>|null
	 */
	public static function by_challenge( int $challenge_id ): ?array {
		$uuid = (string) get_post_meta( $challenge_id, 'clanbite_challenge_thread_uuid', true );

		return '' === $uuid ? null : self::by_uuid( $uuid );
	}

	/**
	 * Link the match a mirrored challenge created on this site to its thread.
	 *
	 * @param string $uuid          Thread UUID.
	 * @param string $source_site   The site that sent the match.
	 * @param int    $match_id      The new match here.
	 * @param int    $peer_match_id The match on the other site.
	 * @return void
	 */
	public static function link_match( string $uuid, string $source_site, int $match_id, int $peer_match_id ): void {
		$thread = self::by_uuid( $uuid );
		if ( ! $thread || Challenge_Blocks::site_key( (string) $thread['peer_site'] ) !== Challenge_Blocks::site_key( $source_site ) ) {
			return;
		}
		self::update(
			(int) $thread['id'],
			array(
				'match_id'      => $match_id,
				'peer_match_id' => $peer_match_id,
			)
		);
		self::sync_to_match( self::get( (int) $thread['id'] ) ?? $thread );
	}

	/**
	 * Drop a deleted team's threads and blocks.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function team_deleted( $post_id ): void {
		if ( 'clanbite_team' !== get_post_type( (int) $post_id ) ) {
			return;
		}
		foreach ( self::for_team( (int) $post_id, true ) as $thread ) {
			if ( (int) $thread['local_team_id'] === (int) $post_id ) {
				self::purge( (int) $thread['id'] );
			} else {
				self::delete_copy( $thread, 'b' );
			}
		}
		Challenge_Blocks::delete_for_team( (int) $post_id );
	}

	/**
	 * Make a thread's columns usable.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function decode( array $row ): array {
		$agreed        = json_decode( (string) ( $row['agreed'] ?? '' ), true );
		$row['agreed'] = is_array( $agreed ) ? $agreed : array();
		foreach ( array( 'id', 'local_team_id', 'peer_team_id', 'challenge_id', 'match_id', 'peer_match_id', 'last_message_id' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}

		return $row;
	}

	/**
	 * Make a message's columns usable.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function decode_message( array $row ): array {
		$data        = json_decode( (string) ( $row['data'] ?? '' ), true );
		$row['data'] = is_array( $data ) ? $data : array();
		foreach ( array( 'id', 'thread_id', 'user_id', 'attempts' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}

		return $row;
	}
}
