/**
 * Lets a developer see and change every request Clanbite's browser code makes, the WordPress way: an `apiFetch` middleware.
 *
 * Clanbite's scripts send their requests with `wp.apiFetch()` (WordPress's own, which adds the REST nonce and root address). This
 * registers one middleware on it, so a plugin can also use `wp.apiFetch.use()` itself. For convenience the middleware offers:
 *
 * - the filter `clanbite.api.request`, which receives the `apiFetch` options before the request is sent and returns the options to use;
 * - the action `clanbite.api.responded` when an answer arrives (including an error status such as 403);
 * - the action `clanbite.api.failed` when the request could not be made at all.
 *
 * Specific actions such as `clanbite.forums.replyCreated` still fire after each successful write, as before.
 *
 * @param {Object} wp WordPress browser packages.
 */
( function ( wp ) {
	'use strict';

	const hooks = wp.hooks;
	if ( ! wp.apiFetch?.use ) {
		return;
	}

	wp.apiFetch.use( ( options, next ) => {
		let request = options;
		if ( hooks?.applyFilters ) {
			/**
			 * Filters a request before the browser code sends it to the server.
			 *
			 * @param {Object} options The `wp.apiFetch()` options (`path` or `url`, `method`, `data`, `headers`, `body`, `parse`…).
			 * @return {Object} The options to use.
			 */
			const filtered = hooks.applyFilters(
				'clanbite.api.request',
				options
			);
			if ( filtered && typeof filtered === 'object' ) {
				request = filtered;
			}
		}
		const method = String( request.method || 'GET' ).toUpperCase();
		const label = String( request.url || request.path || '' );

		return next( request ).then(
			( result ) => {
				/**
				 * Fires when the server answered a request the browser code made.
				 *
				 * @param {string}  url    The address (or REST path).
				 * @param {string}  method The HTTP method.
				 * @param {number}  status The HTTP status (200 when `apiFetch` returned already-parsed data).
				 * @param {boolean} ok     Whether the status was a success.
				 */
				hooks?.doAction?.(
					'clanbite.api.responded',
					label,
					method,
					result instanceof Response ? result.status : 200,
					result instanceof Response ? result.ok : true
				);
				return result;
			},
			( error ) => {
				// `apiFetch` throws a Response (with `parse: false`) or the parsed REST error for an error status, and
				// `{ code: 'fetch_error' }` (or a TypeError) when the request could not be made at all.
				const rest =
					error instanceof Response
						? error.status
						: Number( error?.data?.status );
				if ( rest > 0 ) {
					hooks?.doAction?.(
						'clanbite.api.responded',
						label,
						method,
						rest,
						false
					);
				} else if ( error?.code !== 'invalid_json' ) {
					/**
					 * Fires when a request could not be made at all (offline, blocked).
					 *
					 * @param {string} url    The address (or REST path).
					 * @param {string} method The HTTP method.
					 * @param {Error}  error  What went wrong.
					 */
					hooks?.doAction?.(
						'clanbite.api.failed',
						label,
						method,
						error
					);
				}
				throw error;
			}
		);
	} );
} )( window.wp || {} );
