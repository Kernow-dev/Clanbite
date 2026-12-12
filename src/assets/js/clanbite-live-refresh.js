/**
 * "There is something new" prompts for pages that cannot redraw themselves: `window.clanbite.liveRefresh`.
 *
 * `watch( channel, event, options )` listens for a realtime signal and, when it arrives from someone else, shows one shared popup with a
 * Refresh button. Nothing changes under the reader by itself (they may be typing a reply), and the page then loads what *they* may see.
 * `prompt( key, detail, options )` shows the same popup from any script. A page that only knows its channel on the server prints a
 * hidden `data-clanbite-live-channel` marker instead. Uses `window.clanbite.realtime` and `window.clanbite.toasts`; without a realtime
 * transport it does nothing.
 */
( function () {
	const realtime = window.clanbite?.realtime;
	if ( ! realtime || ! window.clanbite?.toasts ) {
		return;
	}
	const { __ } = window.wp?.i18n || { __: ( text ) => text };
	const shown = new Set();

	const root = ( window.clanbite.liveRefresh = {
		/**
		 * Show the "something new" popup once for a key, with a button that runs `onAction` (a page reload by default).
		 *
		 * @param {string}                          key                   Same key = one popup at a time.
		 * @param {Object}                          detail                `{ channel, event, data }` for the filter.
		 * @param {Object}                          options               Options.
		 * @param {string}                          options.message       What is new.
		 * @param {string}                          [options.actionLabel] Button text; "Refresh" by default.
		 * @param {(...args: unknown[]) => unknown} [options.onAction]    Runs when the button is pressed, instead of reloading the page.
		 */
		prompt( key, detail = {}, options = {} ) {
			/**
			 * Filters whether to prompt the reader to refresh.
			 *
			 * @param {boolean} prompt Whether to show the popup.
			 * @param {Object}  info   `{ channel, event, key, data }`.
			 */
			const allow = window.wp?.hooks?.applyFilters?.(
				'clanbite.liveRefresh.shouldPrompt',
				true,
				{ ...detail, key }
			);
			if ( allow === false || shown.has( key ) ) {
				return;
			}
			shown.add( key );
			window.clanbite.toasts.show( {
				type: 'info',
				message:
					options.message ||
					__( 'There is something new.', 'clanbite' ),
				duration: 0,
				source: 'clanbite-live-refresh',
				actions: [
					{
						label:
							options.actionLabel || __( 'Refresh', 'clanbite' ),
						onClick: () => {
							shown.delete( key );
							if ( typeof options.onAction === 'function' ) {
								options.onAction();
							} else {
								window.location.reload();
							}
						},
					},
				],
			} );
			/**
			 * Fires after the refresh prompt was shown.
			 *
			 * @param {string} key    The prompt's key.
			 * @param {Object} detail `{ channel, event, data }`.
			 */
			window.wp?.hooks?.doAction?.(
				'clanbite.liveRefresh.prompted',
				key,
				detail
			);
		},

		/**
		 * Prompt for a refresh whenever a signal arrives on a channel.
		 *
		 * @param {string} channel               Channel name.
		 * @param {string} event                 Event name.
		 * @param {Object} options               Options.
		 * @param {string} options.key           Same key = one popup at a time.
		 * @param {string} options.message       What is new, for example "New replies in this topic".
		 * @param {string} [options.actionLabel] Button text; "Refresh" by default.
		 * @return {() => void} Stop watching.
		 */
		watch( channel, event, options = {} ) {
			const key = options.key || `${ channel }:${ event }`;
			return realtime.on( channel, event, ( data ) => {
				// What a person did themselves is already on their screen.
				const actor = Number( data?.actor || 0 );
				if (
					actor &&
					actor === Number( window.clanbiteRealtime?.userId || 0 )
				) {
					return;
				}
				root.prompt( key, { channel, event, data }, options );
			} );
		},
	} );

	// Pages that only know their channel on the server print a hidden marker instead of calling watch() themselves.
	document
		.querySelectorAll( '[data-clanbite-live-channel]' )
		.forEach( ( node ) => {
			root.watch(
				node.dataset.clanbiteLiveChannel,
				node.dataset.clanbiteLiveEvent || 'changed',
				{ message: node.dataset.clanbiteLiveMessage }
			);
		} );

	document.dispatchEvent(
		new window.CustomEvent( 'clanbite:live-refresh-ready', {
			detail: root,
		} )
	);
} )();
