<?php
/**
 * Server-side render for the Team Profile Navigation block.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

$team_id = function_exists( 'clanbite_team_profile_context_team_id' ) ? clanbite_team_profile_context_team_id() : 0;
if ( $team_id < 1 ) {
	return;
}

$current_slug = function_exists( 'clanbite_team_profile_route_current_slug' ) ? clanbite_team_profile_route_current_slug() : '';

$subpages = function_exists( 'clanbite_get_team_subpages' ) ? clanbite_get_team_subpages() : array();
$base_url = trailingslashit( get_permalink( $team_id ) );

/**
 * Filter the label for the team profile home link.
 *
 * @param string $label   Default label.
 * @param int    $team_id Team post ID.
 */
$home_label = (string) apply_filters( 'clanbite_team_profile_home_label', __( 'Home', 'clanbite' ), $team_id );

/**
 * Filter: `clanbite_team_profile_nav_show_settings_link` — show the Settings link (team manage URL).
 *
 * Default: team admins/editors (and site teams admins), matching `clanbite_teams_user_can_manage`.
 *
 * @param bool $show    Whether to show the link.
 * @param int  $team_id Team post ID.
 */
$show_settings_link = (bool) apply_filters(
	'clanbite_team_profile_nav_show_settings_link',
	function_exists( 'clanbite_teams_user_can_manage' ) && clanbite_teams_user_can_manage( $team_id ),
	$team_id
);

$settings_url = '';
if ( $show_settings_link && function_exists( 'clanbite_teams_get_team_manage_url' ) ) {
	$settings_url = clanbite_teams_get_team_manage_url( $team_id );
}
$show_settings_link = $show_settings_link && '' !== $settings_url;

/**
 * Filter: `clanbite_team_profile_settings_nav_label` — label for the Settings item.
 *
 * @param string $label   Default label.
 * @param int    $team_id Team post ID.
 */
$settings_label = (string) apply_filters(
	'clanbite_team_profile_settings_nav_label',
	__( 'Settings', 'clanbite' ),
	$team_id
);

$settings_active = ( 'settings' === $current_slug );

$visible_subpages = function_exists( 'clanbite_profile_subpages_visible_for_nav' )
	? clanbite_profile_subpages_visible_for_nav( 'team', $team_id, $subpages )
	: array();
$visible_subpages = is_array( $visible_subpages ) ? $visible_subpages : array();

if ( array() === $visible_subpages && ! $show_settings_link ) {
	return;
}

$wrapper = get_block_wrapper_attributes(
	array(
		'class'      => 'clanbite-team-profile-nav',
		'role'       => 'navigation',
		'aria-label' => __( 'Team sections', 'clanbite' ),
	),
	$block
);
?>
<?php ob_start(); ?>
<?php clanbite_echo_block_fragment_html( '<nav ' . trim( (string) $wrapper ) . '>' ); ?>
	<ul class="clanbite-team-profile-nav__list">
		<li class="clanbite-team-profile-nav__item<?php echo empty( $current_slug ) ? ' is-active' : ''; ?>">
			<a
				class="clanbite-team-profile-nav__link"
				href="<?php echo esc_url( $base_url ); ?>"
				<?php echo empty( $current_slug ) ? ' aria-current="page"' : ''; ?>
			>
				<?php echo esc_html( $home_label ); ?>
			</a>
		</li>
		<?php
		foreach ( $visible_subpages as $slug => $config ) :
			// The Messages count updates by itself when the site has a realtime transport (a no-op otherwise).
			if ( 'messages' === $slug && is_user_logged_in() ) {
				clanbite_enqueue_live_nav();
			}
			$label = $config['label'] ?? ucfirst( $slug );

			$is_active = ( $slug === $current_slug );
			$url       = trailingslashit( $base_url . $slug );
			?>
			<li class="clanbite-team-profile-nav__item<?php echo $is_active ? ' is-active' : ''; ?>">
				<a
					class="clanbite-team-profile-nav__link"
					href="<?php echo esc_url( $url ); ?>"
					<?php echo $is_active ? ' aria-current="page"' : ''; ?>
					<?php echo 'messages' === $slug && is_user_logged_in() ? ' data-clanbite-live-nav="messages"' : ''; ?>
				>
					<?php echo esc_html( $label ); ?>
				</a>
			</li>
		<?php endforeach; ?>
		<?php if ( $show_settings_link ) : ?>
			<li class="clanbite-team-profile-nav__item clanbite-team-profile-nav__item--settings<?php echo $settings_active ? ' is-active' : ''; ?>">
				<a
					class="clanbite-team-profile-nav__link"
					href="<?php echo esc_url( $settings_url ); ?>"
					<?php echo $settings_active ? ' aria-current="page"' : ''; ?>
				>
					<?php echo esc_html( $settings_label ); ?>
				</a>
			</li>
		<?php endif; ?>
	</ul>
</nav>
<?php echo wp_kses( (string) ob_get_clean(), clanbite_block_fragment_allowed_html() ); ?>
