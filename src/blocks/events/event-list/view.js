/**
 * Event list: REST-backed time filter and pagination (no full page reload).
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
const restFetch = ( url, options = {} ) => {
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

function esc( s ) {
	const d = document.createElement( 'div' );
	d.textContent = s;
	return d.innerHTML;
}

function formatStart( startsAt ) {
	if ( ! startsAt ) {
		return '';
	}
	const d = new Date( String( startsAt ).replace( ' ', 'T' ) + 'Z' );
	if ( Number.isNaN( d.getTime() ) ) {
		return '';
	}
	return (
		window.clanbite?.time?.format( d, { context: 'event' } ) ||
		d.toLocaleString( undefined, {
			dateStyle: 'medium',
			timeStyle: 'short',
		} )
	);
}

function renderItems( root, items, i18n ) {
	const ul = root.querySelector( '.clanbite-event-list' );
	if ( ! ul ) {
		return;
	}
	ul.innerHTML = '';
	const untitled = i18n.untitled || '';
	if ( ! items || ! items.length ) {
		const li = document.createElement( 'li' );
		li.className = 'clanbite-event-list__empty';
		li.textContent = i18n.noEvents || '';
		ul.appendChild( li );
		return;
	}
	items.forEach( ( row ) => {
		const li = document.createElement( 'li' );
		li.className = 'clanbite-event-list__item';
		const title = row.title || untitled;
		const label = formatStart( row.startsAt );
		const url = row.permalink || '';
		if ( url ) {
			li.innerHTML = `<a class="clanbite-event-list__title" href="${ esc(
				url
			) }">${ esc( title ) }</a>`;
		} else {
			li.innerHTML = `<span class="clanbite-event-list__title">${ esc(
				title
			) }</span>`;
		}
		if ( label ) {
			const p = document.createElement( 'p' );
			p.className = 'clanbite-event-list__meta';
			p.textContent = label;
			li.appendChild( p );
		}
		ul.appendChild( li );
	} );
}

async function apiList( ctx, query ) {
	const base = ctx.restUrl || '';
	const url = base.startsWith( 'http' )
		? new URL( base )
		: new URL( base, window.location.origin );
	Object.entries( query ).forEach( ( [ k, v ] ) => {
		if ( v !== undefined && v !== null && v !== '' ) {
			url.searchParams.set( k, String( v ) );
		}
	} );
	const res = await restFetch( url.toString(), {
		credentials: 'same-origin',
		headers: { 'X-WP-Nonce': ctx.nonce },
	} );
	if ( ! res.ok ) {
		const err = await res.json().catch( () => ( {} ) );
		throw new Error( err?.message || res.statusText );
	}
	return res.json();
}

const { state, actions } = store( 'clanbite-event-list', {
	state: {
		root: null,
		loading: false,
		errorMessage: '',
		page: 1,
		total: 0,
		perPage: 20,
		timeScope: 'all',
		pageLabel: '',
		get isLoading() {
			return Boolean( state.loading );
		},
		get totalPages() {
			const pp = Number( state.perPage ) || 20;
			const t = Number( state.total ) || 0;
			return Math.max( 1, Math.ceil( t / pp ) );
		},
		get showPagination() {
			if ( state.loading ) {
				return false;
			}
			return state.totalPages > 1;
		},
		get isFirstPage() {
			return state.page <= 1;
		},
		get isLastPage() {
			return state.page >= state.totalPages;
		},
	},
	callbacks: {
		init() {
			const { ref } = getElement();
			const root = ref?.closest( '.clanbite-event-list-wrap' );
			if ( ! root ) {
				return;
			}
			state.root = root;
			const ctx = getContext();
			const cap = Number( ctx.maxPerPage ) || 50;
			state.perPage = Math.min(
				cap,
				Math.max( 1, Number( ctx.perPage ) || 20 )
			);
			state.timeScope = 'all';
			state.page = 1;
			const timeSel = root.querySelector( '.clanbite-event-list__time' );
			if ( timeSel ) {
				timeSel.value = 'all';
			}
			if ( ctx.ssrHydrated ) {
				state.total = Number( ctx.ssrTotal ) || 0;
				state.loading = false;
				const tp = state.totalPages;
				const pfx = ( ctx.i18n || {} ).pageLabel || '';
				state.pageLabel = `${ pfx } ${ state.page } / ${ tp }`;
				return;
			}
			actions.fetchList();
		},
	},
	actions: {
		onTimeScopeChange( event ) {
			const el = event?.target;
			const v = el && 'value' in el ? String( el.value ) : 'all';
			state.timeScope = [ 'all', 'upcoming', 'past' ].includes( v )
				? v
				: 'all';
			state.page = 1;
			actions.fetchList();
		},
		prevPage() {
			if ( state.page <= 1 ) {
				return;
			}
			state.page -= 1;
			actions.fetchList();
		},
		nextPage() {
			if ( state.page >= state.totalPages ) {
				return;
			}
			state.page += 1;
			actions.fetchList();
		},
		async fetchList() {
			const root = state.root;
			if ( ! root ) {
				return;
			}
			const ctx = getContext();
			const i18n = ctx.i18n || {};
			state.loading = true;
			state.errorMessage = '';
			const order = state.timeScope === 'past' ? 'desc' : 'asc';
			const teamId = ctx.scope === 'team' ? Number( ctx.teamId ) || 0 : 0;
			const groupId =
				ctx.scope === 'group' ? Number( ctx.groupId ) || 0 : 0;
			const query = {
				page: state.page,
				per_page: state.perPage,
				time_scope: state.timeScope,
				order,
			};
			if ( teamId > 0 ) {
				query.team_id = teamId;
			}
			if ( groupId > 0 ) {
				query.group_id = groupId;
			}
			try {
				const data = await apiList( ctx, query );
				state.total = Number( data.total ) || 0;
				const items = Array.isArray( data.items ) ? data.items : [];
				renderItems( root, items, i18n );
				const tp = state.totalPages;
				const pfx = i18n.pageLabel || '';
				state.pageLabel = `${ pfx } ${ state.page } / ${ tp }`;
			} catch ( e ) {
				state.errorMessage = e?.message || i18n.error || '';
			} finally {
				state.loading = false;
			}
		},
	},
} );
