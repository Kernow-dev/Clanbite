/**
 * The Match card block: keeps the score on the card in step with a live scorer or timeline on the same page.
 *
 * Both announce the match's feed on `document` as `clanbite:match-events` (the scorer, after each tap) and `clanbite:match-view` (the
 * timeline, after each poll), with `{ matchId, view }`. The card only draws what they send: it asks the server for nothing itself.
 *
 * @param {Window} window Browser window.
 */
( function ( window ) {
	'use strict';

	const { document } = window;

	function show( detail ) {
		const view = detail?.view;
		if ( ! view?.score ) {
			return;
		}
		document
			.querySelectorAll(
				`.clanbite-match-card[data-match-id="${ detail.matchId }"]`
			)
			.forEach( ( card ) => {
				// A match that has just started: the "vs" becomes a score.
				let score = card.querySelector( '.clanbite-match-card__score' );
				const versus = card.querySelector( '.clanbite-match-card__vs' );
				if ( ! score && versus && view.phase ) {
					score = document.createElement( 'p' );
					score.className = 'clanbite-match-card__score';
					score.innerHTML =
						'<span class="screen-reader-text"></span><span aria-hidden="true"></span>';
					versus.replaceWith( score );
				}
				if ( ! score ) {
					return;
				}
				const { home, away } = view.score;
				const spoken = score.querySelector( '.screen-reader-text' );
				const shown = score.querySelector( '[aria-hidden="true"]' );
				if ( shown ) {
					shown.textContent = `${ home } – ${ away }`;
				}
				if ( spoken && view.teams ) {
					spoken.textContent = `${ view.teams.home.name } ${ home }, ${ view.teams.away.name } ${ away }`;
				}
			} );
	}

	[ 'clanbite:match-events', 'clanbite:match-view' ].forEach( ( name ) =>
		document.addEventListener( name, ( event ) => show( event.detail ) )
	);
} )( window );
