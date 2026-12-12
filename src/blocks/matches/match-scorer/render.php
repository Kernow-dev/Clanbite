<?php
/**
 * Server render for the Live scorer block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Extensions\Matches\Match_Events;
use Kernowdev\Clanbite\Extensions\Matches\Match_Events_View;

$preview   = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$match_id  = (int) ( $block->context['postId'] ?? 0 );
$match_id  = $match_id > 0 && 'clanbite_match' === get_post_type( $match_id ) ? $match_id : 0;
$authority = $match_id && class_exists( Match_Events_View::class ) ? Match_Events_View::scorer_authority( $match_id, get_current_user_id() ) : '';
$view      = null;
if ( '' !== $authority && Match_Events::is_open( $match_id ) && Match_Events_View::in_play( $match_id ) ) {
	$view = Match_Events_View::view( $match_id, get_current_user_id() );
}

if ( ! $view && $preview ) {
	$authority = 'official';
	$view      = array(
		'teams'  => array(
			'home' => array(
				'id'   => 0,
				'name' => __( 'Home team', 'clanbite' ),
			),
			'away' => array(
				'id'   => 0,
				'name' => __( 'Away team', 'clanbite' ),
			),
		),
		'score'  => array(
			'home' => 0,
			'away' => 0,
		),
		'phase'  => 'live',
		'last'   => 0,
		'events' => array(),
	);
}
// Only people who may score, and only around match time.
if ( ! $view ) {
	return;
}

$roster  = static function ( int $team ): array {
	if ( $team < 1 || ! function_exists( 'clanbite_teams_get_member_roles_map' ) ) {
		return array();
	}
	$players = array();
	foreach ( array_keys( clanbite_teams_get_member_roles_map( $team ) ) as $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( $user ) {
			$players[ (int) $user->ID ] = clanbite_get_player_name( $user, array( 'context' => 'match' ) );
		}
	}
	natcasesort( $players );

	return $players;
};
$sport   = function_exists( 'clanbite_get_active_sport' ) ? clanbite_get_active_sport( $match_id ) : array();
$actions = (array) ( $sport['actions'] ?? array() );
$period  = (array) ( $sport['period'] ?? array( 'singular' => __( 'Round', 'clanbite' ) ) );
$button  = static function ( string $label, string $type, string $side = '', string $style = 'ghost', string $extra = '', ?int $points = null ): void {
	printf(
		'<button type="button" class="wp-element-button clanbite-button clanbite-button--%s %s" data-type="%s" data-side="%s"%s>%s</button>',
		esc_attr( $style ),
		esc_attr( $extra ),
		esc_attr( $type ),
		esc_attr( $side ),
		null === $points ? '' : ' data-points="' . esc_attr( (string) $points ) . '"',
		esc_html( $label )
	);
};
// The tap value field is only needed when a scoring button has no fixed worth.
$needs_points = false;
foreach ( $actions as $action ) {
	if ( 'score' === $action['kind'] && ! isset( $action['points'] ) ) {
		$needs_points = true;
	}
}
$last    = $view['events'] ? (int) ( end( $view['events'] )['id'] ?? 0 ) : 0;
$wrapper = get_block_wrapper_attributes(
	array(
		'class'                         => 'clanbite-match-scorer is-phase-' . ( $view['phase'] ? $view['phase'] : 'waiting' ),
		'data-match-id'                 => (string) $match_id,
		'data-clanbite-events-endpoint' => esc_url_raw( rest_url( 'clanbite/v1/matches/' . $match_id . '/events' ) ),
		'data-nonce'                    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
		'data-last'                     => (string) $last,
		/* translators: %s: score, such as 3 – 1. */
		'data-confirm'                  => __( 'Tap again to finish at %s', 'clanbite' ),
	),
	$block
);
?>
<section <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>
	<h2 class="clanbite-match-scorer__title"><?php esc_html_e( 'Live scorer', 'clanbite' ); ?></h2>
	<p class="clanbite-match-scorer__hint">
		<?php
		echo esc_html(
			'official' === $authority
				? __( 'Your scoring counts: it updates the match, and Full time records the result.', 'clanbite' )
				: __( 'Your scoring is shown as unofficial and doesn’t change the result.', 'clanbite' )
		);
		?>
	</p>
	<p class="clanbite-match-scorer__start"><?php $button( __( 'Start match', 'clanbite' ), 'match_start', '', 'primary' ); ?></p>

	<div class="clanbite-match-scorer__play">
		<div class="clanbite-match-scorer__sides">
			<?php foreach ( array( 'home', 'away' ) as $side ) : ?>
				<fieldset class="clanbite-match-scorer__side">
					<legend><?php echo esc_html( $view['teams'][ $side ]['name'] ); ?></legend>
					<output class="clanbite-match-scorer__score" data-score="<?php echo esc_attr( $side ); ?>"><?php echo esc_html( (string) $view['score'][ $side ] ); ?></output>
					<?php
					foreach ( $actions as $action ) {
						if ( ! empty( $action['primary'] ) ) {
							$button( (string) $action['label'], (string) $action['type'], $side, 'primary', 'clanbite-match-scorer__big', $action['points'] ?? null );
						}
					}
					?>
					<?php $players = $roster( (int) $view['teams'][ $side ]['id'] ); ?>
					<?php if ( $players ) : ?>
						<label><span><?php esc_html_e( 'Player (optional)', 'clanbite' ); ?></span>
							<select data-player="<?php echo esc_attr( $side ); ?>">
								<option value=""><?php esc_html_e( 'Nobody in particular', 'clanbite' ); ?></option>
								<?php foreach ( $players as $user_id => $name ) : ?>
									<option value="<?php echo esc_attr( (string) $user_id ); ?>"><?php echo esc_html( $name ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php endif; ?>
					<div class="clanbite-match-scorer__row">
						<?php
						foreach ( $actions as $action ) {
							if ( empty( $action['primary'] ) ) {
								$button( (string) $action['label'], (string) $action['type'], $side, 'ghost', '', $action['points'] ?? null );
							}
						}
						?>
					</div>
				</fieldset>
			<?php endforeach; ?>
		</div>
		<div class="clanbite-match-scorer__row">
			<?php if ( $needs_points ) : ?>
				<label><span><?php esc_html_e( 'Points per tap', 'clanbite' ); ?></span><input type="number" data-field="points" value="1" min="-1000" max="1000" step="1" inputmode="numeric" /></label>
			<?php endif; ?>
			<label><span><?php echo esc_html( sprintf( /* translators: %s: Round, Half or Quarter. */ __( '%s (optional)', 'clanbite' ), (string) $period['singular'] ) ); ?></span><input type="number" data-field="period" min="1" max="999" step="1" inputmode="numeric" /></label>
		</div>
		<div class="clanbite-match-scorer__row">
			<label class="clanbite-match-scorer__note"><span><?php esc_html_e( 'Note', 'clanbite' ); ?></span><input type="text" data-field="label" maxlength="120" /></label>
			<?php $button( __( 'Add note', 'clanbite' ), 'note' ); ?>
		</div>
		<div class="clanbite-match-scorer__row">
			<?php
			$button( sprintf( /* translators: %s: Round, Half or Quarter. */ __( 'End %s', 'clanbite' ), strtolower( (string) $period['singular'] ) ), 'period_end' );
			$button( __( 'Pause', 'clanbite' ), 'pause', '', 'ghost', 'clanbite-match-scorer__pause' );
			$button( __( 'Resume', 'clanbite' ), 'resume', '', 'primary', 'clanbite-match-scorer__resume' );
			$button( __( 'Undo last', 'clanbite' ), 'undo' );
			$button( __( 'Full time', 'clanbite' ), 'match_end', '', 'danger' );
			?>
		</div>
	</div>
	<p class="clanbite-match-scorer__status" role="status"></p>
	<p class="clanbite-match-scorer__error" role="alert"></p>
</section>
