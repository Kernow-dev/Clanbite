<?php
/**
 * Named locks that work on any database WordPress runs on.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite;

defined( 'ABSPATH' ) || exit;

/**
 * One request at a time per name. MySQL and MariaDB use `GET_LOCK()`, which the server releases if a request dies. SQLite (as
 * in WordPress's own previews) has no such lock and answers with a placeholder instead of 1 or 0; there an option row stands
 * in, added with the same `INSERT IGNORE` WordPress's upgrader uses, because `add_option()` can succeed for two requests at once.
 *
 * Both behave alike: the holder may take the same name again, and releases it as many times. Extension authors use
 * {@see clanbite_lock_acquire()} and {@see clanbite_lock_release()}.
 *
 * @since 1.13.0
 */
final class Lock {

	/**
	 * Seconds after which a stand-in lock left by a dead request may be taken over.
	 */
	private const STALE = 60;

	/**
	 * Locks this request holds as option rows.
	 *
	 * @var array<string, array{value: string, depth: int}>
	 */
	private static array $rows = array();

	/**
	 * Take a lock.
	 *
	 * @param string $name Lock name, at most 64 characters; include the table prefix when it must be per site.
	 * @param int    $wait Seconds to wait for another request to let go.
	 * @return bool Whether it is ours now.
	 */
	public static function acquire( string $name, int $wait = 0 ): bool {
		global $wpdb;

		if ( isset( self::$rows[ $name ] ) ) {
			++self::$rows[ $name ]['depth'];
			return true;
		}

		$quiet = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A named lock, not data.
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, $wait ) );
		$wpdb->suppress_errors( $quiet );
		if ( '1' === (string) $got ) {
			return true;
		}
		if ( '0' === (string) $got ) {
			return false;
		}

		$until = microtime( true ) + max( 0, $wait );
		while ( ! self::take_row( $name ) ) {
			if ( microtime( true ) >= $until ) {
				return false;
			}
			usleep( 100000 );
		}

		return true;
	}

	/**
	 * Give a lock back.
	 *
	 * @param string $name Lock name.
	 * @return void
	 */
	public static function release( string $name ): void {
		global $wpdb;

		if ( ! isset( self::$rows[ $name ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A named lock, not data.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
			return;
		}
		if ( --self::$rows[ $name ]['depth'] > 0 ) {
			return;
		}
		// Only our own row: one taken over from us as stale belongs to someone else now.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The stand-in lock row, read past every cache.
		$wpdb->delete(
			$wpdb->options,
			array(
				'option_name'  => self::option_name( $name ),
				'option_value' => self::$rows[ $name ]['value'],
			)
		);
		unset( self::$rows[ $name ] );
	}

	/**
	 * Try once to take the stand-in row, replacing one that has gone stale.
	 *
	 * @param string $name Lock name.
	 * @return bool
	 */
	private static function take_row( string $name ): bool {
		global $wpdb;

		$option = self::option_name( $name );
		$value  = time() . '.' . wp_rand( 100000, 999999 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic insert; the options API cannot say who won.
		$taken = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $option, $value ) );
		if ( ! $taken ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The stand-in lock row, read past every cache.
			$held = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );
			if ( '' === $held || (int) $held > time() - self::STALE ) {
				return false;
			}
			// Replaces exactly the stale value read, so of two requests only one wins.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Compare and swap on the stand-in lock row.
			$taken = 1 === (int) $wpdb->update(
				$wpdb->options,
				array( 'option_value' => $value ),
				array(
					'option_name'  => $option,
					'option_value' => $held,
				)
			);
		}
		if ( $taken ) {
			self::$rows[ $name ] = array(
				'value' => $value,
				'depth' => 1,
			);
		}

		return $taken;
	}

	/**
	 * Option row used for a lock.
	 *
	 * @param string $name Lock name.
	 * @return string
	 */
	private static function option_name( string $name ): string {
		return 'clanbite_lock_' . md5( $name );
	}
}
