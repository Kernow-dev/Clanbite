/**
 * Event detail: confirm before the delete form submits (Interactivity API).
 */
import { store, getElement } from '@wordpress/interactivity';

store( 'clanbite-event-detail', {
	actions: {
		/**
		 * Cancel the submit unless the visitor confirms the message in `data-clanbite-confirm`.
		 *
		 * @param {SubmitEvent} event Form submit event.
		 */
		confirmDelete( event ) {
			const { ref } = getElement();
			const message = ref?.dataset?.clanbiteConfirm;
			if ( ! message ) {
				return;
			}
			// The form waits for the answer, then sends itself (`submit()` does not run this handler again).
			event.preventDefault();
			const ask = window.clanbite?.confirm
				? window.clanbite.confirm( message )
				: // eslint-disable-next-line no-alert -- the fallback when the shared dialog is not loaded.
					Promise.resolve( window.confirm( message ) );
			ask.then( ( answer ) => {
				if ( answer ) {
					ref.submit();
				}
			} );
		},
	},
} );
