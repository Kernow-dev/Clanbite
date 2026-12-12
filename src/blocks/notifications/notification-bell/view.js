/**
 * Notification Bell block - Interactivity API view script.
 *
 * Polls `/notifications/poll` on a server-driven interval (`next_poll`). The server defaults to
 * non-blocking polls (one DB read per request); enable long-polling via
 * `clanbite_notification_poll_blocking_wait` if desired. Third-party plugins can provide
 * WebSocket transport via the 'sync.providers' filter (same pattern as WP 7.0 RTC).
 *
 * After each successful poll (or WebSocket payload), fires `clanbite.notifications.polled` on
 * `wp.hooks` so other UI (e.g. rank progress bars) can sync on the same cadence—not only when
 * `clanbite.notifications.received` runs (new items only). Payload shape is normalized: always
 * includes `transport`, `response` (HTTP poll JSON or null), and `payload` (WebSocket message or null).
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

/**
 * A request to the server with WordPress's own `wp.apiFetch` (so its nonce and any `apiFetch.use()` middleware apply), answering with
 * the `Response` like `fetch()` does: an error status comes back as a Response too, so callers keep checking `response.ok`. Falls back
 * to `fetch()` when `wp.apiFetch` is not loaded.
 *
 * @param {string|URL} url       Where to.
 * @param {Object}     [options] What `fetch()` takes.
 * @return {Promise<Response>} The server's answer.
 */
const clanbiteFetch = ( url, options = {} ) => {
	const apiFetch = window.wp?.apiFetch;
	if ( ! apiFetch ) {
		return window.fetch( url, options );
	}
	return apiFetch( { ...options, url: String( url ), parse: false } ).catch(
		( error ) => {
			if ( error instanceof Response ) {
				return error;
			}
			throw error;
		}
	);
};

/**
 * Popup lifecycle (`clanbite.popup.toggled`, `clanbite.popup.shouldOpen`) comes from the shared popups client
 * (`window.clanbite.popups`, component `popups`), so every Clanbite popup reports and can be vetoed the same way.
 *
 * @param {string}       name Popup name.
 * @param {boolean}      open Whether it is open.
 * @param {Element|null} root Element the popup belongs to.
 * @return {void}
 */
const announcePopup = ( name, open, root ) =>
	window.clanbite?.popups?.announce( name, open, root );
const allowPopupOpen = ( name, root ) =>
	window.clanbite?.popups?.allowOpen( name, root ) !== false;

let notificationPollTimer = null;
/** Checks for new notifications right now (set once polling starts). */
let notificationPollNow = null;

/**
 * Simple fetch wrapper for REST API calls.
 * Uses native fetch since `@wordpress/api-fetch` isn't available in module scripts.
 *
 * @param {string} restUrl        Base REST URL from context.
 * @param {string} nonce          WP REST nonce from context.
 * @param {Object} options        Fetch options.
 * @param {string} options.path   REST API path (relative to namespace, e.g., 'notifications').
 * @param {string} options.method HTTP method (default GET).
 * @param {Object} options.data   Request body data.
 * @return {Promise<Object>} Response JSON.
 */
async function restFetch( restUrl, nonce, { path, method = 'GET', data } ) {
	// Remove leading slash from path to avoid double slashes.
	const cleanPath = path.replace( /^\/+/, '' );
	const url = `${ restUrl }${ cleanPath }`;

	const options = {
		method,
		credentials: 'same-origin',
		headers: {
			'Content-Type': 'application/json',
		},
	};

	if ( nonce ) {
		options.headers[ 'X-WP-Nonce' ] = nonce;
	}

	if ( data && method !== 'GET' && method !== 'HEAD' ) {
		options.body = JSON.stringify( data );
	}

	const response = await clanbiteFetch( url, options );

	if ( ! response.ok ) {
		const error = new Error( `REST request failed: ${ response.status }` );
		error.response = response;
		throw error;
	}

	return response.json();
}

/**
 * Ask WordPress for a fresh REST nonce (they expire, so a tab left open for a day starts to get 403s).
 *
 * Uses core's `rest-nonce` Ajax action, which only answers a signed-in user.
 *
 * @param {string} restUrl Base REST URL from context.
 * @return {Promise<string>} The new nonce, or an empty string when none could be had (signed out, unusual REST address).
 */
async function refreshRestNonce( restUrl ) {
	const marker = restUrl.indexOf( '/wp-json/' );
	if ( marker < 1 ) {
		return '';
	}
	try {
		const response = await clanbiteFetch(
			`${ restUrl.slice(
				0,
				marker
			) }/wp-admin/admin-ajax.php?action=rest-nonce`,
			{ credentials: 'same-origin' }
		);
		const text = ( await response.text() ).trim();
		return response.ok && /^[a-f0-9]{6,}$/i.test( text ) ? text : '';
	} catch {
		return '';
	}
}

/**
 * Allow only http(s) URLs for href/src built from REST JSON.
 *
 * @param {string} href Raw URL.
 * @return {string} Safe absolute URL or empty string.
 */
