<?php
/**
 * Invite links: one system for teams, groups and anything an extension adds.
 *
 * A manager creates a link (valid for a chosen time, usable once or many times); anyone who opens it can join with one click, and Clanbite
 * remembers who invited whom. Extensions register what can be joined with {@see clanbite_register_invite_target()}; Points and Awards listen
 * to `clanbite_invite_accepted`.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Invite targets registered so far, collected once from `init` on.
 *
 * @since 1.15.0
 *
 * @return array{targets: array<string, array<string, mixed>>, collected: bool}
 */
function &clanbite_invite_state(): array {
	static $state = array(
		'targets'   => array(),
		'collected' => false,
	);

	return $state;
}

/**
 * Register something people can be invited to. Call it on the `clanbite_register_invite_targets` action.
 *
 * @since 1.15.0
 *
 * @param string               $type Lowercase slug, `a-z0-9_`: `team`, `group`.
 * @param array<string, mixed> $args {
 *     Definition.
 *
 *     @type string   $label      What it is called ("team"). Required.
 *     @type callable $describe   `( int $object_id ): array|WP_Error`. `name`, `url`, optional `avatar` (an HTML fragment) and `members` (a count).
 *                                Return a WP_Error when it no longer exists or is not open to the public. Required.
 *     @type callable $can_create `( int $object_id, int $user_id ): bool`. Who may make and revoke links for it (and whose links keep working).
 *     @type callable $can_join   `( int $object_id, int $user_id ): true|WP_Error`. Bans, membership limits: the rules the link cannot skip. Required.
 *     @type callable $join       `( int $object_id, int $user_id, object $link ): true|WP_Error`. Adds the person. Required.
 *     @type callable $is_member  `( int $object_id, int $user_id ): bool`. Whether the person already belongs. Required.
 * }
 * @return bool True when registered.
 */
function clanbite_register_invite_target( string $type, array $args ): bool {
	$type  = sanitize_key( $type );
	$state = &clanbite_invite_state();
	if ( '' === $type || isset( $state['targets'][ $type ] ) || empty( $args['label'] ) ) {
		return false;
	}
	foreach ( array( 'describe', 'can_create', 'can_join', 'join', 'is_member' ) as $callback ) {
		if ( ! isset( $args[ $callback ] ) || ! is_callable( $args[ $callback ] ) ) {
			return false;
		}
	}
	$state['targets'][ $type ] = array_merge( $args, array( 'type' => $type ) );

	return true;
}

/**
 * Every invite target.
 *
 * @since 1.15.0
 *
 * @return array<string, array<string, mixed>>
 */
function clanbite_get_invite_targets(): array {
	$state = &clanbite_invite_state();
	if ( ! $state['collected'] && ( did_action( 'init' ) || doing_action( 'init' ) ) ) {
		$state['collected'] = true;
		/**
		 * Fires once so core and extensions can register what people can be invited to with {@see clanbite_register_invite_target()}.
		 *
		 * @since 1.15.0
		 */
		do_action( 'clanbite_register_invite_targets' );
	}

	return $state['targets'];
}

/**
 * One invite target.
 *
 * @since 1.15.0
 *
 * @param string $type Target type.
 * @return array<string, mixed>|null
 */
function clanbite_get_invite_target( string $type ): ?array {
	$all = clanbite_get_invite_targets();

	return $all[ sanitize_key( $type ) ] ?? null;
}

/**
 * The choices for how long a link lasts: key => array( label, seconds ), seconds 0 meaning never.
 *
 * @since 1.15.0
 *
 * @return array<string, array{label: string, seconds: int}>
 */
function clanbite_invite_expiry_choices(): array {
	$choices = array(
		'30m'   => array(
			'label'   => __( '30 minutes', 'clanbite' ),
			'seconds' => 30 * MINUTE_IN_SECONDS,
		),
		'1h'    => array(
			'label'   => __( '1 hour', 'clanbite' ),
			'seconds' => HOUR_IN_SECONDS,
		),
		'6h'    => array(
			'label'   => __( '6 hours', 'clanbite' ),
			'seconds' => 6 * HOUR_IN_SECONDS,
		),
		'12h'   => array(
			'label'   => __( '12 hours', 'clanbite' ),
			'seconds' => 12 * HOUR_IN_SECONDS,
		),
		'1d'    => array(
			'label'   => __( '1 day', 'clanbite' ),
			'seconds' => DAY_IN_SECONDS,
		),
		'7d'    => array(
			'label'   => __( '7 days', 'clanbite' ),
			'seconds' => 7 * DAY_IN_SECONDS,
		),
		'30d'   => array(
			'label'   => __( '30 days', 'clanbite' ),
			'seconds' => 30 * DAY_IN_SECONDS,
		),
		'never' => array(
			'label'   => __( 'Never expires', 'clanbite' ),
			'seconds' => 0,
		),
	);

	/**
	 * Filters how long an invite link can last (key => label and seconds; 0 seconds means never).
	 *
	 * @since 1.15.0
	 *
	 * @param array<string, array{label: string, seconds: int}> $choices The choices.
	 */
	return (array) apply_filters( 'clanbite_invite_expiry_choices', $choices );
}

