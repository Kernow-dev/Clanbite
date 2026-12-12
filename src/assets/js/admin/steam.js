/**
 * Steam (Clanbite → Steam → Members and games): games members own that have no page on the site yet, and the members who linked Steam.
 *
 * Mounted into the core admin integration slot (`clanbite:admin-integration-mount`).
 *
 * @param {Object} wp WordPress browser packages.
 */
( function ( wp ) {
	'use strict';

	const SLOT_ID = 'clanbite-steam';
	const PATH = '/clanbite/v1/admin/steam';
	const { createElement: h, createRoot, useEffect, useState } = wp.element;
	const { Button, Notice } = wp.components;
	const { __, sprintf } = wp.i18n;

	/**
	 * What to say about a member's games.
	 *
	 * @param {Object} m Member row.
	 * @return {string} Short label.
	 */
	function stateLabel( m ) {
		if ( m.state === 'ok' ) {
			return __( 'Synced', 'clanbite' );
		}
		if ( m.state === 'private' ) {
			return __( 'Private', 'clanbite' );
		}
		if ( m.synced ) {
			return m.state || __( 'Empty', 'clanbite' );
		}
		return __( 'Waiting', 'clanbite' );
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
		const post = ( path, event ) =>
			wp
				.apiFetch( { path: `${ PATH }/${ path }`, method: 'POST' } )
				.then( ( result ) => {
					/**
					 * Fires after a site owner used a Steam admin tool (created a game page, refreshed or unlinked a member).
					 *
					 * @param {string} event  `gamePageCreated`, `memberRefreshed` or `memberUnlinked`.
					 * @param {Object} result The server's answer.
					 */
					wp.hooks?.doAction(
						'clanbite.steam.adminActionDone',
						event,
						result
					);
					if ( event === 'gamePageCreated' && result.editUrl ) {
						window.location.href = result.editUrl;
						return;
					}
					refresh();
				} )
				.catch( ( e ) => setError( e.message ) );

		if ( ! data ) {
			return h( 'p', null, error || __( 'Loading…', 'clanbite' ) );
		}
		return h(
			'div',
			{ className: 'clanbite-steam-admin' },
			error
				? h(
						Notice,
						{ status: 'error', onRemove: () => setError( '' ) },
						error
					)
				: null,
			! data.connected
				? h(
						Notice,
						{ status: 'warning', isDismissible: false },
						__(
							'Steam is not connected. Tick “Allow this site to contact Steam” in the settings to use these tools.',
							'clanbite'
						)
					)
				: null,
			h(
				'p',
				null,
				sprintf(
					/* translators: 1: calls made today, 2: the daily limit. */
					__( 'Calls to Steam today: %1$s of %2$s.', 'clanbite' ),
					data.callsToday,
					data.callLimit
				),
				data.hasKey
					? ''
					: ' ' +
							__(
								'No Steam Web API key is set, so only sign-in works.',
								'clanbite'
							)
			),
			h(
				'h2',
				null,
				__( 'Games with no page on your site', 'clanbite' )
			),
			h(
				'p',
				null,
				__(
					'The most owned games among members that do not have a game page yet. Creating a page adds a draft with the game’s name and Steam app number; add a picture and publish it, and members’ Steam games will show your picture and link to the page.',
					'clanbite'
				)
			),
			data.unmatched.length === 0
				? h( 'p', null, __( 'Nothing to add right now.', 'clanbite' ) )
				: h(
						'table',
						{ className: 'widefat striped' },
						h(
							'thead',
							null,
							h(
								'tr',
								null,
								h( 'th', null, __( 'Game', 'clanbite' ) ),
								h( 'th', null, __( 'Members', 'clanbite' ) ),
								h( 'th', null, __( 'Hours', 'clanbite' ) ),
								h( 'th', null, '' )
							)
						),
						h(
							'tbody',
							null,
							data.unmatched.map( ( g ) =>
								h(
									'tr',
									{ key: g.appid },
									h( 'td', null, g.name ),
									h( 'td', null, g.members ),
									h( 'td', null, g.hours ),
									h(
										'td',
										null,
										data.canMakePage
											? h(
													Button,
													{
														variant: 'secondary',
														onClick: () =>
															post(
																`games/${ g.appid }/page`,
																'gamePageCreated'
															),
													},
													__(
														'Create game page',
														'clanbite'
													)
												)
											: null
									)
								)
							)
						)
					),
			h(
				'h2',
				{ style: { marginTop: '2rem' } },
				__( 'Members who linked Steam', 'clanbite' )
			),
			data.members.length === 0
				? h(
						'p',
						null,
						__( 'Nobody has linked Steam yet.', 'clanbite' )
					)
				: h(
						'table',
						{ className: 'widefat striped' },
						h(
							'thead',
							null,
							h(
								'tr',
								null,
								h( 'th', null, __( 'Member', 'clanbite' ) ),
								h( 'th', null, __( 'Steam name', 'clanbite' ) ),
								h( 'th', null, __( 'Games', 'clanbite' ) ),
								h( 'th', null, __( 'Notes', 'clanbite' ) ),
								h( 'th', null, '' )
							)
						),
						h(
							'tbody',
							null,
							data.members.map( ( m ) =>
								h(
									'tr',
									{ key: m.id },
									h( 'td', null, m.name ),
									h( 'td', null, m.persona || m.steamId ),
									h( 'td', null, stateLabel( m ) ),
									h(
										'td',
										null,
										[
											m.banned
												? __(
														'Has a Steam ban',
														'clanbite'
													)
												: '',
											m.needEmail
												? __(
														'No real email yet',
														'clanbite'
													)
												: '',
										]
											.filter( Boolean )
											.join( ', ' )
									),
									h(
										'td',
										null,
										h(
											Button,
											{
												variant: 'secondary',
												onClick: () =>
													post(
														`members/${ m.id }/sync`,
														'memberRefreshed'
													),
											},
											__( 'Refresh', 'clanbite' )
										),
										' ',
										h(
											Button,
											{
												variant: 'tertiary',
												isDestructive: true,
												onClick: () =>
													post(
														`members/${ m.id }/unlink`,
														'memberUnlinked'
													),
											},
											__( 'Unlink', 'clanbite' )
										)
									)
								)
							)
						)
					)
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
