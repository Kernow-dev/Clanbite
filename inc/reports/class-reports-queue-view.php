<?php
/**
 * The moderators' queue as HTML, shared by the admin screen and the front-end block.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Draws the list of reports a person may see, with the form to resolve or ignore each waiting one.
 *
 * It is the only place the queue is drawn: Clanbite → Reports ({@see Admin}) calls it with `context` `admin` (WordPress's own
 * classes), and the **Reports queue** block calls it with `context` `front` (Clanbite's themed classes), so a moderator who cannot or
 * does not want to use wp-admin gets exactly the same queue. Everything it shows or does comes from {@see Service}, which applies the
 * rules about who sees and handles what, so this class holds no permission logic of its own.
 *
 * Filters and paging use prefixed address arguments (`clanbite_report_status`, `clanbite_report_type`, `clanbite_report_page`) so they
 * never collide with WordPress's own `paged` or a theme's query variables on a front-end page.
 */
final class Queue_View {

	/**
	 * Reports shown per page.
	 */
	public const PER_PAGE = 20;

	/**
	 * The address arguments this view reads.
	 */
	public const ARG_STATUS = 'clanbite_report_status';
	public const ARG_TYPE   = 'clanbite_report_type';
	public const ARG_PAGE   = 'clanbite_report_page';
	public const ARG_NOTICE = 'clanbite_report_notice';

	/**
	 * The statuses a person can filter by.
	 *
	 * @return string[]
	 */
	public static function statuses(): array {
		return array( Service::PENDING, Service::RESOLVED, Service::IGNORED, 'all' );
	}

	/**
	 * Print the queue for a person.
	 *
	 * @param int    $user_id  Person looking.
	 * @param string $base_url Address of the page that shows the queue (filters and paging are added to it).
	 * @param string $context  `admin` or `front`.
	 * @return void
	 */
	public static function render( int $user_id, string $base_url, string $context = 'front' ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading filters from the address; nothing is changed.
		$status = isset( $_GET[ self::ARG_STATUS ] ) ? sanitize_key( wp_unslash( (string) $_GET[ self::ARG_STATUS ] ) ) : Service::PENDING;
		$status = in_array( $status, self::statuses(), true ) ? $status : Service::PENDING;
		$type   = isset( $_GET[ self::ARG_TYPE ] ) ? sanitize_key( wp_unslash( (string) $_GET[ self::ARG_TYPE ] ) ) : '';
		$paged  = isset( $_GET[ self::ARG_PAGE ] ) ? max( 1, absint( $_GET[ self::ARG_PAGE ] ) ) : 1;
		$notice = isset( $_GET[ self::ARG_NOTICE ] ) ? sanitize_key( wp_unslash( (string) $_GET[ self::ARG_NOTICE ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$admin = 'admin' === $context;
		$data  = Service::list_for_viewer(
			$user_id,
			array(
				'status'   => $status,
				'type'     => $type,
				'page'     => $paged,
				'per_page' => self::PER_PAGE,
			)
		);
		$pages = max( 1, (int) ceil( max( 1, $data['total'] ) / self::PER_PAGE ) );
		$args  = array(
			'base'    => $base_url,
			'status'  => $status,
			'type'    => $type,
			'paged'   => $paged,
			'context' => $context,
		);

		self::print_notice( $notice, $admin );
		self::print_filters( $args );

		if ( array() === $data['rows'] ) {
			echo wp_kses_post(
				clanbite_render_empty_state(
					__( 'No reports here.', 'clanbite' ),
					array(
						'context' => 'reports',
						'tag'     => 'p',
					)
				)
			);
		} else {
			printf( '<table class="%s">', esc_attr( $admin ? 'widefat striped' : 'clanbite-reports__table' ) );
			echo '<thead><tr><th scope="col">' . esc_html__( 'Reported', 'clanbite' ) . '</th><th scope="col">' . esc_html__( 'Reason', 'clanbite' ) . '</th><th scope="col">' . esc_html__( 'Action', 'clanbite' ) . '</th></tr></thead><tbody>';
			foreach ( $data['rows'] as $row ) {
				self::print_row( Rest::present( $row, $user_id ), $args );
			}
			echo '</tbody></table>';
		}

		if ( $pages > 1 ) {
			printf( '<nav class="%s" aria-label="%s">', esc_attr( $admin ? 'tablenav' : 'clanbite-reports__pages' ), esc_attr__( 'Reports pages', 'clanbite' ) );
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg( self::ARG_PAGE, '%#%', self::address( $args, array( self::ARG_PAGE => false ) ) ),
						'format'    => '',
						'current'   => $paged,
						'total'     => $pages,
						'prev_text' => __( '« Previous', 'clanbite' ),
						'next_text' => __( 'Next »', 'clanbite' ),
					)
				)
			);
			echo '</nav>';
		}
	}

