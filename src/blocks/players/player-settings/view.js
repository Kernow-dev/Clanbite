import { store, getElement } from '@wordpress/interactivity';

const parseArg = ( value ) => {
	try {
		return JSON.parse( value );
	} catch {
		return value;
	}
};

const parseMaybeJson = ( value, fallback = {} ) => {
	if ( ! value || typeof value !== 'string' ) {
		return fallback;
	}
	try {
		return JSON.parse( value );
	} catch {
		return fallback;
	}
};

const getPlayerSettingsConfig = () =>
	typeof window !== 'undefined' ? window.CLANBITEPLAYERSETTINGS || {} : {};

/**
 * Resolve admin-ajax URL from localized config; guards missing or malformed values.
 *
 * @return {string} Absolute or root-relative URL, or empty string when unusable.
 */
const resolvePlayerSettingsAjaxUrl = () => {
	const cfg = getPlayerSettingsConfig();
	if ( ! cfg || typeof cfg !== 'object' ) {
		return '';
	}
	const raw = cfg.ajax_url;
	if ( typeof raw !== 'string' ) {
		return '';
	}
	const trimmed = raw.trim();
	if ( ! trimmed ) {
		return '';
	}
	try {
		new URL( trimmed );
		return trimmed;
	} catch {
		try {
			if ( typeof window === 'undefined' || ! window.location?.origin ) {
				return '';
			}
			new URL( trimmed, window.location.origin );
			return trimmed;
		} catch {
			return '';
		}
	}
};

/**
 * Re-apply values to the settings form after save. Interactivity/Preact can reconcile the
 * hydrated tree when store state changes (isSaving, errors, toast) and reset controls to a
 * stale snapshot, which makes fields look empty even though the server persisted the payload.
 *
 * @param {HTMLElement} root    Player settings block root.
 * @param {Object}      payload Key/value map built for the save request (excludes action/nonce).
 * @return {void}
 */
const applyPlayerSettingsPayloadToFields = ( root, payload ) => {
	if ( ! root || ! payload || typeof payload !== 'object' ) {
		return;
	}

	const skip = new Set( [ 'nonce', 'action' ] );
	const radiosHandled = new Set();

	root.querySelectorAll( 'input, select, textarea' ).forEach( ( field ) => {
		if ( ! field.name || field.disabled || skip.has( field.name ) ) {
			return;
		}

		if ( field.type === 'file' ) {
			return;
		}

		if ( ! Object.prototype.hasOwnProperty.call( payload, field.name ) ) {
			return;
		}

		const raw = payload[ field.name ];

		if ( field.type === 'checkbox' ) {
			field.checked =
				raw === '1' || raw === 1 || raw === true || raw === 'true';
			return;
		}

		if ( field.type === 'radio' ) {
			if ( radiosHandled.has( field.name ) ) {
				return;
			}
			radiosHandled.add( field.name );
			const strVal = String( raw ?? '' );
			root.querySelectorAll( 'input[type="radio"]' ).forEach( ( r ) => {
				if ( r.name === field.name ) {
					r.checked = r.value === strVal;
				}
			} );
			return;
		}

		field.value = String( raw ?? '' );
	} );

	// Forums signature RTE: textarea is source of truth for save; mirror into contenteditable.
	root.querySelectorAll( '[data-clanbite-forum-signature-rte]' ).forEach(
		( rteRoot ) => {
			const ta = rteRoot.querySelector(
				'textarea[name="clanbite_forum_signature"]'
			);
			const ed = rteRoot.querySelector(
				'.clanbite-forums-board__rte-editor'
			);
			if (
				ta instanceof window.HTMLTextAreaElement &&
				ed instanceof window.HTMLElement
			) {
				ed.innerHTML = ta.value;
			}
		}
	);
};

/**
 * Bring the rest of the page up to date after the settings were saved: every copy of an avatar (with anything add-ons draw under
 * it), the profile cover, and the profile's text blocks. The page is read again from the server, so filters and privacy apply
 * exactly as they would on a reload, and only what changed is touched.
 */
