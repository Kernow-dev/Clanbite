/**
 * Sends the Match result block's forms and reloads the page with the new state.
 *
 * @param {Window} window Browser window.
 */
( function ( window ) {
	'use strict';

	const events = {
		report: 'clanbite.matches.resultReported',
		evidence: 'clanbite.matches.resultEvidenceAdded',
		decision: 'clanbite.matches.resultDecided',
		appeal: 'clanbite.matches.resultAppealed',
	};
	const numbers = [ 'home', 'away', 'fault_team', 'ban_days' ];

	window.document.addEventListener( 'submit', ( event ) => {
		const form = event.target.closest?.( 'form[data-clanbite-result]' );
		if ( ! form ) {
			return;
		}
		event.preventDefault();
		const block = form.closest( '[data-clanbite-result-endpoint]' );
		const kind = form.dataset.clanbiteResult;
		if ( ! block || ! events[ kind ] ) {
			return;
		}
		const formData = new window.FormData( form );
		const pictures = formData
			.getAll( 'files' )
			.filter( ( file ) => file && file.size > 0 );
		formData.delete( 'files' );
		const body = Object.fromEntries( formData );
		numbers.forEach( ( key ) => {
			if ( key in body ) {
				body[ key ] = parseInt( body[ key ], 10 ) || 0;
			}
		} );
		if ( kind === 'evidence' ) {
			body.links = String( body.links || '' )
				.split( /\s+/ )
				.filter( Boolean );
		}
		const matchId = Number( block.dataset.matchId );
		const hooks = window.wp?.hooks;
		/**
		 * Filters what the Match result block sends.
		 *
		 * @param {Object} body    Request body.
		 * @param {string} kind    `report`, `evidence`, `decision` or `appeal`.
		 * @param {number} matchId Match ID.
		 */
		const send = hooks
			? hooks.applyFilters(
					'clanbite.matches.resultRequest',
					body,
					kind,
					matchId
				)
			: body;
		const button = form.querySelector( 'button[type="submit"]' );
		const alert = form.querySelector( '[role="alert"]' );
		button.disabled = true;
		alert.textContent = '';
		const headers = { 'X-WP-Nonce': block.dataset.nonce };
		let payload;
		if ( pictures.length ) {
			// Pictures need a multipart request; the other fields travel with them.
			payload = new window.FormData();
			Object.entries( send ).forEach( ( [ key, value ] ) => {
				if ( Array.isArray( value ) ) {
					value.forEach( ( item ) =>
						payload.append( `${ key }[]`, item )
					);
				} else {
					payload.append( key, value );
				}
			} );
			pictures.forEach( ( file ) => payload.append( 'files[]', file ) );
		} else {
			headers[ 'Content-Type' ] = 'application/json';
			payload = JSON.stringify( send );
		}
		window
			.fetch( `${ block.dataset.clanbiteResultEndpoint }/${ kind }`, {
				method: 'POST',
				credentials: 'same-origin',
				headers,
				body: payload,
			} )
			.then( async ( response ) => {
				const data = await response.json();
				if ( ! response.ok ) {
					throw new Error( data?.message || response.statusText );
				}
				return data;
			} )
			.then( ( result ) => {
				if ( kind === 'report' ) {
					/**
					 * Fires after a team reported a match score.
					 *
					 * @param {number} matchId Match ID.
					 * @param {Object} result  The result as this viewer may see it.
					 */
					hooks?.doAction(
						'clanbite.matches.resultReported',
						matchId,
						result
					);
				}
				if ( kind === 'evidence' ) {
					/**
					 * Fires after a team added evidence to a disputed result.
					 *
					 * @param {number} matchId Match ID.
					 * @param {Object} result  The result as this viewer may see it.
					 */
					hooks?.doAction(
						'clanbite.matches.resultEvidenceAdded',
						matchId,
						result
					);
				}
				if ( kind === 'decision' ) {
					/**
					 * Fires after a referee decided a result.
					 *
					 * @param {number} matchId Match ID.
					 * @param {Object} result  The result as this viewer may see it.
					 */
					hooks?.doAction(
						'clanbite.matches.resultDecided',
						matchId,
						result
					);
				}
				if ( kind === 'appeal' ) {
					/**
					 * Fires after a team appealed a decision.
					 *
					 * @param {number} matchId Match ID.
					 * @param {Object} result  The result as this viewer may see it.
					 */
					hooks?.doAction(
						'clanbite.matches.resultAppealed',
						matchId,
						result
					);
				}
				window.location.reload();
				return result;
			} )
			.catch( ( error ) => {
				alert.textContent = error.message;
				button.disabled = false;
			} );
	} );
} )( window );
