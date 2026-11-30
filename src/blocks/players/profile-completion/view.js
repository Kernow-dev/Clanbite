/**
 * Open and close the list of profile steps.
 */
import { store, getContext } from '@wordpress/interactivity';

store( 'clanbite/profile-completion', {
	actions: {
		toggle() {
			const context = getContext();
			context.open = ! context.open;
		},
	},
} );
