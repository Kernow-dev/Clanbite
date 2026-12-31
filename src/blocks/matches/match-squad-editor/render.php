<?php
/**
 * Server render for the Pick the squad block: the form a team's managers use to pick, number and publish a match's squad.
 *
 * Nobody else sees anything: the block prints nothing for a visitor, a player or the other team's managers.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected $attributes, $content, and $block in this scope.

use Kernowdev\Clanbite\Extensions\Matches\Match_Squad;
use Kernowdev\Clanbite\Extensions\Matches\Squad;

$match_id = (int) ( $block->context['postId'] ?? 0 );
if ( $match_id < 1 && is_singular( 'clanbite_match' ) ) {
	$match_id = (int) get_queried_object_id();
}
$viewer = get_current_user_id();
if ( $match_id < 1 || 'clanbite_match' !== get_post_type( $match_id ) || $viewer < 1 || ! Match_Squad::enabled( $match_id ) ) {
	return;
}
$managed = array();
foreach ( array( 'home', 'away' ) as $side ) {
	if ( Match_Squad::can_manage( $match_id, $side, $viewer ) ) {
		$managed[] = $side;
	}
}
if ( array() === $managed ) {
	return;
}

$sport     = clanbite_get_active_sport( $match_id );
$positions = (array) ( $sport['positions'] ?? array() );
$limits    = Match_Squad::limits( $match_id );
$sides     = \Kernowdev\Clanbite\Extensions\Matches\Match_Events::sides( $match_id );

// What each roster member said about this match (only the team's own players count here).
$answers = array();
if ( class_exists( '\\Kernowdev\\Clanbite\\Events\\Event_Rsvp_Data_Access' ) ) {
	foreach ( \Kernowdev\Clanbite\Events\Event_Rsvp_Data_Access::get_attendee_rows( 'match', $match_id, null, 500 ) as $answer ) {
		$answers[ (int) $answer['user_id'] ] = (string) $answer['status'];
	}
}
$answer_label = array(
	'accepted'  => __( 'Available', 'clanbite' ),
	'tentative' => __( 'Maybe', 'clanbite' ),
	'declined'  => __( 'Not available', 'clanbite' ),
);
$wrapper      = get_block_wrapper_attributes( array( 'class' => 'clanbite-match-squad-editor' ), $block );
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>
	<?php foreach ( $managed as $side ) : ?>
		<?php
		$team   = (int) $sides[ $side ];
		$raw    = Match_Squad::raw( $match_id, $side );
		$chosen = array();
		foreach ( array( 'starters', 'bench' ) as $group ) {
			foreach ( $raw[ $group ] as $entry ) {
				$chosen[ $entry['user'] ] = array( 'group' => $group ) + $entry;
			}
		}
		$title = function_exists( 'clanbite_get_team_name' ) ? (string) clanbite_get_team_name(
			$team,
			array(
				'context' => 'match',
				'plain'   => true,
			)
		) : '';
		?>
		<form class="clanbite-match-squad-editor__form" data-match-id="<?php echo esc_attr( (string) $match_id ); ?>" data-side="<?php echo esc_attr( $side ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-published="<?php echo $raw['published'] ? '1' : '0'; ?>" data-max-starters="<?php echo esc_attr( (string) $limits['starters'] ); ?>" data-max-bench="<?php echo esc_attr( (string) $limits['bench'] ); ?>">
			<h3 class="clanbite-match-squad-editor__title">
				<?php /* translators: %s: team name. */ echo esc_html( sprintf( __( 'Squad for %s', 'clanbite' ), $title ) ); ?>
			</h3>
			<p class="clanbite-match-squad-editor__hint">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: starters allowed, 2: substitutes allowed. */
						__( 'Pick up to %1$d starters and %2$d substitutes. Players are told when the squad is published.', 'clanbite' ),
						$limits['starters'],
						$limits['bench']
					)
				);
				?>
			</p>
			<div class="clanbite-match-squad-editor__scroll">
				<table class="clanbite-match-squad-editor__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Player', 'clanbite' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Availability', 'clanbite' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Picked as', 'clanbite' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Number', 'clanbite' ); ?></th>
							<?php if ( array() !== $positions ) : ?>
								<th scope="col"><?php esc_html_e( 'Position', 'clanbite' ); ?></th>
							<?php endif; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( Squad::roster( $team ) as $player ) : ?>
							<?php
							$uid    = (int) $player['user_id'];
							$pick   = $chosen[ $uid ] ?? null;
							$number = null !== $pick ? $pick['number'] : $player['number'];
							$place  = null !== $pick ? $pick['position'] : $player['position'];
							?>
							<tr data-user="<?php echo esc_attr( (string) $uid ); ?>">
								<th scope="row"><?php echo esc_html( $player['name'] ); ?></th>
								<td class="clanbite-match-squad-editor__answer is-<?php echo esc_attr( $answers[ $uid ] ?? 'none' ); ?>"><?php echo esc_html( $answer_label[ $answers[ $uid ] ?? '' ] ?? __( 'No reply', 'clanbite' ) ); ?></td>
								<td>
									<select data-field="group" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: player name. */ __( 'Picked as, for %s', 'clanbite' ), $player['name'] ) ); ?>">
										<option value=""><?php esc_html_e( 'Not picked', 'clanbite' ); ?></option>
										<option value="starters" <?php selected( $pick['group'] ?? '', 'starters' ); ?>><?php esc_html_e( 'Starter', 'clanbite' ); ?></option>
										<option value="bench" <?php selected( $pick['group'] ?? '', 'bench' ); ?>><?php esc_html_e( 'Substitute', 'clanbite' ); ?></option>
									</select>
								</td>
								<td>
									<input type="number" min="0" max="99" step="1" inputmode="numeric" data-field="number" value="<?php echo esc_attr( null === $number ? '' : (string) $number ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: player name. */ __( 'Shirt number for %s', 'clanbite' ), $player['name'] ) ); ?>" />
								</td>
								<?php if ( array() !== $positions ) : ?>
									<td>
										<select data-field="position" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: player name. */ __( 'Position for %s', 'clanbite' ), $player['name'] ) ); ?>">
											<option value=""><?php esc_html_e( 'No position', 'clanbite' ); ?></option>
											<?php foreach ( $positions as $position ) : ?>
												<option value="<?php echo esc_attr( $position['key'] ); ?>" <?php selected( $place, $position['key'] ); ?>><?php echo esc_html( $position['label'] ); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p class="clanbite-match-squad-editor__actions">
				<button type="button" class="wp-element-button clanbite-button clanbite-button--ghost" data-action="save"><?php esc_html_e( 'Save', 'clanbite' ); ?></button>
				<?php if ( $raw['published'] ) : ?>
					<button type="button" class="wp-element-button clanbite-button clanbite-button--primary" data-action="publish"><?php esc_html_e( 'Save changes', 'clanbite' ); ?></button>
					<button type="button" class="wp-element-button clanbite-button clanbite-button--ghost" data-action="unpublish"><?php esc_html_e( 'Take it back', 'clanbite' ); ?></button>
				<?php else : ?>
					<button type="button" class="wp-element-button clanbite-button clanbite-button--primary" data-action="publish"><?php esc_html_e( 'Save and publish', 'clanbite' ); ?></button>
				<?php endif; ?>
			</p>
			<p class="clanbite-match-squad-editor__status" role="status"></p>
			<p class="clanbite-match-squad-editor__error" role="alert"></p>
		</form>
	<?php endforeach; ?>
</div>
