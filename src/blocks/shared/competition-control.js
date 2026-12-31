/**
 * Pick a competition, then one of its seasons, for a block that lists matches or builds a league table.
 *
 * Competitions and seasons are the terms of the `clanbite_competition` taxonomy: a competition is a top-level term and its seasons are
 * its children. The block keeps two attributes: `competitionId` (the competition or the season chosen, 0 for every match) and
 * `competitionCurrent` (use the competition's current season, so a table follows the season without being edited each year).
 *
 * @param {Object}                   props               Component props.
 * @param {string}                   props.label         Label of the competition select.
 * @param {string}                   props.help          Help under the control.
 * @param {Object}                   props.attributes    Block attributes.
 * @param {( next: Object ) => void} props.setAttributes Block attribute setter.
 */
import { SelectControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { __ } from '@wordpress/i18n';

export function CompetitionControl( {
	label,
	help,
	attributes,
	setAttributes,
} ) {
	const terms = useSelect(
		( select ) =>
			select( coreStore ).getEntityRecords(
				'taxonomy',
				'clanbite_competition',
				{ per_page: 100, orderby: 'name', order: 'asc' }
			),
		[]
	);
	// Nothing to choose until a competition has been added (Matches → Competitions).
	if ( ! terms || terms.length === 0 ) {
		return null;
	}
	const id = Number( attributes.competitionId ) || 0;
	const chosen = terms.find( ( term ) => term.id === id );
	const competitionId = chosen ? chosen.parent || chosen.id : 0;
	const seasons = terms.filter( ( term ) => term.parent === competitionId );
	let season = 'all';
	if ( attributes.competitionCurrent ) {
		season = 'current';
	} else if ( chosen?.parent ) {
		season = String( chosen.id );
	}

	return (
		<>
			<SelectControl
				label={ label || __( 'Competition', 'clanbite' ) }
				help={ help }
				value={ String( competitionId ) }
				options={ [
					{
						value: '0',
						label: __( 'Every competition', 'clanbite' ),
					},
					...terms
						.filter( ( term ) => ! term.parent )
						.map( ( term ) => ( {
							value: String( term.id ),
							label: term.name,
						} ) ),
				] }
				onChange={ ( value ) =>
					setAttributes( {
						competitionId: Number( value ) || 0,
						competitionCurrent: false,
					} )
				}
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			{ competitionId > 0 && seasons.length > 0 ? (
				<SelectControl
					label={ __( 'Season', 'clanbite' ) }
					value={ season }
					options={ [
						{
							value: 'all',
							label: __( 'Every season', 'clanbite' ),
						},
						{
							value: 'current',
							label: __( 'The current season', 'clanbite' ),
						},
						...seasons.map( ( term ) => ( {
							value: String( term.id ),
							label: term.name,
						} ) ),
					] }
					onChange={ ( value ) => {
						if ( value === 'all' || value === 'current' ) {
							setAttributes( {
								competitionId,
								competitionCurrent: value === 'current',
							} );
							return;
						}
						setAttributes( {
							competitionId: Number( value ),
							competitionCurrent: false,
						} );
					} }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			) : null }
		</>
	);
}
