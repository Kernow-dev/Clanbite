/**
 * "Someone is typing…" for any text field: `window.clanbite.typing.bind()`.
 *
 * A surface says which fields count, which realtime channel a field belongs to and where to show the status; this does the rest. What a
 * person types never leaves their browser: only "I am typing" is sent, through a small server route that stamps the real name (so
 * nobody can type as someone else) and sends it to the others on that channel. Without a realtime transport nothing is shown or sent.
 */
( function () {
	const realtime = window.clanbite?.realtime;
	const cfg = window.clanbiteTyping || {};
	if ( ! realtime || ! cfg.rest ) {
		return;
	}
	const { __, _n, sprintf } = window.wp?.i18n || {
		__: ( text ) => text,
		_n: ( one, many, n ) => ( n === 1 ? one : many ),
		sprintf: ( text, ...args ) =>
			args.reduce( ( out, arg ) => out.replace( /%\d?\$?s/, arg ), text ),
	};
	const SHOW_MS = 5000;
	const SEND_EVERY_MS = 2500;

	const typers = new Map();
	const listeners = new Map();
	const sentAt = new Map();

	const sentence = ( names ) => {
		if ( names.length === 1 ) {
			/* translators: %s: a person's name. */
			const one = __( '%s is typing', 'clanbite' );
			return sprintf( one, names[ 0 ] );
		}
		if ( names.length === 2 ) {
			/* translators: 1: first person's name, 2: second person's name. */
			const two = __( '%1$s and %2$s are typing', 'clanbite' );
			return sprintf( two, names[ 0 ], names[ 1 ] );
		}
		return _n(
			'Someone is typing',
			'Several people are typing',
			names.length,
			'clanbite'
		);
	};

	const render = ( channel, options ) => {
		const now = Date.now();
		const here = typers.get( channel ) || new Map();
		[ ...here ].forEach( ( [ id, row ] ) => {
			if ( row.until < now ) {
				here.delete( id );
			}
		} );
		const status = options.status( channel );
		if ( ! status ) {
			return;
		}
		status.setAttribute( 'aria-live', 'polite' );
		status.classList.add( 'clanbite-typing' );
		const names = [ ...here.values() ].map( ( row ) => row.name );
		const text = names.length ? sentence( names ) : '';
		// Only write when it changes, so screen readers are not told the same thing twice.
		if ( status.dataset.typing === text ) {
			return;
		}
		status.dataset.typing = text;
		status.replaceChildren();
		if ( text ) {
			const dots = document.createElement( 'span' );
			dots.className = 'clanbite-typing__dots';
			dots.setAttribute( 'aria-hidden', 'true' );
			dots.append(
				document.createElement( 'span' ),
				document.createElement( 'span' ),
				document.createElement( 'span' )
			);
			const words = document.createElement( 'span' );
			words.className = 'clanbite-typing__text';
			words.textContent = text;
			status.append( dots, words );
		}
	};

	const listen = ( channel, options ) => {
		if ( listeners.has( channel ) ) {
			return;
		}
		listeners.set(
			channel,
			realtime.on( channel, 'typing', ( data ) => {
				const id = Number( data?.user || 0 );
				if (
					! id ||
					id === Number( window.clanbiteRealtime?.userId || 0 )
				) {
					return;
				}
				const here = typers.get( channel ) || new Map();
				here.set( id, {
					name:
						String( data.name || '' ) ||
						__( 'Someone', 'clanbite' ),
					until: Date.now() + SHOW_MS,
				} );
				typers.set( channel, here );
				render( channel, options );
				window.setTimeout(
					() => render( channel, options ),
					SHOW_MS + 100
				);
			} )
		);
	};

	const send = async ( channel ) => {
		const last = sentAt.get( channel ) || 0;
		if ( Date.now() - last < SEND_EVERY_MS || ! realtime.connected ) {
			return;
		}
		sentAt.set( channel, Date.now() );
		try {
			const response = await window.fetch(
				`${ cfg.rest }realtime/typing`,
				{
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cfg.nonce || '',
					},
					body: JSON.stringify( { channel } ),
				}
			);
			if ( response.ok ) {
				/**
				 * Fires after the server was told this person is typing on a channel.
				 *
				 * @param {string} channel The realtime channel.
				 */
				window.wp?.hooks?.doAction?.( 'clanbite.typing.sent', channel );
			}
		} catch {
			// A missed signal is harmless.
		}
	};

	window.clanbite.typing = {
		/**
		 * Show who is typing in a group of fields, and tell the others when this person types.
		 *
		 * @param {Object}                          options         Options.
		 * @param {Element}                         options.root    Element the fields live in (events are caught here, so fields added later work).
		 * @param {string}                          options.fields  CSS selector for the text fields (inputs, textareas, editable elements).
		 * @param {(...args: unknown[]) => unknown} options.channel `( field ) => channel name`, or a falsy value for a field that is not shared.
		 * @param {(...args: unknown[]) => unknown} options.status  `( channel ) => element` where "X is typing…" is written.
		 */
		bind( options ) {
			const { root, fields } = options;
			if ( ! root || ! fields ) {
				return;
			}
			// A box that is open on the page is listened to even before you click into it, so you see others typing as soon as you
			// open the thread. Boxes that are added or revealed later are found by watching the page.
			const scan = () =>
				root.querySelectorAll( fields ).forEach( ( field ) => {
					const channel =
						field.offsetParent !== null && options.channel( field );
					if ( channel ) {
						listen( channel, options );
					}
				} );
			let scanTimer = 0;
			new window.MutationObserver( () => {
				window.clearTimeout( scanTimer );
				scanTimer = window.setTimeout( scan, 300 );
			} ).observe( root === document ? document.body : root, {
				childList: true,
				subtree: true,
				attributes: true,
				attributeFilter: [ 'hidden', 'class', 'style' ],
			} );
			scan();
			root.addEventListener( 'focusin', ( event ) => {
				const field = event.target.closest?.( fields );
				const channel = field && options.channel( field );
				if ( channel ) {
					listen( channel, options );
				}
			} );
			root.addEventListener( 'input', ( event ) => {
				const field = event.target.closest?.( fields );
				const channel = field && options.channel( field );
				if ( channel ) {
					listen( channel, options );
					send( channel );
				}
			} );
		},
	};
	document.dispatchEvent( new window.CustomEvent( 'clanbite:typing-ready' ) );
} )();
