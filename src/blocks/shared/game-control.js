/**
 * A control for choosing one game in the block editor: type to search, pick one, clear it.
 *
 * There can be thousands of games, so this never loads them all: it asks `clanbite/v1/games/search` as the person types.
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { ComboboxControl } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

/**
 * @param {Object}                          props          Props.
 * @param {string}                          props.label    Label.
 * @param {string}                          props.help     Help text.
 * @param {number}                          props.value    Chosen game ID, 0 for none.
 * @param {(...args: unknown[]) => unknown} props.onChange Called with the new ID (0 when cleared).
 * @return {Element} The control.
 */
export function GameControl( { label, help, value, onChange } ) {
	const [ options, setOptions ] = useState( [] );
	const [ chosen, setChosen ] = useState( null );

	const search = ( text ) =>
		apiFetch( {
			path: `/clanbite/v1/games/search?q=${ encodeURIComponent(
				text || ''
			) }&limit=20`,
		} )
			.then( ( result ) => {
				setOptions(
					result.games.map( ( game ) => ( {
						value: game.id,
						label: game.name,
					} ) )
				);
				return result.games;
			} )
			.catch( () => [] );

	useEffect( () => {
		search( '' );
	}, [] );

	// Show the name of a game chosen earlier, which may not be among the first results.
	useEffect( () => {
		if ( ! value ) {
			setChosen( null );
			return;
		}
		apiFetch( {
			path: `/clanbite/v1/games/search?include=${ value }`,
		} )
			.then( ( result ) => setChosen( result.games[ 0 ] || null ) )
			.catch( () => setChosen( null ) );
	}, [ value ] );

	const all =
		chosen && ! options.some( ( o ) => o.value === chosen.id )
			? [ { value: chosen.id, label: chosen.name }, ...options ]
			: options;

	return (
		<ComboboxControl
			label={ label }
			help={ help }
			value={ value || null }
			options={ [
				{ value: 0, label: __( 'Any game', 'clanbite' ) },
				...all,
			] }
			onChange={ ( next ) => onChange( Number( next ) || 0 ) }
			onFilterValueChange={ ( text ) => search( text ) }
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		/>
	);
}
