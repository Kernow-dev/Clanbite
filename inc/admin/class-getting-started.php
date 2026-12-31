<?php
/**
 * A short "getting started" checklist for a site owner who has just installed Clanbite.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Shows what to do first, on the Clanbite screens and the Dashboard, until the first team, match and event exist or it is dismissed.
 *
 * It is not an onboarding wizard and calls no outside service: each step is a link, and a step is ticked from what is on the site
 * (a published team, a match). A person dismisses it for themselves (user meta `clanbite_getting_started_dismissed`).
 * Extend the steps with the filter `clanbite_getting_started_steps`.
 *
 * @since 1.16.0
 */
final class Getting_Started {

	private const DISMISS_META   = 'clanbite_getting_started_dismissed';
	private const DISMISS_ACTION = 'clanbite_dismiss_getting_started';

	/**
	 * Hook the notice and its dismiss link.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( self::class, 'dismiss' ) );
	}

	/**
	 * The steps, each with its label, link and whether it is done.
	 *
	 * @return array<int, array{id: string, label: string, hint: string, url: string, done: bool}>
	 */
	public static function steps(): array {
		$teams   = post_type_exists( 'clanbite_team' ) ? (int) ( wp_count_posts( 'clanbite_team' )->publish ?? 0 ) : 0;
		$matches = post_type_exists( 'clanbite_match' ) ? (int) ( wp_count_posts( 'clanbite_match' )->publish ?? 0 ) : 0;
		$steps   = array();

		if ( function_exists( 'clanbite_teams' ) && clanbite_teams() ) {
			$steps[] = array(
				'id'    => 'mode',
				'label' => __( 'Choose how teams work', 'clanbite' ),
				'hint'  => __( 'One club with its teams, several clans, or a site where members start their own.', 'clanbite' ),
				'url'   => admin_url( 'admin.php?page=clanbite&tab=ext-clanbite_teams' ),
				'done'  => false !== get_option( 'clanbite_teams_settings', false ),
			);
			$steps[] = array(
				'id'    => 'team',
				'label' => __( 'Add your first team', 'clanbite' ),
				'hint'  => __( 'A name is enough. The picture, motto and players can come later.', 'clanbite' ),
				'url'   => admin_url( 'post-new.php?post_type=clanbite_team' ),
				'done'  => $teams > 0,
			);
		}

		if ( function_exists( 'clanbite_matches' ) && clanbite_matches() ) {
			$steps[] = array(
				'id'    => 'match',
				'label' => __( 'Add a match', 'clanbite' ),
				'hint'  => __( 'Pick the two teams and a date. Scores, a live scorer and a league table follow from it.', 'clanbite' ),
				'url'   => admin_url( 'post-new.php?post_type=clanbite_match' ),
				'done'  => $matches > 0,
			);
		}

		if ( $teams > 0 && function_exists( 'clanbite_events_extension_active' ) && clanbite_events_extension_active() && function_exists( 'clanbite_teams_get_team_events_create_url' ) ) {
			$first = get_posts(
				array(
					'post_type'      => 'clanbite_team',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);
			$url   = array() !== $first ? clanbite_teams_get_team_events_create_url( (int) $first[0] ) : '';
			if ( '' !== $url ) {
				$steps[] = array(
					'id'    => 'event',
					'label' => __( 'Plan a meeting or event', 'clanbite' ),
					'hint'  => __( 'Members answer yes, maybe or no. Practice, a club night or a tournament all work.', 'clanbite' ),
					'url'   => $url,
					// There is no cheap count of events to tick this from, so it is a link, not a state.
					'done'  => false,
				);
			}
		}

		/**
		 * Filters the "getting started" steps shown on the Clanbite screens.
		 *
		 * @since 1.16.0
		 *
		 * @param array<int, array{id: string, label: string, hint: string, url: string, done: bool}> $steps Steps in order.
		 */
		return (array) apply_filters( 'clanbite_getting_started_steps', $steps );
	}

	/**
	 * Whether the checklist is shown on this screen to this person.
	 *
	 * @return bool
	 */
	private static function visible(): bool {
		if ( ! current_user_can( 'manage_options' ) || get_user_meta( get_current_user_id(), self::DISMISS_META, true ) ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'toplevel_page_clanbite', 'edit-clanbite_team', 'edit-clanbite_match' ), true ) ) {
			return false;
		}
		// Nothing left to do among the steps that can be ticked: stop asking.
		$open = array_filter(
			self::steps(),
			static fn( array $step ): bool => ! $step['done'] && 'event' !== $step['id']
		);

		return array() !== $open;
	}

	/**
	 * Print the checklist.
	 *
	 * @return void
	 */
	public static function notice(): void {
		if ( ! self::visible() ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION );
		echo '<div class="notice notice-info clanbite-getting-started"><h2>' . esc_html__( 'Getting started with Clanbite', 'clanbite' ) . '</h2>';
		echo '<p>' . esc_html__( 'For a gaming clan, a sports club, a school society or any group that meets and plays. Add a team and a match and you have something to share.', 'clanbite' ) . '</p><ol>';
		foreach ( self::steps() as $step ) {
			echo '<li>' . ( $step['done'] ? '<span aria-hidden="true">✓ </span><span class="screen-reader-text">' . esc_html__( 'Done:', 'clanbite' ) . ' </span>' : '' );
			echo '<a href="' . esc_url( $step['url'] ) . '">' . esc_html( $step['label'] ) . '</a> <span class="description">' . esc_html( $step['hint'] ) . '</span></li>';
		}
		echo '</ol><p><a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Hide this', 'clanbite' ) . '</a></p></div>';
	}

	/**
	 * Hide the checklist for the current person, then go back.
	 *
	 * @return void
	 */
	public static function dismiss(): void {
		check_admin_referer( self::DISMISS_ACTION );
		if ( current_user_can( 'manage_options' ) ) {
			update_user_meta( get_current_user_id(), self::DISMISS_META, 1 );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
