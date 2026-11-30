/**
 * Counts down to a match or event, once a second, using the server's clock.
 */
import { store, getContext, withScope } from '@wordpress/interactivity';

const pad = ( value ) => String( value ).padStart( 2, '0' );

store( 'clanbite/countdown', {
	callbacks: {
		tick() {
			const context = getContext();
			if ( context.started ) {
				return;
			}
			// A cached page has an old server time: then the visitor's own clock is the better guide.
			const drift = context.serverNow - Date.now() / 1000;
			const offset = Math.abs( drift ) < 300 ? drift : 0;
			let timer = 0;

			const update = withScope( () => {
				const current = getContext();
				const left = Math.max(
					0,
					Math.round( current.target - Date.now() / 1000 - offset )
				);
				current.days = pad( Math.floor( left / 86400 ) );
				current.hours = pad( Math.floor( ( left % 86400 ) / 3600 ) );
				current.minutes = pad( Math.floor( ( left % 3600 ) / 60 ) );
				if ( current.seconds !== undefined ) {
					current.seconds = pad( left % 60 );
				}
				if ( left === 0 ) {
					current.started = true;
					window.clearInterval( timer );
				}
			} );

			timer = window.setInterval( update, 1000 );
			update();
			return () => window.clearInterval( timer );
		},
	},
} );
