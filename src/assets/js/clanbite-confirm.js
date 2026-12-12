/**
 * The confirmation Clanbite asks before something that cannot be undone, the same everywhere.
 *
 * `window.clanbite.confirm( message, options )` returns a Promise that resolves to true or false. It is a real dialog (a focus trap,
 * Escape to cancel, the shared buttons) that follows the theme, where the browser's own box does not. Options: `title`,
 * `confirmLabel`, `cancelLabel`, `danger` (a red confirm button) and `context`. The filter `clanbite.confirm.options` changes them,
 * the filter `clanbite.confirm.native` (return true) falls back to the browser's box, and the action `clanbite.confirm.answered` fires
 * with the answer.
 *
 * @param {Object} wp WordPress browser packages.
 */
( function ( wp ) {
	'use strict';

	const clanbite = ( window.clanbite = window.clanbite || {} );
	const i18n = wp.i18n || { __: ( text ) => text };
	const hooks = wp.hooks;
	let counter = 0;

	/**
	 * Ask the visitor to confirm.
	 *
	 * @param {string} message   What is about to happen.
	 * @param {Object} [options] Options.
	 * @return {Promise<boolean>} True when they confirmed.
	 */
	function confirmAction( message, options = {} ) {
		/**
		 * Filters the options of a confirmation dialog before it opens (`title`, `confirmLabel`, `cancelLabel`, `danger`, `context`).
		 *
		 * @param {Object} options Options.
		 * @param {string} message What is about to happen.
		 */
		const settings = hooks?.applyFilters
			? hooks.applyFilters(
					'clanbite.confirm.options',
					{
						title: '',
						confirmLabel: i18n.__( 'Confirm', 'clanbite' ),
						cancelLabel: i18n.__( 'Cancel', 'clanbite' ),
						danger: true,
						context: '',
						...options,
					},
					message
				)
			: { ...options };
		const finish = ( answer ) => {
			/**
			 * Fires after the visitor answered a confirmation.
			 *
			 * @param {boolean} answer   True when they confirmed.
			 * @param {string}  message  What was asked.
			 * @param {Object}  settings The options it was shown with.
			 */
			hooks?.doAction?.(
				'clanbite.confirm.answered',
				answer,
				message,
				settings
			);
			return answer;
		};
		const native =
			typeof HTMLDialogElement !== 'function' ||
			( hooks?.applyFilters &&
				/**
				 * Filters whether to use the browser's own confirm box instead of the shared dialog.
				 *
				 * @param {boolean} useNative Default false.
				 * @param {string}  message   What is about to happen.
				 */
				hooks.applyFilters(
					'clanbite.confirm.native',
					false,
					message
				) );
		if ( native ) {
			// eslint-disable-next-line no-alert -- the browser's own box is the fallback.
			return Promise.resolve( finish( window.confirm( message ) ) );
		}

		return new Promise( ( resolve ) => {
			const id = `clanbite-confirm-${ ++counter }`;
			const dialog = document.createElement( 'dialog' );
			dialog.className =
				'clanbite-confirm' +
				( settings.context ? ` is-${ settings.context }` : '' );
			dialog.setAttribute( 'aria-labelledby', `${ id }-text` );
			const form = document.createElement( 'div' );
			if ( settings.title ) {
				const heading = document.createElement( 'h2' );
				heading.className = 'clanbite-confirm__title';
				heading.textContent = settings.title;
				form.append( heading );
			}
			const text = document.createElement( 'p' );
			text.id = `${ id }-text`;
			text.className = 'clanbite-confirm__text';
			text.textContent = message;
			const actions = document.createElement( 'div' );
			actions.className = 'clanbite-confirm__actions';
			const cancel = document.createElement( 'button' );
			cancel.type = 'button';
			cancel.value = 'cancel';
			cancel.addEventListener( 'click', () => settle( false ) );
			cancel.className =
				'wp-element-button clanbite-button clanbite-button--ghost';
			cancel.textContent = settings.cancelLabel;
			const ok = document.createElement( 'button' );
			ok.type = 'button';
			ok.value = 'ok';
			ok.addEventListener( 'click', () => settle( true ) );
			ok.className =
				'wp-element-button clanbite-button ' +
				( settings.danger
					? 'clanbite-button--danger'
					: 'clanbite-button--primary' );
			ok.textContent = settings.confirmLabel;
			actions.append( cancel, ok );
			form.append( text, actions );
			dialog.append( form );
			// Answer once, whichever way the dialog is dismissed. Buttons and Escape settle it directly, so nothing waits for the browser's
			// own `close` event (which a busy or backgrounded tab can delay); that event is kept for any other way of closing.
			let settled = false;
			function settle( answer ) {
				if ( settled ) {
					return;
				}
				settled = true;
				if ( dialog.open ) {
					dialog.close( answer ? 'ok' : 'cancel' );
				}
				dialog.remove();
				resolve( finish( answer ) );
			}
			dialog.addEventListener( 'close', () =>
				settle( dialog.returnValue === 'ok' )
			);
			dialog.addEventListener( 'keydown', ( event ) => {
				if ( event.key === 'Escape' ) {
					event.preventDefault();
					settle( false );
				}
			} );
			document.body.append( dialog );
			dialog.showModal();
			// A destructive question starts on the safe answer.
			( settings.danger ? cancel : ok ).focus();
		} );
	}

	clanbite.confirm = confirmAction;
} )( window.wp || {} );
