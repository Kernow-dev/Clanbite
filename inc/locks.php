<?php
/**
 * Shared named locks for Clanbite and its add-ons.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'clanbite_lock_acquire' ) ) {
	/**
	 * Take a named lock, on any database WordPress runs on. Never call `GET_LOCK()` directly: SQLite does not really lock.
	 *
	 * Always pair it with {@see clanbite_lock_release()} in a `finally` block.
	 *
	 * @since 1.13.0
	 *
	 * @param string $name Lock name, at most 64 characters; include the table prefix when it must be per site.
	 * @param int    $wait Seconds to wait for another request to let go.
	 * @return bool Whether this request holds it now.
	 */
	function clanbite_lock_acquire( string $name, int $wait = 0 ): bool {
		return \Kernowdev\Clanbite\Lock::acquire( $name, $wait );
	}
}

if ( ! function_exists( 'clanbite_lock_release' ) ) {
	/**
	 * Release a lock taken with {@see clanbite_lock_acquire()}.
	 *
	 * @since 1.13.0
	 *
	 * @param string $name Lock name.
	 * @return void
	 */
	function clanbite_lock_release( string $name ): void {
		\Kernowdev\Clanbite\Lock::release( $name );
	}
}
