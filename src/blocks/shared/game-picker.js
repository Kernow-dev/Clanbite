/**
 * Search for a game, pick it, and keep a list of the ones chosen (with a remove button on each).
 *
 * Used by the Team games and Player games blocks. There can be thousands of games, so the picker never loads them all: it asks
 * `clanbite/v1/games/search` as the person types, and shows at most ten. It follows the combobox pattern: a text field with a list
 * of results, arrow keys to move, Enter to choose, Escape to close, and a polite announcement of how many were found.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

let counter = 0;

/**
 * Create an element. Text is always set as text, never as markup.
 *
 * @param {string}      tag      Tag name.
 * @param {Object}      attrs    Attributes; `text` sets the text.
 * @param {Array<Node>} children Child nodes.
 * @return {HTMLElement} The element.
 */
export const el = ( tag, attrs = {}, children = [] ) => {
	const node = document.createElement( tag );
	Object.entries( attrs ).forEach( ( [ key, value ] ) => {
		if ( key === 'text' ) {
			node.textContent = value;
		} else if ( value !== false && value !== null && value !== undefined ) {
			node.setAttribute( key, value === true ? '' : value );
		}
	} );
	children.filter( Boolean ).forEach( ( child ) => node.append( child ) );
	return node;
};

/**
 * Ask the site's REST API.
 *
 * @param {string} rest   REST root of `clanbite/v1/`.
 * @param {string} nonce  REST nonce.
 * @param {string} path   Path after the root.
 * @param {string} method HTTP method.
 * @param {Object} body   JSON body.
 * @return {Promise<Object>} The answer.
 */
export async function call( rest, nonce, path, method = 'GET', body = null ) {
	const response = await window.fetch( rest + path, {
		method,
		credentials: 'same-origin',
		headers: {
			'X-WP-Nonce': nonce,
			...( body ? { 'Content-Type': 'application/json' } : {} ),
		},
		body: body ? JSON.stringify( body ) : undefined,
	} );
	const json = await response.json().catch( () => ( {} ) );
	if ( ! response.ok ) {
		throw new Error(
			json.message || __( 'Something went wrong.', 'clanbite' )
		);
	}
	return json;
}

/**
 * The search box.
 *
 * @param {Object}                          options            Options.
 * @param {string}                          options.rest       REST root.
 * @param {string}                          options.nonce      REST nonce.
 * @param {string}                          options.label      Label of the field.
 * @param {(...args: unknown[]) => unknown} options.onPick     Called with the chosen game `{ id, name, image }`.
 * @param {(...args: unknown[]) => unknown} options.isTaken    Returns true for a game already chosen.
 * @param {(...args: unknown[]) => unknown} options.onNotFound Called with the text typed when the person asks the site for a game that is not there.
 * @return {HTMLElement} The search box.
 */