/**
 * Server-built avatar markup (the shared Clanbite avatar) as a node. The server already sanitised it; this pass also drops anything
 * executable, so a bad payload can never run script.
 *
 * @param {string} html Avatar HTML from the notification payload.
 * @return {DocumentFragment|null} Nodes to insert, or null when there is nothing usable.
 */
function avatarFragmentFromHtml( html ) {
	if ( ! html || typeof html !== 'string' ) {
		return null;
	}
	const doc = new window.DOMParser().parseFromString( html, 'text/html' );
	doc.querySelectorAll( 'script, style, iframe, object, embed' ).forEach(
		( el ) => el.remove()
	);
	doc.body.querySelectorAll( '*' ).forEach( ( el ) => {
		Array.from( el.attributes ).forEach( ( attr ) => {
			const name = attr.name.toLowerCase();
			if (
				name.startsWith( 'on' ) ||
				( [ 'href', 'src', 'xlink:href' ].includes( name ) &&
					/^\s*javascript:/i.test( attr.value ) )
			) {
				el.removeAttribute( attr.name );
			}
		} );
	} );
	if ( ! doc.body.firstElementChild ) {
		return null;
	}
	const frag = document.createDocumentFragment();
	Array.from( doc.body.childNodes ).forEach( ( node ) =>
		frag.appendChild( document.importNode( node, true ) )
	);
	return frag;
}

function safeHttpUrl( href ) {
	if ( ! href || typeof href !== 'string' ) {
		return '';
	}
	try {
		const u = new URL( href, window.location.origin );
		if ( u.protocol !== 'http:' && u.protocol !== 'https:' ) {
			return '';
		}
		return u.href;
	} catch {
		return '';
	}
}

/**
 * Sanitize CSS class suffix from API (e.g. status slug).
 *
 * @param {string} raw Raw slug.
 * @return {string} Sanitized suffix safe for CSS class names.
 */
function safeClassSuffix( raw ) {
	return String( raw || '' ).replace( /[^a-z0-9-]/gi, '' );
}

/**
 * True when the event is a plain primary-button activation (no modifiers).
 * Lets middle-click and modified clicks use the browser default (e.g. new tab).
 *
 * @param {MouseEvent} e Click event.
 * @return {boolean} True when primary button with no modifier keys.
 */
function isPlainLeftClick( e ) {
	return (
		e.button === 0 &&
		! e.metaKey &&
		! e.ctrlKey &&
		! e.shiftKey &&
		! e.altKey
	);
}

/**
 * Build one notification row using DOM APIs (avoid innerHTML with API-sourced strings).
 *
 * @param {Object} notification Notification data.
 * @param {Object} ctx          Context: `i18n`, `restUrl`, `nonce`.
 * @return {HTMLElement|null} Row element, or null when the notification id is invalid.
 */
