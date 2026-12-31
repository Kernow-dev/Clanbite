/**
 * Keeps the Match timeline block up to date while a match is being played.
 *
 * @param {Window} window Browser window.
 */
( function ( window ) {
	'use strict';

	const { document } = window;

	/**
	 * Show a new state of the match. The score and the list are updated where they stand, so the score keeps its place as a live
	 * region and a screen reader reads out only what changed.
	 *
	 * @param {Element} block The timeline.
	 * @param {Object}  view  The match as the server sees it, with its markup in `html`.
	 */
	function show( block, view ) {
		// So other blocks on the page (the match card) follow the same news without asking for it again.
		document.dispatchEvent(
			new window.CustomEvent( 'clanbite:match-view', {
				detail: { matchId: block.dataset.matchId, view },
			} )
		);
		const incoming = document.createElement( 'template' );
		// The markup is built and escaped by the server.
		incoming.innerHTML = view.html;
		const parts = incoming.content.querySelectorAll( '[data-part]' );
		const known = block.querySelector( '[data-part]' );
		if ( ! known || ! parts.length ) {
			block.replaceChildren( incoming.content );
		} else {
			const open = block.querySelector( 'details' )?.open;
			parts.forEach( ( part ) => {
				const here = block.querySelector(
					`[data-part="${ part.dataset.part }"]`
				);
				if ( here && here.innerHTML !== part.innerHTML ) {
					here.innerHTML = part.innerHTML;
				} else if ( ! here ) {
					block.append( part );
				}
			} );
			const details = block.querySelector( 'details' );
			if ( details && open ) {
				details.open = true;
			}
		}
		block.hidden = ! view.html;
		block.dataset.follow = view.follow ? '1' : '0';
	}

	function watch( block ) {
		const hooks = window.wp?.hooks;
		/**
		 * Filters how often a live match page asks for news.
		 *
		 * @param {number} milliseconds Default 10000; never less than 3000.
		 * @param {number} matchId      Match ID.
		 */
		const every = hooks
			? hooks.applyFilters(
					'clanbite.matches.timelineInterval',
					10000,
					Number( block.dataset.matchId )
				)
			: 10000;
		let lastAsk = 0;
		const ask = () => {
			if ( document.hidden || block.dataset.follow !== '1' ) {
				return;
			}
			lastAsk = Date.now();
			window
				.fetch( block.dataset.clanbiteEventsEndpoint, {
					credentials: 'same-origin',
					headers: block.dataset.nonce
						? { 'X-WP-Nonce': block.dataset.nonce }
						: {},
				} )
				.then( ( response ) =>
					response.ok ? response.json() : null
				)
				.then( ( view ) => view && show( block, view ) )
				.catch( () => {} );
		};
		// Instant: a signal on the match's channel (Clanbite realtime) asks at once. While that connection is up the timer is only a
		// safety net, so it asks once a minute instead.
		const realtime = window.clanbite?.realtime;
		if ( realtime && window.clanbiteRealtime?.ready ) {
			realtime.on(
				`clanbite.match.${ block.dataset.matchId }`,
				'events',
				ask
			);
		}
		window.setInterval(
			() => {
				if (
					! window.clanbite?.realtime?.connected ||
					Date.now() - lastAsk > 60000
				) {
					ask();
				}
			},
			Math.max( 3000, Number( every ) || 10000 )
		);
		// Match time ticks up between polls; each poll brings a fresh value.
		const format = ( total ) => {
			const t = Math.max( 0, Math.floor( total ) );
			const m = String( Math.floor( ( t % 3600 ) / 60 ) ).padStart(
				2,
				'0'
			);
			const s = String( t % 60 ).padStart( 2, '0' );
			return t >= 3600
				? `${ Math.floor( t / 3600 ) }:${ m }:${ s }`
				: `${ m }:${ s }`;
		};
		window.setInterval( () => {
			block.querySelectorAll( '[data-clock]' ).forEach( ( clock ) => {
				if ( clock.dataset.running !== '1' ) {
					return;
				}
				clock.dataset.at = clock.dataset.at || Date.now();
				clock.textContent = format(
					Number( clock.dataset.seconds ) +
						( Date.now() - Number( clock.dataset.at ) ) / 1000
				);
			} );
		}, 1000 );
		// Someone coming back to the tab sees the news at once.
		document.addEventListener( 'visibilitychange', ask );
		// The live scorer on the same page has newer news than the next poll.
		document.addEventListener( 'clanbite:match-events', ( event ) => {
			if ( event.detail?.matchId === block.dataset.matchId ) {
				show( block, event.detail.view );
			}
		} );
	}

	document
		.querySelectorAll(
			'.clanbite-match-timeline[data-clanbite-events-endpoint]'
		)
		.forEach( watch );
} )( window );