// Counts refreshes, so a slow answer to an earlier save cannot overwrite a newer one.
let latestRefresh = 0;

async function refreshProfileOnPage() {
	const mine = ++latestRefresh;
	const response = await window.fetch( window.location.href, {
		credentials: 'same-origin',
		headers: { Accept: 'text/html' },
	} );
	if ( ! response.ok ) {
		return;
	}
	const markup = await response.text();
	if ( mine !== latestRefresh ) {
		return;
	}
	const fresh = new window.DOMParser().parseFromString( markup, 'text/html' );
	const pairs = ( selector ) => {
		const next = fresh.querySelectorAll( selector );
		return [ ...document.querySelectorAll( selector ) ].map(
			( element, index ) => [ element, next[ index ] ]
		);
	};
	const copy = ( from, to, names ) =>
		names.forEach( ( name ) => {
			const value = from.getAttribute( name );
			if ( value === to.getAttribute( name ) ) {
				return;
			}
			if ( value === null ) {
				to.removeAttribute( name );
			} else {
				to.setAttribute( name, value );
			}
		} );

	const ids = new Set(
		[
			...document.querySelectorAll(
				'[data-clanbite-avatar-type="player"]'
			),
		].map( ( element ) => element.dataset.clanbiteAvatarId )
	);
	ids.forEach( ( id ) => {
		pairs(
			`[data-clanbite-avatar-type="player"][data-clanbite-avatar-id="${ id }"]`
		).forEach( ( [ avatar, next ] ) => {
			if ( ! next ) {
				return;
			}
			const image = avatar.querySelector( 'img.clanbite-avatar__img' );
			const nextImage = next.querySelector( 'img.clanbite-avatar__img' );
			if ( image && nextImage ) {
				copy( nextImage, image, [ 'srcset', 'sizes', 'src' ] );
			}
			// What add-ons print under the picture, such as award badges.
			const extra = avatar.querySelector(
				':scope > .clanbite-avatar__awards'
			);
			const nextExtra = next.querySelector(
				':scope > .clanbite-avatar__awards'
			);
			if ( nextExtra ) {
				const node = document.importNode( nextExtra, true );
				if ( extra ) {
					extra.replaceWith( node );
				} else {
					avatar.append( node );
				}
			} else {
				extra?.remove();
			}
		} );
	} );

	pairs( '.clanbite-cover--player' ).forEach( ( [ cover, next ] ) => {
		const image = cover.querySelector( 'img.clanbite-cover__media' );
		const nextImage = next?.querySelector( 'img.clanbite-cover__media' );
		if ( image && nextImage ) {
			copy( next, cover, [ 'class' ] );
			copy( nextImage, image, [
				'class',
				'style',
				'srcset',
				'sizes',
				'src',
			] );
		}
	} );

	[
		'display-name',
		'handle',
		'tagline',
		'description',
		'city',
		'country',
		'website',
		'birthday',
		'social-links',
	].forEach( ( name ) => {
		pairs( `.wp-block-clanbite-player-${ name }` ).forEach(
			( [ block, next ] ) => {
				// Blocks the browser drives are left alone: replacing them would disconnect them.
				if (
					next &&
					! block.matches( '[data-wp-interactive]' ) &&
					! block.querySelector( '[data-wp-interactive]' ) &&
					block.innerHTML !== next.innerHTML
				) {
					block.replaceChildren(
						...Array.from( next.childNodes, ( node ) =>
							document.importNode( node, true )
						)
					);
				}
			}
		);
	} );
}

/**
 * @param {HTMLElement}                             root        Block root.
 * @param {{avatarUrl?: string, coverUrl?: string}} data        Success payload from AJAX.
 * @param {HTMLInputElement|null}                   avatarInput
 * @param {HTMLInputElement|null}                   coverInput
 */
/**
 * Show an image in an avatar or cover preview (an `<img>` inside the frame; older markup used a background image).
 *
 * @param {HTMLElement} preview Preview frame.
 * @param {string}      url     Image address.
 */