function createNotificationItemElement( notification, ctx ) {
	const i18n = ctx?.i18n || {};
	const id = parseInt( notification?.id, 10 );
	if ( ! Number.isFinite( id ) || id < 1 ) {
		return null;
	}

	const root = document.createElement( 'div' );
	let classes = 'clanbite-notification is-compact';
	if ( ! notification.is_read ) {
		classes += ' is-unread';
	}
	if ( notification.is_actionable ) {
		classes += ' is-actionable';
	}
	const statusSlug = safeClassSuffix( notification.status );
	if ( statusSlug && statusSlug !== 'pending' ) {
		classes += ` is-${ statusSlug }`;
	}
	root.className = classes;
	root.dataset.notificationId = String( id );

	const avatarWrap = document.createElement( 'div' );
	const avatarSrc =
		notification.actor && notification.actor.avatar_url
			? safeHttpUrl( notification.actor.avatar_url )
			: '';
	const sharedAvatar =
		notification.actor && notification.actor.avatar_html
			? avatarFragmentFromHtml( notification.actor.avatar_html )
			: null;
	if ( notification.actor && sharedAvatar ) {
		// Same avatar as everywhere else on the site: shape, XP ring and rank badge.
		avatarWrap.className = 'clanbite-notification__avatar';
		avatarWrap.appendChild( sharedAvatar );
	} else if ( notification.actor && avatarSrc ) {
		avatarWrap.className = 'clanbite-notification__avatar';
		const img = document.createElement( 'img' );
		img.src = avatarSrc;
		img.alt = notification.actor.name
			? String( notification.actor.name )
			: '';
		img.loading = 'lazy';
		img.decoding = 'async';
		avatarWrap.appendChild( img );
	} else {
		avatarWrap.className = 'clanbite-notification__icon';
		const span = document.createElement( 'span' );
		span.className = 'dashicons dashicons-bell';
		avatarWrap.appendChild( span );
	}

	const content = document.createElement( 'div' );
	content.className = 'clanbite-notification__content';

	const header = document.createElement( 'div' );
	header.className = 'clanbite-notification__header';

	const linkUrl =
		notification.url && ! notification.is_actionable
			? safeHttpUrl( notification.url )
			: '';
	if ( linkUrl ) {
		const a = document.createElement( 'a' );
		a.href = linkUrl;
		a.className = 'clanbite-notification__link';
		a.dataset.notificationId = String( id );
		const titleSpan = document.createElement( 'span' );
		titleSpan.className = 'clanbite-notification__title';
		titleSpan.textContent = notification.title
			? String( notification.title )
			: '';
		a.appendChild( titleSpan );
		if ( ! notification.is_read && ctx?.restUrl && ctx?.nonce ) {
			a.addEventListener( 'click', async ( e ) => {
				if ( ! isPlainLeftClick( e ) ) {
					return;
				}
				e.preventDefault();
				try {
					await restFetch( ctx.restUrl, ctx.nonce, {
						path: `notifications/${ id }/read`,
						method: 'POST',
					} );
					/**
					 * Fires after a notification was marked as read.
					 *
					 * @param {string} id Notification ID.
					 */
					window.wp?.hooks?.doAction?.(
						'clanbite.notifications.read',
						id
					);
					if (
						typeof ctx.unreadCount === 'number' &&
						ctx.unreadCount > 0
					) {
						ctx.unreadCount -= 1;
					}
					window.location.assign( linkUrl );
				} catch ( err ) {
					// eslint-disable-next-line no-console -- surfaced for site owners when REST mark-read fails
					console.error(
						'Clanbite: failed to mark notification as read before navigation',
						err
					);
					window.location.assign( linkUrl );
				}
			} );
		}
		header.appendChild( a );
	} else {
		const titleSpan = document.createElement( 'span' );
		titleSpan.className = 'clanbite-notification__title';
		titleSpan.textContent = notification.title
			? String( notification.title )
			: '';
		header.appendChild( titleSpan );
	}

	const timeSpan = document.createElement( 'span' );
	timeSpan.className = 'clanbite-notification__time';
	timeSpan.textContent = notification.time_ago
		? String( notification.time_ago )
		: '';
	header.appendChild( timeSpan );

	content.appendChild( header );

	if ( notification.message ) {
		const p = document.createElement( 'p' );
		p.className = 'clanbite-notification__message';
		p.textContent = String( notification.message );
		content.appendChild( p );
	}

	if (
		notification.is_actionable &&
		notification.actions &&
		notification.actions.length > 0
	) {
		const actionsRow = document.createElement( 'div' );
		actionsRow.className = 'clanbite-notification__actions';
		notification.actions.forEach( ( action ) => {
			const btn = document.createElement( 'button' );
			btn.type = 'button';
			const rawStyle = String( action.style || 'secondary' );
			const safeStyle = safeClassSuffix( rawStyle ) || 'secondary';
			btn.className = `clanbite-notification__action clanbite-notification__action--${ safeStyle }`;
			btn.dataset.action = String( action.key ?? '' );
			btn.dataset.notificationId = String( id );
			if ( action.confirm ) {
				btn.dataset.confirm = String( action.confirm );
			}
			btn.textContent = String( action.label ?? '' );
			actionsRow.appendChild( btn );
		} );
		content.appendChild( actionsRow );
	} else if ( notification.status && notification.status !== 'pending' ) {
		const statusLabels = i18n?.statusLabels || {
			accepted: 'Accepted',
			declined: 'Declined',
			dismissed: 'Dismissed',
			expired: 'Expired',
		};
		const st = String( notification.status );
		const statusEl = document.createElement( 'div' );
		statusEl.className = 'clanbite-notification__status';
		const label = statusLabels[ st ] ?? st;
		statusEl.textContent = String( label );
		content.appendChild( statusEl );
	}

	root.appendChild( avatarWrap );
	root.appendChild( content );

	if ( ! notification.is_read && ! notification.is_actionable ) {
		const dot = document.createElement( 'div' );
		dot.className = 'clanbite-notification__unread-dot';
		root.appendChild( dot );
	}

	return root;
}

/**
 * Render the notifications list into the DOM (no innerHTML for API-sourced text).
 *
 * @param {Object}      ctx Context object with notifications and i18n.
 * @param {HTMLElement} ref Block root element reference.
 */
function renderNotificationsList( ctx, ref ) {
	if ( ! ref ) {
		return;
	}

	const listEl = ref.querySelector( '.clanbite-notification-bell__list' );
	if ( ! listEl ) {
		return;
	}

	if ( ! ctx.notifications || ctx.notifications.length === 0 ) {
		const empty = document.createElement( 'p' );
		empty.className = 'clanbite-notification-bell__empty';
		empty.textContent =
			ctx.i18n?.noNotifications || 'No notifications yet.';
		listEl.replaceChildren( empty );
		return;
	}

	const frag = document.createDocumentFragment();
	ctx.notifications.forEach( ( n ) => {
		const el = createNotificationItemElement( n, ctx );
		if ( el ) {
			frag.appendChild( el );
		}
	} );
	listEl.replaceChildren( frag );
}