/**
 * The choices for how many people one link can bring in: number => label, 0 meaning no limit.
 *
 * @since 1.15.0
 *
 * @return array<int, string>
 */
function clanbite_invite_use_choices(): array {
	$choices = array(
		1   => __( 'One use (for one person)', 'clanbite' ),
		5   => __( '5 uses', 'clanbite' ),
		10  => __( '10 uses', 'clanbite' ),
		25  => __( '25 uses', 'clanbite' ),
		50  => __( '50 uses', 'clanbite' ),
		100 => __( '100 uses', 'clanbite' ),
		0   => __( 'No limit', 'clanbite' ),
	);

	/**
	 * Filters how many people one invite link can bring in (number => label; 0 means no limit).
	 *
	 * @since 1.15.0
	 *
	 * @param array<int, string> $choices The choices.
	 */
	return (array) apply_filters( 'clanbite_invite_use_choices', $choices );
}

/**
 * Make an invite link.
 *
 * @since 1.15.0
 *
 * @param string               $type       Target type.
 * @param int                  $object_id  What people are invited to.
 * @param int                  $creator_id Who makes it.
 * @param array<string, mixed> $args       `expires` (a key of {@see clanbite_invite_expiry_choices()}), `uses` (a key of {@see clanbite_invite_use_choices()}), `note`.
 * @return object|WP_Error The link row (`id`, `code`, `expires_at`, `max_uses`…).
 */
function clanbite_create_invite_link( string $type, int $object_id, int $creator_id, array $args = array() ) {
	return \Kernowdev\Clanbite\Invites\Service::create( $type, $object_id, $creator_id, $args );
}

/**
 * The address people open to use a link.
 *
 * @since 1.15.0
 *
 * @param string $code The link's code.
 * @return string
 */
function clanbite_get_invite_link_url( string $code ): string {
	return home_url( user_trailingslashit( 'invite/' . rawurlencode( $code ) ) );
}

/**
 * Who invited a person into something.
 *
 * @since 1.15.0
 *
 * @param int    $user_id   The person who joined.
 * @param string $type      Target type (empty: any).
 * @param int    $object_id  What they joined (0: any).
 * @return int The inviter's user ID, 0 when they were not invited by a link.
 */
function clanbite_get_inviter( int $user_id, string $type = '', int $object_id = 0 ): int {
	return \Kernowdev\Clanbite\Invites\Service::inviter_of( $user_id, $type, $object_id );
}

/**
 * How many people have joined through a person's invite links.
 *
 * @since 1.15.0
 *
 * @param int    $inviter_id The person who made the links.
 * @param string $type       Target type (empty: all).
 * @return int
 */
function clanbite_count_invited_members( int $inviter_id, string $type = '' ): int {
	return \Kernowdev\Clanbite\Invites\Service::count_invited( $inviter_id, $type );
}

/**
 * The invite links panel for one team or group: a form to make a link, the links that exist (with copy and remove buttons) and who joined.
 * Put it in a section of the settings screen; pair it with {@see clanbite_save_invite_links_form()} as that section's `save` callback.
 *
 * @since 1.15.0
 *
 * @param string $type      Target type.
 * @param int    $object_id What people are invited to.
 * @return void
 */
function clanbite_render_invite_links_panel( string $type, int $object_id ): void {
	\Kernowdev\Clanbite\Invites\Panel::render( $type, $object_id );
}

/**
 * Save the invite links form (make a link).
 *
 * @since 1.15.0
 *
 * @param string               $type      Target type.
 * @param int                  $object_id What people are invited to.
 * @param array<string, mixed> $data      The submitted fields.
 * @return array<string, mixed>|WP_Error For the settings screen: a message and a reload, or the reason it failed.
 */
function clanbite_save_invite_links_form( string $type, int $object_id, array $data ) {
	$link = \Kernowdev\Clanbite\Invites\Service::create(
		$type,
		$object_id,
		get_current_user_id(),
		array(
			'expires' => (string) ( $data['clanbite_invite_expires'] ?? '' ),
			'uses'    => (int) ( $data['clanbite_invite_uses'] ?? 0 ),
			'note'    => (string) ( $data['clanbite_invite_note'] ?? '' ),
		)
	);
	if ( is_wp_error( $link ) ) {
		return $link;
	}

	return array(
		'message' => __( 'Invite link created.', 'clanbite' ),
		'reload'  => true,
	);
}
