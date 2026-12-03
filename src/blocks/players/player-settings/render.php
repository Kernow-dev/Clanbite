<?php
/**
 * PHP file to use when rendering the block type on the server to show on the front end.
 *
 * The following variables are exposed to the file:
 *     $attributes (array): The block attributes.
 *     $content (string): The block default content.
 *     $block (WP_Block): The block instance.
 *
 * @see https://github.com/WordPress/gutenberg/blob/trunk/docs/reference-guides/block-api/block-metadata.md#render
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.
?>
<?php
$nav_items = (array) apply_filters( 'clanbite_players_settings_nav_items', array() );

// Field error boxes start hidden: `showError` is true while a field has no error (the view script computes it live).
// Popups use Clanbite's shared toast system; their wording is customisable under Settings → Players → Messages.
clanbite_enqueue_toasts();
// Large pictures get a smaller copy made in the browser before they are sent.
clanbite_enqueue_image_upload();

wp_interactivity_state(
	'clanbite-player-settings',
	array(
		'showError' => static fn() => true,
		'messages'  => array(
			'saved'        => clanbite_get_message( 'player_settings.saved' ),
			'saveFailed'   => clanbite_get_message( 'player_settings.save_failed' ),
			'networkError' => clanbite_get_message( 'player_settings.network_error' ),
			'badUrl'       => clanbite_get_message( 'player_settings.bad_url' ),
		),
	)
);

$player_settings_wrapper   = get_block_wrapper_attributes( array(), $block );
$player_settings_root_open = '<div '
	. trim( (string) $player_settings_wrapper )
	. ' data-wp-interactive="clanbite-player-settings"'
	. ' data-wp-init="callbacks.init"'
	. '>';
ob_start();
?>
<?php clanbite_echo_block_fragment_html( $player_settings_root_open ); ?>
	<?php
	/**
	 * Fires before the player settings navigation is rendered.
	 */
	do_action( 'clanbite_player_settings_before_nav' );
	// For the `clanbite.playerSettings.saved` browser action.
	wp_enqueue_script( 'wp-hooks' );
	?>
	<div class="nav-container">
		<div class="nav">
			<?php
			foreach ( $nav_items as $nav_item => $item ) :
				$label       = $item['label'] ?? '';
				$description = $item['description'] ?? '';
				?>
			<div class="nav-item">
				<button
					type="button"
					class="nav-item-header"
					data-wp-on--click="actions.toggleNav"
					data-wp-args='<?php echo wp_json_encode( $nav_item ); ?>'
					data-wp-bind--aria-expanded="state.isThisNavExpanded"
					data-wp-class--active="state.isThisNavExpanded"
					aria-controls="<?php echo esc_attr( $nav_item ); ?>"
				>
					<span class="label"><?php echo esc_html( $label ); ?></span>
					<span class="description"><?php echo esc_html( $description ); ?></span>
				</button>
				<div
					class="nav-sub-items show"
					data-wp-class--show="state.isNavExpanded"
					id="<?php echo esc_attr( $nav_item ); ?>"
				>
					<?php
					/**
					 * Filters the sub-navigation of one player settings section while rendering the settings block.
					 *
					 * The dynamic portion is the top-level navigation slug.
					 *
					 * @param array<string, array<string, string>> $items Sub-navigation items keyed by slug (`label`, `description`).
					 */
					$nav_sub_items = (array) apply_filters( "clanbite_players_settings_nav_{$nav_item}_sub_items", array() );
					foreach ( $nav_sub_items as $nav_sub_item => $sub_item ) :
						$sub_label = $sub_item['label'] ?? '';
						?>
						<button
							type="button"
							class="nav-sub-item"
							data-wp-on--click="actions.showPanel"
							data-wp-class--active="state.isThisPanelActive"
							data-wp-args='<?php echo wp_json_encode( $nav_sub_item ); ?>'
							aria-controls="<?php echo esc_attr( 'panel-' . $nav_sub_item ); ?>"
						>
							<?php echo esc_html( $sub_label ); ?>
						</button>
					<?php endforeach; ?>
				</div>
			</div>
			<?php endforeach; ?>
			<div class="nav-item controls">
				<?php wp_nonce_field( 'clanbite_profile_settings_save_action', '_clanbite_profile_settings_save_nonce', true, true ); ?>
				<button
					type="button"
					class="wp-element-button clanbite-button clanbite-button--primary save"
					data-wp-on--click="actions.save"
				><?php esc_html_e( 'Save changes', 'clanbite' ); ?></button>
			</div>
		</div>
	</div>
	<div class="setting-panels-container">
		<?php
		foreach ( $nav_items as $nav_item => $item ) :
			$section_label = $item['label'] ?? '';
			$nav_sub_items = (array) apply_filters( "clanbite_players_settings_nav_{$nav_item}_sub_items", array() );
			foreach ( $nav_sub_items as $nav_sub_item => $sub_item ) :
				$settings_label = $sub_item['label'] ?? '';
				?>
			<div
				class="settings-panel <?php echo esc_attr( $nav_sub_item . '-panel' ); ?>"
				hidden
				data-wp-bind--hidden="!state.isPanelActive"
				id="<?php echo esc_attr( 'panel-' . $nav_sub_item ); ?>"
			>
				<div class="panel-content">
					<div class="panel-header">
						<span class="section-label"><?php echo esc_html( $section_label ); ?></span>
						<span class="settings-label"><?php echo esc_html( $settings_label ); ?></span>
					</div>
					<?php
					/**
					 * Renders the content of one player settings sub-panel.
					 *
					 * The dynamic portion is the sub-navigation slug (for example `profile-info`, `account-info`).
					 */
					do_action( "clanbite_player_settings_panel_{$nav_sub_item}" );
					?>
				</div>
			</div>
		<?php endforeach; ?>
		<?php endforeach; ?>
	</div>
</div>
<?php echo wp_kses( (string) ob_get_clean(), clanbite_block_fragment_allowed_html() ); ?>
