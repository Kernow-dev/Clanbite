/**
 * Front end of the player, team and group lists: live search, sorting, "load more", infinite scroll and entry buttons.
 *
 * The server draws every entry (inc/lists/render.php); this only asks it for more and puts them in place.
 */
import {
	store,
	getContext,
	getElement,
	getConfig,
	withScope,
	withSyncEvent,
} from '@wordpress/interactivity';

const NS = 'clanbite/lists';
const searchTimers = new WeakMap();

const rootOf = ( element ) => element.closest( '.clanbite-entity-list' );

function* fetchPage( append ) {
	// Everything tied to the current scope is read before the first wait.
	const context = getContext();
	const { restUrl, nonce, error } = getConfig( NS );

	const request = ++context.request;
	const page = append ? context.page + 1 : 1;
	const url = new URL( restUrl, window.location.href );
	url.searchParams.set( 'payload', context.payload );
	url.searchParams.set( 'signature', context.signature );
	url.searchParams.set( 'page', String( page ) );
	url.searchParams.set( 'search', context.search );
	url.searchParams.set( 'sort', context.sort );

	context.isLoading = true;
	context.error = '';
	// The scope is only certain before the first wait.
	// eslint-disable-next-line @wordpress/no-unused-vars-before-return
	const root = rootOf( getElement().ref );

	try {
		const response = yield window.fetch( url.toString(), {
			credentials: 'same-origin',
			headers: nonce ? { 'X-WP-Nonce': nonce } : {},
		} );
		const body = yield response.json();
		// A newer search has been started: this answer is out of date.
		if ( request !== context.request ) {
			return;
		}
		if ( ! response.ok ) {
			throw new Error( body?.message || error );
		}

		const list = root.querySelector( '.clanbite-entity-list__items' );
		const before = list.children.length;
		const button = root.querySelector( '.clanbite-entity-list__load-more' );
		const hadFocus = button && button === root.ownerDocument.activeElement;

		if ( append ) {
			list.insertAdjacentHTML( 'beforeend', body.html );
		} else {
			list.innerHTML = body.html;
		}

		context.page = page;
		context.hasMore = !! body.hasMore;
		context.isEmpty = list.children.length === 0;
		context.countText = body.countText;
		context.announcement = body.countText;

		// The button is about to disappear: keep keyboard users where the new entries start.
		if ( hadFocus && ! body.hasMore ) {
			list.children[ before ]?.querySelector( 'a, button' )?.focus();
		}
	} catch ( failure ) {
		if ( request !== context.request ) {
			return;
		}
		context.error =
			failure instanceof SyntaxError ? error : failure.message || error;
	}
	context.isLoading = false;
}

const { actions } = store( NS, {
	actions: {
		*loadMore() {
			const context = getContext();
			if ( context.hasMore && ! context.isLoading ) {
				yield* fetchPage( true );
			}
		},

		*reload() {
			yield* fetchPage( false );
		},

		search( event ) {
			const context = getContext();
			const input = event.target;
			context.search = input.value.trim();
			window.clearTimeout( searchTimers.get( input ) );
			searchTimers.set(
				input,
				window.setTimeout(
					withScope( () => actions.reload() ),
					300
				)
			);
		},

		*sort( event ) {
			getContext().sort = event.target.value;
			yield* fetchPage( false );
		},

		itemAction: withSyncEvent( function* ( event ) {
			const button = event.target.closest(
				'[data-clanbite-list-action]'
			);
			if ( ! button ) {
				return;
			}
			event.preventDefault();

			const context = getContext();
			const root = rootOf( button );
			const { nonce, error } = getConfig( NS );
			const group = button.closest( '.clanbite-entity-list__actions' );
			const item = button.closest( '.clanbite-entity-list__item' );
			const buttons = group.querySelectorAll( 'button' );

			buttons.forEach( ( each ) => ( each.disabled = true ) );
			context.error = '';

			try {
				const response = yield window.fetch( button.dataset.url, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': nonce,
					},
					body: button.dataset.body,
				} );
				if ( ! response.ok ) {
					const body = yield response.json().catch( () => null );
					throw new Error( body?.message || error );
				}

				const result = yield response.json().catch( () => null );
				/**
				 * Fires after a list entry's button (such as follow or remove) succeeded.
				 *
				 * @param {string}      url    REST address that was written to.
				 * @param {HTMLElement} button The button.
				 * @param {Object}      result Server response.
				 */
				window.wp?.hooks?.doAction?.(
					'clanbite.list.actionCompleted',
					button.dataset.url,
					button,
					result
				);
				context.announcement = button.dataset.done;
				if ( button.dataset.remove === '1' ) {
					const list = item.parentElement;
					const neighbour =
						item.nextElementSibling || item.previousElementSibling;
					item.remove();
					context.isEmpty = list.children.length === 0;
					neighbour?.querySelector( 'a, button' )?.focus();
				} else {
					const done = root.ownerDocument.createElement( 'span' );
					done.className = 'clanbite-entity-list__done';
					done.textContent = button.dataset.done;
					group.replaceChildren( done );
				}
				// Let other scripts (counters, notification bell) catch up.
				root.dispatchEvent(
					new window.CustomEvent( 'clanbite:list-action', {
						bubbles: true,
						detail: { action: button.dataset.clanbiteListAction },
					} )
				);
			} catch ( failure ) {
				buttons.forEach( ( each ) => ( each.disabled = false ) );
				context.error = failure.message || error;
			}
		} ),
	},
	callbacks: {
		observe() {
			const element = getElement().ref;
			if ( ! ( 'IntersectionObserver' in window ) ) {
				return;
			}
			const load = withScope( () => actions.loadMore() );
			const observer = new window.IntersectionObserver(
				( entries ) => {
					if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
						load();
					}
				},
				{ rootMargin: '200px' }
			);
			observer.observe( element );
			return () => observer.disconnect();
		},
	},
} );
