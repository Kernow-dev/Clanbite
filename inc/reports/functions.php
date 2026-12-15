<?php
/**
 * Reporting content: one system for every kind of content, owned by core.
 *
 * Anything a member can report (a forum reply, a feed post, a team, a player) registers as a *target* with
 * {@see clanbite_register_report_target()}. Core then supplies the report button, the table, the REST routes, the moderation queue,
 * the notifications and the hooks, so an extension never builds its own. A target says how to describe its content, who may report
 * it, who may handle a report about it, and which extra actions a moderator has (remove the post, warn the author…).
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registered report targets (keyed by type), collected once from `init` on.
 *
 * @since 1.15.0
 *
 * @return array{targets: array<string, array<string, mixed>>, collected: bool}
 */
function &clanbite_report_targets_state(): array {
	static $state = array(
		'targets'   => array(),
		'collected' => false,
	);

	return $state;
}

/**
 * Register something members can report. Call it on the `clanbite_register_report_targets` action.
 *
 * @since 1.15.0
 *
 * @param string               $type Lowercase slug, `a-z0-9_`: `forum_reply`, `social_post`, `team`.
 * @param array<string, mixed> $args {
 *     Definition.
 *
 *     @type string   $label      What it is called ("Forum reply"). Required.
 *     @type callable $resolve    `( int $target_id ): array|WP_Error`. Describes the content: `author_id` (0 when there is no author), `title`,
 *                                `excerpt`, `url`, `context_id` (the forum, group or team it belongs to) and `parent_id`. Return a WP_Error when
 *                                it does not exist (or may not be reported). Required.
 *     @type callable $can_report `( int $viewer_id, array $content, int $target_id ): true|WP_Error`. Extra rules on top of "signed in, not your own".
 *     @type callable $can_handle `( int $viewer_id, object $report ): bool`. Who may act on a report about it. Default: site managers only.
 *     @type callable $scope      `( int $viewer_id ): int[]|true`. The `context_id`s the viewer moderates, so the queue shows them only those; `true` when they
 *                                handle every report of this type. Default: none.
 *     @type callable $notify     `( object $report, array $content ): int[]`. Who else is told when this is reported (a group's managers, a forum's moderators), on top of the site's managers. Each person is still checked with `can_handle`. Default: site managers only.
 *     @type bool     $community  `true` when the people who handle this are the community's own managers (a group's managers, a team's captains).
 *                                Their `can_handle`, `scope` and `notify` only count while the site owner has switched on General → Moderation → "Let group
 *                                managers and team captains handle reports" (off by default); site managers always handle it. Leave it off for something
 *                                moderated by people the site owner appoints elsewhere, such as forum moderators.
 *     @type array    $actions    Extra moderator actions: `array( id => array( 'label' => …, 'callback' => ( object $report, int $handler_id,
 *                                array $content ): true|WP_Error, 'can' => ( int $handler_id, object $report, array $content ): bool ) )`.
 * }
 * @return bool True when registered.
 */
function clanbite_register_report_target( string $type, array $args ): bool {
	$args['community'] = ! empty( $args['community'] );
	$type              = sanitize_key( $type );
	$state             = &clanbite_report_targets_state();
	if ( '' === $type || isset( $state['targets'][ $type ] ) || empty( $args['label'] ) || ! isset( $args['resolve'] ) || ! is_callable( $args['resolve'] ) ) {
		return false;
	}
	foreach ( array( 'can_report', 'can_handle', 'scope', 'notify' ) as $callback ) {
		if ( isset( $args[ $callback ] ) && ! is_callable( $args[ $callback ] ) ) {
			unset( $args[ $callback ] );
		}
	}
	$actions = array();
	foreach ( (array) ( $args['actions'] ?? array() ) as $id => $action ) {
		if ( is_array( $action ) && ! empty( $action['label'] ) && isset( $action['callback'] ) && is_callable( $action['callback'] ) ) {
			$actions[ sanitize_key( (string) $id ) ] = $action;
		}
	}
	$state['targets'][ $type ] = array_merge(
		array(
			'can_report' => null,
			'can_handle' => null,
			'scope'      => null,
			'notify'     => null,
		),
		$args,
		array(
			'type'    => $type,
			'actions' => $actions,
		)
	);

	return true;
}

