/**
 * The Report button: asks why, sends the report, and says it arrived.
 *
 * Any element with `data-clanbite-report-type` and `data-clanbite-report-id` opens the form (the PHP side prints them with
 * `clanbite_render_report_button()`). The request goes through `wp.apiFetch`, so every `clanbite.api.*` hook applies, and the action
 * `clanbite.reports.created` fires after a report was saved.
 *
 * @param {Object} wp WordPress browser packages.
 */
( function ( wp ) {
	'use strict';

	const i18n = wp.i18n || { __: ( text ) => text };
	const hooks = wp.hooks;
	let counter = 0;

	/**
	 * Tell the person something, with Clanbite's shared popup when it is loaded.
	 *
	 * @param {string} message What to say.
	 * @param {string} type    `success` or `error`.
	 */
	function tell( message, type ) {
		if ( window.clanbite?.toasts?.show ) {
			window.clanbite.toasts.show( { type, message, source: 'reports' } );
		}
	}

	/**
	 * Open the form for one thing.
	 *
	 * @param {string}           type   The registered target type (`forum_reply`, `team`…).
	 * @param {number}           id     What is reported.
	 * @param {string}           what   What to call it in the title ("Forum reply").
	 * @param {HTMLElement|null} button The element to give focus back to, and to mark as reported.
	 */
	function openForm( type, id, what, button ) {
		const uid = `clanbite-report-${ ++counter }`;
		const dialog = document.createElement( 'dialog' );
		dialog.className = 'clanbite-confirm clanbite-report';
		dialog.setAttribute( 'aria-labelledby', `${ uid }-title` );

		const title = document.createElement( 'h2' );
		title.id = `${ uid }-title`;
		title.className = 'clanbite-confirm__title';
		title.textContent = what
			? i18n.__( 'Report', 'clanbite' ) + ': ' + what
			: i18n.__( 'Report', 'clanbite' );
		const label = document.createElement( 'label' );
		label.htmlFor = `${ uid }-reason`;
		label.textContent = i18n.__(
			'Why are you reporting this?',
			'clanbite'
		);
		const reason = document.createElement( 'textarea' );
		reason.id = `${ uid }-reason`;
		reason.rows = 4;
		reason.maxLength = 2000;
		reason.style.cssText =
			'width:100%;box-sizing:border-box;margin:0.5rem 0 1rem;';
		// Offered only when the server says this report can be kept for the site's moderators alone (it is about something in a group
		// or team whose managers may handle reports). The managers never see a report sent this way.
		const escalateRow = document.createElement( 'p' );
		escalateRow.hidden = true;
		const escalate = document.createElement( 'input' );
		escalate.type = 'checkbox';
		escalate.id = `${ uid }-escalate`;
		const escalateLabel = document.createElement( 'label' );
		escalateLabel.htmlFor = escalate.id;
		escalateLabel.textContent = ` ${ i18n.__(
			"Send this to the site's moderators only. The people who manage this group or team will not see it.",
			'clanbite'
		) }`;
		escalateRow.append( escalate, escalateLabel );
		const status = document.createElement( 'p' );
		status.setAttribute( 'role', 'alert' );
		status.className = 'clanbite-confirm__text';
		const actions = document.createElement( 'div' );
		actions.className = 'clanbite-confirm__actions';
		const cancel = document.createElement( 'button' );
		cancel.type = 'button';
		cancel.className =
			'wp-element-button clanbite-button clanbite-button--ghost';
		cancel.textContent = i18n.__( 'Cancel', 'clanbite' );
		const send = document.createElement( 'button' );
		send.type = 'button';
		send.className =
			'wp-element-button clanbite-button clanbite-button--primary';
		send.textContent = i18n.__( 'Send report', 'clanbite' );
		actions.append( cancel, send );
		dialog.append( title, label, reason, escalateRow, status, actions );
		wp.apiFetch( {
			path: `/clanbite/v1/reports/options?target_type=${ encodeURIComponent(
				type
			) }&target_id=${ Number( id ) }`,
		} )
			.then( ( options ) => {
				escalateRow.hidden = ! options?.can_escalate;
			} )
			.catch( () => {} );

		const close = () => {
			dialog.close();
			dialog.remove();
			button?.focus();
		};
		cancel.addEventListener( 'click', close );
		dialog.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				close();
			}
		} );
		send.addEventListener( 'click', async () => {
			const text = reason.value.trim();
			if ( ! text ) {
				status.textContent = i18n.__( 'Please say why.', 'clanbite' );
				reason.focus();
				return;
			}
			send.disabled = true;
			status.textContent = '';
			try {
				const result = await wp.apiFetch( {
					path: '/clanbite/v1/reports',
					method: 'POST',
					data: {
						target_type: type,
						target_id: id,
						reason: text,
						escalate: ! escalateRow.hidden && escalate.checked,
					},
				} );
				/**
				 * Fires after someone reported something.
				 *
				 * @param {string} type   The target type (`forum_reply`, `team`…).
				 * @param {number} id     What was reported.
				 * @param {Object} result The server's answer (`id`, and `escalated` when it went to site moderators only).
				 */
				hooks?.doAction?.(
					'clanbite.reports.created',
					type,
					id,
					result
				);
				tell(
					i18n.__( 'Thank you. Your report was sent.', 'clanbite' ),
					'success'
				);
				if ( button?.matches?.( '.clanbite-report-button' ) ) {
					button.disabled = true;
					button.textContent = i18n.__( 'Reported', 'clanbite' );
				}
				close();
			} catch ( error ) {
				send.disabled = false;
				status.textContent =
					error?.message ||
					i18n.__( 'The report could not be sent.', 'clanbite' );
			}
		} );

		document.body.append( dialog );
		dialog.showModal();
		reason.focus();
	}

	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest?.( '[data-clanbite-report-type]' );
		if ( button && ! button.disabled ) {
			event.preventDefault();
			openForm(
				button.dataset.clanbiteReportType,
				Number( button.dataset.clanbiteReportId ),
				button.dataset.clanbiteReportWhat || '',
				button
			);
		}
	} );

	// For code that reports from its own control, such as a "⋯" menu entry.
	window.clanbite = window.clanbite || {};
	window.clanbite.reports = {
		open: ( type, id, options = {} ) =>
			openForm(
				String( type ),
				Number( id ),
				options.what || '',
				options.returnFocus || null
			),
	};
} )( window.wp || {} );