/**
 * Accessible confirmation dialog (replaces window.confirm for notification actions).
 *
 * @param {string}           message            Plain-text message from the server.
 * @param {HTMLElement|null} restoreFocusTarget Control to restore focus after close.
 * @param {Object}           labels             Translated `confirmTitle`, `confirmCancel`, `confirmOk` (optional).
 * @return {Promise<boolean>} Resolves true when the user confirms.
 */
function accessibleConfirm( message, restoreFocusTarget, labels = {} ) {
	return new Promise( ( resolve ) => {
		/**
		 * Filters the confirmation dialog shown before a notification action that asks for confirmation.
		 *
		 * Return a Promise that resolves to `true` (confirmed) or `false` to replace the built-in accessible dialog;
		 * return `null` to keep it.
		 *
		 * @param {null}   custom  Default `null` (use the built-in dialog).
		 * @param {string} message Plain-text confirmation message from the server.
		 */
		const custom = window.wp?.hooks?.applyFilters?.(
			'clanbite.notifications.accessibleConfirm',
			null,
			message
		);
		if ( custom instanceof Promise ) {
			custom.then( resolve );
			return;
		}

		// The shared dialog does the asking when it is loaded; the dialog below is the fallback.
		if ( window.clanbite?.confirm ) {
			window.clanbite
				.confirm( message, {
					title: labels.confirmTitle,
					confirmLabel: labels.confirmOk,
					cancelLabel: labels.confirmCancel,
					context: 'notification',
				} )
				.then( ( answer ) => {
					if ( typeof restoreFocusTarget?.focus === 'function' ) {
						restoreFocusTarget.focus();
					}
					resolve( answer );
				} );
			return;
		}

		const uid = `clanbite-nb-confirm-${ Date.now() }`;

		const overlay = document.createElement( 'div' );
		overlay.className = 'clanbite-notification-bell__confirm-overlay';

		const dialog = document.createElement( 'div' );
		dialog.className = 'clanbite-notification-bell__confirm';
		dialog.setAttribute( 'role', 'alertdialog' );
		dialog.setAttribute( 'aria-modal', 'true' );
		dialog.setAttribute( 'aria-labelledby', `${ uid }-title` );
		dialog.setAttribute( 'aria-describedby', `${ uid }-desc` );

		const title = document.createElement( 'h2' );
		title.className = 'clanbite-notification-bell__confirm-title';
		title.id = `${ uid }-title`;
		title.textContent = labels.confirmTitle || 'Confirm action';

		const body = document.createElement( 'p' );
		body.className = 'clanbite-notification-bell__confirm-message';
		body.id = `${ uid }-desc`;
		body.textContent = message;

		const actionsRow = document.createElement( 'div' );
		actionsRow.className = 'clanbite-notification-bell__confirm-actions';

		const cancelBtn = document.createElement( 'button' );
		cancelBtn.type = 'button';
		cancelBtn.className =
			'clanbite-notification-bell__confirm-btn clanbite-notification-bell__confirm-btn--cancel';
		cancelBtn.textContent = labels.confirmCancel || 'Cancel';

		const okBtn = document.createElement( 'button' );
		okBtn.type = 'button';
		okBtn.className =
			'clanbite-notification-bell__confirm-btn clanbite-notification-bell__confirm-btn--ok';
		okBtn.textContent = labels.confirmOk || 'OK';

		const focusables = [ cancelBtn, okBtn ];

		function cleanup() {
			document.removeEventListener( 'keydown', onKeyDown, true );
			overlay.remove();
			if (
				restoreFocusTarget &&
				typeof restoreFocusTarget.focus === 'function'
			) {
				restoreFocusTarget.focus();
			}
		}

		function finish( value ) {
			cleanup();
			resolve( value );
		}

		function onKeyDown( event ) {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				event.stopPropagation();
				finish( false );
				return;
			}
			if ( event.key === 'Tab' ) {
				const active = overlay.ownerDocument.activeElement;
				const i = focusables.indexOf( active );
				if ( event.shiftKey ) {
					if ( i <= 0 ) {
						event.preventDefault();
						okBtn.focus();
					}
				} else if ( i === focusables.length - 1 ) {
					event.preventDefault();
					cancelBtn.focus();
				}
			}
		}

		cancelBtn.addEventListener( 'click', () => finish( false ) );
		okBtn.addEventListener( 'click', () => finish( true ) );
		overlay.addEventListener( 'click', ( event ) => {
			if ( event.target === overlay ) {
				finish( false );
			}
		} );

		actionsRow.append( cancelBtn, okBtn );
		dialog.append( title, body, actionsRow );
		overlay.append( dialog );
		document.body.append( overlay );

		document.addEventListener( 'keydown', onKeyDown, true );

		if ( window.wp?.a11y?.speak ) {
			window.wp.a11y.speak( message, 'assertive' );
		}

		window.requestAnimationFrame( () => {
			cancelBtn.focus();
		} );
	} );
}