/**
 * Every report target. Registrations are collected once, from `init` on.
 *
 * @since 1.15.0
 *
 * @return array<string, array<string, mixed>>
 */
function clanbite_get_report_targets(): array {
	$state = &clanbite_report_targets_state();
	if ( ! $state['collected'] && ( did_action( 'init' ) || doing_action( 'init' ) ) ) {
		$state['collected'] = true;
		/**
		 * Fires once so core and extensions can register what members may report with {@see clanbite_register_report_target()}.
		 *
		 * @since 1.15.0
		 */
		do_action( 'clanbite_register_report_targets' );
	}

	return $state['targets'];
}

/**
 * One report target.
 *
 * @since 1.15.0
 *
 * @param string $type Target type.
 * @return array<string, mixed>|null
 */
function clanbite_get_report_target( string $type ): ?array {
	$all = clanbite_get_report_targets();

	return $all[ sanitize_key( $type ) ] ?? null;
}

/**
 * Report something.
 *
 * @since 1.15.0
 *
 * @param int    $reporter_id The person reporting.
 * @param string $target_type A registered target type.
 * @param int    $target_id   What is reported.
 * @param string $reason      Why.
 * @param bool   $escalate    Keep it for site moderators only (the group's or team's own managers never see it). Only applies to something that
 *                            belongs to a group or team whose managers may handle reports; otherwise ignored.
 * @return int|\WP_Error The new report's ID.
 */
function clanbite_report_content( int $reporter_id, string $target_type, int $target_id, string $reason, bool $escalate = false ) {
	return \Kernowdev\Clanbite\Reports\Service::create( $reporter_id, $target_type, $target_id, $reason, $escalate );
}

/**
 * One report.
 *
 * @since 1.15.0
 *
 * @param int $report_id Report ID.
 * @return object|null The row (`id`, `target_type`, `target_id`, `context_id`, `parent_id`, `reporter_id`, `reason`, `status`, `moderator_response`, `handled_by`, `handled_at`, `created_at`).
 */
function clanbite_get_report( int $report_id ): ?object {
	return \Kernowdev\Clanbite\Reports\Service::get( $report_id );
}

/**
 * Whether a person can open the moderation queue (a site manager, or someone who moderates a part of the site).
 *
 * @since 1.15.0
 *
 * @param int $user_id Person.
 * @return bool
 */
function clanbite_user_can_view_reports( int $user_id ): bool {
	return \Kernowdev\Clanbite\Reports\Service::can_access_queue( $user_id );
}

/**
 * A "Report" button for something a member can report.
 *
 * It opens a small form, sends the report through the REST API and tells the person it was received. It prints nothing when the
 * viewer is signed out, when the target is not registered, or when it is the viewer's own content.
 *
 * @since 1.15.0
 *
 * @param string               $target_type A registered target type.
 * @param int                  $target_id   What is reported.
 * @param array<string, mixed> $args        `label` (the button text), `class`, `context` (where it is shown).
 * @return string Escaped HTML, empty when the viewer cannot report it.
 */
function clanbite_render_report_button( string $target_type, int $target_id, array $args = array() ): string {
	return \Kernowdev\Clanbite\Reports\Button::render( $target_type, $target_id, $args );
}

/**
 * Whether a group's managers and a team's captains may handle reports from their own group or team.
 *
 * Off by default: only site managers handle reports. The site owner turns it on under General → Moderation. It only affects targets
 * registered with `community => true` (see {@see clanbite_register_report_target()}).
 *
 * @since 1.15.1
 *
 * @return bool
 */
function clanbite_reports_community_moderation_enabled(): bool {
	$settings = get_option( 'clanbite_general_settings', array() );
	$enabled  = is_array( $settings ) && ! empty( $settings['reports_community_moderators'] );

	/**
	 * Filters whether community managers (group managers, team captains) handle reports from their own group or team.
	 *
	 * @since 1.15.1
	 *
	 * @param bool $enabled Whether the site owner turned the setting on.
	 */
	return (bool) apply_filters( 'clanbite_reports_community_moderation', $enabled );
}
