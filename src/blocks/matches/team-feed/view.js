/**
 * The Team feed block: keeps it up to date, and loads more entries as a button, as you scroll, or as numbered pages.
 *
 * Works with the page's own links when this script is not running: every control is a link to `?feed_page=N`.
 *
 * @param {Window} window Browser window.
 */
( function ( window ) {
	'use strict';

	const { document } = window;
	// Fill %d, %1$d and %2$d in the server's wording.
	const fill = ( text, ...nums ) => {
		let next = 0;
		return String( text ).replace( /%(?:(\d)\$)?d/g, ( whole, at ) =>
			String( nums[ at ? Number( at ) - 1 : next++ ] ?? '' )
		);
	};

	function setUp( block ) {
		const mode = block.dataset.mode;
		const perPage = Number( block.dataset.perPage ) || 10;
		const hooks = window.wp?.hooks;
		const part = ( name ) =>
			block.querySelector( `[data-part="${ name }"]` );
		const state = {
			// Pages 1 to `page` are shown when loading more; only `page` in numbered pages.
			page: Number( block.dataset.page ) || 1,
			pages: Number( block.dataset.pages ) || 1,
			busy: false,
		};

		const headers = () => {
			const h = { 'X-Clanbite-Feed-Key': block.dataset.key };
			if ( block.dataset.nonce ) {
				h[ 'X-WP-Nonce' ] = block.dataset.nonce;
			}
			return h;
		};

		function fetchPage( page ) {
			const url = new URL(
				block.dataset.clanbiteFeedEndpoint,
				window.location.href
			);
			url.searchParams.set( 'page', String( page ) );
			url.searchParams.set( 'limit', String( perPage ) );
			return window
				.fetch( url, {
					credentials: 'same-origin',
					headers: headers(),
				} )
				.then( ( response ) =>
					response.ok ? response.json() : null
				);
		}

		function say( text ) {
			const status = part( 'status' );
			if ( status ) {
				status.textContent = text;
			}
		}

		function drawControls() {
			if ( mode === 'pages' ) {
				const pages = part( 'pages' );
				if ( ! pages ) {
					return;
				}
				pages.hidden = state.pages < 2;
				const numbers = [
					...new Set(
						[
							1,
							state.page - 1,
							state.page,
							state.page + 1,
							state.pages,
						].filter( ( n ) => n >= 1 && n <= state.pages )
					),
				].sort( ( a, b ) => a - b );
				const link = ( n, text, extra = {} ) => {
					const a = document.createElement( 'a' );
					a.className =
						'wp-element-button clanbite-button clanbite-button--ghost' +
						( extra.page ? ' clanbite-team-feed__page' : '' );
					a.dataset.page = String( n );
					if ( extra.rel ) {
						a.rel = extra.rel;
					}
					const u = new URL( window.location.href );
					u.searchParams.set( 'feed_page', String( n ) );
					a.href = u.toString();
					a.textContent = text;
					if ( n === state.page && extra.page ) {
						a.setAttribute( 'aria-current', 'page' );
					}
					return a;
				};
				const nodes = [];
				if ( state.page > 1 ) {
					nodes.push(
						link(
							state.page - 1,
							block.dataset.previous || 'Previous',
							{ rel: 'prev' }
						)
					);
				}
				let last = 0;
				for ( const n of numbers ) {
					if ( n - last > 1 ) {
						const gap = document.createElement( 'span' );
						gap.className = 'clanbite-team-feed__gap';
						gap.setAttribute( 'aria-hidden', 'true' );
						gap.textContent = '…';
						nodes.push( gap );
					}
					nodes.push( link( n, String( n ), { page: true } ) );
					last = n;
				}
				if ( state.page < state.pages ) {
					nodes.push(
						link( state.page + 1, block.dataset.next || 'Next', {
							rel: 'next',
						} )
					);
				}
				pages.replaceChildren( ...nodes );
			} else {
				const more = part( 'more' );
				if ( ! more ) {
					return;
				}
				more.hidden = state.page >= state.pages;
				const a = more.querySelector( 'a' );
				if ( a ) {
					a.dataset.page = String( state.page + 1 );
				}
			}
		}

		function show( feed, replace ) {
			const list = part( 'list' );
			const html = feed.listHtml || '';
			// The markup is built and escaped by the server.
			if ( replace ) {
				list.innerHTML = html;
			} else {
				list.insertAdjacentHTML( 'beforeend', html );
			}
			const heading = part( 'heading' );
			if ( heading ) {
				heading.hidden = ! list.children.length;
			}
		}

		function load( page, replace ) {
			if ( state.busy || page < 1 || page > state.pages ) {
				return Promise.resolve();
			}
			state.busy = true;
			block.setAttribute( 'aria-busy', 'true' );
			return fetchPage( page )
				.then( ( feed ) => {
					if ( ! feed ) {
						return;
					}
					const before = part( 'list' ).children.length;
					show( feed, replace );
					state.page = feed.page;
					state.pages = feed.pages;
					drawControls();
					say(
						replace
							? fill(
									block.dataset.pageOf || '%1$d / %2$d',
									feed.page,
									feed.pages
								)
							: fill(
									block.dataset.loaded || '%d',
									part( 'list' ).children.length - before
								)
					);
					if ( replace ) {
						const list = part( 'list' );
						list.scrollIntoView?.( { block: 'start' } );
						list.focus?.( { preventScroll: true } );
						const url = new URL( window.location.href );
						url.searchParams.set(
							'feed_page',
							String( feed.page )
						);
						window.history.replaceState( null, '', url );
					}
					/**
					 * Fires after a team feed showed more entries or another page.
					 *
					 * @param {number} teamId Team ID.
					 * @param {number} page   The page now shown (the last one loaded, when loading more).
					 */
					hooks?.doAction(
						'clanbite.matches.teamFeedPageChanged',
						Number( block.dataset.teamId ),
						feed.page
					);
				} )
				.catch( () => {} )
				.finally( () => {
					state.busy = false;
					block.removeAttribute( 'aria-busy' );
				} );
		}

		// The links work as buttons.
		block.addEventListener( 'click', ( event ) => {
			const link = event.target.closest?.( 'a[data-page]' );
			if (
				! link ||
				! block.contains( link ) ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey
			) {
				return;
			}
			event.preventDefault();
			const page = Number( link.dataset.page );
			load( page, mode === 'pages' );
		} );

		if ( mode === 'scroll' ) {
			const more = part( 'more' );
			if ( more && 'IntersectionObserver' in window ) {
				more.classList.add( 'is-automatic' );
				new window.IntersectionObserver(
					( seen ) => {
						if (
							seen[ 0 ]?.isIntersecting &&
							state.page < state.pages
						) {
							load( state.page + 1, false );
						}
					},
					{ rootMargin: '600px' }
				).observe( more );
			}
		}

		/**
		 * Filters how often a team's feed page asks for news.
		 *
		 * @param {number} milliseconds Default 15000; never less than 5000.
		 * @param {number} teamId       Team ID.
		 */
		const every = hooks
			? hooks.applyFilters(
					'clanbite.matches.teamFeedInterval',
					15000,
					Number( block.dataset.teamId )
				)
			: 15000;
		const refresh = () => {
			if ( document.hidden || state.busy ) {
				return;
			}
			fetchPage( 1 )
				.then( ( feed ) => {
					if ( ! feed ) {
						return;
					}
					// What is on now is always current. The list is refreshed only while it is showing the newest entries.
					if ( part( 'top' ).innerHTML !== feed.topHtml ) {
						part( 'top' ).innerHTML = feed.topHtml;
					}
					if (
						state.page === 1 &&
						( mode === 'pages' ||
							block.querySelectorAll(
								'.clanbite-team-feed__entry'
							).length <= perPage )
					) {
						if ( part( 'list' ).innerHTML !== feed.listHtml ) {
							show( feed, true );
						}
						state.pages = feed.pages;
						drawControls();
					}
				} )
				.catch( () => {} );
		};
		// Instant: a signal on the team's channel (Clanbite realtime) refreshes at once. While that connection is up the timer is only
		// a safety net, so it refreshes once a minute instead.
		let lastRefresh = 0;
		const realtime = window.clanbite?.realtime;
		if ( realtime && window.clanbiteRealtime?.ready ) {
			realtime.on(
				`clanbite.team.${ block.dataset.teamId }`,
				'feed',
				() => {
					lastRefresh = Date.now();
					refresh();
				}
			);
		}
		window.setInterval(
			() => {
				if (
					! window.clanbite?.realtime?.connected ||
					Date.now() - lastRefresh > 60000
				) {
					lastRefresh = Date.now();
					refresh();
				}
			},
			Math.max( 5000, Number( every ) || 15000 )
		);
		document.addEventListener( 'visibilitychange', refresh );
	}

	document
		.querySelectorAll( '.clanbite-team-feed[data-clanbite-feed-endpoint]' )
		.forEach( setUp );
} )( window );