/**
 * Show a popup through Clanbite's shared toast system (`clanbite.toasts`, loaded by this block's `render.php`).
 *
 * @param {string} message Toast message.
 * @param {string} type    Toast type ('info', 'success', 'error').
 */
function showToast( message, type = 'info' ) {
	/**
	 * Lets a handler show the toast itself. Return a truthy value after rendering to skip the shared popup.
	 *
	 * Prefer the shared `clanbite.toasts.*` filters (for example `clanbite.toasts.payload`) to change how every popup looks.
	 *
	 * @param {boolean} handled Default `false`.
	 * @param {string}  message Toast message.
	 * @param {string}  type    `info`, `success` or `error`.
	 */
	const handled = window.wp?.hooks?.applyFilters?.(
		'clanbite.notifications.showToast',
		false,
		message,
		type
	);

	if ( handled ) {
		return;
	}

	// Position, length and look come from Settings → Notifications → Popups.
	window.clanbite?.toasts?.show( {
		type,
		message,
		source: 'clanbite-notifications',
	} );
}

const { actions } = store( 'clanbite/notification-bell', {
	state: {
		get hasUnread() {
			const ctx = getContext();
			return ctx.unreadCount > 0;
		},
		// Accessible name for the bell trigger: includes the unread count, which the badge alone does not expose.
		get triggerLabel() {
			const ctx = getContext();
			const count = Number( ctx.unreadCount ) || 0;
			const unreadTemplate = ctx.i18n?.bellLabelUnread;
			if ( count > 0 && unreadTemplate ) {
				return unreadTemplate.replace( '%d', String( count ) );
			}
			return ctx.i18n?.bellLabel || 'Notifications';
		},
	},

	actions: {
		toggleDropdown() {
			// Do not stopPropagation: document click handlers on other header UI (e.g. user nav)
			// must see the bubble so they can close their popovers when this one opens.
			const ctx = getContext();
			if (
				! ctx.isOpen &&
				! allowPopupOpen( 'notification-bell', getElement().ref )
			) {
				return;
			}
			ctx.isOpen = ! ctx.isOpen;

			if ( ctx.isOpen ) {
				actions.loadNotifications();
			}
		},

		handleOutsideClick( event ) {
			const ctx = getContext();
			if ( ! ctx.isOpen ) {
				return;
			}

			const { ref } = getElement();
			if ( ref && ! ref.contains( event.target ) ) {
				ctx.isOpen = false;
			}
		},

		handleKeydown( event ) {
			const ctx = getContext();
			if ( event.key === 'Escape' && ctx.isOpen ) {
				const { ref } = getElement();
				const focusWasInside = !! ref?.contains(
					ref.ownerDocument.activeElement
				);
				ctx.isOpen = false;
				event.preventDefault();

				// Return focus to the bell, but only when focus was inside this widget.
				if ( focusWasInside ) {
					ref.querySelector(
						'.clanbite-notification-bell__trigger'
					)?.focus();
				}
			}
		},

		async loadNotifications() {
			const ctx = getContext();
			const { ref } = getElement();
			ctx.isLoading = true;

			try {
				const response = await restFetch( ctx.restUrl, ctx.nonce, {
					path: `notifications?per_page=${ ctx.dropdownCount }`,
				} );

				ctx.notifications = response.notifications || [];
				ctx.unreadCount = response.unread_count || 0;

				if ( ctx.notifications.length > 0 ) {
					ctx.lastId = ctx.notifications[ 0 ].id;
				}

				renderNotificationsList( ctx, ref );
			} catch ( error ) {
				// eslint-disable-next-line no-console -- surfaced for site owners; the bell keeps working
				console.error( 'Failed to load notifications:', error );
			} finally {
				ctx.isLoading = false;
			}
		},

		async markAllRead() {
			const ctx = getContext();
			const { ref } = getElement();

			try {
				await restFetch( ctx.restUrl, ctx.nonce, {
					path: 'notifications/read-all',
					method: 'POST',
				} );

				/**
				 * Fires after the member marked every notification as read.
				 */
				window.wp?.hooks?.doAction?.(
					'clanbite.notifications.allRead'
				);
				ctx.unreadCount = 0;
				ctx.notifications = ctx.notifications.map( ( n ) => ( {
					...n,
					is_read: true,
				} ) );

				renderNotificationsList( ctx, ref );
			} catch ( error ) {
				// eslint-disable-next-line no-console -- surfaced for site owners; the bell keeps working
				console.error( 'Failed to mark all as read:', error );
			}
		},

		async markRead( event ) {
			const notificationId = event.target.closest(
				'[data-notification-id]'
			)?.dataset?.notificationId;
			if ( ! notificationId ) {
				return;
			}

			const ctx = getContext();
			const { ref } = getElement();

			try {
				const response = await restFetch( ctx.restUrl, ctx.nonce, {
					path: `notifications/${ notificationId }/read`,
					method: 'POST',
				} );

				/**
				 * Fires after a notification was marked as read.
				 *
				 * @param {string} id Notification ID.
				 */
				window.wp?.hooks?.doAction?.(
					'clanbite.notifications.read',
					notificationId
				);
				ctx.unreadCount = response.unread_count || 0;

				const idx = ctx.notifications.findIndex(
					( n ) => n.id === parseInt( notificationId, 10 )
				);
				if ( idx !== -1 ) {
					ctx.notifications[ idx ].is_read = true;
				}

				renderNotificationsList( ctx, ref );
			} catch ( error ) {
				// eslint-disable-next-line no-console -- surfaced for site owners; the bell keeps working
				console.error( 'Failed to mark as read:', error );
			}
		},

		async executeAction( event ) {
			const button = event.target.closest( '[data-action]' );
			if ( ! button ) {
				return;
			}

			const notificationId = button.dataset.notificationId;
			const actionKey = button.dataset.action;
			const confirmMsg = button.dataset.confirm;

			if ( confirmMsg ) {
				const confirmed = await accessibleConfirm(
					confirmMsg,
					button,
					getContext()?.i18n
				);
				if ( ! confirmed ) {
					return;
				}
			}

			const ctx = getContext();
			const { ref } = getElement();
			button.disabled = true;

			try {
				const response = await restFetch( ctx.restUrl, ctx.nonce, {
					path: `notifications/${ notificationId }/action`,
					method: 'POST',
					data: { action: actionKey },
				} );

				/**
				 * Fires after the member answered a notification (such as accepting an invitation).
				 *
				 * @param {string} id     Notification ID.
				 * @param {string} action Action key.
				 * @param {Object} data   Server response.
				 */
				window.wp?.hooks?.doAction?.(
					'clanbite.notifications.actionCompleted',
					notificationId,
					actionKey,
					response
				);
				ctx.unreadCount = response.unread_count || 0;

				// Remove or update the notification.
				const idx = ctx.notifications.findIndex(
					( n ) => n.id === parseInt( notificationId, 10 )
				);
				if ( idx !== -1 ) {
					ctx.notifications[ idx ].is_actionable = false;
					ctx.notifications[ idx ].is_read = true;
					ctx.notifications[ idx ].status =
						response.status || 'dismissed';
				}

				renderNotificationsList( ctx, ref );

				// Show success message.
				if ( response.message ) {
					showToast( response.message, 'success' );
				}

				// Handle redirect if provided.
				if ( response.redirect ) {
					const next = safeHttpUrl( response.redirect );
					if ( next ) {
						window.location.assign( next );
					}
				}
			} catch ( error ) {
				// eslint-disable-next-line no-console -- surfaced for site owners; the bell keeps working
				console.error( 'Failed to execute action:', error );
				const failed = ctx.i18n?.actionFailed || '';
				// A network failure carries the browser's own wording ("Failed to fetch"): show the site's message instead.
				showToast(
					error instanceof TypeError
						? failed
						: error.message || failed,
					'error'
				);
			} finally {
				button.disabled = false;
			}
		},
	},

	callbacks: {
		// Runs reactively whenever `context.isOpen` changes (see `data-wp-watch` on the root).
		announcePopup() {
			const { ref } = getElement();
			announcePopup( 'notification-bell', !! getContext().isOpen, ref );
		},
		init() {
			const ctx = getContext();
			const { ref } = getElement();

			// Initialize notifications array if not set.
			if ( ! ctx.notifications ) {
				ctx.notifications = [];
			}

			// Store element reference for use in async callbacks.
			ctx._ref = ref;

			// Fetch initial count immediately.
			fetchInitialCount( ctx );

			/**
			 * Filter to provide alternative sync providers (e.g., WebSocket).
			 *
			 * Uses the same 'sync.providers' pattern as WordPress 7.0 RTC.
			 * Providers should implement: { subscribe( channel, callback ), unsubscribe( channel ) }
			 *
			 * @param {Array}  providers Array of sync provider objects.
			 * @param {string} channel   The channel name ('clanbite.notifications').
			 */
			// Instant delivery when a realtime transport is active: a signal on the person's own channel makes the bell check at once, and
			// while the connection is up the safety poll slows right down. Without one, nothing changes and the bell polls as usual.
			const realtime = window.clanbite?.realtime;
			const userChannel = window.clanbiteRealtime?.userChannel;
			if ( realtime && userChannel && ! ctx._realtimeBound ) {
				ctx._realtimeBound = true;
				realtime.on( userChannel, 'notification', () => {
					notificationPollNow?.();
				} );
				// Back online after a gap: catch up on what was missed.
				realtime.onStatus( ( state ) => {
					if ( state === 'connected' ) {
						notificationPollNow?.();
					}
				} );
			}

			const providers =
				window.wp?.hooks?.applyFilters?.(
					'sync.providers',
					[],
					'clanbite.notifications'
				) || [];
			const wsProvider = providers.find(
				( p ) => p && typeof p.subscribe === 'function'
			);

			if ( wsProvider ) {
				// Use WebSocket provider.
				ctx.syncProvider = wsProvider;
				initSyncProvider( ctx );
			} else {
				// Fall back to HTTP long polling.
				startPolling( ctx );
			}
		},

		/**
		 * Sync list markup when context.notifications changes (e.g. long poll) while dropdown is open.
		 */
		renderNotifications() {
			const ctx = getContext();
			if ( ! ctx.isOpen ) {
				return;
			}
			const { ref } = getElement();
			const root =
				ref?.closest?.( '.clanbite-notification-bell' ) || ctx._ref;
			renderNotificationsList( ctx, root );
		},
	},
} );

