/**
 * The Pick the squad block: saves and publishes a match's squad over the REST API.
 *
 * @param {Window} window Browser window.
 */
( function ( window ) {
	'use strict';

	const { document } = window;

	function setUp( form ) {
		const matchId = Number( form.dataset.matchId );
		const side = form.dataset.side;
		const status = form.querySelector( '[role="status"]' );
		const alert = form.querySelector( '[role="alert"]' );
		const maxStarters = Number( form.dataset.maxStarters );
		const maxBench = Number( form.dataset.maxBench );

		// The picks in the form, as the server takes them.
		function collect( published ) {
			const squad = { starters: [], bench: [], published };
			form.querySelectorAll( 'tbody tr[data-user]' ).forEach( ( row ) => {
				const group = row.querySelector( '[data-field="group"]' ).value;
				if ( ! group ) {
					return;
				}
				squad[ group ].push( {
					user: Number( row.dataset.user ),
					number: row.querySelector( '[data-field="number"]' ).value,
					position:
						row.querySelector( '[data-field="position"]' )?.value ??
						'',
				} );
			} );
			return squad;
		}

		function send( published, done ) {
			const squad = collect( published );
			alert.textContent = '';
			status.textContent = '';
			// Told here, before asking, so a long list does not wait for the server to say so.
			if (
				squad.starters.length > maxStarters ||
				squad.bench.length > maxBench
			) {
				alert.textContent = `You can pick up to ${ maxStarters } starters and ${ maxBench } substitutes.`;
				return;
			}
			form.setAttribute( 'aria-busy', 'true' );
			window.wp
				.apiFetch( {
					path: `/clanbite/v1/matches/${ matchId }/squad/${ side }`,
					method: 'POST',
					data: squad,
				} )
				.then( ( data ) => {
					status.textContent = done;
					form.dataset.published = published ? '1' : '0';
					/**
					 * Fires after a manager saved a side's squad from the match page.
					 *
					 * @param {number} matchId Match ID.
					 * @param {string} side    `home` or `away`.
					 * @param {Object} squads  Both squads as this person now sees them.
					 */
					window.wp?.hooks?.doAction(
						'clanbite.matches.squadSaved',
						matchId,
						side,
						data
					);
					if ( published ) {
						/**
						 * Fires after a manager published a side's squad from the match page.
						 *
						 * @param {number} matchId Match ID.
						 * @param {string} side    `home` or `away`.
						 * @param {Object} squads  Both squads as this person now sees them.
						 */
						window.wp?.hooks?.doAction(
							'clanbite.matches.squadPublished',
							matchId,
							side,
							data
						);
					}
					return data;
				} )
				.catch( ( error ) => {
					alert.textContent =
						error?.message || 'The squad could not be saved.';
				} )
				.finally( () => form.removeAttribute( 'aria-busy' ) );
		}

		form.addEventListener( 'click', ( click ) => {
			const button = click.target.closest( 'button[data-action]' );
			if ( ! button || form.getAttribute( 'aria-busy' ) === 'true' ) {
				return;
			}
			const action = button.dataset.action;
			if ( action === 'save' ) {
				send( form.dataset.published === '1', 'Saved.' );
			} else if ( action === 'publish' ) {
				send( true, 'Saved, and the squad is published.' );
			} else if ( action === 'unpublish' ) {
				send( false, 'Taken back: only you can see it now.' );
			}
		} );
	}

	document
		.querySelectorAll( '.clanbite-match-squad-editor__form' )
		.forEach( setUp );
} )( window );
