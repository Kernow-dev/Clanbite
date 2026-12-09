/**
 * Block editor script: registers the Team filter dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import { BlockFieldsEdit } from '../../shared/block-fields';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/team-filter';
import './style.scss';

const panels = [
	{
		title: __( 'Filters', 'clanbite' ),
		fields: [
			{
				key: 'showGame',
				label: __( 'Filter by game', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showCountry',
				label: __( 'Filter by country', 'clanbite' ),
				type: 'toggle',
			},
		],
	},
];

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: ( props ) => (
		<BlockFieldsEdit
			{ ...props }
			name={ metadata.name }
			panels={ panels }
		/>
	),
	save: () => null,
} );