/**
 * Fetch initial notification count.
 *
 * @param {Object} ctx Context object.
 */
async function fetchInitialCount( ctx ) {
	try {
		const response = await restFetch( ctx.restUrl, ctx.nonce, {
			path: 'notifications/count',
		} );

		ctx.unreadCount = response.unread_count || 0;
		ctx.lastTimestamp = response.timestamp;
	} catch ( error ) {
		// Silently fail - the badge will just show the server-rendered count.
		// eslint-disable-next-line no-console -- surfaced for site owners; the bell keeps working
		console.error( 'Failed to fetch notification count:', error );
	}
}

// Slow the checks down while nobody is using the page.
const IDLE_AFTER_MS = 60000;
const IDLE_DELAY_MS = 30000;
let lastActivity = Date.now();

/**
 * How long to wait before the next check.
 *
 * @param {number}  wanted Delay the server asked for, in milliseconds.
 * @param {boolean} news   Whether this check brought new notifications.
 * @return {number} Delay in milliseconds.
 */
function pollDelay( wanted, news ) {
	const idle = ! news && Date.now() - lastActivity > IDLE_AFTER_MS;
	let delay = idle ? Math.max( wanted, IDLE_DELAY_MS ) : wanted;
	// A live realtime connection delivers new notifications itself; the poll is only a safety net.
	if ( window.clanbite?.realtime?.connected ) {
		delay = Math.max( delay, 60000 );
	}

	/**
	 * Filters the delay before the notification bell checks again.
	 *
	 * @param {number}                            delay  Milliseconds.
	 * @param {{ wanted: number, idle: boolean }} detail `wanted` is what the server asked for; `idle` is true after a minute without input.
	 */
	return (
		window.wp?.hooks?.applyFilters?.(
			'clanbite.notifications.pollDelay',
			delay,
			{ wanted, idle }
		) ?? delay
	);
}

