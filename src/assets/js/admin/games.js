/**
 * Games (Clanbite → Settings → Matches → Games): links to the games themselves, which are edited like any other post, and the requests
 * captains and players have made for new games, game modes and maps.
 *
 * Mounted into the core admin integration slot (`clanbite:admin-integration-mount`).
 *
 * @param {Object} wp WordPress browser packages.
 */
( function ( wp ) {
	'use strict';

	const SLOT_ID = 'clanbite-games';
	const PATH = '/clanbite/v1/admin/game-requests';
	const { createElement: h, createRoot, useEffect, useState } = wp.element;
	const { Button, Notice } = wp.components;
	const { __, sprintf } = wp.i18n;

	function Requests( { requests, onDone, onError } ) {
		if ( ! requests.length ) {
			return h( 'p', null, __( 'Nothing is waiting.', 'clanbite' ) );
		}
		const kinds = {
			game: __( 'game', 'clanbite' ),
			mode: __( 'game mode', 'clanbite' ),
			map: __( 'map', 'clanbite' ),
		};
		const answer = ( id, approve, name ) =>
			wp
				.apiFetch( {
					path: `${ PATH }/${ id }`,
					method: 'POST',
					data: { approve },
				} )
				.then( ( result ) => {
					/**
					 * Fires after the site owner approved or declined a request for a game, game mode or map.
					 *
					 * @param {Object} result The request after the decision.
					 * @param {string} name   What was asked for.
					 */
					wp.hooks?.doAction(
						'clanbite.matches.gameRequestDecided',
						result,
						name
					);
					onDone();
				} )
				.catch( ( e ) => onError( e.message ) );
		return h(
			'ul',
			{ style: { listStyle: 'none', padding: 0 } },
			requests.map( ( r ) =>
				h(
					'li',
					{ key: r.id, style: { marginBottom: '1rem' } },
					h(
						'p',
						null,
						h(
							'strong',
							null,
							r.team || __( 'Someone', 'clanbite' )
						),
						' ',
						sprintf(
							/* translators: 1: game, game mode or map, 2: what was asked for. */
							__( 'asks for a %1$s: %2$s', 'clanbite' ),
							kinds[ r.kind ],
							r.name
						),
						r.for ? ` (${ r.for })` : ''
					),
					r.note ? h( 'p', null, r.note ) : null,
					h(
						'div',
						{ style: { display: 'flex', gap: '0.5rem' } },
						h(
							Button,
							{
								variant: 'primary',
								onClick: () => answer( r.id, true, r.name ),
							},
							__( 'Add it', 'clanbite' )
						),
						h(
							Button,
							{
								variant: 'secondary',
								onClick: () => answer( r.id, false, r.name ),
							},
							__( 'Decline', 'clanbite' )
						)
					)
				)
			)
		);
	}

	function App() {
		const [ data, setData ] = useState( null );
		const [ error, setError ] = useState( '' );
		const refresh = () =>
			wp
				.apiFetch( { path: PATH } )
				.then( setData )
				.catch( ( e ) => setError( e.message ) );
		useEffect( () => {
			refresh();
		}, [] );
		if ( ! data ) {
			return h( 'p', null, error || __( 'Loading…', 'clanbite' ) );
		}
		return h(
			'div',
			{ className: 'clanbite-games' },
			error
				? h(
						Notice,
						{ status: 'error', onRemove: () => setError( '' ) },
						error
					)
				: null,
			h( 'h2', null, __( 'Games', 'clanbite' ) ),
			h(
				'p',
				null,
				__(
					'Games are edited like any other page: a title, a logo (the featured image), a summary (the excerpt), the page itself, and a Game details panel for scoring, game modes, maps and whether the game has a page of its own.',
					'clanbite'
				)
			),
			h(
				'p',
				{ style: { display: 'flex', gap: '0.5rem' } },
				h(
					Button,
					{ variant: 'primary', href: data.newUrl },
					__( 'Add a game', 'clanbite' )
				),
				h(
					Button,
					{ variant: 'secondary', href: data.listUrl },
					__( 'All games', 'clanbite' )
				)
			),
			h(
				'h2',
				{ style: { marginTop: '2rem' } },
				__( 'Requests', 'clanbite' )
			),
			h( Requests, {
				requests: data.requests,
				onDone: refresh,
				onError: setError,
			} )
		);
	}

	const roots = new WeakMap();
	function mount( el ) {
		if ( ! el ) {
			return;
		}
		const entry = roots.get( el );
		if ( entry ) {
			window.clearTimeout( entry.timer );
			return;
		}
		const root = createRoot( el );
		roots.set( el, { root, timer: 0 } );
		root.render( h( App ) );
	}

	function unmount( el ) {
		const entry = roots.get( el );
		if ( ! entry ) {
			return;
		}
		window.clearTimeout( entry.timer );
		entry.timer = window.setTimeout( () => {
			entry.root.unmount();
			roots.delete( el );
		}, 0 );
	}

	document.addEventListener(
		'clanbite:admin-integration-mount',
		( event ) => {
			if ( event.detail?.slotId === SLOT_ID ) {
				mount( event.target );
			}
		}
	);
	document.addEventListener(
		'clanbite:admin-integration-unmount',
		( event ) => {
			if ( event.detail?.slotId === SLOT_ID ) {
				unmount( event.target );
			}
		}
	);
	document
		.querySelectorAll( `[data-clanbite-admin-slot="${ SLOT_ID }"]` )
		.forEach( mount );
} )( window.wp );
