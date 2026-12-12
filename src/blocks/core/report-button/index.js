/**
 * Block editor script: registers the Report button dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import { BlockFieldsEdit } from '../../shared/block-fields';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/report-button';
import './style.scss';

const panels = [
	{
		title: __( 'Report', 'clanbite' ),
		fields: [
			{
				key: 'target',
				label: __( 'What it reports', 'clanbite' ),
				type: 'select',
				options: [
					{
						value: 'auto',
						label: __(
							'The team or player of this page',
							'clanbite'
						),
					},
					{ value: 'team', label: __( 'The team', 'clanbite' ) },
					{ value: 'player', label: __( 'The player', 'clanbite' ) },
				],
			},
			{
				key: 'label',
				label: __( 'Button text', 'clanbite' ),
				type: 'text',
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
