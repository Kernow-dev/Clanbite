/**
 * The Team messages block: a team's captains read and write their challenge conversations.
 *
 * Every read and write goes through the REST routes, which check again who is asking.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { createGamePicker } from '../../shared/game-picker';

/**
 * Ask before something that cannot be undone, through Clanbite's shared confirmation dialog (the browser's own box when it is not loaded).
 *
 * @param {string} message What is about to happen.
 * @return {Promise<boolean>} True when the visitor confirmed.
 */
const askConfirm = ( message ) =>
	window.clanbite?.confirm
		? window.clanbite.confirm( message )
		: Promise.resolve( window.confirm( message ) ); // eslint-disable-line no-alert

( function ( window ) {
	'use strict';

	const { document } = window;

	/**
	 * Create an element. Text is always set as text, never as markup.
	 *
	 * @param {string}      tag      Tag name.
	 * @param {Object}      attrs    Attributes; `text` sets the text.
	 * @param {Array<Node>} children Child nodes.
	 * @return {HTMLElement} The element.
	 */
	const el = ( tag, attrs = {}, children = [] ) => {
		const node = document.createElement( tag );
		Object.entries( attrs ).forEach( ( [ key, value ] ) => {
			if ( key === 'text' ) {
				node.textContent = value;
			} else if (
				value !== false &&
				value !== null &&
				value !== undefined
			) {
				node.setAttribute( key, value === true ? '' : value );
			}
		} );
		children.filter( Boolean ).forEach( ( child ) => node.append( child ) );
		return node;
	};

	const button = ( label, kind = 'ghost', extra = {} ) => {
		const { class: extraClass, ...rest } = extra;
		return el( 'button', {
			type: 'button',
			class: `wp-element-button clanbite-button clanbite-button--${ kind }${
				extraClass ? ` ${ extraClass }` : ''
			}`,
			text: label,
			...rest,
		} );
	};

	const when = ( seconds ) =>
		window.clanbite?.time?.format( seconds, { context: 'messages' } ) ||
		new Date( seconds * 1000 ).toLocaleString( undefined, {
			dateStyle: 'medium',
			timeStyle: 'short',
		} );

	function setUp( root ) {
		const team = Number( root.dataset.teamId );
		const rest = root.dataset.rest;
		const poll = Number( root.dataset.poll ) || 0;
		const isAdmin = root.dataset.isAdmin === '1';
		const hooks = window.wp?.hooks;
		const listPane = root.querySelector( '[data-part="list"]' );
		const threadPane = root.querySelector( '[data-part="thread"]' );
		const state = {
			threads: [],
			blocks: [],
			askOpen: false,
			hasGames: false,
			requests: [],
			blocksOpen: false,
			listSig: '',
			open: Number( root.dataset.open ) || 0,
			thread: null,
			error: '',
			note: '',
			composing: null,
		};
		let timer = null;

		const call = async ( path, method = 'GET', body = null ) => {
			const headers = { 'X-WP-Nonce': root.dataset.nonce };
			let payload;
			if ( body instanceof window.FormData ) {
				payload = body;
			} else if ( body ) {
				headers[ 'Content-Type' ] = 'application/json';
				payload = JSON.stringify( body );
			}
			const response = await window.fetch( rest + path, {
				method,
				credentials: 'same-origin',
				headers,
				body: payload,
			} );
			const json = await response.json().catch( () => ( {} ) );
			if ( ! response.ok ) {
				throw new Error(
					json.message || __( 'Something went wrong.', 'clanbite' )
				);
			}
			return json;
		};

		const attempt = async ( run ) => {
			state.error = '';
			state.note = '';
			try {
				await run();
			} catch ( error ) {
				state.error = error.message;
			}
			draw();
		};

		const loadList = async () => {
			try {
				state.threads = (
					await call( `teams/${ team }/threads` )
				).threads;
				state.blocks = (
					await call( `teams/${ team }/thread-blocks` )
				).blocks;
				const asked = await call( `teams/${ team }/game-requests` );
				state.requests = asked.requests;
				state.hasGames = asked.hasGames;
			} catch ( error ) {
				state.error = error.message;
			}
			// Redrawing a list that has not changed would close the blocked list and take the focus from what was being used.
			const sig = JSON.stringify( [
				state.threads,
				state.blocks,
				state.requests,
				state.open,
			] );
			if ( sig !== state.listSig ) {
				state.listSig = sig;
				drawList();
			}
		};

		const loadThread = async ( id, full = true ) => {
			const after = ! full && state.thread ? state.thread.cursor : 0;
			const data = await call(
				`challenge-threads/${ id }?read=1${ after ? `&after=${ after }` : '' }`
			);
			if ( full || ! state.thread || state.thread.id !== id ) {
				state.thread = data;
			} else if ( data.messages.length ) {
				// Merge: new messages are added, and ones already shown (a delivery state may have changed) are replaced.
				const byId = new Map(
					state.thread.messages.map( ( m ) => [ m.id, m ] )
				);
				data.messages.forEach( ( m ) => byId.set( m.id, m ) );
				state.thread = {
					...data,
					messages: [ ...byId.values() ].sort(
						( a, b ) => a.id - b.id
					),
				};
			}
			return data;
		};

		const openThread = async ( id ) => {
			state.open = id;
			state.composing = null;
			state.error = '';
			try {
				await loadThread( id );
			} catch ( error ) {
				state.error = error.message;
				state.thread = null;
			}
			window.history?.replaceState?.(
				null,
				'',
				new URL( `?thread=${ id }`, window.location.href ).toString()
			);
			draw();
			// Moving to the newest message.
			const log = threadPane.querySelector( '[role="log"]' );
			if ( log ) {
				log.scrollTop = log.scrollHeight;
			}
			loadList();
		};

		/* ---------- list ---------- */

		function drawList() {
			listPane.replaceChildren();
			listPane.append(
				el( 'h3', {
					class: 'clanbite-messages__heading',
					text: __( 'Conversations', 'clanbite' ),
				} )
			);
			if ( ! state.threads.length ) {
				listPane.append(
					el( 'p', {
						class: 'clanbite-messages__empty',
						text: __(
							'No conversations yet. They start when another team challenges yours, or yours challenges another.',
							'clanbite'
						),
					} )
				);
			}
			const list = el( 'ul', { class: 'clanbite-messages__threads' } );
			state.threads.forEach( ( item ) => {
				const open = button( '', 'ghost', {
					class: `clanbite-messages__thread${ item.id === state.open ? ' is-open' : '' }${ item.unread ? ' has-unread' : '' }`,
					'aria-current': item.id === state.open ? 'true' : null,
				} );
				open.replaceChildren(
					item.other.logo
						? el( 'img', {
								src: item.other.logo,
								alt: '',
								width: '40',
								height: '40',
								loading: 'lazy',
							} )
						: el( 'span', {
								class: 'clanbite-messages__logo',
								'aria-hidden': 'true',
							} ),
					el( 'span', { class: 'clanbite-messages__thread-text' }, [
						el( 'strong', { text: item.other.name } ),
						el( 'span', {
							class: 'clanbite-messages__snippet',
							text: item.snippet || statusLabel( item ),
						} ),
					] ),
					item.unread
						? el( 'span', {
								class: 'clanbite-messages__badge',
								text: String( item.unread ),
								'aria-label': sprintf(
									/* translators: %d: number of unread messages. */
									_n(
										'%d unread message',
										'%d unread messages',
										item.unread,
										'clanbite'
									),
									item.unread
								),
							} )
						: null
				);
				open.addEventListener( 'click', () => openThread( item.id ) );
				list.append( el( 'li', {}, [ open ] ) );
			} );
			listPane.append( list );

			if ( state.blocks.length ) {
				const blocks = el(
					'details',
					{ class: 'clanbite-messages__blocks' },
					[
						el( 'summary', {
							text: sprintf(
								/* translators: %d: number of blocked teams or sites. */
								_n(
									'%d blocked',
									'%d blocked',
									state.blocks.length,
									'clanbite'
								),
								state.blocks.length
							),
						} ),
					]
				);
				const ul = el( 'ul' );
				state.blocks.forEach( ( block ) => {
					const lift = button( __( 'Unblock', 'clanbite' ), 'ghost' );
					lift.addEventListener( 'click', () =>
						attempt( async () => {
							const result = await call(
								`teams/${ team }/thread-blocks/${ block.id }`,
								'DELETE'
							);
							/**
							 * Fires after a captain lifted a block on a team or site.
							 *
							 * @param {number} team   Team post ID.
							 * @param {number} block  Block ID.
							 * @param {Object} result The REST route's answer.
							 */
							hooks?.doAction(
								'clanbite.challengeThreads.unblocked',
								team,
								block.id,
								result
							);
							await loadList();
							if ( state.open ) {
								await loadThread( state.open );
							}
						} )
					);
					ul.append(
						el( 'li', {}, [
							el( 'span', {
								text: block.name || block.site,
							} ),
							block.team === 0
								? el( 'em', {
										text: ` (${ __( 'whole site', 'clanbite' ) })`,
									} )
								: null,
							lift,
						] )
					);
				} );
				blocks.addEventListener( 'toggle', () => {
					state.blocksOpen = blocks.open;
				} );
				blocks.append( ul );
				listPane.append( blocks );
			}
			listPane.append( requestPanel() );
		}

		/**
		 * The form where a captain asks the site owner for a game, a game mode or a map.
		 *
		 * @return {HTMLElement} The panel.
		 */
		function requestPanel() {
			const kind = el(
				'select',
				{ id: `clanbite-messages-ask-kind-${ team }` },
				[
					el( 'option', {
						value: 'game',
						text: __( 'A game', 'clanbite' ),
					} ),
					...( state.hasGames
						? [
								el( 'option', {
									value: 'mode',
									text: __( 'A game mode', 'clanbite' ),
								} ),
								el( 'option', {
									value: 'map',
									text: __( 'A map', 'clanbite' ),
								} ),
							]
						: [] ),
				]
			);
			// The game a mode or map is for: found by typing, as there may be thousands.
			let forGame = null;
			const forGameBox = el( 'p', {
				class: 'clanbite-messages__ask-game',
				role: 'status',
			} );
			const forGamePicker = createGamePicker( {
				rest,
				nonce: root.dataset.nonce,
				label: __( 'For which game', 'clanbite' ),
				onPick: ( game ) => {
					forGame = game;
					forGameBox.textContent = game.name;
				},
			} );
			const name = el( 'input', {
				type: 'text',
				id: `clanbite-messages-ask-name-${ team }`,
				maxlength: '80',
				required: true,
			} );
			const note = el( 'textarea', {
				id: `clanbite-messages-ask-note-${ team }`,
				rows: '2',
				maxlength: '300',
			} );
			const gameField = el(
				'div',
				{ class: 'clanbite-messages__field', hidden: true },
				[ forGamePicker, forGameBox ]
			);
			kind.addEventListener( 'change', () => {
				gameField.hidden = kind.value === 'game';
			} );
			const field = ( input, text ) =>
				el( 'p', { class: 'clanbite-messages__field' }, [
					el( 'label', { for: input.id, text } ),
					input,
				] );
			const form = el( 'form', { class: 'clanbite-messages__request' }, [
				field( kind, __( 'Ask the site for', 'clanbite' ) ),
				gameField,
				field( name, __( 'Name', 'clanbite' ) ),
				field( note, __( 'Why (optional)', 'clanbite' ) ),
				button( __( 'Send request', 'clanbite' ), 'primary', {
					type: 'submit',
				} ),
			] );
			form.addEventListener( 'submit', ( event ) => {
				event.preventDefault();
				attempt( async () => {
					const result = await call(
						`teams/${ team }/game-requests`,
						'POST',
						{
							kind: kind.value,
							game:
								kind.value === 'game' || ! forGame
									? 0
									: forGame.id,
							name: name.value,
							note: note.value,
						}
					);
					/**
					 * Fires after a captain asked the site owner for a game, game mode or map.
					 *
					 * @param {number} team   Team post ID.
					 * @param {Object} result The request.
					 */
					hooks?.doAction(
						'clanbite.challengeThreads.gameRequested',
						team,
						result
					);
					state.note = __(
						'Request sent. You will be told when the site owner answers.',
						'clanbite'
					);
					await loadList();
				} );
			} );
			const labels = {
				pending: __( 'waiting', 'clanbite' ),
				approved: __( 'added', 'clanbite' ),
				declined: __( 'declined', 'clanbite' ),
			};
			const panel = el(
				'details',
				{ class: 'clanbite-messages__ask', open: state.askOpen },
				[
					el( 'summary', {
						text: __( 'Ask for a game, mode or map', 'clanbite' ),
					} ),
					state.note
						? el( 'p', { role: 'status', text: state.note } )
						: null,
					form,
					state.requests.length
						? el(
								'ul',
								{ class: 'clanbite-messages__requests' },
								state.requests.slice( 0, 8 ).map( ( r ) =>
									el( 'li', {
										text: `${ r.name }: ${ labels[ r.status ] || r.status }`,
									} )
								)
							)
						: null,
				]
			);
			panel.addEventListener( 'toggle', () => {
				state.askOpen = panel.open;
			} );
			return panel;
		}

		const statusLabel = ( item ) =>
			( {
				pending: __( 'Challenge waiting for an answer', 'clanbite' ),
				accepted: __( 'Challenge accepted', 'clanbite' ),
				declined: __( 'Challenge declined', 'clanbite' ),
				closed: __( 'Closed', 'clanbite' ),
			} )[ item.status ] || '';

		/* ---------- one conversation ---------- */

		const hostText = ( host ) =>
			( {
				home: __( 'Your team hosts', 'clanbite' ),
				away: __( 'The other team hosts', 'clanbite' ),
				neutral: __( 'A neutral server', 'clanbite' ),
			} )[ host ] || '';

		function header( data ) {
			const bits = [];
			if ( data.agreed.host ) {
				bits.push( el( 'li', { text: hostText( data.agreed.host ) } ) );
			}
			if ( data.agreed.time ) {
				bits.push(
					el( 'li', {
						text: sprintf(
							/* translators: %s: date and time. */
							__( 'Kick-off %s', 'clanbite' ),
							when( data.agreed.time )
						),
					} )
				);
			}
			[
				[ 'game', __( 'Game', 'clanbite' ) ],
				[ 'mode', __( 'Game mode', 'clanbite' ) ],
				[ 'map', __( 'Map', 'clanbite' ) ],
			].forEach( ( [ key, label ] ) => {
				if ( data.agreed[ key ] ) {
					bits.push(
						el( 'li', {
							text: `${ label }: ${ data.agreed[ key ] }`,
						} )
					);
				}
			} );
			Object.entries( data.agreed.custom || {} ).forEach(
				( [ label, value ] ) =>
					bits.push( el( 'li', { text: `${ label }: ${ value }` } ) )
			);
			return el( 'header', { class: 'clanbite-messages__header' }, [
				el( 'h3', {}, [
					data.other.url
						? el( 'a', {
								href: data.other.url,
								text: data.other.name,
							} )
						: document.createTextNode( data.other.name ),
				] ),
				el( 'p', {
					class: 'clanbite-messages__meta',
					text: [ data.other.site, statusLabel( data ) ]
						.filter( Boolean )
						.join( ' · ' ),
				} ),
				data.matchUrl
					? el( 'p', {}, [
							el( 'a', {
								href: data.matchUrl,
								text: __( 'Open the match', 'clanbite' ),
							} ),
						] )
					: null,
				bits.length
					? el(
							'ul',
							{
								class: 'clanbite-messages__agreed',
								'aria-label': __( 'Agreed', 'clanbite' ),
							},
							bits
						)
					: null,
			] );
		}

		function banners( data ) {
			const out = [];
			if ( data.muted ) {
				out.push(
					el( 'p', {
						class: 'clanbite-messages__banner',
						text: __(
							'This conversation is closed because of a block. Lift the block from the list to write again.',
							'clanbite'
						),
					} )
				);
			}
			if ( data.remote && ! data.confirmed ) {
				const confirm = button(
					__( 'Yes, that was us', 'clanbite' ),
					'primary'
				);
				confirm.addEventListener( 'click', () =>
					attempt( async () => {
						state.thread = await call(
							`challenge-threads/${ data.id }/confirm`,
							'POST'
						);
						/**
						 * Fires after a captain confirmed their team sent a challenge it was named in.
						 *
						 * @param {number} team   Team post ID.
						 * @param {number} thread Conversation ID.
						 */
						hooks?.doAction(
							'clanbite.challengeThreads.confirmed',
							team,
							data.id
						);
						await loadList();
					} )
				);
				const deny = button(
					__( 'Not us: block them', 'clanbite' ),
					'danger'
				);
				deny.addEventListener( 'click', () =>
					blockThread( data, 'team' )
				);
				out.push(
					el(
						'div',
						{ class: 'clanbite-messages__banner', role: 'status' },
						[
							el( 'p', {
								text: sprintf(
									/* translators: %s: team name. */
									__(
										'%s says your team challenged them. Anyone can name any team, so check before you reply.',
										'clanbite'
									),
									data.other.name
								),
							} ),
							confirm,
							deny,
						]
					)
				);
			}
			if ( data.canDecide ) {
				const reason = el( 'textarea', {
					id: `clanbite-messages-reason-${ data.id }`,
					rows: '2',
					maxlength: '1000',
				} );
				const accept = button(
					__( 'Accept the challenge', 'clanbite' ),
					'primary'
				);
				const decline = button( __( 'Decline', 'clanbite' ), 'danger' );
				const answer = ( choice ) =>
					attempt( async () => {
						state.thread = await call(
							`challenge-threads/${ data.id }/outcome`,
							'POST',
							{
								answer: choice,
								reason: reason.value,
							}
						);
						/**
						 * Fires after a captain accepted or declined a challenge from the conversation.
						 *
						 * @param {number} team   Team post ID.
						 * @param {number} thread Conversation ID.
						 * @param {string} answer `accept` or `decline`.
						 * @param {Object} result The conversation after the answer.
						 */
						hooks?.doAction(
							'clanbite.challengeThreads.outcomeGiven',
							team,
							data.id,
							choice,
							state.thread
						);
						await loadList();
					} );
				accept.addEventListener( 'click', () => answer( 'accept' ) );
				decline.addEventListener( 'click', () => answer( 'decline' ) );
				out.push(
					el( 'div', { class: 'clanbite-messages__banner' }, [
						el( 'label', {
							for: `clanbite-messages-reason-${ data.id }`,
							text: __(
								'A note to go with your answer (optional)',
								'clanbite'
							),
						} ),
						reason,
						accept,
						decline,
					] )
				);
			}
			return out;
		}

		const proposalText = ( data, mine ) => {
			if ( data.type === 'host' ) {
				const wording = {
					proposer: mine
						? __( 'Proposes that we host', 'clanbite' )
						: __( 'Proposes that they host', 'clanbite' ),
					other: mine
						? __( 'Proposes that they host', 'clanbite' )
						: __( 'Proposes that you host', 'clanbite' ),
					neutral: __( 'Proposes a neutral server', 'clanbite' ),
				};
				return wording[ data.value ];
			}
			if ( data.type === 'time' ) {
				return sprintf(
					/* translators: %s: date and time. */
					__( 'Proposes %s', 'clanbite' ),
					when(
						Date.parse( data.value.replace( ' ', 'T' ) + 'Z' ) /
							1000
					)
				);
			}
			if ( [ 'game', 'mode', 'map' ].includes( data.type ) ) {
				return sprintf(
					/* translators: 1: Game, Game mode or Map, 2: its name. */
					__( 'Proposes %1$s: %2$s', 'clanbite' ),
					{
						game: __( 'the game', 'clanbite' ),
						mode: __( 'the game mode', 'clanbite' ),
						map: __( 'the map', 'clanbite' ),
					}[ data.type ],
					data.value
				);
			}
			return `${ data.label }: ${ data.value }`;
		};

		function messageNode( m, data ) {
			const row = el( 'li', {
				class: `clanbite-messages__message is-${ m.kind }${ m.mine ? ' is-mine' : '' }`,
			} );
			const who =
				m.kind === 'outcome' || m.kind === 'open' ? '' : m.author;
			row.append(
				el( 'span', { class: 'clanbite-messages__who' }, [
					who ? el( 'strong', { text: who } ) : null,
					el( 'time', {
						datetime: new Date( m.time * 1000 ).toISOString(),
						text: ` ${ when( m.time ) }`,
					} ),
				] )
			);
			if ( m.kind === 'open' ) {
				row.append(
					el( 'p', {
						class: 'clanbite-messages__system',
						text: sprintf(
							/* translators: %s: name of the person who sent the challenge. */
							__( 'Challenge sent by %s', 'clanbite' ),
							m.author || __( 'the challenger', 'clanbite' )
						),
					} )
				);
				if ( m.data.proposed_at ) {
					row.append(
						el( 'p', {
							class: 'clanbite-messages__system',
							text: sprintf(
								/* translators: %s: date and time. */
								__( 'Suggested time: %s', 'clanbite' ),
								when(
									Date.parse(
										m.data.proposed_at.replace( ' ', 'T' ) +
											'Z'
									) / 1000
								)
							),
						} )
					);
				}
			}
			if ( m.kind === 'proposal' ) {
				const card = el(
					'div',
					{ class: `clanbite-messages__proposal is-${ m.state }` },
					[
						el( 'strong', {
							text: proposalText( m.data, m.mine ),
						} ),
						el( 'span', {
							class: 'clanbite-messages__state',
							text: {
								open: __( 'Waiting for an answer', 'clanbite' ),
								accepted: __( 'Agreed', 'clanbite' ),
								declined: __( 'Declined', 'clanbite' ),
								withdrawn: __( 'Withdrawn', 'clanbite' ),
							}[ m.state ],
						} ),
					]
				);
				if ( m.state === 'open' && data.canWrite ) {
					const answers = m.mine
						? [
								[
									'withdraw',
									__( 'Withdraw', 'clanbite' ),
									'ghost',
								],
							]
						: [
								[
									'accept',
									__( 'Accept', 'clanbite' ),
									'primary',
								],
								[
									'decline',
									__( 'Decline', 'clanbite' ),
									'ghost',
								],
							];
					answers.forEach( ( [ answer, label, kind ] ) => {
						const b = button( label, kind );
						b.addEventListener( 'click', () =>
							send( data, 'response', '', { to: m.uid, answer } )
						);
						card.append( b );
					} );
				}
				row.append( card );
			}
			if ( m.kind === 'response' ) {
				row.append(
					el( 'p', {
						class: 'clanbite-messages__system',
						text: {
							accept: __( 'accepted a proposal', 'clanbite' ),
							decline: __( 'declined a proposal', 'clanbite' ),
							withdraw: __( 'withdrew a proposal', 'clanbite' ),
						}[ m.data.answer ],
					} )
				);
			}
			if ( m.body ) {
				row.append(
					el( 'p', {
						class: 'clanbite-messages__body',
						text: m.body,
					} )
				);
			}
			if ( m.files.length ) {
				row.append(
					el(
						'ul',
						{ class: 'clanbite-messages__pictures' },
						m.files.map( ( f ) =>
							el( 'li', {}, [
								el(
									'a',
									{
										href: f.url,
										target: '_blank',
										rel: 'noopener noreferrer',
									},
									[
										el( 'img', {
											src: f.url,
											alt: f.name,
											loading: 'lazy',
											width: '160',
											height: '120',
										} ),
									]
								),
							] )
						)
					)
				);
			}
			if ( m.mine && m.delivery && m.delivery !== 'sent' ) {
				const status = el( 'span', {
					class: `clanbite-messages__delivery is-${ m.delivery }`,
					text:
						m.delivery === 'failed'
							? __( 'Not delivered.', 'clanbite' )
							: __( 'Sending…', 'clanbite' ),
				} );
				row.append( status );
				if ( m.delivery === 'failed' ) {
					const retry = button(
						__( 'Send again', 'clanbite' ),
						'ghost'
					);
					retry.addEventListener( 'click', () =>
						attempt( async () => {
							await call(
								`challenge-threads/${ data.id }/messages/${ m.id }/retry`,
								'POST'
							);
							await loadThread( data.id );
						} )
					);
					row.append( retry );
				}
			}
			return row;
		}

		async function send( data, kind, body, extra = {}, files = [] ) {
			await attempt( async () => {
				let payload = { kind, body, data: extra };
				if ( files.length ) {
					payload = new window.FormData();
					payload.append( 'kind', kind );
					payload.append( 'body', body );
					payload.append( 'data', JSON.stringify( extra ) );
					files.forEach( ( file ) =>
						payload.append( 'files[]', file )
					);
				}
				const result = await call(
					`challenge-threads/${ data.id }/messages`,
					'POST',
					payload
				);
				/**
				 * Fires after a captain wrote a message, proposal or answer in a challenge conversation.
				 *
				 * @param {number} team   Team post ID.
				 * @param {number} thread Conversation ID.
				 * @param {string} kind   `text`, `proposal` or `response`.
				 * @param {Object} result The conversation, with the new message last.
				 */
				hooks?.doAction(
					'clanbite.challengeThreads.messageSent',
					team,
					data.id,
					kind,
					result
				);
				state.composing = null;
				await loadThread( data.id );
			} );
			const log = threadPane.querySelector( '[role="log"]' );
			if ( log ) {
				log.scrollTop = log.scrollHeight;
			}
		}

		async function blockThread( data, scope ) {
			const ok = await askConfirm(
				scope === 'site'
					? __(
							'Block this whole site for every team on yours? Nothing from it will reach you.',
							'clanbite'
						)
					: sprintf(
							/* translators: %s: team name. */
							__(
								'Block %s? They will not be able to challenge or write to your team.',
								'clanbite'
							),
							data.other.name
						)
			);
			if ( ! ok ) {
				return;
			}
			attempt( async () => {
				state.thread = await call(
					`challenge-threads/${ data.id }/block`,
					'POST',
					{ scope }
				);
				/**
				 * Fires after a captain blocked a team (or an administrator a whole site) from a conversation.
				 *
				 * @param {number} team   Team post ID.
				 * @param {number} thread Conversation ID.
				 * @param {string} scope  `team` or `site`.
				 */
				hooks?.doAction(
					'clanbite.challengeThreads.blocked',
					team,
					data.id,
					scope
				);
				await loadList();
			} );
		}

		function reasonForm( data ) {
			const note = el( 'textarea', {
				id: `clanbite-messages-reason-note-${ data.id }`,
				rows: '3',
				maxlength: '2000',
			} );
			const form = el( 'form', { class: 'clanbite-messages__composer' }, [
				el( 'p', {
					text: __(
						'You declined this challenge. You can add one note to say why. It is optional.',
						'clanbite'
					),
				} ),
				el( 'label', {
					for: note.id,
					text: __( 'Reason', 'clanbite' ),
				} ),
				note,
				button( __( 'Send the reason', 'clanbite' ), 'primary', {
					type: 'submit',
				} ),
			] );
			form.addEventListener( 'submit', ( event ) => {
				event.preventDefault();
				send( data, 'text', note.value );
			} );
			return form;
		}

		function composer( data ) {
			if ( ! data.canWrite && data.canReason ) {
				return reasonForm( data );
			}
			if ( ! data.canWrite ) {
				return el( 'p', {
					class: 'clanbite-messages__banner',
					text:
						data.status === 'declined'
							? __(
									'This challenge was declined, so the conversation is closed.',
									'clanbite'
								)
							: '',
				} );
			}
			const text = el( 'textarea', {
				id: `clanbite-messages-text-${ data.id }`,
				rows: '3',
				maxlength: '2000',
			} );
			const files = el( 'input', {
				type: 'file',
				id: `clanbite-messages-files-${ data.id }`,
				accept: 'image/png,image/jpeg,image/webp',
				multiple: true,
			} );
			const submit = button( __( 'Send', 'clanbite' ), 'primary', {
				type: 'submit',
			} );
			const form = el( 'form', { class: 'clanbite-messages__composer' }, [
				el( 'label', {
					for: `clanbite-messages-text-${ data.id }`,
					text: __( 'Message', 'clanbite' ),
				} ),
				text,
				el( 'label', {
					for: `clanbite-messages-files-${ data.id }`,
					text: __( 'Pictures (up to three)', 'clanbite' ),
				} ),
				files,
				submit,
			] );
			form.addEventListener( 'submit', ( event ) => {
				event.preventDefault();
				send(
					data,
					'text',
					text.value,
					{},
					[ ...files.files ].slice( 0, 3 )
				);
			} );

			const proposeOpen = state.composing === 'propose';
			const toggle = button(
				proposeOpen
					? __( 'Cancel the proposal', 'clanbite' )
					: __( 'Propose…', 'clanbite' ),
				'ghost'
			);
			toggle.addEventListener( 'click', () => {
				state.composing = proposeOpen ? null : 'propose';
				draw();
			} );
			const parts = [ form, toggle ];
			if ( proposeOpen ) {
				parts.push( proposalForm( data ) );
			}
			return el( 'div', { class: 'clanbite-messages__compose' }, parts );
		}

		function proposalForm( data ) {
			const type = el(
				'select',
				{ id: `clanbite-messages-type-${ data.id }` },
				[
					el( 'option', {
						value: 'host',
						text: __( 'Who hosts', 'clanbite' ),
					} ),
					el( 'option', {
						value: 'time',
						text: __( 'A time', 'clanbite' ),
					} ),
					...( data.hasGames
						? [
								el( 'option', {
									value: 'game',
									text: __( 'A game', 'clanbite' ),
								} ),
								el( 'option', {
									value: 'mode',
									text: __( 'A game mode', 'clanbite' ),
								} ),
								el( 'option', {
									value: 'map',
									text: __( 'A map', 'clanbite' ),
								} ),
							]
						: [] ),
					el( 'option', {
						value: 'custom',
						text: __(
							'Something else (server, rules…)',
							'clanbite'
						),
					} ),
				]
			);
			// A game is found by typing its name; a mode or map comes from the match's game, when it has one.
			let chosenGame = null;
			const chosenText = el( 'p', {
				class: 'clanbite-messages__chosen',
				role: 'status',
			} );
			const gamePicker = createGamePicker( {
				rest,
				nonce: root.dataset.nonce,
				label: __( 'Game', 'clanbite' ),
				onPick: ( game ) => {
					chosenGame = game;
					chosenText.textContent = game.name;
				},
			} );
			const pick = el( 'select', {
				id: `clanbite-messages-pick-${ data.id }`,
			} );
			const pickText = el( 'input', {
				type: 'text',
				maxlength: '80',
				id: `clanbite-messages-picktext-${ data.id }`,
			} );
			const fillPick = () => {
				pick.replaceChildren();
				const list =
					type.value === 'mode'
						? data.matchGame?.modes
						: data.matchGame?.maps;
				( list || [] ).forEach( ( name ) =>
					pick.append( el( 'option', { value: name, text: name } ) )
				);
				return ( list || [] ).length > 0;
			};
			const fields = el( 'div', { class: 'clanbite-messages__fields' } );
			const host = el(
				'select',
				{ id: `clanbite-messages-host-${ data.id }` },
				[
					el( 'option', {
						value: 'proposer',
						text: __( 'We host', 'clanbite' ),
					} ),
					el( 'option', {
						value: 'other',
						text: __( 'You host', 'clanbite' ),
					} ),
					el( 'option', {
						value: 'neutral',
						text: __( 'A neutral server', 'clanbite' ),
					} ),
				]
			);
			const time = el( 'input', {
				type: 'datetime-local',
				id: `clanbite-messages-time-${ data.id }`,
			} );
			const label = el( 'input', {
				type: 'text',
				maxlength: '60',
				id: `clanbite-messages-label-${ data.id }`,
			} );
			const value = el( 'input', {
				type: 'text',
				maxlength: '200',
				id: `clanbite-messages-value-${ data.id }`,
			} );
			const note = el( 'textarea', {
				rows: '2',
				maxlength: '2000',
				id: `clanbite-messages-note-${ data.id }`,
			} );
			const field = ( id, text, input ) =>
				el( 'p', { class: 'clanbite-messages__field' }, [
					el( 'label', { for: id, text } ),
					input,
				] );
			const show = () => {
				let shown;
				if ( type.value === 'host' ) {
					shown = [
						field( host.id, __( 'Host', 'clanbite' ), host ),
					];
				} else if ( type.value === 'time' ) {
					shown = [
						field(
							time.id,
							__( 'Kick-off (your time)', 'clanbite' ),
							time
						),
					];
				} else if ( type.value === 'game' ) {
					shown = [ gamePicker, chosenText ];
				} else if ( [ 'mode', 'map' ].includes( type.value ) ) {
					const kindLabel =
						type.value === 'mode'
							? __( 'Game mode', 'clanbite' )
							: __( 'Map', 'clanbite' );
					shown = [
						fillPick()
							? field( pick.id, kindLabel, pick )
							: field( pickText.id, kindLabel, pickText ),
					];
				} else {
					shown = [
						field(
							label.id,
							__(
								'What is it? (for example Server)',
								'clanbite'
							),
							label
						),
						field(
							value.id,
							__( 'What do you suggest?', 'clanbite' ),
							value
						),
					];
				}
				fields.replaceChildren( ...shown );
			};
			type.addEventListener( 'change', show );
			show();
			const submit = button(
				__( 'Send proposal', 'clanbite' ),
				'primary',
				{ type: 'submit' }
			);
			const form = el(
				'form',
				{ class: 'clanbite-messages__proposal-form' },
				[
					field( type.id, __( 'Propose', 'clanbite' ), type ),
					fields,
					field(
						note.id,
						__( 'A note (optional)', 'clanbite' ),
						note
					),
					submit,
				]
			);
			form.addEventListener( 'submit', ( event ) => {
				event.preventDefault();
				let extra;
				if ( type.value === 'host' ) {
					extra = { type: 'host', value: host.value };
				} else if ( [ 'game', 'mode', 'map' ].includes( type.value ) ) {
					extra = {
						type: type.value,
						value:
							type.value === 'game'
								? chosenGame?.name || ''
								: pick.value || pickText.value,
					};
				} else if ( type.value === 'time' ) {
					const picked = new Date( time.value );
					extra = {
						type: 'time',
						value: Number.isNaN( picked.getTime() )
							? ''
							: picked
									.toISOString()
									.slice( 0, 19 )
									.replace( 'T', ' ' ),
					};
				} else {
					extra = {
						type: 'custom',
						label: label.value,
						value: value.value,
					};
				}
				send( data, 'proposal', note.value, extra );
			} );
			return form;
		}

		function drawThread() {
			threadPane.replaceChildren();
			const data = state.thread;
			if ( ! data ) {
				threadPane.append(
					el( 'p', {
						class: 'clanbite-messages__empty',
						text:
							state.error ||
							__( 'Choose a conversation.', 'clanbite' ),
					} )
				);
				return;
			}
			if ( state.error ) {
				threadPane.append(
					el( 'p', {
						class: 'clanbite-messages__error',
						role: 'alert',
						text: state.error,
					} )
				);
			}
			threadPane.append( header( data ), ...banners( data ) );
			const log = el(
				'div',
				{
					class: 'clanbite-messages__log',
					role: 'log',
					'aria-live': 'polite',
					'aria-label': __( 'Messages', 'clanbite' ),
					tabindex: '0',
				},
				[
					el(
						'ol',
						{ class: 'clanbite-messages__messages' },
						data.messages.map( ( m ) => messageNode( m, data ) )
					),
				]
			);
			threadPane.append( log, composer( data ) );
			const tools = el( 'div', { class: 'clanbite-messages__tools' } );
			const block = button(
				__( 'Block this team', 'clanbite' ),
				'danger'
			);
			block.addEventListener( 'click', () =>
				blockThread( data, 'team' )
			);
			tools.append( block );
			if ( data.canBlockSite && isAdmin ) {
				const site = button(
					__( 'Block this whole site', 'clanbite' ),
					'danger'
				);
				site.addEventListener( 'click', () =>
					blockThread( data, 'site' )
				);
				tools.append( site );
			}
			const remove = button(
				__( 'Delete my copy', 'clanbite' ),
				'ghost'
			);
			remove.addEventListener( 'click', async () => {
				if (
					! ( await askConfirm(
						__(
							'Delete this conversation from your side? The other team keeps theirs.',
							'clanbite'
						)
					) )
				) {
					return;
				}
				attempt( async () => {
					const result = await call(
						`challenge-threads/${ data.id }`,
						'DELETE'
					);
					/**
					 * Fires after a captain deleted their team's copy of a conversation.
					 *
					 * @param {number} team   Team post ID.
					 * @param {number} thread Conversation ID.
					 * @param {Object} result The REST route's answer.
					 */
					hooks?.doAction(
						'clanbite.challengeThreads.deleted',
						team,
						data.id,
						result
					);
					state.thread = null;
					state.open = 0;
					await loadList();
				} );
			} );
			tools.append( remove );
			threadPane.append( tools );
		}

		function draw() {
			// Keep what is being typed when the page redraws for a new message.
			const typed = {};
			threadPane
				.querySelectorAll( 'textarea, input[type="text"], select' )
				.forEach( ( node ) => {
					if ( node.id ) {
						typed[ node.id ] = node.value;
					}
				} );
			const focus = threadPane.ownerDocument.activeElement?.id;
			drawThread();
			Object.entries( typed ).forEach( ( [ id, value ] ) => {
				const node = threadPane.querySelector(
					`#${ window.CSS.escape( id ) }`
				);
				if ( node && ! node.value ) {
					node.value = value;
				}
			} );
			if ( focus ) {
				threadPane
					.querySelector( `#${ window.CSS.escape( focus ) }` )
					?.focus?.();
			}
		}

		let lastTick = 0;
		const tick = async () => {
			if ( document.hidden ) {
				return;
			}
			lastTick = Date.now();
			try {
				if ( state.open && state.thread ) {
					const before = state.thread.messages.length;
					const data = await loadThread( state.open, false );
					if (
						data.messages.length ||
						state.thread.messages.length !== before
					) {
						const log = threadPane.querySelector( '[role="log"]' );
						const atEnd = log
							? log.scrollHeight -
									log.scrollTop -
									log.clientHeight <
								40
							: true;
						draw();
						const next = threadPane.querySelector( '[role="log"]' );
						if ( next && atEnd ) {
							next.scrollTop = next.scrollHeight;
						}
					}
				}
				await loadList();
			} catch {
				// A missed check is not worth showing; the next one tries again.
			}
		};

		( async () => {
			await loadList();
			if ( state.open ) {
				await openThread( state.open );
			} else {
				drawThread();
			}
			// Instant: a signal on the captain's own channel (Clanbite realtime) reloads at once. While that connection is up the timer
			// below is only a safety net, so it checks once a minute instead.
			// "Sam is typing…" above the message box of the open conversation.
			window.clanbite?.typing?.bind( {
				root,
				fields: '[id^="clanbite-messages-text-"]',
				channel: () =>
					state.open ? `clanbite.thread.${ state.open }` : null,
				status: () => {
					const compose = threadPane.querySelector(
						'.clanbite-messages__compose'
					);
					if ( ! compose ) {
						return null;
					}
					let note = threadPane.querySelector(
						'.clanbite-messages__typing'
					);
					if ( ! note ) {
						note = document.createElement( 'p' );
						note.className = 'clanbite-messages__typing';
						compose.before( note );
					}
					return note;
				},
			} );
			const realtime = window.clanbite?.realtime;
			const userChannel = window.clanbiteRealtime?.userChannel;
			if ( realtime && userChannel ) {
				realtime.on( userChannel, 'thread', tick );
				realtime.onStatus( ( status ) => {
					if ( status === 'connected' ) {
						tick();
					}
				} );
			}
			if ( poll > 0 ) {
				timer = window.setInterval( () => {
					if (
						! window.clanbite?.realtime?.connected ||
						Date.now() - lastTick > 60000
					) {
						tick();
					}
				}, poll * 1000 );
				window.addEventListener( 'pagehide', () =>
					window.clearInterval( timer )
				);
			}
		} )();
	}

	document
		.querySelectorAll( '.clanbite-messages[data-team-id]' )
		.forEach( setUp );
} )( window );
