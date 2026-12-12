/**
 * The shared "⋯" action menu (behaviour).
 *
 * One delegated handler serves every menu on the page, including ones an Interactivity template or a fetch adds later. A menu is
 * `[data-clanbite-menu]` with a `[data-clanbite-menu-trigger]` button and a `[data-clanbite-menu-list]` list whose entries carry
 * `data-clanbite-menu-item="id"` (see `clanbite_render_action_menu()` in PHP, or `clanbite.menus.render()` here).
 *
 * Picking an entry fires the browser action `clanbite.menu.picked` and a bubbling `clanbite-menu-pick` event on the menu, both with
 * `{ id, context, objectType, objectId, host, item }`: listen for either instead of writing a dropdown.
 *
 * @param {Object} wp WordPress browser packages.
 */
( function ( wp ) {
	'use strict';

	const hooks = wp.hooks;
	const i18n = wp.i18n || { __: ( text ) => text };
	const ENABLED_ITEM =
		'[data-clanbite-menu-item]:not(:disabled):not([aria-disabled="true"])';
	let counter = 0;

	const trigger = ( host ) =>
		host.querySelector( '[data-clanbite-menu-trigger]' );
	const list = ( host ) => host.querySelector( '[data-clanbite-menu-list]' );
	// An entry a template hid (its `li` is `hidden`) is not one to land on.
	const visibleItems = ( host ) =>
		[ ...list( host ).querySelectorAll( ENABLED_ITEM ) ].filter(
			( item ) =>
				! item.closest( '[hidden]:not([data-clanbite-menu-list])' )
		);
	const isOpen = ( host ) => {
		const l = list( host );
		return !! l && ! l.hidden;
	};

	/**
	 * Close one menu.
	 *
	 * @param {HTMLElement} host      The menu.
	 * @param {boolean}     giveFocus Whether to put focus back on its trigger.
	 */
	function close( host, giveFocus = false ) {
		const l = list( host );
		if ( ! l || l.hidden ) {
			return;
		}
		l.hidden = true;
		const t = trigger( host );
		t?.setAttribute( 'aria-expanded', 'false' );
		if ( giveFocus ) {
			t?.focus();
		}
	}

	/**
	 * Close every open menu, except one.
	 *
	 * @param {HTMLElement|null} except A menu to leave open.
	 */
	function closeAll( except = null ) {
		document
			.querySelectorAll( '[data-clanbite-menu]' )
			.forEach( ( host ) => {
				if ( host !== except ) {
					close( host );
				}
			} );
	}

	/**
	 * Open one menu (closing the others) and focus its first entry.
	 *
	 * @param {HTMLElement} host    The menu.
	 * @param {boolean}     focusIn Whether to move focus to the first entry.
	 */
	function open( host, focusIn = true ) {
		const l = list( host );
		if ( ! l ) {
			return;
		}
		const popup = l.getAttribute( 'data-clanbite-popup' ) || 'action-menu';
		if (
			window.clanbite?.popups?.allowOpen &&
			! window.clanbite.popups.allowOpen( popup, host )
		) {
			return;
		}
		closeAll( host );
		l.hidden = false;
		trigger( host )?.setAttribute( 'aria-expanded', 'true' );
		if ( focusIn ) {
			visibleItems( host )[ 0 ]?.focus();
		}
	}

	/**
	 * What a pick says, for listeners.
	 *
	 * @param {HTMLElement} host The menu.
	 * @param {HTMLElement} item The chosen entry.
	 * @return {Object} The detail.
	 */
	function detailOf( host, item ) {
		return {
			id: item.getAttribute( 'data-clanbite-menu-item' ) || '',
			context: host.getAttribute( 'data-clanbite-menu-context' ) || '',
			objectType:
				host.getAttribute( 'data-clanbite-menu-object-type' ) || '',
			objectId:
				Number( host.getAttribute( 'data-clanbite-menu-object-id' ) ) ||
				0,
			host,
			item,
		};
	}

	/**
	 * Move focus between the entries.
	 *
	 * @param {HTMLElement} host The menu.
	 * @param {number}      step 1, -1, or 0 with `edge`.
	 * @param {string}      edge `first` or `last` to jump.
	 */
	function move( host, step, edge = '' ) {
		const items = visibleItems( host );
		if ( ! items.length ) {
			return;
		}
		let next = 0;
		if ( edge === 'last' ) {
			next = items.length - 1;
		} else if ( edge !== 'first' ) {
			const at = items.indexOf( host.ownerDocument.activeElement );
			next = ( at + step + items.length ) % items.length;
		}
		items[ next ].focus();
	}

	// Capture phase: a handler that stops the click from bubbling (many Interactivity actions do) cannot leave a menu open.
	document.addEventListener(
		'click',
		( event ) => {
			const target = event.target;
			const toggle = target.closest?.( '[data-clanbite-menu-trigger]' );
			if ( toggle ) {
				const host = toggle.closest( '[data-clanbite-menu]' );
				if ( host ) {
					event.preventDefault();
					if ( isOpen( host ) ) {
						close( host );
					} else {
						open( host, false );
					}
				}
				return;
			}
			const item = target.closest?.( ENABLED_ITEM );
			const host = item?.closest( '[data-clanbite-menu]' );
			if ( item && host ) {
				const detail = detailOf( host, item );
				if ( item.tagName !== 'A' ) {
					event.preventDefault();
				}
				close( host, true );
				/**
				 * Fires when someone picks an entry of a "⋯" menu.
				 *
				 * @param {string} id     The entry's ID.
				 * @param {Object} detail `{ id, context, objectType, objectId, host, item }`.
				 */
				hooks?.doAction?.( 'clanbite.menu.picked', detail.id, detail );
				host.dispatchEvent(
					new CustomEvent( 'clanbite-menu-pick', {
						bubbles: true,
						detail,
					} )
				);
				return;
			}
			if ( ! target.closest?.( '[data-clanbite-menu]' ) ) {
				closeAll();
			}
		},
		true
	);

	document.addEventListener( 'keydown', ( event ) => {
		const host = event.target.closest?.( '[data-clanbite-menu]' );
		if ( ! host ) {
			// Focus is elsewhere (the menu was opened by touch or a script): Escape still closes whichever is open.
			if ( event.key === 'Escape' ) {
				const openHost = [
					...document.querySelectorAll( '[data-clanbite-menu]' ),
				].find( isOpen );
				if ( openHost ) {
					close( openHost, true );
				}
			}
			return;
		}
		const onTrigger = !! event.target.closest(
			'[data-clanbite-menu-trigger]'
		);
		if ( event.key === 'Escape' && isOpen( host ) ) {
			event.preventDefault();
			event.stopPropagation();
			close( host, true );
		} else if ( event.key === 'Tab' && isOpen( host ) ) {
			close( host );
		} else if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
			event.preventDefault();
			if ( ! isOpen( host ) ) {
				open( host );
				if ( event.key === 'ArrowUp' ) {
					move( host, 0, 'last' );
				}
			} else if ( ! onTrigger ) {
				move( host, event.key === 'ArrowDown' ? 1 : -1 );
			} else {
				move( host, 0, event.key === 'ArrowDown' ? 'first' : 'last' );
			}
		} else if (
			( event.key === 'Home' || event.key === 'End' ) &&
			isOpen( host ) &&
			! onTrigger
		) {
			event.preventDefault();
			move( host, 0, event.key === 'Home' ? 'first' : 'last' );
		}
	} );

	/**
	 * Build a menu in the browser, for entries that arrive later.
	 *
	 * @param {Array}  items Entries: `{ id, label, enabled, variant, url }`.
	 * @param {Object} args  `{ context, objectType, objectId, label, align, className }`.
	 * @return {HTMLElement|null} The menu, or null when there is nothing to offer.
	 */
	function render( items, args = {} ) {
		/**
		 * Filters the entries of a menu built in the browser.
		 *
		 * @param {Array}  items The entries.
		 * @param {Object} args  How the menu was asked for.
		 */
		const entries = (
			hooks?.applyFilters?.( 'clanbite.menu.items', items, args ) ?? items
		).filter( ( i ) => i && i.id && i.label );
		if ( ! entries.length ) {
			return null;
		}
		const id = `clanbite-menu-js-${ ++counter }`;
		const host = document.createElement( 'span' );
		host.className = [
			'clanbite-menu',
			args.context ? `is-${ args.context }` : '',
			args.align === 'start' ? 'is-align-start' : '',
			args.className || '',
		]
			.filter( Boolean )
			.join( ' ' );
		host.setAttribute( 'data-clanbite-menu', '1' );
		host.setAttribute( 'data-clanbite-menu-context', args.context || '' );
		host.setAttribute(
			'data-clanbite-menu-object-type',
			args.objectType || ''
		);
		host.setAttribute(
			'data-clanbite-menu-object-id',
			String( args.objectId || 0 )
		);
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'clanbite-menu__trigger';
		button.setAttribute( 'aria-haspopup', 'menu' );
		button.setAttribute( 'aria-expanded', 'false' );
		button.setAttribute( 'aria-controls', id );
		button.setAttribute(
			'aria-label',
			args.label || i18n.__( 'More actions', 'clanbite' )
		);
		button.setAttribute( 'data-clanbite-menu-trigger', '1' );
		button.innerHTML = '<span aria-hidden="true">&#8942;</span>';
		const ul = document.createElement( 'ul' );
		ul.className = 'clanbite-menu__list';
		ul.id = id;
		ul.setAttribute( 'role', 'menu' );
		ul.setAttribute( 'data-clanbite-popup', 'action-menu' );
		ul.setAttribute( 'data-clanbite-menu-list', '1' );
		ul.hidden = true;
		entries.forEach( ( entry ) => {
			const li = document.createElement( 'li' );
			li.setAttribute( 'role', 'none' );
			const link =
				!! entry.url &&
				entry.enabled !== false &&
				/^https?:/i.test( entry.url );
			const el = document.createElement( link ? 'a' : 'button' );
			if ( link ) {
				el.href = entry.url;
			} else {
				el.type = 'button';
				if ( entry.enabled === false ) {
					el.disabled = true;
					el.setAttribute( 'aria-disabled', 'true' );
				}
			}
			el.setAttribute( 'role', 'menuitem' );
			el.className =
				'clanbite-menu__item' +
				( entry.variant === 'danger'
					? ' clanbite-menu__item--danger'
					: '' );
			el.setAttribute( 'data-clanbite-menu-item', entry.id );
			el.textContent = entry.label;
			li.append( el );
			ul.append( li );
		} );
		host.append( button, ul );
		return host;
	}

	const api = { open, close, closeAll, render };
	window.clanbite = window.clanbite || {};
	window.clanbite.menus = api;
	window.clanbite.components?.register( 'action-menu', api );
} )( window.wp || {} );
