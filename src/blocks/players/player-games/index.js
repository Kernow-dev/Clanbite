/**
 * Block editor script: registers the Player games dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import { BlockFieldsEdit } from '../../shared/block-fields';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/player-games';
import './style.scss';

const panels = [
	{
		title: __( 'Display', 'clanbite' ),
		fields: [
			{
				key: 'display',
				label: __( 'Show', 'clanbite' ),
				type: 'select',
				options: [
					{
						value: 'logo',
						label: __( 'Logo (name if none)', 'clanbite' ),
					},
					{ value: 'both', label: __( 'Logo and name', 'clanbite' ) },
					{ value: 'name', label: __( 'Name only', 'clanbite' ) },
				],
			},
			{
				key: 'size',
				label: __( 'Logo size', 'clanbite' ),
				type: 'range',
				min: 24,
				max: 160,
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