const setPreviewImage = ( preview, url ) => {
	const img = preview.querySelector( 'img' );
	if ( img instanceof window.HTMLImageElement ) {
		img.src = url;
	} else {
		preview.style.backgroundImage = `url(${ url })`;
	}
};

const updateAvatarCoverPreviewsAfterSave = (
	root,
	data,
	avatarInput,
	coverInput
) => {
	if ( ! root || ! data || typeof data !== 'object' ) {
		return;
	}

	if ( data.avatarUrl ) {
		const preview = root.querySelector( '.avatar-preview' );
		if ( preview instanceof window.HTMLElement ) {
			setPreviewImage( preview, data.avatarUrl );
		}
		if ( avatarInput ) {
			avatarInput.value = '';
		}
	}

	if ( data.coverUrl ) {
		const preview = root.querySelector( '.cover-preview' );
		if ( preview instanceof window.HTMLElement ) {
			setPreviewImage( preview, data.coverUrl );
		}
		if ( coverInput ) {
			coverInput.value = '';
		}
	}

	// Tell the avatar / cover position editor what is stored now (positions, whether a custom image exists).
	root.dispatchEvent(
		new CustomEvent( 'clanbite:player-settings-saved', {
			bubbles: true,
			detail: data,
		} )
	);
};

/**
 * @param {HTMLElement|null} root  Block root.
 * @param {string}           nav   Parent nav slug (e.g. profile).
 * @param {string}           panel Panel slug (e.g. profile-info).
 * @return {boolean} Whether both controls exist in the DOM.
 */
const playerSettingsRouteExistsInDom = ( root, nav, panel ) => {
	if ( ! root || ! nav || ! panel ) {
		return false;
	}
	const navHeader = root.querySelector(
		`.nav-item-header[aria-controls="${ nav }"]`
	);
	const panelBtn = root.querySelector(
		`.nav-sub-item[aria-controls="panel-${ panel }"]`
	);
	return Boolean( navHeader && panelBtn );
};

