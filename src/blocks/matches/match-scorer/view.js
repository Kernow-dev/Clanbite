/**
 * The Live scorer block: one tap, one match event.
 *
 * @param {Window} window Browser window.
 */
( function ( window ) {
	'use strict';

	const { document } = window;

	function setUp( block ) {
		const endpoint = block.dataset.clanbiteEventsEndpoint;
		const matchId = Number( block.dataset.matchId );
		const alert = block.querySelector( '[role="alert"]' );
		const status = block.querySelector( '[role="status"]' );
		let confirming = 0;

		const field = ( name ) =>
			block.querySelector( `[data-field="${ name }"]` );
		const score = () =>
			[ 'home', 'away' ]
				.map(
					( side ) =>
						block.querySelector( `[data-score="${ side }"]` )
							.textContent
				)
				.join( ' – ' );

		function show( view ) {
			[ 'home', 'away' ].forEach( ( side ) => {
				block.querySelector( `[data-score="${ side }"]` ).textContent =
					view.score[ side ];
			} );
			block.classList.remove(
				'is-phase-waiting',
				'is-phase-live',
				'is-phase-paused',
				'is-phase-ended'
			);
			block.classList.add( `is-phase-${ view.phase || 'waiting' }` );
			block.dataset.last = view.events.length
				? view.events[ view.events.length - 1 ].id
				: 0;
			document.dispatchEvent(
				new window.CustomEvent( 'clanbite:match-events', {
					detail: { matchId: block.dataset.matchId, view },
				} )
			);
		}

		function send( url, options ) {
			block.setAttribute( 'aria-busy', 'true' );
			alert.textContent = '';
			return window
				.fetch( url, {
					credentials: 'same-origin',
					...options,
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': block.dataset.nonce,
					},
				} )
				.then( async ( response ) => {
					const data = await response.json();
					if ( ! response.ok ) {
						throw new Error( data?.message || response.statusText );
					}
					show( data );
					return data;
				} )
				.catch( ( error ) => {
					alert.textContent = error.message;
					return null;
				} )
				.finally( () => block.removeAttribute( 'aria-busy' ) );
		}

		function undo() {
			const last = Number( block.dataset.last );
			if ( ! last ) {
				return;
			}
			send( `${ endpoint }/${ last }`, { method: 'DELETE' } ).then(
				( view ) => {
					if ( view ) {
						/**
						 * Fires after a scorer took a match event back.
						 *
						 * @param {number} matchId Match ID.
						 * @param {number} eventId Event removed.
						 * @param {Object} view    The feed as this viewer may see it.
						 */
						window.wp?.hooks?.doAction(
							'clanbite.matches.eventRemoved',
							matchId,
							last,
							view
						);
					}
				}
			);
		}

		function record( type, side, fixedPoints ) {
			const event = {
				// So a retry on a poor connection is not scored twice.
				tap: `${ Date.now().toString( 36 ) }-${ Math.random()
					.toString( 36 )
					.slice( 2, 10 ) }`,
				type,
			};
			if ( side ) {
				event.team = side;
				const player = block.querySelector(
					`[data-player="${ side }"]`
				)?.value;
				if ( player ) {
					event.player = Number( player );
				}
			}
			if ( fixedPoints !== undefined && fixedPoints !== '' ) {
				event.points = parseInt( fixedPoints, 10 );
			} else if ( type === 'score' && field( 'points' )?.value ) {
				event.points = parseInt( field( 'points' ).value, 10 );
			}
			if ( field( 'period' ).value !== '' ) {
				event.period = parseInt( field( 'period' ).value, 10 );
			}
			if ( type === 'note' ) {
				event.label = field( 'label' ).value.trim();
				if ( ! event.label ) {
					return;
				}
			}
			const hooks = window.wp?.hooks;
			/**
			 * Filters what the live scorer sends for one tap.
			 *
			 * @param {Object} event   Event fields.
			 * @param {number} matchId Match ID.
			 */
			const body = hooks
				? hooks.applyFilters(
						'clanbite.matches.eventRequest',
						event,
						matchId
					)
				: event;
			send( endpoint, {
				method: 'POST',
				body: JSON.stringify( body ),
			} ).then( ( view ) => {
				if ( ! view ) {
					return;
				}
				if ( type === 'note' ) {
					field( 'label' ).value = '';
				}
				/**
				 * Fires after a scorer recorded a match event.
				 *
				 * @param {number} matchId Match ID.
				 * @param {Object} sent    Event fields sent.
				 * @param {Object} view    The feed as this viewer may see it.
				 */
				window.wp?.hooks?.doAction(
					'clanbite.matches.eventRecorded',
					matchId,
					body,
					view
				);
				if ( type === 'match_end' ) {
					window.location.reload();
				}
			} );
		}

		block.addEventListener( 'click', ( click ) => {
			const button = click.target.closest( 'button[data-type]' );
			if ( ! button || block.getAttribute( 'aria-busy' ) === 'true' ) {
				return;
			}
			const { type, side } = button.dataset;
			if ( type === 'undo' ) {
				undo();
				return;
			}
			if ( type === 'match_end' ) {
				// A second tap, rather than a browser dialog, so a stray touch cannot end the match.
				if ( ! confirming ) {
					const label = button.textContent;
					const ask = block.dataset.confirm.replace( '%s', score() );
					button.textContent = ask;
					status.textContent = ask;
					confirming = window.setTimeout( () => {
						button.textContent = label;
						status.textContent = '';
						confirming = 0;
					}, 5000 );
					return;
				}
				window.clearTimeout( confirming );
				confirming = 0;
				status.textContent = '';
			}
			record( type, side, button.dataset.points );
		} );
	}

	document.querySelectorAll( '.clanbite-match-scorer' ).forEach( setUp );
} )( window );
