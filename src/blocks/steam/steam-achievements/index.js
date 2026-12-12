/**
 * Block editor script: registers the Steam achievements dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import { BlockFieldsEdit } from '../../shared/block-fields';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/steam-achievements';
import './style.scss';

const panels = [
	{
		title: __( 'Display', 'clanbite' ),
		fields: [
			{
				key: 'games',
				label: __( 'How many games', 'clanbite' ),
				type: 'range',
				min: 1,
				max: 12,
			},
			{
				key: 'showRecent',
				label: __( 'Name the latest achievements', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showStats',
				label: __( 'Show their own game statistics', 'clanbite' ),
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
