<?php
/**
 * Server render for the Match result block.
 *
 * @package clanbite
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Unused.
 * @var WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Block render: core-injected variables in this scope.

use Kernowdev\Clanbite\Extensions\Matches\Result_Disputes;
use Kernowdev\Clanbite\Extensions\Matches\Result_Rest;

$preview  = function_exists( 'clanbite_is_editor_preview' ) && clanbite_is_editor_preview();
$match_id = (int) ( $block->context['postId'] ?? 0 );
$match_id = $match_id > 0 && 'clanbite_match' === get_post_type( $match_id ) ? $match_id : 0;
$view     = $match_id && class_exists( Result_Rest::class ) ? Result_Rest::view( $match_id, get_current_user_id() ) : array( 'state' => '' );
$me       = (array) ( $view['me'] ?? array() );
$involved = ! empty( $me['team'] ) || ! empty( $me['referee'] ) || ! empty( $me['bothTeams'] );

if ( $preview && empty( $view['applies'] ) && empty( $view['state'] ) ) {
	$view     = array(
		'state' => 'disputed',
		'label' => __( 'Result disputed', 'clanbite' ),
		'teams' => array(
			array(
				'id'   => 1,
				'name' => __( 'Home team', 'clanbite' ),
			),
			array(
				'id'   => 2,
				'name' => __( 'Away team', 'clanbite' ),
			),
		),
	);
	$me       = array(
		'team'        => 1,
		'canEvidence' => true,
	);
	$involved = true;
}

// Visitors see something only once there is something to say.
if ( '' === (string) $view['state'] && ( empty( $view['applies'] ) || ! $involved ) ) {
	return;
}

$names = array_column( (array) $view['teams'], 'name', 'id' );
$ids   = array_keys( $names );
$when  = static fn( int $time ): string => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );

// Two number boxes named after the teams.
$scores = static function ( array $filled = array() ) use ( $names, $ids ): void {
	foreach ( array( 'home', 'away' ) as $index => $side ) {
		printf(
			'<label class="clanbite-match-result__field"><span>%s</span><input type="number" name="%s" value="%s" min="0" max="100000" step="1" required inputmode="numeric" /></label>',
			esc_html( (string) ( $names[ $ids[ $index ] ?? 0 ] ?? $side ) ),
			esc_attr( $side ),
			esc_attr( (string) ( $filled[ $side ] ?? '' ) )
		);
	}
};
$button = static function ( string $label ): void {
	printf( '<p class="clanbite-match-result__error" role="alert"></p><button type="submit" class="wp-element-button clanbite-button clanbite-button--primary">%s</button>', esc_html( $label ) );
};

$wrapper = get_block_wrapper_attributes(
	array(
		'class'                         => 'clanbite-match-result is-state-' . ( $view['state'] ? $view['state'] : 'open' ),
		'data-match-id'                 => (string) $match_id,
		'data-clanbite-result-endpoint' => esc_url_raw( rest_url( 'clanbite/v1/matches/' . $match_id . '/result' ) ),
		'data-nonce'                    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
	),
	$block
);
?>
<section <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>
	<?php if ( ! empty( $view['label'] ) ) : ?>
		<p class="clanbite-match-result__state"><?php echo esc_html( $view['label'] ); ?></p>
	<?php endif; ?>

	<?php if ( ! empty( $view['decision'] ) ) : ?>
		<div class="clanbite-match-result__decision">
			<p>
				<?php
				/* translators: 1: home score, 2: away score. */
				echo esc_html( sprintf( __( 'Referee’s score: %1$d – %2$d', 'clanbite' ), $view['decision']['home'], $view['decision']['away'] ) );
				?>
			</p>
			<p><?php echo esc_html( $view['decision']['reason'] ); ?></p>
			<?php if ( ! empty( $view['decision']['finding'] ) && 'none' !== $view['decision']['finding'] ) : ?>
				<p class="clanbite-match-result__private">
					<?php
					$finding = 'false_report' === $view['decision']['finding']
						/* translators: %s: team name. */
						? __( 'Finding: %s reported a false score.', 'clanbite' )
						/* translators: %s: team name. */
						: __( 'Finding: %s made an honest mistake.', 'clanbite' );
					echo esc_html( sprintf( $finding, (string) ( $names[ $view['decision']['faultTeam'] ] ?? '' ) ) );
					if ( $view['decision']['banDays'] > 0 ) {
						echo ' ';
						/* translators: %d: days. */
						echo esc_html( sprintf( _n( 'Challenge ban: %d day.', 'Challenge ban: %d days.', $view['decision']['banDays'], 'clanbite' ), $view['decision']['banDays'] ) );
					}
					?>
				</p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $me['bothTeams'] ) ) : ?>
		<p><?php esc_html_e( 'You manage both teams, so someone else on one of them needs to report.', 'clanbite' ); ?></p>
	<?php endif; ?>

	<?php if ( ! empty( $view['ownReport'] ) ) : ?>
		<p>
			<?php
			/* translators: 1: home score, 2: away score. */
			echo esc_html( sprintf( __( 'Your team reported %1$d – %2$d.', 'clanbite' ), $view['ownReport']['home'], $view['ownReport']['away'] ) );
			?>
		</p>
	<?php endif; ?>

	<?php if ( ! empty( $view['deadline'] ) && $involved ) : ?>
		<p>
			<?php
			/* translators: %s: date and time. */
			echo esc_html( sprintf( __( 'If the other team has not reported by %s, a referee will decide.', 'clanbite' ), $when( (int) $view['deadline'] ) ) );
			?>
		</p>
	<?php endif; ?>

	<?php if ( ! empty( $view['reports'] ) || ! empty( $view['history'] ) ) : ?>
		<ul class="clanbite-match-result__history">
			<?php foreach ( array_merge( (array) $view['reports'], (array) $view['history'] ) as $entry ) : ?>
				<li>
					<strong><?php echo esc_html( (string) ( $names[ $entry['team'] ] ?? '' ) ); ?></strong>
					<span class="clanbite-match-result__time"><?php echo esc_html( $when( (int) $entry['time'] ) ); ?></span>
					<?php if ( ! empty( $entry['removed'] ) ) : ?>
						<p><?php esc_html_e( 'Removed at the writer’s request.', 'clanbite' ); ?></p>
					<?php elseif ( 'report' === $entry['type'] ) : ?>
						<p>
							<?php
							/* translators: 1: home score, 2: away score. */
							echo esc_html( sprintf( __( 'Reported %1$d – %2$d', 'clanbite' ), $entry['data']['home'], $entry['data']['away'] ) );
							?>
						</p>
						<p><?php echo esc_html( (string) $entry['data']['note'] ); ?></p>
					<?php else : ?>
						<p><?php echo esc_html( (string) ( $entry['data']['text'] ?? $entry['data']['reason'] ?? '' ) ); ?></p>
						<?php foreach ( (array) ( $entry['data']['links'] ?? array() ) as $link ) : ?>
							<p><a href="<?php echo esc_url( $link ); ?>" target="_blank" rel="nofollow noopener noreferrer ugc"><?php echo esc_html( $link ); ?></a></p>
						<?php endforeach; ?>
						<?php if ( ! empty( $entry['data']['files'] ) ) : ?>
							<ul class="clanbite-match-result__pictures">
								<?php foreach ( (array) $entry['data']['files'] as $picture ) : ?>
									<li>
										<a href="<?php echo esc_url( (string) $picture['url'] ); ?>" target="_blank" rel="noopener noreferrer">
											<img src="<?php echo esc_url( (string) $picture['url'] ); ?>" alt="<?php echo esc_attr( (string) $picture['name'] ); ?>" loading="lazy" decoding="async" width="160" height="120">
										</a>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( isset( $view['historyIntact'] ) && ! $view['historyIntact'] ) : ?>
		<p class="clanbite-match-result__error"><?php esc_html_e( 'Warning: this match’s history has been changed outside Clanbite.', 'clanbite' ); ?></p>
	<?php endif; ?>

	<?php if ( ! empty( $me['canReport'] ) ) : ?>
		<form class="clanbite-match-result__form" data-clanbite-result="report">
			<h2><?php esc_html_e( 'Report the score', 'clanbite' ); ?></h2>
			<p><?php esc_html_e( 'The other team can’t see your score until they have reported theirs.', 'clanbite' ); ?></p>
			<?php if ( ! empty( $view['suggested'] ) ) : ?>
				<p><?php esc_html_e( 'Filled in from your team’s server. Check it before you send it.', 'clanbite' ); ?></p>
			<?php endif; ?>
			<div class="clanbite-match-result__scores"><?php $scores( (array) ( $view['suggested'] ?? array() ) ); ?></div>
			<label class="clanbite-match-result__field"><span><?php esc_html_e( 'Note (optional)', 'clanbite' ); ?></span><textarea name="note" maxlength="1000" rows="2"></textarea></label>
			<?php $button( __( 'Send report', 'clanbite' ) ); ?>
		</form>
	<?php endif; ?>

	<?php if ( ! empty( $me['canEvidence'] ) ) : ?>
		<form class="clanbite-match-result__form" data-clanbite-result="evidence">
			<h2><?php esc_html_e( 'Add evidence', 'clanbite' ); ?></h2>
			<p><?php esc_html_e( 'Only the two teams and referees see it.', 'clanbite' ); ?></p>
			<label class="clanbite-match-result__field"><span><?php esc_html_e( 'What happened', 'clanbite' ); ?></span><textarea name="text" maxlength="2000" rows="3"></textarea></label>
			<label class="clanbite-match-result__field"><span><?php esc_html_e( 'Links to screenshots, replays or videos, one per line', 'clanbite' ); ?></span><textarea name="links" rows="2"></textarea></label>
			<?php if ( \Kernowdev\Clanbite\Extensions\Matches\Evidence_Files::available() ) : ?>
				<label class="clanbite-match-result__field"><span>
					<?php
					/* translators: 1: number of pictures, 2: largest size. */
					echo esc_html( sprintf( __( 'Pictures (PNG, JPEG or WebP, up to %1$d, each up to %2$s)', 'clanbite' ), \Kernowdev\Clanbite\Extensions\Matches\Evidence_Files::MAX_PER_SUBMISSION, size_format( \Kernowdev\Clanbite\Extensions\Matches\Evidence_Files::MAX_BYTES ) ) );
					?>
				</span><input type="file" name="files" accept="image/png,image/jpeg,image/webp" multiple></label>
			<?php endif; ?>
			<?php $button( __( 'Add evidence', 'clanbite' ) ); ?>
		</form>
	<?php endif; ?>

	<?php if ( ! empty( $me['canDecide'] ) ) : ?>
		<form class="clanbite-match-result__form" data-clanbite-result="decision">
			<h2><?php esc_html_e( 'Referee decision', 'clanbite' ); ?></h2>
			<div class="clanbite-match-result__scores"><?php $scores(); ?></div>
			<label class="clanbite-match-result__field"><span><?php esc_html_e( 'Reason (shown publicly with the result)', 'clanbite' ); ?></span><textarea name="reason" required minlength="10" maxlength="2000" rows="3"></textarea></label>
			<label class="clanbite-match-result__field"><span><?php esc_html_e( 'Finding (seen only by the teams and referees)', 'clanbite' ); ?></span>
				<select name="finding">
					<option value="none"><?php esc_html_e( 'No finding against either team', 'clanbite' ); ?></option>
					<option value="mistake"><?php esc_html_e( 'Honest mistake', 'clanbite' ); ?></option>
					<option value="false_report"><?php esc_html_e( 'False report', 'clanbite' ); ?></option>
				</select>
			</label>
			<label class="clanbite-match-result__field"><span><?php esc_html_e( 'Team the finding is about', 'clanbite' ); ?></span>
				<select name="fault_team">
					<option value="0"><?php esc_html_e( 'Neither', 'clanbite' ); ?></option>
					<?php foreach ( $names as $team_id => $name ) : ?>
						<option value="<?php echo esc_attr( (string) $team_id ); ?>"><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="clanbite-match-result__field"><span><?php esc_html_e( 'Challenge ban in days (false reports only, 0 for none)', 'clanbite' ); ?></span><input type="number" name="ban_days" min="0" max="365" value="0" /></label>
			<?php $button( __( 'Give decision', 'clanbite' ) ); ?>
		</form>
	<?php endif; ?>

	<?php if ( ! empty( $me['canAppeal'] ) ) : ?>
		<form class="clanbite-match-result__form" data-clanbite-result="appeal">
			<h2><?php esc_html_e( 'Appeal this decision', 'clanbite' ); ?></h2>
			<p>
				<?php
				/* translators: %s: date and time. */
				echo esc_html( sprintf( __( 'Your team may appeal once, until %s. The site owner’s decision is final.', 'clanbite' ), $when( (int) $view['appealUntil'] ) ) );
				?>
			</p>
			<label class="clanbite-match-result__field"><span><?php esc_html_e( 'Why', 'clanbite' ); ?></span><textarea name="reason" required minlength="10" maxlength="2000" rows="3"></textarea></label>
			<?php $button( __( 'Send appeal', 'clanbite' ) ); ?>
		</form>
	<?php endif; ?>
</section>
