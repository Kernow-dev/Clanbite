<?php
/**
 * A team's squad: each player's shirt number and position.
 *
 * Numbers and positions are kept per team, beside the roster roles, as one JSON map in the team's `clanbite_team_member_squad` meta
 * (`user ID => { number, position }`). They describe who plays where for the team as a whole; the line-up for one match is a snapshot in
 * {@see Match_Squad}, so changing a number later never rewrites a match that was played.
 *
 * Managers of the team edit them in the **Squad** section of the team's settings. A player who leaves the team loses their entry.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Extensions\Matches;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and saves a team's shirt numbers and positions.
 *
 * Use {@see self::roster()} to read a team's players with their numbers and positions. Add-ons that show or print a squad should read it
 * here rather than the meta directly.
 */
class Squad {

	/**
	 * Team meta that holds the map.
	 */
	public const META = 'clanbite_team_member_squad';

	/**
	 * Hook the Squad section of the team settings, and the clean-up when the roster changes.
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'clanbite_register_settings_sections', array( self::class, 'register_section' ) );
		add_action( 'clanbite_team_roster_updated', array( self::class, 'prune' ), 10, 2 );
	}

	/**
	 * The stored map, cleaned.
	 *
	 * @since 1.16.0
	 *
	 * @param int $team_id Team post ID.
	 * @return array<int, array{number: int|null, position: string}> User ID => number and position.
	 */
	public static function stored( int $team_id ): array {
		$raw = json_decode( (string) get_post_meta( $team_id, self::META, true ), true );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $user_id => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$out[ (int) $user_id ] = array(
				'number'   => isset( $row['number'] ) && is_numeric( $row['number'] ) ? max( 0, min( 99, (int) $row['number'] ) ) : null,
				'position' => isset( $row['position'] ) ? sanitize_key( (string) $row['position'] ) : '',
			);
		}

