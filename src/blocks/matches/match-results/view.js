/**
 * "Show more" for a long list of results: every entry is already on the page.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

store( 'clanbite/match-results', {
	state: {
		get allShown() {
			const { visible, total } = getContext();
			return visible >= total;
		},
	},
	actions: {
		more() {
			const context = getContext();
			context.visible += context.pageSize;
		},
	},
	callbacks: {
		reveal() {
			const { visible } = getContext();
			getElement()
				.ref.querySelectorAll( '.clanbite-match-results__item' )
				.forEach( ( item, index ) => {
					item.hidden = index >= visible;
				} );
		},
	},
} );
