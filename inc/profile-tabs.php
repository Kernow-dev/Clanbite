<?php
/**
 * Player profile tabs that visitors can open, such as Friends or Media.
 *
 * Register a tab on `init` with {@see clanbite_register_player_subpage()} and these extra settings; core then gives it a page
 * (a block template the site owner can edit), shows it in the profile menu to the people allowed to see it, and lets each
 * player choose who that is. **An extension never writes its own routing, template or visibility switch for a tab.**
 *
 *     clanbite_register_player_subpage(
 *         'media',
 *         array(
 *             'label'          => __( 'Media', 'my-plugin' ),
 *             'position'       => 14,
 *             'public'         => true,                   // Visitors may open it.
 *             'player_choice'  => true,                   // The player chooses who sees it, under Privacy.
 *             'default_blocks' => '<!-- wp:my-plugin/media /-->',
 *             'can_view'       => 'my_plugin_can_view',   // Optional: ( int $owner_id, int $viewer_id ): bool.
 *         )
 *     );
 *
 * Whether the tab exists at all is the extension's own admin setting: register it only when that setting is on.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * User meta: who may see each of a player's profile tabs (slug => audience).
 */
const CLANBITE_PROFILE_TAB_VISIBILITY_META = 'clanbite_profile_tab_visibility';

/**
 * Who a player lets open one of their profile tabs.
 *
 * @since 1.11.0
 *
 * @param int    $user_id Player.
 * @param string $slug    Tab.
 * @return string `everyone` (default), `members`, `friends` or `only_me`.
 */
function clanbite_players_get_profile_tab_visibility( int $user_id, string $slug ): string {
	$saved = get_user_meta( $user_id, CLANBITE_PROFILE_TAB_VISIBILITY_META, true );
	$value = is_array( $saved ) ? (string) ( $saved[ $slug ] ?? '' ) : '';

	return in_array( $value, array( 'everyone', 'members', 'friends', 'only_me' ), true ) ? $value : 'everyone';
}

/**
 * The tabs players can choose an audience for.
 *
 * @since 1.11.0
 *
 * @return array<string, string> Slug => label.
 */
function clanbite_players_profile_tab_choices(): array {
	$choices = array();
	foreach ( clanbite_get_profile_subpages( 'player' ) as $slug => $config ) {
		if ( is_array( $config ) && ! empty( $config['player_choice'] ) ) {
			$choices[ (string) $slug ] = (string) ( $config['label'] ?? $slug );
		}
	}

	return $choices;
}

/**
 * Apply a tab's rules to the profile menu, which also guards the tab's address.
 *
 * A `public` tab is shown to visitors who pass both the player's choice and the extension's own `can_view`. Any other tab
 * keeps its own rules, and the player's choice can only narrow them. The player always sees their own tabs.
 *
 * @since 1.11.0
 *
 * @param bool                 $show      Whether the tab is shown so far.
 * @param string               $context   Profile context.
 * @param string               $slug      Tab.
 * @param int                  $owner_id  Player whose profile it is.
 * @param array<string, mixed> $config    Tab settings.
 * @return bool
 */
function clanbite_filter_player_profile_tab_visibility( $show, $context, $slug, $owner_id, $config ) {
	if ( 'player' !== $context || ! is_array( $config ) || ( empty( $config['public'] ) && empty( $config['player_choice'] ) ) ) {
		return $show;
	}

	$owner_id  = (int) $owner_id;
	$viewer_id = get_current_user_id();
	$allowed   = ! empty( $config['public'] ) ? true : (bool) $show;

	if ( ! empty( $config['player_choice'] ) && $viewer_id !== $owner_id ) {
		$allowed = $allowed && clanbite_players_viewer_in_audience( clanbite_players_get_profile_tab_visibility( $owner_id, (string) $slug ), $owner_id, $viewer_id );
	}
	if ( $allowed && isset( $config['can_view'] ) && is_callable( $config['can_view'] ) ) {
		$allowed = (bool) call_user_func( $config['can_view'], $owner_id, $viewer_id );
	}

	return $allowed;
}
add_filter( 'clanbite_profile_subpage_nav_visible', 'clanbite_filter_player_profile_tab_visibility', 20, 5 );

/**
 * Block markup of a tab's page.
 *
 * @since 1.11.0
 *
 * @param string $blocks     The tab's own blocks.
 * @param bool   $site_parts Whether to include the theme's header and footer (block templates do; classic templates print their own).
 * @return string
 */
function clanbite_profile_tab_markup( string $blocks, bool $site_parts ): string {
	// The profile header is part of the page's main content, so a screen reader's "main" landmark covers the whole profile.
	return ( $site_parts ? '<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /-->' . "\n\n" : '' )
		. '<!-- wp:group {"tagName":"main",' . clanbite_page_layout_json() . '} -->' . "\n"
		. '<main class="wp-block-group">' . "\n"
		. "\t" . '<!-- wp:template-part {"slug":"clanbite-player-profile-header","tagName":"div"} /-->' . "\n\n"
		. $blocks . "\n" . '</main>' . "\n"
		. '<!-- /wp:group -->'
		. ( $site_parts ? "\n\n" . '<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->' : '' );
}

/**
 * Give each tab that brings its own blocks a block template, editable in the Site Editor.
 *
 * @since 1.11.0
 *
 * @return void
 */
function clanbite_register_profile_tab_templates(): void {
	if ( ! function_exists( 'register_block_template' ) || ! function_exists( 'clanbite_get_player_subpages' ) ) {
		return;
	}
	$registry = \WP_Block_Templates_Registry::get_instance();
	foreach ( clanbite_get_player_subpages() as $slug => $config ) {
		$id = 'clanbite//player-' . sanitize_key( (string) $slug );
		if ( empty( $config['default_blocks'] ) || $registry->is_registered( $id ) ) {
			continue;
		}
		register_block_template(
			$id,
			array(
				/* translators: %s: profile tab name, such as Media. */
				'title'   => sprintf( __( 'Player profile: %s', 'clanbite' ), (string) $config['label'] ),
				'content' => clanbite_profile_tab_markup( (string) $config['default_blocks'], true ),
			)
		);
	}
}
add_action( 'init', 'clanbite_register_profile_tab_templates', 50 );