/**
 * Start HTTP long polling for notifications.
 *
 * @param {Object} ctx Context object.
 */
function startPolling( ctx ) {
	if ( ! ctx._pollLifecycleBound ) {
		const schedulePollSoon = () => {
			if ( ctx.syncProviderActive ) {
				return;
			}
			if ( notificationPollTimer ) {
				clearTimeout( notificationPollTimer );
			}
			notificationPollTimer = setTimeout( poll, 50 );
		};

		document.addEventListener( 'visibilitychange', schedulePollSoon );
		window.addEventListener( 'online', schedulePollSoon );
		// Coming back after being idle checks straight away.
		const noteActivity = () => {
			const wasIdle = Date.now() - lastActivity > IDLE_AFTER_MS;
			lastActivity = Date.now();
			if ( wasIdle ) {
				schedulePollSoon();
			}
		};
		[ 'pointerdown', 'pointermove', 'keydown', 'scroll' ].forEach(
			( type ) =>
				window.addEventListener( type, noteActivity, { passive: true } )
		);
		ctx._pollLifecycleBound = true;
	}

	const poll = async () => {
		// Don't poll if sync provider is active.
		if ( ctx.syncProviderActive ) {
			return;
		}

		// Reduce background network work when the page is hidden or offline.
		if (
			document.hidden ||
			( typeof window.navigator !== 'undefined' &&
				! window.navigator.onLine )
		) {
			ctx.pollInterval = Math.max( ctx.pollInterval || 4000, 15000 );
			notificationPollTimer = setTimeout( poll, ctx.pollInterval );
			return;
		}

		try {
			const params = new URLSearchParams( {
				last_id: ctx.lastId || 0,
				timeout: 25,
			} );

			if ( ctx.lastTimestamp && ! ctx.lastId ) {
				params.set( 'since', ctx.lastTimestamp );
			}

			const response = await restFetch( ctx.restUrl, ctx.nonce, {
				path: `notifications/poll?${ params.toString() }`,
			} );

			// Update state with new notifications.
			if ( response.notifications && response.notifications.length > 0 ) {
				ctx.notifications = [
					...response.notifications,
					...( ctx.notifications || [] ),
				].slice( 0, ctx.dropdownCount );

				ctx.lastId = response.notifications[ 0 ].id;

				// Re-render if dropdown is open.
				if ( ctx.isOpen && ctx._ref ) {
					renderNotificationsList( ctx, ctx._ref );
				}

				/**
				 * Fires when a poll or WebSocket message delivers new notifications (not on polls with nothing new).
				 *
				 * For a signal on every successful poll, use `clanbite.notifications.polled` instead.
				 *
				 * @param {Array<Object>} notifications New notification objects, newest first (empty when the Points
				 *                                      companion mirrors a server-side change).
				 */
				window.wp?.hooks?.doAction?.(
					'clanbite.notifications.received',
					response.notifications
				);
			}

			ctx.unreadCount = response.unread_count ?? ctx.unreadCount;
			ctx.lastTimestamp = response.timestamp;
			ctx.pollInterval = pollDelay(
				response.next_poll || 4000,
				!! response.notifications?.length
			);
			ctx.authFailures = 0;

			/**
			 * Fires after each successful notification poll (HTTP or WebSocket) so other UI can sync on the same cadence.
			 *
			 * The Points companion also fires it with `transport: 'synthetic'` after it awards points for a button click.
			 *
			 * @param {{ transport: string, response: Object|null, payload: Object|null }} detail `transport` is `http`, `websocket` or `synthetic`; `response` is the poll REST JSON for `http`; `payload` is the message for `websocket`.
			 */
			window.wp?.hooks?.doAction?.(
				'clanbite.notifications.polled',
				notificationsPolledDetail( 'http', response, null )
			);
		} catch ( error ) {
			const status = error?.response?.status;
			if ( status === 401 || status === 403 ) {
				// An expired nonce or a signed-out visitor: get a fresh nonce once, then try again soon.
				const fresh =
					( ctx.authFailures || 0 ) < 3
						? await refreshRestNonce( ctx.restUrl )
						: '';
				ctx.authFailures = ( ctx.authFailures || 0 ) + 1;
				if ( fresh ) {
					ctx.nonce = fresh;
					ctx.pollInterval = 1000;
					notificationPollTimer = setTimeout(
						poll,
						ctx.pollInterval
					);
					return;
				}
				// No way back in (signed out): stop asking until the page is reloaded.
				return;
			}
			// Increase interval on error.
			ctx.pollInterval = Math.min( ctx.pollInterval * 2, 30000 );
			// eslint-disable-next-line no-console -- surfaced for site owners; the bell keeps working
			console.error( 'Notification poll failed:', error );
		}

		// Schedule next poll.
		notificationPollTimer = setTimeout( poll, ctx.pollInterval );
	};

	notificationPollNow = () => {
		if ( notificationPollTimer ) {
			clearTimeout( notificationPollTimer );
		}
		poll();
	};

	// Start polling immediately.
	poll();
}