		return $out;
	}

	/**
	 * The team's players with their shirt numbers and positions, numbered players first.
	 *
	 * @since 1.16.0
	 *
	 * @param int $team_id Team post ID.
	 * @return array<int, array{user_id: int, name: string, role: string, number: int|null, position: string}> One row per current member.
	 */
	public static function roster( int $team_id ): array {
		if ( ! function_exists( 'clanbite_teams_get_member_roles_map' ) ) {
			return array();
		}
		$details = self::stored( $team_id );
		$rows    = array();
		foreach ( clanbite_teams_get_member_roles_map( $team_id ) as $user_id => $role ) {
			$user = get_userdata( (int) $user_id );
			if ( ! $user ) {
				continue;
			}
			$rows[] = array(
				'user_id'  => (int) $user_id,
				'name'     => clanbite_get_player_name( $user, array( 'context' => 'team' ) ),
				'role'     => (string) $role,
				'number'   => $details[ (int) $user_id ]['number'] ?? null,
				'position' => $details[ (int) $user_id ]['position'] ?? '',
			);
		}
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				if ( ( null === $a['number'] ) !== ( null === $b['number'] ) ) {
					return null === $a['number'] ? 1 : -1;
				}
				if ( $a['number'] !== $b['number'] ) {
					return (int) $a['number'] <=> (int) $b['number'];
				}

				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $rows;
	}

	/**
	 * Save numbers and positions for a team's players.
	 *
	 * Only current members can have an entry, a number is 0 to 99 and belongs to one player, and a position must be one a sport registered.
	 * Players not named in `$input` keep what they have.
	 *
	 * @since 1.16.0
	 *
	 * @param int                                               $team_id Team post ID.
	 * @param array<int|string, array<string, int|string|null>> $input   User ID => `number` and `position`.
	 * @return true|WP_Error
	 */
	public static function save( int $team_id, array $input ) {
		$members   = function_exists( 'clanbite_teams_get_member_roles_map' ) ? clanbite_teams_get_member_roles_map( $team_id ) : array();
		$positions = function_exists( 'clanbite_get_positions' ) ? clanbite_get_positions() : array();
		$map       = self::stored( $team_id );
		foreach ( $input as $user_id => $row ) {
			$user_id = (int) $user_id;
			if ( ! isset( $members[ $user_id ] ) || ! is_array( $row ) ) {
				return new WP_Error( 'clanbite_squad_not_a_member', __( 'That person is not on this team.', 'clanbite' ), array( 'status' => 400 ) );
			}
			$number = $row['number'] ?? null;
			if ( '' !== (string) $number && null !== $number && ( ! is_numeric( $number ) || (int) $number < 0 || (int) $number > 99 ) ) {
				return new WP_Error( 'clanbite_squad_bad_number', __( 'A shirt number is a whole number from 0 to 99.', 'clanbite' ), array( 'status' => 400 ) );
			}
			// A position that was not sent (the sport has none to offer) is left as it was.
			$position = array_key_exists( 'position', $row ) ? sanitize_key( (string) $row['position'] ) : ( $map[ $user_id ]['position'] ?? '' );
			if ( '' !== $position && ! isset( $positions[ $position ] ) ) {
				return new WP_Error( 'clanbite_squad_bad_position', __( 'That position does not exist.', 'clanbite' ), array( 'status' => 400 ) );
			}
			$map[ $user_id ] = array(
				'number'   => '' === (string) $number || null === $number ? null : (int) $number,
				'position' => $position,
			);
		}
		$taken = array();
		foreach ( $map as $user_id => $row ) {
			if ( ! isset( $members[ $user_id ] ) ) {
				unset( $map[ $user_id ] );
				continue;
			}
			if ( null !== $row['number'] ) {
				if ( isset( $taken[ $row['number'] ] ) ) {
					/* translators: %d: shirt number. */
					return new WP_Error( 'clanbite_squad_duplicate_number', sprintf( __( 'Number %d is given to two players.', 'clanbite' ), $row['number'] ), array( 'status' => 400 ) );
				}
				$taken[ $row['number'] ] = true;
			}
		}
		$map = array_filter( $map, static fn( array $row ): bool => null !== $row['number'] || '' !== $row['position'] );
		if ( array() === $map ) {
			delete_post_meta( $team_id, self::META );
		} else {
			update_post_meta( $team_id, self::META, wp_slash( (string) wp_json_encode( $map ) ) );
		}

		/**
		 * Fires after a team's shirt numbers and positions were saved.
		 *
		 * @since 1.16.0
		 *
		 * @param int                                                   $team_id Team post ID.
		 * @param array<int, array{number: int|null, position: string}> $map     User ID => number and position, as stored.
		 */
		do_action( 'clanbite_team_squad_saved', $team_id, $map );

		return true;
	}

	/**
	 * Drop the entries of people who left the team.
	 *
	 * @since 1.16.0
	 *
	 * @param int                      $team_id Team post ID.
	 * @param array<int|string, mixed> $roster  New roster map.
	 * @return void
	 */
	public static function prune( $team_id, $roster ): void {
		$map  = self::stored( (int) $team_id );
		$now  = array_map( 'intval', array_keys( (array) $roster ) );
		$kept = array_filter( $map, static fn( int $user_id ): bool => in_array( $user_id, $now, true ), ARRAY_FILTER_USE_KEY );
		if ( count( $kept ) === count( $map ) ) {
			return;
		}
		if ( array() === $kept ) {
			delete_post_meta( (int) $team_id, self::META );
		} else {
			update_post_meta( (int) $team_id, self::META, wp_slash( (string) wp_json_encode( $kept ) ) );
		}
	}

	/**
	 * The positions of the sport the site plays now, as `key => label`.
	 *
	 * @since 1.16.0
	 *
	 * @return array<string, string>
	 */
	public static function positions_now(): array {
		$out = array();
		if ( function_exists( 'clanbite_get_active_sport' ) ) {
			foreach ( clanbite_get_active_sport()['positions'] as $position ) {
				$out[ $position['key'] ] = $position['label'];
			}
		}

		return $out;
	}

	/**
	 * Add the Squad section to a team's settings.
	 *
	 * @since 1.16.0
	 *
	 * @return void
	 */
	public static function register_section(): void {
		if ( ! function_exists( 'clanbite_register_settings_section' ) ) {
			return;
		}
		clanbite_register_settings_section(
			'team',
			'squad',
			array(
				'title'       => __( 'Squad', 'clanbite' ),
				'description' => __( 'Shirt numbers and positions', 'clanbite' ),
				'priority'    => 30,
				'can'         => static fn( int $team_id, int $user_id ): bool => function_exists( 'clanbite_teams_user_can_manage' ) && clanbite_teams_user_can_manage( $team_id, $user_id ),
				'render'      => array( self::class, 'render_section' ),
				'save'        => array( self::class, 'save_section' ),
			)
		);
	}

	/**
	 * Print the fields of the Squad section.
	 *
	 * @since 1.16.0
	 *
	 * @param int $team_id Team post ID.
	 * @return void
	 */
	public static function render_section( int $team_id ): void {
		$positions = self::positions_now();
		$roster    = self::roster( $team_id );
		?>
		<p class="description"><?php esc_html_e( 'Give each player a shirt number and, if you like, a position. These are used when you pick a team for a match, and shown on the team’s squad.', 'clanbite' ); ?></p>
		<?php if ( array() === $roster ) : ?>
			<p><?php esc_html_e( 'This team has no players yet.', 'clanbite' ); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<table class="clanbite-squad-table widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Player', 'clanbite' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Number', 'clanbite' ); ?></th>
					<?php if ( array() !== $positions ) : ?>
						<th scope="col"><?php esc_html_e( 'Position', 'clanbite' ); ?></th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $roster as $row ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $row['name'] ); ?></th>
						<td>
							<input type="number" min="0" max="99" step="1" inputmode="numeric" class="small-text" name="squad[<?php echo esc_attr( (string) $row['user_id'] ); ?>][number]" value="<?php echo esc_attr( null === $row['number'] ? '' : (string) $row['number'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: player name. */ __( 'Shirt number for %s', 'clanbite' ), $row['name'] ) ); ?>" />
						</td>
						<?php if ( array() !== $positions ) : ?>
							<td>
								<select name="squad[<?php echo esc_attr( (string) $row['user_id'] ); ?>][position]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: player name. */ __( 'Position for %s', 'clanbite' ), $row['name'] ) ); ?>">
									<option value=""><?php esc_html_e( 'No position', 'clanbite' ); ?></option>
									<?php foreach ( $positions as $key => $label ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $row['position'], $key ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Save the Squad section.
	 *
	 * @since 1.16.0
	 *
	 * @param int                  $team_id Team post ID.
	 * @param array<string, mixed> $data    Submitted fields.
	 * @return true|WP_Error
	 */
	public static function save_section( int $team_id, array $data ) {
		$input = array();
		foreach ( (array) ( $data['squad'] ?? array() ) as $user_id => $row ) {
			if ( is_array( $row ) ) {
				$input[ (int) $user_id ] = array( 'number' => isset( $row['number'] ) ? sanitize_text_field( (string) $row['number'] ) : null );
				if ( isset( $row['position'] ) ) {
					$input[ (int) $user_id ]['position'] = sanitize_key( (string) $row['position'] );
				}
			}
		}

		return self::save( $team_id, $input );
	}
}
