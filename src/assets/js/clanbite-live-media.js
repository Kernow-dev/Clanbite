/**
 * Live pictures: when a player or team changes their avatar or cover, every copy on the page updates without a reload.
 *
 * Uses `window.clanbite.realtime`. A signal only says "changed"; the new address is read from the REST route, so nothing private is
 * sent over the socket. Anything added to the page later (a feed loading more posts) is picked up too.
 */
( function () {
	const realtime = window.clanbite?.realtime;
	const cfg = window.clanbiteLiveMedia || {};
	if ( ! realtime || ! cfg.rest ) {
		return;
	}

	// A page with a very long feed must not open hundreds of subscriptions: the nearest ones win and the rest keep their picture.
	const MAX_CHANNELS = 80;
	const subscriptions = new Map();
	const hooks = () => window.wp?.hooks;

	const copies = ( type, id, kind ) =>
		kind === 'avatar'
			? [
					...document.querySelectorAll(
						`[data-clanbite-avatar-type="${ type }"][data-clanbite-avatar-id="${ id }"]`
					),
				]
			: [
					...document.querySelectorAll(
						`[data-clanbite-cover-type="${ type }"][data-clanbite-cover-id="${ id }"]`
					),
				];

	const apply = ( img, picture ) => {
		if ( ! img || ! picture.url ) {
			return;
		}
		img.setAttribute( 'src', picture.url );
		[ 'srcset', 'sizes' ].forEach( ( name ) => {
			if ( picture[ name ] ) {
				img.setAttribute( name, picture[ name ] );
			} else {
				img.removeAttribute( name );
			}
		} );
	};

	const refresh = async ( type, id, kind ) => {
		for ( const node of copies( type, id, kind ) ) {
			const size = node.dataset.clanbiteAvatarSize || 'medium';
			const context = node.dataset.clanbiteAvatarContext || '';
			const query = new URLSearchParams( { size, context } );
			try {
				const response = await window.fetch(
					`${ cfg.rest }media/${ type }/${ id }/${ kind }?${ query }`,
					{ credentials: 'same-origin' }
				);
				if ( ! response.ok ) {
					continue;
				}
				const picture = await response.json();
				apply(
					node.querySelector(
						kind === 'avatar'
							? '.clanbite-avatar__media img'
							: '.clanbite-cover__media'
					),
					picture
				);
				/**
				 * Fires after a picture on this page was swapped for a new one.
				 *
				 * @param {string}      type    `player` or `team`.
				 * @param {number}      id      User or team ID.
				 * @param {string}      kind    `avatar` or `cover`.
				 * @param {HTMLElement} node    The avatar or cover element.
				 * @param {Object}      picture `{ url, srcset, sizes }` from the server.
				 */
				hooks()?.doAction?.(
					'clanbite.media.updated',
					type,
					id,
					kind,
					node,
					picture
				);
			} catch {
				// The old picture stays; the next page load shows the new one.
			}
		}
	};

	const watch = ( node, kind ) => {
		const type =
			node.dataset[
				`clanbite${ kind === 'avatar' ? 'Avatar' : 'Cover' }Type`
			];
		const id =
			node.dataset[
				`clanbite${ kind === 'avatar' ? 'Avatar' : 'Cover' }Id`
			];
		if ( ! type || ! id || subscriptions.size >= MAX_CHANNELS ) {
			return;
		}
		const channel = `clanbite.profile.${ type }.${ id }`;
		if ( subscriptions.has( channel ) ) {
			return;
		}
		subscriptions.set(
			channel,
			realtime.subscribe( channel, ( event ) => {
				if ( event === 'avatar' || event === 'cover' ) {
					refresh( type, id, event );
				}
			} )
		);
	};

	// Online dots: a signal switches the indicator on for the length of the visit, or off.
	const expiry = new WeakMap();
	const setOnline = ( node, on, ttl ) => {
		window.clearTimeout( expiry.get( node ) );
		node.classList.toggle( 'clanbite-avatar--is-online', on );
		if ( on && ttl > 0 ) {
			expiry.set(
				node,
				window.setTimeout(
					() => setOnline( node, false, 0 ),
					ttl * 1000
				)
			);
		}
	};
	const watchOnline = ( node ) => {
		const id = node.dataset.clanbiteAvatarId;
		if (
			node.dataset.clanbiteAvatarType !== 'player' ||
			! id ||
			subscriptions.size >= MAX_CHANNELS
		) {
			return;
		}
		const channel = `clanbite.presence.${ id }`;
		if ( subscriptions.has( channel ) ) {
			return;
		}
		subscriptions.set(
			channel,
			realtime.subscribe( channel, ( event, data ) => {
				if ( event !== 'online' && event !== 'offline' ) {
					return;
				}
				document
					.querySelectorAll(
						`[data-clanbite-avatar-type="player"][data-clanbite-avatar-id="${ id }"][data-clanbite-avatar-online]`
					)
					.forEach( ( copy ) =>
						setOnline(
							copy,
							event === 'online',
							Number( data?.ttl || 0 )
						)
					);
				/**
				 * Fires after a player's online dot changed on this page.
				 *
				 * @param {number}  userId Player.
				 * @param {boolean} online Whether they are online now.
				 */
				hooks()?.doAction?.(
					'clanbite.presence.changed',
					Number( id ),
					event === 'online'
				);
			} )
		);
	};

	const scan = ( root ) => {
		root.querySelectorAll?.( '[data-clanbite-avatar-online]' ).forEach(
			watchOnline
		);
		root.querySelectorAll?.( '[data-clanbite-avatar-id]' ).forEach(
			( node ) => watch( node, 'avatar' )
		);
		root.querySelectorAll?.( '[data-clanbite-cover-id]' ).forEach(
			( node ) => watch( node, 'cover' )
		);
	};

	scan( document );
	let queued = false;
	new window.MutationObserver( () => {
		if ( queued ) {
			return;
		}
		queued = true;
		window.setTimeout( () => {
			queued = false;
			scan( document );
		}, 400 );
	} ).observe( document.body, { childList: true, subtree: true } );
} )();
