/**
 * The Team reporting servers block: a team's managers add, change, remove and re-key the servers or bots that report their matches.
 *
 * The routes check again that the person manages the team and that each server belongs to it.
 */
import { __, sprintf } from '@wordpress/i18n';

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
	 * Create an element.
	 *
	 * @param {string} tag      Tag name.
	 * @param {Object} attrs    Attributes and `text`.
	 * @param {Node[]} children Child nodes.
	 * @return {HTMLElement} The element.
	 */
	const el = ( tag, attrs = {}, children = [] ) => {
		const node = document.createElement( tag );
		Object.entries( attrs ).forEach( ( [ key, value ] ) => {
			if ( key === 'text' ) {
				node.textContent = value;
			} else if ( value !== false && value !== null ) {
				node.setAttribute( key, value === true ? '' : value );
			}
		} );
		children.forEach( ( child ) => node.append( child ) );
		return node;
	};

	/**
	 * Ask a route and read its answer.
	 *
	 * @param {string} endpoint Route address.
	 * @param {string} nonce    REST nonce.
	 * @param {string} path     Text added to the address.
	 * @param {string} method   HTTP method.
	 * @param {Object} payload  JSON body.
	 * @return {Promise<Object>} The answer.
	 */
	const request = async ( endpoint, nonce, path, method, payload ) => {
		const response = await window.fetch( endpoint + path, {
			method,
			credentials: 'same-origin',
			headers: {
				'X-WP-Nonce': nonce,
				'Content-Type': 'application/json',
			},
			body: payload ? JSON.stringify( payload ) : undefined,
		} );
		const json = await response.json().catch( () => ( {} ) );
		if ( ! response.ok ) {
			throw new Error(
				json.message || __( 'Something went wrong.', 'clanbite' )
			);
		}
		return json;
	};

	function setUp( block ) {
		const body = block.querySelector( '[data-part="body"]' );
		if ( ! body ) {
			return;
		}
		const team = Number( block.dataset.teamId );
		const endpoint = block.dataset.endpoint;
		const limit = Number( block.dataset.limit ) || 3;
		const hooks = window.wp?.hooks;
		let data = { sources: [], adapters: {} };
		// A secret is only ever shown once, right after it is made.
		let secret = null;
		let message = '';
		let failed = false;

		const call = ( path, method, payload ) =>
			request( endpoint, block.dataset.nonce, path, method, payload );

		const load = async () => {
			try {
				data = await call( '', 'GET' );
			} catch ( error ) {
				message = error.message;
				failed = true;
			}
			draw();
		};

		const act = async ( run ) => {
			message = '';
			failed = false;
			try {
				await run();
			} catch ( error ) {
				message = error.message;
				failed = true;
			}
			await load();
		};

		const secretBox = () =>
			el(
				'div',
				{ class: 'clanbite-team-servers__secret', role: 'status' },
				[
					el( 'p', {
						text: __(
							'Copy this secret now. It is shown only once.',
							'clanbite'
						),
					} ),
					el( 'code', { text: secret } ),
					el( 'button', {
						type: 'button',
						class: 'wp-element-button clanbite-button clanbite-button--ghost',
						text: __( 'Done', 'clanbite' ),
					} ),
				]
			);

		const row = ( source ) => {
			const seen = source.last_seen
				? window.clanbite?.time?.format( source.last_seen, {
						context: 'match',
					} ) || new Date( source.last_seen * 1000 ).toLocaleString()
				: __( 'never', 'clanbite' );
			const toggle = el( 'button', {
				type: 'button',
				class: 'wp-element-button clanbite-button clanbite-button--ghost',
				text: source.enabled
					? __( 'Turn off', 'clanbite' )
					: __( 'Turn on', 'clanbite' ),
			} );
			toggle.addEventListener( 'click', () =>
				act( async () => {
					const result = await call( '/' + source.id, 'POST', {
						enabled: ! source.enabled,
					} );
					/**
					 * Fires after a team manager turned a team reporting server on or off.
					 *
					 * @param {number} team   Team post ID.
					 * @param {Object} result The server as the REST route returned it (no secret).
					 */
					hooks?.doAction(
						'clanbite.matches.teamReportSourceUpdated',
						team,
						result
					);
				} )
			);
			const rotate = el( 'button', {
				type: 'button',
				class: 'wp-element-button clanbite-button clanbite-button--ghost',
				text: __( 'New secret', 'clanbite' ),
			} );
			rotate.addEventListener( 'click', () =>
				act( async () => {
					const result = await call(
						'/' + source.id + '/secret',
						'POST'
					);
					secret = result.secret;
					/**
					 * Fires after a team manager gave a reporting server a new secret.
					 *
					 * @param {number} team   Team post ID.
					 * @param {number} source Reporting server ID.
					 */
					hooks?.doAction(
						'clanbite.matches.teamReportSourceSecretRotated',
						team,
						source.id
					);
				} )
			);
			const remove = el( 'button', {
				type: 'button',
				class: 'wp-element-button clanbite-button clanbite-button--danger',
				text: __( 'Remove', 'clanbite' ),
			} );
			remove.addEventListener( 'click', async () => {
				if (
					! ( await askConfirm(
						sprintf(
							/* translators: %s: server name. */
							__(
								'Remove “%s”? It stops reporting at once.',
								'clanbite'
							),
							source.name
						)
					) )
				) {
					return;
				}
				act( async () => {
					const result = await call( '/' + source.id, 'DELETE' );
					/**
					 * Fires after a team manager removed a reporting server.
					 *
					 * @param {number} team   Team post ID.
					 * @param {number} source Reporting server ID.
					 * @param {Object} result The REST route's answer.
					 */
					hooks?.doAction(
						'clanbite.matches.teamReportSourceDeleted',
						team,
						source.id,
						result
					);
				} );
			} );
			return el( 'li', { class: 'clanbite-team-servers__item' }, [
				el( 'strong', { text: source.name } ),
				el( 'span', {
					class: 'clanbite-team-servers__meta',
					text:
						( data.adapters[ source.adapter ] || source.adapter ) +
						' · ' +
						( source.enabled
							? __( 'on', 'clanbite' )
							: __( 'off', 'clanbite' ) ) +
						' · ' +
						sprintf(
							/* translators: %s: date and time. */
							__( 'last heard %s', 'clanbite' ),
							seen
						),
				} ),
				el( 'code', {
					class: 'clanbite-team-servers__url',
					text: source.url,
				} ),
				el( 'span', { class: 'clanbite-team-servers__actions' }, [
					toggle,
					rotate,
					remove,
				] ),
			] );
		};

		const form = () => {
			const name = el( 'input', {
				type: 'text',
				id: 'clanbite-team-server-name-' + team,
				maxlength: '80',
				required: true,
			} );
			const adapter = el(
				'select',
				{ id: 'clanbite-team-server-format-' + team },
				Object.entries( data.adapters ).map( ( [ slug, label ] ) =>
					el( 'option', { value: slug, text: label } )
				)
			);
			const auth = el(
				'select',
				{ id: 'clanbite-team-server-auth-' + team },
				[
					el( 'option', {
						value: 'signature',
						text: __( 'Signed requests (safest)', 'clanbite' ),
					} ),
					el( 'option', {
						value: 'token',
						text: __( 'A fixed secret in a header', 'clanbite' ),
					} ),
				]
			);
			const submit = el( 'button', {
				type: 'submit',
				class: 'wp-element-button clanbite-button clanbite-button--primary',
				text: __( 'Add server', 'clanbite' ),
			} );
			const field = ( id, label, input ) =>
				el( 'p', { class: 'clanbite-team-servers__field' }, [
					el( 'label', { for: id, text: label } ),
					input,
				] );
			const node = el( 'form', { class: 'clanbite-team-servers__form' }, [
				field(
					'clanbite-team-server-name-' + team,
					__( 'Name', 'clanbite' ),
					name
				),
				field(
					'clanbite-team-server-format-' + team,
					__( 'Format', 'clanbite' ),
					adapter
				),
				field(
					'clanbite-team-server-auth-' + team,
					__( 'How it proves who it is', 'clanbite' ),
					auth
				),
				submit,
			] );
			node.addEventListener( 'submit', ( event ) => {
				event.preventDefault();
				act( async () => {
					const result = await call( '', 'POST', {
						name: name.value,
						adapter: adapter.value,
						auth: auth.value,
					} );
					secret = result.secret;
					/**
					 * Fires after a team manager added a reporting server.
					 *
					 * @param {number} team   Team post ID.
					 * @param {Object} source The new server (no secret; the secret is shown once to the manager).
					 */
					hooks?.doAction(
						'clanbite.matches.teamReportSourceCreated',
						team,
						result.source
					);
				} );
			} );
			return node;
		};

		function draw() {
			body.replaceChildren();
			if ( message ) {
				body.append(
					el( 'p', {
						class:
							'clanbite-team-servers__message' +
							( failed ? ' is-error' : '' ),
						role: failed ? 'alert' : 'status',
						text: message,
					} )
				);
			}
			if ( secret ) {
				const box = secretBox();
				box.querySelector( 'button' ).addEventListener( 'click', () => {
					secret = null;
					draw();
				} );
				body.append( box );
			}
			if ( data.sources.length ) {
				body.append(
					el(
						'ul',
						{ class: 'clanbite-team-servers__list' },
						data.sources.map( row )
					)
				);
			} else if ( ! failed ) {
				body.append(
					el( 'p', {
						text: __( 'No servers yet.', 'clanbite' ),
					} )
				);
			}
			if ( data.sources.length < limit && ! failed ) {
				body.append( form() );
			}
		}

		load();
	}

	function setUpPush( block ) {
		const body = block.querySelector( '[data-part="push"]' );
		if ( ! body ) {
			return;
		}
		const team = Number( block.dataset.teamId );
		const endpoint = block.dataset.pushEndpoint;
		const limit = Number( block.dataset.pushLimit ) || 3;
		const hooks = window.wp?.hooks;
		let subscribers = [];
		let secret = null;
		let message = '';
		let failed = false;
		const call = ( path, method, payload ) =>
			request( endpoint, block.dataset.nonce, path, method, payload );
		const load = async () => {
			try {
				subscribers = ( await call( '', 'GET' ) ).subscribers;
			} catch ( error ) {
				message = error.message;
				failed = true;
			}
			draw();
		};
		const act = async ( run ) => {
			message = '';
			failed = false;
			try {
				await run();
			} catch ( error ) {
				message = error.message;
				failed = true;
			}
			await load();
		};
		const button = ( label, kind ) =>
			el( 'button', {
				type: 'button',
				class: `wp-element-button clanbite-button clanbite-button--${ kind }`,
				text: label,
			} );

		const row = ( item ) => {
			const toggle = button(
				item.enabled
					? __( 'Turn off', 'clanbite' )
					: __( 'Turn on', 'clanbite' ),
				'ghost'
			);
			toggle.addEventListener( 'click', () =>
				act( async () => {
					const result = await call( '/' + item.id, 'POST', {
						enabled: ! item.enabled,
					} );
					/**
					 * Fires after a team manager turned a feed subscriber on or off.
					 *
					 * @param {number} team   Team post ID.
					 * @param {Object} result The subscriber as the REST route returned it (no secret).
					 */
					hooks?.doAction(
						'clanbite.matches.teamFeedSubscriberUpdated',
						team,
						result
					);
				} )
			);
			const rotate = button( __( 'New secret', 'clanbite' ), 'ghost' );
			rotate.addEventListener( 'click', () =>
				act( async () => {
					const result = await call(
						'/' + item.id + '/secret',
						'POST'
					);
					secret = result.secret;
					/**
					 * Fires after a team manager gave a feed subscriber a new secret.
					 *
					 * @param {number} team       Team post ID.
					 * @param {number} subscriber Subscriber ID.
					 */
					hooks?.doAction(
						'clanbite.matches.teamFeedSubscriberSecretRotated',
						team,
						item.id
					);
				} )
			);
			const remove = button( __( 'Remove', 'clanbite' ), 'danger' );
			remove.addEventListener( 'click', async () => {
				if (
					! ( await askConfirm(
						sprintf(
							/* translators: %s: address. */
							__( 'Stop sending updates to %s?', 'clanbite' ),
							item.url
						)
					) )
				) {
					return;
				}
				act( async () => {
					const result = await call( '/' + item.id, 'DELETE' );
					/**
					 * Fires after a team manager removed a feed subscriber.
					 *
					 * @param {number} team       Team post ID.
					 * @param {number} subscriber Subscriber ID.
					 * @param {Object} result     The REST route's answer.
					 */
					hooks?.doAction(
						'clanbite.matches.teamFeedSubscriberDeleted',
						team,
						item.id,
						result
					);
				} );
			} );
			let state = item.enabled
				? __( 'on', 'clanbite' )
				: __( 'off', 'clanbite' );
			if ( item.last_ok ) {
				state +=
					' · ' +
					sprintf(
						/* translators: %s: date and time. */
						__( 'last delivered %s', 'clanbite' ),
						window.clanbite?.time?.format( item.last_ok, {
							context: 'match',
						} ) || new Date( item.last_ok * 1000 ).toLocaleString()
					);
			}
			if ( item.last_error ) {
				state +=
					' · ' +
					sprintf(
						/* translators: %s: what went wrong. */
						__( 'last problem: %s', 'clanbite' ),
						item.last_error
					);
			}
			return el( 'li', { class: 'clanbite-team-servers__item' }, [
				el( 'code', {
					class: 'clanbite-team-servers__url',
					text: item.url,
				} ),
				el( 'span', {
					class: 'clanbite-team-servers__meta',
					text: state,
				} ),
				el( 'span', { class: 'clanbite-team-servers__actions' }, [
					toggle,
					rotate,
					remove,
				] ),
			] );
		};

		const form = () => {
			const address = el( 'input', {
				type: 'url',
				id: 'clanbite-team-push-url-' + team,
				placeholder: 'https://',
				maxlength: '300',
				required: true,
			} );
			const submit = el( 'button', {
				type: 'submit',
				class: 'wp-element-button clanbite-button clanbite-button--primary',
				text: __( 'Add address', 'clanbite' ),
			} );
			const node = el( 'form', { class: 'clanbite-team-servers__form' }, [
				el( 'p', { class: 'clanbite-team-servers__field' }, [
					el( 'label', {
						for: 'clanbite-team-push-url-' + team,
						text: __(
							'Address that receives updates (https)',
							'clanbite'
						),
					} ),
					address,
				] ),
				submit,
			] );
			node.addEventListener( 'submit', ( event ) => {
				event.preventDefault();
				act( async () => {
					const result = await call( '', 'POST', {
						url: address.value,
					} );
					secret = result.secret;
					/**
					 * Fires after a team manager added an address that receives the team's feed updates.
					 *
					 * @param {number} team       Team post ID.
					 * @param {Object} subscriber The new subscriber (no secret; it is shown once to the manager).
					 */
					hooks?.doAction(
						'clanbite.matches.teamFeedSubscriberCreated',
						team,
						result.subscriber
					);
				} );
			} );
			return node;
		};

		function draw() {
			body.replaceChildren();
			if ( message ) {
				body.append(
					el( 'p', {
						class:
							'clanbite-team-servers__message' +
							( failed ? ' is-error' : '' ),
						role: failed ? 'alert' : 'status',
						text: message,
					} )
				);
			}
			if ( secret ) {
				const done = button( __( 'Done', 'clanbite' ), 'ghost' );
				done.addEventListener( 'click', () => {
					secret = null;
					draw();
				} );
				body.append(
					el(
						'div',
						{
							class: 'clanbite-team-servers__secret',
							role: 'status',
						},
						[
							el( 'p', {
								text: __(
									'Copy this signing secret now. It is shown only once. Use it to check the signature of each message.',
									'clanbite'
								),
							} ),
							el( 'code', { text: secret } ),
							done,
						]
					)
				);
			}
			if ( subscribers.length ) {
				body.append(
					el(
						'ul',
						{ class: 'clanbite-team-servers__list' },
						subscribers.map( row )
					)
				);
			} else if ( ! failed ) {
				body.append(
					el( 'p', { text: __( 'No addresses yet.', 'clanbite' ) } )
				);
			}
			if ( subscribers.length < limit && ! failed ) {
				body.append( form() );
			}
		}

		load();
	}

	document
		.querySelectorAll( '.clanbite-team-servers[data-endpoint]' )
		.forEach( setUp );
	document
		.querySelectorAll( '.clanbite-team-servers[data-push-endpoint]' )
		.forEach( setUpPush );
} )( window );
