/**
 * Join an open team.
 */
import { store, getContext, getConfig } from '@wordpress/interactivity';

const NS = 'clanbite/team-join';

store( NS, {
	actions: {
		*join() {
			const context = getContext();
			if ( context.sending || context.joined ) {
				return;
			}
			// Read now: only available before the first wait.
			const { url, nonce, error } = getConfig( NS );
			context.sending = true;
			context.error = '';
			try {
				const response = yield window.fetch( url, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'X-WP-Nonce': nonce },
				} );
				if ( response.ok ) {
					context.joined = true;
					const result = yield response.json().catch( () => null );
					/**
					 * Fires after the member joined a team.
					 *
					 * @param {string} url    REST address that was written to (holds the team ID).
					 * @param {Object} result Server response.
					 */
					window.wp?.hooks?.doAction?.(
						'clanbite.teams.joined',
						url,
						result
					);
				} else {
					const body = yield response.json().catch( () => null );
					context.error = body?.message || error;
				}
			} catch {
				context.error = error;
			}
			context.sending = false;
		},
	},
} );
