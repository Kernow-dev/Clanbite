/**
 * Realtime client: `window.clanbite.realtime`.
 *
 * Surfaces subscribe to a channel here and never talk to a WebSocket service directly. A transport adapter (a plugin's own script) hands
 * its connection over with `useConnection()`. Until one arrives, or when it drops, `connected` is false and surfaces keep polling.
 *
 * A connection is `{ subscribe( channel, callback( event, data ) ) => unsubscribe, onStatus( callback( status ) ) => unsubscribe }`; its
 * statuses are normalised to `connected`, `connecting` and `disconnected`.
 */
( function () {
	const root = ( window.clanbite = window.clanbite || {} );
	if ( root.realtime ) {
		return;
	}

	const config = window.clanbiteRealtime || {};
	const subscriptions = new Set();
	const statusListeners = new Set();
	let connection = null;
	let status = 'disconnected';

	const hooks = () => window.wp?.hooks;

	const setStatus = ( next ) => {
		let mapped = 'disconnected';
		if ( next === 'connected' || next === 'open' ) {
			mapped = 'connected';
		} else if ( next === 'connecting' ) {
			mapped = 'connecting';
		}
		if ( mapped === status ) {
			return;
		}
		status = mapped;
		statusListeners.forEach( ( callback ) => callback( status ) );
		/**
		 * Fires when the realtime connection changes state.
		 *
		 * @param {string} status `connected`, `connecting` or `disconnected`.
		 */
		hooks()?.doAction?.( 'clanbite.realtime.statusChanged', status );
	};

	const attach = ( subscription ) => {
		if ( ! connection || subscription.off ) {
			return;
		}
		subscription.off = connection.subscribe(
			subscription.channel,
			( event, data ) => {
				const message = { channel: subscription.channel, event, data };
				/**
				 * Filters whether a realtime message is delivered to listeners. Return false to drop it.
				 *
				 * @param {boolean}                                         deliver Whether to deliver.
				 * @param {{channel: string, event: string, data: unknown}} message The message.
				 */
				if (
					hooks()?.applyFilters?.(
						'clanbite.realtime.shouldDeliver',
						true,
						message
					) === false
				) {
					return;
				}
				/**
				 * Fires for every realtime message that reaches this page.
				 *
				 * @param {string}  channel Channel name.
				 * @param {string}  event   Event name.
				 * @param {unknown} data    Payload (a signal and IDs; read the REST API for content).
				 */
				hooks()?.doAction?.(
					'clanbite.realtime.received',
					subscription.channel,
					event,
					data
				);
				subscription.callback( event, data );
			}
		);
	};

	root.realtime = {
		config,

		get connected() {
			return status === 'connected';
		},

		get status() {
			return status;
		},

		/**
		 * Listen to every event on a channel.
		 *
		 * @param {string}                          channel  Channel name.
		 * @param {(...args: unknown[]) => unknown} callback Called with `( event, data )`.
		 * @return {(...args: unknown[]) => unknown} Unsubscribe.
		 */
		subscribe( channel, callback ) {
			const subscription = { channel, callback, off: null };
			subscriptions.add( subscription );
			attach( subscription );
			return () => {
				subscriptions.delete( subscription );
				subscription.off?.();
				subscription.off = null;
			};
		},

		/**
		 * Listen to one event on a channel.
		 *
		 * @param {string}                          channel  Channel name.
		 * @param {string}                          event    Event name.
		 * @param {(...args: unknown[]) => unknown} callback Called with `( data )`.
		 * @return {(...args: unknown[]) => unknown} Unsubscribe.
		 */
		on( channel, event, callback ) {
			return this.subscribe( channel, ( name, data ) => {
				if ( name === event ) {
					callback( data );
				}
			} );
		},

		/**
		 * Watch the connection state. Called straight away with the current one.
		 *
		 * @param {(...args: unknown[]) => unknown} callback Called with `connected`, `connecting` or `disconnected`.
		 * @return {(...args: unknown[]) => unknown} Remove the listener.
		 */
		onStatus( callback ) {
			statusListeners.add( callback );
			callback( status );
			return () => statusListeners.delete( callback );
		},

		/**
		 * Called by a transport adapter once it has a connection. Existing subscriptions are attached to it.
		 *
		 * @param {{subscribe: (...args: unknown[]) => unknown, onStatus?: (...args: unknown[]) => unknown}} next The connection.
		 */
		useConnection( next ) {
			if ( ! next || typeof next.subscribe !== 'function' ) {
				return;
			}
			connection = next;
			subscriptions.forEach( attach );
			if ( typeof next.onStatus === 'function' ) {
				next.onStatus( setStatus );
			} else {
				setStatus( 'connected' );
			}
		},
	};

	document.dispatchEvent(
		new window.CustomEvent( 'clanbite:realtime-ready' )
	);
} )();
