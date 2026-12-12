/**
 * Live counts in navigation: the Messages section of the team settings shows how many messages wait, and updates when one arrives or
 * is read.
 *
 * Uses `window.clanbite.realtime`. A signal only says "something changed"; the new text comes from the REST route, which counts what
 * this captain may see. Without a realtime transport the count is the one the page was printed with.
 */
( function () {
	const realtime = window.clanbite?.realtime;
	const channel = window.clanbiteRealtime?.userChannel;
	const cfg = window.clanbiteLiveNav || {};
	if ( ! realtime || ! channel || ! cfg.rest ) {
		return;
	}

	let timer = 0;
	const refresh = () => {
		window.clearTimeout( timer );
		// Several signals close together (a burst of messages) make one request.
		timer = window.setTimeout( async () => {
			try {
				const response = await window.fetch(
					`${ cfg.rest }challenge-threads/unread`,
					{
						credentials: 'same-origin',
						headers: { 'X-WP-Nonce': cfg.nonce || '' },
					}
				);
				if ( ! response.ok ) {
					return;
				}
				const { unread, label } = await response.json();
				document
					.querySelectorAll( '[data-clanbite-live-nav="messages"]' )
					.forEach( ( link ) => {
						link.textContent = label;
					} );
				/**
				 * Fires after the Messages count in the team settings was updated.
				 *
				 * @param {number} unread Messages waiting for the signed-in captain.
				 */
				window.wp?.hooks?.doAction?.(
					'clanbite.messages.unreadChanged',
					Number( unread )
				);
			} catch {
				// The count stays as printed until the next page load.
			}
		}, 300 );
	};

	[ 'thread', 'unread' ].forEach( ( event ) =>
		realtime.on( channel, event, refresh )
	);
	realtime.onStatus( ( status ) => {
		if ( status === 'connected' ) {
			refresh();
		}
	} );
} )();
