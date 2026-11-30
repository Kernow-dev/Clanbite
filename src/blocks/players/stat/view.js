/**
 * Counts a community number up from zero when it first comes into view. The server has already printed the final number,
 * so nothing is lost without this script or with reduced motion.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

const DURATION = 1200;

store( 'clanbite/stat', {
	callbacks: {
		countUp() {
			const { target, compact } = getContext();
			const element = getElement().ref;
			const node = element.querySelector( '.clanbite-stat__figure' );
			if (
				! node ||
				! ( 'IntersectionObserver' in window ) ||
				window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
			) {
				return;
			}

			const finalText = node.textContent;
			// Keep whatever surrounds the digits ("#", "%", "K") and count only the number itself.
			const match = finalText.match( /\d[\d\s.,'’]*/ );
			if ( ! match ) {
				return;
			}
			const shown = compact
				? parseFloat( match[ 0 ].replace( ',', '.' ) )
				: target;
			const decimals =
				compact && /[.,]\d$/.test( match[ 0 ].trim() ) ? 1 : 0;
			const formatter = new window.Intl.NumberFormat(
				element.ownerDocument.documentElement.lang || undefined,
				{
					minimumFractionDigits: decimals,
					maximumFractionDigits: decimals,
				}
			);
			let frame = 0;

			const run = () => {
				const start = window.performance.now();
				const step = ( now ) => {
					const progress = Math.min( 1, ( now - start ) / DURATION );
					const eased = 1 - Math.pow( 1 - progress, 3 );
					node.textContent =
						progress < 1
							? finalText.replace(
									match[ 0 ].trim(),
									formatter.format( shown * eased )
								)
							: finalText;
					if ( progress < 1 ) {
						frame = window.requestAnimationFrame( step );
					}
				};
				frame = window.requestAnimationFrame( step );
			};

			const observer = new window.IntersectionObserver( ( entries ) => {
				if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
					observer.disconnect();
					run();
				}
			} );
			observer.observe( element );

			return () => {
				observer.disconnect();
				window.cancelAnimationFrame( frame );
				node.textContent = finalText;
			};
		},
	},
} );
