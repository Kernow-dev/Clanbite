/**
 * Sort the league table by any column. The rows are already on the page; this only puts them in a new order.
 */
import { store, getElement } from '@wordpress/interactivity';

store( 'clanbite/league-table', {
	actions: {
		sort() {
			const button = getElement().ref;
			const header = button.closest( 'th' );
			const table = button.closest( 'table' );
			const column = header.cellIndex;
			const current = header.getAttribute( 'aria-sort' );
			// Numbers start with the biggest, except the position; names start at A.
			const ascendingFirst = [ 'name', 'position' ].includes(
				button.dataset.column
			);
			let direction = ascendingFirst ? 'ascending' : 'descending';
			if ( current === direction ) {
				direction =
					direction === 'ascending' ? 'descending' : 'ascending';
			}

			const body = table.tBodies[ 0 ];
			const value = ( row ) => row.cells[ column ].dataset.value;
			const rows = Array.from( body.rows ).sort( ( a, b ) => {
				const order =
					button.dataset.column === 'name'
						? value( a ).localeCompare( value( b ) )
						: Number( value( a ) ) - Number( value( b ) );
				return direction === 'ascending' ? order : -order;
			} );
			body.append( ...rows );

			table.tHead.rows[ 0 ]
				.querySelectorAll( 'th' )
				.forEach( ( th ) => th.setAttribute( 'aria-sort', 'none' ) );
			header.setAttribute( 'aria-sort', direction );
		},
	},
} );