const parsePlayerSettingsRouteFromWindow = () => {
	const cfg = getPlayerSettingsConfig();
	const base = ( cfg.settings_url_base || '' ).replace( /\/$/, '' );
	if ( ! base || typeof window === 'undefined' ) {
		return { nav: null, panel: null };
	}
	try {
		const baseUrl = new URL( base, window.location.origin );
		const prefix = baseUrl.pathname.replace( /\/$/, '' );
		const path = window.location.pathname.replace( /\/$/, '' );
		if ( ! path.startsWith( prefix ) ) {
			return { nav: null, panel: null };
		}
		const rest = path.slice( prefix.length ).replace( /^\//, '' );
		if ( ! rest ) {
			return { nav: null, panel: null };
		}
		const parts = rest.split( '/' ).filter( Boolean );
		return { nav: parts[ 0 ] || null, panel: parts[ 1 ] || null };
	} catch {
		return { nav: null, panel: null };
	}
};

let playerSettingsPopstateBound = false;

const { state, actions } = store( 'clanbite-player-settings', {
	state: {
		root: null,
		activeNav: null,
		activePanel: null,
		isSaving: false,
		errors: {},

		/**
		 * Is the current parent nav element expanded.
		 *
		 * @return {boolean} True if current active nav is this element.
		 */
		get isThisNavExpanded() {
			const { attributes } = getElement();
			return this.activeNav === parseArg( attributes[ 'data-wp-args' ] );
		},

		/**
		 * Is the current child nav element expanded.
		 *
		 * @return {boolean} True if current active nav is this child element.
		 */
		get isNavExpanded() {
			const { attributes } = getElement();
			const isActive = this.activeNav === attributes.id;

			if ( state.root ) {
				const element = state.root.querySelector(
					`#${ attributes.id }`
				);
				if ( element ) {
					if ( isActive ) {
						// Open: set max-height to scrollHeight for smooth transition
						element.style.maxHeight = `${ element.scrollHeight }px`;
					} else {
						element.style.maxHeight = '0';
					}
				}
			}

			return isActive;
		},

		get isThisPanelActive() {
			const { attributes } = getElement();
			return (
				this.activePanel === parseArg( attributes[ 'data-wp-args' ] )
			);
		},

		get isPanelActive() {
			const { attributes } = getElement();
			return `panel-${ this.activePanel }` === attributes.id;
		},

		get isError() {
			const { attributes } = getElement();
			const name = attributes.name;

			if ( ! name ) {
				return false;
			}

			return name in this.errors;
		},

		get showError() {
			const { attributes } = getElement();
			const name = attributes[ 'data-wp-args' ];

			if ( ! name ) {
				return false;
			}

			return ! ( name in this.errors );
		},

		get errorMessage() {
			const { attributes } = getElement();
			const name = attributes[ 'data-wp-args' ];

			if ( ! name ) {
				return null;
			}

			if ( this.errors && name in this.errors ) {
				return this.errors[ name ];
			}

			return null;
		},
	},

	actions: {
		toggleNav() {
			const { ref } = getElement();
			const navId = parseArg(
				ref?.attributes?.[ 'data-wp-args' ]?.value ?? ''
			);

			if ( ! navId ) {
				return;
			}

			if ( state.activeNav === navId ) {
				state.activeNav = null;
				return;
			}

			state.activeNav = navId;
			const navItem = ref.closest( '.nav-item' );
			const firstSub = navItem?.querySelector( '.nav-sub-item' );
			const firstPanel = firstSub
				?.getAttribute( 'aria-controls' )
				?.replace( /^panel-/, '' );
			if ( firstPanel ) {
				state.activePanel = firstPanel;
			}
			pushPlayerSettingsUrl();
		},

		showPanel() {
			const { ref } = getElement();
			const panelId = parseArg(
				ref?.attributes?.[ 'data-wp-args' ]?.value ?? ''
			);

			if ( ! panelId ) {
				return;
			}

			const navItem = ref.closest( '.nav-item' );
			const navHeader = navItem?.querySelector( '.nav-item-header' );
			const navId = navHeader?.getAttribute( 'aria-controls' );
			if ( navId ) {
				state.activeNav = navId;
			}
			state.activePanel = panelId;
			pushPlayerSettingsUrl();
		},

		selectAvatar() {
			const avatarInput = state.root.querySelector(
				'input[name="profile_avatar"]'
			);

			if ( avatarInput ) {
				avatarInput.click();
			}
		},

		updateAvatar( event ) {
			const file = event.target.files[ 0 ];
			if ( ! file ) {
				return;
			}

			// Only allow image files
			if ( ! [ 'image/png', 'image/jpeg' ].includes( file.type ) ) {
				// eslint-disable-next-line no-alert -- native message for a rejected file type.
				window.alert( 'Only PNG or JPEG allowed.' );
				return;
			}

			// Find the avatar preview inside this block
			const preview = state.root.querySelector( '.avatar-preview' );
			if ( ! preview ) {
				return;
			}

			// The position editor script (change listener) refreshes the preview image; this keeps older markup working.
			if ( ! preview.querySelector( 'img' ) ) {
				preview.style.backgroundImage = `url(${ URL.createObjectURL(
					file
				) })`;
			}
		},

		selectCover() {
			const coverInput = state.root.querySelector(
				'input[name="profile_cover"]'
			);

			if ( coverInput ) {
				coverInput.click();
			}
		},

		updateCover( event ) {
			const file = event.target.files[ 0 ];
			if ( ! file ) {
				return;
			}

			// Only allow image files
			if ( ! [ 'image/png', 'image/jpeg' ].includes( file.type ) ) {
				// eslint-disable-next-line no-alert -- native message for a rejected file type.
				window.alert( 'Only PNG or JPEG allowed.' );
				return;
			}

			// Find the cover preview inside this block
			const preview = state.root.querySelector( '.cover-preview' );
			if ( ! preview ) {
				return;
			}

			if ( ! preview.querySelector( 'img' ) ) {
				preview.style.backgroundImage = `url(${ URL.createObjectURL(
					file
				) })`;
			}
		},

		/**
		 * Show a popup through Clanbite's shared toast system (position, length and look are site-wide settings).
		 *
		 * @param {Object} options         Toast options.
		 * @param {string} options.type    `success` (default), `error`, `warning` or `info`.
		 * @param {string} options.message Plain text.
		 */
		showToast( { type = 'success', message = '' } ) {
			window.clanbite?.toasts?.show( {
				type,
				message,
				source: 'clanbite-players',
			} );
		},

		async save() {
			if ( ! state.root ) {
				return;
			}

			const { ref } = getElement();

			// Grab the nonce from the hidden field
			const nonceInput = state.root.querySelector(
				'input[name="_clanbite_profile_settings_save_nonce"]'
			);

			const ajaxUrl = resolvePlayerSettingsAjaxUrl();

			if ( ! nonceInput || ! ajaxUrl ) {
				ref.classList.remove( 'saving' );
				ref.classList.add( 'error' );
				actions.showToast( {
					type: 'error',
					message: state.messages?.badUrl,
				} );
				return;
			}

			/*
			 * Read all field values before touching reactive store state (`state.isSaving`, etc.).
			 * Updating the Interactivity store first can trigger a Preact pass that reconciles
			 * the hydrated tree back toward the server snapshot and resets form controls, so
			 * values edited on other tabs (e.g. Social Networks) would be lost on save.
			 */
			const fields = state.root.querySelectorAll(
				'input, select, textarea'
			);

			const data = {};

			fields.forEach( ( field ) => {
				if ( ! field.name || field.disabled ) {
					return;
				}

				if ( field.type === 'checkbox' ) {
					data[ field.name ] = field.checked ? '1' : '0';
				} else if ( field.type === 'radio' ) {
					if ( field.checked ) {
						data[ field.name ] = field.value;
					}
				} else if ( field.type !== 'file' ) {
					data[ field.name ] = field.value;
				}
			} );

			data.nonce = nonceInput.value;

			data.action = 'clanbite_save_player_settings';

			const formData = new FormData();
			for ( const key in data ) {
				formData.append( key, data[ key ] );
			}

			// Add files directly from inputs
			const avatarInput = state.root.querySelector(
				'input[name="profile_avatar"]'
			);
			const coverInput = state.root.querySelector(
				'input[name="profile_cover"]'
			);

			if ( avatarInput && avatarInput.files[ 0 ] ) {
				formData.append( 'profile_avatar', avatarInput.files[ 0 ] );
			}

			if ( coverInput && coverInput.files[ 0 ] ) {
				formData.append( 'profile_cover', coverInput.files[ 0 ] );
			}

			state.isSaving = true;
			ref.classList.remove( 'saved' );
			ref.classList.remove( 'error' );
			ref.classList.add( 'saving' );

			// Large pictures: a smaller copy travels with the untouched original.
			for ( const name of [ 'profile_avatar', 'profile_cover' ] ) {
				const chosen = formData.get( name );
				if ( chosen?.size ) {
					await window.clanbite?.images?.append(
						formData,
						name,
						chosen
					);
				}
			}

			try {
				const res = await fetch( ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData,
				} );

				const json = await res.json();

				ref.classList.remove( 'saving' );

				if ( json.success ) {
					ref.classList.add( 'saved' );
					state.errors = {};
					actions.showToast( {
						type: 'success',
						message: state.messages?.saved,
					} );
					/*
					 * Re-apply after store/toast updates: those can trigger another Preact pass
					 * that resets inputs; microtask runs after the current render flush.
					 */
					const rootEl = state.root;
					const fieldSnapshot = data;
					const mediaPayload =
						json.data && typeof json.data === 'object'
							? json.data
							: {};
					queueMicrotask( () => {
						applyPlayerSettingsPayloadToFields(
							rootEl,
							fieldSnapshot
						);
						updateAvatarCoverPreviewsAfterSave(
							rootEl,
							mediaPayload,
							avatarInput,
							coverInput
						);
						/**
						 * Fires after the signed-in member saved their player settings.
						 *
						 * @param {Object} fields Field names and values that were sent.
						 * @param {Object} result Server response data (such as new avatar and cover addresses).
						 */
						window.wp?.hooks?.doAction?.(
							'clanbite.playerSettings.saved',
							fieldSnapshot,
							mediaPayload
						);
						refreshProfileOnPage().catch( () => {} );
					} );
				} else {
					ref.classList.add( 'error' );
					state.errors = json?.data?.errors;
					actions.showToast( {
						type: 'error',
						message: state.messages?.saveFailed,
					} );
				}
			} catch ( err ) {
				ref.classList.remove( 'saving' );
				ref.classList.add( 'error' );
				actions.showToast( {
					type: 'error',
					message: state.messages?.networkError,
				} );
				state.errors = {};
				// eslint-disable-next-line no-console -- surfaced for site owners when saving fails.
				console.error( 'Save failed', err );
			} finally {
				state.isSaving = false;
			}
		},

		/**
		 * Generic action endpoint for plugin-provided controls inside player settings.
		 *
		 * Supported data attributes on the clicked element:
		 * - data-clanbite-action-url (required)
		 * - data-clanbite-action-method (default POST)
		 * - data-clanbite-action-body (JSON string, optional)
		 * - data-clanbite-action-confirm (optional confirmation text)
		 * - data-clanbite-action-remove-closest (CSS selector to remove on success)
		 * - data-clanbite-action-reload (any value: load the page again after success, for lists the server draws)
		 * - data-clanbite-action-success-message / data-clanbite-action-error-message
		 *
		 * @param {Event} event Click event on the element that carries the action attributes.
		 */
		async runPluginAction( event ) {
			event.preventDefault();
			const { ref } = getElement();
			if ( ! ref ) {
				return;
			}

			const actionUrl = ref.getAttribute( 'data-clanbite-action-url' );
			if ( ! actionUrl ) {
				return;
			}

			const confirmMsg = ref.getAttribute(
				'data-clanbite-action-confirm'
			);
			// eslint-disable-next-line no-alert -- the action asked for a native confirmation (data-clanbite-action-confirm).
			if ( confirmMsg && ! window.confirm( confirmMsg ) ) {
				return;
			}

			const method =
				( ref.getAttribute( 'data-clanbite-action-method' ) || 'POST' )
					.toUpperCase()
					.trim() || 'POST';
			const bodyRaw =
				ref.getAttribute( 'data-clanbite-action-body' ) || '';
			const bodyObj = parseMaybeJson( bodyRaw, {} );
			const successMsg =
				ref.getAttribute( 'data-clanbite-action-success-message' ) ||
				'Action completed.';
			const errorMsg =
				ref.getAttribute( 'data-clanbite-action-error-message' ) ||
				'Could not complete this action.';
			const removeSelector =
				ref.getAttribute( 'data-clanbite-action-remove-closest' ) || '';

			const restNonce = window.CLANBITEPLAYERSETTINGS?.rest_nonce || '';
			ref.disabled = true;
			try {
				const response = await fetch( actionUrl, {
					method,
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						...( restNonce ? { 'X-WP-Nonce': restNonce } : {} ),
					},
					body:
						method === 'GET' || method === 'HEAD'
							? undefined
							: JSON.stringify( bodyObj ),
				} );
				if ( ! response.ok ) {
					actions.showToast( {
						type: 'error',
						message: errorMsg,
					} );
					ref.disabled = false;
					return;
				}

				/**
				 * Fires after a plugin's button in player settings (`data-clanbite-action-url`) succeeded.
				 *
				 * @param {string}      url    REST address that was written to.
				 * @param {string}      method HTTP method.
				 * @param {HTMLElement} button The button.
				 */
				window.wp?.hooks?.doAction?.(
					'clanbite.playerSettings.actionCompleted',
					actionUrl,
					method,
					ref
				);

				if ( removeSelector ) {
					const row = ref.closest( removeSelector );
					if ( row ) {
						row.remove();
					}
				}
				actions.showToast( {
					type: 'success',
					message: successMsg,
				} );
				if ( ref.getAttribute( 'data-clanbite-action-reload' ) ) {
					// Long enough to read the message.
					window.setTimeout( () => window.location.reload(), 1200 );
				}
			} catch {
				actions.showToast( {
					type: 'error',
					message: errorMsg,
				} );
				ref.disabled = false;
			}
		},
	},

	callbacks: {
		init() {
			const { ref } = getElement();

			if ( ! ref ) {
				return;
			}

			state.root = ref;

			if ( ! playerSettingsPopstateBound ) {
				playerSettingsPopstateBound = true;
				window.addEventListener( 'popstate', () => {
					if ( ! state.root ) {
						return;
					}
					const cfg = getPlayerSettingsConfig();
					if ( ! cfg.settings_url_base ) {
						return;
					}
					const { nav, panel } = parsePlayerSettingsRouteFromWindow();
					if (
						nav &&
						panel &&
						playerSettingsRouteExistsInDom( state.root, nav, panel )
					) {
						state.activeNav = nav;
						state.activePanel = panel;
						return;
					}
					const firstNav = state.root.querySelector( '.nav-item' );
					const navButton =
						firstNav?.querySelector( '.nav-item-header' );
					const subItem = firstNav?.querySelector( '.nav-sub-item' );
					const navId = navButton?.getAttribute( 'aria-controls' );
					const panelId = subItem
						?.getAttribute( 'aria-controls' )
						?.replace( /^panel-/, '' );
					if ( navId && panelId ) {
						state.activeNav = navId;
						state.activePanel = panelId;
					}
				} );
			}

			const cfg = getPlayerSettingsConfig();
			let nav = cfg.settings_initial_nav || '';
			let panel = cfg.settings_initial_panel || '';

			if ( ! nav || ! panel ) {
				const parsed = parsePlayerSettingsRouteFromWindow();
				if ( parsed.nav && parsed.panel ) {
					nav = parsed.nav;
					panel = parsed.panel;
				}
			}

			if (
				nav &&
				panel &&
				playerSettingsRouteExistsInDom( ref, nav, panel )
			) {
				state.activeNav = nav;
				state.activePanel = panel;
				replacePlayerSettingsUrl();
				return;
			}

			const firstNav = ref.querySelector( '.nav-item' );

			if ( ! firstNav ) {
				return;
			}

			const navButton = firstNav.querySelector( '.nav-item-header' );
			const subItem = firstNav.querySelector( '.nav-sub-item' );

			if ( ! navButton || ! subItem ) {
				return;
			}

			const navId = navButton.getAttribute( 'aria-controls' );
			const panelId = subItem
				.getAttribute( 'aria-controls' )
				?.replace( 'panel-', '' );

			if ( navId && panelId ) {
				state.activeNav = navId;
				state.activePanel = panelId;
				replacePlayerSettingsUrl();
			}
		},
	},
} );

const replacePlayerSettingsUrl = () => {
	const cfg = getPlayerSettingsConfig();
	const base = ( cfg.settings_url_base || '' ).replace( /\/$/, '' );
	if ( ! base || ! state.activeNav || ! state.activePanel ) {
		return;
	}
	const path = `${ base }/${ state.activeNav }/${ state.activePanel }/`;
	const url = new URL( path, window.location.origin );
	if (
		window.location.pathname.replace( /\/$/, '' ) !==
		url.pathname.replace( /\/$/, '' )
	) {
		window.history.replaceState(
			{ clanbitePlayerSettings: true },
			'',
			url
		);
	}
};

const pushPlayerSettingsUrl = () => {
	const cfg = getPlayerSettingsConfig();
	const base = ( cfg.settings_url_base || '' ).replace( /\/$/, '' );
	if ( ! base || ! state.activeNav || ! state.activePanel ) {
		return;
	}
	const path = `${ base }/${ state.activeNav }/${ state.activePanel }/`;
	const url = new URL( path, window.location.origin );
	if (
		window.location.pathname.replace( /\/$/, '' ) !==
		url.pathname.replace( /\/$/, '' )
	) {
		window.history.pushState( { clanbitePlayerSettings: true }, '', url );
	}
};
