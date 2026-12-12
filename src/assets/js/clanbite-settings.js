/**
 * The shared settings screen (behaviour).
 *
 * A section with a Save button is a `[data-clanbite-settings-form]`. Submitting it sends the fields to
 * `POST clanbite/v1/settings/{screen}/{object_id}/{section}` through `wp.apiFetch` and shows what the server answered in the panel's
 * notice. Without this script the form posts to `admin-post.php` and comes back with the same message: nothing depends on it.
 *
 * @param {Object} wp WordPress browser packages.
 */
( function ( wp ) {
	'use strict';

	const hooks = wp.hooks;
	const i18n = wp.i18n || { __: ( text ) => text };

	/**
	 * Say something in the panel.
	 *
	 * @param {HTMLElement} panel   The panel.
	 * @param {string}      message What to say.
	 * @param {string}      type    `success` or `error`.
	 */
	function notify( panel, message, type ) {
		const box = panel.querySelector( '[data-clanbite-settings-notice]' );
		if ( ! box ) {
			return;
		}
		box.textContent = message;
		box.classList.remove( 'is-success', 'is-error' );
		box.classList.add( type === 'error' ? 'is-error' : 'is-success' );
		box.hidden = false;
		box.scrollIntoView?.( { block: 'nearest' } );
	}

	document.addEventListener( 'submit', async ( event ) => {
		const form = event.target.closest?.( '[data-clanbite-settings-form]' );
		if ( ! form || ! wp.apiFetch ) {
			return;
		}
		event.preventDefault();
		const panel = form.closest( '[data-clanbite-settings-panel]' ) || form;
		const { screen, objectId, section } = form.dataset;
		const button = form.querySelector( 'button[type="submit"]' );
		if ( button ) {
			button.disabled = true;
		}
		const sent = new window.FormData( form );
		if ( form.hasAttribute( 'data-clanbite-checkbox-zero' ) ) {
			// Some save code reads a missing field as "leave it", so an unticked box says so with a 0.
			form.querySelectorAll( 'input[type="checkbox"][name]' ).forEach(
				( box ) => {
					if (
						! box.checked &&
						! box.name.endsWith( '[]' ) &&
						! sent.has( box.name )
					) {
						sent.append( box.name, '0' );
					}
				}
			);
		}
		/**
		 * Filters the fields a settings section sends when it is saved.
		 *
		 * @param {FormData}    data    The fields.
		 * @param {string}      screen  Screen ID (`team`, `group`…).
		 * @param {string}      section Section ID.
		 * @param {HTMLElement} form    The form.
		 */
		const body =
			hooks?.applyFilters?.(
				'clanbite.settings.data',
				sent,
				screen,
				section,
				form
			) ?? sent;
		const fields = {};
		body.forEach( ( value, key ) => {
			if ( typeof value === 'string' ) {
				fields[ key ] = value;
			}
		} );
		try {
			const result = await wp.apiFetch( {
				path: `/clanbite/v1/settings/${ screen }/${ objectId }/${ section }`,
				method: 'POST',
				body,
			} );
			/**
			 * Fires after a settings section was saved.
			 *
			 * @param {string} screen   Screen ID.
			 * @param {string} section  Section ID.
			 * @param {number} objectId What the settings are about.
			 * @param {Object} result   The server's answer (`message`, `reload`).
			 * @param {Object} fields   The text fields that were sent, by name.
			 */
			hooks?.doAction?.(
				'clanbite.settings.saved',
				screen,
				section,
				Number( objectId ),
				result,
				fields
			);
			document.dispatchEvent(
				new window.CustomEvent( 'clanbite:settings-saved', {
					detail: {
						screen,
						section,
						objectId: Number( objectId ),
						data: result?.data || {},
					},
				} )
			);
			if ( screen === 'player' ) {
				// Kept from the player settings page this screen replaced.
				document.dispatchEvent(
					new window.CustomEvent( 'clanbite:player-settings-saved', {
						detail: result?.data || {},
					} )
				);
				/**
				 * Fires after the signed-in member saved a section of their player settings.
				 *
				 * @param {Object} fields Field names and values that were sent.
				 * @param {Object} result Server response data (such as new avatar and cover addresses).
				 */
				hooks?.doAction?.(
					'clanbite.playerSettings.saved',
					fields,
					result?.data || {}
				);
			}
			if ( result?.reload ) {
				window.location.reload();
				return;
			}
			notify(
				panel,
				result?.message || i18n.__( 'Saved.', 'clanbite' ),
				'success'
			);
		} catch ( error ) {
			notify(
				panel,
				error?.message ||
					i18n.__( 'The changes could not be saved.', 'clanbite' ),
				'error'
			);
		} finally {
			if ( button ) {
				button.disabled = false;
			}
		}
	} );
	/**
	 * Say something in the panel the element is in.
	 *
	 * @param {HTMLElement} element Any element inside a panel.
	 * @param {string}      message What to say.
	 * @param {string}      type    `success` or `error`.
	 */
	function say( element, message, type ) {
		const panel = element.closest( '[data-clanbite-settings-panel]' );
		if ( panel ) {
			notify( panel, message, type );
		}
	}

	// A button an extension puts in a section that calls the REST API and nothing else (unlink an account, remove a row…).
	// Attributes: data-clanbite-action-url (required), -method, -body (JSON), -confirm, -remove-closest (selector),
	// -reload, -success-message, -error-message.
	document.addEventListener( 'click', async ( event ) => {
		const button = event.target.closest?.( '[data-clanbite-action-url]' );
		if (
			! button ||
			! button.closest( '[data-clanbite-settings]' ) ||
			! wp.apiFetch
		) {
			return;
		}
		event.preventDefault();
		const get = ( name ) =>
			button.getAttribute( `data-clanbite-action-${ name }` ) || '';
		const confirmText = get( 'confirm' );
		if ( confirmText ) {
			const sure = window.clanbite?.confirm
				? await window.clanbite.confirm( confirmText, { danger: true } )
				: window.confirm( confirmText ); // eslint-disable-line no-alert -- fallback when the shared dialog is not loaded.
			if ( ! sure ) {
				return;
			}
		}
		const url = get( 'url' );
		const method = ( get( 'method' ) || 'POST' ).toUpperCase().trim();
		let data;
		try {
			data = JSON.parse( get( 'body' ) || '{}' );
		} catch {
			data = {};
		}
		button.disabled = true;
		try {
			await wp.apiFetch( {
				url,
				method,
				data: method === 'GET' || method === 'HEAD' ? undefined : data,
			} );
			/**
			 * Fires after a button in a settings section (`data-clanbite-action-url`) succeeded.
			 *
			 * @param {string}      url    REST address that was called.
			 * @param {string}      method HTTP method.
			 * @param {HTMLElement} button The button.
			 */
			hooks?.doAction?.(
				'clanbite.settings.actionCompleted',
				url,
				method,
				button
			);
			/**
			 * Fires after a plugin's button in player settings (`data-clanbite-action-url`) succeeded. The older name of
			 * `clanbite.settings.actionCompleted`, kept for code written for the player settings page.
			 *
			 * @param {string}      url    REST address that was written to.
			 * @param {string}      method HTTP method.
			 * @param {HTMLElement} button The button.
			 */
			hooks?.doAction?.(
				'clanbite.playerSettings.actionCompleted',
				url,
				method,
				button
			);
			const row = get( 'remove-closest' )
				? button.closest( get( 'remove-closest' ) )
				: null;
			say(
				button,
				get( 'success-message' ) || i18n.__( 'Done.', 'clanbite' ),
				'success'
			);
			row?.remove();
			if ( get( 'reload' ) ) {
				window.setTimeout( () => window.location.reload(), 1200 );
			}
		} catch {
			say(
				button,
				get( 'error-message' ) ||
					i18n.__( 'That did not work.', 'clanbite' ),
				'error'
			);
			button.disabled = false;
		}
	} );

	// A button that copies text: data-clanbite-copy="#field" (the field's value) or the text itself.
	document.addEventListener( 'click', async ( event ) => {
		const button = event.target.closest?.( '[data-clanbite-copy]' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		const source = button.getAttribute( 'data-clanbite-copy' );
		const field = source.startsWith( '#' )
			? document.querySelector( source )
			: null;
		const text = field ? field.value : source;
		const label = button.textContent;
		try {
			await window.navigator.clipboard.writeText( text );
		} catch {
			field?.select?.();
			return;
		}
		button.textContent = i18n.__( 'Copied', 'clanbite' );
		window.setTimeout( () => {
			button.textContent = label;
		}, 1800 );
	} );

	// A visible button that opens a hidden file field: data-clanbite-file-trigger="#field".
	document.addEventListener( 'click', ( event ) => {
		const trigger = event.target.closest?.(
			'[data-clanbite-file-trigger]'
		);
		if ( trigger ) {
			event.preventDefault();
			document
				.querySelector(
					trigger.getAttribute( 'data-clanbite-file-trigger' )
				)
				?.click();
		}
	} );

	// A picture field that shows what was chosen: data-clanbite-preview="#element" (a background is used when it holds no <img>).
	document.addEventListener( 'change', ( event ) => {
		const input = event.target;
		const target = input?.matches?.(
			'input[type="file"][data-clanbite-preview]'
		)
			? input.getAttribute( 'data-clanbite-preview' )
			: '';
		const file = input?.files?.[ 0 ];
		if ( ! target || ! file ) {
			return;
		}
		const accepted = ( input.accept || '' )
			.split( ',' )
			.map( ( type ) => type.trim() )
			.filter( Boolean );
		if ( accepted.length && ! accepted.includes( file.type ) ) {
			input.value = '';
			say(
				input,
				i18n.__( 'That kind of file is not allowed.', 'clanbite' ),
				'error'
			);
			return;
		}
		const preview = document.querySelector( target );
		if ( preview && ! preview.querySelector( 'img' ) ) {
			preview.style.backgroundImage = `url(${ URL.createObjectURL( file ) })`;
		}
	} );
} )( window.wp || {} );
