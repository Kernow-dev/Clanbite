/**
 * Block editor script: registers the Create team button dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import { BlockFieldsEdit } from '../../shared/block-fields';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/team-create-link';
import './style.scss';

const panels = [
	{
		title: __( 'Button', 'clanbite' ),
		fields: [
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