/**
 * Build the object passed to `clanbite.notifications.polled` so consumers can read `response`
 * and `payload` uniformly (`null` when not applicable for that transport).
 *
 * @param {string}      transport `http`, `websocket`, or (when mirrored by extensions) `synthetic`.
 * @param {Object|null} response  Poll REST JSON when `transport === 'http'`, else null.
 * @param {Object|null} payload   WebSocket message when `transport === 'websocket'`, else null.
 * @return {{ transport: string, response: Object|null, payload: Object|null }} Detail object.
 */
function notificationsPolledDetail( transport, response, payload ) {
	return {
		transport,
		response: response ?? null,
		payload: payload ?? null,
	};
}

/**
 * Initialize WebSocket sync provider.
 *
 * @param {Object} ctx Context object.
 */
function initSyncProvider( ctx ) {
	const provider = ctx.syncProvider;

	if ( ! provider || typeof provider.subscribe !== 'function' ) {
		startPolling( ctx );
		return;
	}

	try {
		provider.subscribe( 'clanbite.notifications', ( data ) => {
			try {
				if ( data.type === 'notification' && data.notification ) {
					ctx.notifications = [
						data.notification,
						...( ctx.notifications || [] ),
					].slice( 0, ctx.dropdownCount );

					ctx.unreadCount = data.unread_count || ctx.unreadCount + 1;
					ctx.lastId = data.notification.id;

					if ( ctx.isOpen && ctx._ref ) {
						renderNotificationsList( ctx, ctx._ref );
					}

					window.wp?.hooks?.doAction?.(
						'clanbite.notifications.received',
						[ data.notification ]
					);
				} else if ( data.type === 'count' ) {
					ctx.unreadCount = data.unread_count || 0;
				}
			} catch ( handlerError ) {
				// eslint-disable-next-line no-console -- surfaced for site owners; the bell keeps working
				console.error(
					'Clanbite notification bell: WebSocket message handler error',
					handlerError
				);
			} finally {
				window.wp?.hooks?.doAction?.(
					'clanbite.notifications.polled',
					notificationsPolledDetail( 'websocket', null, data )
				);
			}
		} );

		ctx.syncProviderActive = true;
	} catch ( error ) {
		// eslint-disable-next-line no-console -- surfaced for site owners; the bell keeps working
		console.error( 'Failed to initialize sync provider:', error );
		startPolling( ctx );
	}
}