export function createGamePicker( {
	rest,
	nonce,
	label,
	onPick,
	isTaken = () => false,
	onNotFound = null,
} ) {
	const id = `clanbite-game-picker-${ ++counter }`;
	const input = el( 'input', {
		type: 'text',
		id,
		role: 'combobox',
		'aria-autocomplete': 'list',
		'aria-expanded': 'false',
		'aria-controls': `${ id }-list`,
		autocomplete: 'off',
		maxlength: '60',
	} );
	const list = el( 'ul', {
		id: `${ id }-list`,
		role: 'listbox',
		class: 'clanbite-game-picker__results',
		hidden: true,
		'aria-label': __( 'Games found', 'clanbite' ),
	} );
	const missing = el( 'div', {
		class: 'clanbite-game-picker__none',
		hidden: true,
	} );
	const status = el( 'p', {
		class: 'clanbite-game-picker__status screen-reader-text',
		role: 'status',
	} );
	const wrap = el( 'div', { class: 'clanbite-game-picker' }, [
		el( 'label', { for: id, text: label } ),
		input,
		list,
		missing,
		status,
	] );
	let found = [];
	let active = -1;
	let timer = 0;
	let token = 0;

	const close = () => {
		list.hidden = true;
		input.setAttribute( 'aria-expanded', 'false' );
		input.removeAttribute( 'aria-activedescendant' );
		active = -1;
	};
	const mark = ( index ) => {
		active = index;
		[ ...list.children ].forEach( ( item, i ) => {
			item.setAttribute(
				'aria-selected',
				i === index ? 'true' : 'false'
			);
		} );
		if ( index >= 0 && list.children[ index ] ) {
			input.setAttribute(
				'aria-activedescendant',
				list.children[ index ].id
			);
			list.children[ index ].scrollIntoView?.( { block: 'nearest' } );
		}
	};
	const choose = ( game ) => {
		if ( isTaken( game ) ) {
			return;
		}
		input.value = '';
		close();
		status.textContent = '';
		onPick( game );
	};
	const draw = ( text ) => {
		list.replaceChildren();
		found.forEach( ( game, i ) => {
			const taken = isTaken( game );
			const item = el(
				'li',
				{
					id: `${ id }-option-${ i }`,
					role: 'option',
					class: 'clanbite-game-picker__option',
					'aria-selected': 'false',
					'aria-disabled': taken ? 'true' : null,
				},
				[
					game.image
						? el( 'img', {
								src: game.image,
								alt: '',
								width: '24',
								height: '24',
								loading: 'lazy',
							} )
						: null,
					el( 'span', {
						text: taken
							? sprintf(
									/* translators: %s: game name. */
									__( '%s (already added)', 'clanbite' ),
									game.name
								)
							: game.name,
					} ),
				]
			);
			// The field keeps its focus while an option is clicked, so the list does not close before the choice is made.
			item.addEventListener( 'mousedown', ( event ) =>
				event.preventDefault()
			);
			item.addEventListener( 'click', () => choose( game ) );
			list.append( item );
		} );
		missing.replaceChildren();
		if ( ! found.length && text ) {
			missing.append(
				el( 'span', {
					text: sprintf(
						/* translators: %s: what was typed. */
						__( 'No game called “%s”.', 'clanbite' ),
						text
					),
				} )
			);
			if ( onNotFound ) {
				const ask = el( 'button', {
					type: 'button',
					class: 'wp-element-button clanbite-button clanbite-button--ghost',
					text: __( 'Ask the site to add it', 'clanbite' ),
				} );
				ask.addEventListener( 'mousedown', ( event ) =>
					event.preventDefault()
				);
				ask.addEventListener( 'click', () => {
					missing.replaceChildren();
					onNotFound( text );
				} );
				missing.append( ask );
			}
		}
		missing.hidden = ! missing.children.length;
		list.hidden = ! list.children.length;
		input.setAttribute( 'aria-expanded', list.hidden ? 'false' : 'true' );
		status.textContent = found.length
			? sprintf(
					/* translators: %d: number of games found. */
					_n(
						'%d game found.',
						'%d games found.',
						found.length,
						'clanbite'
					),
					found.length
				)
			: __( 'No games found.', 'clanbite' );
	};
	const search = async () => {
		const text = input.value.trim();
		const mine = ++token;
		if ( text.length < 1 ) {
			close();
			missing.hidden = true;
			return;
		}
		try {
			const result = await call(
				rest,
				nonce,
				`games/search?q=${ encodeURIComponent( text ) }&limit=10`
			);
			if ( mine === token ) {
				found = result.games;
				draw( text );
			}
		} catch {
			close();
		}
	};
	input.addEventListener( 'input', () => {
		window.clearTimeout( timer );
		timer = window.setTimeout( search, 250 );
	} );
	input.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'ArrowDown' && found.length ) {
			event.preventDefault();
			if ( list.hidden ) {
				draw( input.value.trim() );
			}
			mark( Math.min( found.length - 1, active + 1 ) );
		} else if ( event.key === 'ArrowUp' && found.length ) {
			event.preventDefault();
			mark( Math.max( 0, active - 1 ) );
		} else if ( event.key === 'Enter' ) {
			if ( ! list.hidden && found[ active ] ) {
				event.preventDefault();
				choose( found[ active ] );
			} else if ( ! list.hidden && found.length === 1 ) {
				event.preventDefault();
				choose( found[ 0 ] );
			} else {
				// A search box is not a form: Enter must not submit the page's form.
				event.preventDefault();
			}
		} else if ( event.key === 'Escape' && ! list.hidden ) {
			event.preventDefault();
			close();
		}
	} );
	input.addEventListener( 'blur', () => window.setTimeout( close, 120 ) );

	return wrap;
}

/**
 * The games chosen so far, each with a remove button.
 *
 * @param {Array<Object>}                   games    Games `{ id, name, image }`.
 * @param {(...args: unknown[]) => unknown} onRemove Called with the game to take off.
 * @return {HTMLElement} The list.
 */
export function createChosenList( games, onRemove ) {
	const list = el( 'ul', { class: 'clanbite-game-picker__chosen' } );
	games.forEach( ( game ) => {
		const remove = el( 'button', {
			type: 'button',
			class: 'wp-element-button clanbite-button clanbite-button--ghost',
			text: __( 'Remove', 'clanbite' ),
			'aria-label': sprintf(
				/* translators: %s: game name. */
				__( 'Remove %s', 'clanbite' ),
				game.name
			),
		} );
		remove.addEventListener( 'click', () => onRemove( game ) );
		list.append(
			el( 'li', {}, [
				game.image
					? el( 'img', {
							src: game.image,
							alt: '',
							width: '24',
							height: '24',
							loading: 'lazy',
						} )
					: null,
				el( 'span', { text: game.name } ),
				remove,
			] )
		);
	} );
	return list;
}
