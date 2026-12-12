/**
 * Block editor script: registers the Steam profile dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import { BlockFieldsEdit } from '../../shared/block-fields';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/steam-profile';
import './style.scss';

const panels = [
	{
		title: __( 'Display', 'clanbite' ),
		fields: [
			{
				key: 'showLevel',
				label: __( 'Show Steam level', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showPlaying',
				label: __( 'Show what they are playing now', 'clanbite' ),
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
