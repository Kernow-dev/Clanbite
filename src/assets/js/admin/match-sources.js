/**
 * Reporting servers: the game servers and bots allowed to send match events (Clanbite → Settings → Matches).
 *
 * Mounted into the core admin integration slot (`clanbite:admin-integration-mount`).
 *
 * @param {Object} wp WordPress browser packages.
 */
( function ( wp ) {
	'use strict';

	const SLOT_ID = 'clanbite-match-sources';
	const PATH = '/clanbite/v1/admin/match-sources';
	const { createElement: h, createRoot, useEffect, useState } = wp.element;
	const { Button, Notice, SelectControl, TextControl, ToggleControl } =
		wp.components;
	const { __, sprintf } = wp.i18n;
	const fieldProps = {
		__nextHasNoMarginBottom: true,
		__next40pxDefaultSize: true,
	};

	function createSource( data ) {
		return wp
			.apiFetch( { path: PATH, method: 'POST', data } )
			.then( ( result ) => {
				/**
				 * Fires after the site owner added a reporting server.
				 *
				 * @param {number} id Server ID.
				 */
				wp.hooks?.doAction(
					'clanbite.matches.reportSourceCreated',
					result.source.id
				);
				return result;
			} );
	}

	function updateSource( id, data ) {
		return wp
			.apiFetch( { path: `${ PATH }/${ id }`, method: 'PUT', data } )
			.then( ( result ) => {
				/**
				 * Fires after the site owner changed a reporting server.
				 *
				 * @param {number} id Server ID.
				 */
				wp.hooks?.doAction(
					'clanbite.matches.reportSourceUpdated',
					id
				);
				return result;
			} );
	}

	function rotateSecret( id ) {
		return wp
			.apiFetch( { path: `${ PATH }/${ id }/secret`, method: 'POST' } )
			.then( ( result ) => {
				/**
				 * Fires after the site owner replaced a reporting server’s secret.
				 *
				 * @param {number} id Server ID.
				 */
				wp.hooks?.doAction(
					'clanbite.matches.reportSourceRotated',
					id
				);
				return result;
			} );
	}

	function deleteSource( id ) {
		return wp
			.apiFetch( { path: `${ PATH }/${ id }`, method: 'DELETE' } )
			.then( ( result ) => {
				/**
				 * Fires after the site owner removed a reporting server.
				 *
				 * @param {number} id Server ID.
				 */
				wp.hooks?.doAction(
					'clanbite.matches.reportSourceDeleted',
					id
				);
				return result;
			} );
	}

	function when( time ) {
		return time
			? window.clanbite?.time?.format( time, { context: 'admin' } ) ||
					new Date( time * 1000 ).toLocaleString()
			: '—';
	}

	/**
	 * A ready-to-run example for one server, using its real address and secret, so a first report can be sent in a minute.
	 *
	 * @param {Object} shown The new server with its secret.
	 * @return {string} Shell commands.
	 */
	function example( shown ) {
		const body = `'{"match":MATCH_ID,"events":[{"id":"1","type":"match_start"},{"id":"2","type":"score","team":"home"}]}'`;
		if ( shown.auth === 'token' ) {
			return `curl -X POST '${ shown.url }' \\\n  -H 'Content-Type: application/json' \\\n  -H 'Authorization: Bearer ${ shown.secret }' \\\n  -d ${ body }`;
		}
		return [
			`BODY=${ body }`,
			'TIME=$(date +%s)',
			`SIG=$(printf '%s' "$TIME.${ shown.id }.$BODY" | openssl dgst -sha256 -hmac '${ shown.secret }' | sed 's/^.* //')`,
			`curl -X POST '${ shown.url }' \\`,
			"  -H 'Content-Type: application/json' \\",
			'  -H "X-Clanbite-Timestamp: $TIME" \\',
			'  -H "X-Clanbite-Signature: sha256=$SIG" \\',
			'  -d "$BODY"',
		].join( '\n' );
	}

	function Secret( { shown, onClose } ) {
		const [ copied, setCopied ] = useState( false );
		const text = example( shown );
		return h(
			Notice,
			{ status: 'warning', onRemove: onClose },
			h(
				'p',
				null,
				h( 'strong', null, shown.name + ': ' ),
				__( 'copy the secret now. It is not shown again.', 'clanbite' )
			),
			h(
				'p',
				null,
				__( 'Address', 'clanbite' ) + ' ',
				h( 'code', null, shown.url )
			),
			h(
				'p',
				null,
				__( 'Secret', 'clanbite' ) + ' ',
				h( 'code', { style: { wordBreak: 'break-all' } }, shown.secret )
			),
			h(
				'details',
				null,
				h(
					'summary',
					null,
					__( 'Try it: send a first report', 'clanbite' )
				),
				h(
					'p',
					null,
					__(
						'Replace MATCH_ID with a match that is under way. Run this from a terminal; a game server or bot does the same.',
						'clanbite'
					)
				),
				h(
					'pre',
					{
						style: {
							whiteSpace: 'pre-wrap',
							wordBreak: 'break-all',
							background: '#f6f7f7',
							padding: 12,
						},
					},
					text
				),
				h(
					Button,
					{
						variant: 'secondary',
						onClick: () =>
							window.navigator.clipboard
								?.writeText( text )
								.then( () => setCopied( true ) ),
					},
					copied
						? __( 'Copied', 'clanbite' )
						: __( 'Copy', 'clanbite' )
				)
			)
		);
	}

	function Source( { source, data, run } ) {
		const [ confirming, setConfirming ] = useState( false );
		const [ open, setOpen ] = useState( false );
		const patch = ( values ) => run( updateSource( source.id, values ) );
		const team = data.teams.find( ( t ) => t.id === source.team_id );
		return h(
			'div',
			{
				style: {
					border: '1px solid #dcdcde',
					background: '#fff',
					padding: 16,
					marginBottom: 12,
				},
			},
			h(
				'h3',
				{ style: { marginTop: 0 } },
				source.name,
				team ? ` (${ team.name })` : ''
			),
			h( 'p', null, h( 'code', null, source.url ) ),
			h(
				'p',
				null,
				sprintf(
					/* translators: 1: authentication method, 2: date and time. */
					__(
						'Signs in with: %1$s. Last heard from: %2$s',
						'clanbite'
					),
					source.auth === 'token'
						? __( 'a token', 'clanbite' )
						: __( 'signed requests', 'clanbite' ),
					when( source.last_seen )
				)
			),
			h( ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'On', 'clanbite' ),
				checked: !! source.enabled,
				onChange: ( enabled ) => patch( { enabled } ),
			} ),
			! source.team_id &&
				h( ToggleControl, {
					__nextHasNoMarginBottom: true,
					label: __( 'Trusted', 'clanbite' ),
					help: __(
						'Its scores count: they update the match, and full time records the result. Only for servers neither team controls.',
						'clanbite'
					),
					checked: !! source.trusted,
					onChange: ( trusted ) => patch( { trusted } ),
				} ),
			h( SelectControl, {
				...fieldProps,
				label: __( 'May report on', 'clanbite' ),
				value: source.scope,
				options: [
					{
						value: 'assigned',
						label: __(
							'Only matches it is chosen for in the match editor',
							'clanbite'
						),
					},
					{
						value: 'any',
						label: source.team_id
							? __( 'Any of its team’s matches', 'clanbite' )
							: __(
									'Any match not given to another server',
									'clanbite'
								),
					},
				],
				onChange: ( scope ) => patch( { scope } ),
			} ),
			h(
				'p',
				{ style: { display: 'flex', gap: 8, flexWrap: 'wrap' } },
				h(
					Button,
					{ variant: 'secondary', onClick: () => setOpen( ! open ) },
					__( 'Recent deliveries', 'clanbite' )
				),
				h(
					Button,
					{
						variant: 'secondary',
						onClick: () => run( rotateSecret( source.id ) ),
					},
					__( 'New secret', 'clanbite' )
				),
				h(
					Button,
					{
						variant: confirming ? 'primary' : 'tertiary',
						isDestructive: true,
						onClick: () =>
							confirming
								? run( deleteSource( source.id ) )
								: setConfirming( true ),
					},
					confirming
						? __( 'Click again to remove', 'clanbite' )
						: __( 'Remove', 'clanbite' )
				)
			),
			open &&
				( source.log.length
					? h(
							'ul',
							null,
							source.log.map( ( entry, index ) =>
								h(
									'li',
									{ key: index },
									sprintf(
										/* translators: 1: date and time, 2: events accepted, 3: events ignored. */
										__(
											'%1$s: %2$d accepted, %3$d ignored',
											'clanbite'
										),
										when( entry.time ),
										entry.accepted,
										entry.ignored
									),
									entry.reasons.length
										? ` (${ entry.reasons.join( ', ' ) })`
										: ''
								)
							)
						)
					: h(
							'p',
							null,
							__( 'Nothing received yet.', 'clanbite' )
						) )
		);
	}

	function App() {
		const [ data, setData ] = useState( null );
		const [ error, setError ] = useState( '' );
		const [ shown, setShown ] = useState( null );
		const blank = {
			name: '',
			auth: 'signature',
			adapter: 'clanbite',
			team_id: 0,
		};
		const [ draft, setDraft ] = useState( blank );

		const load = () =>
			wp
				.apiFetch( { path: PATH } )
				.then( setData )
				.catch( ( e ) => setError( e.message ) );
		useEffect( () => {
			load();
		}, [] );

		const run = ( request ) => {
			setError( '' );
			return request
				.then( ( result ) => {
					if ( result?.secret ) {
						setShown( { ...result.source, secret: result.secret } );
					}
					return load().then( () => result );
				} )
				.catch( ( e ) => {
					setError( e.message );
					return null;
				} );
		};

		if ( ! data ) {
			return h( 'p', null, error || __( 'Loading…', 'clanbite' ) );
		}
		const set = ( key ) => ( value ) =>
			setDraft( { ...draft, [ key ]: value } );

		return h(
			'div',
			{ style: { maxWidth: 760 } },
			! data.listening &&
				h(
					Notice,
					{ status: 'info', isDismissible: false },
					__(
						'The webhook is off, so nothing is received. Turn on “Accept reports from game servers and bots” under Settings.',
						'clanbite'
					)
				),
			error &&
				h(
					Notice,
					{ status: 'error', onRemove: () => setError( '' ) },
					error
				),
			shown && h( Secret, { shown, onClose: () => setShown( null ) } ),
			data.sources.map( ( source ) =>
				h( Source, { key: source.id, source, data, run } )
			),
			h( 'h3', null, __( 'Add a server or bot', 'clanbite' ) ),
			h(
				'div',
				{ style: { display: 'grid', gap: 12 } },
				h( TextControl, {
					...fieldProps,
					label: __( 'Name', 'clanbite' ),
					value: draft.name,
					onChange: set( 'name' ),
				} ),
				h( SelectControl, {
					...fieldProps,
					label: __( 'How it signs in', 'clanbite' ),
					help: __(
						'Signed requests are safer: the secret is never sent. Choose a token only for software that can do no more than add a fixed header.',
						'clanbite'
					),
					value: draft.auth,
					options: [
						{
							value: 'signature',
							label: __( 'Signed requests', 'clanbite' ),
						},
						{ value: 'token', label: __( 'Token', 'clanbite' ) },
					],
					onChange: set( 'auth' ),
				} ),
				Object.keys( data.adapters ).length > 1 &&
					h( SelectControl, {
						...fieldProps,
						label: __( 'Format it sends', 'clanbite' ),
						value: draft.adapter,
						options: Object.entries( data.adapters ).map(
							( [ value, label ] ) => ( { value, label } )
						),
						onChange: set( 'adapter' ),
					} ),
				h( SelectControl, {
					...fieldProps,
					label: __( 'Who runs it', 'clanbite' ),
					help: __(
						'A team’s own server is never trusted and only reports its team’s matches. Its reports are private and fill in that team’s result form.',
						'clanbite'
					),
					value: String( draft.team_id ),
					options: [
						{
							value: '0',
							label: __(
								'This site or a neutral host',
								'clanbite'
							),
						},
						...data.teams.map( ( t ) => ( {
							value: String( t.id ),
							label: t.name,
						} ) ),
					],
					onChange: ( value ) => set( 'team_id' )( Number( value ) ),
				} ),
				h(
					'div',
					null,
					h(
						Button,
						{
							variant: 'primary',
							disabled: ! draft.name.trim(),
							onClick: () =>
								run( createSource( draft ) ).then(
									( result ) => result && setDraft( blank )
								),
						},
						__( 'Add', 'clanbite' )
					)
				)
			)
		);
	}

	// The settings screen may take the slot away and give it straight back, so removal waits a moment.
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
		const entry = el && roots.get( el );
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