	/**
	 * An address of the queue with the current filters, changed as asked.
	 *
	 * @param array<string, mixed>      $args  The view's arguments (`base`, `status`, `type`, `paged`).
	 * @param array<string, mixed|bool> $with  Arguments to set; `false` removes one.
	 * @return string
	 */
	private static function address( array $args, array $with = array() ): string {
		$query = array(
			self::ARG_STATUS => $args['status'],
			self::ARG_TYPE   => $args['type'],
			self::ARG_PAGE   => $args['paged'] > 1 ? $args['paged'] : false,
		);
		foreach ( $with as $key => $value ) {
			$query[ $key ] = $value;
		}
		$query = array_filter( $query, static fn( $value ): bool => false !== $value && '' !== $value && null !== $value );

		return add_query_arg( $query, (string) $args['base'] );
	}

	/**
	 * Say how the last action went (only fixed wording, never text from the address).
	 *
	 * @param string $code  `ok` or an error code.
	 * @param bool   $admin Whether this is the admin screen (WordPress notice markup).
	 * @return void
	 */
	private static function print_notice( string $code, bool $admin ): void {
		$messages = array(
			'ok'                        => array( 'success', __( 'The report was handled.', 'clanbite' ) ),
			'clanbite_report_choose'    => array( 'error', __( 'Choose an action or write a message to the reporter before resolving, or choose Ignore.', 'clanbite' ) ),
			'clanbite_report_gone'      => array( 'error', __( 'That report was not found or has already been handled.', 'clanbite' ) ),
			'clanbite_report_forbidden' => array( 'error', __( 'You cannot handle this report.', 'clanbite' ) ),
			'clanbite_report_action'    => array( 'error', __( 'That action is not available.', 'clanbite' ) ),
			'error'                     => array( 'error', __( 'The report could not be handled.', 'clanbite' ) ),
		);
		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}
		printf(
			'<div class="%1$s" role="%2$s"><p>%3$s</p></div>',
			esc_attr( $admin ? 'notice notice-' . $messages[ $code ][0] . ' is-dismissible' : 'clanbite-reports__notice is-' . $messages[ $code ][0] ),
			esc_attr( 'error' === $messages[ $code ][0] ? 'alert' : 'status' ),
			esc_html( $messages[ $code ][1] )
		);
	}

	/**
	 * Status links and the kind filter.
	 *
	 * @param array<string, mixed> $args The view's arguments.
	 * @return void
	 */
	private static function print_filters( array $args ): void {
		$admin  = 'admin' === $args['context'];
		$labels = array(
			Service::PENDING  => __( 'Waiting', 'clanbite' ),
			Service::RESOLVED => __( 'Resolved', 'clanbite' ),
			Service::IGNORED  => __( 'Ignored', 'clanbite' ),
			'all'             => __( 'All', 'clanbite' ),
		);
		$links  = array();
		$last   = array_key_last( $labels );
		foreach ( $labels as $key => $label ) {
			$links[] = sprintf(
				'<li><a href="%1$s"%2$s>%3$s</a>%4$s</li>',
				esc_url(
					self::address(
						$args,
						array(
							self::ARG_STATUS => $key,
							self::ARG_PAGE   => false,
						)
					)
				),
				$key === $args['status'] ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				$admin && $key !== $last ? ' |' : ''
			);
		}
		printf( '<ul class="%s">', esc_attr( $admin ? 'subsubsub' : 'clanbite-reports__status' ) );
		echo implode( '', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each item is built from escaped parts.
		echo '</ul>';

		// The filter form keeps whatever else is in the page address (a front-end page can have its own arguments).
		printf( '<form method="get" action="%s" class="%s">', esc_url( strtok( (string) $args['base'], '?' ) ), esc_attr( $admin ? 'tablenav top' : 'clanbite-reports__filter' ) );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Passing an address argument through.
		foreach ( array( 'page', 'page_id', 'p' ) as $keep ) {
			if ( isset( $_GET[ $keep ] ) ) {
				printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( $keep ), esc_attr( sanitize_text_field( wp_unslash( (string) $_GET[ $keep ] ) ) ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( self::ARG_STATUS ), esc_attr( (string) $args['status'] ) );
		printf( '<label for="clanbite-report-type" class="screen-reader-text">%s</label>', esc_html__( 'Kind of content', 'clanbite' ) );
		printf( '<select name="%s" id="clanbite-report-type"><option value="">%s</option>', esc_attr( self::ARG_TYPE ), esc_html__( 'All kinds', 'clanbite' ) );
		foreach ( clanbite_get_report_targets() as $slug => $definition ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $slug ), selected( $args['type'], (string) $slug, false ), esc_html( (string) $definition['label'] ) );
		}
		printf( '</select> <button type="submit" class="%s">%s</button></form>', esc_attr( $admin ? 'button' : 'wp-element-button clanbite-button clanbite-button--ghost' ), esc_html__( 'Filter', 'clanbite' ) );
	}

	/**
	 * One report.
	 *
	 * @param array<string, mixed> $report Presented report (see {@see Rest::present()}).
	 * @param array<string, mixed> $args   The view's arguments.
	 * @return void
	 */
	private static function print_row( array $report, array $args ): void {
		$muted = 'admin' === $args['context'] ? 'description' : 'clanbite-reports__muted';
		echo '<tr><td>';
		echo '<strong>' . esc_html( (string) $report['target_label'] ) . '</strong>';
		if ( ! empty( $report['gone'] ) ) {
			echo '<br /><em>' . esc_html__( 'This no longer exists.', 'clanbite' ) . '</em>';
		} else {
			$title = '' !== (string) $report['title'] ? (string) $report['title'] : (string) $report['target_label'];
			echo '<br />' . ( '' !== (string) $report['url'] ? '<a href="' . esc_url( (string) $report['url'] ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) );
			if ( '' !== (string) $report['excerpt'] ) {
				echo '<br /><span class="' . esc_attr( $muted ) . '">' . esc_html( (string) $report['excerpt'] ) . '</span>';
			}
			if ( '' !== (string) $report['author_name'] ) {
				/* translators: %s: name of the person who made the content. */
				echo '<br />' . esc_html( sprintf( __( 'By %s', 'clanbite' ), (string) $report['author_name'] ) );
			}
		}
		echo '</td><td>';
		if ( ! empty( $report['escalated'] ) ) {
			echo '<strong>' . esc_html__( 'Sent to site moderators only', 'clanbite' ) . '</strong><br />';
		}
		echo esc_html( (string) $report['reason'] );
		echo '<br /><span class="' . esc_attr( $muted ) . '">' . esc_html(
			sprintf(
				/* translators: 1: name of the person who reported it, 2: date and time. */
				__( 'Reported by %1$s, %2$s', 'clanbite' ),
				(string) $report['reporter_name'],
				clanbite_format_time(
					(string) $report['created_at'],
					array(
						'type'    => 'datetime',
						'context' => 'report',
						'gmt'     => true,
					)
				)
			)
		) . '</span>';
		echo '</td><td>';

		if ( Service::PENDING !== $report['status'] ) {
			echo esc_html( Service::RESOLVED === $report['status'] ? __( 'Resolved', 'clanbite' ) : __( 'Ignored', 'clanbite' ) );
			if ( '' !== (string) $report['handled_by_name'] ) {
				/* translators: %s: name of the moderator. */
				echo '<br /><span class="' . esc_attr( $muted ) . '">' . esc_html( sprintf( __( 'by %s', 'clanbite' ), (string) $report['handled_by_name'] ) ) . '</span>';
			}
			if ( '' !== (string) $report['moderator_response'] ) {
				echo '<br /><span class="' . esc_attr( $muted ) . '">' . esc_html( (string) $report['moderator_response'] ) . '</span>';
			}
		} elseif ( ! empty( $report['can_handle'] ) ) {
			self::print_form( $report, $args );
		} else {
			echo '<span class="' . esc_attr( $muted ) . '">' . esc_html__( 'Waiting for a moderator.', 'clanbite' ) . '</span>';
		}
		echo '</td></tr>';
	}

	/**
	 * The handling form of a waiting report. It posts to `admin-post.php` (which works on the front end too) and comes back here.
	 *
	 * @param array<string, mixed> $report Presented report.
	 * @param array<string, mixed> $args   The view's arguments.
	 * @return void
	 */
	private static function print_form( array $report, array $args ): void {
		$id    = (int) $report['id'];
		$admin = 'admin' === $args['context'];
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'clanbite_handle_report_' . $id );
		echo '<input type="hidden" name="action" value="clanbite_handle_report" /><input type="hidden" name="report_id" value="' . esc_attr( (string) $id ) . '" />';
		echo '<input type="hidden" name="return_url" value="' . esc_url( self::address( $args ) ) . '" />';
		if ( array() !== $report['actions'] ) {
			echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Actions', 'clanbite' ) . '</legend>';
			foreach ( (array) $report['actions'] as $action ) {
				printf( '<label><input type="checkbox" name="report_actions[]" value="%1$s" /> %2$s</label><br />', esc_attr( (string) $action['id'] ), esc_html( (string) $action['label'] ) );
			}
			echo '</fieldset>';
		}
		printf(
			'<p><label for="clanbite-report-response-%1$d" class="screen-reader-text">%2$s</label><textarea id="clanbite-report-response-%1$d" name="response_to_reporter" rows="2" class="%4$s" placeholder="%3$s"></textarea></p>',
			(int) $id,
			esc_html__( 'Message to the reporter', 'clanbite' ),
			esc_attr__( 'Message to the reporter (optional)', 'clanbite' ),
			esc_attr( $admin ? 'widefat' : 'clanbite-reports__response' )
		);
		printf(
			'<button type="submit" name="decision" value="resolve" class="%1$s">%2$s</button> <button type="submit" name="decision" value="ignore" class="%3$s">%4$s</button>',
			esc_attr( $admin ? 'button button-primary' : 'wp-element-button clanbite-button clanbite-button--primary' ),
			esc_html__( 'Resolve', 'clanbite' ),
			esc_attr( $admin ? 'button' : 'wp-element-button clanbite-button clanbite-button--ghost' ),
			esc_html__( 'Ignore', 'clanbite' )
		);
		echo '</form>';
	}
}
