/**
 * The "Edit games" panel of the Team games and Player games blocks: search for a game and add it, remove one, or ask the site owner
 * for a game that is not there. It also redraws the block's list as games change.
 */
import { __, sprintf } from '@wordpress/i18n';
import { createGamePicker, createChosenList, call, el } from './game-picker';

/**
 * Draw the games a block shows, in the same markup the server prints.
 *
 * @param {HTMLElement}   list    The `<ul>`.
 * @param {Array<Object>} games   Games `{ id, name, image, url }`.
 * @param {string}        display `logo`, `name` or `both`.
 * @param {number}        size    Logo size in pixels.
 */
function drawItems( list, games, display, size ) {
	list.replaceChildren();
	games.forEach( ( game ) => {
		const parts = [];
		const withLogo = display !== 'name' && game.image;
		if ( withLogo ) {
			parts.push(
				el( 'img', {
					class: 'clanbite-team-games__logo',
					src: game.image,
					alt: display === 'both' ? '' : game.name,
					width: String( size ),
					height: String( size ),
					loading: 'lazy',
				} )
			);
		}
		if ( ! withLogo || display === 'both' || display === 'name' ) {
			parts.push(
				el( 'span', {
					class: 'clanbite-team-games__name',
					text: game.name,
				} )
			);
		}
		const inner = game.url
			? el(
					'a',
					{ class: 'clanbite-team-games__link', href: game.url },
					parts
				)
			: null;
		const item = el( 'li', { class: 'clanbite-team-games__item' } );
		if ( inner ) {
			item.append( inner );
		} else {
			parts.forEach( ( part ) => item.append( part ) );
		}
		list.append( item );
	} );
}

/**
 * Set up one block.
 *
 * @param {HTMLElement} root The block's wrapper.
 */
export function mountGamesEditor( root ) {
	const editor = root.querySelector( '[data-part="editor"]' );
	const list = root.querySelector( '[data-part="list"]' );
	if ( ! editor || ! list ) {
		return;
	}
	const { kind, id, rest, nonce, display, size } = root.dataset;
	const hooks = window.wp?.hooks;
	const base = kind === 'team' ? `teams/${ id }/games` : 'players/me/games';
	const asking =
		kind === 'team'
			? `teams/${ id }/game-requests`
			: 'players/me/game-requests';
	let games = JSON.parse( root.dataset.games || '[]' );
	let message = '';
	let failed = false;

	const draw = () => {
		editor.replaceChildren();
		const picker = createGamePicker( {
			rest,
			nonce,
			label: __( 'Add a game', 'clanbite' ),
			isTaken: ( game ) => games.some( ( g ) => g.id === game.id ),
			onPick: async ( game ) => {
				message = '';
				failed = false;
				try {
					const result = await call( rest, nonce, base, 'POST', {
						game: game.id,
					} );
					games = result.games;
					/**
					 * Fires after a team captain or a player added a game they play.
					 *
					 * @param {string} kind  `team` or `player`.
					 * @param {number} id    Team post ID (0 for a player).
					 * @param {Object} game  The game added.
					 * @param {Array}  games Every game now listed.
					 */
					hooks?.doAction(
						'clanbite.games.ownGameAdded',
						kind,
						Number( id ),
						game,
						games
					);
				} catch ( error ) {
					message = error.message;
					failed = true;
				}
				drawItems( list, games, display, Number( size ) );
				draw();
				editor.querySelector( 'input' )?.focus();
			},
			onNotFound: async ( text ) => {
				try {
					const result = await call( rest, nonce, asking, 'POST', {
						kind: 'game',
						name: text,
					} );
					/**
					 * Fires after a team captain or a player asked the site owner for a game that is not listed.
					 *
					 * @param {string} kind    `team` or `player`.
					 * @param {number} id      Team post ID (0 for a player).
					 * @param {Object} request The request.
					 */
					hooks?.doAction(
						'clanbite.games.requested',
						kind,
						Number( id ),
						result
					);
					message = sprintf(
						/* translators: %s: game name. */
						__(
							'Asked the site to add “%s”. You will be told when it is answered.',
							'clanbite'
						),
						text
					);
					failed = false;
				} catch ( error ) {
					message = error.message;
					failed = true;
				}
				draw();
			},
		} );
		// `append()` prints a null as the word "null", so only real nodes are passed.
		const parts = [
			picker,
			message
				? el( 'p', {
						class: failed ? 'is-error' : '',
						role: failed ? 'alert' : 'status',
						text: message,
					} )
				: null,
			games.length
				? createChosenList( games, async ( game ) => {
						try {
							const result = await call(
								rest,
								nonce,
								`${ base }/${ game.id }`,
								'DELETE'
							);
							games = result.games;
							/**
							 * Fires after a team captain or a player took a game off the games they play.
							 *
							 * @param {string} kind  `team` or `player`.
							 * @param {number} id    Team post ID (0 for a player).
							 * @param {Object} game  The game removed.
							 * @param {Array}  games Every game now listed.
							 */
							hooks?.doAction(
								'clanbite.games.ownGameRemoved',
								kind,
								Number( id ),
								game,
								games
							);
							message = '';
						} catch ( error ) {
							message = error.message;
							failed = true;
						}
						drawItems( list, games, display, Number( size ) );
						draw();
					} )
				: el( 'p', {
						class: 'clanbite-game-picker__empty',
						text: __(
							'No games yet. Search above to add one.',
							'clanbite'
						),
					} ),
		];
		editor.append( ...parts.filter( Boolean ) );
	};
	draw();
}
