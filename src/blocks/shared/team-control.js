/**
 * A control for choosing one team or group in the block editor: type to search, pick one, clear it.
 *
 * There can be many, so this never loads them all: it asks the post type's REST route as the person types. Choosing nothing
 * leaves the block to work out the team or group from the page it is on.
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { ComboboxControl } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

/**
 * Turn a REST team row into an option.
 *
 * @param {Object} team Row from the teams route.
 * @return {{value: number, label: string}} Option.
 */
const toOption = ( team ) => ( {
	value: team.id,
	label: String( team?.title?.rendered || team?.title?.raw || team.id )
		.replace( /<[^>]*>/g, '' )
		.trim(),
} );

/**
 * @param {Object}                          props          Props.
 * @param {string}                          props.postType Post type to search (`clanbite_team`, `clanbite_group`).
 * @param {string}                          props.label    Label.
 * @param {string}                          props.help     Help text.
 * @param {string}                          props.none     Wording of the "nothing chosen" entry.
 * @param {number}                          props.value    Chosen ID, 0 for none.
 * @param {(...args: unknown[]) => unknown} props.onChange Called with the new ID (0 when cleared).
 * @return {Element} The control.
 */
export function PostControl( {
	postType,
	label,
	help,
	none,
	value,
	onChange,
} ) {
	const [ options, setOptions ] = useState( [] );
	const [ chosen, setChosen ] = useState( null );

	const search = ( text ) =>
		apiFetch( {
			path: `/wp/v2/${ postType }?search=${ encodeURIComponent(
				text || ''
			) }&per_page=20&_fields=id,title`,
		} )
			.then( ( teams ) => {
				setOptions( teams.map( toOption ) );
				return teams;
			} )
			.catch( () => [] );

	useEffect( () => {
		search( '' );
		// `search` is rebuilt on every render and only reads `postType`.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ postType ] );

	// Show the name of a team chosen earlier, which may not be among the first results.
	useEffect( () => {
		if ( ! value ) {
			setChosen( null );
			return;
		}
		apiFetch( {
			path: `/wp/v2/${ postType }/${ value }?_fields=id,title`,
		} )
			.then( ( team ) => setChosen( toOption( team ) ) )
			.catch( () => setChosen( null ) );
	}, [ value, postType ] );

	const all =
		chosen && ! options.some( ( o ) => o.value === chosen.value )
			? [ chosen, ...options ]
			: options;

	return (
		<ComboboxControl
			label={ label }
			help={ help }
			value={ value || null }
			options={ [ { value: 0, label: none }, ...all ] }
			onChange={ ( next ) => onChange( Number( next ) || 0 ) }
			onFilterValueChange={ ( text ) => search( text ) }
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		/>
	);
}

/**
 * Choose a team. Nothing chosen means the team of the page the block is on.
 *
 * @param {Object} props Props: `label`, `help`, `value`, `onChange`.
 * @return {Element} The control.
 */
export const TeamControl = ( props ) => (
	<PostControl
		postType="clanbite_team"
		none={ __( 'The team of this page', 'clanbite' ) }
		{ ...props }
	/>
);

/**
 * Choose a group. Nothing chosen means the group of the page the block is on.
 *
 * @param {Object} props Props: `label`, `help`, `value`, `onChange`.
 * @return {Element} The control.
 */
export const GroupControl = ( props ) => (
	<PostControl
		postType="clanbite_group"
		none={ __( 'The group of this page', 'clanbite' ) }
		{ ...props }
	/>
);
